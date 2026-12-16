<?php

namespace Tests\Unit;

use App\Enums\MessageDirection;
use App\Models\Lead;
use Tests\TestCase;

class LeadLastSeenLabelTest extends TestCase
{
    public function test_without_interaction_returns_sem_contato(): void
    {
        $lead = new Lead;

        $this->assertSame('sem contato', $lead->lastSeenLabel());
    }

    public function test_with_interaction_returns_relative_portuguese_time(): void
    {
        $lead = new Lead;
        $lead->last_interaction_at = now()->subHours(2);

        $label = $lead->lastSeenLabel();

        $this->assertTrue(
            str_contains($label, '2') && (str_contains($label, 'hora') || str_contains($label, 'h')),
            $label,
        );
    }

    public function test_last_seen_prefers_last_inbound_reply(): void
    {
        $lead = new Lead;
        $lead->last_interaction_at = now()->subDays(2);
        $lead->setAttribute('last_lead_reply_at', now()->subMinutes(10)->toDateTimeString());

        $label = $lead->lastSeenLabel();

        $this->assertTrue(
            str_contains($label, '10') || str_contains($label, 'minut'),
            $label,
        );
    }

    public function test_order_by_last_lead_reply_uses_inbound_messages(): void
    {
        $query = Lead::query()->orderByLastLeadReply();
        $sql = strtolower($query->toSql());

        $this->assertStringContainsString('lead_messages', $sql);
        $this->assertStringContainsString('max(', $sql);
        $this->assertContains(MessageDirection::Inbound->value, $query->getBindings());
    }
}
