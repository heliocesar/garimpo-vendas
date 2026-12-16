<?php

namespace Tests\Unit;

use App\Services\BrazilianPhoneNormalizer;
use PHPUnit\Framework\TestCase;

class BrazilianPhoneNormalizerTest extends TestCase
{
    private BrazilianPhoneNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normalizer = new BrazilianPhoneNormalizer;
    }

    public function test_normalizes_mobile_with_punctuation(): void
    {
        $this->assertSame('5565999123456', $this->normalizer->normalize('(65) 99912-3456'));
    }

    public function test_inserts_ninth_digit_when_missing(): void
    {
        $this->assertSame('5565998765432', $this->normalizer->normalize('65 9876-5432'));
    }

    public function test_rejects_landline(): void
    {
        $this->assertNull($this->normalizer->normalize('6533231100'));
    }

    public function test_rejects_invalid_ddd(): void
    {
        $this->assertNull($this->normalizer->normalize('20999999999'));
    }

    public function test_accepts_e164_already_formatted(): void
    {
        $this->assertSame('5511987654321', $this->normalizer->normalize('+55 11 98765-4321'));
    }
}
