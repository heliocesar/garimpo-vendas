<?php

namespace App\Enums;

enum InstanceStatus: string
{
    case Active = 'active';
    case WarmingUp = 'warming_up';
    case Paused = 'paused';
    case PausedAlert = 'paused_alert';
    case Disconnected = 'disconnected';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativo',
            self::WarmingUp => 'Aquecimento',
            self::Paused => 'Pausado',
            self::PausedAlert => 'Pausado (alerta)',
            self::Disconnected => 'Desconectado',
        };
    }
}
