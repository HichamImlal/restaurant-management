<?php

namespace App\Tests\Unit\Domain\Quantity;

use App\Domain\Quantity\MoneyParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyParserTest extends TestCase
{
    #[DataProvider('validPrices')]
    public function testConvertsCurrencyAmountsToCents(string $amount, int $expected): void
    {
        self::assertSame($expected, (new MoneyParser())->toCents($amount));
    }

    public static function validPrices(): iterable
    {
        yield 'whole amount' => ['12', 1_200];
        yield 'one decimal place' => ['12.5', 1_250];
        yield 'two decimal places' => ['12.50', 1_250];
        yield 'zero' => ['0', 0];
    }

    #[DataProvider('invalidPrices')]
    public function testRejectsInvalidCurrencyAmounts(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MoneyParser())->toCents($amount);
    }

    public static function invalidPrices(): iterable
    {
        yield 'negative' => ['-1.00'];
        yield 'too many decimals' => ['1.005'];
        yield 'comma decimal separator' => ['1,5'];
        yield 'thousands separator' => ['1,000.00'];
        yield 'scientific notation' => ['1e3'];
    }
}
