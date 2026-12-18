<?php

namespace Tests\Unit\Support;

use App\Support\InstitutionAcronym;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InstitutionAcronymTest extends TestCase
{
    #[DataProvider('names')]
    public function test_it_suggests_an_acronym(string $name, string $expected): void
    {
        $this->assertSame($expected, InstitutionAcronym::suggest($name));
    }

    public function test_it_prefers_a_usable_abbreviation(): void
    {
        $this->assertSame('UNILAG', InstitutionAcronym::forInstitution('University of Lagos, Lagos', 'UNILAG'));
        $this->assertSame('UL', InstitutionAcronym::forInstitution('University of Lagos, Lagos', null));
        $this->assertSame('FCE', InstitutionAcronym::forInstitution('Federal College of Education', 'FCE, Eha-Amufu'));
    }

    /** @return array<string, array{string, string}> */
    public static function names(): array
    {
        return [
            'skips small words and location' => ['University of Benin, Benin City', 'UB'],
            'uses bracketed acronym' => ['Lagos City Computer College (LCC)', 'LCC'],
            'single word' => ['Covenant', 'COVE'],
            'apostrophe' => ["Queen's College of Health", 'QCH'],
        ];
    }
}
