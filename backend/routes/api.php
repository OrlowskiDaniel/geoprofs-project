<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\ManagerLeaveRequestController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\ExportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [UserController::class, 'me']);
    Route::get('/leave-types', [LeaveTypeController::class, 'index']);
    Route::get('/leave-balance/me', [LeaveBalanceController::class, 'me']);

    Route::get('/manager/leave-requests', [ManagerLeaveRequestController::class, 'index']);
    Route::get('/manager/notifications', [NotificationController::class, 'managerNotifications']);
    Route::get('/manager/planning', [PlanningController::class, 'index']);
    Route::get('/manager/export', [ExportController::class, 'export']);

    Route::get('/leave-requests', [LeaveRequestController::class, 'index']);
    Route::get('/leave-requests/{id}', [LeaveRequestController::class, 'show']);
    Route::post('/leave-requests', [LeaveRequestController::class, 'store']);
    Route::put('/leave-requests/{id}', [LeaveRequestController::class, 'update']);
    Route::delete('/leave-requests/{id}', [LeaveRequestController::class, 'destroy']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::put('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
});

Route::post('/login', [AuthController::class, 'login']);

Route::get('/profile/{id}', [UserController::class, 'show']);

Route::middleware('auth:sanctum')->post(
    '/logout',
    [AuthController::class, 'logout']
);

Route::middleware('auth:sanctum')->post(
    '/AcceptMultipleLeaveRequest',
    [LeaveRequestController::class, 'AcceptMultipleLeaveRequest']
);

Route::middleware('auth:sanctum')->post(
    '/change-password',
    [AuthController::class, 'changePassword']
);

Route::get('/departmentLeaves', [LeaveRequestController::class, 'acceptedLeaveRequest']);

Route::middleware('auth:sanctum')->post(
    '/create-user',
    [AdminController::class, 'CreateUser']
);

Route::middleware('auth:sanctum')->post(
    '/create-department',
    [AdminController::class, 'CreateDepartment']
);