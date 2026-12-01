<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AwardAdminController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\DiplomaAdminController;
use App\Http\Controllers\Admin\DxccUpdateController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\EventAdminController;
use App\Http\Controllers\Admin\EventTestController;
use App\Http\Controllers\Admin\EventUploaderController;
use App\Http\Controllers\Admin\LogAdminController;
use App\Http\Controllers\Admin\LoTWController;
use App\Http\Controllers\Admin\QrzController;
use App\Http\Controllers\Admin\QrzStatusController;
use App\Http\Controllers\Admin\RejectedQsoController;
use App\Http\Controllers\Admin\RejectedSwlController;
use App\Http\Controllers\Admin\SwlCabrilloController;
use App\Http\Controllers\Admin\SessionAuditController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserAdminController;
use App\Http\Controllers\AdifExportController;
use App\Http\Controllers\EventSwlCabrilloController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\DiplomaController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Dashboard\ActivityController;
use App\Http\Controllers\Dashboard\AdifUploadController;
use App\Http\Controllers\Dashboard\CockpitController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\DxccEnrichController;
use App\Http\Controllers\Dashboard\LogbookController;
use App\Http\Controllers\Dashboard\QsoNotesController;
use App\Http\Controllers\Dashboard\SessionController;
use App\Http\Controllers\Dashboard\PropagationController;
use App\Http\Controllers\Dashboard\SwlManualEntryController;
use App\Http\Controllers\Dashboard\UploadsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

// ── Public ────────────────────────────────────────────────────────────────────

