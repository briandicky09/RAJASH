<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\IncomeController;
use App\Http\Controllers\Api\ReceivableController;
use App\Models\ImportBatch;
use Illuminate\Support\Facades\Route;

$registerApiRoutes = function () {
    // Health Check
    Route::get('/health', function () {
        $dbConnected = true;
        $dbError = null;
        try {
            \Illuminate\Support\Facades\DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $dbConnected = false;
            $dbError = preg_replace('/postgres(?:ql)?:\/\/[^\s"\']+/i', '[redacted]', $e->getMessage());
        }

        return response()->json([
            'status' => 'ok',
            'service' => 'RAJASH Keuangan REST API',
            'version' => 'v1',
            'database' => $dbConnected ? 'connected' : 'error',
            'pgsql_loaded' => extension_loaded('pdo_pgsql'),
            'has_db_url' => ! empty(config('database.connections.pgsql.url')),
            'db_driver' => config('database.default'),
            'db_port' => config('database.connections.pgsql.port'),
            'database_error' => $dbError,
            'timestamp' => now()->toISOString(),
        ]);
    });

    // Autentikasi Pengguna (FR-01)
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    // Endpoint Fungsional Terproteksi (Bearer Token Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        // Dashboard & Rekapitulasi Keuangan (FR-02, FR-07 & FR-08)
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Pemasukan & Validasi Duplikasi (FR-03 & FR-06)
        Route::get('/incomes', [IncomeController::class, 'index']);
        Route::post('/incomes/check-duplicate', [IncomeController::class, 'checkDuplicate']);
        Route::post('/incomes', [IncomeController::class, 'store']);
        Route::delete('/incomes/{id}', [IncomeController::class, 'destroy']);

        // Pengeluaran Operasional (FR-04)
        Route::get('/expense-categories', [ExpenseController::class, 'categories']);
        Route::get('/expenses', [ExpenseController::class, 'index']);
        Route::post('/expenses', [ExpenseController::class, 'store']);
        Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy']);

        // Pengelolaan Piutang & Pembayaran (FR-05)
        Route::get('/receivables', [ReceivableController::class, 'index']);
        Route::get('/receivables/{id}', [ReceivableController::class, 'show']);
        Route::post('/receivables/{id}/payments', [ReceivableController::class, 'storePayment']);

        // Riwayat Batch Import
        Route::get('/import-batches', function () {
            return response()->json([
                'data' => ImportBatch::with('errors')->orderBy('created_at', 'desc')->get(),
            ]);
        });
        Route::get('/import-batches/{id}', function ($id) {
            return response()->json([
                'data' => ImportBatch::with('errors')->findOrFail($id),
            ]);
        });
    });
};

// Konvensi REST API v1 (/api/v1/...)
Route::prefix('v1')->group($registerApiRoutes);

// Alias kompatibilitas (/api/...)
$registerApiRoutes();
