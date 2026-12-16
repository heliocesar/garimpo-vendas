<?php

namespace App\Console\Commands;

use App\Services\BrazilGeoService;
use Illuminate\Console\Command;

class SyncIbgeCitiesCommand extends Command
{
    protected $signature = 'geo:sync-ibge';

    protected $description = 'Importa os 27 estados e 5.570 municípios brasileiros a partir da API oficial do IBGE';

    public function handle(BrazilGeoService $geo): int
    {
        $this->info('Sincronizando malha IBGE...');

        $result = $geo->syncFromIbge();

        $this->info("Estados: {$result['states']}");
        $this->info("Municípios: {$result['cities']}");
        $this->info("Populações atualizadas: {$result['populations']}");

        return self::SUCCESS;
    }
}
