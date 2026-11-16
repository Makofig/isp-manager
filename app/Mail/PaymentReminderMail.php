<?php

namespace App\Mail;

use App\Models\Payments;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Payments $payment,
        public string $reminderType,
    ) {}

    public function envelope(): Envelope
    {
        $subjects = [
            'due' => 'Tu pago está por vencer',
            'over3' => 'Pago vencido - 3 días',
            'over7' => 'Pago vencido - 7 días',
        ];

        return new Envelope(
            subject: $subjects[$this->reminderType] ?? 'Recordatorio de pago',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.payment-reminder',
            with: [
                'payment' => $this->payment,
                'reminderType' => $this->reminderType,
                'client' => $this->payment->clients,
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
