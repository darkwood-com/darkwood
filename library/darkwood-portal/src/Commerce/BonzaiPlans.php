<?php

declare(strict_types=1);

namespace App\Commerce;

use function in_array;
use function is_string;

final class BonzaiPlans
{
    public const string FLOW_PRODUCT = '2168';
    public const string DARKS_PRODUCT = '9424';

    // Orders placed before the two products were separated remain redeemable.
    private const array ORIGINAL_PRICES = [30 => '13977', 56 => '13973', 130 => '13974', 230 => '13975', 400 => '13976', 150 => '13978', 300 => '13979', 500 => '13980'];

    public static function accepts(string $product, string $price, int $units): bool
    {
        if (self::FLOW_PRODUCT === $product) {
            return (self::ORIGINAL_PRICES[$units] ?? null) === $price;
        }

        return self::DARKS_PRODUCT === $product && !in_array($price, self::ORIGINAL_PRICES, true)
            && (self::codes()[$units]['price'] ?? null) === $price;
    }

    public static function codes(): array
    {
        $codes = (array) json_decode($_ENV['BONZAI_RECHARGE_LINKS'] ?? (getenv('BONZAI_RECHARGE_LINKS') ?: '{}'), true);
        $prices = (array) json_decode($_ENV['BONZAI_RECHARGE_PRICES'] ?? (getenv('BONZAI_RECHARGE_PRICES') ?: '{}'), true);
        $result = [];
        foreach (DarkPlans::all() as $units => $plan) {
            $code = $codes[$units] ?? '';
            if (is_string($code) && preg_match('/^pri_[a-zA-Z0-9]+_([1-9][0-9]*)$/D', $code, $parts)
              && !in_array($parts[1], ['10070', '11465'], true) && ($prices[$parts[1]] ?? null) === $units) {
                $result[$units] = ['price' => $parts[1], 'url' => 'https://www.bonzai.pro/auth?action=buyPrice%2C' . $code];
            }
        }

        return $result;
    }
}
