<?php

namespace Tests\Unit;

use App\Services\BusinessNameSanitizer;
use PHPUnit\Framework\TestCase;

class BusinessNameSanitizerTest extends TestCase
{
    private BusinessNameSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sanitizer = new BusinessNameSanitizer;
    }

    public function test_cuts_seo_tail_after_dash_when_first_part_has_two_words(): void
    {
        $this->assertSame(
            'Instituto Alves',
            $this->sanitizer->clean('Instituto Alves - centro clínico e estética E SPA RILASSARSI'),
        );
    }

    public function test_strips_legal_suffix_and_title_cases_all_caps(): void
    {
        $this->assertSame(
            'Clínica Sorriso Odontologia',
            $this->sanitizer->clean('CLÍNICA SORRISO ODONTOLOGIA LTDA'),
        );
    }

    public function test_keeps_portuguese_particles_lowercase(): void
    {
        $this->assertSame(
            'Barbearia do Zé',
            $this->sanitizer->clean('BARBEARIA DO ZÉ LTDA - cortes e barba'),
        );
    }

    public function test_does_not_cut_when_first_segment_has_one_word(): void
    {
        $this->assertSame(
            'Rilassarsi centro clínico',
            $this->sanitizer->clean('RILASSARSI - centro clínico e spa de luxo premium'),
        );
    }

    public function test_shortens_names_longer_than_35_characters(): void
    {
        $clean = $this->sanitizer->clean('CLÍNICA ODONTOLÓGICA Sorriso Perfeito Avançada EIRELI');

        $this->assertLessThanOrEqual(35, mb_strlen($clean, 'UTF-8'));
        $this->assertStringStartsWith('Clínica', $clean);
        $this->assertStringNotContainsString('EIRELI', $clean);
    }

    public function test_strips_s_a_and_epp(): void
    {
        $this->assertSame('Padaria Central', $this->sanitizer->clean('PADARIA CENTRAL S/A'));
        $this->assertSame('Farmácia Vida', $this->sanitizer->clean('FARMÁCIA VIDA EPP'));
    }

    public function test_empty_string_stays_empty(): void
    {
        $this->assertSame('', $this->sanitizer->clean('   '));
    }
}
