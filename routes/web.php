<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Instructor\DashboardController as InstructorDashboardController;
use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact');
Route::post('/contact', [HomeController::class, 'contactSubmit'])->name('contact.submit');
Route::get('/campus', [HomeController::class, 'campus'])->name('campus');
Route::get('/faq', [HomeController::class, 'faq'])->name('faq');
Route::get('/testimonials', [HomeController::class, 'testimonials'])->name('testimonials');
Route::get('/events', [HomeController::class, 'events'])->name('events');
Route::get('/events/{event}', [HomeController::class, 'showEvent'])->name('events.show');
Route::get('/terms', function () { return view('pages.terms'); })->name('terms');
Route::get('/privacy', function () { return view('pages.privacy'); })->name('privacy');

Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{course:slug}', [CourseController::class, 'show'])->name('courses.show');
Route::get('/courses/{course:slug}/preview/{lesson}', [CourseController::class, 'previewLesson'])->name('courses.preview');
Route::get('/search', [App\Http\Controllers\SearchController::class, 'index'])->name('search');

// Exactly the pages search engines should list, each with its own date (standards 26).
Route::get('/sitemap.xml', function () {
    $view = fn (string $name) => date('Y-m-d', @filemtime(resource_path('views/'.str_replace('.', '/', $name).'.blade.php')) ?: time());
    $urls = [
        [route('home'), $view('home')],
        [route('courses.index'), optional(\App\Models\Course::where('status', 'published')->max('updated_at'), fn ($d) => substr((string) $d, 0, 10)) ?? date('Y-m-d')],
        [route('about'), $view('about')],
        [route('campus'), $view('campus')],
        [route('contact'), $view('contact')],
        [route('faq'), $view('faq')],
        [route('terms'), $view('pages.terms')],
        [route('privacy'), $view('pages.privacy')],
    ];
    foreach (\App\Models\Course::where('status', 'published')->orderBy('title')->get(['slug', 'updated_at']) as $course) {
        $urls[] = [route('courses.show', $course->slug), optional($course->updated_at)->format('Y-m-d') ?? date('Y-m-d')];
    }

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($urls as [$loc, $lastmod]) {
        $xml .= '  <url><loc>'.e($loc).'</loc><lastmod>'.e($lastmod).'</lastmod></url>'."\n";
    }

    return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

Route::get('/certificates/verify/{code}', [CertificateController::class, 'verify'])->name('certificates.verify');

/*
|--------------------------------------------------------------------------
| Local-only dev login (NEVER active in production)
|--------------------------------------------------------------------------
| Lets local tooling (Chrome DevTools, etc.) reach authenticated pages
| without typing credentials. Guarded by APP_ENV=local so it 404s anywhere
| else. Logs in admin@local.test by default, or ?email=<user> if supplied.
*/
if (app()->environment('local')) {
    Route::get('/dev-login', function (\Illuminate\Http\Request $request) {
        $email = $request->query('email', 'admin@local.test');
        $user = \App\Models\User::where('email', $email)->first();
        if (!$user) {
            abort(404, "No local user: {$email}");
        }
        \Illuminate\Support\Facades\Auth::login($user);
        $request->session()->regenerate();
        return redirect($request->query('to', route('dashboard')));
    })->name('dev.login');
}

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [App\Http\Controllers\Auth\LoginController::class, 'show'])->name('login');
    Route::post('/login', [App\Http\Controllers\Auth\LoginController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [App\Http\Controllers\Auth\RegisterController::class, 'show'])->name('register');
    Route::post('/register', [App\Http\Controllers\Auth\RegisterController::class, 'register']);
    Route::get('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'send'])->name('password.email')->middleware('throttle:password-reset');
    Route::get('/reset-password/{token}', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'reset'])->name('password.update')->middleware('throttle:password-reset');
});

