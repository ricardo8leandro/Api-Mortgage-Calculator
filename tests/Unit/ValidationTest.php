<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    private static $callableValidateLtv = null;
    private static $callableValidateLoanMinimum = null;

    public static function setUpBeforeClass(): void
    {
        // detect validateLtv
        if (function_exists('validate_ltv')) {
            self::$callableValidateLtv = function ($loan, $property) { return validate_ltv($loan, $property); };
        } elseif (class_exists('BusinessRules') && method_exists('BusinessRules', 'validateLtv')) {
            self::$callableValidateLtv = function ($loan, $property) { return \BusinessRules::validateLtv($loan, $property); };
        } elseif (class_exists('MortgageValidator') && method_exists('MortgageValidator', 'validateLtv')) {
            self::$callableValidateLtv = function ($loan, $property) { return \MortgageValidator::validateLtv($loan, $property); };
        }

        // detect loan minimum validator (optional)
        if (function_exists('validate_loan_minimum')) {
            self::$callableValidateLoanMinimum = function ($loan) { return validate_loan_minimum($loan); };
        } elseif (class_exists('BusinessRules') && method_exists('BusinessRules', 'validateLoanMinimum')) {
            self::$callableValidateLoanMinimum = function ($loan) { return \BusinessRules::validateLoanMinimum($loan); };
        } elseif (class_exists('MortgageValidator') && method_exists('MortgageValidator', 'validateLoanMinimum')) {
            self::$callableValidateLoanMinimum = function ($loan) { return \MortgageValidator::validateLoanMinimum($loan); };
        }
    }

    public function test_ltv_above_90_percent_fails(): void
    {
        if (self::$callableValidateLtv === null) {
            $this->markTestIncomplete('LTV validation function/class not found — adjust name in this test.');
        }

        $propertyValue = 100000.0;
        $loanAmount = 95000.0; // 95% LTV

        $valid = (self::$callableValidateLtv)($loanAmount, $propertyValue);

        $this->assertFalse($valid, 'LTV > 90% should be invalid');
    }

    public function test_loan_minimum_enforced(): void
    {
        if (self::$callableValidateLoanMinimum === null) {
            $this->markTestIncomplete('Loan minimum validation function/class not found — adjust name in this test.');
        }

        // According to schema minimum loan_amount is 0.01; test a value below that.
        $tooSmall = 0.005;
        $valid = (self::$callableValidateLoanMinimum)($tooSmall);

        $this->assertFalse($valid, 'Loan amounts below minimum should be considered invalid');
    }
}