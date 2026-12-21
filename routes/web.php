<?php

use App\Http\Controllers\ARBG\ARBGHomeController;
use App\Http\Controllers\ARBG\BacteriaController;
use App\Http\Controllers\ARBG\BacteriaStatisticsController;
use App\Http\Controllers\ARBG\GeneController;
use App\Http\Controllers\ARBG\GeneStatisticsController;
use App\Http\Controllers\Backend\Display\DisplayColumnController;
use App\Http\Controllers\Backend\Display\DisplaySectionController;
use App\Http\Controllers\Backend\FileAuditController;
use App\Http\Controllers\Backend\FileController;
use App\Http\Controllers\Backend\FileVersionController;
use App\Http\Controllers\Backend\NotificationController;
use App\Http\Controllers\Backend\ProjectController;
use App\Http\Controllers\Backend\QueryLogController;
use App\Http\Controllers\Backend\ServerPaymentController;
use App\Http\Controllers\Backend\SystemSettingsController;
use App\Http\Controllers\Backend\ManualController;
use App\Http\Controllers\Backend\TemplateController;
use App\Http\Controllers\Backend\UsageStatisticsController;
use App\Http\Controllers\Backend\UserActivityController;
use App\Http\Controllers\Backend\UserLoginRetentionController;
use App\Http\Controllers\Bioactivity\BioactivityController;
use App\Http\Controllers\Bioactivity\BioactivityHomeController;
use App\Http\Controllers\Bioactivity\BioactivitySearchController;
use App\Http\Controllers\Bioassay\BioassayController;
use App\Http\Controllers\Bioassay\BioassayHomeController;
use App\Http\Controllers\Bioassay\StatisticsController as BioassayStatisticsController;
use App\Http\Controllers\Dashboard\DashboardMainController;
use App\Http\Controllers\DatabaseDirectoryController;
use App\Http\Controllers\Ecotox\EcotoxController;
use App\Http\Controllers\Ecotox\EcotoxCREDEvaluationController;
use App\Http\Controllers\Ecotox\EcotoxCREDEvaluationHomeController;
use App\Http\Controllers\Ecotox\EcotoxCredEvaluationPdfController;
use App\Http\Controllers\Ecotox\EcotoxFileController;
use App\Http\Controllers\Ecotox\EcotoxHomeController;
use App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController;
use App\Http\Controllers\Ecotox\EcotoxPnecDerivationController;
use App\Http\Controllers\Ecotox\EcotoxPnecDerivationPdfController;
use App\Http\Controllers\Ecotox\EcotoxQualityController;
use App\Http\Controllers\Ecotox\EcotoxQualityRecordController;
use App\Http\Controllers\Ecotox\LowestPNECController;
use App\Http\Controllers\EmailTestController;
use App\Http\Controllers\Empodat\EmpodatController;
use App\Http\Controllers\Empodat\EmpodatHomeController;
use App\Http\Controllers\Empodat\StationController;
use App\Http\Controllers\Empodat\StatisticsController as EmpodatStatisticsController;
use App\Http\Controllers\Empodat\UniqueSearchController;
use App\Http\Controllers\EmpodatSuspect\CommandCenterController as EmpodatSuspectCommandCenterController;
use App\Http\Controllers\EmpodatSuspect\EmpodatSuspectController;
use App\Http\Controllers\EmpodatSuspect\EmpodatSuspectHomeController;
use App\Http\Controllers\EmpodatSuspect\StatisticsController as EmpodatSuspectStatisticsController;
use App\Http\Controllers\Factsheet\FactsheetController;
use App\Http\Controllers\Factsheet\FactsheetStatisticsController;
use App\Http\Controllers\Hazards\HazardsClassificationController;
use App\Http\Controllers\Hazards\HazardsComptoxSubstanceDataController;
use App\Http\Controllers\Hazards\HazardsController;
use App\Http\Controllers\Hazards\HazardsDataController;
use App\Http\Controllers\Hazards\HazardsDerivationController;
use App\Http\Controllers\Hazards\HazardsHomeController;
use App\Http\Controllers\Indoor\IndoorController;
use App\Http\Controllers\Indoor\IndoorHomeController;
use App\Http\Controllers\Indoor\IndoorStatisticsController;
use App\Http\Controllers\Literature\LiteratureController;
use App\Http\Controllers\Literature\LiteratureHomeController;
use App\Http\Controllers\Literature\StatisticsController as LiteratureStatisticsController;
use App\Http\Controllers\MainAPIController;
use App\Http\Controllers\Microplastics\MicroplasticsHomeController;
use App\Http\Controllers\Passive\PassiveController;
use App\Http\Controllers\Passive\PassiveHomeController;
use App\Http\Controllers\Passive\StatisticsController as PassiveStatisticsController;
use App\Http\Controllers\Prioritisation\ModellingDanubeController;
use App\Http\Controllers\Prioritisation\ModellingScarceController;
use App\Http\Controllers\Prioritisation\MonitoringDanubeController;
use App\Http\Controllers\Prioritisation\MonitoringScarceController;
use App\Http\Controllers\Prioritisation\PrioritisationHomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Sars\SarsController;
use App\Http\Controllers\Sars\SarsHomeController;
use App\Http\Controllers\Sars\StatisticsController as SarsStatisticsController;
use App\Http\Controllers\SLE\SuspectListExchangeController;
use App\Http\Controllers\SLE\SuspectListExchangeHomeController;
use App\Http\Controllers\Susdat\DuplicateController;
use App\Http\Controllers\Susdat\SubstanceController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return redirect()->route('landing.index');
// });

// Route::get('/landing', [DatabaseDirectoryController::class, 'index'])->name('landing.index');

Route::get('/', [DatabaseDirectoryController::class, 'index'])->name('home');

// Test route to check if global auth is working
Route::get('/test-public', function () {
    return 'This is a public test route';
})->name('test.public');

