<?php

namespace App\Notifications;

use App\Models\Sale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\Expo\ExpoChannel;
use NotificationChannels\Expo\ExpoMessage;
use NotificationChannels\Expo\ExpoBaseMessage;

class MemberPurchaseNotification extends Notification
{
    use Queueable;

    public static string $title = 'Store Purchase Successful';
    public Sale $sale;
    public int $pointsEarned;

    public function __construct(Sale $sale, int $pointsEarned = 0)
    {
        $this->sale = $sale;
        $this->pointsEarned = $pointsEarned;
    }

    public function via($notifiable): array
    {
        return [ExpoChannel::class];
    }

    public function toExpo($notifiable): ExpoBaseMessage
    {
        $body = "Purchase #{$this->sale->invoice_no} completed for ₱" . number_format($this->sale->total_amount, 2) . ".";
        if ($this->pointsEarned > 0) {
            $body .= " You earned +{$this->pointsEarned} loyalty points!";
        }

        return ExpoMessage::create()
            ->title(self::$title)
            ->body($body)
            ->data([
                'type' => 'member_purchase',
                'sale_id' => $this->sale->id,
                'invoice_no' => $this->sale->invoice_no,
                'total_amount' => $this->sale->total_amount,
                'points_earned' => $this->pointsEarned,
                'created_at' => now()->toISOString(),
            ]);
    }
}
