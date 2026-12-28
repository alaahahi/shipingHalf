<?php

namespace App\Http\Controllers;

use App\Models\Garage;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GarageController extends Controller
{
    /** Statistics per garage, and every arrived car; the page filters them in the browser. */
    public function index(Request $request)
    {
        $stats = Garage::statistics();

        return Inertia::render('Garages/Index', [
            'garages' => $stats['garages'],
            'unassigned' => $stats['unassigned'],
            'total' => $stats['total'],
            'selected' => (string) $request->query('garage', ''),
            'vehicles' => $this->cars(),
        ]);
    }

    /** The same garage and search the page is showing, as an Excel sheet. */
    public function export(Request $request): BinaryFileResponse
    {
        $selected = (string) $request->query('garage', '');
        $term = mb_strtolower(trim((string) $request->query('search', '')));
        $names = Garage::choices()->pluck('name', 'id');

        $cars = $this->cars()
            ->when($selected === 'none', fn ($cars) => $cars->whereNull('garage_id'))
            ->when(ctype_digit($selected), fn ($cars) => $cars->where('garage_id', (int) $selected))
            // Matches the search box of the page.
            ->when($term !== '', fn ($cars) => $cars->filter(fn (array $car) => collect(['vin', 'stock_no', 'make', 'model', 'trader', 'consignee', 'container_no', 'garage_note'])
                ->contains(fn (string $field) => str_contains(mb_strtolower((string) $car[$field]), $term))))
            ->sortBy(fn (array $car) => $names[$car['garage_id']] ?? '');

        $columns = [
            'المخزون' => 16, 'VIN' => 22, 'الماركة' => 14, 'الموديل' => 18, 'السنة' => 8, 'اللون' => 12,
            'التاجر' => 24, 'رقم الهاتف' => 18, 'الشركة المستلمة' => 24, 'رقم الحاوية' => 16,
            'تاريخ الوصول' => 14, 'الكراج' => 20, 'ملاحظة الكراج' => 40,
        ];

        $folder = storage_path('app/exports');
        if (! is_dir($folder)) mkdir($folder, 0775, true);
        $path = $folder.DIRECTORY_SEPARATOR.'garages-'.bin2hex(random_bytes(6)).'.xlsx';
        $options = new Options(tempFolder: $folder);
        foreach (array_values($columns) as $index => $width) $options->setColumnWidth($width, $index + 1);
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('الكراجات')->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));

        $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('1F2937');
        $writer->addRow(Row::fromValuesWithStyle(array_keys($columns), $header));
        foreach ($cars as $car) {
            $writer->addRow(Row::fromValues([
                $car['stock_no'], $car['vin'], $car['make'], $car['model'], $car['year'], $car['color'],
                $car['trader'], $car['trader_phone'], $car['consignee'], $car['container_no'],
                $car['arrived_at'], $names[$car['garage_id']] ?? 'بدون كراج', $car['garage_note'],
            ]));
        }
        $writer->close();

        return response()->download($path, 'garages-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function note(Request $request, int $vehicle)
    {
        $data = $request->validate(['garage_note' => ['nullable', 'string', 'max:2000']]);
        Garage::arrivedCars()->findOrFail($vehicle)->update($data);

        return back()->with('success', 'تم حفظ ملاحظة الكراج.');
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'vehicle_ids' => ['required', 'array', 'min:1'],
            'vehicle_ids.*' => ['integer', 'distinct'],
            'garage_id' => ['nullable', 'integer', Rule::exists('garages', 'id')->where('enabled', true)],
        ]);

        $vehicles = Garage::arrivedCars()->whereIn('id', $data['vehicle_ids']);
        if ((clone $vehicles)->count() !== count($data['vehicle_ids'])) {
            throw ValidationException::withMessages(['vehicle_ids' => 'اختيار الكراج متاح فقط للسيارات الواصلة إلى أربيل.']);
        }
        $vehicles->update(['garage_id' => $data['garage_id'] ?? null]);

        return back()->with('success', 'تم تحديث الكراج.');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:garages,name']]);
        Garage::create($data + ['sort_order' => (int) Garage::max('sort_order') + 1]);

        return back()->with('success', 'تمت إضافة الكراج.');
    }

    public function update(Request $request, Garage $garage)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('garages', 'name')->ignore($garage->id)]]);
        $garage->update($data + ['enabled' => $request->boolean('enabled')]);

        return back()->with('success', 'تم تحديث الكراج.');
    }

    private function cars(): Collection
    {
        return Garage::arrivedCars()
            ->with(['trader:id,name,phone', 'consigneeTrader:id,name', 'location', 'container:id,container_no', 'locationHistory' => fn ($history) => $history->latest('changed_at')->latest('id')])
            ->latest()
            ->get()
            ->map(fn (Vehicle $vehicle) => [
                'id' => $vehicle->id, 'vin' => $vehicle->vin, 'stock_no' => $vehicle->stock_no,
                'make' => $vehicle->make, 'model' => $vehicle->model, 'year' => $vehicle->year, 'color' => $vehicle->color,
                'garage_id' => $vehicle->garage_id, 'garage_note' => $vehicle->garage_note, 'location' => $vehicle->location,
                'trader' => $vehicle->trader?->name, 'trader_phone' => $vehicle->trader?->phone,
                'consignee' => $vehicle->consigneeTrader?->name ?? $vehicle->consignee_name,
                'container_no' => $vehicle->container?->container_no,
                // When it got to where it is now.
                'arrived_at' => $vehicle->locationHistory->firstWhere('to_location_id', $vehicle->vehicle_location_id)?->changed_at?->format('Y-m-d'),
            ]);
    }
}
