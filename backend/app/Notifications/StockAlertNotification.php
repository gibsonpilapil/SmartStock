<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\Expo\ExpoChannel;
use NotificationChannels\Expo\ExpoMessage;
use NotificationChannels\Expo\ExpoBaseMessage;

class StockAlertNotification extends Notification
{
    use Queueable;

    public static string $title    = 'Stock Alert';
    public string $body;

    /**
     * @param string $body   Human-readable alert (e.g. "Flour is low (5 remaining)")
     */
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
                'type'       => 'stock_alert',
                'created_at' => now()->toISOString(),
            ]);
    }
}
