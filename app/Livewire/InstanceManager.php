<?php

namespace App\Livewire;

use App\Enums\InstanceStatus;
use App\Models\WhatsappInstance;
use App\Services\EvolutionApiService;
use App\Services\EvolutionAuthException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Chips WhatsApp')]
class InstanceManager extends Component
{
    public ?int $editingId = null;

    public int $daily_cold_limit = 20;

    public int $min_minutes = 10;

    public int $max_minutes = 15;

    public bool $is_warming_up = false;

    public ?string $qrcode = null;

    public ?int $qrFor = null;

    public string $newName = '';

    public string $newKey = '';

    public function edit(int $id): void
    {
        $instance = WhatsappInstance::query()->findOrFail($id);
        $this->editingId = $id;
        $this->daily_cold_limit = (int) $instance->daily_cold_limit;
        $this->min_minutes = (int) round($instance->min_delay_seconds / 60);
        $this->max_minutes = (int) round($instance->max_delay_seconds / 60);
        $this->is_warming_up = (bool) $instance->is_warming_up;
    }

    public function save(): void
    {
        $this->validate([
            'daily_cold_limit' => 'required|integer|min:1|max:50',
            'min_minutes' => 'required|integer|min:1|max:60',
            'max_minutes' => 'required|integer|gte:min_minutes|max:90',
        ]);

        $instance = WhatsappInstance::query()->findOrFail($this->editingId);
        $instance->daily_cold_limit = $this->daily_cold_limit;
        $instance->min_delay_seconds = $this->min_minutes * 60;
        $instance->max_delay_seconds = $this->max_minutes * 60;
        $instance->is_warming_up = $this->is_warming_up;
        if ($this->is_warming_up && $instance->warmup_day < 1) {
            $instance->warmup_day = 1;
            $instance->status = InstanceStatus::WarmingUp;
        }
        $instance->save();
        $this->editingId = null;
    }

    public function create(): void
    {
        $this->validate([
            'newName' => 'required|string|max:100',
            'newKey' => 'required|string|max:100|alpha_dash|unique:whatsapp_instances,instance_key',
        ]);

        WhatsappInstance::query()->create([
            'name' => $this->newName,
            'instance_key' => $this->newKey,
            'status' => InstanceStatus::Disconnected,
            'daily_cold_limit' => 20,
            'min_delay_seconds' => 600,
            'max_delay_seconds' => 900,
            'warmup_day' => 1,
            'is_warming_up' => true,
        ]);

        $this->reset('newName', 'newKey');
    }

    public function pause(int $id): void
    {
        $instance = WhatsappInstance::query()->findOrFail($id);
        $instance->status = $instance->status === InstanceStatus::Paused
            ? InstanceStatus::Active
            : InstanceStatus::Paused;
        $instance->save();
    }

    public function resumeAlert(int $id): void
    {
        $instance = WhatsappInstance::query()->findOrFail($id);
        $instance->status = InstanceStatus::Active;
        $instance->consecutive_failures = 0;
        $instance->save();
    }

    public function showQr(int $id, EvolutionApiService $evolution): void
    {
        $instance = WhatsappInstance::query()->findOrFail($id);
        $this->qrFor = $id;

        try {
            $evolution->createInstance($instance);
        } catch (\Throwable) {
            // instância já pode existir na Evolution
        }

        try {
            $evolution->setInstanceWebhook($instance->instance_key);
        } catch (\Throwable) {
            // webhook global ainda cobre se este endpoint falhar
        }

        try {
            $this->qrcode = $evolution->qrBase64($instance->instance_key);
        } catch (EvolutionAuthException $e) {
            $this->qrcode = null;
            session()->flash('error', $e->getMessage());
        }
    }

    public function refreshState(EvolutionApiService $evolution): void
    {
        foreach (WhatsappInstance::query()->get() as $instance) {
            try {
                $connected = $evolution->isConnected($instance->instance_key);
                if ($connected && $instance->status === InstanceStatus::Disconnected) {
                    $instance->status = $instance->is_warming_up ? InstanceStatus::WarmingUp : InstanceStatus::Active;
                    $instance->save();
                }
                if (! $connected && in_array($instance->status, [InstanceStatus::Active, InstanceStatus::WarmingUp], true)) {
                    $instance->status = InstanceStatus::Disconnected;
                    $instance->save();
                }
            } catch (\Throwable) {
                continue;
            }
        }
    }

    public function render()
    {
        return view('livewire.instances', [
            'instances' => WhatsappInstance::query()->orderBy('id')->get(),
        ]);
    }
}
