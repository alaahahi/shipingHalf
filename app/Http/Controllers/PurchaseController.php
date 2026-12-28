<?php

namespace App\Http\Controllers;

use App\Models\Garage;
use App\Models\Trader;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\VehicleMessageTemplateService;
use App\Services\VehicleSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PurchaseController extends Controller
{
    public function index(Request $request, VehicleMessageTemplateService $messageTemplates, VehicleSearch $searcher)
    {
        $search = trim((string) $request->search);
        $showDeleted = $request->boolean('deleted');
        $extraFilters = $this->filters($request);

        $purchases = function () use ($extraFilters, $showDeleted, $search, $searcher) {
            return $this->searched($this->purchaseScope($extraFilters, $showDeleted, $search !== ''), $search, $searcher)
                ->with([
                    'trader', 'consigneeTrader', 'location', 'container:id,container_no,bill_of_lading', 'transportReceipts', 'attachments' => fn ($files) => $files->latest(), 'messageLogs' => fn ($logs) => $logs->latest('sent_at')->latest('id'),
                    'locationHistory' => fn ($history) => $history->with(['fromLocation', 'toLocation'])->latest('changed_at')->latest('id')->limit(20),
                ])
                ->paginate(50)
                ->withQueryString();
        };

        return Inertia::render('Purchases/Index', [
            'purchases' => Inertia::scroll($purchases),
            'traders' => Trader::query()->orderBy('name')->get(['id', 'name', 'phone']),
            'companies' => Trader::query()->where('type', 'company')->orderBy('name')->get(['id', 'name', 'phone']),
            'filters' => ['search' => $search, 'deleted' => $showDeleted] + $extraFilters,
            'deletedCount' => Vehicle::onlyTrashed()->count(),
            'garages' => Garage::choices(),
            'messageTemplates' => [
                'registration' => $messageTemplates->templates('registration'),
                'erbil_arrival' => $messageTemplates->templates('erbil_arrival'),
            ],
            'vehicleLocations' => Schema::hasTable('vehicle_locations')
                ? VehicleLocation::query()->where('enabled', true)->orderBy('sort_order')->orderBy('id')->get()
                : [],
            'sources' => Vehicle::whereNotNull('source')->distinct()->orderBy('source')->pluck('source'),
            'deliveries' => in_array('deliveries', array_map('trim', explode(',', $request->header('X-Inertia-Partial-Data', ''))))
                ? $this->searched($this->deliveryScope($extraFilters)->orderByRaw('CASE WHEN delivery_approved_at IS NULL THEN 0 ELSE 1 END'), $search, $searcher)
                    ->with(['trader', 'consigneeTrader', 'location', 'attachments', 'container:id,container_no'])
                    ->get(['id', 'stock_no', 'vin', 'make', 'model', 'year', 'color', 'vehicle_location_id', 'garage_id', 'container_id', 'trader_id', 'consignee_trader_id', 'delivery_approved_at', 'delivery_approval_note', 'created_at'])
                : null,
        ]);
    }

    public function export(Request $request, VehicleSearch $searcher): BinaryFileResponse
    {
        $search = trim((string) $request->search);
        $filters = $this->filters($request);
        $delivered = $request->query('tab') === 'delivery';
        $scope = $delivered ? $this->deliveryScope($filters) : $this->purchaseScope($filters, $request->boolean('deleted'), $search !== '');

        $vehicles = $this->searched($scope, $search, $searcher)
            ->with(['trader:id,name,phone', 'consigneeTrader:id,name', 'location:id,name_ar', 'container:id,container_no,bill_of_lading'])
            ->get();

        $columns = [
            'المخزون' => 16, 'VIN' => 22, 'الماركة' => 14, 'الموديل' => 18, 'السنة' => 8, 'اللون' => 12,
            'رقم الحاوية' => 16, 'رقم BL' => 16, 'مصدر السيارة' => 16, 'المعبر' => 14, 'الوجهة' => 14,
            'الشركة المستلمة' => 24, 'موافقة التسليم' => 14, 'ملاحظة الموافقة' => 26,
            'الزبون / التاجر' => 24, 'رقم الهاتف' => 18, 'موقع السيارة' => 16, 'تاريخ الإدخال' => 14, 'التكلفة الحالية' => 14,
        ];

        $folder = storage_path('app/exports');
        if (! is_dir($folder)) mkdir($folder, 0775, true);
        $path = $folder.DIRECTORY_SEPARATOR.'purchases-'.bin2hex(random_bytes(6)).'.xlsx';
        $options = new Options(tempFolder: $folder);
        $options->setColumnWidth(6, 1);
        foreach (array_values($columns) as $index => $width) $options->setColumnWidth($width, $index + 1);
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()
            ->setName($delivered ? 'تم التسليم' : 'المشتريات')
            ->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));

        $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('1F2937');
        $writer->addRow(Row::fromValuesWithStyle(array_keys($columns), $header));
        foreach ($vehicles as $vehicle) {
            $writer->addRow(Row::fromValues([
                $vehicle->stock_no, $vehicle->vin, $vehicle->make, $vehicle->model, $vehicle->year, $vehicle->color,
                $vehicle->container?->container_no, $vehicle->bill_of_lading ?? $vehicle->container?->bill_of_lading, $vehicle->source,
                $vehicle->crossing_point, $vehicle->destination,
                $vehicle->consigneeTrader?->name ?? $vehicle->consignee_name,
                $vehicle->delivery_approved_at?->format('Y-m-d'), $vehicle->delivery_approval_note,
                $vehicle->trader?->name, $vehicle->trader?->phone, $vehicle->location?->name_ar,
                $vehicle->created_at?->format('Y-m-d'), (float) $vehicle->total_cost,
            ]));
        }
        $writer->close();

        return response()->download($path, ($delivered ? 'delivered-' : 'purchases-').now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'location' => ['nullable', 'integer', 'exists:vehicle_locations,id'],
            'source' => ['nullable', 'string', 'max:150'],
            'approval' => ['nullable', 'in:approved,pending'],
            'consignee' => ['nullable', 'integer', 'exists:traders,id'],
            'moved_from' => ['nullable', 'date_format:Y-m-d'],
            'moved_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    private function purchaseScope(array $filters, bool $deleted, bool $searching): Builder
    {
        return $this->withFilters(Vehicle::query()->when($deleted, fn ($query) => $query->onlyTrashed())->when(! $searching, fn ($query) => $query->where('status', 'purchased')), $filters);
    }

    private function deliveryScope(array $filters): Builder
    {
        return $this->withFilters(
            Vehicle::query()->where('status', 'purchased')->whereHas('location', fn ($location) => $location->where('is_delivery_default', true)),
            $filters,
        );
    }

    private function withFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['location'] ?? null, fn ($q, $location) => $q->where('vehicle_location_id', $location))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when(($filters['approval'] ?? null) === 'approved', fn ($q) => $q->whereNotNull('delivery_approved_at'))
            ->when(($filters['approval'] ?? null) === 'pending', fn ($q) => $q->whereNull('delivery_approved_at'))
            ->when($filters['consignee'] ?? null, fn ($q, $consignee) => $q->where('consignee_trader_id', $consignee))
            ->locationChangedBetween($filters['moved_from'] ?? null, $filters['moved_to'] ?? null);
    }

    private function searched(Builder $query, string $search, VehicleSearch $searcher): Builder
    {
        $query->orderByDesc('vehicles.id');
        $ids = $searcher->ids($search, $query);

        return $ids === null ? $query : $searcher->constrain($query, $ids);
    }
}
