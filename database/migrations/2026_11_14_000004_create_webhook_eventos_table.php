<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('proveedor', 30)->default('mercadopago');
            $table->string('topic', 40);
            $table->string('resource_id', 64);
            $table->json('payload');
            $table->string('estado', 20)->default('recibido');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['proveedor', 'topic', 'resource_id'], 'webhook_eventos_unique_event');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_eventos');
    }
};
