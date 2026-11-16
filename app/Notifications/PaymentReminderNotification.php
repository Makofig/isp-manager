<?php

namespace App\Notifications;

use App\Mail\PaymentReminderMail;
use App\Models\Payments;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;

class PaymentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Payments $payment,
        public string $reminderType,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): Mailable
    {
        return (new PaymentReminderMail($this->payment, $this->reminderType))
            ->to($this->payment->clients->email);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'client_id' => $this->payment->id_cliente,
            'payment_id' => $this->payment->id,
            'reminder_type' => $this->reminderType,
            'amount' => $this->payment->costo,
        ];
    }
}
