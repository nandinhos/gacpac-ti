<?php

use App\Http\Controllers\AssetLabelController;
use App\Http\Controllers\InventoryReportController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Livewire\Admin\AuditLogs;
use App\Livewire\Assets\Correction;
use App\Livewire\Assets\Discharge;
use App\Livewire\Custody\PrintCautela;
use App\Livewire\Custody\PrintReturn;
use App\Livewire\Dashboard;
use App\Livewire\Sectors\Create;
use App\Livewire\Sectors\Edit;
use App\Livewire\Sectors\Index;
use App\Livewire\Sectors\Show;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Identificador fora do formato responde 404; sem isto o PostgreSQL recusa a consulta e vira 500
$numericIds = array_fill_keys(
    ['asset', 'assetCorrection', 'assetPhoto', 'sector', 'category', 'custodyLog', 'custodyReturn', 'inventory', 'user'],
    '[0-9]{1,18}',
);

Route::group(['middleware' => ['auth', 'verified'], 'where' => $numericIds], function () {
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');

    Route::livewire('/sectors', Index::class)->name('sectors.index');
    Route::livewire('/sectors/create', Create::class)->name('sectors.create');
    Route::livewire('/sectors/{sector}', Show::class)->name('sectors.show');
    Route::livewire('/sectors/{sector}/edit', Edit::class)->name('sectors.edit');

    Route::livewire('/assets', App\Livewire\Assets\Index::class)->name('assets.index');
    Route::livewire('/assets/create', App\Livewire\Assets\Create::class)->name('assets.create');
    Route::livewire('/assets/{asset}/edit', App\Livewire\Assets\Edit::class)->name('assets.edit');

    Route::get('/assets/{asset}/sheet', [ReportController::class, 'sheet'])->name('assets.sheet');
    Route::get('/assets/{asset}/label', [AssetLabelController::class, 'show'])->name('assets.label');
    Route::get('/assets/labels', [AssetLabelController::class, 'index'])->name('assets.labels');

    Route::livewire('/assets/{asset}/correction', Correction::class)->middleware('can:assets.correct')->name('assets.correction');

    Route::livewire('/assets/{asset}/discharge', Discharge::class)->middleware('can:assets.delete')->name('assets.discharge');

    Route::livewire('/custody', App\Livewire\Custody\Index::class)->name('custody.index');
    Route::livewire('/custody/create', App\Livewire\Custody\Create::class)->name('custody.create');
    Route::livewire('/custody/{custodyLog}', App\Livewire\Custody\Show::class)->name('custody.show');
    Route::livewire('/custody/{custodyLog}/edit', App\Livewire\Custody\Edit::class)->name('custody.edit');
    Route::livewire('/custody/{custodyLog}/print', PrintCautela::class)->name('custody.print');
    Route::livewire('/custody-returns/{custodyReturn}/print', PrintReturn::class)->name('custody.return-print');

    // Arquivos do disco privado
    Route::get('/custody/{custodyLog}/signed-document', [PrivateFileController::class, 'signedDocument'])->name('custody.signed-document');
    Route::get('/asset-photos/{assetPhoto}', [PrivateFileController::class, 'assetPhoto'])->name('asset-photos.show');
    Route::get('/asset-corrections/{assetCorrection}/document', [PrivateFileController::class, 'correctionDocument'])->name('asset-corrections.document');
    Route::get('/asset-discharges/{assetDischarge}/document', [PrivateFileController::class, 'dischargeDocument'])->name('asset-discharges.document');

    Route::livewire('/inventory', App\Livewire\Inventory\Index::class)->name('inventory.index');
    Route::livewire('/inventory/create', App\Livewire\Inventory\Create::class)->name('inventory.create');
    Route::livewire('/inventory/{inventory}', App\Livewire\Inventory\Show::class)->name('inventory.show');
    Route::get('/inventory/{inventory}/pdf', [InventoryReportController::class, 'download'])->name('inventory.pdf');

    Route::livewire('/categories', App\Livewire\Categories\Index::class)->name('categories.index');
    Route::livewire('/categories/create', App\Livewire\Categories\Create::class)->name('categories.create');
    Route::livewire('/categories/{category}/edit', App\Livewire\Categories\Edit::class)->name('categories.edit');

    Route::livewire('/assets/{asset}/maintenance', App\Livewire\Maintenance\Index::class)->name('maintenance.index');
    Route::livewire('/assets/{asset}/maintenance/create', App\Livewire\Maintenance\Create::class)->name('maintenance.create');

    Route::livewire('/notifications', App\Livewire\Notifications\Index::class)->name('notifications.index');
    Route::get('/reports', App\Livewire\Reports\Index::class)->name('reports.index');
    Route::get('/reports/assets', [ReportController::class, 'assets'])->name('reports.assets');
    Route::get('/reports/maintenance', [ReportController::class, 'maintenance'])->name('reports.maintenance');
    Route::get('/reports/term', [ReportController::class, 'term'])->name('reports.term');

    // Rotas Administrativas
    Route::middleware(['can:users.manage'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', App\Livewire\Admin\Users\Index::class)->name('users.index');
        Route::get('/users/create', App\Livewire\Admin\Users\Create::class)->name('users.create');
        Route::get('/users/{user}', App\Livewire\Admin\Users\Show::class)->name('users.show');
        Route::get('/users/{user}/edit', App\Livewire\Admin\Users\Edit::class)->name('users.edit');
    });

    Route::middleware(['can:audit.view'])->group(function () {
        Route::get('/admin/audit-logs', AuditLogs::class)->name('admin.audit-logs');
    });

});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
