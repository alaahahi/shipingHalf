<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\ContainerAttachment;
use App\Models\ContainerStatus;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\CostAllocationService;
use App\Services\ImageKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ContainerController extends Controller
{
    public function index(Request $request)
    {
        $filters  = $request->validate([
            'status_id' => ['nullable', 'integer', 'exists:container_statuses,id'],
            'search'    => ['nullable', 'string', 'max:100'],
        ]);
        $statusId = isset($filters['status_id']) ? (int) $filters['status_id'] : null;
        $search   = $filters['search'] ?? null;

        return Inertia::render('Containers/Index', [
            'containers' => Inertia::scroll(fn () => Container::with('containerStatus')
                ->with('attachments:id,container_id,original_name,mime_type,size,created_at')
                ->withCount('vehicles')->withSum('expenses', 'amount')
                ->when($statusId, fn ($q) => $q->where('container_status_id', $statusId))
                ->when($search, fn ($q) => $q->where(fn ($q2) => $q2
                    ->where('container_no', 'like', "%{$search}%")
                    ->orWhere('bill_of_lading', 'like', "%{$search}%")
                    ->orWhere('shipping_agent', 'like', "%{$search}%")))
                ->orderByDesc('sequence_no')->orderByDesc('id')->paginate(50)),
            'containerStatuses' => ContainerStatus::orderBy('sort_order')->orderBy('id')->get(),
            'statusFilter'      => $statusId,
            'searchQuery'       => $search,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateExcelRow($request);
        DB::transaction(function () use ($data) {
            $nextSequence = ((int) Container::max('sequence_no')) + 1;
            $container = Container::create([
                'sequence_no' => $nextSequence,
                'container_status_id' => ContainerStatus::where('enabled', true)->orderBy('sort_order')->orderBy('id')->value('id')
                    ?? ContainerStatus::orderBy('sort_order')->orderBy('id')->value('id'),
                'container_no' => $data['container_no'], 'bill_of_lading' => $data['bill_of_lading'] ?? null,
                'arf_date' => $data['arf_date'] ?? null, 'shipping_agent' => $data['shipping_agent'] ?? null,
                'shipment_date' => $data['shipment_date'] ?? null, 'paid_amount' => $data['paid_amount'] ?? 0,
            ]);
            $this->syncExcelExpenses($container, $data);
        });

        return back()->with('success', 'تمت إضافة الحاوية بنجاح');
    }

    public function update(Request $request, Container $container)
    {
        abort_if($container->allocation_locked_at, 422, 'لا يمكن تعديل الحاوية بعد اعتماد التوزيع.');
        $data = $this->validateExcelRow($request, $container);
        DB::transaction(function () use ($container, $data) {
            $container->update([
                'container_no' => $data['container_no'],
                'bill_of_lading' => $data['bill_of_lading'] ?? null, 'arf_date' => $data['arf_date'] ?? null,
                'shipping_agent' => $data['shipping_agent'] ?? null, 'shipment_date' => $data['shipment_date'] ?? null,
                'paid_amount' => $data['paid_amount'] ?? 0,
            ]);
            $this->syncExcelExpenses($container, $data);
        });

        return back()->with('success', 'تم تحديث معلومات الحاوية.');
    }

    public function updateOperationalStatus(Request $request, Container $container)
    {
        $data = $request->validate(['container_status_id' => ['required', 'integer', 'exists:container_statuses,id']]);
        $status = ContainerStatus::findOrFail($data['container_status_id']);
        abort_unless($status->enabled || (int) $container->container_status_id === (int) $status->id, 422, 'هذه الحالة غير مفعّلة.');
        $container->update(['container_status_id' => $status->id]);

        return back()->with('success', 'تم تحديث حالة الحاوية.');
    }

    public function show(Container $container)
    {
        $container->load(['vehicles.trader', 'vehicles.location', 'vehicles.attachments', 'expenses', 'allocations.vehicle', 'attachments' => fn ($query) => $query->latest()]);

        return Inertia::render('Containers/Show', [
            'container'         => $container,
            'availableVehicles' => Vehicle::with('trader')->whereNull('container_id')->orderBy('stock_no')->get(),
            'vehicleLocations'  => VehicleLocation::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function destroyAttachment(Container $container, ContainerAttachment $attachment)
    {
        abort_unless($attachment->container_id === $container->id, 404);
        if ($attachment->external && $attachment->external_file_id) {
            $privateKey = app(ImageKitService::class)->settings()['private_key'];
            if ($privateKey) {
                $response = Http::withBasicAuth($privateKey, '')->timeout(15)->delete('https://api.imagekit.io/v1/files/'.rawurlencode($attachment->external_file_id));
                abort_unless($response->successful() || $response->status() === 404, 502, 'تعذر حذف الملف من ImageKit؛ بقي المرفق في السجل.');
            }
        } elseif (!$attachment->external) {
            Storage::disk('local')->delete($attachment->path);
        }
        $attachment->delete();

        return back()->with('success', 'تم حذف المرفق.');
    }

    public function attachVehicle(Request $request, Container $container)
    {
        abort_if($container->allocation_locked_at, 422, 'لا يمكن تعديل الحاوية بعد اعتماد التوزيع.');
        if ($container->vehicles()->count() >= 4) {
            return back()->withErrors(['vehicle_id' => 'الحاوية تستوعب 4 سيارات كحد أقصى.']);
        }
        $data = $request->validate(['vehicle_id' => ['required', 'exists:vehicles,id']]);
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        if ($vehicle->container_id) {
            return back()->withErrors(['vehicle_id' => 'السيارة مرتبطة بحاوية بالفعل.']);
        }
        $vehicle->update(['container_id' => $container->id, 'status' => 'in_container']);

        return back()->with('success', 'تمت إضافة السيارة إلى الحاوية.');
    }

    public function detachVehicle(Container $container, Vehicle $vehicle)
    {
        abort_if($container->allocation_locked_at, 422, 'لا يمكن تعديل الحاوية بعد اعتماد التوزيع.');
        abort_unless($vehicle->container_id === $container->id, 404);
        $vehicle->update(['container_id' => null, 'status' => 'purchased']);

        return back()->with('success', 'تم إخراج السيارة من الحاوية.');
    }

    public function addExpense(Request $request, Container $container)
    {
        abort_if($container->allocation_locked_at, 422, 'لا يمكن إضافة مصروف بعد اعتماد التوزيع.');
        $container->expenses()->create($request->validate([
            'category' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:0.01'], 'expense_date' => ['required', 'date'],
        ]) + ['currency' => $container->currency]);

        return back()->with('success', 'تمت إضافة مصروف الحاوية.');
    }

    public function addLocalAttachment(Request $request, Container $container)
    {
        $file = $request->validate([
            'file' => ['required', 'file', 'max:102400',
                'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain'],
        ])['file'];

        $path = $file->store("containers/{$container->id}", 'local');
        $container->attachments()->create([
            'original_name' => $file->getClientOriginalName(),
            'path'          => $path,
            'mime_type'     => $file->getMimeType(),
            'size'          => $file->getSize(),
            'external'      => false,
        ]);

        return back()->with('success', 'تم إرفاق الملف بالحاوية.');
    }

    public function addAttachment(Request $request, Container $container)
    {
        $data = $request->validate([
            'file_id' => ['required', 'string', 'max:150'],
            'url' => ['required', 'url', 'starts_with:https://ik.imagekit.io/', 'max:2000'],
            'file_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:100', 'regex:/^(image\/(jpeg|png|webp|gif)|video\/(mp4|webm|quicktime))$/'],
            'size' => ['required', 'integer', 'min:1', 'max:104857600'],
        ]);
        $container->attachments()->create([
            'original_name' => $data['file_name'], 'path' => 'imagekit:'.$data['file_id'],
            'mime_type' => $data['mime_type'], 'size' => $data['size'], 'external' => true,
            'external_file_id' => $data['file_id'], 'external_url' => $data['url'],
        ]);

        return back()->with('success', 'تم إرفاق الملف بالحاوية.');
    }

    public function downloadAttachment(Container $container, ContainerAttachment $attachment)
    {
        abort_unless($attachment->container_id === $container->id, 404);
        if ($attachment->external) return redirect()->away($attachment->external_url);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response(
            $attachment->path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff'],
            'inline',
        );
    }

    public function allocate(Container $container, CostAllocationService $service)
    {
        $service->lock($container);

        return back()->with('success', 'تم توزيع المصاريف واعتمادها بنجاح.');
    }

    private function validateExcelRow(Request $request, ?Container $container = null): array
    {
        $uniqueContainer = 'unique:containers,container_no'.($container ? ','.$container->id : '');
        return $request->validate([
            'shipment_date' => ['nullable', 'date'], 'shipping_agent' => ['nullable', 'string', 'max:100'],
            'bill_of_lading' => ['nullable', 'string', 'max:80'], 'container_no' => ['required', 'string', 'max:50', $uniqueContainer],
            'arf_date' => ['nullable', 'date'], 'agent_fee' => ['nullable', 'numeric', 'min:0'],
            'mip' => ['nullable', 'numeric', 'min:0'], 'demurrage' => ['nullable', 'numeric', 'min:0'],
            'depot' => ['nullable', 'numeric', 'min:0'], 'commission' => ['nullable', 'numeric', 'min:0'],
            'customs' => ['nullable', 'numeric', 'min:0'], 'paid_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function syncExcelExpenses(Container $container, array $data): void
    {
        $labels = [
            'agent' => 'agent_fee', 'mip' => 'mip', 'demurrage' => 'demurrage',
            'depot' => 'depot', 'commission' => 'commission', 'customs' => 'customs',
        ];
        $container->expenses()->whereIn('category', array_keys($labels))->delete();
        foreach ($labels as $category => $field) {
            $amount = (float) ($data[$field] ?? 0);
            if ($amount > 0) {
                $container->expenses()->create([
                    'category' => $category, 'amount' => $amount, 'currency' => $container->currency ?: 'USD',
                    'expense_date' => $data['shipment_date'] ?? now()->toDateString(), 'payment_status' => 'unpaid',
                ]);
            }
        }
    }
}
