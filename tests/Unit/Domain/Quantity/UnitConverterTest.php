<?php

namespace App\Tests\Unit\Domain\Quantity;

use App\Domain\Quantity\Unit;
use App\Domain\Quantity\UnitConverter;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitConverterTest extends TestCase
{
    #[DataProvider('validQuantities')]
    public function testConvertsToCanonicalMilliUnits(string $amount, Unit $unit, Unit $base, int $expected): void
    {
        self::assertSame($expected, (new UnitConverter())->toBaseMilli($amount, $unit, $base));
    }

    public static function validQuantities(): iterable
    {
        yield 'kilograms to grams' => ['1.25', Unit::KILOGRAM, Unit::GRAM, 1_250_000];
        yield 'grams remain grams' => ['0.125', Unit::GRAM, Unit::GRAM, 125];
        yield 'litres to millilitres' => ['2', Unit::LITRE, Unit::MILLILITRE, 2_000_000];
        yield 'millilitres remain millilitres' => ['35.5', Unit::MILLILITRE, Unit::MILLILITRE, 35_500];
        yield 'pieces use fractional milli-pieces' => ['1.5', Unit::PIECE, Unit::PIECE, 1_500];
    }

    public function testRejectsIncompatibleDimensions(): void
    {
        $this->expectException(DomainException::class);
        (new UnitConverter())->toBaseMilli('1', Unit::LITRE, Unit::GRAM);
    }

    public function testCanRepresentAnExplicitZeroForCountsAndThresholds(): void
    {
        self::assertSame(0, (new UnitConverter())->toBaseMilli('0', Unit::GRAM, Unit::GRAM, allowZero: true));
    }

    #[DataProvider('invalidQuantities')]
    public function testRejectsInvalidQuantities(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new UnitConverter())->toBaseMilli($amount, Unit::GRAM, Unit::GRAM);
    }

    public static function invalidQuantities(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'precision beyond three places' => ['0.0001'];
        yield 'scientific notation' => ['1e3'];
        yield 'comma decimal separator' => ['1,5'];
    }
}
