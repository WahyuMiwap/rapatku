<?php

namespace Tests\Unit;

use App\Models\Attendee;
use PHPUnit\Framework\TestCase;

class PhoneNormalizationTest extends TestCase
{
    public function test_normalize_phone_produces_identical_canonical_output_for_all_variants(): void
    {
        $expected = '6281358845236';

        $variants = [
            '0813-5884-5236',
            '+62 813 5884 5236',
            '81358845236',
            '6281358845236',
            ' 0813 5884 5236 ',
            '+62-813-5884-5236',
            '813-5884-5236',
        ];

        foreach ($variants as $variant) {
            $this->assertSame($expected, Attendee::normalizePhone($variant), "Gagal pada varian: {$variant}");
        }

        $this->assertSame('', Attendee::normalizePhone(''));
        $this->assertSame('', Attendee::normalizePhone('--- + ()'));
    }
}

