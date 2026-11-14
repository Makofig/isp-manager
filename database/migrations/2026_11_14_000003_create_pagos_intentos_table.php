<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_intentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pago')->constrained('pagos')->cascadeOnDelete();
            $table->string('mp_payment_id', 64)->unique();
            $table->string('mp_status', 30);
            $table->string('mp_status_detail', 60)->nullable();
            $table->string('mp_payment_method', 50)->nullable();
            $table->string('mp_payment_type', 30)->nullable();
            $table->decimal('monto', 12, 2);
            $table->string('moneda', 3)->default('ARS');
            $table->timestamp('mp_created_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['id_pago', 'mp_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_intentos');
    }
};
