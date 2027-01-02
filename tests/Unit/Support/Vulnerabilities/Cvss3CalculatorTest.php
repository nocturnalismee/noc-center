<?php

namespace Tests\Unit\Support\Vulnerabilities;

use App\Support\Vulnerabilities\Cvss3Calculator;
use Tests\TestCase;

class Cvss3CalculatorTest extends TestCase
{
    public function test_calculates_base_score_from_cvss_v3_vectors(): void
    {
        $this->assertSame(
            9.8,
            Cvss3Calculator::score('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H')
        );
        $this->assertSame(
            5.3,
            Cvss3Calculator::score('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:L/I:N/A:N')
        );
        $this->assertSame(
            9.9,
            Cvss3Calculator::score('CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:C/C:H/I:H/A:H')
        );
        $this->assertSame(
            9.8,
            Cvss3Calculator::score('CVSS:3.0/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H')
        );
    }

    public function test_zero_impact_has_zero_score_and_invalid_vectors_are_null(): void
    {
        $this->assertSame(
            0.0,
            Cvss3Calculator::score('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:N')
        );
        $this->assertNull(Cvss3Calculator::score('not-a-vector'));
        $this->assertNull(Cvss3Calculator::score('CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N'));
    }
}
