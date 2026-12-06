<?php

namespace App\Console\Commands;

use App\Http\Controllers\SpreadsheetImportController;
use App\Services\GoogleSheetsService;
use App\Services\SpreadsheetReader;
use Illuminate\Console\Command;
use Throwable;

class SyncGoogleSheetVehicles extends Command
{
    protected $signature = 'google-sheets:sync-vehicles {--force : Run now even if the configured interval has not passed}';

    protected $description = 'Synchronize vehicles from the configured Google Sheets Discharge tab';

    public function handle(GoogleSheetsService $googleSheets, SpreadsheetReader $reader, SpreadsheetImportController $importer): int
    {
        if (! $this->option('force') && ! $googleSheets->syncIsDue()) {
            $this->info('Google Sheets sync is disabled or not due yet.');
            return self::SUCCESS;
        }

        try {
            $result = $importer->syncGoogleVehicles($googleSheets, $reader);
            $message = $result['message'] ?? 'تمت المزامنة.';
            $googleSheets->recordSync($message, true, $result['report'] ?? null);
            $this->info($message);
            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $googleSheets->recordSync($exception->getMessage(), false);
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
