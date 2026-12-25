<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\Expo\ExpoChannel;
use NotificationChannels\Expo\ExpoMessage;
use NotificationChannels\Expo\ExpoBaseMessage;

class ExpiryAlertNotification extends Notification
{
    use Queueable;

    public static string $title = 'Expiry Alert';
    public string $body;

    public function __construct(string $body)
    {
        $this->body = $body;
    }

    public function via($notifiable): array
    {
        return [ExpoChannel::class];
    }

    public function toExpo($notifiable): ExpoBaseMessage
    {
        return ExpoMessage::create()
            ->title(self::$title)
            ->body($this->body)
            ->data([
                'type'       => 'expiry_alert',
                'created_at' => now()->toISOString(),
            ]);
    }
}
