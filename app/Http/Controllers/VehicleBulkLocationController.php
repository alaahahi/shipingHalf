<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Services\CrossingLocationResolver;
use App\Services\VinExtractor;
use App\Services\WaQueueService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cars listed in a file are moved to "في الطريق <معبر>" by the crossing stored on each car,
 * only forward, after a preview. Afterwards one WhatsApp message per trader lists their cars.
 */
class VehicleBulkLocationController extends Controller
{
    public function preview(Request $request, VinExtractor $extractor, CrossingLocationResolver $resolver): JsonResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:10240', 'extensions:pdf,xlsx,csv,txt'],
            'text' => ['nullable', 'string', 'max:200000'],
            'forced_crossing' => ['nullable', 'string', 'max:100'],
        ]);
        $forced = $this->forced($request, $resolver);
        if ($forced instanceof JsonResponse) return $forced;
        try {
            $vins = array_values(array_unique(array_merge(
                $request->hasFile('file') ? $extractor->fromFile($request->file('file')) : [],
                $extractor->fromText((string) $request->input('text')),
            )));
        } catch (\Throwable $exception) {
            return $this->failure($exception->getMessage());
        }
        if (! $vins) return $this->failure('لم أجد أي رقم VIN في الملف أو النص.');

        $vehicles = $this->vehicles(Vehicle::whereIn('vin', $vins));
        $plan = $this->plan($vehicles, $resolver, $forced);
        $row = fn (array $entry) => [
            'id' => $entry['vehicle']->id, 'vin' => $entry['vehicle']->vin,
            'vehicle' => trim($entry['vehicle']->make.' '.$entry['vehicle']->model.' '.$entry['vehicle']->year),
            'trader' => $entry['vehicle']->trader?->name, 'trader_has_phone' => (bool) $entry['vehicle']->trader?->phones(),
            'crossing' => $entry['vehicle']->crossing_point, 'from' => $entry['vehicle']->location?->name_ar, 'to' => $entry['to']?->name_ar,
            'reason' => $entry['reason'], 'note' => $entry['note'], 'location_changes' => $entry['location_changes'],
        ];
        $by = fn (string $kind) => collect($plan)->where('kind', $kind)->map($row)->values();

        return response()->json([
            'will_move' => $by('move'), 'already' => $by('already'), 'skipped' => $by('skip'),
            'missing' => array_values(array_diff($vins, $vehicles->pluck('vin')->map('strtoupper')->all())),
        ]);
    }

    public function apply(Request $request, CrossingLocationResolver $resolver): JsonResponse
    {
        $data = $request->validate(['vehicle_ids' => ['required', 'array', 'min:1', 'max:2000'], 'vehicle_ids.*' => ['integer'], 'forced_crossing' => ['nullable', 'string', 'max:100']]);
        $forced = $this->forced($request, $resolver);
        if ($forced instanceof JsonResponse) return $forced;
        $moves = collect($this->plan($this->vehicles(Vehicle::whereIn('id', $data['vehicle_ids'])), $resolver, $forced))->where('kind', 'move');

        DB::transaction(function () use ($moves) {
            foreach ($moves as $move) {
                $vehicle = $move['vehicle'];
                $changes = [];
                if ($move['location_changes']) {
                    $vehicle->locationHistory()->create(['from_location_id' => $vehicle->vehicle_location_id, 'to_location_id' => $move['to']->id, 'note' => 'تحديث جماعي من ملف', 'changed_at' => now()]);
                    $changes['vehicle_location_id'] = $move['to']->id;
                }
                if ($move['note']) {
                    $changes['sheet_crossing_name'] = $vehicle->sheet_crossing_name ?? $vehicle->crossing_point;
                    $changes['crossing_point'] = $move['crossing'];
                    $changes['notes'] = trim($vehicle->notes."\n".$move['note']);
                }
                if ($changes) $vehicle->update($changes);
            }
        });

        $located = $moves->where('location_changes', true);
        $traders = $located->groupBy(fn ($move) => $move['vehicle']->trader_id)->map(function ($group) {
            $trader = $group->first()['vehicle']->trader;

            return [
                'trader_id' => $trader?->id, 'name' => $trader?->name ?? 'بدون تاجر', 'phone' => $trader?->phone, 'has_phone' => (bool) $trader?->phones(),
                'vehicles' => $group->map(fn ($move) => [
                    'id' => $move['vehicle']->id, 'vin' => $move['vehicle']->vin,
                    'vehicle' => trim($move['vehicle']->make.' '.$move['vehicle']->model), 'location' => $move['to']->name_ar,
                ])->values(),
            ];
        })->values();

        return response()->json(['moved' => $located->count(), 'updated' => $moves->count(), 'traders' => $traders]);
    }

    /** One message for one trader, listing all of their cars grouped by new location. */
    public function notify(Request $request, WaQueueService $waQueue): JsonResponse
    {
        $data = $request->validate(['trader_id' => ['required', 'integer', 'exists:traders,id'], 'vehicle_ids' => ['required', 'array', 'min:1', 'max:500'], 'vehicle_ids.*' => ['integer']]);
        $trader = Trader::findOrFail($data['trader_id']);
        if (! $trader->phones()) return $this->failure('لا يوجد رقم هاتف للتاجر '.$trader->name.'.');
        $vehicles = $this->vehicles(Vehicle::whereIn('id', $data['vehicle_ids']));
        if ($vehicles->isEmpty() || $vehicles->contains(fn ($vehicle) => (int) $vehicle->trader_id !== (int) $trader->id)) {
            return $this->failure('بعض السيارات لا تتبع هذا التاجر.');
        }

        $message = "تحديث حالة سياراتكم:\n";
        foreach ($vehicles->groupBy(fn ($vehicle) => $vehicle->location?->name_ar ?? '—') as $location => $group) {
            $message .= "\n{$location}\n";
            foreach ($group as $vehicle) $message .= '- '.trim($vehicle->make.' '.$vehicle->model)." — VIN: {$vehicle->vin}\n";
        }
        $message = trim($message);
        $key = 'bulk-location-'.$trader->id.'-'.now()->timestamp.'-'.substr(md5(implode(',', $data['vehicle_ids'])), 0, 6);
        $failed = null;
        foreach ($trader->phones() as $index => $phone) {
            $result = $waQueue->enqueueMessage($phone, $message, 'location', $trader->name, $key.($index ? '-'.$index : ''));
            foreach ($vehicles as $vehicle) {
                $vehicle->messageLogs()->create([
                    'trader_id' => $trader->id, 'template_type' => 'location', 'locale' => 'ar', 'phone' => $waQueue->formatPhone($phone),
                    'message' => $message, 'status' => $result['ok'] ? 'sent' : 'failed', 'provider_reference' => data_get($result, 'data.id'), 'sent_at' => now(),
                ]);
            }
            if (! $result['ok']) $failed = $result['message'];
        }
        if ($failed) return $this->failure($failed);

        return response()->json(['ok' => true, 'message' => $result['message']]);
    }

    private function vehicles($query): Collection
    {
        return $query->with(['trader:id,name,phone,phone2', 'location:id,name_ar,sort_order'])->get();
    }

    /** The crossing the user forced for the whole file, or null to follow each car's own crossing. */
    private function forced(Request $request, CrossingLocationResolver $resolver): JsonResponse|array|null
    {
        $name = trim((string) $request->input('forced_crossing'));
        if ($name === '') return null;
        $location = $resolver->resolve($name);
        if (! $location) return $this->failure('لا يوجد موقع باسم «في الطريق '.$name.'». أضفه من إعدادات المواقع أولاً.');

        return ['location' => $location, 'name' => trim(preg_replace('/^\s*في\s+الطريق\s*/u', '', $location->name_ar))];
    }

    /** @return list<array{vehicle: Vehicle, kind: string, to: ?\App\Models\VehicleLocation, reason: ?string, note: ?string, crossing: ?string, location_changes: bool}> */
    private function plan(Collection $vehicles, CrossingLocationResolver $resolver, ?array $forced = null): array
    {
        return $vehicles->map(function (Vehicle $vehicle) use ($resolver, $forced) {
            $entry = fn (string $kind, $to = null, ?string $reason = null, ?string $note = null, bool $locationChanges = false) => [
                'vehicle' => $vehicle, 'kind' => $kind, 'to' => $to, 'reason' => $reason, 'note' => $note,
                'crossing' => $note ? $forced['name'] : null, 'location_changes' => $locationChanges,
            ];
            if (! $forced && ! filled($vehicle->crossing_point)) return $entry('skip', null, 'لا يوجد معبر مسجّل لهذه السيارة.');
            $to = $forced['location'] ?? $resolver->resolve($vehicle->crossing_point);
            if (! $to) return $entry('skip', null, 'لا يوجد موقع باسم «في الطريق '.trim($vehicle->crossing_point).'».');

            $sameLocation = (int) $vehicle->vehicle_location_id === (int) $to->id;
            if (! $sameLocation && $vehicle->location && $vehicle->location->sort_order >= $to->sort_order) {
                return $entry('skip', $to, 'موقعها الحالي ('.$vehicle->location->name_ar.') أبعد من «'.$to->name_ar.'».');
            }
            $note = null;
            if ($forced && ! $resolver->same($vehicle->crossing_point, $forced['name'])) {
                $date = now()->toDateString();
                $note = filled($vehicle->crossing_point)
                    ? 'تم تغيير المعبر من '.trim($vehicle->crossing_point).' إلى '.$forced['name']." (تحديث من ملف {$date})"
                    : 'تم تحديد المعبر '.$forced['name']." (تحديث من ملف {$date})";
            }
            if ($sameLocation && ! $note) return $entry('already', $to);

            return $entry('move', $to, null, $note, ! $sameLocation);
        })->all();
    }
    private function failure(string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], 422);
    }
}
