<?php

use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MonitoringAnalyticsController;
use App\Http\Controllers\ProcurementReceiptController;
use App\Http\Controllers\RequisitionDistributionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UnitStockController;
use App\Http\Controllers\WarehouseStockController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/auth/quick-switch', [AuthController::class, 'quickSwitch'])->name('auth.quick-switch');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function (): void {
    // 1. Dashboard & Role Workspace
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/workspace/chat', [WorkspaceController::class, 'storeMessage'])->name('workspace.chat.store');
    Route::post('/workspace/tasks', [WorkspaceController::class, 'storeTask'])->name('workspace.tasks.store');
    Route::post('/workspace/tasks/{task}/toggle', [WorkspaceController::class, 'toggleTask'])->name('workspace.tasks.toggle');

    // 2. Master Data
    Route::prefix('master')->name('master.')->group(function (): void {
        Route::get('/items', [MasterDataController::class, 'items'])
            ->middleware('role:admin,kepala_logistik,petugas_gudang,petugas_pengadaan,manajemen,auditor')
            ->name('items');
        Route::post('/items', [MasterDataController::class, 'storeItem'])
            ->middleware('role:admin,kepala_logistik')
            ->name('items.store');
        Route::post('/items/{item}/toggle', [MasterDataController::class, 'toggleItemStatus'])
            ->middleware('role:admin,kepala_logistik')
            ->name('items.toggle');

        Route::get('/categories-units', [MasterDataController::class, 'categoriesAndUnits'])
            ->middleware('role:admin,kepala_logistik,manajemen,auditor')
            ->name('categories-units');
        Route::post('/categories', [MasterDataController::class, 'storeCategory'])
            ->middleware('role:admin,kepala_logistik')
            ->name('categories.store');
        Route::post('/units', [MasterDataController::class, 'storeUnit'])
            ->middleware('role:admin,kepala_logistik')
            ->name('units.store');

        Route::get('/suppliers', [MasterDataController::class, 'suppliers'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan,manajemen,auditor')
            ->name('suppliers');
        Route::post('/suppliers', [MasterDataController::class, 'storeSupplier'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan')
            ->name('suppliers.store');

        Route::get('/warehouses', [MasterDataController::class, 'warehouses'])
            ->middleware('role:admin,kepala_logistik,petugas_gudang,manajemen,auditor')
            ->name('warehouses');
        Route::post('/warehouses', [MasterDataController::class, 'storeWarehouse'])
            ->middleware('role:admin,kepala_logistik')
            ->name('warehouses.store');
        Route::post('/warehouse-locations', [MasterDataController::class, 'storeWarehouseLocation'])
            ->middleware('role:admin,kepala_logistik')
            ->name('warehouse-locations.store');

        Route::get('/hospital-units', [MasterDataController::class, 'hospitalUnits'])
            ->middleware('role:admin,kepala_logistik,manajemen,auditor')
            ->name('hospital-units');
        Route::post('/hospital-units', [MasterDataController::class, 'storeHospitalUnit'])
            ->middleware('role:admin,kepala_logistik')
            ->name('hospital-units.store');

        Route::get('/parameters', [MasterDataController::class, 'parameters'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan,manajemen,auditor')
            ->name('parameters');
        Route::post('/parameters', [MasterDataController::class, 'storeParameter'])
            ->middleware('role:admin,kepala_logistik')
            ->name('parameters.store');

        Route::get('/prices', [MasterDataController::class, 'prices'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan,manajemen,auditor')
            ->name('prices');
        Route::post('/prices/{item}/update', [MasterDataController::class, 'updatePrice'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan')
            ->name('prices.update');
    });

    // 3. Permintaan Barang, Distribusi & Retur
    Route::get('/requisitions', [RequisitionDistributionController::class, 'requisitions'])->name('requisitions.index');
    Route::post('/requisitions', [RequisitionDistributionController::class, 'storeRequisition'])
        ->middleware('role:admin,kepala_logistik,kepala_unit,petugas_unit')
        ->name('requisitions.store');
    Route::post('/requisitions/{requisition}/submit', [RequisitionDistributionController::class, 'submitRequisition'])
        ->middleware('role:admin,kepala_logistik,kepala_unit,petugas_unit')
        ->name('requisitions.submit');
    Route::post('/requisitions/{requisition}/decide', [RequisitionDistributionController::class, 'decideRequisition'])
        ->middleware('role:admin,kepala_logistik,kepala_unit')
        ->name('requisitions.decide');
    Route::post('/requisitions/{requisition}/cancel', [RequisitionDistributionController::class, 'cancelRequisition'])
        ->middleware('role:admin,kepala_logistik,kepala_unit,petugas_unit')
        ->name('requisitions.cancel');

    Route::get('/distributions', [RequisitionDistributionController::class, 'distributions'])->name('distributions.index');
    Route::post('/distributions/{requisition}/pick-dispatch', [RequisitionDistributionController::class, 'pickAndDispatch'])
        ->middleware('role:admin,kepala_logistik,petugas_gudang')
        ->name('distributions.pick-dispatch');
    Route::post('/distributions/{delivery}/confirm', [RequisitionDistributionController::class, 'confirmDelivery'])
        ->middleware('role:admin,kepala_logistik,kepala_unit,petugas_unit')
        ->name('distributions.confirm');

    Route::get('/returns', [RequisitionDistributionController::class, 'returns'])->name('returns.index');
    Route::post('/returns', [RequisitionDistributionController::class, 'storeReturn'])
        ->middleware('role:admin,kepala_logistik,petugas_gudang,kepala_unit,petugas_unit')
        ->name('returns.store');
    Route::post('/returns/{returnOrder}/complete', [RequisitionDistributionController::class, 'completeReturn'])
        ->middleware('role:admin,kepala_logistik,petugas_gudang')
        ->name('returns.complete');

    // 4. Pengadaan & Penerimaan
    Route::prefix('procurement')->name('procurement.')->middleware('role:admin,kepala_logistik,petugas_pengadaan,manajemen,auditor')->group(function (): void {
        Route::get('/planning', [ProcurementReceiptController::class, 'planning'])->name('planning');
        Route::post('/planning/generate-pr', [ProcurementReceiptController::class, 'generatePrFromRecommendations'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan')
            ->name('planning.generate-pr');

        Route::get('/prs', [ProcurementReceiptController::class, 'prs'])->name('prs');
        Route::post('/prs', [ProcurementReceiptController::class, 'storePr'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan')
            ->name('prs.store');
        Route::post('/prs/{pr}/approve', [ProcurementReceiptController::class, 'approvePr'])
            ->middleware('role:admin,kepala_logistik')
            ->name('prs.approve');

        Route::get('/pos', [ProcurementReceiptController::class, 'pos'])->name('pos');
        Route::post('/pos', [ProcurementReceiptController::class, 'storePo'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan')
            ->name('pos.store');
        Route::post('/pos/{po}/followup', [ProcurementReceiptController::class, 'updatePoFollowup'])
            ->middleware('role:admin,kepala_logistik,petugas_pengadaan')
            ->name('pos.followup');
    });

    Route::get('/receipts', [ProcurementReceiptController::class, 'receipts'])
        ->middleware('role:admin,kepala_logistik,petugas_gudang,manajemen,auditor')
        ->name('receipts.index');
    Route::post('/receipts', [ProcurementReceiptController::class, 'storeReceipt'])
        ->middleware('role:admin,kepala_logistik,petugas_gudang')
        ->name('receipts.store');
    Route::post('/receipts/{receipt}/verify', [ProcurementReceiptController::class, 'verifyReceipt'])
        ->middleware('role:admin,kepala_logistik,petugas_gudang')
        ->name('receipts.verify');

    // 5. Manajemen Gudang & Stok Unit
    Route::prefix('warehouse')->name('warehouse.')->middleware('role:admin,kepala_logistik,petugas_gudang,manajemen,auditor')->group(function (): void {
        Route::get('/stocks', [WarehouseStockController::class, 'stocks'])->name('stocks');
        Route::get('/stock-cards', [WarehouseStockController::class, 'stockCards'])->name('stock-cards');
        Route::post('/transactions/{transaction}/reverse', [WarehouseStockController::class, 'reverseTransaction'])
            ->middleware('role:admin,kepala_logistik')
            ->name('transactions.reverse');

        Route::get('/transfers', [WarehouseStockController::class, 'transfers'])->name('transfers');
        Route::post('/transfers', [WarehouseStockController::class, 'storeTransfer'])
            ->middleware('role:admin,kepala_logistik,petugas_gudang')
            ->name('transfers.store');
        Route::post('/transfers/{transfer}/receive', [WarehouseStockController::class, 'receiveTransfer'])
            ->middleware('role:admin,kepala_logistik,petugas_gudang')
            ->name('transfers.receive');

        Route::get('/opnames', [WarehouseStockController::class, 'opnames'])->name('opnames');
        Route::post('/opnames', [WarehouseStockController::class, 'storeOpname'])
            ->middleware('role:admin,kepala_logistik,petugas_gudang')
            ->name('opnames.store');
        Route::post('/adjustments/{adjustment}/approve', [WarehouseStockController::class, 'approveAdjustment'])
            ->middleware('role:admin,kepala_logistik')
            ->name('adjustments.approve');
    });

    Route::prefix('unit-stocks')->name('unit-stocks.')->group(function (): void {
        Route::get('/', [UnitStockController::class, 'index'])->name('index');
        Route::post('/{unit}/replenish', [UnitStockController::class, 'generateReplenishment'])
            ->middleware('role:admin,kepala_logistik,kepala_unit,petugas_unit')
            ->name('replenish');
        Route::get('/consumptions', [UnitStockController::class, 'consumptions'])->name('consumptions');
        Route::post('/consumptions', [UnitStockController::class, 'storeConsumption'])
            ->middleware('role:admin,kepala_logistik,kepala_unit,petugas_unit')
            ->name('consumptions.store');
    });

    // 6. Monitoring, Laporan, Analitik & Pengaturan
    Route::prefix('monitoring')->name('monitoring.')->group(function (): void {
        Route::get('/alerts', [MonitoringAnalyticsController::class, 'alerts'])->name('alerts');
        Route::post('/alerts/sync', [MonitoringAnalyticsController::class, 'syncAlertsNow'])->name('alerts.sync');
        Route::post('/alerts/{alert}/status', [MonitoringAnalyticsController::class, 'updateAlertStatus'])->name('alerts.status');

        Route::get('/batches', [MonitoringAnalyticsController::class, 'batches'])->name('batches');
        Route::post('/batches/{batch}/quarantine', [MonitoringAnalyticsController::class, 'quarantineBatch'])
            ->middleware('role:admin,kepala_logistik,petugas_gudang')
            ->name('batches.quarantine');

        Route::get('/fraud', [MonitoringAnalyticsController::class, 'fraudMonitor'])
            ->middleware('role:admin,kepala_logistik,manajemen,auditor')
            ->name('fraud');
    });

    Route::get('/reports', [MonitoringAnalyticsController::class, 'reports'])
        ->middleware('role:admin,kepala_logistik,petugas_pengadaan,petugas_gudang,manajemen,auditor')
        ->name('reports.index');
    Route::get('/reports/export-csv', [MonitoringAnalyticsController::class, 'exportCsv'])
        ->middleware('role:admin,kepala_logistik,petugas_pengadaan,petugas_gudang,manajemen,auditor')
        ->name('reports.export-csv');
    Route::get('/reports/export-flow-csv', [MonitoringAnalyticsController::class, 'exportFlowCsv'])->name('reports.export-flow-csv');
    Route::get('/reports/financial', [MonitoringAnalyticsController::class, 'financialReport'])
        ->middleware('role:admin,kepala_logistik,petugas_pengadaan,manajemen,auditor')
        ->name('reports.financial');
    Route::get('/reports/export-financial-csv', [MonitoringAnalyticsController::class, 'exportFinancialCsv'])
        ->middleware('role:admin,kepala_logistik,petugas_pengadaan,manajemen,auditor')
        ->name('reports.export-financial-csv');
    Route::get('/analytics', [MonitoringAnalyticsController::class, 'analytics'])
        ->middleware('role:admin,kepala_logistik,manajemen,auditor')
        ->name('analytics.index');

    Route::get('/integrations/simrs', [IntegrationController::class, 'simrs'])
        ->middleware('role:admin,kepala_logistik,manajemen,auditor')
        ->name('integrations.simrs');
    Route::get('/api/v1/sync/stocks', [IntegrationController::class, 'syncStocks'])
        ->middleware('role:admin,kepala_logistik,manajemen,auditor')
        ->name('api.sync.stocks');
    Route::get('/api/v1/sync/transactions', [IntegrationController::class, 'syncTransactions'])
        ->middleware('role:admin,kepala_logistik,manajemen,auditor')
        ->name('api.sync.transactions');

    // Asisten AI (Ollama)
    Route::get('/ai-assistant', [AiAssistantController::class, 'index'])->name('ai.index');
    Route::post('/ai-assistant/parse', [AiAssistantController::class, 'parse'])->name('ai.parse');
    Route::post('/ai-assistant/chat', [AiAssistantController::class, 'chatJson'])->name('ai.chat');
    Route::post('/ai-assistant/execute', [AiAssistantController::class, 'execute'])->name('ai.execute');

    Route::get('/settings', [SettingsController::class, 'index'])
        ->middleware('role:admin,kepala_logistik,manajemen,auditor')
        ->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'updateSettings'])
        ->middleware('role:admin,kepala_logistik')
        ->name('settings.update');
    Route::post('/settings/users', [SettingsController::class, 'storeUser'])
        ->middleware('role:admin')
        ->name('settings.users.store');
    Route::post('/settings/users/{user}', [SettingsController::class, 'updateUser'])
        ->middleware('role:admin')
        ->name('settings.users.update');
    Route::post('/settings/users/{user}/role', [SettingsController::class, 'updateUserRole'])
        ->middleware('role:admin')
        ->name('settings.users.role');
    Route::post('/profile', [SettingsController::class, 'updateOwnProfile'])->name('profile.update');
    Route::get('/settings/audit-logs', [SettingsController::class, 'auditLogs'])
        ->middleware('role:admin,kepala_logistik,manajemen,auditor')
        ->name('settings.audit-logs');
});
