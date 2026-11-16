<?php

namespace App\Console\Commands;

use App\Models\PaymentRecordatorio;
use App\Models\Payments;
use App\Notifications\PaymentReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;

class SendPaymentReminders extends Command
{
    protected $signature = 'payments:send-reminders';

    protected $description = 'Send email reminders to clients for upcoming and overdue payments';

    public function handle(): int
    {
        $dueDay = Config::get('payments.due_day');
        $today = now()->toDateString();
        $over3 = now()->subDays(3)->toDateString();
        $over7 = now()->subDays(7)->toDateString();

        $counts = ['due' => 0, 'over3' => 0, 'over7' => 0];

        // Due reminders: payments where fecha_vencimiento = today
        $this->sendRemindersFor(
            type: 'due',
            date: $today,
            counts: $counts,
        );

        // Over-3 reminders: payments where fecha_vencimiento was 3 days ago
        $this->sendRemindersFor(
            type: 'over3',
            date: $over3,
            counts: $counts,
        );

        // Over-7 reminders: payments where fecha_vencimiento was 7 days ago
        $this->sendRemindersFor(
            type: 'over7',
            date: $over7,
            counts: $counts,
        );

        $this->info("Recordatorios enviados: due={$counts['due']}, over3={$counts['over3']}, over7={$counts['over7']}");

        return Command::SUCCESS;
    }

    /**
     * Find unpaid payments for a given date that haven't been reminded yet,
     * create the recordatorio row, and dispatch the notification.
     */
    private function sendRemindersFor(string $type, string $date, array &$counts): void
    {
        $payments = Payments::where('estado', 0)
            ->whereDate('fecha_vencimiento', $date)
            ->whereDoesntHave('recordatorios', function ($query) use ($type) {
                $query->where('reminder_type', $type);
            })
            ->with(['clients', 'cuota'])
            ->get();

        foreach ($payments as $payment) {
            try {
                PaymentRecordatorio::create([
                    'id_pago' => $payment->id,
                    'reminder_type' => $type,
                    'sent_at' => now(),
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Unique constraint collision — another process already sent this reminder
                continue;
            }

            if ($payment->clients?->email) {
                $notifiable = new AnonymousNotifiable;
                $notifiable->route('mail', $payment->clients->email);

                Notification::send(
                    $notifiable,
                    new PaymentReminderNotification($payment, $type),
                );
            }

            $counts[$type]++;
        }
    }
}
