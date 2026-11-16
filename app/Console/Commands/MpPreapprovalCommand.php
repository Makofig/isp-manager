<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\MercadoPago\MercadoPagoException;
use App\Services\MercadoPago\MercadoPagoGateway;
use App\Services\Payments\MpPricingService;
use Illuminate\Console\Command;

class MpPreapprovalCommand extends Command
{
    protected $signature = 'mp:preapproval {--client-id=}';

    protected $description = 'Register a client for automatic debit via Mercado Pago preapproval';

    public function __construct(
        private readonly MercadoPagoGateway $gateway,
        private readonly MpPricingService $pricing,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $clientId = (int) $this->option('client-id');

        if ($clientId <= 0) {
            $this->error('Opción --client-id es requerida.');

            return Command::FAILURE;
        }

        $client = Client::find($clientId);

        if (! $client) {
            $this->error("Cliente #{$clientId} no encontrado.");

            return Command::FAILURE;
        }

        // Safety: client must have at least one approved payment before preapproval
        $approvedCount = $client->pagos()->where('estado', 1)->count();

        if ($approvedCount === 0) {
            $this->error('El cliente necesita al menos un pago aprobado previo para activar débito automático.');

            return Command::FAILURE;
        }

        // Get the client's plan cost
        $contract = $client->contract;

        if (! $contract) {
            $this->error('El cliente no tiene un plan asociado.');

            return Command::FAILURE;
        }

        $cost = (float) $contract->costo;
        $planName = $contract->nombre;

        if ($cost <= 0) {
            $this->error('El plan del cliente tiene costo inválido.');

            return Command::FAILURE;
        }

        // Calculate the MP gross amount
        $grossAmount = $this->pricing->grossFor($cost);

        // Create the preapproval
        try {
            $preapprovalId = $this->gateway->createPreapproval(
                $client,
                $grossAmount,
                "Suscripción mensual - {$planName}",
            );
        } catch (MercadoPagoException $e) {
            $this->error("Error al crear preapproval: {$e->getMessage()}");

            return Command::FAILURE;
        }

        // Save the preapproval ID
        $client->mp_preapproval_id = $preapprovalId;
        $client->save();

        $this->info("Débito automático activado para {$client->nombre} {$client->apellido}.");
        $this->info("Preapproval ID: {$preapprovalId}");

        return Command::SUCCESS;
    }
}
