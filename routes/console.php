<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('quotas:generate', function () {
    $this->call('app:generate-monthly-quotas');
})->describe('Generate monthly quotas for clients');

// Scheduler: run on 1st of each month at 00:05 (application timezone)
Schedule::command('app:generate-monthly-quotas')->monthlyOn(1, '00:05');

// Scheduler: flag unpaid payments as overdue right after midnight
Schedule::command('payments:mark-overdue')->dailyAt('00:10');

// Scheduler: notify admins about payments overdue by 30+ days
Schedule::command('payments:remind-overdue --days=30')->dailyAt('08:00');

// Scheduler: reconcile Mercado Pago payments stuck in "en_proceso" state
Schedule::command('mp:sync --days=1')->everyFifteenMinutes();

// Scheduler: auto-suspend clients with overdue payments beyond configured threshold
Schedule::command('clients:auto-suspend')->dailyAt('00:15');

// Scheduler: auto-reactivate clients whose overdue payments are resolved
Schedule::command('clients:auto-reactivate')->dailyAt('06:00');

// Scheduler: send client email reminders for due and overdue payments
Schedule::command('payments:send-reminders')->dailyAt('09:00');
