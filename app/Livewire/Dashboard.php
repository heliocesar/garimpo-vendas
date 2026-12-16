<?php

namespace App\Livewire;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use App\Services\LeadTopUpService;
use App\Services\ScrapeBudgetService;
use App\Services\WhatsappGuardService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Painel')]
class Dashboard extends Component
{
    public function togglePause(WhatsappGuardService $guard): void
    {
        $guard->pauseGlobal(! $guard->isGlobalPaused());
    }

    public function render(WhatsappGuardService $guard, LeadTopUpService $topUp, ScrapeBudgetService $budget)
    {
        $instance = WhatsappInstance::query()->orderBy('id')->first();
        $now = $guard->now();
        $nextIn = $instance ? $guard->secondsUntilNextSlot($instance) : 0;

        $scraped = Lead::query()->count();
        $contacted = Lead::query()->whereIn('status', [
            LeadStatus::Contacted,
            LeadStatus::InConversation,
            LeadStatus::QualifiedHandoff,
            LeadStatus::Won,
            LeadStatus::Lost,
        ])->count();
        $replied = Lead::query()->whereIn('status', [
            LeadStatus::InConversation,
            LeadStatus::QualifiedHandoff,
            LeadStatus::Won,
        ])->count();
        $handoff = Lead::query()->where('status', LeadStatus::QualifiedHandoff)->count();
        $valid = Lead::query()->where('status', LeadStatus::WhatsappValid)->count();

        $responseRate = $contacted > 0 ? round(($replied / $contacted) * 100, 1) : 0.0;

        $funnel = [
            'Garimpados' => $scraped,
            'WhatsApp válido' => $valid,
            'Contactados' => Lead::query()->where('status', LeadStatus::Contacted)->count(),
            'Em conversa' => Lead::query()->where('status', LeadStatus::InConversation)->count(),
            'Fechamento' => $handoff,
            'Ganhos' => Lead::query()->where('status', LeadStatus::Won)->count(),
        ];

        $recent = Lead::query()
            ->with(['city.state', 'campaign'])
            ->whereNotNull('last_interaction_at')
            ->latest('last_interaction_at')
            ->limit(8)
            ->get();

        return view('livewire.dashboard', [
            'paused' => $guard->isGlobalPaused(),
            'inWindow' => $guard->isWithinBusinessHours($now),
            'now' => $now,
            'instance' => $instance,
            'nextIn' => $nextIn,
            'scraped' => $scraped,
            'responseRate' => $responseRate,
            'handoff' => $handoff,
            'funnel' => $funnel,
            'recent' => $recent,
            'leadStock' => $topUp->readyLeadCount(),
            'leadStockTarget' => $topUp->stockTarget(),
            'serperUsed' => $budget->searchesUsedToday(),
            'serperLimit' => $budget->dailySearchLimit(),
        ]);
    }
}
