<?php

use App\Events\TestReverbEvent;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\KpiTeamController;
use App\Http\Controllers\RestitutionController;
use App\Http\Controllers\SlaMonthlyReportController;
use App\Http\Controllers\SlaRuleController;
use App\Http\Controllers\SlaTestController;
use App\Http\Controllers\TicketCategoryController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketDisruptionReportController;
use App\Http\Controllers\TicketDisruptionReportExportController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');
    Route::get('/dashboard/monitor', [DashboardController::class, 'monitor'])
        ->name('dashboard.monitor');
    Route::prefix('tickets')
        ->name('tickets.')
        ->group(function () {

            Route::get('/', [
                TicketController::class,
                'index',
            ])->name('index');

            Route::get('/create', [
                TicketController::class,
                'create',
            ])->name('create');

            Route::post('/', [
                TicketController::class,
                'store',
            ])->name('store');
            Route::get('/monitor', [
                TicketController::class,
                'monitor',
            ])->name('monitor');
            Route::get('/monitoring', [TicketController::class, 'monitoring'])
                ->name('monitoring');


            Route::get('/{ticket}', [
                TicketController::class,
                'show',
            ])->name('show');

            Route::get('/{ticket}/edit', [TicketController::class, 'edit'])
                ->name('edit');

            Route::put('/{ticket}', [TicketController::class, 'update'])
                ->name('update');
            Route::post('/{ticket}/participants', [
                TicketController::class,
                'addParticipant',
            ])->name('participants.store');
            Route::delete(
                '/{ticket}/participants/{participant}',
                [TicketController::class, 'removeParticipant']
            )->name('participants.destroy');
            Route::post('/{ticket}/handover', [
                TicketController::class,
                'handover',
            ])->name('handover');
            Route::delete('/{ticket}', [TicketController::class, 'destroy'])
                ->name('destroy');
            Route::post('/{ticket}/updates', [
                TicketController::class,
                'storeUpdate',
            ])->name('updates.store');

            Route::post('/{ticket}/resolve', [
                TicketController::class,
                'resolve',
            ])->name('resolve');

            // =====================================================
            // STOP CLOCK - TICKET LEVEL
            // =====================================================

            Route::post('/{ticket}/stop-clock', [
                TicketController::class,
                'startStopClock',
            ])->name('stop-clock.start');

            Route::post('/{ticket}/stop-clock/resume', [
                TicketController::class,
                'endStopClock',
            ])->name('stop-clock.end');
            Route::post('/{ticket}/reopen', [
                TicketController::class,
                'reopen',
            ])->name('reopen');
            Route::post('/{ticket}/rfo', [
                TicketController::class,
                'storeRfo',
            ])->name('rfo.store');
            Route::put('/{ticket}/rfo/{rfo}', [
                TicketController::class,
                'updateRfo',
            ])->name('rfo.update');
            Route::post('/{ticket}/close', [
                TicketController::class,
                'close',
            ])->name('close');
            Route::post('/{ticket}/sites', [
                TicketController::class,
                'addGamasSite',
            ])->name('sites.store');
            Route::post('/{ticket}/sites', [
                TicketController::class,
                'addSite',
            ])->name('sites.add');
            Route::delete('/{ticket}/sites/{ticketCustomerId}', [
                TicketController::class,
                'removeSite',
            ])->name('sites.remove');
        });
    Route::prefix('master')
        ->name('master.')
        ->group(function () {

            Route::get(
                '/kendala',
                [TicketCategoryController::class, 'index']
            )->name('kendala.index');

            Route::post(
                '/kendala',
                [TicketCategoryController::class, 'store']
            )->name('kendala.store');

            Route::put(
                '/kendala/{kendala}',
                [TicketCategoryController::class, 'update']
            )->name('kendala.update');

            Route::delete(
                '/kendala/{kendala}',
                [TicketCategoryController::class, 'destroy']
            )->name('kendala.destroy');
        });

    Route::prefix('restitution')
        ->name('restitution.')
        ->group(function () {
            Route::get('/', [
                RestitutionController::class,
                'index',
            ])->name('index');

            Route::post('/calculate', [
                RestitutionController::class,
                'calculate',
            ])->name('calculate');
            Route::get('/sites/{pelanggan}', [
                RestitutionController::class,
                'sites',
            ])->name('sites');
        });

    Route::get('/admin/sla-test', [
        SlaTestController::class,
        'index',
    ])->name('admin.sla-test.index');



    // Tambahkan di dalam grup route admin yang sudah ada.
    Route::get('/sla-rules', [
        SlaRuleController::class,
        'index',
    ])->name('sla-rules.index');

    Route::post('/sla-rules', [
        SlaRuleController::class,
        'store',
    ])->name('sla-rules.store');

    Route::put('/sla-rules/{slaRule}', [
        SlaRuleController::class,
        'update',
    ])->name('sla-rules.update');
    Route::get('/sla-reports', [
        SlaMonthlyReportController::class,
        'index',
    ])->name('sla-reports.index');
    Route::delete('/sla-rules/{slaRule}', [
        SlaRuleController::class,
        'destroy',
    ])->name('sla-rules.destroy');
    Route::get('/sla-reports', [
        SlaMonthlyReportController::class,
        'index',
    ])->name('sla-reports.index');

    Route::post('/sla-reports/finalize', [
        SlaMonthlyReportController::class,
        'finalize',
    ])->name('sla-reports.finalize');
    Route::get(
        '/sla-reports/history',
        [SlaMonthlyReportController::class, 'history']
    )->name('sla-reports.history');
    Route::get(
        '/sla-reports/{report}/pdf',
        [SlaMonthlyReportController::class, 'downloadPdf']
    )
        ->whereNumber('report')
        ->name('sla-reports.pdf');
    Route::get(
        '/sla-rules/bulk-sites',
        [SlaRuleController::class, 'bulkSites']
    )->name('sla-rules.bulk-sites');

    Route::post(
        '/sla-rules/bulk-sites',
        [SlaRuleController::class, 'storeBulkSites']
    )->name('sla-rules.bulk-sites.store');
    Route::get(
        '/reports/ticket-disruptions',
        [TicketDisruptionReportController::class, 'index']
    )->name('reports.ticket-disruptions.index');
    Route::get(
        '/reports/ticket-disruptions/export/excel',
        [TicketDisruptionReportExportController::class, 'download']
    )->name('reports.ticket-disruptions.export.excel');
    Route::get(
        '/reports/ticket-disruptions/export/pdf',
        [TicketDisruptionReportExportController::class, 'downloadPdf']
    )->name('reports.ticket-disruptions.export.pdf');

    // KPI pribadi untuk staf ticketing
    Route::get('/kpi-saya', [KpiController::class, 'index'])
        ->name('kpi.index');

    // Monitoring KPI seluruh staf Support
    Route::prefix('kpi-karyawan')
        ->name('kpi.team.')
        ->controller(KpiTeamController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');

            Route::get('/{user}', 'show')
                ->whereNumber('user')
                ->name('show');
        });
});

require __DIR__ . '/settings.php';
