<?php

namespace App\Enums;

enum OpportunityType: string
{
    case NoWebsite = 'no_website';
    case SocialOnly = 'social_only';
    case FreeBuilder = 'free_builder';
    case HasWebsite = 'has_website';

    public function label(): string
    {
        return match ($this) {
            self::NoWebsite => 'Sem site',
            self::SocialOnly => 'Só rede social',
            self::FreeBuilder => 'Site gratuito',
            self::HasWebsite => 'Já tem site',
        };
    }
}
