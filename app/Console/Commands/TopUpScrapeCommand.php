<?php

namespace App\Console\Commands;

use App\Services\LeadTopUpService;
use Illuminate\Console\Command;

class TopUpScrapeCommand extends Command
{
    protected $signature = 'leads:top-up-scrape {--campaign= : ID da campanha (opcional)}';

    protected $description = 'Reabastece a fila de leads só se o estoque do dia estiver baixo, respeitando o teto diário do Serper e o escopo da campanha';

    public function handle(LeadTopUpService $topUp): int
    {
        $campaignId = $this->option('campaign');
        $result = $topUp->topUp($campaignId !== null ? (int) $campaignId : null);

        $this->info($result['reason'] !== '' ? $result['reason'] : 'Garimpo avaliado.');
        $this->line('Estoque: '.$result['ready'].'/'.$result['target'].' · Serper restante hoje: '.$result['remaining_searches'].' · Cidades na fila: '.$result['dispatched'].' · Fora do escopo removidas: '.$result['pruned']);

        return self::SUCCESS;
    }
}
