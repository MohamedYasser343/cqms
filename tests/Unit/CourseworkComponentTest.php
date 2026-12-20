<?php

namespace Tests\Unit;

use App\Domain\Money;
use App\Domain\SaleDiscount;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CourseworkComponentTest extends TestCase
{
    #[DataProvider('validAmounts')]
    public function test_money_parsing(string $display, int $precision, int $expected): void
    {
        $this->assertSame($expected, Money::parse($display, $precision));
    }

    public static function validAmounts(): array
    {
        return [
            'whole currency' => ['10', 2, 1000],
            'one minor unit' => ['0.01', 2, 1],
            'Arabic digits' => ['١٠٫٥٠', 2, 1050],
            'zero precision' => ['10', 0, 10],
            'maximum' => ['1000000000.00', 2, 100000000000],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_money_is_rejected(string $display, int $precision): void
    {
        $this->expectException(ValidationException::class);
        Money::parse($display, $precision);
    }

    public static function invalidAmounts(): array
    {
        return [
            'negative' => ['-0.01', 2],
            'too many fractional digits' => ['10.001', 2],
            'above maximum' => ['1000000000.01', 2],
            'too many whole digits' => ['100000000000', 0],
            'fraction with zero precision' => ['10.01', 0],
        ];
    }

    #[DataProvider('validDiscounts')]
    public function test_sale_discount(array $amounts, array $discount, int $total, array $allocations): void
    {
        $result = SaleDiscount::calculate($amounts, $discount);

        $this->assertSame($total, $result['total']);
        $this->assertSame($allocations, $result['allocations']);
    }

    public static function validDiscounts(): array
    {
        return [
            'zero subtotal' => [[0], [], 0, [0]],
            'fixed' => [[100, 200], ['kind' => 'fixed', 'amount' => 30], 270, [10, 20]],
            'percent rounding' => [[1], ['kind' => 'percent', 'percent' => '50'], 0, [1]],
        ];
    }

    #[DataProvider('invalidDiscounts')]
    public function test_invalid_discount_is_rejected(array $amounts, array $discount): void
    {
        $this->expectException(ValidationException::class);
        SaleDiscount::calculate($amounts, $discount);
    }

    public static function invalidDiscounts(): array
    {
        return [
            'negative line' => [[-1], []],
            'line above cap' => [[100000000001], []],
            'subtotal above cap' => [[100000000000, 1], []],
            'fixed above subtotal' => [[100], ['kind' => 'fixed', 'amount' => 101]],
            'percent above 100' => [[100], ['kind' => 'percent', 'percent' => '100.01']],
        ];
    }
}
