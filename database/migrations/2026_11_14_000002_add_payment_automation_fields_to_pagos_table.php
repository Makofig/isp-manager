<?php

use App\Services\Payments\DueDateCalculator;
use App\Services\Payments\MpPricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->date('fecha_vencimiento')->nullable()->after('fecha_pago');
            $table->string('estado_cobro', 20)->default('pendiente')->after('estado');
            $table->string('canal_cobro', 20)->nullable()->after('estado_cobro');
            $table->decimal('recargo_mp', 12, 2)->default(0)->after('abonado');
            $table->decimal('monto_mp', 12, 2)->nullable()->after('recargo_mp');
            $table->decimal('monto_cobrado_mp', 12, 2)->nullable()->after('monto_mp');
            $table->decimal('comision_mp', 12, 2)->nullable()->after('monto_cobrado_mp');
            $table->string('token', 64)->nullable()->unique();
            $table->string('mp_preference_id', 64)->nullable()->unique();
            $table->string('mp_payment_id', 64)->nullable()->unique();
            $table->timestamp('pagado_en')->nullable();
            $table->json('mp_metadata')->nullable();
        });

        $this->backfillPaymentState();
        $this->backfillDueDates();
        $this->backfillTokens();
        $this->removeDuplicateUnpaidPayments();

        Schema::table('pagos', function (Blueprint $table) {
            $table->unique(['id_cliente', 'id_cuota'], 'pagos_cliente_cuota_unique');
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->dropColumn('num_cuotas');
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->integer('num_cuotas')->default(1);
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->dropUnique('pagos_cliente_cuota_unique');
            $table->dropUnique(['token']);
            $table->dropUnique(['mp_preference_id']);
            $table->dropUnique(['mp_payment_id']);
            $table->dropColumn([
                'fecha_vencimiento',
                'estado_cobro',
                'canal_cobro',
                'recargo_mp',
                'monto_mp',
                'monto_cobrado_mp',
                'comision_mp',
                'token',
                'mp_preference_id',
                'mp_payment_id',
                'pagado_en',
                'mp_metadata',
            ]);
        });
    }

    /**
     * Derive the collection state from the legacy boolean flag.
     */
    private function backfillPaymentState(): void
    {
        $pricing = app(MpPricingService::class);

        DB::table('pagos')->orderBy('id')->chunkById(500, function ($payments) use ($pricing) {
            foreach ($payments as $payment) {
                $base = (float) $payment->costo;
                $paid = (bool) $payment->estado;

                DB::table('pagos')->where('id', $payment->id)->update([
                    'estado_cobro' => $paid ? 'pagado' : 'pendiente',
                    'canal_cobro' => $paid ? 'presencial' : null,
                    'monto_mp' => $paid ? $base : $pricing->grossFor($base),
                    'recargo_mp' => $paid ? 0 : $pricing->surchargeFor($base),
                    'pagado_en' => $paid ? $payment->fecha_pago : null,
                ]);
            }
        });
    }

    private function backfillDueDates(): void
    {
        $calculator = app(DueDateCalculator::class);

        $rows = DB::table('pagos')
            ->join('cuotas', 'cuotas.id', '=', 'pagos.id_cuota')
            ->whereNull('pagos.fecha_vencimiento')
            ->select('pagos.id', 'cuotas.numero', 'cuotas.year')
            ->get();

        foreach ($rows as $row) {
            if (! $row->numero || ! $row->year) {
                continue;
            }

            DB::table('pagos')->where('id', $row->id)->update([
                'fecha_vencimiento' => $calculator->forMonth((int) $row->year, (int) $row->numero)->toDateString(),
            ]);
        }
    }

    private function backfillTokens(): void
    {
        DB::table('pagos')->whereNull('token')->orderBy('id')->chunkById(500, function ($payments) {
            foreach ($payments as $payment) {
                DB::table('pagos')->where('id', $payment->id)->update([
                    'token' => Str::random(48),
                ]);
            }
        });
    }

    /**
     * The job could be re-run before the unique constraint existed, creating
     * duplicate rows. Unpaid duplicates are safe to remove; two paid rows for
     * the same client and quota are a financial incident and abort the migration.
     */
    private function removeDuplicateUnpaidPayments(): void
    {
        $groups = DB::table('pagos')
            ->select('id_cliente', 'id_cuota')
            ->groupBy('id_cliente', 'id_cuota')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $rows = DB::table('pagos')
                ->where('id_cliente', $group->id_cliente)
                ->where('id_cuota', $group->id_cuota)
                ->orderByDesc('estado')
                ->orderByDesc('abonado')
                ->orderBy('id')
                ->get();

            $withMoney = $rows->filter(
                fn ($row) => (bool) $row->estado || (float) $row->abonado > 0
            );

            if ($withMoney->count() > 1) {
                throw new RuntimeException(
                    "Duplicate paid payments found for client {$group->id_cliente} "
                    . "and quota {$group->id_cuota}. Resolve them manually before migrating."
                );
            }

            $keepId = (int) $rows->first()->id;

            $removeIds = $rows
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->reject(fn ($id) => $id === $keepId)
                ->values()
                ->all();

            if ($removeIds !== []) {
                DB::table('pagos')->whereIn('id', $removeIds)->delete();
            }
        }
    }
};
