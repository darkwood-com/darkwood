<?php

declare(strict_types=1);

namespace App\Album;

use App\Commerce\WalletAccess;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Attribute\AsTwigFunction;

use function in_array;

final readonly class Season
{
    public function __construct(private WalletAccess $wallet, private Security $security) {}

    #[AsTwigFunction(name: 'season_enabled')]
    public function enabled(string $flag): bool
    {
        $me = $this->security->getUser();
        if ($this->option('COMMERCIAL') === '1' || !in_array($flag, ['BOOK', 'BATTLE', 'MISSIONS', 'FINISH', 'FREE', 'PACKS', 'ART'], true) || $this->option($flag) !== '1' || !$me instanceof User || !$this->wallet->eligible()) {
            return false;
        }

        return match ($this->option('AUDIENCE')) {
            'all' => true,
            'cohort' => hash_equals($this->option('UID'), $me->getUuid()) || crc32($me->getUuid()) % 100 < match ($this->option('PERCENT')) {
                '5' => 5,
                '25' => 25,
                default => 0,
            },
            'pilot' => hash_equals($this->option('UID'), $me->getUuid()),
            default => false,
        };
    }

    public function guard(string $flag): void
    {
        if (!$this->enabled($flag)) {
            throw new NotFoundHttpException();
        }
    }

    private function option(string $key): string
    {
        $name = 'PORTAL_S0_' . $key;

        return (string) ($_ENV[$name] ?? getenv($name));
    }
}
