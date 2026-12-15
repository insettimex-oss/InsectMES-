<?php

namespace App\Console\Commands;

use App\Services\MercadoLibreIntegrationService;
use Illuminate\Console\Command;

class MesProcessMercadoLibreCommand extends Command
{
    protected $signature = 'mes:mercadolibre-process {--limit=50}';
    protected $description = 'Procesa notificaciones de Mercado Libre y reconcilia Alegra';

    public function handle(MercadoLibreIntegrationService $service): int
    {
        $summary = $service->processPendingWebhooks(max(1, min(200, (int) $this->option('limit'))));
        $this->info("Procesadas: {$summary['processed']}; fallidas: {$summary['failed']}.");

        return self::SUCCESS;
    }
}
