<?php

namespace App\Console\Commands;

use App\Services\WhatsappPoolService;
use Illuminate\Console\Command;

class ResetDailyQuotasCommand extends Command
{
    protected $signature = 'outreach:reset-daily-quotas';

    protected $description = 'Zera cold_sent_today/total_sent_today e avança warmup_day';

    public function handle(WhatsappPoolService $pool): int
    {
        $updated = $pool->resetDailyCounters();
        $this->info("Cotas diárias resetadas em {$updated} instância(s).");

        return self::SUCCESS;
    }
}