Route::post('/logout', [App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout')->middleware('auth');

// Email Verification
Route::get('/verify-email', [App\Http\Controllers\Auth\VerifyEmailController::class, 'notice'])->name('verification.notice');
Route::get('/verify-email/{token}', [App\Http\Controllers\Auth\VerifyEmailController::class, 'verify'])->name('verification.verify');
Route::post('/verify-email/resend', [App\Http\Controllers\Auth\VerifyEmailController::class, 'resend'])->name('verification.resend')->middleware('throttle:email-verification-resend');

/*
|--------------------------------------------------------------------------
| Google OAuth
|--------------------------------------------------------------------------
*/

Route::get('/auth/google', [App\Http\Controllers\Auth\GoogleController::class, 'redirect'])->name('google.login');
Route::get('/auth/google/callback', [App\Http\Controllers\Auth\GoogleController::class, 'callback']);

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Session heartbeat — keeps the web session alive during long study
    // sessions (must be a web route so StartSession reads the session cookie).
    Route::get('/session/heartbeat', function () {
        return response()->json(['status' => 'ok', 'time' => now()->toIso8601String()]);
    })->name('session.heartbeat');

    // Profile
    Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');

    // Transcript
    Route::get('/transcript', [App\Http\Controllers\Student\TranscriptController::class, 'preview'])->name('transcript.preview');
    Route::get('/transcript/download', [App\Http\Controllers\Student\TranscriptController::class, 'download'])->name('transcript.download');

    // Enrollment
    Route::post('/courses/{course}/enroll', [EnrollmentController::class, 'store'])->name('enrollments.store')->middleware('throttle:enrollment');
    Route::get('/my-courses', [EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::get('/my-courses/{course}', [EnrollmentController::class, 'show'])->name('enrollments.show');

    // Checkout & Payments
    Route::get('/courses/{course}/checkout', [App\Http\Controllers\CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/courses/{course}/checkout', [App\Http\Controllers\CheckoutController::class, 'process'])->name('checkout.process')->middleware('throttle:payment');
    Route::get('/payment/success', [App\Http\Controllers\CheckoutController::class, 'success'])->name('payment.success');
    Route::get('/payment/failed', [App\Http\Controllers\CheckoutController::class, 'failed'])->name('payment.failed');
    Route::get('/payment/status', [App\Http\Controllers\CheckoutController::class, 'status'])->name('payment.status')->middleware('throttle:30,1');

    // Registration Fee
    Route::get('/registration-fee', [App\Http\Controllers\RegistrationFeeController::class, 'show'])->name('registration-fee.show');
    Route::post('/registration-fee', [App\Http\Controllers\RegistrationFeeController::class, 'store'])->name('registration-fee.store');
    Route::get('/registration-fee/check', [App\Http\Controllers\RegistrationFeeController::class, 'checkStatus'])->name('registration-fee.check');

    // Certificates
    Route::get('/certificates', [CertificateController::class, 'index'])->name('certificates.index');
    Route::get('/certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');
});

// Certificate preview requires auth to prevent ID enumeration
Route::middleware(['auth'])->group(function () {
    Route::get('/certificate-preview/{certificate?}', [CertificateController::class, 'preview'])->name('certificates.preview');
});

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::resource('courses', App\Http\Controllers\Admin\CourseController::class);
    Route::patch('/courses/{course}/approve', [App\Http\Controllers\Admin\CourseController::class, 'approve'])->name('courses.approve');
    Route::patch('/courses/{course}/reject', [App\Http\Controllers\Admin\CourseController::class, 'reject'])->name('courses.reject');
    Route::resource('users', App\Http\Controllers\Admin\UserController::class);
    Route::resource('payments', App\Http\Controllers\Admin\PaymentController::class);
    Route::get('/desk', [App\Http\Controllers\Admin\DeskController::class, 'create'])->name('desk.create');
    Route::post('/desk', [App\Http\Controllers\Admin\DeskController::class, 'store'])->name('desk.store');
    Route::get('/desk/done/{enrollment}', [App\Http\Controllers\Admin\DeskController::class, 'done'])->name('desk.done');
    Route::get('/payments/{payment}/receipt', [App\Http\Controllers\Admin\DeskController::class, 'receipt'])->name('payments.receipt');
    Route::get('/duplicates', [App\Http\Controllers\Admin\DuplicateAccountController::class, 'index'])->name('duplicates.index');
    Route::post('/duplicates/merge', [App\Http\Controllers\Admin\DuplicateAccountController::class, 'merge'])->name('duplicates.merge');
    Route::get('/certificates', [App\Http\Controllers\Admin\CertificateController::class, 'index'])->name('certificates.index');
    Route::post('/certificates/issue-date', [App\Http\Controllers\Admin\CertificateController::class, 'setIssueDate'])->name('certificates.issue-date');

    // Announcements
    Route::resource('announcements', App\Http\Controllers\Admin\AnnouncementController::class)->except(['show']);

    // Institution Photos
    Route::get('/photos', [App\Http\Controllers\Admin\InstitutionPhotoController::class, 'index'])->name('photos.index');
    Route::post('/photos', [App\Http\Controllers\Admin\InstitutionPhotoController::class, 'store'])->name('photos.store');
    Route::get('/photos/{photo}/edit', [App\Http\Controllers\Admin\InstitutionPhotoController::class, 'edit'])->name('photos.edit');
    Route::put('/photos/{photo}', [App\Http\Controllers\Admin\InstitutionPhotoController::class, 'update'])->name('photos.update');
    Route::delete('/photos/{photo}', [App\Http\Controllers\Admin\InstitutionPhotoController::class, 'destroy'])->name('photos.destroy');

    // Team Members
    Route::get('/team', [App\Http\Controllers\Admin\TeamMemberController::class, 'index'])->name('team.index');
    Route::get('/team/create', [App\Http\Controllers\Admin\TeamMemberController::class, 'create'])->name('team.create');
    Route::post('/team', [App\Http\Controllers\Admin\TeamMemberController::class, 'store'])->name('team.store');
    Route::get('/team/{member}/edit', [App\Http\Controllers\Admin\TeamMemberController::class, 'edit'])->name('team.edit');
    Route::put('/team/{member}', [App\Http\Controllers\Admin\TeamMemberController::class, 'update'])->name('team.update');
    Route::delete('/team/{member}', [App\Http\Controllers\Admin\TeamMemberController::class, 'destroy'])->name('team.destroy');

    // Testimonials
    Route::get('/testimonials', [App\Http\Controllers\Admin\TestimonialController::class, 'index'])->name('testimonials.index');
    Route::get('/testimonials/{testimonial}/edit', [App\Http\Controllers\Admin\TestimonialController::class, 'edit'])->name('testimonials.edit');
    Route::put('/testimonials/{testimonial}', [App\Http\Controllers\Admin\TestimonialController::class, 'update'])->name('testimonials.update');
    Route::delete('/testimonials/{testimonial}', [App\Http\Controllers\Admin\TestimonialController::class, 'destroy'])->name('testimonials.destroy');

    // Events
    Route::get('/events', [App\Http\Controllers\Admin\EventController::class, 'index'])->name('events.index');
    Route::post('/events', [App\Http\Controllers\Admin\EventController::class, 'store'])->name('events.store');
    Route::put('/events/{event}', [App\Http\Controllers\Admin\EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event}', [App\Http\Controllers\Admin\EventController::class, 'destroy'])->name('events.destroy');

    // Enrollments
    Route::get('/enrollments', [App\Http\Controllers\Admin\EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::get('/enrollments/create', [App\Http\Controllers\Admin\EnrollmentController::class, 'create'])->name('enrollments.create');
    Route::get('/enrollments/sample-acceptance-letter', [App\Http\Controllers\Admin\EnrollmentController::class, 'sampleAcceptanceLetter'])->name('enrollments.sample-acceptance-letter');
    Route::post('/enrollments', [App\Http\Controllers\Admin\EnrollmentController::class, 'store'])->name('enrollments.store');
    Route::put('/enrollments/{enrollment}', [App\Http\Controllers\Admin\EnrollmentController::class, 'update'])->name('enrollments.update');
    Route::delete('/enrollments/{enrollment}', [App\Http\Controllers\Admin\EnrollmentController::class, 'destroy'])->name('enrollments.destroy');
    Route::post('/enrollments/{enrollment}/certificate', [App\Http\Controllers\Admin\EnrollmentController::class, 'issueCertificate'])->name('enrollments.issue-certificate');
    Route::get('/users/{user}/transcript', [App\Http\Controllers\Student\TranscriptController::class, 'forStudent'])->name('users.transcript');
    Route::get('/enrollments/{enrollment}/acceptance-letter', [App\Http\Controllers\Admin\EnrollmentController::class, 'generateAcceptanceLetter'])->name('enrollments.acceptance-letter');
    // Blank, printable CDF acceptance-letter templates (level = i | ii | iii)
    Route::get('/acceptance-letter/blank/{level}', [App\Http\Controllers\Admin\EnrollmentController::class, 'blankAcceptanceLetter'])
        ->whereIn('level', ['i', 'ii', 'iii'])
        ->name('enrollments.acceptance-letter.blank');

    // Email Templates
    Route::get('/templates', [App\Http\Controllers\Admin\EmailTemplateController::class, 'index'])->name('templates.index');
    Route::post('/templates', [App\Http\Controllers\Admin\EmailTemplateController::class, 'store'])->name('templates.store');
    Route::put('/templates/{template}', [App\Http\Controllers\Admin\EmailTemplateController::class, 'update'])->name('templates.update');
    Route::delete('/templates/{template}', [App\Http\Controllers\Admin\EmailTemplateController::class, 'destroy'])->name('templates.destroy');

    Route::get('/reports', [AdminDashboardController::class, 'reports'])->name('reports');
    Route::get('/reports/export/{type}', [AdminDashboardController::class, 'exportReport'])->name('reports.export');
    Route::get('/reports/cdf', [AdminDashboardController::class, 'cdfReport'])->name('reports.cdf');
    Route::get('/reports/cdf/export', [AdminDashboardController::class, 'exportCdfReport'])->name('reports.cdf.export');

    // CDF Disbursements
    Route::get('/cdf-disbursements', [App\Http\Controllers\Admin\CdfDisbursementController::class, 'index'])->name('cdf-disbursements.index');
    Route::get('/cdf-disbursements/create', [App\Http\Controllers\Admin\CdfDisbursementController::class, 'create'])->name('cdf-disbursements.create');
    Route::post('/cdf-disbursements', [App\Http\Controllers\Admin\CdfDisbursementController::class, 'store'])->name('cdf-disbursements.store');
    Route::delete('/cdf-disbursements/{cdfDisbursement}', [App\Http\Controllers\Admin\CdfDisbursementController::class, 'destroy'])->name('cdf-disbursements.destroy');

    Route::get('/settings', [AdminDashboardController::class, 'settings'])->name('settings');
    Route::post('/settings', [AdminDashboardController::class, 'updateSettings'])->name('settings.update');

    // Badges & Achievements
    Route::get('/badges', [App\Http\Controllers\Admin\BadgeController::class, 'index'])->name('badges.index');
    Route::post('/badges', [App\Http\Controllers\Admin\BadgeController::class, 'store'])->name('badges.store');
    Route::post('/badges/{badge}/toggle', [App\Http\Controllers\Admin\BadgeController::class, 'toggle'])->name('badges.toggle');
    Route::delete('/badges/{badge}', [App\Http\Controllers\Admin\BadgeController::class, 'destroy'])->name('badges.destroy');

    // Newsletter Subscribers
    Route::get('/newsletter', [App\Http\Controllers\Admin\NewsletterController::class, 'index'])->name('newsletter.index');
    Route::post('/newsletter/{subscriber}/toggle', [App\Http\Controllers\Admin\NewsletterController::class, 'toggle'])->name('newsletter.toggle');
    Route::delete('/newsletter/{subscriber}', [App\Http\Controllers\Admin\NewsletterController::class, 'destroy'])->name('newsletter.destroy');

    // Promotions
    Route::resource('promotions', App\Http\Controllers\Admin\PromotionController::class);

    // Intakes
    Route::get('/intakes', [App\Http\Controllers\Admin\IntakeController::class, 'index'])->name('intakes.index');
    Route::get('/intakes/{intake}', [App\Http\Controllers\Admin\IntakeController::class, 'show'])->name('intakes.show');
    Route::post('/intakes/{intake}/transfer-student', [App\Http\Controllers\Admin\IntakeController::class, 'transferStudent'])->name('intakes.transfer-student');
});

/*
|--------------------------------------------------------------------------
| Instructor Routes
|--------------------------------------------------------------------------
*/

Route::prefix('instructor')->middleware(['auth', 'instructor'])->name('instructor.')->group(function () {
    Route::get('/dashboard', [InstructorDashboardController::class, 'index'])->name('dashboard');
    Route::resource('courses', App\Http\Controllers\Instructor\CourseController::class);
    Route::post('/courses/{course}/save-as-template', [App\Http\Controllers\Instructor\CourseController::class, 'saveAsTemplate'])->name('courses.save-as-template');
    Route::get('/course-templates', [App\Http\Controllers\Instructor\CourseController::class, 'createFromTemplate'])->name('courses.create-from-template');
    Route::post('/course-templates', [App\Http\Controllers\Instructor\CourseController::class, 'storeFromTemplate'])->name('courses.store-from-template');

    // Module CRUD
    Route::post('/courses/{course}/modules', [App\Http\Controllers\Instructor\ModuleController::class, 'store'])->name('courses.modules.store');
    Route::put('/courses/{course}/modules/{module}', [App\Http\Controllers\Instructor\ModuleController::class, 'update'])->name('courses.modules.update');
    Route::delete('/courses/{course}/modules/{module}', [App\Http\Controllers\Instructor\ModuleController::class, 'destroy'])->name('courses.modules.destroy');
    Route::post('/courses/{course}/modules/{module}/move-up', [App\Http\Controllers\Instructor\ModuleController::class, 'moveUp'])->name('courses.modules.move-up');
    Route::post('/courses/{course}/modules/{module}/move-down', [App\Http\Controllers\Instructor\ModuleController::class, 'moveDown'])->name('courses.modules.move-down');

    // Lesson CRUD
    Route::post('/courses/{course}/modules/{module}/lessons', [App\Http\Controllers\Instructor\LessonController::class, 'store'])->name('courses.modules.lessons.store');
    Route::put('/courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Instructor\LessonController::class, 'update'])->name('courses.modules.lessons.update');
    Route::delete('/courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Instructor\LessonController::class, 'destroy'])->name('courses.modules.lessons.destroy');
    Route::post('/courses/{course}/modules/{module}/lessons/{lesson}/move-up', [App\Http\Controllers\Instructor\LessonController::class, 'moveUp'])->name('courses.modules.lessons.move-up');
    Route::post('/courses/{course}/modules/{module}/lessons/{lesson}/move-down', [App\Http\Controllers\Instructor\LessonController::class, 'moveDown'])->name('courses.modules.lessons.move-down');
    Route::post('/courses/{course}/lessons/bulk-upload', [App\Http\Controllers\Instructor\LessonController::class, 'bulkUpload'])->name('courses.lessons.bulk-upload');

    // Lesson Versions
    Route::get('/courses/{course}/modules/{module}/lessons/{lesson}/versions', [App\Http\Controllers\Instructor\LessonVersionController::class, 'index'])->name('lessons.versions');
    Route::put('/courses/{course}/modules/{module}/lessons/{lesson}/versions/{version}/restore', [App\Http\Controllers\Instructor\LessonVersionController::class, 'restore'])->name('lessons.versions.restore');

    // Lesson Resources
    Route::post('/courses/{course}/modules/{module}/lessons/{lesson}/resources', [App\Http\Controllers\Instructor\LessonResourceController::class, 'store'])->name('courses.modules.lessons.resources.store');
    Route::delete('/courses/{course}/modules/{module}/lessons/{lesson}/resources/{resource}', [App\Http\Controllers\Instructor\LessonResourceController::class, 'destroy'])->name('courses.modules.lessons.resources.destroy');

    // Assignments
    Route::get('/assignments', [App\Http\Controllers\Instructor\AssignmentController::class, 'index'])->name('assignments.index');
    Route::post('/courses/{course}/assignments', [App\Http\Controllers\Instructor\AssignmentController::class, 'store'])->name('courses.assignments.store');
    Route::get('/courses/{course}/assignments/{assignment}/edit', [App\Http\Controllers\Instructor\AssignmentController::class, 'edit'])->name('courses.assignments.edit');
    Route::put('/courses/{course}/assignments/{assignment}', [App\Http\Controllers\Instructor\AssignmentController::class, 'update'])->name('courses.assignments.update');
    Route::delete('/courses/{course}/assignments/{assignment}', [App\Http\Controllers\Instructor\AssignmentController::class, 'destroy'])->name('courses.assignments.destroy');
    Route::post('/courses/{course}/assignments/{assignment}/submissions/{submission}/grade', [App\Http\Controllers\Instructor\AssignmentController::class, 'grade'])->name('courses.assignments.grade');
    Route::post('/courses/{course}/assignments/{assignment}/record-mark', [App\Http\Controllers\Instructor\AssignmentController::class, 'recordMark'])->name('courses.assignments.record-mark');
    Route::get('/courses/{course}/assignments/{assignment}/submissions/{submission}/download', [App\Http\Controllers\Instructor\AssignmentController::class, 'downloadSubmission'])->name('courses.assignments.submissions.download');

    Route::get('/submissions', [InstructorDashboardController::class, 'submissions'])->name('submissions');
    Route::get('/progress', [InstructorDashboardController::class, 'progress'])->name('progress');
    Route::get('/analytics', [InstructorDashboardController::class, 'analytics'])->name('analytics');
    Route::get('/courses/{course}/gradebook', [InstructorDashboardController::class, 'gradebook'])->name('courses.gradebook');
    // Mark sheet: one mark per module for students marked in class (admins and the course's instructor)
    Route::get('/courses/{course}/marks', [App\Http\Controllers\Instructor\MarkSheetController::class, 'show'])->name('courses.marks');
    Route::post('/courses/{course}/marks', [App\Http\Controllers\Instructor\MarkSheetController::class, 'update'])->name('courses.marks.update');

    // Intakes
    Route::get('/courses/{course}/intakes', [App\Http\Controllers\Instructor\IntakeController::class, 'index'])->name('courses.intakes.index');
    Route::get('/courses/{course}/intakes/create', [App\Http\Controllers\Instructor\IntakeController::class, 'create'])->name('courses.intakes.create');
    Route::post('/courses/{course}/intakes', [App\Http\Controllers\Instructor\IntakeController::class, 'store'])->name('courses.intakes.store');
    Route::get('/courses/{course}/intakes/{intake}/edit', [App\Http\Controllers\Instructor\IntakeController::class, 'edit'])->name('courses.intakes.edit');
    Route::put('/courses/{course}/intakes/{intake}', [App\Http\Controllers\Instructor\IntakeController::class, 'update'])->name('courses.intakes.update');
    Route::delete('/courses/{course}/intakes/{intake}', [App\Http\Controllers\Instructor\IntakeController::class, 'destroy'])->name('courses.intakes.destroy');
    Route::post('/courses/{course}/intakes/{intake}/close', [App\Http\Controllers\Instructor\IntakeController::class, 'close'])->name('courses.intakes.close');
    Route::post('/courses/{course}/intakes/{intake}/reopen', [App\Http\Controllers\Instructor\IntakeController::class, 'reopen'])->name('courses.intakes.reopen');

    // Live Sessions
    Route::get('/courses/{course}/live-sessions', [App\Http\Controllers\Instructor\LiveSessionController::class, 'index'])->name('live-sessions.index');
    Route::post('/courses/{course}/live-sessions', [App\Http\Controllers\Instructor\LiveSessionController::class, 'store'])->name('live-sessions.store');
    Route::get('/courses/{course}/live-sessions/{session}/edit', [App\Http\Controllers\Instructor\LiveSessionController::class, 'edit'])->name('live-sessions.edit');
    Route::put('/courses/{course}/live-sessions/{session}', [App\Http\Controllers\Instructor\LiveSessionController::class, 'update'])->name('live-sessions.update');
    Route::delete('/courses/{course}/live-sessions/{session}', [App\Http\Controllers\Instructor\LiveSessionController::class, 'destroy'])->name('live-sessions.destroy');

    // Quizzes
    Route::post('/upload/lesson-image', [App\Http\Controllers\Instructor\LessonImageController::class, 'store'])->name('upload.lesson-image');

    Route::resource('quizzes', App\Http\Controllers\Instructor\QuizController::class);

    // Quiz Questions
    Route::get('/quizzes/{quiz}/questions/create', [App\Http\Controllers\Instructor\QuestionController::class, 'create'])->name('quizzes.questions.create');
    Route::post('/quizzes/{quiz}/questions', [App\Http\Controllers\Instructor\QuestionController::class, 'store'])->name('quizzes.questions.store');
    Route::get('/quizzes/{quiz}/questions/{question}/edit', [App\Http\Controllers\Instructor\QuestionController::class, 'edit'])->name('quizzes.questions.edit');
    Route::put('/quizzes/{quiz}/questions/{question}', [App\Http\Controllers\Instructor\QuestionController::class, 'update'])->name('quizzes.questions.update');
    Route::delete('/quizzes/{quiz}/questions/{question}', [App\Http\Controllers\Instructor\QuestionController::class, 'destroy'])->name('quizzes.questions.destroy');

    // Quiz Attempts & Grading
    Route::get('/quizzes/{quiz}/attempts', [App\Http\Controllers\Instructor\QuizController::class, 'attempts'])->name('quizzes.attempts');
    Route::get('/quizzes/{quiz}/preview', [App\Http\Controllers\Instructor\QuizController::class, 'preview'])->name('quizzes.preview');
    Route::post('/quizzes/{quiz}/preview', [App\Http\Controllers\Instructor\QuizController::class, 'checkPreview'])->name('quizzes.preview.check');
    Route::get('/quizzes/{quiz}/mark-schedule', [App\Http\Controllers\Instructor\QuizController::class, 'markSchedule'])->name('quizzes.mark-schedule');
    Route::post('/quizzes/{quiz}/record-score', [App\Http\Controllers\Instructor\QuizController::class, 'recordScore'])->name('quizzes.record-score');
    Route::get('/quizzes/{quiz}/attempts/{attempt}/grade', [App\Http\Controllers\Instructor\QuizController::class, 'grade'])->name('quizzes.attempts.grade');
    Route::post('/quizzes/{quiz}/attempts/{attempt}/grade', [App\Http\Controllers\Instructor\QuizController::class, 'saveGrades'])->name('quizzes.attempts.grade.save');

    // Certificates
    Route::post('/courses/{course}/enrollments/{enrollment}/issue-certificate', [InstructorDashboardController::class, 'issueCertificate'])->name('courses.enrollments.issue-certificate');
    Route::post('/courses/{course}/enrollments/{enrollment}/complete', [InstructorDashboardController::class, 'markComplete'])->name('courses.enrollments.complete');
});

/*
|--------------------------------------------------------------------------
| Student Routes
|--------------------------------------------------------------------------
*/

Route::prefix('student')->middleware(['auth', 'student'])->name('student.')->group(function () {
    Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');
    Route::get('/progress', [StudentDashboardController::class, 'progress'])->name('progress');
    Route::get('/payments', [StudentDashboardController::class, 'payments'])->name('payments');
    Route::get('/payments/{payment}/receipt', [StudentDashboardController::class, 'downloadReceipt'])->name('payments.receipt');
    Route::get('/certificates', [StudentDashboardController::class, 'certificates'])->name('certificates');
    Route::get('/submissions', [StudentDashboardController::class, 'submissions'])->name('submissions');
    Route::get('/analytics', [StudentDashboardController::class, 'analytics'])->name('analytics');

    // Learning
    Route::get('/courses/{course}/lessons/{lesson}', [App\Http\Controllers\Student\LearningController::class, 'show'])->name('learning.show');
    Route::post('/courses/{course}/lessons/{lesson}/complete', [App\Http\Controllers\Student\LearningController::class, 'complete'])->name('learning.complete');

    // Lesson Resources Download
    Route::get('/courses/{course}/lessons/{lesson}/resources/{resource}/download', [App\Http\Controllers\Student\LessonResourceController::class, 'download'])->name('learning.resources.download');

    // Quizzes
    Route::get('/quizzes', [App\Http\Controllers\Student\QuizController::class, 'index'])->name('quizzes.index');
    Route::get('/quizzes/{quiz}/take', [App\Http\Controllers\Student\QuizController::class, 'take'])->name('quizzes.take');
    Route::post('/quizzes/{quiz}/attempts/{attempt}/left', [App\Http\Controllers\Student\QuizController::class, 'left'])->name('quizzes.left')->middleware('throttle:60,1');
    Route::post('/quizzes/{quiz}/attempts/{attempt}/save', [App\Http\Controllers\Student\QuizController::class, 'saveDraft'])->name('quizzes.save')->middleware('throttle:120,1');
    Route::get('/courses/{course}/lessons/{lesson}/download', [App\Http\Controllers\Student\LearningController::class, 'download'])->name('learning.download');
    Route::match(['get', 'post'], '/quizzes/{quiz}/submit', [App\Http\Controllers\Student\QuizController::class, 'submit'])->name('quizzes.submit');
    Route::get('/quizzes/{quiz}/attempts', [App\Http\Controllers\Student\QuizController::class, 'attempts'])->name('quizzes.attempts');
    Route::get('/quiz-attempts/{attempt}', [App\Http\Controllers\Student\QuizController::class, 'showAttempt'])->name('quizzes.attempt');

    // Assignments
    Route::get('/assignments', [App\Http\Controllers\Student\AssignmentController::class, 'index'])->name('assignments.index');
    Route::get('/courses/{course}/assignments/{assignment}', [App\Http\Controllers\Student\AssignmentController::class, 'show'])->name('assignments.show');
    Route::post('/courses/{course}/assignments/{assignment}/submit', [App\Http\Controllers\Student\AssignmentController::class, 'submit'])->name('assignments.submit');
    Route::get('/courses/{course}/assignments/{assignment}/submissions/{submission}/download', [App\Http\Controllers\Student\AssignmentController::class, 'downloadSubmission'])->name('assignments.submissions.download');

    // Notes
    Route::get('/notes', [App\Http\Controllers\Student\NoteController::class, 'index'])->name('notes.index');
    Route::get('/courses/{course}/lessons/{lesson}/notes', [App\Http\Controllers\Student\NoteController::class, 'show'])->name('notes.show');
    Route::post('/courses/{course}/lessons/{lesson}/notes', [App\Http\Controllers\Student\NoteController::class, 'store'])->name('notes.store');

    // Schedule
    Route::get('/schedule', [App\Http\Controllers\Student\ScheduleController::class, 'index'])->name('schedule');

    // Reviews
    Route::post('/courses/{course}/reviews', [App\Http\Controllers\Student\ReviewController::class, 'store'])->name('reviews.store');

    // Testimonials
    Route::get('/enrollments/{enrollment}/testimonial', [App\Http\Controllers\Student\TestimonialController::class, 'create'])->name('testimonials.create');
    Route::post('/enrollments/{enrollment}/testimonial', [App\Http\Controllers\Student\TestimonialController::class, 'store'])->name('testimonials.store');

    // Discussions (moved to shared auth group below)
    // Live Sessions (moved to shared auth group below)

    // Achievements
    Route::get('/achievements', [App\Http\Controllers\Student\AchievementController::class, 'index'])->name('achievements.index');
});

/*
|--------------------------------------------------------------------------
| Shared Course Routes (Students, Instructors, Staff)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    // Discussions
    Route::get('/courses/{course}/discussions', [App\Http\Controllers\Student\DiscussionController::class, 'index'])->name('student.discussions.index');
    Route::get('/courses/{course}/discussions/{discussion}', [App\Http\Controllers\Student\DiscussionController::class, 'show'])->name('student.discussions.show');
    Route::post('/courses/{course}/discussions', [App\Http\Controllers\Student\DiscussionController::class, 'store'])->name('student.discussions.store');
    Route::post('/courses/{course}/discussions/{discussion}/reply', [App\Http\Controllers\Student\DiscussionController::class, 'reply'])->name('student.discussions.reply');
    Route::put('/courses/{course}/discussions/{discussion}/replies/{reply}', [App\Http\Controllers\Student\DiscussionController::class, 'updateReply'])->name('student.discussions.replies.update');
    Route::delete('/courses/{course}/discussions/{discussion}/replies/{reply}', [App\Http\Controllers\Student\DiscussionController::class, 'destroyReply'])->name('student.discussions.replies.destroy');

    // Instructor Discussion Moderation (instructors only)
    Route::post('/courses/{course}/discussions/{discussion}/pin', [App\Http\Controllers\Instructor\DiscussionController::class, 'pin'])->name('instructor.discussions.pin')->middleware('instructor');
    Route::post('/courses/{course}/discussions/{discussion}/lock', [App\Http\Controllers\Instructor\DiscussionController::class, 'lock'])->name('instructor.discussions.lock')->middleware('instructor');
    Route::delete('/courses/{course}/discussions/{discussion}', [App\Http\Controllers\Instructor\DiscussionController::class, 'destroy'])->name('instructor.discussions.destroy')->middleware('instructor');
    Route::post('/courses/{course}/discussions/{discussion}/replies/{reply}/best-answer', [App\Http\Controllers\Instructor\DiscussionController::class, 'markBestAnswer'])->name('instructor.discussions.best-answer')->middleware('instructor');

    // Live Sessions
    Route::get('/courses/{course}/live-sessions', [App\Http\Controllers\Student\LiveSessionController::class, 'index'])->name('student.live-sessions.index');
    Route::get('/live-sessions/{session}/join', [App\Http\Controllers\Student\LiveSessionController::class, 'join'])->name('student.live-sessions.join');
    Route::post('/live-sessions/{session}/leave', [App\Http\Controllers\Student\LiveSessionController::class, 'leave'])->name('student.live-sessions.leave');
});

/*
|--------------------------------------------------------------------------
| Finance Routes
|--------------------------------------------------------------------------
*/

Route::prefix('finance')->middleware(['auth', 'finance'])->name('finance.')->group(function () {
    Route::get('/dashboard', [App\Http\Controllers\Finance\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/transactions', [App\Http\Controllers\Finance\DashboardController::class, 'transactions'])->name('transactions');
    Route::get('/payments', [App\Http\Controllers\Finance\DashboardController::class, 'payments'])->name('payments');
    Route::get('/payments/{payment}/verify', [App\Http\Controllers\Finance\DashboardController::class, 'verifyForm'])->name('payments.verify.form');
    Route::post('/payments/{payment}/verify', [App\Http\Controllers\Finance\DashboardController::class, 'verify'])->name('payments.verify');
    Route::get('/invoices', [App\Http\Controllers\Finance\DashboardController::class, 'invoices'])->name('invoices');
    Route::get('/invoices/{invoice}/download', [App\Http\Controllers\Finance\DashboardController::class, 'downloadInvoice'])->name('invoices.download');
});

/*
|--------------------------------------------------------------------------
| Payment Webhook
|--------------------------------------------------------------------------
*/

Route::post('/lenco/webhook', [App\Http\Controllers\Payment\LencoWebhookController::class, 'handle'])->name('lenco.webhook');
Route::post('/lipila/webhook', [App\Http\Controllers\Payment\LipilaWebhookController::class, 'handle'])->name('lipila.webhook');

/*
|--------------------------------------------------------------------------
| Staff read-only course preview (admins + owning instructors)
|--------------------------------------------------------------------------
*/
Route::prefix('staff')->middleware('auth')->name('staff.')->group(function () {
    Route::get('/courses/{course}/read', [App\Http\Controllers\Staff\CourseReadController::class, 'read'])->name('courses.read');
    Route::get('/courses/{course}/lessons/{lesson}/read', [App\Http\Controllers\Staff\CourseReadController::class, 'lesson'])->name('courses.lesson');
    Route::get('/courses/{course}/lessons/{lesson}/resources/{resource}/download', [App\Http\Controllers\Staff\CourseReadController::class, 'resource'])->name('courses.resource');
});

// Public Newsletter Subscription
Route::post('/newsletter/subscribe', [App\Http\Controllers\NewsletterController::class, 'subscribe'])->name('newsletter.subscribe')->middleware('throttle:newsletter-subscribe');
Route::get('/newsletter/unsubscribe', [App\Http\Controllers\NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
