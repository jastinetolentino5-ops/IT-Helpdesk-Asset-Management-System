<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;

class NotificationService
{
    public function notifyUser(
        int $userId,
        string $type,
        string $title,
        string $message,
        ?string $link = null,
        string $severity = 'info'
    ): AppNotification {
        return AppNotification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'severity' => $severity,
        ]);
    }

    /**
     * Notify all active IT staff (admins & technicians), optionally skipping the actor.
     */
    public function notifyItStaff(
        string $type,
        string $title,
        string $message,
        ?string $link = null,
        string $severity = 'info',
        ?int $excludeUserId = null
    ): void {
        $staffIds = User::whereIn('role', ['admin', 'technician'])
            ->where('is_active', true)
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->pluck('id');

        foreach ($staffIds as $id) {
            $this->notifyUser($id, $type, $title, $message, $link, $severity);
        }
    }
}