<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

/** Money maths must be exact: no floats anywhere. */
class MoneyTest extends TestCase
{
    public function test_addition_is_exact_where_floats_are_not(): void
    {
        // 0.1 + 0.2 !== 0.3 with floats
        $this->assertSame('0.30', Money::add('0.1', '0.2'));
        $this->assertSame('1000000000.01', Money::add('1000000000.00', '0.01'));
    }

    public function test_rounding_is_half_up(): void
    {
        $this->assertSame('3', Money::round('2.5', 0));
        $this->assertSame('2.35', Money::round('2.345', 2));
        $this->assertSame('-3', Money::round('-2.5', 0));
        $this->assertSame('1.00', bcadd(Money::round('0.995', 2), '0', 2));
    }

    public function test_conversion_to_riel_uses_the_given_rate(): void
    {
        $this->assertSame('10000.00', Money::toKhr('2.50', Currency::USD, '4000'));
        $this->assertSame('10250.00', Money::toKhr('2.50', Currency::USD, '4100'));
        $this->assertSame('10455.00', Money::toKhr('2.55', 'USD', '4100'));
        $this->assertSame('20000.00', Money::toKhr('20000', Currency::KHR, '1'));
    }

    public function test_conversion_back_to_dollars_rounds_to_cents(): void
    {
        $this->assertSame('2.50', Money::fromKhr('10000', Currency::USD, '4000'));
        $this->assertSame('2.44', Money::fromKhr('10000', Currency::USD, '4100'));
    }

    public function test_formatting(): void
    {
        $this->assertSame('៛20,000', Money::format('20000', 'KHR'));
        $this->assertSame('៛1,234,567', Money::format('1234567.00', 'KHR'));
        $this->assertSame('$12.50', Money::format('12.5', 'USD'));
        $this->assertSame('$0.00', Money::format('0', 'USD'));
        $this->assertSame('-៛500', Money::format('-500', 'KHR'));
        $this->assertSame('៛0', Money::format('-0.20', 'KHR'), 'a negative that rounds to zero must not print as -0');
        $this->assertSame('20,000', Money::format('20000', 'KHR', false));
    }

    public function test_user_typed_amounts_are_normalised_and_garbage_is_rejected(): void
    {
        $this->assertSame('1234.50', Money::norm('1,234.50'));
        $this->assertFalse(Money::isNumeric('12abc'));
        $this->assertFalse(Money::isNumeric('1e3'));
        $this->assertFalse(Money::isNumeric(''));
        $this->expectException(\InvalidArgumentException::class);
        Money::norm('abc');
    }

    public function test_comparisons(): void
    {
        $this->assertTrue(Money::gt('0.01', '0'));
        $this->assertTrue(Money::isZero('0.00'));
        $this->assertSame('5.00', Money::max('5', '2'));
        $this->assertSame('2.00', Money::min('5', '2'));
    }
}