Route::prefix('backend')->middleware('auth')->group(function () {
    Route::get('overview', [DashboardMainController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

    // System Settings (admin, super_admin and user_manager)
    Route::prefix('system-settings')->middleware('role:super_admin|admin|user_manager')->group(function () {
        Route::get('/', [SystemSettingsController::class, 'index'])->name('backend.system-settings.index');
        Route::get('maintenance', [SystemSettingsController::class, 'maintenance'])->middleware('role:super_admin')->name('backend.system-settings.maintenance');
    });

    Route::resource('users', UserController::class)->except(['destroy'])->where(['user' => '[0-9]{1,18}']);
    Route::get('/user-data', [UserController::class, 'getUserData'])->middleware('auth');

    Route::resource('projects', ProjectController::class)->middleware('role:super_admin|admin|project_manager')->where(['project' => '[0-9]{1,18}']);

    // Template management. `templates.download` stays outside this group (it is in the public
    // `backend` group below): everyone, guests included, can download an active DCT template, as in
    // legacy (archived ones: admins only); `templates.specific.index` (the
    // per-entity template list linked from every module header) is defined separately further
    // down and is intentionally not role-gated here.
    // Templates are never deleted, only archived.
    Route::middleware('role:super_admin|admin')->group(function () {
        Route::resource('templates', TemplateController::class)->except(['destroy'])->where(['template' => '[0-9]{1,18}']);
        Route::get('templates/{template}/new-version', [TemplateController::class, 'createVersion'])->where('template', '[0-9]{1,18}')->name('templates.versions.create');
        Route::post('templates/{template}/new-version', [TemplateController::class, 'storeVersion'])->where('template', '[0-9]{1,18}')->name('templates.versions.store');
        Route::patch('templates/{template}/archive', [TemplateController::class, 'archive'])->where('template', '[0-9]{1,18}')->name('templates.archive');
        Route::get('templates/{template}/restore', [TemplateController::class, 'confirmRestore'])->where('template', '[0-9]{1,18}')->name('templates.restore.confirm');
        Route::patch('templates/{template}/restore', [TemplateController::class, 'restore'])->where('template', '[0-9]{1,18}')->name('templates.restore');
    });
    // Manuals: admin and super_admin read them, only super_admin writes them. A manual is never deleted, only switched off.
    Route::middleware('role:super_admin')->group(function () {
        Route::get('manuals/create', [ManualController::class, 'create'])->name('manuals.create');
        Route::post('manuals', [ManualController::class, 'store'])->name('manuals.store');
        Route::post('manuals/preview', [ManualController::class, 'preview'])->name('manuals.preview');
        Route::get('manuals/{manual:slug}/edit', [ManualController::class, 'edit'])->name('manuals.edit');
        Route::put('manuals/{manual:slug}', [ManualController::class, 'update'])->name('manuals.update');
    });
    Route::middleware('role:super_admin|admin')->group(function () {
        Route::get('manuals', [ManualController::class, 'index'])->name('manuals.index');
        Route::get('manuals/{manual:slug}', [ManualController::class, 'show'])->name('manuals.show');
    });
    // File management. None of these are linked from outside the admin Files pages.
    Route::middleware('role:super_admin|admin')->group(function () {
        Route::get('files/export-csv', [FileController::class, 'exportCsv'])->name('files.export.csv');
        Route::get('files/export-markdown', [FileController::class, 'exportMarkdown'])->name('files.export.markdown');
        Route::get('files/audit-log', [FileAuditController::class, 'index'])->name('files.audits.index');
        Route::get('files/audit-log/{audit}/previous-file', [FileAuditController::class, 'downloadPrevious'])->where('audit', '[0-9]{1,18}')->name('files.audits.previous');
        Route::resource('files', FileController::class)->except(['destroy', 'store'])->where(['file' => '[0-9]{1,18}']);
        Route::post('files', [FileController::class, 'store'])->middleware('throttle:dct-uploads')->name('files.store');
        // Versions of a dataset. {version} is looked up inside {file}, otherwise 404. Uploads share one limit per user.
        Route::scopeBindings()->where(['file' => '[0-9]{1,18}', 'version' => '[0-9]{1,18}'])->group(function () {
            Route::post('files/{file}/versions', [FileVersionController::class, 'store'])->middleware('throttle:dct-uploads')->name('files.versions.store');
            Route::post('files/{file}/attach-file', [FileVersionController::class, 'attachFile'])->middleware('throttle:dct-uploads')->name('files.versions.attach-file');
            Route::patch('files/{file}/versions', [FileVersionController::class, 'updateExistingDataset'])->name('files.versions.update-existing');
            Route::patch('files/{file}/versions/{version}', [FileVersionController::class, 'update'])->name('files.versions.update');
            Route::post('files/{file}/versions/{version}/replace-file', [FileVersionController::class, 'replaceFile'])->middleware('throttle:dct-uploads')->name('files.versions.replace-file');
            Route::get('files/{file}/versions/{version}/download', [FileVersionController::class, 'download'])->name('files.versions.download');
            Route::patch('files/{file}/versions/{version}/delete', [FileVersionController::class, 'delete'])->name('files.versions.delete');
            Route::patch('files/{file}/versions/{version}/restore', [FileVersionController::class, 'restore'])->name('files.versions.restore');
            Route::middleware('role:super_admin')->group(function () {
                Route::patch('files/{file}/versions/{version}/process', [FileVersionController::class, 'process'])->name('files.versions.process');
                Route::patch('files/{file}/versions/{version}/unprocess', [FileVersionController::class, 'unprocess'])->name('files.versions.unprocess');
                Route::patch('files/{file}/versions/{version}/reject', [FileVersionController::class, 'reject'])->name('files.versions.reject');
                Route::patch('files/{file}/versions/{version}/unreject', [FileVersionController::class, 'unreject'])->name('files.versions.unreject');
            });
        });
        Route::get('/file-data', [FileController::class, 'getFileData'])->middleware('auth');
    });
    // Usage statistics (admin, super_admin)
    Route::prefix('usage-statistics')->middleware('role:super_admin|admin')->group(function () {
        Route::get('/', [UsageStatisticsController::class, 'index'])->name('usage-statistics.index');
        Route::get('users', [UsageStatisticsController::class, 'users'])->name('usage-statistics.users');
        Route::get('users/{user}', [UsageStatisticsController::class, 'showUser'])->where('user', '[0-9]{1,18}')->name('usage-statistics.users.show');
        Route::get('guest', [UsageStatisticsController::class, 'guest'])->name('usage-statistics.guest');
        Route::get('logins', [UsageStatisticsController::class, 'logins'])->name('usage-statistics.logins');
        Route::get('export/{table}', [UsageStatisticsController::class, 'export'])
            ->whereIn('table', ['searches', 'downloads', 'users', 'logins-month', 'logins-geo', 'logins-profile'])
            ->name('usage-statistics.export');
        Route::middleware('role:super_admin')->group(function () {
            Route::get('activity', [UserActivityController::class, 'index'])->name('usage-statistics.activity');
            Route::get('activity/users/{user}', [UserActivityController::class, 'show'])->where('user', '[0-9]{1,18}')->name('usage-statistics.activity.user');
            Route::get('activity/export/{table}', [UserActivityController::class, 'export'])
                ->whereIn('table', ['activity-timeline'])
                ->name('usage-statistics.activity.export');
        });
    });

    // Specific templates for a database entity code

    Route::get('export-downloads', [App\Http\Controllers\Backend\ExportDownloadController::class, 'index'])->name('export_downloads.index');

    Route::resource('querylog', QueryLogController::class)->only(['index'])->middleware(['auth', 'role:super_admin']);

    // User Login Retention routes
    Route::prefix('user-login-retention')->middleware('role:super_admin')->group(function () {
        Route::get('filter', [UserLoginRetentionController::class, 'filter'])->name('backend.user-login-retention.filter');
        Route::get('search', [UserLoginRetentionController::class, 'search'])->name('backend.user-login-retention.search');
    });

    // Server Payments (CRUD)
    Route::prefix('server-payments')->group(function () {
        Route::middleware(['role:super_admin|server_payment_admin|server_payment_viewer'])->group(function () {
            Route::get('/', [ServerPaymentController::class, 'index'])->name('backend.server-payments.index');
        });
        Route::middleware(['role:super_admin|server_payment_admin'])->group(function () {
            Route::get('create', [ServerPaymentController::class, 'create'])->name('backend.server-payments.create');
            Route::post('/', [ServerPaymentController::class, 'store'])->name('backend.server-payments.store');
            Route::get('{serverPayment}/edit', [ServerPaymentController::class, 'edit'])->where('serverPayment', '[0-9]{1,18}')->name('backend.server-payments.edit');
            Route::put('{serverPayment}', [ServerPaymentController::class, 'update'])->where('serverPayment', '[0-9]{1,18}')->name('backend.server-payments.update');
            Route::delete('{serverPayment}', [ServerPaymentController::class, 'destroy'])->where('serverPayment', '[0-9]{1,18}')->name('backend.server-payments.destroy');
        });
    });

    // Notification Management routes (super_admin only)
    Route::prefix('notifications')->middleware('role:super_admin')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('backend.notifications.index');
        Route::get('create', [NotificationController::class, 'create'])->name('backend.notifications.create');
        Route::post('/', [NotificationController::class, 'store'])->name('backend.notifications.store');
        Route::get('{notification}/edit', [NotificationController::class, 'edit'])->where('notification', '[0-9]{1,18}')->name('backend.notifications.edit');
        Route::put('{notification}', [NotificationController::class, 'update'])->where('notification', '[0-9]{1,18}')->name('backend.notifications.update');
        Route::delete('{notification}', [NotificationController::class, 'destroy'])->where('notification', '[0-9]{1,18}')->name('backend.notifications.destroy');
        Route::patch('{notification}/turn-off', [NotificationController::class, 'turnOff'])->where('notification', '[0-9]{1,18}')->name('backend.notifications.turn-off');
    });

    // Empodat Station Management routes (admin and super_admin)
    Route::prefix('empodat/stations')->middleware('role:super_admin|admin')->group(function () {
        Route::get('/', [StationController::class, 'index'])->name('backend.empodat.stations.index');
        Route::get('create', [StationController::class, 'create'])->name('backend.empodat.stations.create');
        Route::post('/', [StationController::class, 'store'])->name('backend.empodat.stations.store');
        Route::get('{station}', [StationController::class, 'show'])->name('backend.empodat.stations.show');
        Route::get('{station}/edit', [StationController::class, 'edit'])->name('backend.empodat.stations.edit');
        Route::put('{station}', [StationController::class, 'update'])->name('backend.empodat.stations.update');
        Route::delete('{station}', [StationController::class, 'destroy'])->name('backend.empodat.stations.destroy');
    });

    // Display Configuration Management (super_admin and admin only)
    Route::prefix('display')->middleware('role:super_admin|admin')->group(function () {
        // Module overview
        Route::get('/', [DisplaySectionController::class, 'index'])->name('backend.display.index');

        // Sections for a module
        Route::get('{module}/sections', [DisplaySectionController::class, 'sections'])->name('backend.display.sections');
        Route::get('sections/{section}/edit', [DisplaySectionController::class, 'edit'])->name('backend.display.sections.edit');
        Route::put('sections/{section}', [DisplaySectionController::class, 'update'])->name('backend.display.sections.update');
        Route::post('{module}/sections/reorder', [DisplaySectionController::class, 'reorder'])->name('backend.display.sections.reorder');

        // Columns for a section
        Route::get('sections/{section}/columns', [DisplayColumnController::class, 'index'])->name('backend.display.columns.index');
        Route::get('columns/{column}/edit', [DisplayColumnController::class, 'edit'])->name('backend.display.columns.edit');
        Route::put('columns/{column}', [DisplayColumnController::class, 'update'])->name('backend.display.columns.update');
        Route::post('sections/{section}/columns/reorder', [DisplayColumnController::class, 'reorder'])->name('backend.display.columns.reorder');
    });
});

