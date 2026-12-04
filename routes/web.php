<?php

use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\RestrictionController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BanAppealController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PeerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\VerificationSubmissionController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect(auth()->user()->isAdmin() ? '/admin' : '/dashboard')
    : view('landing'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Halaman banding dapat diakses oleh user ter-ban/ter-suspend maupun user yang login
Route::prefix('appeals')->name('appeals.')->group(function () {
    Route::get('/', [BanAppealController::class, 'index'])->name('index');
    Route::post('/verify', [BanAppealController::class, 'verifyAccount'])->middleware('throttle:10,1')->name('verify');
    Route::post('/', [BanAppealController::class, 'store'])->middleware('throttle:10,1')->name('store');
});

Route::middleware(['auth', 'active.account'])->group(function () {
    Route::get('/dashboard', [PageController::class, 'dashboard'])->name('dashboard');
    foreach (['matching', 'friends', 'messages', 'profile', 'settings'] as $page) {
        Route::get('/'.$page, [PageController::class, 'show'])->defaults('page', $page)->name($page);
    }

    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/verification', [VerificationSubmissionController::class, 'store'])->name('verification.submit');
    Route::get('/profile/verification/{verification}/document/{type}', [VerificationSubmissionController::class, 'document'])->name('verification.document');

    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('/reports/evidences/{evidence}', [ReportController::class, 'evidence'])->name('reports.evidence');

    Route::prefix('p2p')->name('p2p.')->group(function () {
        Route::post('/register', [PeerController::class, 'register'])->name('register');
        Route::post('/heartbeat', [PeerController::class, 'heartbeat'])->name('heartbeat');
        Route::get('/peers', [PeerController::class, 'peers'])->name('peers');
        Route::post('/add-peer', [PeerController::class, 'addPeer'])->name('add-peer');
        Route::get('/random-match', [PeerController::class, 'randomMatch'])->name('random-match');
        Route::post('/remove', [PeerController::class, 'remove'])->name('remove');

        Route::get('/users/search', [PeerController::class, 'searchUsers'])->name('users.search');
        Route::post('/friend-request', [PeerController::class, 'friendRequest'])->name('friend-request');
        Route::get('/friends', [PeerController::class, 'friends'])->name('friends');
        Route::post('/friend-respond', [PeerController::class, 'friendRespond'])->name('friend-respond');
    });
});

Route::middleware(['auth', 'active.account', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [OverviewController::class, 'index'])->name('overview');

    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserManagementController::class, 'show'])->name('users.show');
    Route::patch('/users/{user}/status', [UserManagementController::class, 'status'])->name('users.status');
    Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');

    Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
    Route::post('/verification/{verification}/approve', [VerificationController::class, 'approve'])->name('verification.approve');
    Route::post('/verification/{verification}/reject', [VerificationController::class, 'reject'])->name('verification.reject');
    Route::get('/verification/{verification}/document/{type}', [VerificationController::class, 'document'])->name('verification.document');

    Route::get('/reports', [ModerationController::class, 'index'])->name('reports.index');
    Route::patch('/reports/{report}', [ModerationController::class, 'update'])->name('reports.update');
    Route::get('/reports/evidences/{evidence}', [ModerationController::class, 'evidence'])->name('reports.evidence');

    Route::get('/bans', [RestrictionController::class, 'index'])->name('bans.index');
    Route::post('/bans', [RestrictionController::class, 'store'])->name('bans.store');
    Route::patch('/bans/{restriction}/lift', [RestrictionController::class, 'lift'])->name('bans.lift');
    Route::patch('/appeals/{appeal}', [RestrictionController::class, 'appeal'])->name('appeals.update');
    Route::get('/appeals/{appeal}/evidence', [RestrictionController::class, 'appealEvidence'])->name('appeals.evidence');

    Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics');

    Route::middleware('admin.permission:settings')->group(function () {
        Route::get('/settings', [AdminSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
    });
});
