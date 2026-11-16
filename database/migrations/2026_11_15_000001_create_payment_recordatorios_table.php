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
            $table->unsignedInteger('id_pago');
            $table->string('reminder_type', 10);
            $table->timestamp('sent_at')->nullable();

            $table->unique(['id_pago', 'reminder_type']);

            $table->foreign('id_pago')
                ->references('id')->on('pagos')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_recordatorios');
    }
};
