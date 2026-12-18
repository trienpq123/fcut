<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::get('/app.css', static fn () => response(
    file_get_contents(resource_path('css/app.css')),
    200,
    ['Content-Type' => 'text/css; charset=UTF-8'],
))->name('app.css');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::post('/register', [AuthController::class, 'register'])->name('register');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->whereNumber('project')->name('projects.update');
    Route::post('/projects/{project}/videos', [ProjectController::class, 'storeVideos'])->whereNumber('project')->name('projects.videos.store');
    Route::post('/projects/{project}/cut', [ProjectController::class, 'cutVideo'])->whereNumber('project')->name('projects.videos.cut');
    Route::get('/projects/{project}/videos/{video}/file', [ProjectController::class, 'videoFile'])->whereNumber(['project', 'video'])->name('projects.videos.file');
    Route::put('/projects/{project}/timeline', [ProjectController::class, 'updateTimeline'])->whereNumber('project')->name('projects.timeline');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/vods/{video}/progress', [DashboardController::class, 'videoProgress'])->name('vods.progress');
    Route::get('/clips/{clip}/file', [DashboardController::class, 'download'])->name('clips.file');
    Route::get('/clips/{clip}/thumb', [DashboardController::class, 'thumbnail'])->name('clips.thumb');
    Route::get('/clips/{clip}/edit', [DashboardController::class, 'edit'])->name('clips.edit');
    Route::put('/clips/{clip}/edit', [DashboardController::class, 'update'])->name('clips.update');
    Route::post('/clips/{clip}/export', [DashboardController::class, 'export'])->name('clips.export');
    Route::get('/clips/{clip}/export/file', [DashboardController::class, 'downloadExport'])->name('clips.export.file');
    Route::post('/highlights', [DashboardController::class, 'createHighlight'])->name('highlights.store');
    Route::get('/highlights/{highlight}/file', [DashboardController::class, 'downloadHighlight'])->name('highlights.file');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
