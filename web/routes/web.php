<?php

use App\Http\Controllers\AdminArticleCalendarController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminManagementController;
use App\Http\Controllers\ArticleReadingActivityController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CdcModelEvaluationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EducationalArticleController;
use App\Http\Controllers\EducationalArticleReviewController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\HealthIndicatorTrendController;
use App\Http\Controllers\HealthMeasurementController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\HealthReportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModelEvaluationController;
use App\Http\Controllers\MyHealthController;
use App\Http\Controllers\NewPasswordController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetLinkController;
use App\Http\Controllers\PrivateArticleFeedbackController;
use App\Http\Controllers\ProfilePreferenceController;
use App\Http\Controllers\ProfileSettingsController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\RecommendationMethodologyController;
use App\Http\Controllers\UserChecklistController;
use App\Http\Controllers\UserManagementController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsNotAdmin;
use App\Http\Middleware\EnsureUserIsSuperAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::view('/about', 'welcome')->name('about');
Route::view('/how-our-ai-works', 'public.how-our-ai-works')->name('public.ai');
Route::view('/privacy-my-health-data', 'public.privacy-my-health-data')->name('public.privacy');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegistrationForm'])
        ->name('register');

    Route::post('/register', [AuthController::class, 'register'])
        ->name('register.store');

    Route::get('/login', [AuthController::class, 'showLoginForm'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.store');
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->name('verification.send');
});

Route::middleware('auth')->post('/logout', [AuthController::class, 'logout'])
    ->name('logout');

