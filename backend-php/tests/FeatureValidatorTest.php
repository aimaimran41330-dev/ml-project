<?php

declare(strict_types=1);

namespace Tests;

use App\FeatureValidator;
use PHPUnit\Framework\TestCase;

final class FeatureValidatorTest extends TestCase
{
    /** @return array<string,mixed> */
    public static function validInput(): array
    {
        return [
            'price' => 25.0, 'freight_value' => 16.79, 'product_weight_g' => 500,
            'product_length_cm' => 18, 'product_height_cm' => 20, 'product_width_cm' => 11,
            'payment_installments' => 3, 'payment_value' => 41.79, 'delivery_days' => 10,
            'estimated_days' => 23, 'purchase_month' => 10, 'order_status' => 'delivered',
            'payment_type' => 'credit_card', 'customer_state' => 'SC',
            'product_category_name' => 'bebes',
        ];
    }

    public function testAcceptsValidInput(): void
    {
        $this->assertSame([], FeatureValidator::validate(self::validInput()));
    }

    public function testFifteenFields(): void
    {
        $this->assertCount(15, FeatureValidator::fields());
    }

    public function testReportsMissingAndUnknownFields(): void
    {
        $input = self::validInput();
        unset($input['price']);
        $input['hacker'] = 1;
        $errors = FeatureValidator::validate($input);
        $this->assertSame('is required', $errors['price']);
        $this->assertSame('is not a known field', $errors['hacker']);
    }

    public function testRejectsOutOfRangeAndWrongTypes(): void
    {
        $input = self::validInput();
        $input['purchase_month'] = 13;
        $input['price'] = 'abc';
        $input['order_status'] = 'teleported';
        $input['customer_state'] = 'sp';
        $errors = FeatureValidator::validate($input);
        $this->assertArrayHasKey('purchase_month', $errors);
        $this->assertSame('must be a number', $errors['price']);
        $this->assertArrayHasKey('order_status', $errors);
        $this->assertArrayHasKey('customer_state', $errors);
    }

    public function testRejectsFractionalWholeNumbers(): void
    {
        $input = self::validInput();
        $input['delivery_days'] = 2.5;
        $this->assertSame('must be a whole number', FeatureValidator::validate($input)['delivery_days']);
    }

    public function testNormalizeCastsTypes(): void
    {
        $input = self::validInput();
        $input['delivery_days'] = '10';
        $input['price'] = '25';
        $out = FeatureValidator::normalize($input);
        $this->assertSame(10, $out['delivery_days']);
        $this->assertSame(25.0, $out['price']);
        $this->assertSame('SC', $out['customer_state']);
    }
}
