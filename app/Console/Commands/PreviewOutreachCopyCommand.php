<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\OutreachCopyGeneratorService;
use Illuminate\Console\Command;

class PreviewOutreachCopyCommand extends Command
{
    protected $signature = 'outreach:preview {--count=5 : Quantidade de mensagens}';

    protected $description = 'Gera prévias da abordagem fria com leads reais, sem usar o nome do Google Maps';

    public function handle(OutreachCopyGeneratorService $copy): int
    {
        $count = max(1, (int) $this->option('count'));

        $leads = Lead::query()
            ->with(['city.state', 'campaign'])
            ->whereNotNull('city_id')
            ->latest('id')
            ->limit($count)
            ->get();

        if ($leads->isEmpty()) {
            $this->warn('Nenhum lead no banco para prévia.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($leads as $index => $lead) {
            cache()->forget('garimpo:copy:used:'.now()->toDateString());
            $text = $copy->generate($lead);
            $mapsName = (string) $lead->business_name;
            $leaked = $mapsName !== '' && str_contains($text, $mapsName);

            $this->newLine();
            $this->line('--- '.($index + 1).' · Maps (interno): '.$mapsName.' · '.$lead->city?->name.' / '.$lead->campaign?->niche.' ---');
            $this->info($text);

            if ($leaked) {
                $failed++;
                $this->error('FALHA: o business_name do Google Maps vazou na mensagem.');
            }
        }

        $this->newLine();
        if ($failed > 0) {
            $this->error("Prévia com {$failed} vazamento(s) de nome.");

            return self::FAILURE;
        }

        $this->info('OK: nenhuma mensagem usou o nome sujo do Google Maps.');

        return self::SUCCESS;
    }
}
