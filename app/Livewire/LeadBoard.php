<?php

namespace App\Livewire;

use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\SenderType;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\State;
use App\Services\AiSalesAgentService;
use App\Services\SettingService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Leads')]
class LeadBoard extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $uf = '';

    #[Url]
    public string $q = '';

    #[Url]
    public ?int $campaign_id = null;

    public ?int $openLeadId = null;

    public string $humanMessage = '';

    #[Url]
    public string $view = 'kanban';

    #[Url]
    public string $sort = 'recent';

    public function updatingQ(): void
    {
        $this->resetPage();
    }

    public function openChat(int $id): void
    {
        $this->openLeadId = $id;
        $this->humanMessage = '';
    }

    public function closeChat(): void
    {
        $this->openLeadId = null;
    }

    public function toggleAi(int $id): void
    {
        $lead = Lead::query()->findOrFail($id);
        $lead->ai_paused = ! $lead->ai_paused;
        $lead->save();
    }

    public function markWon(int $id): void
    {
        $lead = Lead::query()->findOrFail($id);
        $lead->status = LeadStatus::Won;
        $lead->ai_paused = true;
        $lead->save();
    }

    public function markLost(int $id): void
    {
        $lead = Lead::query()->findOrFail($id);
        $lead->status = LeadStatus::Lost;
        $lead->ai_paused = true;
        $lead->save();
    }

    public function sendHuman(AiSalesAgentService $agent): void
    {
        $this->validate(['humanMessage' => 'required|string|max:2000']);
        $lead = Lead::query()->with('whatsappInstance')->findOrFail($this->openLeadId);
        $instance = $lead->whatsappInstance;
        if (! $instance) {
            session()->flash('error', 'Lead sem chip associado.');

            return;
        }

        $agent->sendAgentMessage($lead, $instance, $this->humanMessage, SenderType::HumanAgent);
        $this->humanMessage = '';
    }

    public function requestAiReply(int $id, AiSalesAgentService $agent, SettingService $settings): void
    {
        if (! $settings->hasChatProvider()) {
            session()->flash('error', 'Configure a OpenAI ou o fallback gratuito em Configurações para a IA conversar.');

            return;
        }

        $lead = Lead::query()->findOrFail($id);

        if ($lead->ai_paused) {
            session()->flash('error', 'A IA está pausada neste lead. Retome antes de pedir a resposta.');

            return;
        }

        if (! $agent->queueReply($lead)) {
            session()->flash('error', 'Este lead ainda não tem resposta inbound para a IA continuar.');

            return;
        }

        session()->flash('status', 'Resposta da IA enfileirada. Em alguns segundos ela deve aparecer no chat e no WhatsApp.');
    }

    public function render()
    {
        $query = Lead::query()
            ->with(['city.state', 'campaign'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->campaign_id, fn ($q) => $q->where('campaign_id', $this->campaign_id))
            ->when($this->uf !== '', fn ($q) => $q->whereHas('city.state', fn ($s) => $s->where('uf', $this->uf)))
            ->when($this->q !== '', function ($q) {
                $term = '%'.$this->q.'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('business_name', 'like', $term)
                        ->orWhere('phone_e164', 'like', $term)
                        ->orWhere('neighborhood', 'like', $term);
                });
            });

        $columns = [
            LeadStatus::InConversation,
            LeadStatus::QualifiedHandoff,
            LeadStatus::Contacted,
            LeadStatus::WhatsappValid,
            LeadStatus::Won,
        ];

        $kanban = [];
        $kanbanTotals = [];
        foreach ($columns as $column) {
            $kanbanQuery = (clone $query)->where('status', $column);
            $kanbanTotals[$column->value] = (clone $kanbanQuery)->count();
            if ($column === LeadStatus::InConversation) {
                $kanban[$column->value] = $kanbanQuery->orderByLastLeadReply()->limit(18)->get();

                continue;
            }

            $kanban[$column->value] = $this->sort === 'score'
                ? $kanbanQuery->orderByDesc('priority_score')->orderBy('id')->limit(18)->get()
                : $kanbanQuery->latest('last_interaction_at')->limit(18)->get();
        }

        $openLead = $this->openLeadId
            ? Lead::query()->with(['city.state', 'campaign', 'messages'])->find($this->openLeadId)
            : null;

        return view('livewire.leads', [
            'leads' => $this->sort === 'score'
                ? (clone $query)->orderByDesc('priority_score')->orderBy('id')->paginate(30)
                : (clone $query)->latest('last_interaction_at')->paginate(30),
            'kanban' => $kanban,
            'kanbanTotals' => $kanbanTotals,
            'columns' => $columns,
            'campaigns' => Campaign::query()->orderBy('name')->get(),
            'states' => State::query()->orderBy('uf')->get(),
            'openLead' => $openLead,
            'inbound' => MessageDirection::Inbound,
            'aiConfigured' => app(SettingService::class)->hasChatProvider(),
        ]);
    }
}
