<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ContainerController;
use App\Http\Controllers\ContainerStatusController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RoadShipmentController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SpreadsheetImportController;
use App\Http\Controllers\TraderController;
use App\Http\Controllers\TransportReceiptController;
use App\Http\Controllers\VehicleBulkLocationController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleAttachmentController;
use App\Http\Controllers\GarageController;
use App\Http\Controllers\ImageKitController;
use App\Http\Controllers\VehicleMessageLogController;
use App\Http\Controllers\VehicleMessageController;
use App\Http\Controllers\VehicleLocationController;
use App\Http\Controllers\VehicleVinController;
use App\Http\Controllers\DocumentScanController;
use Illuminate\Support\Facades\Route;

// Auth routes — no middleware
Route::get('/login', [AuthController::class, 'login'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'store'])->name('login.store')->middleware('guest');

// Public track page
Route::get('/track', [TrackController::class, 'index'])->name('track');
Route::post('/track/activity', [TrackController::class, 'activity'])->middleware('throttle:120,1');
Route::post('/track', [TrackController::class, 'lookup'])->middleware('throttle:30,1')->name('track.lookup');

// Protected routes
// API token management handled inside auth group
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('auth.logout');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/branding/logo', [SettingsController::class, 'logo'])->name('branding.logo');
    Route::get('/api/dashboard/search', [DashboardController::class, 'search'])->name('api.dashboard.search');
    Route::get('/api/imagekit/upload-auth', [ImageKitController::class, 'uploadAuth'])->middleware('throttle:30,1')->name('api.imagekit.upload-auth');

    Route::get('/garages', [GarageController::class, 'index'])->name('garages.index');
    Route::put('/garages/assign', [GarageController::class, 'assign'])->name('garages.assign');
    Route::get('/garages/export', [GarageController::class, 'export'])->name('garages.export');
    Route::put('/garages/{vehicle}/note', [GarageController::class, 'note'])->whereNumber('vehicle')->name('garages.note');
    Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
    Route::post('/vehicles/bulk-location/preview', [VehicleBulkLocationController::class, 'preview'])->name('vehicles.bulk-location.preview');
    Route::post('/vehicles/company-report', \App\Http\Controllers\VehicleCompanyReportController::class);
    Route::post('/vehicles/bulk-location/notify', [VehicleBulkLocationController::class, 'notify'])->name('vehicles.bulk-location.notify');
    Route::post('/vehicles/bulk-location', [VehicleBulkLocationController::class, 'apply'])->name('vehicles.bulk-location.apply');
    Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
    Route::put('/vehicles/bulk-location', [VehicleController::class, 'bulkUpdateLocation'])->name('vehicles.bulk-location');
    Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
    Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');
    Route::post('/vehicles/{vehicle}/restore', [VehicleController::class, 'restore'])->name('vehicles.restore');
    Route::post('/vehicles/{vehicle}/attachments', [VehicleAttachmentController::class, 'store'])->name('vehicles.attachments.store');
    Route::post('/vehicles/{vehicle}/attachments/file', [VehicleAttachmentController::class, 'storeLocal'])->name('vehicles.attachments.file');
    Route::get('/vehicles/{vehicle}/attachments/{attachment}', [VehicleAttachmentController::class, 'show'])->withTrashed()->name('vehicles.attachments.show');
    Route::delete('/vehicles/{vehicle}/attachments/{attachment}', [VehicleAttachmentController::class, 'destroy'])->name('vehicles.attachments.destroy');
    Route::put('/vehicles/{vehicle}/trader', [VehicleController::class, 'updateTrader'])->name('vehicles.trader.update');
    Route::put('/vehicles/{vehicle}/consignee-trader', [VehicleController::class, 'updateConsigneeTrader'])->name('vehicles.consignee-trader.update');
    Route::put('/vehicles/{vehicle}/delivery-approval', [VehicleController::class, 'updateDeliveryApproval'])->name('vehicles.delivery-approval.update');
    Route::post('/vehicles/{vehicle}/transport-receipts', [TransportReceiptController::class, 'store'])->name('vehicles.transport-receipts.store');
    Route::get('/transport-receipts/{transportReceipt}', [TransportReceiptController::class, 'show'])->name('transport-receipts.show');
    Route::post('/vehicles/import', [SpreadsheetImportController::class, 'vehicles'])->name('vehicles.import');
    Route::post('/vehicles/import/preview', [SpreadsheetImportController::class, 'previewVehicles'])->name('vehicles.import.preview');
    Route::post('/vehicles/import/google-preview', [SpreadsheetImportController::class, 'previewGoogleVehicles'])->name('vehicles.import.google-preview');
    Route::get('/api/vehicles/vin/{vin}', VehicleVinController::class)->name('api.vehicles.vin');
    Route::post('/api/documents/scan', DocumentScanController::class)->name('api.documents.scan');
    Route::post('/api/documents/import', [DocumentScanController::class, 'store'])->name('api.documents.import');
    Route::post('/vehicles/{vehicle}/message-logs', [VehicleMessageLogController::class, 'store'])->name('vehicles.message-logs.store');
    Route::post('/vehicles/{vehicle}/send-message', VehicleMessageController::class)->name('vehicles.send-message');
    Route::put('/vehicles/{vehicle}/location', [VehicleLocationController::class, 'change'])->name('vehicles.location');
    Route::put('/vehicle-message-logs/{vehicleMessageLog}/reply', [VehicleMessageLogController::class, 'updateReply'])->name('vehicle-message-logs.reply');

    Route::get('/traders', [TraderController::class, 'index'])->name('traders.index');
    Route::post('/traders', [TraderController::class, 'store'])->name('traders.store');
    Route::delete('/traders/{trader}', [TraderController::class, 'destroy'])->name('traders.destroy');
    Route::put('/traders/{trader}', [TraderController::class, 'update'])->name('traders.update');
    Route::put('/traders/{trader}/phone', [TraderController::class, 'updatePhone'])->name('traders.phone');
    Route::post('/traders/{trader}/merge', [TraderController::class, 'merge'])->name('traders.merge');

    Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::get('/purchases/export', [PurchaseController::class, 'export'])->name('purchases.export');

    Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
    Route::put('/vehicles/{vehicle}/sale', [SaleController::class, 'sell'])->name('vehicles.sale.update');
    Route::post('/vehicles/{vehicle}/sale-payments', [SaleController::class, 'addPayment'])->name('vehicles.sale-payments.store');

    Route::get('/containers', [ContainerController::class, 'index'])->name('containers.index');
    Route::post('/containers', [ContainerController::class, 'store'])->name('containers.store');
    Route::post('/containers/import', [SpreadsheetImportController::class, 'containers'])->name('containers.import');
    Route::post('/containers/import/preview', [SpreadsheetImportController::class, 'previewContainers'])->name('containers.import.preview');
    Route::post('/containers/import/google-preview', [SpreadsheetImportController::class, 'previewGoogleContainers'])->name('containers.import.google-preview');
    Route::post('/containers/bulk-status/preview', [ContainerController::class, 'previewBulkStatus'])->name('containers.bulk-status.preview');
    Route::post('/containers/bulk-status', [ContainerController::class, 'applyBulkStatus'])->name('containers.bulk-status');
    Route::put('/containers/{container}', [ContainerController::class, 'update'])->name('containers.update');
    Route::put('/containers/{container}/operational-status', [ContainerController::class, 'updateOperationalStatus'])->name('containers.operational-status');
    Route::get('/containers/{container}', [ContainerController::class, 'show'])->name('containers.show');
    Route::post('/containers/{container}/vehicles', [ContainerController::class, 'attachVehicle'])->name('containers.vehicles.store');
    Route::delete('/containers/{container}/vehicles/{vehicle}', [ContainerController::class, 'detachVehicle'])->name('containers.vehicles.destroy');
    Route::post('/containers/{container}/expenses', [ContainerController::class, 'addExpense'])->name('containers.expenses.store');
    Route::post('/containers/{container}/attachments', [ContainerController::class, 'addAttachment'])->name('containers.attachments.store');
    Route::post('/containers/{container}/attachments/file', [ContainerController::class, 'addLocalAttachment'])->name('containers.attachments.file');
    Route::get('/containers/{container}/attachments/{attachment}', [ContainerController::class, 'downloadAttachment'])->name('containers.attachments.download');
    Route::delete('/containers/{container}/attachments/{attachment}', [ContainerController::class, 'destroyAttachment'])->name('containers.attachments.destroy');
    Route::post('/containers/{container}/allocate', [ContainerController::class, 'allocate'])->name('containers.allocate');

    Route::get('/road-shipments', [RoadShipmentController::class, 'index'])->name('road-shipments.index');
    Route::post('/road-batches/report', [\App\Http\Controllers\RoadBatchController::class, 'report']);
    Route::post('/road-batches/{batch}/load', [\App\Http\Controllers\RoadBatchController::class, 'load']);
    Route::post('/road-shipments', [RoadShipmentController::class, 'store'])->name('road-shipments.store');
    Route::get('/road-shipments/{roadShipment}', [RoadShipmentController::class, 'show'])->name('road-shipments.show');
    Route::put('/road-shipments/{roadShipment}', [RoadShipmentController::class, 'update'])->name('road-shipments.update');
    Route::post('/road-shipments/{roadShipment}/vehicles', [RoadShipmentController::class, 'attachVehicle'])->name('road-shipments.vehicles.store');
    Route::delete('/road-shipments/{roadShipment}/vehicles/{vehicle}', [RoadShipmentController::class, 'detachVehicle'])->name('road-shipments.vehicles.destroy');
    Route::post('/road-shipments/{roadShipment}/expenses', [RoadShipmentController::class, 'addExpense'])->name('road-shipments.expenses.store');
    Route::post('/road-shipments/{roadShipment}/allocate', [RoadShipmentController::class, 'allocate'])->name('road-shipments.allocate');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/tracking-activity', fn () => \Inertia\Inertia::render('TrackingActivity/Index'))->name('tracking-activity');
    Route::post('/tracking-activity/history', [TrackController::class, 'history']);
    Route::delete('/tracking-activity/log', [TrackController::class, 'resetLog']);
    Route::get('/settings/tracking-activity', [TrackController::class, 'recent']);
    Route::post('/settings/tracking-activity/download', [TrackController::class, 'download']);
    Route::post('/settings/garages', [GarageController::class, 'store'])->name('settings.garages.store');
    Route::put('/settings/garages/{garage}', [GarageController::class, 'update'])->name('settings.garages.update');
    Route::put('/settings/tracking-admins', [SettingsController::class, 'updateTrackingAdmins'])->name('settings.tracking-admins');
    Route::put('/settings/app-name', [SettingsController::class, 'updateAppName'])->name('settings.app-name');
    Route::post('/settings/api-token/regenerate', [SettingsController::class, 'regenerateApiToken'])->name('settings.api-token.regenerate');
    Route::post('/settings/logo', [SettingsController::class, 'uploadLogo'])->name('settings.logo');
    Route::put('/settings/imagekit', [SettingsController::class, 'updateImageKit'])->name('settings.imagekit');
    Route::put('/settings/google-sheets', [SettingsController::class, 'updateGoogleSheets'])->name('settings.google-sheets');
    Route::post('/settings/google-sheets/sync', [SettingsController::class, 'syncGoogleSheets'])->name('settings.google-sheets.sync');
    Route::post('/settings/migrations', [SettingsController::class, 'runMigrations'])->name('settings.migrations');
    Route::post('/settings/error-log/clear', [SettingsController::class, 'clearErrorLog'])->name('settings.error-log.clear');
    Route::post('/settings/vehicle-locations', [VehicleLocationController::class, 'store'])->name('settings.vehicle-locations.store');
    Route::put('/settings/vehicle-locations/{vehicleLocation}', [VehicleLocationController::class, 'update'])->name('settings.vehicle-locations.update');
    Route::post('/settings/container-statuses', [ContainerStatusController::class, 'store'])->name('settings.container-statuses.store');
    Route::put('/settings/container-statuses/{containerStatus}', [ContainerStatusController::class, 'update'])->name('settings.container-statuses.update');
    Route::put('/settings/wa-queue', [SettingsController::class, 'updateWaQueue'])->name('settings.wa-queue');
    Route::post('/settings/wa-queue/test', [SettingsController::class, 'testWaQueue'])->name('settings.wa-queue.test');
    Route::put('/settings/vehicle-message-templates', [SettingsController::class, 'updateVehicleMessageTemplates'])->name('settings.vehicle-message-templates');
    Route::put('/settings/erbil-arrival-message-templates', [SettingsController::class, 'updateErbilArrivalTemplates'])->name('settings.erbil-arrival-message-templates');

    foreach (['expenses', 'accounting', 'ledger', 'reports'] as $page) {
        Route::get('/'.$page, fn () => inertia('Placeholder', ['section' => $page]))->name($page.'.index');
    }
});



