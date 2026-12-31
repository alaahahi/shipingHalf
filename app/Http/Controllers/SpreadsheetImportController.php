<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\ContainerStatus;
use App\Models\Trader;
use App\Models\TraderAlias;
use App\Models\Vehicle;
use App\Services\CrossingLocationResolver;
use App\Services\SpreadsheetReader;
use App\Services\GoogleSheetsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SpreadsheetImportController extends Controller
{
    public function previewGoogleVehicles(Request $request, GoogleSheetsService $googleSheets, SpreadsheetReader $reader)
    {
        try {
            $path = $googleSheets->writeCsv($googleSheets->readValues());
            $file = new \Illuminate\Http\UploadedFile($path, 'Google Sheet - Discharge.csv', 'text/csv', null, true);
            $request->files->set('file', $file);
            $request->merge(['google_sheet_source' => true]);
            return $this->preview($request, $reader, 'vehicles');
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['file' => [$exception->getMessage()]]], 422);
        } finally {
            if (isset($path) && is_file($path)) @unlink($path);
        }
    }

    public function syncGoogleVehicles(GoogleSheetsService $googleSheets, SpreadsheetReader $reader): array
    {
        $path = $googleSheets->writeCsv($googleSheets->readValues());
        try {
            $request = new Request;
            $request->setMethod('POST');
            $request->headers->set('Accept', 'application/json');
            $request->files->set('file', new \Illuminate\Http\UploadedFile($path, 'Google Sheet - Discharge.csv', 'text/csv', null, true));
            $request->merge(['google_sheet_source' => true]);
            $session = app('session')->driver();
            $session->start();
            $request->setLaravelSession($session);
            $response = $this->vehicles($request, $reader);
            $session->save();
            $result = json_decode($response->getContent(), true) ?: [];
            if ($response->getStatusCode() >= 400) throw new \RuntimeException($result['message'] ?? 'فشل استيراد بيانات Google Sheet.');

            return $result;
        } finally {
            if (is_file($path)) @unlink($path);
        }
    }

    public function previewContainers(Request $request, SpreadsheetReader $reader)
    {
        return $this->preview($request, $reader, 'containers');
    }

    public function previewGoogleContainers(Request $request, GoogleSheetsService $googleSheets, SpreadsheetReader $reader)
    {
        try {
            $path = $googleSheets->writeCsv($googleSheets->readContainerValues());
            $file = new \Illuminate\Http\UploadedFile($path, 'Google Sheet - Containers.csv', 'text/csv', null, true);
            $request->files->set('file', $file);
            $request->merge(['google_sheet_source' => true]);
            return $this->preview($request, $reader, 'containers');
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['file' => [$exception->getMessage()]]], 422);
        } finally {
            if (isset($path) && is_file($path)) @unlink($path);
        }
    }

    public function previewVehicles(Request $request, SpreadsheetReader $reader)
    {
        return $this->preview($request, $reader, 'vehicles');
    }

    private function preview(Request $request, SpreadsheetReader $reader, string $type)
    {
        $validated = $request->validate([
            'file' => $request->boolean('google_sheet_source') ? ['required', 'file', 'max:10240'] : ['required', 'file', 'mimes:xlsx,csv', 'max:10240'],
            'documents' => ['nullable', 'array', 'max:20'],
            'documents.*' => ['file', 'mimes:pdf', 'max:20480'],
        ]);
        try {
            $rows = $reader->numberedRows($validated['file']->getRealPath(), $validated['file']->getClientOriginalExtension());
            [$headers, $dataRows, $sourceRows] = $type === 'containers' ? $this->containerTable($rows) : $this->vehicleTable($rows);
        } catch (\RuntimeException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage(), 'errors' => ['file' => [$exception->getMessage()]]], 422);
            }

            return back()->withErrors(['file' => $exception->getMessage()]);
        }

        $previewRows = [];
        foreach (array_slice($dataRows, 0, 8) as $row) {
            $previewRows[] = array_map(fn ($value) => (string) $value, array_slice($row, 0, 20));
        }
        $duplicateVins = 0;
        $identifierKeys = [];
        $duplicates = [];
        $owners = [];
        $sheetConsignees = [];
        $sheetCrossings = [];
        $duplicateLabel = $type === 'vehicles' ? 'رقم الشاصي (VIN)' : 'رقم الحاوية';
        $existingMatchLabel = $type === 'vehicles' ? 'شاصي موجود بالنظام' : 'حاوية موجودة بالنظام';
        $changeSummary = ['new' => 0, 'changed' => 0, 'removed' => 0, 'unchanged' => 0, 'details' => []];
        foreach ($dataRows as $index => $row) {
            $data = $this->map($headers, $row);
            $identifier = $type === 'vehicles'
                ? strtoupper(preg_replace('/[^A-HJ-NPR-Z0-9]/i', '', $this->value($data, ['رقم vin', 'رقمالvin', 'vin', 'رقمالشاصي']) ?? ''))
                : strtoupper(trim($this->value($data, ['رقمالحاوية', 'containernumber', 'containerno', 'container', 'konteyner']) ?? ''));
            if ($identifier === '' || ($type === 'vehicles' && strlen($identifier) < 11)) continue;
            if (isset($identifierKeys[$identifier])) {
                $duplicateVins++;
                $duplicates[$identifier] ??= [
                    'identifier' => $identifier,
                    'first' => $identifierKeys[$identifier],
                    'skipped' => [],
                ];
                $duplicates[$identifier]['skipped'][] = $sourceRows[$index];
                continue;
            }
            if ($type === 'vehicles') {
                $owners[$identifier] = $this->value($data, ['الشركة المصدرة', 'التاجر', 'trader', 'owner', 'المالك', 'companyname']);
                $sheetConsignees[$identifier] = $this->value($data, ['الشركة المستلمة', 'companyname2', 'consignee', 'المستلم']);
                $sheetCrossings[$identifier] = $this->value($data, ['crosser', 'crossingpoint', 'المعبر']);
            }
            $identifierKeys[$identifier] = $sourceRows[$index];
        }
        $existingMatches = [];
        foreach (array_chunk(array_keys($identifierKeys), 400) as $identifierChunk) {
            $found = $type === 'vehicles'
                ? Vehicle::withTrashed()->whereIn('vin', $identifierChunk)->pluck('vin')
                : Container::query()->whereIn('container_no', $identifierChunk)->pluck('container_no');
            foreach ($found as $identifier) $existingMatches[strtoupper(trim((string) $identifier))] = true;
        }
        $keyAliases = $type === 'vehicles' ? ['vin', 'رقمالشاصي'] : ['containernumber', 'container', 'konteyner'];
        $snapshotKey = hash('sha256', mb_strtolower($validated['file']->getClientOriginalName()));
        if (Schema::hasTable('spreadsheet_import_snapshots')) {
            $snapshot = DB::table('spreadsheet_import_snapshots')->where('type', $type)->where('file_key', $snapshotKey)->first();
            if ($snapshot) {
                $oldRows = json_decode($snapshot->rows, true) ?: [];
                $oldHeaders = json_decode($snapshot->headers, true) ?: [];
                $toIndex = function (array $headers, array $sourceRows) use ($keyAliases) {
                    $index = [];
                    foreach ($sourceRows as $sourceRow) {
                        $record = $this->map($headers, $sourceRow);
                        $key = $this->value($record, $keyAliases);
                        if ($key) $index[strtoupper(trim($key))] = $record;
                    }
                    return $index;
                };
                $oldIndex = $toIndex($oldHeaders, $oldRows);
                $newIndex = $toIndex($headers, $dataRows);
                foreach ($newIndex as $key => $newRecord) {
                    if (! isset($oldIndex[$key])) {
                        $changeSummary['new']++;
                        if (count($changeSummary['details']) < 100) {
                            $changes = [];
                            foreach ($headers as $header) {
                                $value = trim((string) ($newRecord[$header] ?? ''));
                                if ($value !== '') $changes[] = ['field' => $header, 'old' => '', 'new' => $value];
                            }
                            $changeSummary['details'][] = ['kind' => 'new', 'key' => $key, 'changes' => $changes];
                        }
                        continue;
                    }
                    $changes = [];
                    foreach (array_unique(array_merge($oldHeaders, $headers)) as $header) {
                        $oldValue = trim((string) ($oldIndex[$key][$header] ?? ''));
                        $newValue = trim((string) ($newRecord[$header] ?? ''));
                        if ($oldValue !== $newValue) $changes[] = ['field' => $header, 'old' => $oldValue, 'new' => $newValue];
                    }
                    if ($changes) {
                        $changeSummary['changed']++;
                        if (count($changeSummary['details']) < 100) $changeSummary['details'][] = ['kind' => 'changed', 'key' => $key, 'changes' => $changes];
                    } else $changeSummary['unchanged']++;
                }
                foreach ($oldIndex as $key => $record) {
                    if (! isset($newIndex[$key])) {
                        $changeSummary['removed']++;
                        if (count($changeSummary['details']) < 100) {
                            $changes = [];
                            foreach ($oldHeaders as $header) {
                                $value = trim((string) ($record[$header] ?? ''));
                                if ($value !== '') $changes[] = ['field' => $header, 'old' => $value, 'new' => ''];
                            }
                            $changeSummary['details'][] = ['kind' => 'removed', 'key' => $key, 'changes' => $changes];
                        }
                    }
                }
            } else {
                $changeSummary['new'] = count($dataRows);
                foreach ($dataRows as $row) {
                    if (count($changeSummary['details']) >= 100) break;
                    $record = $this->map($headers, $row);
                    $key = $this->value($record, $keyAliases) ?: 'صف '.(count($changeSummary['details']) + 1);
                    $changes = [];
                    foreach ($headers as $header) {
                        $value = trim((string) ($record[$header] ?? ''));
                        if ($value !== '') $changes[] = ['field' => $header, 'old' => '', 'new' => $value];
                    }
                    $changeSummary['details'][] = ['kind' => 'new', 'key' => $key, 'changes' => $changes];
                }
            }
        }
        $token = Str::random(40);
        $path = $validated['file']->storeAs('import-previews', $token.'.'.$validated['file']->getClientOriginalExtension());
        if (! $path) {
            $message = 'تعذر حفظ الملف مؤقتًا لمعاينته. حاول مرة أخرى.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], 422);
            }

            return back()->withErrors(['file' => $message]);
        }
        $documents = [];
        foreach ($validated['documents'] ?? [] as $document) {
            $storedDocument = [
                'path' => $document->store('import-previews/'.$token),
                'name' => $document->getClientOriginalName(),
                'mime' => $document->getMimeType() ?: 'application/pdf',
                'size' => $document->getSize(),
            ];
            if (! $storedDocument['path']) {
                Storage::disk('local')->delete($path);
                Storage::disk('local')->deleteDirectory('import-previews/'.$token);
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'تعذر حفظ ملفات المعاينة المؤقتة. حاول مرة أخرى.', 'errors' => ['documents' => ['تعذر حفظ ملفات المعاينة المؤقتة. حاول مرة أخرى.']]], 422);
                }

                return back()->withErrors(['documents' => 'تعذر حفظ ملفات المعاينة المؤقتة. حاول مرة أخرى.']);
            }
            $documents[] = $storedDocument;
        }
        $previewMetadata = [
            'type' => $type,
            'path' => $path,
            'extension' => $validated['file']->getClientOriginalExtension(),
            'name' => $validated['file']->getClientOriginalName(),
            'documents' => $documents,
            'created_at' => now()->timestamp,
        ];
        if (! Storage::disk('local')->put('import-previews/'.$token.'.json', json_encode($previewMetadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
            Storage::disk('local')->delete($path);
            Storage::disk('local')->deleteDirectory('import-previews/'.$token);
            $message = 'تعذر حفظ بيانات المعاينة مؤقتًا. حاول مرة أخرى.';
            if ($request->expectsJson()) return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], 422);
            return back()->withErrors(['file' => $message]);
        }
        $request->session()->put('spreadsheet-import.'.$token, [
            'type' => $type,
            'path' => $path,
            'extension' => $validated['file']->getClientOriginalExtension(),
            'name' => $validated['file']->getClientOriginalName(),
            'documents' => $documents,
        ]);

        // For cars already in the system the trader is kept, unless the sheet now names a different one.
        $assigned = [];
        $changedOwners = [];
        $changedConsignees = [];
        $changedCrossings = [];
        foreach (array_chunk(array_keys($owners), 400) as $chunk) {
            foreach (Vehicle::with(['trader', 'consigneeTrader'])->whereIn('vin', $chunk)->get() as $existing) {
                $sheetConsignee = trim((string) ($sheetConsignees[$existing->vin] ?? ''));
                if ($existing->consigneeTrader && $sheetConsignee !== '' && $this->sheetConsigneeChanged($existing, $existing->consigneeTrader, $sheetConsignee)) {
                    $changedConsignees[$existing->vin] = ['old' => $existing->consigneeTrader->name, 'new' => $sheetConsignee];
                }
                $sheetCrossing = trim((string) ($sheetCrossings[$existing->vin] ?? ''));
                if ($sheetCrossing !== '' && filled($existing->crossing_point) && ! CrossingLocationResolver::sameName($existing->crossing_point, $sheetCrossing)) {
                    $changedCrossings[$existing->vin] = ['system' => $existing->crossing_point, 'sheet' => $sheetCrossing, 'kept' => $this->crossingKept($existing, $sheetCrossing)];
                }
                $sheetName = $owners[$existing->vin] ?? null;
                if ($existing->trader && $sheetName && $this->sheetTraderChanged($existing, $existing->trader, $sheetName)) {
                    $changedOwners[$existing->vin] = $existing->trader->name;
                } else {
                    $assigned[$existing->vin] = $existing->trader_id;
                }
            }
        }
        $resolvedOwners = [];
        $aliasIds = [];
        foreach ($owners as $vin => $name) {
            if (!$name || isset($assigned[$vin])) continue;
            $key = TraderAlias::keyFor($name);
            if (!array_key_exists($key, $aliasIds)) {
                $aliasIds[$key] = TraderAlias::resolve($name)?->id;
            }
            if ($aliasIds[$key]) $resolvedOwners[$vin] = $aliasIds[$key];
        }
        $preview = [
            'resolvedOwners' => $resolvedOwners,
            'owners' => $owners,
            'assigned' => $assigned,
            'changedOwners' => $changedOwners,
            'changedConsignees' => $changedConsignees,
            'changedCrossings' => $changedCrossings,
            'traders' => $owners ? Trader::orderBy('name')->get(['id','name','phone']) : [],
            'token' => $token,
            'type' => $type,
            'name' => $validated['file']->getClientOriginalName(),
            'headers' => array_slice($headers, 0, 20),
            'rows' => $previewRows,
            'total' => count($dataRows),
            'documents' => count($documents),
            'duplicates' => $duplicateVins,
            'duplicate_details' => array_values($duplicates),
            'duplicate_label' => $duplicateLabel,
            'existing_matches' => count($existingMatches),
            'existing_match_label' => $existingMatchLabel,
            'comparison' => $changeSummary,
        ];

        if ($request->expectsJson()) {
            return response()->json(['preview' => $preview]);
        }

        Inertia::flash('import_preview', $preview);

        return back();
    }

    public function containers(Request $request, SpreadsheetReader $reader)
    {
        [$file, $documents, $headers, $rows] = $this->confirmedImport($request, $reader, 'containers');
        if (! $file) {
            $message = 'انتهت صلاحية المعاينة. ارفع الملف مرة أخرى.';
            return $request->expectsJson() ? response()->json(['message' => $message], 422) : back()->withErrors(['file' => $message]);
        }
        $imported = 0;
        $updated = 0;
        $unchanged = 0;
        $skipped = 0;
        $missingContainerNo = 0;
        $locked = 0;
        $seenContainers = [];
        $usedDocuments = [];
        $attachedDocuments = 0;
        $isGoogleSheet = str_starts_with($file->getClientOriginalName(), 'Google Sheet - Containers');
        $syncChanges = [];
        $syncSkipped = [];
        DB::transaction(function () use ($headers, $rows, $documents, $isGoogleSheet, &$imported, &$updated, &$unchanged, &$skipped, &$missingContainerNo, &$locked, &$seenContainers, &$usedDocuments, &$attachedDocuments, &$syncChanges, &$syncSkipped) {
            foreach ($rows as $row) {
                $data = $this->map($headers, $row);
                $number = $this->value($data, ['رقمالحاوية', 'containernumber', 'containerno', 'container', 'konteyner']);
                if (! $number) {
                    $missingContainerNo++;
                    if ($isGoogleSheet) $syncSkipped[] = ['vehicle' => '—', 'reason' => 'رقم الحاوية غير موجود.'];
                    continue;
                }
                $number = strtoupper(trim($number));
                if (isset($seenContainers[$number])) {
                    $skipped++;
                    if ($isGoogleSheet) $syncSkipped[] = ['vehicle' => $number, 'reason' => 'رقم الحاوية مكرر داخل الشيت.'];
                    continue;
                }
                $seenContainers[$number] = true;
                $booking = $this->identifier($this->value($data, ['رقمالحجز', 'bookingnumber', 'bookingno', 'booking', 'reference']));
                $container = Container::query()->where('container_no', $number)->first();
                if (! $container && $booking) {
                    $container = Container::query()->where('bill_of_lading', $booking)->first();
                }
                if ($container?->allocation_locked_at) {
                    $locked++;
                    if ($isGoogleSheet) $syncSkipped[] = ['vehicle' => $number, 'reason' => 'توزيع تكاليف الحاوية مقفل.'];
                    continue;
                }
                $releaseStatus = strtoupper(trim((string) $this->value($data, ['blstatus', 'status', 'حالةbl'])));
                $containerData = [
                    // The sheet's # is not a globally unique system sequence; always allocate
                    // the next local sequence for new containers to avoid UNIQUE collisions.
                    'sequence_no' => $container?->sequence_no ?? ((int) Container::max('sequence_no') + 1),
                    'container_no' => $number,
                    'shipment_date' => $this->date($this->value($data, ['التاريخ', 'date', 'tarih', 'eta', 'estimatedtimeofarrival'])) ?? $container?->shipment_date,
                    'shipping_agent' => $this->value($data, ['الوكيل', 'shippingagent', 'acenta', 'carrier']) ?: ($container?->shipping_agent ?? 'KARAKUŞ'),
                    'bill_of_lading' => $this->identifier($booking) ?: ($container?->bill_of_lading),
                    'arf_date' => $this->date($this->value($data, ['تاريخarf', 'arfdate'])) ?? $container?->arf_date,
                    'consignee_name' => $this->value($data, ['consignee', 'المستلم']) ?: $container?->consignee_name,
                    'bill_of_lading_file_links' => $this->value($data, ['billofladingfilelinks', 'billofladinglinks', 'blfilelinks']) ?: $container?->bill_of_lading_file_links,
                    'remarks' => $this->value($data, ['nejoumremarks', 'remarks', 'ملاحظات']) ?: $container?->remarks,
                    'status' => $releaseStatus === 'RELEASE' ? 'released' : ($releaseStatus === 'DRAFT' ? 'draft' : ($container?->status ?? 'draft')),
                ];
                $fieldChanges = [];
                if ($isGoogleSheet) {
                    foreach ($containerData as $field => $newValue) {
                        if ($field === 'sequence_no') continue;
                        $oldValue = $container?->getAttribute($field);
                        $oldValue = $oldValue instanceof \DateTimeInterface ? $oldValue->format('Y-m-d') : (string) ($oldValue ?? '');
                        $newDisplay = $newValue instanceof \DateTimeInterface ? $newValue->format('Y-m-d') : (string) ($newValue ?? '');
                        if ($oldValue === $newDisplay) continue;
                        $fieldChanges[] = ['field' => $field, 'label' => $this->containerSyncFieldLabel($field), 'old' => $oldValue, 'new' => $newDisplay];
                    }
                }
                if ($container) {
                    $container->update($containerData);
                    if ($fieldChanges || ! $isGoogleSheet) $updated++;
                    else $unchanged++;
                } else {
                    $defaultStatusId = ContainerStatus::where('enabled', true)->orderBy('sort_order')->orderBy('id')->value('id')
                        ?? ContainerStatus::orderBy('sort_order')->orderBy('id')->value('id');
                    $container = Container::create($containerData + ['paid_amount' => 0, 'container_status_id' => $defaultStatusId]);
                    $imported++;
                    if ($isGoogleSheet) {
                        $fieldChanges = [];
                        foreach ($containerData as $field => $value) {
                            if ($field === 'sequence_no' || $value === null || $value === '') continue;
                            $fieldChanges[] = ['field' => $field, 'label' => $this->containerSyncFieldLabel($field), 'old' => '', 'new' => (string) $value];
                        }
                    }
                }
                if ($isGoogleSheet && ($fieldChanges || $container->wasRecentlyCreated)) {
                    $syncChanges[] = ['kind' => $container->wasRecentlyCreated ? 'added' : 'updated', 'vehicle' => $number, 'stock_no' => $booking, 'vin' => null, 'changes' => $fieldChanges];
                }
                foreach (['agent' => ['أجورالوكيل', 'agentfee', 'acenta2', 'acentaucreti'], 'mip' => ['mip'], 'demurrage' => ['demurrage', 'demuraj'], 'depot' => ['المخزن', 'depot', 'depo'], 'commission' => ['العمولة', 'commission', 'komisyon'], 'customs' => ['مصروفالجمارك', 'customs', 'gumrukmasraf']] as $category => $aliases) {
                    $amount = $this->number($this->value($data, $aliases));
                    if ($amount > 0) {
                        $container->expenses()->updateOrCreate(['category' => $category, 'description' => 'Excel import'], ['amount' => $amount, 'expense_date' => $container->shipment_date ?? now(), 'currency' => $container->currency]);
                    }
                }
                $matchedFiles = [];
                foreach ($documents as $documentIndex => $document) {
                    $fileName = pathinfo($document->getClientOriginalName(), PATHINFO_FILENAME);
                    $flatName = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $fileName) ?? '');
                    $flatContainer = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $number) ?? '');
                    $flatBooking = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $booking) ?? '');
                    if (($flatContainer !== '' && str_contains($flatName, $flatContainer)) || ($flatBooking !== '' && str_contains($flatName, $flatBooking))) {
                        $matchedFiles[] = $documentIndex;
                    }
                }
                foreach ($matchedFiles as $documentIndex) {
                    if (isset($usedDocuments[$documentIndex])) {
                        continue;
                    }
                    $document = $documents[$documentIndex];
                    $usedDocuments[$documentIndex] = true;
                    $alreadyAttached = $container->attachments()->where('original_name', $document->getClientOriginalName())->where('size', $document->getSize())->exists();
                    if ($alreadyAttached) {
                        continue;
                    }
                    $storedPath = $document->store('container-attachments/'.$container->id);
                    if (! $storedPath) {
                        continue;
                    }
                    $container->attachments()->create([
                        'original_name' => $document->getClientOriginalName(),
                        'path' => $storedPath,
                        'mime_type' => $document->getMimeType() ?: 'application/pdf',
                        'size' => $document->getSize(),
                    ]);
                    $attachedDocuments++;
                }
            }
        });

        $unmatchedDocuments = count($documents) - count($usedDocuments);
        $message = "اكتمل الاستيراد: {$imported} حاوية جديدة، {$updated} تحديث، {$skipped} مكرر، {$missingContainerNo} بلا رقم حاوية، {$locked} مقفلة تم تجاوزها، {$attachedDocuments} PDF مرفق، {$unmatchedDocuments} PDF لم يطابق رقم حاوية أو حجز.";
        $this->saveSnapshot($request, $reader, 'containers');
        $report = $isGoogleSheet ? [
            'id' => now()->format('YmdHis.u'),
            'synced_at' => now()->toDateTimeString(),
            'entity' => 'containers',
            'summary' => ['added' => $imported, 'updated' => $updated, 'unchanged' => $unchanged, 'skipped' => $skipped + $missingContainerNo + $locked],
            'changes' => $syncChanges,
            'skipped_rows' => $syncSkipped,
        ] : null;
        if ($request->expectsJson()) return response()->json(['message' => $message, 'imported' => $imported, 'updated' => $updated, 'skipped' => $skipped, 'report' => $report]);

        return back()->with('success', $message);
    }

    public function vehicles(Request $request, SpreadsheetReader $reader)
    {
        [$file, , $headers, $rows] = $this->confirmedImport($request, $reader, 'vehicles');
        if (! $file) {
            $message = 'انتهت صلاحية المعاينة. ارفع الملف مرة أخرى.';
            return $request->expectsJson() ? response()->json(['message' => $message], 422) : back()->withErrors(['file' => $message]);
        }
        $choices = $request->validate(['owners' => ['sometimes', 'array'], 'owners.*' => ['integer', 'min:1']])['owners'] ?? [];
        $selected = Trader::whereIntegerInRaw('id', array_values($choices))->get()->keyBy('id');
        if (array_diff($choices, $selected->keys()->all())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['owners' => 'تغيّر أحد التجار. أعد المعاينة.']);
        }
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $unchanged = 0;
        $syncChanges = [];
        $syncSkipped = [];
        $seenVins = [];
        $isGoogleSheet = str_starts_with($file->getClientOriginalName(), 'Google Sheet -');
        foreach ($rows as $row) {
            $data = $this->map($headers, $row);
            $description = $this->value($data, ['وصف السيارة', 'وصفالسيارة', 'vehicledescription', 'vehicle', 'vehicls', 'car']);
            $vin = strtoupper(preg_replace('/[^A-HJ-NPR-Z0-9]/i', '', $this->value($data, ['رقم vin', 'رقمالvin', 'vin', 'رقمالشاصي']) ?? ''));
            $stock = $this->identifier($this->value($data, ['رقمالمخزون', 'stocknumber', 'stock', 'lot']));
            if (strlen($vin) < 11) {
                $skipped++;
                if ($isGoogleSheet) $syncSkipped[] = ['stock_no' => $stock, 'vin' => $vin, 'vehicle' => $description ?: 'سيارة غير محددة', 'reason' => 'رقم VIN فارغ أو غير صالح.'];

                continue;
            }
            if (isset($seenVins[$vin])) { $skipped++; if ($isGoogleSheet) $syncSkipped[] = ['stock_no' => $stock, 'vin' => $vin, 'vehicle' => $description ?: 'سيارة غير محددة', 'reason' => 'رقم VIN مكرر داخل الشيت.']; continue; }
            $seenVins[$vin] = true;
            $existingVehicle = Vehicle::withTrashed()->with(['trader', 'container', 'consigneeTrader'])->where('vin', $vin)->first();
            $stock ??= $existingVehicle?->stock_no;
            $stockConflict = $stock ? Vehicle::withTrashed()->where('stock_no', $stock)->when($existingVehicle, fn ($query) => $query->where('id', '!=', $existingVehicle->id))->exists() : false;
            if ($stockConflict || ($existingVehicle && $existingVehicle->trashed())) { $skipped++; if ($isGoogleSheet) $syncSkipped[] = ['stock_no' => $stock, 'vin' => $vin, 'vehicle' => $description ?: 'سيارة غير محددة', 'reason' => $existingVehicle?->trashed() ? 'السيارة محذوفة من النظام.' : 'رقم المخزون مستخدم لسيارة أخرى.']; continue; }
            $traderName = $this->value($data, ['الشركة المصدرة', 'التاجر', 'trader', 'owner', 'المالك', 'companyname']);
            $trader = isset($choices[$vin]) ? $selected[$choices[$vin]] : $existingVehicle?->trader;
            $fromFile = !$trader;
            if ($existingVehicle && $trader && !isset($choices[$vin]) && $traderName && $this->sheetTraderChanged($existingVehicle, $trader, $traderName)) {
                $trader = TraderAlias::resolve($traderName) ?? Trader::firstOrCreate(['name' => $traderName], ['opening_balance' => 0]);
                $fromFile = true;
            }
            if (!$trader && $traderName) $trader = TraderAlias::resolve($traderName);
            $trader ??= Trader::firstOrCreate(['name' => $traderName ?: 'غير محدد'], ['opening_balance' => 0]);
            $relatedChanges = [];
            $traderPhone = $this->value($data, ['هاتفالتاجر', 'رقمالهاتف', 'traderphone', 'phone']);
            if ($fromFile && $traderName && $traderPhone && ! $trader->phone) {
                $previousPhone = $trader->phone;
                $trader->update(['phone' => $traderPhone]);
                if ($isGoogleSheet) $relatedChanges[] = ['field' => 'trader_phone', 'label' => 'هاتف الشركة المصدرة', 'old' => $previousPhone, 'new' => $trader->phone];
            }
            [$descriptionMake, $descriptionModel] = $this->vehicleName($description);
            $purchasePrice = $this->value($data, ['سعرالشراء', 'purchaseprice', 'price']);
            $containerNumber = $this->identifier($this->value($data, ['رقم الحاوية', 'رقمالحاوية', 'containernumber', 'containerno', 'container', 'konteynerno']));
            $container = $containerNumber ? Container::firstOrCreate(['container_no' => $containerNumber], [
                'bill_of_lading' => $this->identifier($this->value($data, ['رقم bl', 'رقمbl', 'bl', 'billoflading', 'bookingnumber'])),
                'status' => 'draft',
            ]) : null;
            $billOfLading = $this->identifier($this->value($data, ['رقم bl', 'رقمbl', 'bl', 'billoflading', 'bookingnumber']));
            if ($container && $billOfLading && ! $container->bill_of_lading) $container->update(['bill_of_lading' => $billOfLading]);
            $releaseValue = $this->normalize((string) $this->value($data, ['الإفراج', 'الافراج', 'release', 'realese', 'releasestatus']));
            $releaseStatus = in_array($releaseValue, ['yes', 'نعم', 'released', 'release'], true) ? 'released' : (in_array($releaseValue, ['no', 'لا', 'notreleased'], true) ? 'not_released' : null);
            $approvalValue = $this->normalize((string) $this->value($data, ['موافقة التسليم', 'موافقة', 'approval', 'deliveryapproval', 'deliveryapproved', 'deliveryapprovalstatus']));
            $deliveryApproved = $approvalValue !== '' && ! in_array($approvalValue, ['no', 'لا', 'false', '0', 'غيرموافق', 'مرفوض', 'notapproved'], true);
            $vehicleData = [
                'stock_no' => $stock, 'vin' => $vin, 'trader_id' => $trader->id, 'source' => $isGoogleSheet ? 'Google Sheets - Discharge' : 'استيراد من Excel النجوم',
                'container_id' => $container && $container->vehicles()->count() < 4 ? $container->id : null,
                'lot_no' => $this->value($data, ['رقماللوت', 'lotnumber', 'lotno']),
                'make' => $this->value($data, ['الماركة', 'make', 'brand']) ?: $descriptionMake ?: 'غير محدد',
                'model' => $this->value($data, ['الموديل', 'model']) ?: $descriptionModel ?: 'غير محدد',
                'year' => $this->nullableNumber($this->value($data, ['السنة', 'year'])) ?: $this->descriptionYear($description),
                'color' => $this->value($data, ['اللون', 'color']),
                'purchase_price' => $purchasePrice !== null ? $this->number($purchasePrice) : null,
                'purchased_at' => $this->date($this->value($data, ['تاريخالشراء', 'purchasedate', 'date'])),
                'entry_date' => $this->date($this->value($data, ['تاريخالادخال', 'entrydate', 'enteredat'])),
                'container_opened_date' => $this->date($this->value($data, ['تاريخفتحالكونتير', 'تاريخفتحالحاوية', 'containeropeneddate', 'containeropendate'])),
                'border_arrival_date' => $this->date($this->value($data, ['تاريخالوصولللمعبر', 'borderarrivaldate', 'borderdate'])),
                'arrival_date' => $this->date($this->value($data, ['تاريخ الوصول إلى أربيل', 'تاريخالوصولالىاربيل', 'تاريخالوصول', 'arrivaldate', 'arrivedat', 'dateofarrivalinerbil'])),
                'bill_of_lading' => $this->identifier($this->value($data, ['رقم bl', 'رقمbl', 'bl', 'billoflading', 'bookingnumber'])),
                'release_status' => $releaseStatus,
                'crossing_point' => $this->value($data, ['crosser', 'crossingpoint', 'المعبر']),
                'destination' => $this->value($data, ['destination', 'الوجهة']),
                'consignee_name' => $this->value($data, ['الشركة المستلمة', 'companyname2', 'consignee', 'المستلم']),
                'unloaded_at' => $this->date($this->value($data, ['تاريخ التنزيل', 'تاريخالتنزيل', 'unloadingdate', 'unloadedat'])),
                'internal_driver_name' => $this->value($data, ['driver', 'اسم السائق', 'السائق']),
                'delivery_approved_at' => $deliveryApproved ? ($existingVehicle?->delivery_approved_at?->toDateString() ?? now()->toDateString()) : null,
                'delivery_approval_note' => $deliveryApproved ? ($existingVehicle?->delivery_approval_note ?: ($isGoogleSheet ? 'موافقة من Google Sheets - Discharge' : 'موافقة من Excel النجوم')) : null,
            ];
            $consignee = $vehicleData['consignee_name'];
            $sheetConsignee = $consignee ? trim($consignee) : null;
            $keepConsignee = $existingVehicle?->consigneeTrader
                && ! ($sheetConsignee && $this->sheetConsigneeChanged($existingVehicle, $existingVehicle->consigneeTrader, $sheetConsignee));
            if ($keepConsignee) {
                $consigneeTrader = $existingVehicle->consigneeTrader;
                $vehicleData['consignee_name'] = $consigneeTrader->name;
            } elseif ($consignee) {
                $phone = $this->value($data, ['رقمهاتفالمستلم', 'هاتفالمستلم', 'consigneephone', 'recipientphone', 'companyphone2', 'companyphone']);
                if (preg_match('/(?:\\+?\\d[\\d\\s().-]{6,}\\d)/u', $consignee, $match)) {
                    $phone ??= preg_replace('/[^0-9+]/', '', $match[0]);
                    $consignee = trim(preg_replace('/'.preg_quote($match[0], '/').'/u', '', $consignee), " \\t\\n\\r\\0\\x0B-–—|,;()");
                }
                $phone = $phone ? preg_replace('/[^0-9+]/', '', $phone) : null;
                if ($consignee !== '') {
                    $consigneeTrader = TraderAlias::resolve($consignee, true)
                        ?? Trader::firstOrCreate(['name' => $consignee, 'type' => 'company'], ['opening_balance' => 0, 'phone' => $phone]);
                    $previousConsigneePhone = $consigneeTrader->phone;
                    $traderUpdates = [];
                    if ($consigneeTrader->type !== 'company') $traderUpdates['type'] = 'company';
                    if ($phone && !$consigneeTrader->phone) $traderUpdates['phone'] = $phone;
                    if ($traderUpdates) $consigneeTrader->update($traderUpdates);
                    if ($isGoogleSheet && $previousConsigneePhone !== $consigneeTrader->phone) $relatedChanges[] = ['field' => 'consignee_phone', 'label' => 'هاتف الشركة المستلمة', 'old' => $previousConsigneePhone, 'new' => $consigneeTrader->phone];
                    $vehicleData['consignee_trader_id'] = $consigneeTrader->id;
                    $vehicleData['consignee_name'] = $consigneeTrader->name;
                } else {
                    $consigneeTrader = null;
                }
            } else {
                $consigneeTrader = null;
            }
            $sheetCrossing = trim((string) ($vehicleData['crossing_point'] ?? ''));
            if ($existingVehicle && $sheetCrossing !== '' && $this->crossingKept($existingVehicle, $sheetCrossing)) unset($vehicleData['crossing_point']);
            $persistedData = collect($vehicleData)->filter(fn ($value) => $value !== null && $value !== '')->all();
            if ($isGoogleSheet) {
                $fieldChanges = $relatedChanges;
                foreach ($persistedData as $field => $newValue) {
                    $oldValue = $existingVehicle?->getAttribute($field);
                    $oldDisplay = $this->syncDisplayValue($field, $oldValue, $existingVehicle, null, null, null);
                    $newDisplay = $this->syncDisplayValue($field, $newValue, $existingVehicle, $trader, $container, $consigneeTrader);
                    if ($existingVehicle && $oldDisplay === $newDisplay) continue;
                    $fieldChanges[] = [
                        'field' => $field,
                        'label' => $this->syncFieldLabel($field),
                        'old' => $oldDisplay,
                        'new' => $newDisplay,
                    ];
                }
            }
            if ($traderName) $persistedData['sheet_trader_name'] = trim($traderName);
            if ($sheetConsignee) $persistedData['sheet_consignee_name'] = $sheetConsignee;
            if ($sheetCrossing !== '') $persistedData['sheet_crossing_name'] = $sheetCrossing;
            if ($existingVehicle) {
                $existingVehicle->update($persistedData);
                $updated++;
                if ($isGoogleSheet) {
                    if ($fieldChanges) $syncChanges[] = ['kind' => 'updated', 'stock_no' => $stock, 'vin' => $vin, 'vehicle' => $description ?: trim($existingVehicle->make.' '.$existingVehicle->model), 'changes' => $fieldChanges];
                    else $unchanged++;
                }
            } else {
                Vehicle::create($persistedData);
                $imported++;
                if ($isGoogleSheet) $syncChanges[] = ['kind' => 'added', 'stock_no' => $stock, 'vin' => $vin, 'vehicle' => $description ?: trim(($vehicleData['make'] ?? '').' '.($vehicleData['model'] ?? '')), 'changes' => $fieldChanges];
            }
        }

        $this->saveSnapshot($request, $reader, 'vehicles');
        $message = "تم استيراد {$imported} سيارة جديدة، وتحديث {$updated} سيارة، وتجاوز {$skipped} صف غير صالح أو مكرر.";
        $syncReport = $isGoogleSheet ? [
            'id' => now()->format('YmdHis.u'),
            'synced_at' => now()->toDateTimeString(),
            'summary' => ['added' => $imported, 'updated' => count(array_filter($syncChanges, fn ($item) => $item['kind'] === 'updated')), 'unchanged' => $unchanged, 'skipped' => $skipped],
            'changes' => $syncChanges,
            'skipped_rows' => $syncSkipped,
        ] : null;
        if ($request->expectsJson()) return response()->json(['message' => $message, 'imported' => $imported, 'updated' => $updated, 'skipped' => $skipped, 'report' => $syncReport]);

        return back()->with('success', $message);
    }

    /** The crossing was set here (e.g. forced from a file) and the sheet still says what it said last time, so the system's value stays. */
    private function crossingKept(Vehicle $vehicle, string $sheetCrossing): bool
    {
        return filled($vehicle->crossing_point) && $vehicle->sheet_crossing_name !== null
            && CrossingLocationResolver::sameName($vehicle->sheet_crossing_name, $sheetCrossing)
            && ! CrossingLocationResolver::sameName($vehicle->crossing_point, $sheetCrossing);
    }

    private function sheetTraderChanged(Vehicle $vehicle, Trader $current, string $sheetName): bool
    {
        return $this->sheetNameChanged($vehicle->sheet_trader_name, $current, $sheetName);
    }

    private function sheetConsigneeChanged(Vehicle $vehicle, Trader $current, string $sheetName): bool
    {
        return $this->sheetNameChanged($vehicle->sheet_consignee_name, $current, $sheetName, true);
    }

    /** Whether the sheet now names someone else than the last time (or, for old rows, than the current account). */
    private function sheetNameChanged(?string $lastSeen, Trader $current, string $sheetName, bool $companyOnly = false): bool
    {
        $key = TraderAlias::keyFor($sheetName);
        if ($lastSeen !== null) return TraderAlias::keyFor($lastSeen) !== $key;

        return $key !== TraderAlias::keyFor($current->name) && TraderAlias::resolve($sheetName, $companyOnly)?->id !== $current->id;
    }

    private function containerSyncFieldLabel(string $field): string
    {
        return [
            'container_no' => 'رقم الحاوية', 'shipment_date' => 'تاريخ الوصول المتوقع',
            'shipping_agent' => 'وكيل الشحن', 'bill_of_lading' => 'رقم الحجز / BL',
            'arf_date' => 'تاريخ ARF', 'status' => 'حالة الإفراج', 'consignee_name' => 'المستلم',
            'bill_of_lading_file_links' => 'روابط مستندات BL', 'remarks' => 'ملاحظات الشيت',
        ][$field] ?? $field;
    }

    private function syncDisplayValue(string $field, mixed $value, ?Vehicle $existingVehicle, ?Trader $trader, ?Container $container, ?Trader $consigneeTrader): ?string
    {
        if ($value === null || $value === '') return null;
        if ($value instanceof \DateTimeInterface) return $value->format('Y-m-d');

        return match ($field) {
            'trader_id' => $trader?->name ?? $existingVehicle?->trader?->name ?? (string) $value,
            'container_id' => $container?->container_no ?? $existingVehicle?->container?->container_no ?? (string) $value,
            'consignee_trader_id' => $consigneeTrader?->name ?? $existingVehicle?->consigneeTrader?->name ?? (string) $value,
            'release_status' => match ((string) $value) { 'released' => 'مفرج عنها', 'not_released' => 'غير مفرج عنها', default => (string) $value },
            default => trim((string) $value),
        };
    }

    private function syncFieldLabel(string $field): string
    {
        return [
            'stock_no' => 'رقم المخزون', 'vin' => 'رقم VIN', 'trader_id' => 'الشركة المصدرة', 'source' => 'مصدر البيانات',
            'container_id' => 'رقم الحاوية', 'lot_no' => 'رقم اللوت', 'make' => 'الماركة', 'model' => 'الموديل', 'year' => 'السنة',
            'color' => 'اللون', 'purchase_price' => 'سعر الشراء', 'purchased_at' => 'تاريخ الشراء', 'entry_date' => 'تاريخ الإدخال',
            'container_opened_date' => 'تاريخ فتح الحاوية', 'border_arrival_date' => 'تاريخ الوصول إلى المعبر', 'arrival_date' => 'تاريخ الوصول إلى أربيل',
            'bill_of_lading' => 'رقم BL', 'release_status' => 'الإفراج', 'crossing_point' => 'المعبر', 'destination' => 'الوجهة',
            'consignee_name' => 'الشركة المستلمة', 'consignee_trader_id' => 'حساب الشركة المستلمة', 'unloaded_at' => 'تاريخ التنزيل',
            'internal_driver_name' => 'السائق', 'delivery_approved_at' => 'تاريخ موافقة التسليم', 'delivery_approval_note' => 'ملاحظة الموافقة',
            'trader_phone' => 'هاتف الشركة المصدرة', 'consignee_phone' => 'هاتف الشركة المستلمة',
        ][$field] ?? $field;
    }

    private function confirmedImport(Request $request, SpreadsheetReader $reader, string $type): array
    {
        // The browser resends the file that was previewed so confirmation does not
        // depend on a session or local temporary file being shared across servers.
        if ($request->hasFile('file')) {
            $validated = $request->validate([
                'file' => $request->boolean('google_sheet_source') ? ['required', 'file', 'max:10240'] : ['required', 'file', 'mimes:xlsx,csv', 'max:10240'],
                'documents' => ['nullable', 'array', 'max:20'],
                'documents.*' => ['file', 'mimes:pdf', 'max:20480'],
            ]);
            $file = $validated['file'];
            $rows = $reader->rows($file->getRealPath(), $file->getClientOriginalExtension());
            [$headers, $dataRows] = $type === 'containers' ? $this->containerTable($rows) : $this->vehicleTable($rows);
            $documents = $validated['documents'] ?? [];
            $request->session()->put('spreadsheet-import.last-confirmed', [
                'type' => $type,
                'name' => $file->getClientOriginalName(),
                'headers' => $headers,
                'rows' => $dataRows,
            ]);

            return [$file, $documents, $headers, $dataRows];
        }

        $token = $request->validate(['preview_token' => ['required', 'regex:/^[A-Za-z0-9]{40}$/']])['preview_token'];
        $key = 'spreadsheet-import.'.$token;
        $preview = $request->session()->get($key);
        if (! is_array($preview) || ($preview['type'] ?? null) !== $type || empty($preview['path']) || ! Storage::disk('local')->exists($preview['path'])) {
            $metadataPath = 'import-previews/'.$token.'.json';
            if (! Storage::disk('local')->exists($metadataPath)) return [null, [], [], []];
            $preview = json_decode(Storage::disk('local')->get($metadataPath), true);
            $expiresAt = now()->subHours(24)->timestamp;
            if (! is_array($preview) || ($preview['type'] ?? null) !== $type || ! is_string($preview['path'] ?? null) || ! is_string($preview['extension'] ?? null)
                || ! str_starts_with($preview['path'], 'import-previews/'.$token.'.')
                || (int) ($preview['created_at'] ?? 0) < $expiresAt || ! Storage::disk('local')->exists($preview['path'])) {
                return [null, [], [], []];
            }
        }
        $request->session()->forget($key);
        // Drop the files of previews that were never confirmed. The "last-confirmed" record is not a
        // preview (it has no file), and must never be mistaken for one.
        foreach (array_diff_key($request->session()->get('spreadsheet-import', []), [$token => true, 'last-confirmed' => true]) as $oldPreview) {
            if (! is_array($oldPreview) || ! is_string($oldPreview['path'] ?? null) || ! str_starts_with($oldPreview['path'], 'import-previews/')) continue;
            Storage::disk('local')->delete($oldPreview['path']);
            foreach ($oldPreview['documents'] ?? [] as $document) Storage::disk('local')->delete($document['path'] ?? '');
        }
        if (! is_file(Storage::disk('local')->path($preview['path']))) return [null, [], [], []];
        $file = new \Illuminate\Http\UploadedFile(Storage::disk('local')->path($preview['path']), $preview['name'], null, null, true);
        $rows = $reader->rows($file->getRealPath(), $preview['extension']);
        [$headers, $dataRows] = $type === 'containers' ? $this->containerTable($rows) : $this->vehicleTable($rows);
        $request->session()->put('spreadsheet-import.last-confirmed', ['type' => $type, 'name' => $preview['name'], 'headers' => $headers, 'rows' => $dataRows]);
        $documents = [];
        foreach ($preview['documents'] ?? [] as $document) {
            if (Storage::disk('local')->exists($document['path'])) {
                $documents[] = new \Illuminate\Http\UploadedFile(Storage::disk('local')->path($document['path']), $document['name'], $document['mime'], null, true);
            }
        }
        Storage::disk('local')->delete($preview['path']);
        Storage::disk('local')->delete('import-previews/'.$token.'.json');
        Storage::disk('local')->deleteDirectory('import-previews/'.$token);

        return [$file, $documents, $headers, $dataRows];
    }

    private function saveSnapshot(Request $request, SpreadsheetReader $reader, string $type): void
    {
        if (! Schema::hasTable('spreadsheet_import_snapshots')) return;
        $preview = $request->session()->get('spreadsheet-import.last-confirmed');
        if (! $preview || $preview['type'] !== $type) return;
        DB::table('spreadsheet_import_snapshots')->updateOrInsert(
            ['type' => $type, 'file_key' => hash('sha256', mb_strtolower($preview['name']))],
            ['file_name' => $preview['name'], 'headers' => json_encode($preview['headers'], JSON_UNESCAPED_UNICODE), 'rows' => json_encode($preview['rows'], JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()],
        );
        $request->session()->forget('spreadsheet-import.last-confirmed');
    }

    private function vehicleTable(array $rows): array
    {
        while ($rows !== [] && collect(reset($rows))->every(fn ($value) => trim((string) $value) === '')) {
            unset($rows[array_key_first($rows)]);
        }

        $first = reset($rows) ?: [];
        $normalized = collect($first)->map(fn ($value) => $this->normalize((string) $value));
        if ($normalized->contains(fn ($value) => in_array($value, ['vin', 'رقمvin', 'رقمالvin', 'رقمالشاصي', 'stocknumber', 'رقمالمخزون'], true) || ($value === 'vehicls' && $normalized->contains('companyname')))) {
            [$headers, $dataRows] = $this->table($rows);
            $dataRows = array_filter(
                $dataRows,
                fn ($row) => ! (mb_strtoupper(trim((string) ($row[2] ?? ''))) === 'VEHICLS'
                    && mb_strtoupper(trim((string) ($row[3] ?? ''))) === 'VIN'),
            );
            return [$headers, array_values($dataRows), array_keys($dataRows)];
        }

        return [['vehicledescription', 'vin', 'year', 'stocknumber', 'containernumber', 'trader'], array_values($rows), array_keys($rows)];
    }

    private function containerTable(array $rows): array
    {
        while ($rows !== [] && collect(reset($rows))->every(fn ($value) => trim((string) $value) === '')) {
            unset($rows[array_key_first($rows)]);
        }
        $first = reset($rows) ?: [];
        $normalized = collect($first)->map(fn ($value) => $this->normalize((string) $value));
        $knownHeaders = ['bookingnumber', 'containernumber', 'consignee', 'blstatus', 'billofladingfilelinks', 'eta', 'nejoumremarks'];
        if ($normalized->intersect($knownHeaders)->count() >= 2) {
            [$headers, $dataRows] = $this->table($rows);
            $dataRows = array_filter($dataRows, fn ($row) => collect($row)->contains(fn ($value) => trim((string) $value) !== ''));
            return [$headers, array_values($dataRows), array_keys($dataRows)];
        }

        throw new \RuntimeException('لم أتعرف على عناوين ملف الحاويات. الأعمدة المتوقعة: Booking Number, Container Number, Consignee, BL STATUS, Bill of Lading file Links, ETA.');
    }

    private function table(array $rows): array
    {
        $headers = [];
        $seen = [];
        $headerRow = reset($rows) ?: [];
        if ($rows) unset($rows[array_key_first($rows)]);
        while ($headerRow !== [] && trim((string) end($headerRow)) === '') array_pop($headerRow);
        foreach ($headerRow as $header) {
            $normalized = $this->normalize((string) $header);
            $seen[$normalized] = ($seen[$normalized] ?? 0) + 1;
            $headers[] = $normalized.($seen[$normalized] > 1 ? $seen[$normalized] : '');
        }
        while ($headers !== [] && end($headers) === '') array_pop($headers);
        $width = count($headers);
        $rows = array_map(fn ($row) => array_slice($row, 0, $width), $rows);

        return [$headers, $rows];
    }

    private function map(array $headers, array $row): array
    {
        $result = [];
        foreach ($headers as $index => $header) {
            $result[$header] = trim((string) ($row[$index] ?? ''));
        }

        return $result;
    }

    private function normalize(string $value): string
    {
        return Str::of($value)->lower()->replace([' ', '_', '-', '/', '.', 'ı', 'i̇', 'ö', 'ü', 'ş', 'ç', 'ğ'], ['', '', '', '', '', 'i', 'i', 'o', 'u', 's', 'c', 'g'])->toString();
    }

    private function value(array $data, array $aliases): ?string
    {
        foreach ($aliases as $alias) {
            $value = $data[$this->normalize($alias)] ?? null;
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function number(?string $value): float
    {
        return (float) preg_replace('/[^0-9.\-]/', '', str_replace(',', '.', $value ?? '0'));
    }

    private function nullableNumber(?string $value): ?int
    {
        return $value !== null && $value !== '' ? (int) $this->number($value) : null;
    }

    private function identifier(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }
        $value = trim($value);

        return preg_match('/^[0-9]+(?:\.[0-9]+)?E\+?[0-9]+$/i', $value)
            ? sprintf('%.0f', (float) $value)
            : preg_replace('/\.0$/', '', $value);
    }

    private function vehicleName(?string $description): array
    {
        $name = trim((string) $description);
        $name = preg_replace('/^\d{4}\s+/', '', $name) ?? $name;
        $parts = preg_split('/\s+/', $name, 2) ?: [];

        return [$parts[0] ?? null, $parts[1] ?? null];
    }

    private function descriptionYear(?string $description): ?int
    {
        return preg_match('/^(19|20|21)\d{2}\b/', trim((string) $description), $match) ? (int) $match[0] : null;
    }

    private function date(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        $value = trim(str_replace("\u{00A0}", '', $value));
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $match)) {
            return Carbon::create((int) $match[1], (int) $match[2], (int) $match[3])->toDateString();
        }
        if (is_numeric($value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $value))->toDateString();
        }
        try {
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $value, $match)) {
                $day = (int) $match[1]; $month = (int) $match[2]; $year = (int) $match[3];
                return checkdate($month, $day, $year) ? Carbon::create($year, $month, $day)->toDateString() : null;
            }

            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
