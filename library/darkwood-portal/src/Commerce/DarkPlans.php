<?php

declare(strict_types=1);

namespace App\Commerce;

use function in_array;
use function is_string;

final class DarkPlans
{
    public static function enabled(string $key): bool
    {
        $name = 'PORTAL_DARKS_' . $key;

        return '1' === ($_ENV[$name] ?? getenv($name));
    }

    public static function all(): array
    {
        $plans = BonzaiRecharge::offers();
        foreach ($plans as &$plan) {
            $plan['monthly'] = false;
        }
        unset($plan);
        foreach ([150 => ['Explorateur', 399], 300 => ['Aventurier', 749], 500 => ['Conquérant', 1199]] as $units => [$name,$cents]) {
            $plans[$units] = ['name' => $name, 'cents' => $cents, 'monthly' => true];
        }

        return $plans;
    }

    public static function codes(): array
    {
        $codes = (array) json_decode($_ENV['BONZAI_RECHARGE_LINKS'] ?? (getenv('BONZAI_RECHARGE_LINKS') ?: '{}'), true);
        $prices = (array) json_decode($_ENV['BONZAI_RECHARGE_PRICES'] ?? (getenv('BONZAI_RECHARGE_PRICES') ?: '{}'), true);
        $result = [];
        foreach (self::all() as $units => $plan) {
            $code = $codes[$units] ?? '';
            if (is_string($code) && preg_match('/^pri_[a-zA-Z0-9]+_([1-9][0-9]*)$/D', $code, $parts)
              && !in_array($parts[1], ['10070', '11465'], true) && ($prices[$parts[1]] ?? null) === $units) {
                $result[$units] = ['price' => $parts[1], 'url' => 'https://www.bonzai.pro/auth?action=buyPrice%2C' . $code];
            }
        }

        return $result;
    }

    public static function price(): int
    {
        return self::enabled('ARTICLES') ? max(0, (int) ($_ENV['PORTAL_DARKS_ARTICLE_PRICE'] ?? getenv('PORTAL_DARKS_ARTICLE_PRICE'))) : 0;
    }
}
