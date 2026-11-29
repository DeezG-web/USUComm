<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PageController;
Route::get('/',fn()=>auth()->check()?redirect('/dashboard'):view('landing'));
Route::middleware('guest')->group(function(){
 Route::get('/login',[AuthController::class,'loginForm'])->name('login');
 Route::post('/login',[AuthController::class,'login']);
 Route::get('/register',[AuthController::class,'registerForm'])->name('register');
 Route::post('/register',[AuthController::class,'register']);
});
Route::post('/logout',[AuthController::class,'logout'])->middleware('auth')->name('logout');
Route::middleware('auth')->group(function(){
 Route::get('/dashboard',[PageController::class,'dashboard'])->name('dashboard');
 foreach(['matching','friends','messages','profile','settings'] as $page)
  Route::get('/'.$page,[PageController::class,'show'])->defaults('page',$page)->name($page);
 Route::patch('/profile',[App\Http\Controllers\ProfileController::class,'update'])->name('profile.update');
 Route::post('/settings',[App\Http\Controllers\SettingsController::class,'update'])->name('settings.update');
});

Route::middleware(['auth','admin'])->prefix('admin')->name('admin.')->group(function(){
    Route::get('/',[App\Http\Controllers\Admin\OverviewController::class,'index'])->name('overview');
    Route::get('/users',[App\Http\Controllers\Admin\UserManagementController::class,'index'])->name('users.index');
    Route::get('/users/{user}',[App\Http\Controllers\Admin\UserManagementController::class,'show'])->name('users.show');
    Route::patch('/users/{user}/status',[App\Http\Controllers\Admin\UserManagementController::class,'status'])->name('users.status');
    Route::delete('/users/{user}',[App\Http\Controllers\Admin\UserManagementController::class,'destroy'])->name('users.destroy');
    Route::get('/verification',[App\Http\Controllers\Admin\VerificationController::class,'index'])->name('verification.index');
    Route::post('/verification/{verification}/approve',[App\Http\Controllers\Admin\VerificationController::class,'approve'])->name('verification.approve');
    Route::post('/verification/{verification}/reject',[App\Http\Controllers\Admin\VerificationController::class,'reject'])->name('verification.reject');
    Route::get('/reports',[App\Http\Controllers\Admin\ModerationController::class,'index'])->name('reports.index');
    Route::patch('/reports/{report}',[App\Http\Controllers\Admin\ModerationController::class,'update'])->name('reports.update');
    Route::get('/bans',[App\Http\Controllers\Admin\RestrictionController::class,'index'])->name('bans.index');
    Route::post('/bans',[App\Http\Controllers\Admin\RestrictionController::class,'store'])->name('bans.store');
    Route::patch('/bans/{restriction}/lift',[App\Http\Controllers\Admin\RestrictionController::class,'lift'])->name('bans.lift');
    Route::patch('/appeals/{appeal}',[App\Http\Controllers\Admin\RestrictionController::class,'appeal'])->name('appeals.update');
    Route::get('/statistics',[App\Http\Controllers\Admin\StatisticsController::class,'index'])->name('statistics');
    Route::get('/settings',[App\Http\Controllers\Admin\SettingsController::class,'edit'])->name('settings.edit');
    Route::put('/settings',[App\Http\Controllers\Admin\SettingsController::class,'update'])->name('settings.update');
});
