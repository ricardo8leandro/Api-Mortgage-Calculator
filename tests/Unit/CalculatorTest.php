<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CalculatorTest extends TestCase
{
    private static $callableMonthly = null;

    public static function setUpBeforeClass(): void
    {
        // Detect common function/class names used in production.
        if (function_exists('monthly_payment_french')) {
            self::$callableMonthly = function ($P, $annualRate, $n) {
                return monthly_payment_french($P, $annualRate, $n);
            };
            return;
        }
        if (function_exists('monthlyPaymentFrench')) {
            self::$callableMonthly = function ($P, $annualRate, $n) {
                return monthlyPaymentFrench($P, $annualRate, $n);
            };
            return;
        }
        if (class_exists('MortgageCalculator\\Calculator') && method_exists('MortgageCalculator\\Calculator', 'monthlyPaymentFrench')) {
            self::$callableMonthly = function ($P, $annualRate, $n) {
                return \MortgageCalculator\Calculator::monthlyPaymentFrench($P, $annualRate, $n);
            };
            return;
        }
        if (class_exists('MortgageCalculator') && method_exists('MortgageCalculator', 'monthlyPaymentFrench')) {
            self::$callableMonthly = function ($P, $annualRate, $n) {
                return \MortgageCalculator::monthlyPaymentFrench($P, $annualRate, $n);
            };
            return;
        }
        if (class_exists('BusinessRules') && method_exists('BusinessRules', 'monthlyPaymentFrench')) {
            self::$callableMonthly = function ($P, $annualRate, $n) {
                return \BusinessRules::monthlyPaymentFrench($P, $annualRate, $n);
            };
            return;
        }
        // If nothing found, leave null -> tests will be marked incomplete
    }

    public function test_monthly_payment_zero_rate(): void
    {
        if (self::$callableMonthly === null) {
            $this->markTestIncomplete('monthly payment implementation not found — adjust function/class name in this test.');
        }

        $P = 120000.0;
        $annualRate = 0.0;
        $n = 120;

        $expected = $P / $n; // taxa zero -> P / n
        $actual = (self::$callableMonthly)($P, $annualRate, $n);

        $this->assertEqualsWithDelta($expected, $actual, 0.0001, 'Monthly payment for zero rate should be P / n');
    }

    public function test_monthly_payment_nonzero_rate(): void
    {
        if (self::$callableMonthly === null) {
            $this->markTestIncomplete('monthly payment implementation not found — adjust function/class name in this test.');
        }

        $P = 200000.0;
        $annualRate = 2.5; // %
        $n = 360; // 30 years

        // Expected value precomputed for P=200000, annualRate=2.5%, n=360 ≈ 790.79
        // Tolerance 0.1 to allow small implementation differences in rounding.
        $expected = 790.79;

        $actual = (self::$callableMonthly)($P, $annualRate, $n);

        $this->assertEqualsWithDelta($expected, $actual, 0.1, sprintf('Monthly payment should be approx %s', $expected));
    }
}