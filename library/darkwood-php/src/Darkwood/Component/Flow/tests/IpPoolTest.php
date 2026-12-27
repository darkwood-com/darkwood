<?php

declare(strict_types=1);

namespace Flow\Test;

use Flow\Ip;
use Flow\IpPool;
use PHPUnit\Framework\TestCase;

/**
 * IpPool had no direct test. It now keeps a head index instead of array_shift() (quadratic when
 * draining a long queue), so its order and removal behavior are checked against a plain array.
 */
final class IpPoolTest extends TestCase
{
    public function testMixedOperationsMatchAPlainArray(): void
    {
        /** @var IpPool<int> $pool */
        $pool = new IpPool();
        /** @var list<Ip<int>> $reference */
        $reference = [];
        /** @var list<array{Ip<int>, callable}> $removers */
        $removers = [];
        mt_srand(7);

        for ($step = 0; $step < 3000; $step++) {
            $operation = mt_rand(0, 9);
            if ($operation < 5) {
                $ip = new Ip($step);
                $removers[] = [$ip, $pool->addIp($ip)];
                $reference[] = $ip;
            } elseif ($operation < 7) {
                self::assertSame(array_shift($reference), $pool->shiftIp());
            } elseif ($operation < 8) {
                self::assertSame(array_pop($reference), $pool->popIp());
            } elseif ($removers !== []) {
                [$ip, $remove] = $removers[array_rand($removers)];
                $remove();
                $reference = array_values(array_filter($reference, static fn (Ip $item): bool => $item !== $ip));
            }

            self::assertSame($reference, array_values($pool->getIps()));
        }
    }

    public function testRemoverDoesNotRemoveAnotherIpAfterTheKeyIsReused(): void
    {
        /** @var IpPool<string> $pool */
        $pool = new IpPool();
        $first = new Ip('first');
        $removeFirst = $pool->addIp($first);
        self::assertSame($first, $pool->shiftIp());

        $second = new Ip('second');
        $pool->addIp($second);
        $removeFirst();

        self::assertSame([$second], array_values($pool->getIps()));
    }
}
