<?php

namespace App\Enums;

enum TargetScope: string
{
    case Brazil = 'brazil';
    case State = 'state';
    case Population = 'population';
    case Cities = 'cities';

    public function label(): string
    {
        return match ($this) {
            self::Brazil => 'Brasil inteiro',
            self::State => 'Estado',
            self::Population => 'Por população',
            self::Cities => 'Cidades específicas',
        };
    }
}
