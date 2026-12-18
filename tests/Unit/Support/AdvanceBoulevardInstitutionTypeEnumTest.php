<?php

namespace Tests\Unit\Support;

use App\Enums\AdvanceBoulevardInstitutionTypeEnum;
use App\Enums\TertiaryInstitutionTypeEnum;
use PHPUnit\Framework\TestCase;

class AdvanceBoulevardInstitutionTypeEnumTest extends TestCase
{
    public function test_it_accepts_every_tertiary_institution_type(): void
    {
        $this->assertSame([], array_diff(TertiaryInstitutionTypeEnum::values(), AdvanceBoulevardInstitutionTypeEnum::values()));
    }
}
