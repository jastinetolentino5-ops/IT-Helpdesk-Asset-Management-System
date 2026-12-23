<?php

use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SlaPolicyController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/profile/password', [AuthController::class, 'updatePassword']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::put('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    // SLA Policies
    Route::get('/sla-policies', [SlaPolicyController::class, 'index']);
    Route::put('/sla-policies/{slaPolicy}', [SlaPolicyController::class, 'update']);
    Route::post('/sla-policies/evaluate', [SlaPolicyController::class, 'evaluate']);

    Route::get('/dashboard', [DashboardController::class, 'stats']);

    Route::apiResource('users', UserController::class)->except(['show']);
    Route::apiResource('assets', AssetController::class);
    Route::apiResource('tickets', TicketController::class);
    Route::post('/tickets/{ticket}/comments', [TicketController::class, 'addComment']);
        Route::post('/tickets/{ticket}/resolve', [TicketController::class, 'resolve']);
    Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen']);
    Route::post('/tickets/{ticket}/escalate', [TicketController::class, 'escalate']);
    Route::post('/tickets/{ticket}/attachments', [TicketController::class, 'uploadAttachment']);
    Route::get('/tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'downloadAttachment']);
    Route::delete('/tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'deleteAttachment']);
});