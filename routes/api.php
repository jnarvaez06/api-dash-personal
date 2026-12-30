<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetItemController;
use App\Http\Controllers\Api\BudgetPeriodController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\GoalController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TransferController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);

Route::middleware('auth:sanctum')->group(function () {

    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/me', [AuthController::class, 'updateMe']);
    Route::patch('/me/password', [AuthController::class, 'changePassword']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::apiResource('accounts', AccountController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('goals', GoalController::class);
    Route::get('movements/category-suggestion', [MovementController::class, 'suggestCategory']);
    Route::apiResource('movements', MovementController::class);
    Route::post('transfers', [TransferController::class, 'store']);
    Route::match(['put', 'patch'], 'transfers/{transfer}', [TransferController::class, 'update']);
    Route::delete('transfers/{transfer}', [TransferController::class, 'destroy']);

    Route::get('reports/balance', [ReportController::class, 'balance']);

    Route::apiResource('budget-periods', BudgetPeriodController::class)->parameters(['budget-periods' => 'budgetPeriod']);
    Route::post('budget-periods/{budgetPeriod}/duplicate', [BudgetPeriodController::class, 'duplicate']);
    Route::post('budget-periods/{budgetPeriod}/items', [BudgetItemController::class, 'store']);
    Route::match(['put', 'patch'], 'budget-items/{budgetItem}', [BudgetItemController::class, 'update']);
    Route::delete('budget-items/{budgetItem}', [BudgetItemController::class, 'destroy']);
    Route::post('budget-items/{budgetItem}/pay', [BudgetItemController::class, 'pay']);
    Route::delete('budget-items/{budgetItem}/pay', [BudgetItemController::class, 'unpay']);

});
