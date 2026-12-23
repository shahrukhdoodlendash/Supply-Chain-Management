<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterSetup\CityController;
use App\Http\Controllers\MasterSetup\CurrencyController;
use App\Http\Controllers\MasterSetup\ItemCategoryController;
use App\Http\Controllers\MasterSetup\ItemController;
use App\Http\Controllers\MasterSetup\ParTargetController;
use App\Http\Controllers\MasterSetup\UnitController;
use App\Http\Controllers\MasterSetup\WarehouseController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Settings\PermissionController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\SiteSettingController;
use App\Http\Controllers\Settings\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/impersonation/leave', [UserController::class, 'leaveImpersonation'])->name('impersonation.leave');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Authenticated user profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Master Setup
    Route::prefix('master-setup')->group(function (): void {
        Route::patch('currencies/{currency}/set-default', [CurrencyController::class, 'setDefault'])->name('currencies.set-default');
        Route::patch('currencies/{currency}/toggle-status', [CurrencyController::class, 'toggleStatus'])->name('currencies.toggle-status');
        Route::resource('currencies', CurrencyController::class);

        Route::patch('units/{unit}/toggle-status', [UnitController::class, 'toggleStatus'])->name('units.toggle-status');
        Route::resource('units', UnitController::class);

        Route::resource('item-categories', ItemCategoryController::class)->except(['show']);

        Route::get('items/export', [ItemController::class, 'exportCsv'])->name('items.export');
        Route::get('items/import-template', [ItemController::class, 'importTemplate'])->name('items.import-template');
        Route::patch('items/{item}/toggle-status', [ItemController::class, 'toggleStatus'])->name('items.toggle-status');
        Route::resource('items', ItemController::class);

        Route::patch('par-targets/{par_target}/toggle-status', [ParTargetController::class, 'toggleStatus'])->name('par-targets.toggle-status');
        Route::resource('par-targets', ParTargetController::class);

        Route::patch('warehouses/{warehouse}/toggle-status', [WarehouseController::class, 'toggleStatus'])->name('warehouses.toggle-status');
        Route::resource('warehouses', WarehouseController::class);

        Route::patch('cities/{city}/toggle-status', [CityController::class, 'toggleStatus'])->name('cities.toggle-status');
        Route::resource('cities', CityController::class);
    });

    // System Settings
    Route::prefix('settings')->group(function (): void {
        Route::put('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::post('users/{user}/impersonate', [UserController::class, 'impersonate'])->name('users.impersonate');
        Route::resource('users', UserController::class);

        Route::resource('roles', RoleController::class);

        Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::put('permissions/{role}', [PermissionController::class, 'sync'])->name('permissions.sync');

        Route::get('site', [SiteSettingController::class, 'index'])->name('settings.index');
        Route::put('site', [SiteSettingController::class, 'update'])->name('settings.update');
    });
});
