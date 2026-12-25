<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BadgeController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\Instructor\DashboardController;
use App\Http\Controllers\Api\LessonController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\AcademicEventController;
use Illuminate\Support\Facades\Route;

// --- Auth ---
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// --- Catalogue public (cours publiés) ---
Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses/{course}', [CourseController::class, 'show']);
Route::get('/badges', [BadgeController::class, 'index']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Toutes les routes ci-dessous exigent un compte validé par l'administrateur
    Route::middleware('approved')->group(function () {
        Route::get('/leaderboard', [AuthController::class, 'leaderboard']);

        // --- Cours (création/édition réservée formateur/admin, vérifiée dans le contrôleur) ---
        Route::get('/courses/{course}/space', [CourseController::class, 'space']);
        Route::post('/courses', [CourseController::class, 'store']);
        Route::put('/courses/{course}', [CourseController::class, 'update']);
        Route::delete('/courses/{course}', [CourseController::class, 'destroy']);
        Route::post('/courses/{course}/start-live', [CourseController::class, 'startLive']);
        Route::post('/courses/{course}/stop-live', [CourseController::class, 'stopLive']);

        Route::post('/courses/{course}/modules', [ModuleController::class, 'store']);
        Route::put('/modules/{module}', [ModuleController::class, 'update']);
        Route::delete('/modules/{module}', [ModuleController::class, 'destroy']);

        Route::get('/lessons/{lesson}', [LessonController::class, 'show']);
        Route::post('/modules/{module}/lessons', [LessonController::class, 'store']);
        Route::put('/lessons/{lesson}', [LessonController::class, 'update']);
        Route::delete('/lessons/{lesson}', [LessonController::class, 'destroy']);
        Route::post('/lessons/{lesson}/complete', [LessonController::class, 'complete']);

        Route::post('/modules/{module}/quizzes', [QuizController::class, 'store']);
        Route::get('/quizzes/{quiz}', [QuizController::class, 'show']);
        Route::put('/quizzes/{quiz}', [QuizController::class, 'update']);
        Route::delete('/quizzes/{quiz}', [QuizController::class, 'destroy']);
        Route::post('/quizzes/{quiz}/start', [QuizController::class, 'startAttempt']);
        Route::post('/quiz-attempts/{attempt}/tab-switch', [QuizController::class, 'recordTabSwitch']);
        Route::post('/quizzes/{quiz}/submit', [QuizController::class, 'submit']);

        // --- Inscriptions / progression apprenant ---
        Route::get('/my-courses', [EnrollmentController::class, 'myCourses']);
        Route::post('/courses/{course}/enroll', [EnrollmentController::class, 'enroll']);
        Route::put('/courses/{course}/enrollment-modules', [EnrollmentController::class, 'updateModules']);
        Route::get('/courses/{course}/progress', [EnrollmentController::class, 'progress']);

        // --- Gamification ---
        Route::get('/my-badges', [BadgeController::class, 'myBadges']);
        Route::post('/badges', [BadgeController::class, 'store']);
        Route::get('/my-certificates', [CertificateController::class, 'myCertificates']);
        Route::get('/courses/{course}/certificate', [CertificateController::class, 'download']);
        Route::get('/student/interventions', [AuthController::class, 'myInterventions']);
        Route::post('/student/interventions/{intervention}/reply', [AuthController::class, 'replyIntervention']);

        Route::apiResource('/events', AcademicEventController::class);

        // --- Admin User Management ---
        Route::get('/admin/stats', [\App\Http\Controllers\Api\UserController::class, 'stats']);
        Route::get('/admin/instructors', [\App\Http\Controllers\Api\UserController::class, 'instructors']);
        Route::get('/admin/users', [\App\Http\Controllers\Api\UserController::class, 'index']);
        Route::post('/admin/users', [\App\Http\Controllers\Api\UserController::class, 'store']);
        Route::post('/admin/users/{user}/approve', [\App\Http\Controllers\Api\UserController::class, 'approve']);
        Route::post('/admin/users/{user}/reject', [\App\Http\Controllers\Api\UserController::class, 'reject']);
        Route::patch('/admin/users/{user}/class', [\App\Http\Controllers\Api\UserController::class, 'updateClass']);
        Route::delete('/admin/users/{user}', [\App\Http\Controllers\Api\UserController::class, 'destroy']);

        // --- Tableau de bord formateur ---
        Route::prefix('instructor')->group(function () {
            Route::get('/overview', [DashboardController::class, 'overview']);
            Route::get('/course-stats', [DashboardController::class, 'courseStats']);
            Route::get('/difficulties', [DashboardController::class, 'difficulties']);
            Route::get('/inactive-students', [DashboardController::class, 'inactiveStudents']);
            Route::get('/courses/{course}/students', [DashboardController::class, 'courseStudents']);
            Route::post('/interventions', [DashboardController::class, 'storeIntervention']);
            Route::get('/exam-reviews', [DashboardController::class, 'examReviews']);
            Route::post('/exam-reviews/{attempt}', [DashboardController::class, 'reviewExamAttempt']);
        });
    });
});