Route::prefix('backend')->group(function () {
    // Explicit auth + role middleware on each route below: this prefix group carries only
    // `web`, so nothing here can rely on a parent group for protection.
    Route::get('files/{file}/download', [FileController::class, 'download'])
        ->where('file', '[0-9]{1,18}')
        ->middleware(['auth', 'role:super_admin|admin'])
        ->name('files.download');
    Route::post('files/{file}/rescan', [FileController::class, 'rescan'])
        ->where('file', '[0-9]{1,18}')
        ->middleware(['auth', 'role:super_admin'])
        ->name('files.rescan');
    // The controller's own super_admin check should not be the single
    // thing standing between an anonymous POST and a queued production job.
    Route::post('files/{file}/refresh-prioritisation', [FileController::class, 'refreshPrioritisation'])
        ->where('file', '[0-9]{1,18}')
        ->middleware(['auth', 'role:super_admin'])
        ->name('files.refresh_prioritisation');
    Route::get('templates/entity/{code}', [TemplateController::class, 'specificIndex'])->name('templates.specific.index');
    Route::get('templates/{template}/download', [TemplateController::class, 'download'])->where('template', '[0-9]{1,18}')->name('templates.download');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/apiresources', [MainAPIController::class, 'index'])->name('apiresources.index');
    Route::post('/apiresources', [MainAPIController::class, 'store'])->name('apiresources.store');
    Route::delete('/apiresources/destroy', [MainAPIController::class, 'destroy'])->name('apiresources.destroy');
});

// Route::prefix('databases')->middleware('auth')->group(function () {
//     Route::get('/', [DatabaseDirectoryController::class, 'index'])->name('databases.index');
// });