Route::get('/locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

Route::get('/', HomeController::class)->name('home');
Route::get('/event/{slug}', [EventController::class, 'show'])->name('event.show');
Route::get('/event/{slug}/status-image', [StatusController::class, 'onAirImage'])->name('event.status-image');
Route::get('/search', SearchController::class)->name('search');
Route::get('/event/{slug}/diploma-pdf', [DiplomaController::class, 'download'])->name('event.diploma-pdf');
Route::post('/event/{slug}/swl-cabrillo', [EventSwlCabrilloController::class, 'upload'])->name('event.swl-cabrillo');

// QSL PDF stub (Phase 8+)
Route::get('/event/{slug}/qsl-pdf', fn() => abort(501))->name('event.qsl-pdf');

// ── Auth (guests only) ────────────────────────────────────────────────────────

Route::middleware('guest')->group(function () {
    Route::get('/login',    [LoginController::class, 'show'])->name('auth.login');
    Route::post('/login',   [LoginController::class, 'store'])->name('auth.login.store')->middleware(['detect.device', 'throttle:login']);

    Route::get('/register',  [RegisterController::class, 'show'])->name('auth.register');
    Route::post('/register', [RegisterController::class, 'store'])->name('auth.register.store')->middleware('throttle:register');

    Route::get('/forgot-password',   [ForgotPasswordController::class, 'show'])->name('auth.forgot-password');
    Route::post('/forgot-password',  [ForgotPasswordController::class, 'store'])->name('auth.forgot-password.store')->middleware('throttle:forgot-password');

    Route::get('/reset-password',    [ResetPasswordController::class, 'show'])->name('auth.reset-password');
    Route::post('/reset-password',   [ResetPasswordController::class, 'store'])->name('auth.reset-password.store')->middleware('throttle:reset-password');
});

// ── Authenticated ─────────────────────────────────────────────────────────────

Route::middleware(['auth', 'password.changed'])->group(function () {

    Route::post('/logout', LogoutController::class)->name('auth.logout');

    Route::get('/change-password',   [ChangePasswordController::class, 'show'])->name('auth.change-password');
    Route::patch('/change-password', [ChangePasswordController::class, 'store'])->name('auth.change-password.update');

    // ── Diploma + ADIF (operator, per-event) ──────────────────────────────────
    Route::get('/event/{slug}/adif',        AdifExportController::class)->name('event.adif');

    // ── Operator dashboard ────────────────────────────────────────────────────
    Route::prefix('dashboard')->name('dashboard.')->group(function () {
        Route::get('/',        [DashboardController::class, 'index'])->name('index')->middleware('detect.device');
        Route::get('/cockpit', [CockpitController::class, 'index'])->name('cockpit')->middleware('detect.device');
        Route::get('/upload',  [AdifUploadController::class, 'show'])->name('upload');
        Route::post('/upload', [AdifUploadController::class, 'store'])->name('upload.store');
        Route::get   ('/uploads',      [UploadsController::class, 'index'])->name('uploads');
        Route::delete('/uploads/{log}', [UploadsController::class, 'destroy'])->name('uploads.destroy');
        Route::get   ('/logbook',      [LogbookController::class, 'index'])->name('logbook');
        Route::get   ('/enrich-dxcc',  [DxccEnrichController::class, 'show'])->name('enrich-dxcc.show');
        Route::post  ('/enrich-dxcc',  [DxccEnrichController::class, 'store'])->name('enrich-dxcc.store');
        Route::post  ('/qso',          [LogbookController::class, 'store'])->name('qso.store');
        Route::patch ('/qso/{qso}',     [LogbookController::class, 'update'])->name('qso.update');
        Route::post  ('/qso/{qso}/swl', [LogbookController::class, 'storeSwl'])->name('qso.swl.store');
        Route::patch ('/swl/{swl}',     [LogbookController::class, 'updateSwl'])->name('swl.update');
        Route::delete('/swl/{swl}',     [LogbookController::class, 'destroySwl'])->name('swl.destroy');
        Route::delete('/qso/{qso}',     [LogbookController::class, 'destroy'])->name('qso.destroy');
        Route::get   ('/swl/entry',     [SwlManualEntryController::class, 'show'])->name('swl.entry');
        Route::post  ('/swl/entry',     [SwlManualEntryController::class, 'store'])->name('swl.entry.store');

        // On Air Sessions
        Route::post ('/session/start',        [SessionController::class, 'startSession'])->name('session.start');
        Route::post ('/session/end',          [SessionController::class, 'endSession'])->name('session.end');
        Route::post ('/session/qso',          [SessionController::class, 'storeQso'])->name('session.qso.store');
        Route::patch('/session/qso/{qso}',    [SessionController::class, 'updateQso'])->name('session.qso.update');
        Route::post ('/session/validate-adif',[SessionController::class, 'validateAdif'])->name('session.validate-adif');
        Route::get  ('/session/live/{event}', [SessionController::class, 'liveOperators'])->name('session.live');
        Route::post ('/session/qrz/lookup',    [SessionController::class, 'qrzLookup'])->name('session.qrz.lookup');
        Route::post ('/session/qrz/search',    [SessionController::class, 'qrzSearch'])->name('session.qrz.search');
        Route::get  ('/callbook/lookup',        [SessionController::class, 'callbookLookup'])->name('callbook.lookup');

        Route::get  ('/propagation',      [PropagationController::class, 'show'])->name('propagation');
        Route::post ('/propagation/chat', [PropagationController::class, 'chat'])->name('propagation.chat')->middleware('throttle:ai-chat');

        Route::get   ('/profile', [App\Http\Controllers\Dashboard\ProfileController::class, 'show'])->name('profile');
        Route::patch('/profile', [App\Http\Controllers\Dashboard\ProfileController::class, 'update'])->name('profile.update');
        Route::post ('/profile/regenerate', [App\Http\Controllers\Dashboard\ProfileController::class, 'forceRegenerate'])->name('profile.regenerate');

        // QSO Notes
        Route::patch('/qso/{qso}/notes', [QsoNotesController::class, 'update'])->name('qso.notes.update');

        // Activity (Statistics, Sessions, Logbook) — visible to all operators, scoped to their events
        Route::prefix('activity')->name('activity.')->group(function () {
            Route::get('/',                     [ActivityController::class, 'index'])->name('index');
            Route::get('/stats/band-mode',      [ActivityController::class, 'bandModeStats'])->name('stats.band-mode');
            Route::get('/stats/operators',      [ActivityController::class, 'operatorStats'])->name('stats.operators');
            Route::get('/stats/activity',       [ActivityController::class, 'activityStats'])->name('stats.activity');
            Route::get('/sessions',             [ActivityController::class, 'sessions'])->name('sessions.index');
            Route::get('/logbook',              [ActivityController::class, 'logbook'])->name('logbook.index');
            Route::get('/logbook/dxcc-countries', [ActivityController::class, 'dxccCountries'])->name('logbook.dxcc-countries');
        });
    });

    // ── Admin panel ───────────────────────────────────────────────────────────
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');

        // Events CRUD
        Route::get   ('/events/{event}',         [EventAdminController::class, 'show'])->name('events.show');
        Route::post  ('/events',                 [EventAdminController::class, 'store'])->name('events.store');
        Route::patch ('/events/{event}',         [EventAdminController::class, 'update'])->name('events.update');
        Route::delete('/events/{event}',         [EventAdminController::class, 'destroy'])->name('events.destroy');
        Route::post   ('/events/{event}/test-run', EventTestController::class)->name('events.test-run');
        Route::get    ('/dxcc/lookup', [EventAdminController::class, 'lookupDxcc'])->name('dxcc.lookup');

        // Authorized uploaders per event
        Route::get   ('/events/{event}/uploaders',        [EventUploaderController::class, 'index'])->name('events.uploaders.index');
        Route::post  ('/events/{event}/uploaders',        [EventUploaderController::class, 'store'])->name('events.uploaders.store');
        Route::delete('/uploaders/{uploader}',            [EventUploaderController::class, 'destroy'])->name('uploaders.destroy');

        // Awards
        Route::get   ('/events/{event}/awards',           [AwardAdminController::class, 'index'])->name('awards.index');
        Route::delete('/awards/{award}',                  [AwardAdminController::class, 'destroy'])->name('awards.destroy');
        Route::delete('/awards/{award}/pdf',              [AwardAdminController::class, 'destroyPdf'])->name('awards.destroy-pdf');

        // Diploma template + field mapping + award PDF download
        Route::post  ('/events/{event}/diploma-template', [DiplomaAdminController::class, 'uploadTemplate'])->name('events.diploma-template.upload');
        Route::delete('/events/{event}/diploma-template', [DiplomaAdminController::class, 'deleteTemplate'])->name('events.diploma-template.delete');
        Route::get   ('/events/{event}/diploma-fields',   [DiplomaAdminController::class, 'getFields'])->name('events.diploma-fields');
        Route::post  ('/events/{event}/diploma-simulate', [DiplomaAdminController::class, 'simulate'])->name('events.diploma-simulate');
        Route::get   ('/awards/{award}/diploma-pdf',      [DiplomaAdminController::class, 'downloadAwardPdf'])->name('awards.diploma-pdf');
        Route::get   ('/events/{event}/adif',             [DiplomaAdminController::class, 'exportAdif'])->name('events.adif');

        // Custom diploma fonts
        Route::get   ('/fonts',         [DiplomaAdminController::class, 'listFonts'])->name('fonts.index');
        Route::post  ('/fonts',         [DiplomaAdminController::class, 'uploadFont'])->name('fonts.upload');
        Route::delete('/fonts/{slug}',  [DiplomaAdminController::class, 'deleteFont'])->name('fonts.delete');

        // Upload logs
        Route::get   ('/logs',           [LogAdminController::class, 'index'])->name('logs.index');
        Route::get   ('/events/{event}/logs', [LogAdminController::class, 'stats'])->name('events.logs');
        Route::delete('/logs/{log}',     [LogAdminController::class, 'destroy'])->name('logs.destroy');

        // Statistics
        Route::get('/stats/band-mode', [LogAdminController::class, 'bandModeStats'])->name('stats.band-mode');
        Route::get('/stats/operators', [LogAdminController::class, 'operatorStats'])->name('stats.operators');
        Route::get('/stats/activity',  [LogAdminController::class, 'activityStats'])->name('stats.activity');

        // Admin Logbook
        Route::get('/logbook', [LogAdminController::class, 'adminLogbook'])->name('logbook.index');
        Route::get('/logbook/dxcc-countries', [LogAdminController::class, 'dxccCountries'])->name('logbook.dxcc-countries');

        // LoTW
        Route::post('/events/{event}/lotw-cert',    [LoTWController::class, 'uploadCert'])->name('events.lotw-cert');
        Route::delete('/events/{event}/lotw-cert', [LoTWController::class, 'deleteCert'])->name('events.lotw-cert-delete');
        Route::post('/events/{event}/lotw-submit',  [LoTWController::class, 'submit'])->name('events.lotw-submit');

        // QRZ.com
        Route::post('/events/{event}/qrz-submit',  [QrzController::class, 'submit'])->name('events.qrz-submit');
        
        // QRZ Status Dashboard
        Route::get('/qrz-status', [QrzStatusController::class, 'index'])->name('qrz-status.index');
        Route::get('/qrz-status/{event}', [QrzStatusController::class, 'getEventStatus'])->name('qrz-status.event');

        // Session Audit Trail
        Route::get   ('/sessions',                       [SessionAuditController::class, 'indexAll'])->name('sessions.index');
        Route::get   ('/events/{event}/sessions',        [SessionAuditController::class, 'index'])->name('events.sessions.index');
        Route::get   ('/sessions/inactive',              [SessionAuditController::class, 'inactiveSessions'])->name('sessions.inactive');
        Route::post  ('/sessions/{session}/force-end',   [SessionAuditController::class, 'forceEnd'])->name('sessions.force-end');

        // Users
        Route::get   ('/users/search',            [UserAdminController::class, 'search'])->name('users.search');
        Route::post  ('/users',                   [UserAdminController::class, 'store'])->name('users.store');
        Route::patch ('/users/{user}',            [UserAdminController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}',            [UserAdminController::class, 'destroy'])->name('users.destroy');
        Route::post  ('/users/{user}/send-reset', [UserAdminController::class, 'sendReset'])->name('users.send-reset');

        // Rejected QSOs
        Route::get   ('/rejected-qsos',          [RejectedQsoController::class, 'index'])->name('rejected-qsos.index');
        Route::post  ('/rejected-qsos/validate', [RejectedQsoController::class, 'validateQsos'])->name('rejected-qsos.validate');
        Route::delete('/rejected-qsos',          [RejectedQsoController::class, 'destroy'])->name('rejected-qsos.destroy');

        // SWL Cabrillo import
        Route::post  ('/swl/cabrillo',          [SwlCabrilloController::class, 'upload'])->name('swl.cabrillo');
        Route::get   ('/rejected-swl',          [RejectedSwlController::class, 'index'])->name('rejected-swl.index');
        Route::post  ('/rejected-swl/approve',  [RejectedSwlController::class, 'approve'])->name('rejected-swl.approve');
        Route::post  ('/rejected-swl/link',     [RejectedSwlController::class, 'link'])->name('rejected-swl.link');
        Route::post  ('/rejected-swl/rescan',   [RejectedSwlController::class, 'rescan'])->name('rejected-swl.rescan');
        Route::delete('/rejected-swl',          [RejectedSwlController::class, 'destroy'])->name('rejected-swl.destroy');

        // Backup
        Route::get   ('/backup',           [BackupController::class, 'index'])->name('backup.index');
        Route::get   ('/backup/list',      [BackupController::class, 'list'])->name('backup.list');
        Route::post  ('/backup/create',    [BackupController::class, 'create'])->name('backup.create');
        Route::post  ('/backup/restore/{filename}', [BackupController::class, 'restore'])->name('backup.restore');
        Route::post  ('/backup/upload-restore',     [BackupController::class, 'restoreFromUpload'])->name('backup.upload-restore');
        Route::post  ('/backup/users/create',       [BackupController::class, 'createUsersBackup'])->name('backup.users.create');
        Route::post  ('/backup/events/create',      [BackupController::class, 'createEventBackup'])->name('backup.events.create');
        Route::get   ('/backup/events/list',        [BackupController::class, 'eventsList'])->name('backup.events.list');
        Route::get   ('/backup/download/{filename}', [BackupController::class, 'download'])->name('backup.download');
        Route::post  ('/backup/delete/{filename}', [BackupController::class, 'delete'])->name('backup.delete');

        // DXCC data update
        Route::post('/dxcc/update', [DxccUpdateController::class, 'store'])->name('dxcc.update');

        // Scheduled tasks
        Route::get   ('/schedule',             [ScheduleController::class, 'index'])->name('schedule.index');
        Route::post  ('/schedule',             [ScheduleController::class, 'store'])->name('schedule.store');
        Route::get   ('/schedule/commands',    [ScheduleController::class, 'commands'])->name('schedule.commands');
        Route::patch ('/schedule/{task}',      [ScheduleController::class, 'update'])->name('schedule.update');
        Route::delete('/schedule/{task}',      [ScheduleController::class, 'destroy'])->name('schedule.destroy');
        Route::post  ('/schedule/{task}/run',  [ScheduleController::class, 'run'])->name('schedule.run');

        // Global Settings
        Route::get   ('/settings',            [SettingsController::class, 'show'])->name('settings.show');
        Route::patch ('/settings',            [SettingsController::class, 'update'])->name('settings.update');
        Route::post  ('/settings/test-email', [SettingsController::class, 'testEmail'])->name('settings.test-email');
    });
});

