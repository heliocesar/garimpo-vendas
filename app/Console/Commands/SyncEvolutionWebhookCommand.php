<?php

namespace App\Console\Commands;

use App\Models\WhatsappInstance;
use App\Services\EvolutionApiService;
use Illuminate\Console\Command;

class SyncEvolutionWebhookCommand extends Command
{
    protected $signature = 'evolution:sync-webhook';

    protected $description = 'Registra o webhook de mensagens inbound na Evolution para a IA responder no WhatsApp';

    public function handle(EvolutionApiService $evolution): int
    {
        $instances = WhatsappInstance::query()->get();

        if ($instances->isEmpty()) {
            $this->warn('Nenhum chip cadastrado.');

            return self::SUCCESS;
        }

        foreach ($instances as $instance) {
            try {
                $evolution->setInstanceWebhook($instance->instance_key);
                $this->info('Webhook ok: '.$instance->instance_key);
            } catch (\Throwable $e) {
                $this->error($instance->instance_key.': '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
