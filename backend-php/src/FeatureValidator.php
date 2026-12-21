<?php

declare(strict_types=1);

namespace App;

/** Validates the 15 model inputs before anything is sent to the ML service. */
final class FeatureValidator
{
    /** @var array<string,array{0:int,1:int,2:bool}> field => [min, max, integer] */
    public const NUMERIC = [
        'price' => [0, 1000000, false],
        'freight_value' => [0, 1000000, false],
        'product_weight_g' => [0, 1000000, true],
        'product_length_cm' => [0, 10000, true],
        'product_height_cm' => [0, 10000, true],
        'product_width_cm' => [0, 10000, true],
        'payment_installments' => [1, 24, true],
        'payment_value' => [0, 1000000, false],
        'delivery_days' => [0, 365, true],
        'estimated_days' => [0, 365, true],
        'purchase_month' => [1, 12, true],
    ];

    public const ORDER_STATUS = ['approved', 'canceled', 'delivered', 'invoiced', 'processing', 'shipped', 'unavailable'];
    public const PAYMENT_TYPE = ['boleto', 'credit_card', 'debit_card', 'unknown', 'voucher'];

    /** @return list<string> */
    public static function fields(): array
    {
        return array_merge(
            array_keys(self::NUMERIC),
            ['order_status', 'payment_type', 'customer_state', 'product_category_name'],
        );
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string> field => error message (empty when valid)
     */
    public static function validate(array $input): array
    {
        $errors = [];
        foreach (self::fields() as $field) {
            if (!array_key_exists($field, $input)) {
                $errors[$field] = 'is required';
            }
        }
        foreach (array_keys($input) as $field) {
            if (!in_array($field, self::fields(), true)) {
                $errors[(string) $field] = 'is not a known field';
            }
        }
        if ($errors !== []) {
            return $errors;
        }

        foreach (self::NUMERIC as $field => [$min, $max, $integer]) {
            $value = $input[$field];
            if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
                $errors[$field] = 'must be a number';
                continue;
            }
            $number = (float) $value;
            if ($number < $min || $number > $max) {
                $errors[$field] = sprintf('must be between %s and %s', $min, $max);
            } elseif ($integer && floor($number) !== $number) {
                $errors[$field] = 'must be a whole number';
            }
        }
        if (!is_string($input['order_status']) || !in_array($input['order_status'], self::ORDER_STATUS, true)) {
            $errors['order_status'] = 'must be one of: ' . implode(', ', self::ORDER_STATUS);
        }
        if (!is_string($input['payment_type']) || !in_array($input['payment_type'], self::PAYMENT_TYPE, true)) {
            $errors['payment_type'] = 'must be one of: ' . implode(', ', self::PAYMENT_TYPE);
        }
        if (!is_string($input['customer_state']) || !preg_match('/^[A-Z]{2}$/', $input['customer_state'])) {
            $errors['customer_state'] = 'must be a two-letter state code such as SP';
        }
        if (!is_string($input['product_category_name']) || !preg_match('/^[a-z0-9_]{2,80}$/', $input['product_category_name'])) {
            $errors['product_category_name'] = 'must be a category name such as bebes';
        }

        return $errors;
    }

    /**
     * Convert validated input to the exact types the model expects.
     *
     * @param array<string,mixed> $input
     * @return array<string,int|float|string>
     */
    public static function normalize(array $input): array
    {
        $out = [];
        foreach (self::NUMERIC as $field => [, , $integer]) {
            $number = (float) (is_scalar($input[$field]) ? $input[$field] : 0);
            $out[$field] = $integer ? (int) $number : $number;
        }
        foreach (['order_status', 'payment_type', 'customer_state', 'product_category_name'] as $field) {
            $out[$field] = is_string($input[$field]) ? $input[$field] : '';
        }

        return $out;
    }
}
