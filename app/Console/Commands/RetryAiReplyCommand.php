<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\AiSalesAgentService;
use Illuminate\Console\Command;

class RetryAiReplyCommand extends Command
{
    protected $signature = 'leads:ai-reply {lead : ID do lead}';

    protected $description = 'Enfileira uma resposta da IA com base na última mensagem inbound do lead';

    public function handle(AiSalesAgentService $agent): int
    {
        $lead = Lead::query()->find($this->argument('lead'));

        if (! $lead) {
            $this->error('Lead não encontrado.');

            return self::FAILURE;
        }

        if (! $agent->queueReply($lead)) {
            $this->error('Não foi possível enfileirar. Confira chave OpenAI, IA pausada e se o lead já respondeu.');

            return self::FAILURE;
        }

        $this->info('Resposta da IA enfileirada para o lead #'.$lead->id.' ('.$lead->business_name.').');

        return self::SUCCESS;
    }
}
