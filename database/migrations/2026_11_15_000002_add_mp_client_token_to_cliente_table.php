<?php

use App\Models\Client;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente', function (Blueprint $table) {
            $table->string('mp_client_token', 64)->nullable()->unique()->after('is_banned');
        });

        // Backfill tokens for clients that don't have one
        Client::whereNull('mp_client_token')->cursor()
            ->each(fn ($client) => $client->update(['mp_client_token' => Str::random(40)]));
    }

    public function down(): void
    {
        Schema::table('cliente', function (Blueprint $table) {
            $table->dropUnique(['mp_client_token']);
            $table->dropColumn('mp_client_token');
        });
    }
};