// ── Scheduler hook — called every minute by an external cron service ─────────
// Replaces the Plesk cron entry (not available on FTP-only hosting).
// Set up at cron-job.org: GET https://<domain>/run-schedule?token=<DEPLOY_TOKEN>
// Protected by the same DEPLOY_TOKEN used for /run-migrate.
Route::get('/run-schedule', function () {
    $token = config('app.deploy_token');
    if (! $token || request('token') !== $token) {
        abort(403);
    }

    $ran = [];
    try {
        foreach (\App\Models\ScheduledTask::where('enabled', true)->get() as $task) {
            // Check if task is due to run
            $isDue = false;
            $now = now();
            
            switch ($task->frequency) {
                case 'everyMinute':
                    $isDue = true;
                    break;
                case 'hourly':
                    $isDue = $now->minute === 0;
                    break;
                case 'daily':
                    $isDue = $now->hour === (intval(explode(':', $task->time_of_day ?? '00:00')[0]) ?? 0) && 
                             $now->minute === (intval(explode(':', $task->time_of_day ?? '00:00')[1]) ?? 0);
                    break;
                case 'weekly':
                    $isDue = $now->dayOfWeek === ($task->weekly_day ?? 1) && 
                             $now->hour === (intval(explode(':', $task->time_of_day ?? '00:00')[0]) ?? 0) && 
                             $now->minute === (intval(explode(':', $task->time_of_day ?? '00:00')[1]) ?? 0);
                    break;
                case 'custom':
                    if ($task->cron_expression) {
                        // For custom cron expressions, we'll use a simple approach
                        // This is a basic implementation - for production, consider using a proper cron parser
                        $isDue = true; // Simplified - in practice, you'd want to parse the cron expression
                    }
                    break;
            }
            
            if ($isDue) {
                try {
                    // Execute the command directly
                    \Illuminate\Support\Facades\Artisan::call($task->command);
                    $ran[] = $task->command;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('schedule:run failed to execute task', [
                        'command' => $task->command,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::error('schedule:run failed to load tasks', ['error' => $e->getMessage()]);
        return response('Error: ' . $e->getMessage(), 500)->header('Content-Type', 'text/plain');
    }

    return response(
        $ran ? 'Ran: ' . implode(', ', $ran) : 'No commands were due.',
        200
    )->header('Content-Type', 'text/plain');
})->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
]);

// ── Log tail (debug) — same token as /run-migrate ─────────────────────────
Route::get('/log-tail', function () {
    $token = config('app.deploy_token');
    if (! $token || request('token') !== $token) {
        abort(403);
    }
    $log = storage_path('logs/laravel.log');
    if (! file_exists($log)) {
        return response("No log file found at $log", 200)->header('Content-Type', 'text/plain');
    }
    $lines = (int) (request('lines') ?: 100);
    $content = shell_exec("tail -n {$lines} " . escapeshellarg($log));
    return response($content ?: '(empty)', 200)->header('Content-Type', 'text/plain');
})->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
]);

// ── Fresh DB wipe — drops all tables and re-runs migrations ──────────────
// Protected by DEPLOY_TOKEN + confirm=yes. One-time use; remove after use.
Route::get('/run-fresh', function () {
    $token = config('app.deploy_token');
    if (! $token || request('token') !== $token) {
        abort(403);
    }
    if (request('confirm') !== 'yes') {
        return response("Add &confirm=yes to the URL to confirm DB wipe.", 200)
            ->header('Content-Type', 'text/plain');
    }
    $output = '';
    try {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $output .= "=== migrate:fresh ===\n" . Artisan::output();
    } catch (\Throwable $e) {
        $output .= "=== migrate:fresh FAILED ===\n" . $e->getMessage() . "\n";
    }
    try {
        Artisan::call('optimize:clear');
        $output .= "=== optimize:clear ===\n" . Artisan::output();
    } catch (\Throwable $e) {
        $output .= "=== optimize:clear FAILED ===\n" . $e->getMessage() . "\n";
    }
    return response($output, 200)->header('Content-Type', 'text/plain');
})->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
]);

