<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamResultsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
    Route::get('/verify-email', [AuthController::class, 'verificationNotice'])->name('verification.notice');
    Route::post('/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1')->name('verification.verify');
    Route::post('/verify-email/resend', [AuthController::class, 'resendVerificationCode'])->middleware('throttle:3,1')->name('verification.resend');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/analyzer', [ExamController::class, 'analyzer'])->name('analyzer');
    Route::post('/analyzer', [ExamController::class, 'analyze'])->name('analyzer.run');
    Route::get('/generator', [ExamController::class, 'generator'])->name('generator');
    Route::post('/generator', [ExamController::class, 'generate'])->name('generator.run');
    Route::get('/history', [ExamController::class, 'history'])->name('history');
    Route::get('/reports/{exam}', [ExamController::class, 'report'])->name('reports.show');
    Route::post('/reports/{exam}/questions/topic-fit', [ExamController::class, 'checkAllUploadedQuestionTopicFits'])->name('reports.questions.topic-fit-all');
    Route::post('/reports/{exam}/questions/topic-fit-download', [ExamController::class, 'downloadTopicFitResults'])->name('reports.questions.topic-fit-download');
    Route::post('/reports/{exam}/questions/{question}/topic-fit', [ExamController::class, 'checkUploadedQuestionTopicFit'])->name('reports.questions.topic-fit');
    Route::patch('/reports/{exam}/questions/{question}', [ExamController::class, 'replaceUploadedQuestion'])->name('reports.questions.replace');
    Route::patch('/recommendations/{recommendation}', [ExamController::class, 'recommendation'])->name('recommendations.update');
    Route::get('/exams/{exam}', [ExamController::class, 'show'])->name('exams.show');
    Route::get('/exams/{exam}/print', [ExamController::class, 'printExam'])->name('exams.print');
    Route::post('/exams/{exam}/questions/{question}/regenerate', [ExamController::class, 'regenerateQuestion'])->name('exams.questions.regenerate');
    Route::post('/exams/{exam}/questions/{question}/topic-fit', [ExamController::class, 'checkQuestionTopicFit'])->name('exams.questions.topic-fit');
    Route::get('/exams/{exam}/results', [ExamResultsController::class, 'index'])->name('exams.results.index');
    Route::post('/exams/{exam}/results/preview', [ExamResultsController::class, 'preview'])->name('exams.results.preview');
    Route::post('/exams/{exam}/results', [ExamResultsController::class, 'store'])->name('exams.results.store');
    Route::get('/exams/{exam}/results/{analysis}', [ExamResultsController::class, 'show'])->name('exams.results.show');
    Route::post('/exams/{exam}', [ExamController::class, 'updateExam'])->name('exams.update');
    Route::delete('/exams/{exam}', [ExamController::class, 'destroyExam'])->name('exams.destroy');
    Route::post('/exams/{exam}/duplicate', [ExamController::class, 'duplicate'])->name('exams.duplicate');
    Route::get('/exams/{exam}/download', [ExamController::class, 'download'])->name('exams.download');
    Route::delete('/uploads/{exam}', [ExamController::class, 'destroyUpload'])->name('uploads.destroy');
    Route::get('/uploads/{exam}/download', [ExamController::class, 'downloadUpload'])->name('uploads.download');
    Route::get('/subjects', [ExamController::class, 'subjects'])->name('subjects');
    Route::post('/subjects', [ExamController::class, 'storeSubject'])->name('subjects.store');
    Route::patch('/subjects/{subject}', [ExamController::class, 'updateSubject'])->name('subjects.update');
    Route::delete('/subjects/{subject}', [ExamController::class, 'destroySubject'])->name('subjects.destroy');
    Route::get('/blueprints', [ExamController::class, 'blueprints'])->name('blueprints');
    Route::post('/blueprints', [ExamController::class, 'storeBlueprint'])->name('blueprints.store');
    Route::delete('/blueprints/{blueprint}', [ExamController::class, 'destroyBlueprint'])->name('blueprints.destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::patch('/users/{user}', [AdminController::class, 'updateRole'])->name('users.update');
});
