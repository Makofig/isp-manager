<?php

use App\Services\Payments\MpPricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan', function (Blueprint $table) {
            $table->decimal('costo_mp', 12, 2)->nullable()->after('costo');
        });

        $pricing = app(MpPricingService::class);

        DB::table('plan')->orderBy('id')->chunkById(200, function ($plans) use ($pricing) {
            foreach ($plans as $plan) {
                DB::table('plan')
                    ->where('id', $plan->id)
                    ->update(['costo_mp' => $pricing->grossFor((float) $plan->costo)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan', function (Blueprint $table) {
            $table->dropColumn('costo_mp');
        });
    }
};