// ── Orphaned data cleanup — run manually when needed ─────────────────────
Route::get('/run-cleanup', function () {
    $token = config('app.deploy_token');
    if (! $token || request('token') !== $token) {
        abort(403);
    }
    $output = '';
    try {
        Artisan::call('db:seed', ['--class' => 'CleanupOrphanedDataSeeder', '--force' => true]);
        $output .= "=== cleanup ===\n" . Artisan::output();
    } catch (\Throwable $e) {
        $output .= "=== cleanup FAILED ===\n" . $e->getMessage() . "\n";
        return response($output, 500)->header('Content-Type', 'text/plain');
    }
    return response($output, 200)->header('Content-Type', 'text/plain');
})->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
]);

// ── Deploy hook — called by CI after each production FTP upload ───────────
// Protected by DEPLOY_TOKEN in .env. Never remove this route.
Route::get('/run-migrate', function () {
    $token = config('app.deploy_token');
    if (! $token || request('token') !== $token) {
        abort(403);
    }
    $output = '';
    $migrateFailed = false;
    try {
        Artisan::call('migrate', ['--force' => true]);
        $output .= "=== migrate ===\n" . Artisan::output();
    } catch (\Throwable $e) {
        $output .= "=== migrate FAILED ===\n" . $e->getMessage() . "\n\n" . $e->getTraceAsString() . "\n";
        $migrateFailed = true;
    }
    try {
        Artisan::call('optimize:clear');
        $output .= "=== optimize:clear ===\n" . Artisan::output();
        Artisan::call('optimize');
        $output .= "=== optimize ===\n" . Artisan::output();
    } catch (\Throwable $e) {
        $output .= "=== optimize FAILED ===\n" . $e->getMessage() . "\n";
    }
    return response($output, $migrateFailed ? 500 : 200)->header('Content-Type', 'text/plain');
})->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
]);
