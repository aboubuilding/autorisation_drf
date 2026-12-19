<?php

namespace Tests\Unit;

use App\Support\{Format, NombreEnLettres as L};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NombreEnLettresTest extends TestCase
{
    public static function entiers(): array
    {
        return [[0, 'zéro'], [1, 'un'], [16, 'seize'], [17, 'dix-sept'], [21, 'vingt et un'], [70, 'soixante-dix'], [71, 'soixante et onze'],
            [72, 'soixante-douze'], [80, 'quatre-vingts'], [81, 'quatre-vingt-un'], [91, 'quatre-vingt-onze'], [100, 'cent'],
            [101, 'cent un'], [200, 'deux cents'], [201, 'deux cent un'], [340, 'trois cent quarante'], [560, 'cinq cent soixante'],
            [1000, 'mille'], [1100, 'mille cent'], [2000, 'deux mille'], [80000, 'quatre-vingt mille'], [200000, 'deux cent mille'],
            [13500, 'treize mille cinq cents'], [1000000, 'un million'], [200000000, 'deux cents millions'], [2000000001, 'deux milliards un']];
    }

    #[DataProvider('entiers')]
    public function test_entiers(int $n, string $attendu): void
    {
        $this->assertSame($attendu, L::entier($n));
    }

    public function test_decimaux_et_superficies(): void
    {
        $this->assertSame('six virgule sept cent quarante-cinq (6,745) m³', L::volume(6.745));
        $this->assertSame('six virgule zéro quarante-cinq', L::decimal(6.045));
        $this->assertSame('douze virgule cinq', L::decimal(12.5));
        $this->assertSame('cinq (05) ha', L::superficie(5));
        $this->assertSame('deux virgule vingt-cinq (2,25) ha', L::superficie(2.25));
        $this->assertSame('deux cents (200)', L::avecChiffre(200));
    }

    public function test_enumeration_et_dates(): void
    {
        $this->assertSame('a, b et c', Format::enumeration(['a', 'b', 'c']));
        $this->assertSame('16 novembre 2026', Format::dateLongue('2026-11-16'));
        $this->assertSame('1er mars 2026', Format::dateLongue('2026-03-01'));
    }
}
