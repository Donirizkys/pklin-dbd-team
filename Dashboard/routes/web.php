<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Middleware\CheckRole;
Route::get('/', fn()=>redirect()->route('dashboard'));
Route::middleware('guest')->group(function(){
    Route::get('/login', [AuthController::class,'halLogin'])->name('login');
    Route::post('/login', [AuthController::class,'login'])->middleware('throttle:5,1')->name('login.process');
});
Route::middleware('auth')->group(function(){
    Route::post('/logout',[AuthController::class,'logout'])->name('logout');
    Route::get('/dashboard',fn()=>redirect()->route(request()->user()->role.'.dashboard'))->middleware(CheckRole::class.':admin,guru,mitra,siswa')->name('dashboard');
    Route::get('/admin/dashboard',AdminDashboardController::class)->middleware(CheckRole::class.':admin')->name('admin.dashboard');
    foreach (['guru','mitra','siswa'] as $role) {
        Route::get('/'.$role.'/dashboard',fn()=>view('auth.role-dashboard'))->middleware(CheckRole::class.':'.$role)->name($role.'.dashboard');
    }
});
