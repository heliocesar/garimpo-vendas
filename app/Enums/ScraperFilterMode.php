<?php

namespace App\Enums;

enum ScraperFilterMode: string
{
    case NoWebsite = 'no_website';
    case AllBusinesses = 'all_businesses';
    case LowReviews = 'low_reviews';
    case NoBookingLink = 'no_booking_link';

    public function label(): string
    {
        return match ($this) {
            self::NoWebsite => 'Apenas empresas sem site próprio (Padrão Sites)',
            self::AllBusinesses => 'Todos os negócios do nicho (B2B Geral / Contabilidade / Solar)',
            self::LowReviews => 'Poucas avaliações ou nota baixa no Google (Tráfego / GMN)',
            self::NoBookingLink => 'Sem link de agendamento ou delivery online',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::NoWebsite => 'Sem site',
            self::AllBusinesses => 'Todos do nicho',
            self::LowReviews => 'Poucas avaliações',
            self::NoBookingLink => 'Sem agendamento',
        };
    }
}
