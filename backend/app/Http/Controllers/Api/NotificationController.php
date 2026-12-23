<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    // GET /api/notifications?unread_only=1
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $query = AppNotification::where('user_id', $userId)->latest();

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        return response()->json([
            'data' => $query->take(50)->get(),
            'unread_count' => AppNotification::where('user_id', $userId)->whereNull('read_at')->count(),
        ]);
    }

    // PUT /api/notifications/{notification}/read
    public function markAsRead(Request $request, AppNotification $notification): JsonResponse
    {
        if ($notification->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $notification->update([
            'read_at' => $request->boolean('unread') ? null : now(),
        ]);

        return response()->json(['data' => $notification]);
    }

    // POST /api/notifications/read-all
    public function markAllAsRead(Request $request): JsonResponse
    {
        AppNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    // DELETE /api/notifications/{notification}
    public function destroy(Request $request, AppNotification $notification): JsonResponse
    {
        if ($notification->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $notification->delete();

        return response()->json(['message' => 'Notification deleted.']);
    }
}