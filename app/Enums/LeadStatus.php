<?php

namespace App\Enums;

enum LeadStatus: string
{
    case Scraped = 'SCRAPED';
    case WhatsappValid = 'WHATSAPP_VALID';
    case InvalidPhone = 'INVALID_PHONE';
    case QueuedOutreach = 'QUEUED_OUTREACH';
    case Contacted = 'CONTACTED';
    case InConversation = 'IN_CONVERSATION';
    case QualifiedHandoff = 'QUALIFIED_HANDOFF';
    case Won = 'WON';
    case Lost = 'LOST';

    public function label(): string
    {
        return match ($this) {
            self::Scraped => 'Garimpado',
            self::WhatsappValid => 'WhatsApp válido',
            self::InvalidPhone => 'Telefone inválido',
            self::QueuedOutreach => 'Na fila de disparo',
            self::Contacted => 'Contactado',
            self::InConversation => 'Em conversa',
            self::QualifiedHandoff => 'Aguardando fechamento',
            self::Won => 'Ganho',
            self::Lost => 'Perdido',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scraped => 'stone',
            self::WhatsappValid => 'sky',
            self::InvalidPhone => 'zinc',
            self::QueuedOutreach => 'amber',
            self::Contacted => 'blue',
            self::InConversation => 'violet',
            self::QualifiedHandoff => 'orange',
            self::Won => 'emerald',
            self::Lost => 'rose',
        };
    }
}
