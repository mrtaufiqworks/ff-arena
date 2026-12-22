<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth;
use App\Http\Controllers\Captain;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MarshalController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

/* ---------------- Public website ---------------- */
Route::middleware('throttle:public')->group(function () {
    Route::get('/', [PublicSiteController::class, 'home'])->name('home');
    Route::get('/teams', [PublicSiteController::class, 'teams'])->name('public.teams');
    Route::get('/announcements', [PublicSiteController::class, 'announcements'])->name('public.announcements');
    Route::get('/competition/{section}', [PublicSiteController::class, 'competition'])->name('public.competition')->whereIn('section', ['groups', 'fixtures', 'results', 'standings']);
    Route::get('/info/{page}', [PublicSiteController::class, 'page'])->name('public.page');
});

Route::post('/locale/{locale}', [PreferenceController::class, 'locale'])->name('locale.set');
Route::post('/theme/{theme}', [PreferenceController::class, 'theme'])->name('theme.set');

/* ---------------- Authentication ---------------- */
Route::middleware('guest')->group(function () {
    Route::get('/login', [Auth\LoginController::class, 'show'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'login'])->middleware(['throttle:login', 'turnstile']);
    Route::get('/register', [Auth\RegisterController::class, 'show'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'store'])->middleware(['throttle:password-reset', 'turnstile']);
    Route::get('/forgot-password', [Auth\PasswordController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordController::class, 'sendLink'])->middleware(['throttle:password-reset', 'turnstile'])->name('password.email');
    Route::get('/reset-password/{token}', [Auth\PasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordController::class, 'reset'])->middleware('throttle:password-reset')->name('password.update');
});
Route::get('/email/verify/{token}', [Auth\VerificationController::class, 'verify'])->middleware('throttle:verification')->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [Auth\LoginController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [Auth\VerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/resend', [Auth\VerificationController::class, 'resend'])->middleware('throttle:verification')->name('verification.resend');

    Route::get('/mfa/setup', [Auth\MfaController::class, 'setup'])->name('mfa.setup');
    Route::post('/mfa/setup', [Auth\MfaController::class, 'enable'])->middleware('throttle:mfa')->name('mfa.enable');
    Route::get('/mfa/challenge', [Auth\MfaController::class, 'challenge'])->name('mfa.challenge');
    Route::post('/mfa/challenge', [Auth\MfaController::class, 'verify'])->middleware('throttle:mfa')->name('mfa.verify');
    Route::post('/mfa/disable', [Auth\MfaController::class, 'disable'])->name('mfa.disable');

    Route::get('/confirm-access', [Auth\ReauthController::class, 'show'])->name('reauth.show');
    Route::post('/confirm-access', [Auth\ReauthController::class, 'confirm'])->middleware('throttle:mfa')->name('reauth.confirm');

    Route::get('/portal', PortalController::class)->name('portal');
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::post('/account/password', [Auth\PasswordController::class, 'change'])->name('account.password');
    Route::post('/account/notifications/read', [AccountController::class, 'markNotificationsRead'])->name('account.notifications.read');

    // Private documents: single authorised gateway.
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');

    /* ---------------- Captain portal ---------------- */
    Route::prefix('captain')->name('captain.')->middleware('role:CAPTAIN')->group(function () {
        Route::get('/', Captain\CaptainDashboardController::class)->name('dashboard');
        Route::get('/team/new', [Captain\TeamController::class, 'create'])->name('team.create');
        Route::post('/team', [Captain\TeamController::class, 'store'])->middleware('throttle:uploads')->name('team.store');
        Route::get('/team', [Captain\TeamController::class, 'show'])->name('team.show');
        Route::get('/team/edit', [Captain\TeamController::class, 'edit'])->name('team.edit');
        Route::put('/team', [Captain\TeamController::class, 'update'])->middleware('throttle:uploads')->name('team.update');
        Route::post('/team/submit', [Captain\TeamController::class, 'submit'])->name('team.submit');
        Route::post('/team/receipts', [Captain\ReceiptController::class, 'store'])->middleware('throttle:uploads')->name('receipts.store');
        Route::delete('/team/receipts/{receipt}', [Captain\ReceiptController::class, 'destroy'])->name('receipts.destroy');
        Route::post('/schools/request', [Captain\SchoolRequestController::class, 'store'])->name('schools.request');

        Route::get('/players', [Captain\PlayerController::class, 'index'])->name('players.index');
        Route::get('/players/new', [Captain\PlayerController::class, 'create'])->name('players.create');
        Route::post('/players', [Captain\PlayerController::class, 'store'])->middleware('throttle:uploads')->name('players.store');
        Route::get('/players/{player}/edit', [Captain\PlayerController::class, 'edit'])->name('players.edit');
        Route::put('/players/{player}', [Captain\PlayerController::class, 'update'])->middleware('throttle:uploads')->name('players.update');
        Route::delete('/players/{player}', [Captain\PlayerController::class, 'destroy'])->name('players.destroy');
        Route::post('/players/eligibility', [Captain\PlayerController::class, 'checkEligibility'])->middleware('throttle:eligibility')->name('players.eligibility');

        Route::get('/squad', [Captain\SquadController::class, 'show'])->name('squad.show');
        Route::post('/squad/submit', [Captain\SquadController::class, 'submit'])->name('squad.submit');

        Route::get('/cards', [Captain\CardController::class, 'index'])->name('cards.index');
        Route::get('/cards/all.pdf', [Captain\CardController::class, 'all'])->middleware('throttle:exports')->name('cards.all');
        Route::get('/cards/{player}.png', [Captain\CardController::class, 'image'])->name('cards.image');
        Route::get('/cards/{player}.pdf', [Captain\CardController::class, 'pdf'])->middleware('throttle:exports')->name('cards.pdf');

        Route::get('/attendance', [Captain\CaptainMatchController::class, 'attendance'])->name('attendance');
        Route::get('/matches', [Captain\CaptainMatchController::class, 'matches'])->name('matches');
        Route::get('/matches/{match}/squad', [Captain\CaptainMatchController::class, 'squad'])->name('matches.squad');
        Route::get('/data-requests', [Captain\DataRequestController::class, 'index'])->name('data_requests.index');
        Route::post('/data-requests', [Captain\DataRequestController::class, 'store'])->name('data_requests.store');
        Route::post('/matches/{match}/squad', [Captain\CaptainMatchController::class, 'saveSquad'])->name('matches.squad.save');
    });

    /* ---------------- Marshal portal ---------------- */
    Route::prefix('marshal')->name('marshal.')->middleware('role:MARSHAL,ADMIN,SUPER_ADMIN')->group(function () {
        Route::get('/', [MarshalController::class, 'dashboard'])->name('dashboard');
        Route::middleware('permission:checkin.scan')->group(function () {
            Route::get('/scanner', [MarshalController::class, 'scanner'])->name('scanner');
            Route::post('/scan', [MarshalController::class, 'scan'])->middleware('throttle:qr')->name('scan');
            Route::post('/checkin/confirm', [MarshalController::class, 'confirm'])->middleware('throttle:qr')->name('confirm');
            Route::get('/attendance', [MarshalController::class, 'attendance'])->name('attendance');
        });
        Route::middleware('permission:results.record')->group(function () {
            Route::get('/matches', [MarshalController::class, 'matches'])->name('matches');
            Route::get('/matches/{match}', [MarshalController::class, 'match'])->name('match');
            Route::post('/matches/{match}/events', [MarshalController::class, 'addEvent'])->name('match.event');
            Route::post('/events/{event}/void', [MarshalController::class, 'voidEvent'])->name('match.event.void');
            Route::post('/matches/{match}/result', [MarshalController::class, 'submitResult'])->name('match.result');
        });
    });

    /* ---------------- Admin portal ---------------- */
    Route::prefix('admin')->name('admin.')->middleware('role:ADMIN,SUPER_ADMIN')->group(function () {
        Route::get('/', Admin\AdminDashboardController::class)->name('dashboard');

        Route::middleware('permission:teams.review')->group(function () {
            Route::get('/teams', [Admin\TeamReviewController::class, 'index'])->name('teams.index');
            Route::get('/teams/{team}', [Admin\TeamReviewController::class, 'show'])->name('teams.show');
            Route::post('/teams/{team}/approve', [Admin\TeamReviewController::class, 'approve'])->name('teams.approve');
            Route::post('/teams/{team}/correction', [Admin\TeamReviewController::class, 'correction'])->name('teams.correction');
            Route::post('/teams/{team}/reject', [Admin\TeamReviewController::class, 'reject'])->name('teams.reject');
            Route::post('/teams/{team}/school', [Admin\TeamReviewController::class, 'changeSchool'])->middleware('reauth')->name('teams.school');
            Route::post('/teams/{team}/withdraw', [Admin\TeamReviewController::class, 'withdraw'])->middleware('reauth')->name('teams.withdraw');
        });

        Route::middleware('permission:payments.verify')->group(function () {
            Route::get('/payments', [Admin\PaymentReviewController::class, 'index'])->name('payments.index');
            Route::post('/payments/{receipt}/verify', [Admin\PaymentReviewController::class, 'verify'])->name('payments.verify');
            Route::post('/payments/{receipt}/reject', [Admin\PaymentReviewController::class, 'reject'])->name('payments.reject');
        });

        Route::middleware('permission:players.review')->group(function () {
            Route::get('/players', [Admin\PlayerReviewController::class, 'index'])->name('players.index');
            Route::get('/players/{player}', [Admin\PlayerReviewController::class, 'show'])->middleware('reauth')->name('players.show');
            Route::post('/players/{player}/approve', [Admin\PlayerReviewController::class, 'approve'])->name('players.approve');
            Route::post('/players/{player}/reject', [Admin\PlayerReviewController::class, 'reject'])->name('players.reject');
            Route::post('/players/{player}/correction', [Admin\PlayerReviewController::class, 'correction'])->name('players.correction');
            Route::post('/players/{player}/review', [Admin\PlayerReviewController::class, 'markUnderReview'])->name('players.review');
        });

        Route::middleware('permission:squads.manage')->group(function () {
            Route::get('/squads', [Admin\SquadReviewController::class, 'index'])->name('squads.index');
            Route::post('/squads/{team}/approve', [Admin\SquadReviewController::class, 'approve'])->name('squads.approve');
            Route::post('/squads/{team}/lock', [Admin\SquadReviewController::class, 'lock'])->name('squads.lock');
            Route::post('/squads/{team}/correction', [Admin\SquadReviewController::class, 'correction'])->name('squads.correction');
        });

        Route::middleware('permission:schools.manage')->group(function () {
            Route::get('/schools', [Admin\SchoolController::class, 'index'])->name('schools.index');
            Route::post('/schools', [Admin\SchoolController::class, 'store'])->name('schools.store');
            Route::post('/schools/import', [Admin\SchoolController::class, 'import'])->name('schools.import');
            Route::post('/schools/bulk', [Admin\SchoolController::class, 'bulk'])->name('schools.bulk');
            Route::put('/schools/{school}', [Admin\SchoolController::class, 'update'])->name('schools.update');
            Route::post('/schools/{school}/toggle', [Admin\SchoolController::class, 'toggle'])->name('schools.toggle');
            Route::post('/school-requests/{schoolRequest}', [Admin\SchoolController::class, 'decideRequest'])->name('schools.requests.decide');
        });

        Route::middleware(['permission:settings.manage', 'reauth'])->group(function () {
            Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        });

        Route::middleware(['permission:users.manage', 'reauth'])->group(function () {
            Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
            Route::post('/users/{user}/status', [Admin\UserController::class, 'setStatus'])->name('users.status');
            Route::post('/users/{user}/role', [Admin\UserController::class, 'setRole'])->name('users.role');
            Route::post('/users/{user}/revoke', [Admin\UserController::class, 'revokeSessions'])->name('users.revoke');
            Route::post('/users/{user}/reset-mfa', [Admin\UserController::class, 'resetMfa'])->name('users.reset_mfa');
        });

        Route::middleware('permission:integrations.manage')->group(function () {
            Route::get('/integrations', [Admin\IntegrationController::class, 'index'])->name('integrations');
            Route::post('/integrations/jobs/{job}/retry', [Admin\IntegrationController::class, 'retry'])->name('integrations.retry');
            Route::post('/integrations/run', [Admin\IntegrationController::class, 'runNow'])->name('integrations.run');
        });
        Route::middleware(['permission:security.manage', 'reauth'])->group(function () {
            Route::get('/integrations/drive/connect', [Admin\IntegrationController::class, 'connectDrive'])->name('integrations.drive.connect');
            Route::get('/integrations/drive/callback', [Admin\IntegrationController::class, 'driveCallback'])->name('integrations.drive.callback');
            Route::post('/integrations/drive/disconnect', [Admin\IntegrationController::class, 'disconnectDrive'])->name('integrations.drive.disconnect');
        });

        Route::get('/audit', [Admin\AuditController::class, 'index'])->middleware('permission:audit.view')->name('audit');

        Route::middleware('permission:cards.manage')->group(function () {
            Route::get('/cards', [Admin\CardAdminController::class, 'index'])->name('cards.index');
            Route::post('/cards/team/{team}/activate', [Admin\CardAdminController::class, 'activateTeam'])->name('cards.activate');
            Route::post('/cards/{card}/regenerate', [Admin\CardAdminController::class, 'regenerate'])->name('cards.regenerate');
            Route::post('/cards/{card}/status', [Admin\CardAdminController::class, 'status'])->name('cards.status');
            Route::get('/cards/player/{player}.png', [Admin\CardAdminController::class, 'image'])->name('cards.image');
            Route::get('/cards/team/{team}.pdf', [Admin\CardAdminController::class, 'teamPdf'])->middleware('throttle:exports')->name('cards.team_pdf');
        });

        Route::middleware('permission:attendance.manage')->group(function () {
            Route::get('/checkin', [Admin\CheckinAdminController::class, 'index'])->name('checkin.index');
            Route::post('/checkin/sessions', [Admin\CheckinAdminController::class, 'storeSession'])->name('checkin.sessions.store');
            Route::post('/checkin/sessions/{session}/toggle', [Admin\CheckinAdminController::class, 'toggleSession'])->name('checkin.sessions.toggle');
            Route::post('/checkin/{attendance}/reverse', [Admin\CheckinAdminController::class, 'reverse'])->name('checkin.reverse');
            Route::post('/checkin/manual', [Admin\CheckinAdminController::class, 'manual'])->name('checkin.manual');
            Route::get('/checkin/emergency-list.pdf', [Admin\CheckinAdminController::class, 'emergencyList'])->middleware(['reauth', 'throttle:exports'])->name('checkin.emergency');
        });

        Route::middleware('permission:matches.manage')->group(function () {
            Route::get('/competition', [Admin\CompetitionController::class, 'index'])->name('competition');
            Route::post('/competition/courts', [Admin\CompetitionController::class, 'storeCourt'])->name('competition.courts.store');
            Route::post('/competition/courts/{court}/toggle', [Admin\CompetitionController::class, 'toggleCourt'])->name('competition.courts.toggle');
            Route::post('/competition/groups', [Admin\CompetitionController::class, 'createGroups'])->name('competition.groups.create');
            Route::post('/competition/draw/random', [Admin\CompetitionController::class, 'randomDraw'])->name('competition.draw.random');
            Route::post('/competition/draw/manual', [Admin\CompetitionController::class, 'assign'])->name('competition.draw.manual');
            Route::post('/competition/groups/publish', [Admin\CompetitionController::class, 'publishGroups'])->name('competition.groups.publish');
            Route::post('/competition/fixtures/generate', [Admin\CompetitionController::class, 'generateFixtures'])->name('competition.fixtures.generate');
            Route::post('/competition/fixtures/clear', [Admin\CompetitionController::class, 'clearFixtures'])->name('competition.fixtures.clear');
            Route::post('/competition/fixtures/publish', [Admin\CompetitionController::class, 'publishFixtures'])->name('competition.fixtures.publish');
            Route::post('/competition/matches/{match}/reschedule', [Admin\CompetitionController::class, 'reschedule'])->name('competition.reschedule');
            Route::post('/competition/knockout', [Admin\CompetitionController::class, 'knockout'])->name('competition.knockout');
            Route::post('/competition/knockout/next', [Admin\CompetitionController::class, 'nextRound'])->name('competition.knockout.next');
            Route::post('/competition/standings/recalculate', [Admin\CompetitionController::class, 'recalc'])->name('competition.recalc');
        });

        Route::middleware('permission:results.approve')->group(function () {
            Route::post('/matches/{match}/approve', [Admin\MatchAdminController::class, 'approve'])->name('matches.approve');
            Route::post('/matches/{match}/walkover', [Admin\MatchAdminController::class, 'walkover'])->name('matches.walkover');
            Route::post('/matches/{match}/correct', [Admin\MatchAdminController::class, 'correct'])->name('matches.correct');
        });

        Route::middleware('permission:discipline.manage')->group(function () {
            Route::get('/discipline', [Admin\DisciplineController::class, 'index'])->name('discipline.index');
            Route::post('/discipline', [Admin\DisciplineController::class, 'store'])->name('discipline.store');
            Route::post('/discipline/{record}/lift', [Admin\DisciplineController::class, 'lift'])->name('discipline.lift');
            Route::post('/players/{player}/suspend', [Admin\DisciplineController::class, 'suspend'])->name('discipline.suspend');
            Route::post('/players/{player}/reinstate', [Admin\DisciplineController::class, 'reinstate'])->name('discipline.reinstate');
        });

        Route::middleware('permission:reports.export')->group(function () {
            Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/{report}', [Admin\ReportController::class, 'export'])->middleware('throttle:exports')->name('reports.export');
        });

        Route::middleware('permission:payments.verify')->group(function () {
            Route::get('/refunds', [Admin\RefundController::class, 'index'])->name('refunds.index');
            Route::post('/refunds', [Admin\RefundController::class, 'store'])->middleware('reauth')->name('refunds.store');
        });

        Route::middleware('permission:players.view_private')->group(function () {
            Route::get('/data-requests', [Admin\PrivacyController::class, 'requests'])->name('data_requests.index');
            Route::post('/data-requests/{dataRequest}', [Admin\PrivacyController::class, 'respond'])->name('data_requests.respond');
            Route::get('/privacy/players/{player}/export', [Admin\PrivacyController::class, 'exportPlayer'])->middleware(['reauth', 'throttle:exports'])->name('privacy.export_player');
        });

        Route::middleware(['permission:backups.manage', 'reauth'])->group(function () {
            Route::get('/privacy', [Admin\PrivacyController::class, 'retention'])->name('privacy.index');
            Route::post('/privacy/players/{player}/purge', [Admin\PrivacyController::class, 'purgePlayer'])->name('privacy.purge_player');
            Route::post('/privacy/purge', [Admin\PrivacyController::class, 'purgeTournament'])->name('privacy.purge');
            Route::get('/backups', [Admin\BackupController::class, 'index'])->name('backups.index');
            Route::post('/backups', [Admin\BackupController::class, 'store'])->name('backups.store');
            Route::get('/backups/{backup}/download', [Admin\BackupController::class, 'download'])->name('backups.download');
            Route::post('/backups/{backup}/verify', [Admin\BackupController::class, 'verify'])->name('backups.verify');
            Route::delete('/backups/{backup}', [Admin\BackupController::class, 'destroy'])->name('backups.destroy');
        });

        Route::middleware('permission:announcements.manage')->group(function () {
            Route::get('/announcements', [Admin\AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/announcements', [Admin\AnnouncementController::class, 'store'])->name('announcements.store');
            Route::put('/announcements/{announcement}', [Admin\AnnouncementController::class, 'update'])->name('announcements.update');
            Route::post('/announcements/{announcement}/publish', [Admin\AnnouncementController::class, 'publish'])->name('announcements.publish');
            Route::delete('/announcements/{announcement}', [Admin\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
        });
    });
});