Route::middleware(['auth', 'verified', EnsureUserIsNotAdmin::class])->group(function () {
    // Serialize concurrent checklist/reading requests so session saves retain active progress.
    Route::get('/my/checklist', [UserChecklistController::class, 'show'])->block()->name('checklist.show');

    Route::post('/health-education/{article}/reading-activity', [ArticleReadingActivityController::class, 'store'])
        ->whereNumber('article')->middleware('throttle:90,1')->block()->name('education.reading-activity');

    Route::get('/home', [HomeController::class, 'index'])->name('home');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/health-trends', HealthIndicatorTrendController::class)
        ->name('health-trends');

    Route::get('/my-health', MyHealthController::class)
        ->name('my-health');

    Route::post('/my-health/blood-pressure-ocr', [HealthMeasurementController::class, 'scanBloodPressure'])
        ->name('my-health.blood-pressure-ocr');

    Route::post('/my-health/oximeter-ocr', [HealthMeasurementController::class, 'scanOximeter'])
        ->middleware('throttle:10,1')->name('my-health.oximeter-ocr');

    Route::get('/health-calendar', fn () => redirect()->route('my-health', request()->query()))
        ->name('health-calendar');

    Route::get('/prediction', [AssessmentController::class, 'create'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('prediction.create');

    Route::post('/prediction', [AssessmentController::class, 'store'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('prediction.store');

    Route::post('/prediction/review', [AssessmentController::class, 'review'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('prediction.review');

    Route::get('/prediction/review', [AssessmentController::class, 'reviewDraft'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('prediction.review.show');

    Route::get('/prediction/existing-care', fn () => view('prediction-diagnosed'))
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('prediction.existing-care');

    Route::get('/prediction/results/{predictionResult}', [AssessmentController::class, 'show'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->whereNumber('predictionResult')->name('prediction.show');

    Route::get('/health-records/create', [HealthRecordController::class, 'create'])
        ->name('health-records.create');

    Route::post('/health-records', [HealthRecordController::class, 'store'])
        ->name('health-records.store');

    Route::put('/health-measurements/{healthMeasurement}', [HealthMeasurementController::class, 'update'])
        ->whereNumber('healthMeasurement')
        ->name('health-measurements.update');

    Route::delete('/health-measurements/{healthMeasurement}', [HealthMeasurementController::class, 'destroy'])
        ->whereNumber('healthMeasurement')
        ->name('health-measurements.destroy');

    Route::get('/health-measurements/{healthMeasurement}/edit', [HealthMeasurementController::class, 'edit'])
        ->whereNumber('healthMeasurement')
        ->name('health-measurements.edit');

    Route::get('/health-records', [HealthRecordController::class, 'index'])
        ->name('health-records.index');

    Route::get('/health-reports/history', [HealthReportController::class, 'history'])
        ->name('health-reports.history');

    Route::get('/health-reports', [HealthReportController::class, 'index'])
        ->name('health-reports.index');

    Route::get('/health-reports/pdf', [HealthReportController::class, 'downloadForPeriod'])
        ->name('health-reports.pdf.period');

    Route::get('/health-reports/{healthReport}/pdf', [HealthReportController::class, 'download'])
        ->whereNumber('healthReport')
        ->name('health-reports.pdf');

    Route::get('/health-reports/{healthReport}', [HealthReportController::class, 'show'])
        ->whereNumber('healthReport')
        ->name('health-reports.show');

    Route::get('/profile/preferences', [ProfilePreferenceController::class, 'edit'])
        ->name('profile.preferences.edit');

    Route::put('/profile/preferences', [ProfilePreferenceController::class, 'update'])
        ->name('profile.preferences.update');

    Route::get('/profile/settings', [ProfileSettingsController::class, 'edit'])
        ->name('profile.settings.edit');

    Route::patch('/profile/name', [ProfileSettingsController::class, 'updateName'])
        ->middleware('throttle:5,1')
        ->name('profile.name.update');

    Route::patch('/profile/theme', [ProfileSettingsController::class, 'updateTheme'])
        ->name('profile.theme.update');

    Route::post('/profile/email/confirm-password', [ProfileSettingsController::class, 'confirmEmailPassword'])
        ->middleware('throttle:5,1')
        ->name('profile.email.confirm-password');

    Route::put('/profile/email', [ProfileSettingsController::class, 'updateEmail'])
        ->middleware('throttle:5,1')
        ->name('profile.email.update');

    Route::put('/profile/settings/password', [ProfileSettingsController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('profile.settings.password.update');

    Route::delete('/profile/settings/account', [ProfileSettingsController::class, 'deleteAccount'])
        ->middleware('throttle:5,1')
        ->name('profile.settings.account.destroy');

    Route::get('/recommendations', [RecommendationController::class, 'index'])
        ->name('recommendations.index');
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');

    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');

    Route::get('/my/article-feedback/{reviewId}', [PrivateArticleFeedbackController::class, 'show'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->whereNumber('reviewId')
        ->name('education.private-feedback.show');

    Route::get('/health-education', [EducationalArticleController::class, 'index'])
        ->name('education.index');

    Route::get('/health-education/{article}', [EducationalArticleController::class, 'show'])
        ->name('education.show');

    Route::get('/health-education/{article}/pdf', [EducationalArticleController::class, 'download'])
        ->whereNumber('article')->name('education.pdf');

    Route::post('/health-education/{article}/feedback', [EducationalArticleReviewController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('education.reviews.store');
});

Route::middleware(['auth', 'verified', EnsureUserIsAdmin::class])->group(function () {
    Route::get('/admin', fn () => redirect()->route('admin.dashboard'));

    Route::get('/admin/profile', [ProfileSettingsController::class, 'edit'])
        ->name('admin.profile.settings');
    Route::patch('/admin/profile/theme', [ProfileSettingsController::class, 'updateTheme'])
        ->name('admin.profile.theme.update');
    Route::patch('/admin/profile/name', [ProfileSettingsController::class, 'updateName'])
        ->middleware('throttle:5,1')
        ->name('admin.profile.name.update');
    Route::post('/admin/profile/email/confirm-password', [ProfileSettingsController::class, 'confirmEmailPassword'])
        ->middleware('throttle:5,1')
        ->name('admin.profile.email.confirm-password');
    Route::put('/admin/profile/email', [ProfileSettingsController::class, 'updateEmail'])
        ->middleware('throttle:5,1')
        ->name('admin.profile.email.update');
    Route::put('/admin/profile/password', [ProfileSettingsController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('admin.profile.password.update');

    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('admin.dashboard');

    Route::get('/admin/dashboard/report', [AdminDashboardController::class, 'report'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('admin.dashboard.report');

    Route::get('/admin/model-evaluation', [ModelEvaluationController::class, 'index'])
        ->name('admin.model-evaluation');

    Route::view('/admin/about-developers', 'admin.about-developers')
        ->name('admin.about-developers');

    Route::get('/admin/users', [UserManagementController::class, 'index'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('admin.users.index');

    Route::get('/admin/users/{user}', [UserManagementController::class, 'show'])
        ->whereNumber('user')
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('admin.users.show');

    Route::get('/research/model-evaluation', [CdcModelEvaluationController::class, 'index'])
        ->name('research.model-evaluation');

    Route::get('/research/recommendation-methodology', RecommendationMethodologyController::class)
        ->name('research.recommendation-methodology');

    // Read-only previews reuse the published education views under admin access.
    Route::get('/admin/education', [EducationalArticleController::class, 'index'])
        ->name('admin.education.index');

    Route::get('/admin/education/{article}', [EducationalArticleController::class, 'show'])
        ->name('admin.education.show');

    Route::get('/admin/education/{article}/pdf', [EducationalArticleController::class, 'download'])
        ->whereNumber('article')->name('admin.education.pdf');

    Route::prefix('admin/articles')
        ->name('admin.articles.')
        ->controller(EducationalArticleController::class)
        ->group(function () {
            Route::get('/', 'manage')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/youtube-title', 'youtubeTitle')->middleware('throttle:30,1')->name('youtube-title');
            Route::post('/', 'store')->name('store');
            Route::get('/{article}/edit', 'edit')->name('edit');
            Route::put('/{article}', 'update')->name('update');
            Route::delete('/{article}', 'destroy')->whereNumber('article')->name('destroy');
            Route::patch('/{article}/publish', 'publish')->name('publish');
            Route::patch('/{article}/unpublish', 'unpublish')->name('unpublish');
            Route::patch('/{article}/schedule/cancel', 'cancelSchedule')->name('schedule.cancel');
        });

    Route::prefix('admin/articles')
        ->name('admin.articles.')
        ->controller(AdminArticleCalendarController::class)
        ->group(function () {
            Route::get('/calendar', 'index')->middleware('cache.headers:private;no_store;max_age=0')->name('calendar');
            Route::get('/calendar/events', 'events')->middleware('cache.headers:private;no_store;max_age=0')->name('calendar.events');
        });

    Route::get('/admin/article-feedback', [EducationalArticleReviewController::class, 'index'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('admin.article-feedback.index');

    Route::get('/admin/article-feedback/{review}', [EducationalArticleReviewController::class, 'show'])
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('admin.article-feedback.show');

    Route::post('/admin/article-feedback/{review}/reply', [EducationalArticleReviewController::class, 'reply'])
        ->middleware('throttle:10,1')
        ->name('admin.article-feedback.reply');

    Route::patch('/admin/article-feedback/{review}/reviewed', [EducationalArticleReviewController::class, 'markReviewed'])
        ->name('admin.article-feedback.reviewed');
});

Route::middleware(['auth', 'verified', EnsureUserIsAdmin::class, EnsureUserIsSuperAdmin::class])
    ->prefix('admin/admins')
    ->name('admin.admins.')
    ->controller(AdminManagementController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{admin}/edit', 'edit')->whereNumber('admin')->name('edit');
        Route::patch('/{admin}', 'update')->whereNumber('admin')->name('update');
        Route::patch('/{admin}/deactivate', 'deactivate')->whereNumber('admin')->name('deactivate');
        Route::patch('/{admin}/reactivate', 'reactivate')->whereNumber('admin')->name('reactivate');
        Route::delete('/{admin}', 'destroy')->whereNumber('admin')->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureUserIsAdmin::class, EnsureUserIsSuperAdmin::class])
    ->prefix('admin/users')
    ->name('admin.users.')
    ->controller(UserManagementController::class)
    ->group(function () {
        Route::patch('/{user}/deactivate', 'deactivate')->whereNumber('user')->name('deactivate');
        Route::patch('/{user}/reactivate', 'reactivate')->whereNumber('user')->name('reactivate');
    });