Route::prefix('factsheets')->middleware('module.access:factsheets,factsheets')->group(function () {
    Route::get('index', [FactsheetController::class, 'index'])->name('factsheets.index');
    Route::get('home', [App\Http\Controllers\Factsheet\FactsheetHomeController::class, 'index'])->name('factsheets.home.index');
    Route::get('countAll', [App\Http\Controllers\Factsheet\FactsheetHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('factsheets.countAll');

    Route::prefix('search')->group(function () {
        Route::get('filter/', [FactsheetController::class, 'filter'])->name('factsheets.search.filter');
        Route::get('search/', [FactsheetController::class, 'search'])->name('factsheets.search.search');
    });

    // Factsheet Statistics Routes
    Route::prefix('statistics')->middleware('auth')->group(function () {
        // Any authenticated user may generate statistics for a substance that doesn't have
        // any yet, and view the raw JSON once it exists (resources/views/factsheet/index.blade.php).
        Route::post('generate-for-substance', [FactsheetStatisticsController::class, 'generateForSubstance'])->name('factsheets.statistics.generate-for-substance');
        Route::get('raw-json/{substance_id}', [FactsheetStatisticsController::class, 'showRawJson'])->name('factsheets.statistics.raw-json');
        // Bulk populate is the super-admin-only dashboard operation button.
        Route::post('populate-all', [FactsheetStatisticsController::class, 'populateAll'])->middleware('role:super_admin')->name('factsheets.statistics.populate-all');
    });
});

Route::prefix('susdat')->middleware('module.access:susdat,susdat')->group(function () {
    Route::get('substances/search/filter/', [SubstanceController::class, 'filter'])->name('substances.search.filter');
    Route::get('substances/search/search/', [SubstanceController::class, 'search'])->middleware('search.page')->name('substances.search.search');
    Route::get('csv/start/{query_log_id}', [SubstanceController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('susdat.csv.start');
    Route::get('csv/download/{filename}', [SubstanceController::class, 'downloadCsv'])->middleware('auth')->name('susdat.csv.download');
    Route::resource('substances', SubstanceController::class)->only(['index', 'show'])->where(['substance' => '[0-9]{1,18}'])->middlewareFor('index', 'search.page');

    Route::middleware(['auth', 'role:super_admin|admin|susdat'])->group(function () {
        Route::get('duplicates/filter/', [DuplicateController::class, 'filter'])->name('duplicates.filter');
        Route::get('duplicates/records/{pivot}/{pivot_value}', [DuplicateController::class, 'records'])->name('duplicates.records');
        Route::post('duplicates/records/handle', [DuplicateController::class, 'handleDuplicates'])->name('duplicates.handleDuplicates');
        Route::get('duplicates/merge-history', [DuplicateController::class, 'mergeHistory'])->name('duplicates.mergeHistory');
        Route::post('duplicates/{id}/restore', [DuplicateController::class, 'restore'])->where('id', '[0-9]{1,18}')->name('duplicates.restore');

        Route::resource('substances', SubstanceController::class)->only(['create', 'store', 'edit', 'update'])->where(['substance' => '[0-9]{1,18}']);
        Route::resource('duplicates', DuplicateController::class)->only(['index']);

        Route::get('substances-audited', [SubstanceController::class, 'withAudits'])->name('substances.audited');
        Route::get('substances/{substance}/audits', [SubstanceController::class, 'audits'])->where('substance', '[0-9]{1,18}')->name('substances.audits');
    });

    // "Fetch Missing Names" (super_admin): listed SUSDAT substances without a name and filled the
    // names in from the NDS1 SUSDAT API (https://www.norman-network.com/nds/api/susdat/nsid/{nsid}/JSON).
    // Disabled 2026-11-26: NDS1 SUSDAT is discontinued, so there is nothing left to fetch from.
    // The controller methods (SubstanceController::missingNames, fetchMissingNames) and the view
    // (susdat/missing-names.blade.php) are kept; uncomment these routes to bring the page back.
    // Route::middleware(['auth', 'role:super_admin'])->group(function () {
    //     Route::get('substances-missing-names', [SubstanceController::class, 'missingNames'])->name('substances.missing-names');
    //     Route::post('substances-fetch-missing-names', [SubstanceController::class, 'fetchMissingNames'])->name('substances.fetch-missing-names');
    // });

    // Batch Conversion Routes
    Route::get('batch', [App\Http\Controllers\Susdat\BatchConversionController::class, 'index'])->name('susdat.batch.index');
    Route::post('batch/convert', [App\Http\Controllers\Susdat\BatchConversionController::class, 'convert'])->middleware('throttle:susdat-batch-convert')->name('susdat.batch.convert');
    Route::get('batch/update', [App\Http\Controllers\Susdat\BatchConversionController::class, 'update'])->name('susdat.batch.update');
    Route::get('batch/download/csv', [App\Http\Controllers\Susdat\BatchConversionController::class, 'downloadCsv'])->middleware('auth')->name('susdat.batch.download.csv');
    Route::get('batch/download/xlsx', [App\Http\Controllers\Susdat\BatchConversionController::class, 'downloadXlsx'])->middleware('auth')->name('susdat.batch.download.xlsx');
});

Route::prefix('empodat')->middleware('module.access:empodat,empodat')->group(function () {
    Route::get('search/filter/', [EmpodatController::class, 'filter'])->name('codsearch.filter');
    Route::get('search/search/', [EmpodatController::class, 'search'])->middleware('search.page')->name('codsearch.search');
    Route::post('search/timing/{queryLog}', App\Http\Controllers\Empodat\SearchTimingController::class)->where('queryLog', '[0-9]{1,18}')->middleware('throttle:30,1')->name('codsearch.timing');
    Route::get('search/downloadjob/{query_log_id}', [EmpodatController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('codsearch.download');
    Route::get('search/download/{filename}', [EmpodatController::class, 'downloadCsv'])->middleware('auth')
        ->name('csv.download');
    Route::resource('search', EmpodatController::class)->where(['search' => '[0-9]{1,18}'])->names([
        'index' => 'codsearch.index',
        'create' => 'codsearch.create',
        'store' => 'codsearch.store',
        'show' => 'codsearch.show',
        'edit' => 'codsearch.edit',
        'update' => 'codsearch.update',
        'destroy' => 'codsearch.destroy',
    ]);

    // Public routes
    Route::resource('home', EmpodatHomeController::class)->only(['index'])->names([
        'index' => 'codhome.index',
    ]);

    // Authenticated routes

    // generate unique search tables (super-admin dashboard operation buttons)
    Route::middleware(['auth', 'role:super_admin'])->group(function () {
        Route::post('unique/search/country', [UniqueSearchController::class, 'countries'])->name('cod.unique.search.countries');
        Route::post('unique/search/matrix', [UniqueSearchController::class, 'matrices'])->name('cod.unique.search.matrices');

        Route::post('unique/search/dbentity', [UniqueSearchController::class, 'updateDatabaseEntitiesCounts'])->name('update.dbentities.counts');
        Route::post('unique/search/dbentity/lastupdate', [UniqueSearchController::class, 'updateDatabaseEntitiesLastUpdate'])->name('update.dbentities.lastupdate');
    });

    Route::get('templates/entity/{code}', [EmpodatHomeController::class, 'specificIndex'])->name('empodat.templates');

    Route::prefix('statistics')->group(function () {
        // Main statistics overview
        Route::get('/', [EmpodatStatisticsController::class, 'index'])->name('empodat.statistics.index');
        Route::post('generate', [EmpodatStatisticsController::class, 'generateStatistics'])->middleware('auth')->name('empodat.statistics.generate');

        // Country Year Statistics
        Route::get('country-year', [EmpodatStatisticsController::class, 'viewCountryStats'])->name('empodat.statistics.countryYear');

        // Matrix Statistics
        Route::get('matrix', [EmpodatStatisticsController::class, 'matrix'])->name('empodat.statistics.matrix');

        // Substance Statistics
        Route::get('substance', [EmpodatStatisticsController::class, 'substance'])->name('empodat.statistics.substance');

        // Country Statistics (simple, without years)
        Route::get('country', [EmpodatStatisticsController::class, 'country'])->name('empodat.statistics.country');

        // QA/QC Statistics (placeholder for future)
        Route::get('quality', [EmpodatStatisticsController::class, 'quality'])->name('empodat.statistics.quality');

        // CSV Downloads
        Route::get('download', [EmpodatStatisticsController::class, 'downloadCsv'])->middleware('auth')->name('empodat.statistics.download');

    });

});

Route::prefix('ecotox')->middleware('module.access:ecotox,ecotox')->group(function () {
    Route::resource('ecotoxhome', EcotoxHomeController::class)->only(['index']);

    Route::prefix('lowestpnec')->group(function () {
        Route::get('index', [LowestPNECController::class, 'index'])->name('ecotox.lowestpnec.index');
        Route::get('data', [LowestPNECController::class, 'getData'])->name('ecotox.lowestpnec.data');
        Route::get('show/{sus_id}', [LowestPNECController::class, 'show'])->where('sus_id', '[0-9]{1,9}')->name('ecotox.lowestpnec.show');
        Route::get('countAll', [LowestPNECController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('ecotox.lowestpnec.countAll');
        Route::post('csv/export', [LowestPNECController::class, 'startDownloadJob'])->middleware('auth')->middleware('export.limit')->name('ecotox.lowestpnec.csv.export');
        Route::get('csv/download/{exportDownload}', [LowestPNECController::class, 'downloadCsv'])->where('exportDownload', '[0-9]{1,18}')->middleware('auth')->name('ecotox.lowestpnec.csv.download');
    });

    Route::prefix('data')->group(function () {
        Route::get('search/filter/', [EcotoxController::class, 'filter'])->name('ecotox.data.search.filter');
        Route::get('search/search/', [EcotoxController::class, 'search'])->middleware('search.page')->name('ecotox.data.search.search');
        Route::get('search/export/', [EcotoxController::class, 'exportCsv'])->middleware('auth')->middleware('export.limit')->name('ecotox.data.search.export');
        Route::middleware(['auth', 'role:super_admin|admin|ecotox'])->group(function () {
            Route::get('show/{id}', [EcotoxController::class, 'show'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('ecotox.data.show');
            Route::get('form/{id}', [EcotoxController::class, 'showForm'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('ecotox.data.form');
            Route::get('changes/{ecotoxId}/{columnName}', [EcotoxController::class, 'getChanges'])->name('ecotox.data.changes');
        });
    });

    Route::prefix('admin')->middleware(['auth', 'role:super_admin|admin'])->group(function () {
        Route::get('multiple', [EcotoxLowestPnecAdminController::class, 'multiple'])->name('ecotox.admin.multiple');
        Route::get('multiple/export', [EcotoxLowestPnecAdminController::class, 'exportMultiple'])->middleware('export.limit')->name('ecotox.admin.multiple.export');
        Route::post('multiple/active/{lowestId}', [EcotoxLowestPnecAdminController::class, 'setActive'])->where('lowestId', '[0-9]{1,18}')->name('ecotox.admin.multiple.active');
        Route::get('summary', [EcotoxLowestPnecAdminController::class, 'summary'])->name('ecotox.admin.summary');
        Route::middleware('role:super_admin')->group(function () {
            Route::get('verified', [EcotoxLowestPnecAdminController::class, 'verified'])->name('ecotox.admin.verified');
            Route::post('verified/recalculate', [EcotoxLowestPnecAdminController::class, 'recalculate'])->name('ecotox.admin.verified.recalculate');
        });
    });

    Route::get('file/{source}/{fileId}', [EcotoxFileController::class, 'download'])->whereIn('source', ['1', '2'])->where('fileId', '[0-9]{1,18}')->middleware(['auth', 'role:super_admin|admin|ecotox'])->name('ecotox.file.download');

    Route::get('e/countAll', [EcotoxController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('ecotox.ecotox.countAll');
    Route::get('ee/countAll', [EcotoxHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('ecotox.countAll');
    Route::get('unique/search/substances', [EcotoxHomeController::class, 'syncNewSubstances'])->middleware(['auth', 'role:super_admin'])->name('ecotox.unique.search.substances');
    Route::get('unique/search/substances/pnec3', [EcotoxHomeController::class, 'syncNewSubstancesPnec3'])->middleware(['auth', 'role:super_admin'])->name('ecotox.unique.search.substances.pnec3');

    // CRED Evaluation routes
    Route::prefix('credevaluation')->middleware(['auth', 'role:super_admin|admin|ecotox'])->group(function () {
        Route::resource('home', EcotoxCREDEvaluationHomeController::class)->only(['index'])->names(['index' => 'ecotox.credevaluation.home.index']);
        Route::get('search/filter/', [EcotoxCREDEvaluationController::class, 'filter'])->name('ecotox.credevaluation.search.filter');
        Route::get('search/search/', [EcotoxCREDEvaluationController::class, 'search'])->name('ecotox.credevaluation.search.search');
        // Narrower than the group's role:super_admin|admin|ecotox — this specific
        // record-count refresh operation is super-admin only.
        Route::get('countAll', [EcotoxCREDEvaluationController::class, 'countAll'])->middleware('role:super_admin')->name('ecotox.credevaluation.countAll');

        // CRED Evaluation Form Routes
        Route::get('form/{recordId}', [EcotoxCREDEvaluationController::class, 'showForm'])->name('ecotox.credevaluation.form');
        Route::get('form/{recordId}/pdf/{userId}', EcotoxCredEvaluationPdfController::class)->where('userId', '[0-9]{1,18}')->name('ecotox.credevaluation.pdf');
    });

    // Quality Target routes
    Route::prefix('quality')->group(function () {
        Route::get('/', [EcotoxQualityController::class, 'index'])->name('ecotox.quality.index');
        Route::get('search/filter/', [EcotoxQualityController::class, 'filter'])->name('ecotox.quality.search.filter');
        Route::get('search/search/', [EcotoxQualityController::class, 'search'])->name('ecotox.quality.search.search');
        Route::get('search/export/', [EcotoxQualityController::class, 'exportCsv'])->middleware('auth')->middleware('export.limit')->name('ecotox.quality.search.export');
        Route::post('vote', [EcotoxQualityController::class, 'vote'])->middleware(['auth', 'role:super_admin|admin|ecotox'])->name('ecotox.quality.vote');
        Route::get('record/pnec/{normanPnecId}', [EcotoxQualityRecordController::class, 'pnec'])->where('normanPnecId', '[A-Za-z0-9_-]{1,64}')->name('ecotox.quality.record.pnec');
        Route::get('record/biotest/{ecotoxId}', [EcotoxQualityRecordController::class, 'biotest'])->where('ecotoxId', '[A-Za-z0-9_-]{1,64}')->name('ecotox.quality.record.biotest');
        Route::get('form/{id}', [EcotoxQualityController::class, 'showForm'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('ecotox.quality.form');
        Route::get('changes/{pnecId}/{columnName}', [EcotoxQualityController::class, 'getChanges'])->name('ecotox.quality.changes');
    });

    // PNEC Derivation routes
    Route::prefix('pnecderivation')->group(function () {
        Route::middleware(['auth', 'role:super_admin|admin|ecotox'])->group(function () {
            Route::get('/', [EcotoxPnecDerivationController::class, 'index'])->name('ecotox.pnecderivation.index');
            Route::get('substance/{substanceId}', [EcotoxPnecDerivationController::class, 'show'])->where('substanceId', '[0-9]{1,18}')->name('ecotox.pnecderivation.show');
        });
        Route::get('countAll', [EcotoxPnecDerivationController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('ecotox.pnecderivation.countAll');
        Route::get('pdf/{derId}', EcotoxPnecDerivationPdfController::class)->where('derId', '[0-9]{1,18}')->name('ecotox.pnecderivation.pdf');
    });

});

Route::prefix('sle')->middleware('module.access:sle,sle')->group(function () {
    Route::get('slehome', [SuspectListExchangeHomeController::class, 'index'])->name('slehome.index');
    // Route::resource('slehome', SuspectListExchangeHomeController::class)->middleware('auth')->only(['create', 'store', 'edit', 'update', 'destroy']);

    Route::get('slehome/countAll', [SuspectListExchangeHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('slehome.countAll');

    // CRUD routes for SuspectListExchangeSource
    Route::get('sources', [SuspectListExchangeController::class, 'main'])->name('sle.sources.index')->withoutMiddleware(['auth', 'role:admin|super_admin']);
    Route::get('sources/database', [SuspectListExchangeController::class, 'index'])->name('sle.sources.database')->middleware('auth');
    Route::get('sources/refresh', [SuspectListExchangeController::class, 'refresh'])->name('sle.sources.refresh')->middleware('auth');
    Route::resource('sources', SuspectListExchangeController::class)->middleware('auth')->except(['index'])->names([
        'create' => 'sle.sources.create',
        'store' => 'sle.sources.store',
        'show' => 'sle.sources.show',
        'edit' => 'sle.sources.edit',
        'update' => 'sle.sources.update',
        'destroy' => 'sle.sources.destroy',
    ]);
});

Route::prefix('arbg')->middleware('module.access:arbg,arbg')->group(function () {
    Route::resource('arbghome', ARBGHomeController::class)->only(['index']);
    Route::get('countAll', [ARBGHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('arbg.countAll');
    Route::get('bacteria/countAll', [ARBGHomeController::class, 'countAllBacteria'])->middleware(['auth', 'role:super_admin'])->name('arbg.bacteria.countAll');

    Route::prefix('bacteria')->group(function () {
        Route::get('search/filter/', [BacteriaController::class, 'filter'])->name('arbg.bacteria.search.filter');
        Route::get('search/search/', [BacteriaController::class, 'search'])->middleware('search.page')->name('arbg.bacteria.search.search');
        Route::get('search/downloadjob/{query_log_id}', [BacteriaController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('arbg.bacteria.search.download');
        Route::get('search/download/{filename}', [BacteriaController::class, 'downloadCsv'])->middleware('auth')
            ->name('arbg.bacteria.csv.download');
        Route::get('countAll', [ARBGHomeController::class, 'countAllBacteria'])->middleware(['auth', 'role:super_admin'])->name('arbg.bacteria.countAll');

        // Statistics routes
        Route::prefix('statistics')->group(function () {
            Route::get('/', [BacteriaStatisticsController::class, 'index'])->name('arbg.bacteria.statistics.index');
            Route::get('per-country', [BacteriaStatisticsController::class, 'perCountry'])->name('arbg.bacteria.statistics.perCountry');
            Route::get('per-year', [BacteriaStatisticsController::class, 'perYear'])->name('arbg.bacteria.statistics.perYear');
            Route::get('per-matrix', [BacteriaStatisticsController::class, 'perMatrix'])->name('arbg.bacteria.statistics.perMatrix');
            Route::post('generate', [BacteriaStatisticsController::class, 'generateAll'])->middleware(['auth', 'role:super_admin|admin'])->name('arbg.bacteria.statistics.generate');
        });

        Route::get('{id}', [BacteriaController::class, 'show'])->where('id', '[0-9]{1,18}')->name('arbg.bacteria.show');
    });

    Route::prefix('gene')->group(function () {
        Route::get('search/filter/', [GeneController::class, 'filter'])->name('arbg.gene.search.filter');
        Route::get('search/search/', [GeneController::class, 'search'])->middleware('search.page')->name('arbg.gene.search.search');
        Route::get('search/downloadjob/{query_log_id}', [GeneController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('arbg.gene.search.download');
        Route::get('search/download/{filename}', [GeneController::class, 'downloadCsv'])->middleware('auth')
            ->name('arbg.gene.csv.download');
        Route::get('countAll', [ARBGHomeController::class, 'countAllGene'])->middleware(['auth', 'role:super_admin'])->name('arbg.gene.countAll');

        // Statistics routes
        Route::prefix('statistics')->group(function () {
            Route::get('/', [GeneStatisticsController::class, 'index'])->name('arbg.gene.statistics.index');
            Route::get('per-country', [GeneStatisticsController::class, 'perCountry'])->name('arbg.gene.statistics.perCountry');
            Route::get('per-year', [GeneStatisticsController::class, 'perYear'])->name('arbg.gene.statistics.perYear');
            Route::get('per-matrix', [GeneStatisticsController::class, 'perMatrix'])->name('arbg.gene.statistics.perMatrix');
            Route::post('generate', [GeneStatisticsController::class, 'generateAll'])->middleware(['auth', 'role:super_admin|admin'])->name('arbg.gene.statistics.generate');
        });

        Route::get('{id}', [GeneController::class, 'show'])->where('id', '[0-9]{1,18}')->name('arbg.gene.show');
    });

});

Route::prefix('indoor')->middleware('module.access:indoor,indoor')->group(function () {
    Route::resource('indoorhome', IndoorHomeController::class)->only(['index']);

    Route::get('search/filter/', [IndoorController::class, 'filter'])->name('indoor.search.filter');
    Route::get('search/search/', [IndoorController::class, 'search'])->middleware('search.page')->name('indoor.search.search');
    Route::get('search/downloadjob/{query_log_id}', [IndoorController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('indoor.search.download');
    Route::get('search/download/{filename}', [IndoorController::class, 'downloadCsv'])->middleware('auth')->name('indoor.csv.download');

    Route::get('indoor/countAll', [IndoorHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('indoor.countAll');

    // Statistics routes
    Route::prefix('statistics')->group(function () {
        Route::get('/', [IndoorStatisticsController::class, 'index'])->name('indoor.statistics.index');
        Route::get('per-country', [IndoorStatisticsController::class, 'perCountry'])->name('indoor.statistics.perCountry');
        Route::get('per-matrix', [IndoorStatisticsController::class, 'perMatrix'])->name('indoor.statistics.perMatrix');
        Route::get('per-environment-type', [IndoorStatisticsController::class, 'perEnvironmentType'])->name('indoor.statistics.perEnvironmentType');
        Route::get('per-environment-category', [IndoorStatisticsController::class, 'perEnvironmentCategory'])->name('indoor.statistics.perEnvironmentCategory');
        Route::post('generate', [IndoorStatisticsController::class, 'generateAll'])->middleware(['auth', 'role:super_admin|admin'])->name('indoor.statistics.generate');
    });

    Route::get('{id}', [IndoorController::class, 'show'])->where('id', '[0-9]{1,18}')->name('indoor.show');
});

Route::prefix('passive')->middleware('module.access:passive,passive')->group(function () {
    Route::resource('passivehome', PassiveHomeController::class)->only(['index']);

    Route::get('search/filter/', [PassiveController::class, 'filter'])->name('passive.search.filter');
    Route::get('search/search/', [PassiveController::class, 'search'])->middleware('search.page')->name('passive.search.search');
    Route::get('search/downloadjob/{query_log_id}', [PassiveController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('passive.search.download');
    Route::get('search/download/{filename}', [PassiveController::class, 'downloadCsv'])->middleware('auth')
        ->name('passive.csv.download');
    Route::resource('search', PassiveController::class)->only(['show'])->where(['search' => '[0-9]{1,18}'])->names([
        'show' => 'passive.search.show',
    ]);

    Route::get('passive/countAll', [PassiveHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('passive.countAll');

    // Statistics routes
    Route::prefix('statistics')->group(function () {
        // Public routes - anyone can view
        Route::get('/', [PassiveStatisticsController::class, 'index'])->name('passive.statistics.index');
        Route::get('per-country', [PassiveStatisticsController::class, 'perCountry'])->name('passive.statistics.perCountry');
        Route::get('per-matrix', [PassiveStatisticsController::class, 'perMatrix'])->name('passive.statistics.perMatrix');
        Route::get('per-substance', [PassiveStatisticsController::class, 'perSubstance'])->name('passive.statistics.perSubstance');

        // Admin-only route for generation
        Route::post('generate', [PassiveStatisticsController::class, 'generateStatistics'])
            ->middleware(['auth', 'role:super_admin|admin'])
            ->name('passive.statistics.generate');
    });
});

Route::prefix('bioassays')->middleware('module.access:bioassay,bioassay')->group(function () {
    Route::resource('bioassayhome', BioassayHomeController::class)->only(['index']);

    Route::get('search/filter/', [BioassayController::class, 'filter'])->name('bioassay.search.filter');
    Route::get('search/search/', [BioassayController::class, 'search'])->middleware('search.page')->name('bioassay.search.search');
    Route::get('search/downloadjob/{query_log_id}', [BioassayController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('bioassay.search.download');
    Route::get('search/download/{filename}', [BioassayController::class, 'downloadCsv'])->middleware('auth')->name('bioassay.csv.download');

    Route::resource('search', BioassayController::class)->only(['show'])->where(['search' => '[0-9]{1,18}'])->names([
        'show' => 'bioassay.search.show',
    ]);

    Route::get('bioassay/countAll', [BioassayHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('bioassay.countAll');

    // Statistics routes
    Route::prefix('statistics')->group(function () {
        // Public routes - anyone can view
        Route::get('/', [BioassayStatisticsController::class, 'index'])->name('bioassay.statistics.index');
        Route::get('per-country', [BioassayStatisticsController::class, 'perCountry'])->name('bioassay.statistics.perCountry');
        Route::get('per-bioassay-name', [BioassayStatisticsController::class, 'perBioassayName'])->name('bioassay.statistics.perBioassayName');
        Route::get('per-endpoint', [BioassayStatisticsController::class, 'perEndpoint'])->name('bioassay.statistics.perEndpoint');
        Route::get('per-determinand', [BioassayStatisticsController::class, 'perDeterminand'])->name('bioassay.statistics.perDeterminand');
        Route::get('per-year', [BioassayStatisticsController::class, 'perYear'])->name('bioassay.statistics.perYear');

        // Admin-only route for generation
        Route::post('generate', [BioassayStatisticsController::class, 'generateStatistics'])
            ->middleware(['auth', 'role:super_admin|admin'])
            ->name('bioassay.statistics.generate');
    });
});

Route::prefix('sars')->middleware('module.access:sars,sars')->group(function () {

    Route::get('search/filter/', [SarsController::class, 'filter'])->name('sars.search.filter');
    Route::get('search/search/', [SarsController::class, 'search'])->middleware('search.page')->name('sars.search.search');
    Route::get('search/downloadjob/{query_log_id}', [SarsController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('sars.search.download');
    Route::get('search/download/{filename}', [SarsController::class, 'downloadCsv'])->middleware('auth')
        ->name('sars.csv.download');
    Route::resource('search', SarsController::class)->only(['show', 'edit', 'update'])->where(['search' => '[0-9]{1,18}'])->names([
        'show' => 'sars.search.show',
        'edit' => 'sars.search.edit',
        'update' => 'sars.search.update',
    ]);

    // Public routes
    Route::resource('home', SarsHomeController::class)->only(['index'])->names([
        'index' => 'sars.home.index',
    ]);

    // Authenticated routes

    // Statistics routes
    Route::prefix('statistics')->group(function () {
        // Public routes - anyone can view
        Route::get('/', [SarsStatisticsController::class, 'index'])->name('sars.statistics.index');
        Route::get('per-country', [SarsStatisticsController::class, 'perCountry'])->name('sars.statistics.perCountry');
        Route::get('per-matrix', [SarsStatisticsController::class, 'perMatrix'])->name('sars.statistics.perMatrix');
        Route::get('per-year', [SarsStatisticsController::class, 'perYear'])->name('sars.statistics.perYear');

        // Admin-only route for generation
        Route::post('generate', [SarsStatisticsController::class, 'generateStatistics'])
            ->middleware(['auth', 'role:super_admin|admin'])
            ->name('sars.statistics.generate');
    });
});

Route::prefix('literature')->middleware('module.access:literature,literature')->group(function () {

    Route::get('search/filter/', [LiteratureController::class, 'filter'])->name('literature.search.filter');
    Route::get('search/search/', [LiteratureController::class, 'search'])->middleware('search.page')->name('literature.search.search');
    Route::get('search/downloadjob/{query_log_id}', [LiteratureController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('literature.search.download');
    Route::get('search/download/{filename}', [LiteratureController::class, 'downloadCsv'])->middleware('auth')
        ->name('literature.csv.download');
    Route::resource('search', LiteratureController::class)->only(['show'])->where(['search' => '[0-9]{1,18}'])->names([
        'show' => 'literature.search.show',
    ]);
    // Placeholders: editing literature records is not built yet, both routes do nothing.
    Route::resource('search', LiteratureController::class)->middleware('auth')->only(['edit', 'update'])->where(['search' => '[0-9]{1,18}'])->names([
        'edit' => 'literature.search.edit',
        'update' => 'literature.search.update',
    ]);

    // Public routes
    Route::resource('home', LiteratureHomeController::class)->only(['index'])->names([
        'index' => 'literature.home.index',
    ]);

    // Authenticated routes

    // Count all records
    Route::get('literature/countAll', [LiteratureHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('literature.countAll');

    // Statistics routes
    Route::prefix('statistics')->group(function () {
        // Public routes - anyone can view
        Route::get('/', [LiteratureStatisticsController::class, 'index'])->name('literature.statistics.index');
        Route::get('per-country', [LiteratureStatisticsController::class, 'perCountry'])->name('literature.statistics.perCountry');
        Route::get('per-ecosystem', [LiteratureStatisticsController::class, 'perEcosystem'])->name('literature.statistics.perEcosystem');
        Route::get('per-class', [LiteratureStatisticsController::class, 'perClass'])->name('literature.statistics.perClass');
        Route::get('per-substance', [LiteratureStatisticsController::class, 'perSubstance'])->name('literature.statistics.perSubstance');

        // Admin-only route for generation
        Route::post('generate', [LiteratureStatisticsController::class, 'generateStatistics'])
            ->middleware(['auth', 'role:super_admin|admin'])
            ->name('literature.statistics.generate');
    });

    // Lookup Tables - Admin only routes
    Route::middleware(['auth', 'role:super_admin|admin'])->group(function () {
        // Life Stages
        Route::get('life_stages/download', [\App\Http\Controllers\Literature\LifeStageController::class, 'download'])->name('literature.life_stages.download');
        Route::resource('life_stages', \App\Http\Controllers\Literature\LifeStageController::class)->except(['destroy'])->names([
            'index' => 'literature.life_stages.index',
            'create' => 'literature.life_stages.create',
            'store' => 'literature.life_stages.store',
            'edit' => 'literature.life_stages.edit',
            'update' => 'literature.life_stages.update',
        ]);

        // Habitat Types
        Route::get('habitat_types/download', [\App\Http\Controllers\Literature\HabitatTypeController::class, 'download'])->name('literature.habitat_types.download');
        Route::resource('habitat_types', \App\Http\Controllers\Literature\HabitatTypeController::class)->except(['destroy'])->names([
            'index' => 'literature.habitat_types.index',
            'create' => 'literature.habitat_types.create',
            'store' => 'literature.habitat_types.store',
            'edit' => 'literature.habitat_types.edit',
            'update' => 'literature.habitat_types.update',
        ]);

        // Concentration Units
        Route::get('concentration_units/download', [\App\Http\Controllers\Literature\ConcentrationUnitController::class, 'download'])->name('literature.concentration_units.download');
        Route::resource('concentration_units', \App\Http\Controllers\Literature\ConcentrationUnitController::class)->except(['destroy'])->names([
            'index' => 'literature.concentration_units.index',
            'create' => 'literature.concentration_units.create',
            'store' => 'literature.concentration_units.store',
            'edit' => 'literature.concentration_units.edit',
            'update' => 'literature.concentration_units.update',
        ]);

        // Common Names
        Route::get('common_names/download', [\App\Http\Controllers\Literature\CommonNameController::class, 'download'])->name('literature.common_names.download');
        Route::resource('common_names', \App\Http\Controllers\Literature\CommonNameController::class)->except(['destroy'])->names([
            'index' => 'literature.common_names.index',
            'create' => 'literature.common_names.create',
            'store' => 'literature.common_names.store',
            'edit' => 'literature.common_names.edit',
            'update' => 'literature.common_names.update',
        ]);

        // Species
        Route::get('species/download', [\App\Http\Controllers\Literature\SpeciesController::class, 'download'])->name('literature.species.download');
        Route::resource('species', \App\Http\Controllers\Literature\SpeciesController::class)->except(['destroy'])->names([
            'index' => 'literature.species.index',
            'create' => 'literature.species.create',
            'store' => 'literature.species.store',
            'edit' => 'literature.species.edit',
            'update' => 'literature.species.update',
        ]);

        // Biota Sex
        Route::get('biota_sexs/download', [\App\Http\Controllers\Literature\BiotaSexController::class, 'download'])->name('literature.biota_sexs.download');
        Route::resource('biota_sexs', \App\Http\Controllers\Literature\BiotaSexController::class)->except(['destroy'])->names([
            'index' => 'literature.biota_sexs.index',
            'create' => 'literature.biota_sexs.create',
            'store' => 'literature.biota_sexs.store',
            'edit' => 'literature.biota_sexs.edit',
            'update' => 'literature.biota_sexs.update',
        ]);

        // Tissues
        Route::get('tissues/download-categories', [\App\Http\Controllers\Literature\TissueController::class, 'downloadCategories'])->name('literature.tissues.download_categories');
        Route::get('tissues/download-subcategories', [\App\Http\Controllers\Literature\TissueController::class, 'downloadSubcategories'])->name('literature.tissues.download_subcategories');
        Route::resource('tissues', \App\Http\Controllers\Literature\TissueController::class)->except(['destroy'])->names([
            'index' => 'literature.tissues.index',
            'create' => 'literature.tissues.create',
            'store' => 'literature.tissues.store',
            'edit' => 'literature.tissues.edit',
            'update' => 'literature.tissues.update',
        ]);

        // Type of Numeric Quantities
        Route::get('type_of_numeric_quantities/download', [\App\Http\Controllers\Literature\TypeOfNumericQuantityController::class, 'download'])->name('literature.type_of_numeric_quantities.download');
        Route::resource('type_of_numeric_quantities', \App\Http\Controllers\Literature\TypeOfNumericQuantityController::class)->except(['destroy'])->names([
            'index' => 'literature.type_of_numeric_quantities.index',
            'create' => 'literature.type_of_numeric_quantities.create',
            'store' => 'literature.type_of_numeric_quantities.store',
            'edit' => 'literature.type_of_numeric_quantities.edit',
            'update' => 'literature.type_of_numeric_quantities.update',
        ]);

        // Use Categories
        Route::get('use_categories/download', [\App\Http\Controllers\Literature\UseCategoryController::class, 'download'])->name('literature.use_categories.download');
        Route::resource('use_categories', \App\Http\Controllers\Literature\UseCategoryController::class)->except(['destroy'])->names([
            'index' => 'literature.use_categories.index',
            'create' => 'literature.use_categories.create',
            'store' => 'literature.use_categories.store',
            'edit' => 'literature.use_categories.edit',
            'update' => 'literature.use_categories.update',
        ]);
    });

});

// EmpodatSuspect Routes
Route::prefix('empodat_suspect')->middleware(['auth', 'module.access:empodat_suspect,empodat_suspect'])->group(function () {

    Route::get('search/filter/', [EmpodatSuspectController::class, 'filter'])->name('empodat_suspect.search.filter');
    Route::get('search/search/', [EmpodatSuspectController::class, 'search'])->middleware('search.page')->name('empodat_suspect.search.search');
    Route::get('search/downloadjob/{query_log_id}', [EmpodatSuspectController::class, 'startDownloadJob'])->where('query_log_id', '[0-9]{1,18}')->middleware('export.limit')->name('empodat_suspect.search.download');
    Route::get('search/download/{filename}', [EmpodatSuspectController::class, 'downloadCsv'])->middleware('auth')
        ->name('empodat_suspect.csv.download');
    Route::resource('search', EmpodatSuspectController::class)->only(['show'])->where(['search' => '[0-9]{1,18}'])->names([
        'show' => 'empodat_suspect.search.show',
    ]);

    // Public routes
    Route::resource('home', EmpodatSuspectHomeController::class)->only(['index'])->names([
        'index' => 'empodat_suspect.home.index',
    ]);

    // Authenticated routes

    // Count all records
    Route::get('empodat_suspect/countAll', [EmpodatSuspectHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('empodat_suspect.countAll');

    // Statistics
    Route::prefix('statistics')->group(function () {
        // Main statistics overview
        Route::get('/', [EmpodatSuspectStatisticsController::class, 'index'])->name('empodat_suspect.statistics.index');

        // Generate all statistics
        Route::post('generate', [EmpodatSuspectStatisticsController::class, 'generateStatistics'])->middleware('role:super_admin')->name('empodat_suspect.statistics.generate');

        // Individual statistic views
        Route::get('substances-by-sample-code', [EmpodatSuspectStatisticsController::class, 'substancesBySampleCode'])->name('empodat_suspect.statistics.substancesBySampleCode');
        Route::get('records-by-sample-code', [EmpodatSuspectStatisticsController::class, 'recordsBySampleCode'])->name('empodat_suspect.statistics.recordsBySampleCode');
        Route::get('substances-by-country', [EmpodatSuspectStatisticsController::class, 'substancesByCountry'])->name('empodat_suspect.statistics.substancesByCountry');
        Route::get('records-by-country', [EmpodatSuspectStatisticsController::class, 'recordsByCountry'])->name('empodat_suspect.statistics.recordsByCountry');
        Route::get('records-by-confidence-interval', [EmpodatSuspectStatisticsController::class, 'recordsByConfidenceInterval'])->name('empodat_suspect.statistics.recordsByConfidenceInterval');
    });

    // Command Center (super-admin only): queues the empodat-suspect:* materialized-view refresh commands
    Route::prefix('commands')->middleware(['auth', 'permission:empodat-suspect.refresh'])->group(function () {
        Route::get('/', [EmpodatSuspectCommandCenterController::class, 'index'])->name('empodat_suspect.commands.index');
    });

});

Route::prefix('prioritisation')->middleware('module.access:prioritisation,prioritisation')->group(function () {
    Route::resource('prioritisationhome', PrioritisationHomeController::class)->only(['index']);

    Route::get('/monitoring-scarce', [MonitoringScarceController::class, 'index'])->name('prioritisation.monitoring-scarce.index');
    Route::get('/monitoring-danube', [MonitoringDanubeController::class, 'index'])->name('prioritisation.monitoring-danube.index');

    Route::get('/modelling-scarce', [ModellingScarceController::class, 'index'])->middleware('search.page')->name('prioritisation.modelling-scarce.index');
    Route::get('/modelling-scarce/{id}', [ModellingScarceController::class, 'show'])->where('id', '[0-9]{1,18}')->name('prioritisation.modelling-scarce.show');
    Route::get('/modelling-danube', [ModellingDanubeController::class, 'index'])->middleware('search.page')->name('prioritisation.modelling-danube.index');
    Route::get('/modelling-danube/{id}', [ModellingDanubeController::class, 'show'])->where('id', '[0-9]{1,18}')->name('prioritisation.modelling-danube.show');

    Route::get('/monitoring-scarce/{id}', [MonitoringScarceController::class, 'show'])->where('id', '[0-9]{1,18}')->name('prioritisation.monitoring-scarce.show');
    Route::get('/monitoring-danube/{id}', [MonitoringDanubeController::class, 'show'])->where('id', '[0-9]{1,18}')->name('prioritisation.monitoring-danube.show');

    // CSV Download routes (require authentication)
    Route::get('/modelling-danube/download/csv', [ModellingDanubeController::class, 'downloadCsv'])->middleware('auth')->middleware('export.limit')->name('prioritisation.modelling-danube.csv');
    Route::get('/modelling-scarce/download/csv', [ModellingScarceController::class, 'downloadCsv'])->middleware('auth')->middleware('export.limit')->name('prioritisation.modelling-scarce.csv');
    Route::get('/monitoring-danube/download/csv', [MonitoringDanubeController::class, 'downloadCsv'])->middleware('auth')->middleware('export.limit')->name('prioritisation.monitoring-danube.csv');
    Route::get('/monitoring-scarce/download/csv', [MonitoringScarceController::class, 'downloadCsv'])->middleware('auth')->middleware('export.limit')->name('prioritisation.monitoring-scarce.csv');

    Route::get('prioritisation/countAll', [PrioritisationHomeController::class, 'countAll'])->middleware(['auth', 'role:super_admin'])->name('prioritisation.countAll');
});

Route::prefix('hazards')->middleware(['auth', 'module.access:hazards,hazards'])->group(function () {
    Route::get('hazardshome', [HazardsHomeController::class, 'index'])->name('hazardshome.index');

    Route::prefix('data')->group(function () {
        Route::get('search/filter/', [HazardsDataController::class, 'filter'])->name('hazards.data.search.filter');
        Route::get('search/search/', [HazardsDataController::class, 'search'])->middleware('search.page')->name('hazards.data.search.search');
        Route::get('show/{id}', [HazardsDataController::class, 'show'])->name('hazards.data.show')->where('id', '[0-9]{1,18}');
        Route::get('form/{id}', [HazardsDataController::class, 'showForm'])->name('hazards.data.form')->where('id', '[0-9]{1,18}');
    });

    Route::get('derivation/search/filter', [HazardsDerivationController::class, 'filter'])->name('hazards.derivation.search.filter');
    Route::get('derivation/search/search', [HazardsDerivationController::class, 'search'])->name('hazards.derivation.search.search');
    Route::get('derivation/{susdatSubstanceId}', [HazardsDerivationController::class, 'index'])->name('hazards.derivation.index')->where('susdatSubstanceId', '[0-9]{1,18}');
    Route::post('derivation/vote', [HazardsDerivationController::class, 'vote'])->middleware('role:super_admin|admin|hazards')->name('hazards.derivation.vote');
    Route::post('derivation/vote/remove', [HazardsDerivationController::class, 'removeVote'])->middleware('role:super_admin|admin|hazards')->name('hazards.derivation.vote.remove');
    Route::get('derivation/substance-data/{id}', [HazardsDerivationController::class, 'substanceDataJson'])->name('hazards.derivation.substance-data.show')->where('id', '[0-9]{1,18}');
    Route::get('derivation/metadata/{selectionId}', [HazardsDerivationController::class, 'metadataShow'])->name('hazards.derivation.metadata.show')->where('selectionId', '[0-9]{1,18}');
    Route::get('derivation/metadata/{selectionId}/json', [HazardsDerivationController::class, 'metadataJson'])->name('hazards.derivation.metadata.json')->where('selectionId', '[0-9]{1,18}');
    Route::get('classification/search/filter', [HazardsClassificationController::class, 'filter'])->name('hazards.classification.search.filter');
    Route::get('classification/search/search', [HazardsClassificationController::class, 'search'])->name('hazards.classification.search.search');
    Route::get('classification/{susdatSubstanceId}', [HazardsClassificationController::class, 'index'])->name('hazards.classification.index')->where('susdatSubstanceId', '[0-9]{1,18}');
    Route::post('classification/vote', [HazardsClassificationController::class, 'vote'])->middleware('role:super_admin|admin|hazards')->name('hazards.classification.vote');
});
Route::prefix('hazards')->middleware(['auth', 'role:super_admin'])->group(function () {
    // TODO (Lubos, hazards review): nothing in the UI calls this route; it dispatches FetchHazardsDataJob.
    // Decide whether it gets a button (e.g. on System Settings) or is removed. super_admin only until then.
    Route::post('fetch', [HazardsController::class, 'fetch'])->name('hazards.fetch');
    Route::post('substance-data/fill', [HazardsComptoxSubstanceDataController::class, 'fill'])->name('hazards.substance_data.fill');
    Route::get('countAll', [HazardsHomeController::class, 'countAll'])->name('hazards.countAll');
});

Route::prefix('microplastics')->middleware(['auth', 'module.access:microplastics,microplastics'])->group(function () {
    Route::get('/', [MicroplasticsHomeController::class, 'index'])->name('microplastics.home.index');
});

Route::prefix('bioactivity')->name('bioactivity.')->middleware(['auth', 'module.access:bioactivity,bioactivity'])->group(function () {
    Route::get('/', [BioactivityHomeController::class, 'index'])->name('home.index');
    Route::match(['get', 'post'], 'search', [BioactivitySearchController::class, 'filter'])->name('search.filter');
    Route::match(['get', 'post'], 'results', [BioactivitySearchController::class, 'search'])->middleware('search.page')->name('search.results');
    Route::post('results/export', [BioactivitySearchController::class, 'export'])->name('search.export');
    Route::get('records/{bioactivity}', [BioactivityController::class, 'show'])->name('search.show');
});

Route::get('/send-test-email', [EmailTestController::class, 'sendTestEmail'])->middleware(['auth', 'role:super_admin']);

Route::post('/csp-report', \App\Http\Controllers\CspReportController::class)
    ->middleware('throttle:20,1')
    ->name('csp.report');

require __DIR__.'/auth.php';
