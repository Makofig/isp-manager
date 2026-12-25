<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_recordatorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pago')->constrained('pagos')->cascadeOnDelete();
            $table->string('reminder_type', 10);
            $table->timestamp('sent_at')->nullable();

            $table->unique(['id_pago', 'reminder_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_recordatorios');
    }
};
