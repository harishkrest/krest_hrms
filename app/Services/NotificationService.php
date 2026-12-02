<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;

/**
 * In-app notifications. Plug FCM / APNs / SMS / WhatsApp senders into
 * send() - each user_devices row carries the push token from the apps.
 */
class NotificationService
{
    public function send(?User $user, string $title, ?string $body = null, ?string $type = null, array $data = []): void
    {
        if (! $user) return;

        AppNotification::create([
            'user_id' => $user->id, 'title' => $title, 'body' => $body, 'type' => $type, 'data' => $data,
        ]);

        // TODO: push via FCM HTTP v1 using $user->devices()->whereNotNull('push_token')->pluck('push_token')
    }

    public function sendToRole(string $role, string $title, ?string $body = null, ?string $type = null, array $data = []): void
    {
        User::where('role', $role)->where('is_active', true)->each(
            fn (User $u) => $this->send($u, $title, $body, $type, $data)
        );
    }
}
