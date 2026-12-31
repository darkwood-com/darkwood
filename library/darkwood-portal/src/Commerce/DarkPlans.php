<?php

declare(strict_types=1);

namespace App\Commerce;

final class DarkPlans
{
    public const string VERSION = 'darks-2026-12';

    public static function recharges(): array
    {
        return [
            30 => ['name' => 'Découverte', 'cents' => 100],
            56 => ['name' => 'Aventure', 'cents' => 179],
            130 => ['name' => 'Bestiaire', 'cents' => 399],
            230 => ['name' => 'Épique', 'cents' => 699],
            400 => ['name' => 'Prestige', 'cents' => 1199],
        ];
    }

    public static function enabled(string $key): bool
    {
        $name = 'PORTAL_DARKS_' . $key;

        return '1' === ($_ENV[$name] ?? getenv($name));
    }

    public static function all(): array
    {
        $plans = self::recharges();
        foreach ($plans as &$plan) {
            $plan['monthly'] = false;
        }
        unset($plan);
        foreach ([150 => ['Explorateur', 399], 300 => ['Aventurier', 749], 500 => ['Conquérant', 1199]] as $units => [$name,$cents]) {
            $plans[$units] = ['name' => $name, 'cents' => $cents, 'monthly' => true];
        }

        return $plans;
    }

    public static function price(): int
    {
        return self::enabled('ARTICLES') ? max(0, (int) ($_ENV['PORTAL_DARKS_ARTICLE_PRICE'] ?? getenv('PORTAL_DARKS_ARTICLE_PRICE'))) : 0;
    }
}
