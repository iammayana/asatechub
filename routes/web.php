<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Phase0Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ASATECHUB Web Routes (Phase 0 Foundation)
|--------------------------------------------------------------------------
*/

// Phase 0 Foundation Dashboard
Route::get('/', [Phase0Controller::class, 'index'])->name('foundation');

// Authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store']);
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Role-Guarded Verification Routes (Phase 0 Smoke Testing)
| Enforces AGENTS.md §4: Exactly three staff roles; server-side 403 on forbidden.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:owner'])->group(function () {
    Route::get('/admin/bank-settings', function (Request $request) {
        return response()->json([
            'status' => 'authorized',
            'role' => 'owner',
            'message' => 'Owner-only bank management access granted.',
            'actor' => $request->user()->name,
        ]);
    })->name('admin.bank-settings');
});

Route::middleware(['auth', 'role:owner,sales'])->group(function () {
    Route::get('/admin/payment-verification', function (Request $request) {
        return response()->json([
            'status' => 'authorized',
            'roles_allowed' => ['owner', 'sales'],
            'message' => 'Manual transfer payment verification access granted.',
            'actor' => $request->user()->name,
        ]);
    })->name('admin.payment-verification');
});

Route::middleware(['auth', 'role:technician'])->group(function () {
    Route::get('/admin/technician/jobs', function (Request $request) {
        return response()->json([
            'status' => 'authorized',
            'role' => 'technician',
            'message' => 'Technician assigned-jobs workbench access granted.',
            'actor' => $request->user()->name,
        ]);
    })->name('admin.technician.jobs');
});

Route::middleware('auth')->group(function () {
    Route::get('/customer/orders', function (Request $request) {
        return response()->json([
            'status' => 'authorized',
            'message' => 'Customer orders access granted.',
            'actor' => $request->user()->name,
        ]);
    })->name('customer.orders');
});
