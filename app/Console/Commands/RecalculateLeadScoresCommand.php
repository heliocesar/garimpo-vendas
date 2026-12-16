<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\LeadScoringService;
use Illuminate\Console\Command;

class RecalculateLeadScoresCommand extends Command
{
    protected $signature = 'leads:recalculate-scores';

    protected $description = 'Recalcula opportunity_type e priority_score dos leads já salvos';

    public function handle(LeadScoringService $scoring): int
    {
        $updated = 0;

        Lead::query()->orderBy('id')->chunkById(200, function ($leads) use ($scoring, &$updated) {
            foreach ($leads as $lead) {
                $scoring->refresh($lead);
                $lead->save();
                $updated++;
            }
        });

        $this->info("Pontuação atualizada em {$updated} leads.");

        return self::SUCCESS;
    }
}
