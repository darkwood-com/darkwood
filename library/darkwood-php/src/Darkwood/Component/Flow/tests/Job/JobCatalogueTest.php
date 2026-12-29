<?php

declare(strict_types=1);

namespace Flow\Test\Job;

use ArrayObject;
use Countable;
use Flow\Attribute\AsJob;
use Flow\Ip;
use Flow\JobCatalogue;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Traversable;

use function count;
use function strlen;

final class JobCatalogueTest extends TestCase
{
    #[AsJob('size')]
    public static function lengthOf(string $value): int
    {
        return strlen($value);
    }

    public function testPrepareOnceAndReuse(): void
    {
        $seen = [];
        $catalogue = new JobCatalogue();
        $catalogue->register(self::lengthOf(...));
        $catalogue->register(static fn (string $x): string => trim($x), 'clean');
        $catalogue->register(static function (int $n) use (&$seen): bool {
            return $seen[] = $n % 2 === 0;
        }, 'even', ['store']);
        $steps = [['job' => 'clean'], ['job' => 'size', 'capacity' => 1], ['job' => 'even']];
        self::assertSame([], $catalogue->check($steps)['errors']);
        $flow = $catalogue->prepare(['version' => 1, 'steps' => $steps], ['store']);
        self::assertSame([], $seen);
        foreach ([' aa ', 'b'] as $value) {
            $flow(new Ip($value));
            $flow->await();
        }
        self::assertSame([true, false], $seen);
    }

    public function testInterfaceAndIntersection(): void
    {
        $jobs = new JobCatalogue();
        $jobs->register(static fn (int $x): ArrayObject => new ArrayObject([$x]), 'array');
        $jobs->register(static fn (Countable $x): int => count($x), 'count');
        $jobs->register(static fn (Countable&Traversable $x): int => count($x), 'both');
        $steps = [['job' => 'array'], ['job' => 'count']];
        self::assertSame(['errors' => [], 'unchecked' => [], 'effects' => []], $jobs->check($steps));
        $steps[1]['job'] = 'both';
        self::assertNotEmpty($jobs->check($steps)['unchecked']);
    }

    public function testUnknownTypeIsNotProof(): void
    {
        $jobs = new JobCatalogue();
        $jobs->register(static fn (mixed $x): int|string|null => $x, 'source');
        $jobs->register(self::lengthOf(...));
        self::assertNotEmpty($jobs->check([['job' => 'source'], ['job' => 'size']])['unchecked']);
    }

    #[DataProvider('provideRefusedBeforeRunningCases')]
    public function testRefusedBeforeRunning(string $case): void
    {
        $jobs = new JobCatalogue();
        $jobs->register(self::lengthOf(...));
        $jobs->register(static fn (string $x): string => $x, 'publish', ['send']);
        $this->expectException(InvalidArgumentException::class);
        $steps = match ($case) {
            'name' => $jobs->register(self::lengthOf(...), ''),
            'twice' => $jobs->register(self::lengthOf(...)),
            'signature' => $jobs->register(static fn (): int => 1, 'zero'),
            'missing' => [['job' => 'system']],
            'type' => [['job' => 'size'], ['job' => 'size']],
            'permission' => [['job' => 'publish']],
            'capacity' => [['job' => 'size', 'capacity' => 1.5]],
            'class' => [['job' => 'size', 'class' => 'Arbitrary']],
            'shape' => ['job' => 'size'],
            'empty' => [],
            default => [['job' => 'size']],
        };
        $jobs->prepare(['version' => $case === 'version' ? 2 : 1, 'steps' => $steps]);
    }

    /** @return iterable<array{string}> */
    public static function provideRefusedBeforeRunningCases(): iterable
    {
        foreach (['name', 'twice', 'missing', 'type', 'permission', 'capacity', 'shape', 'version', 'signature', 'empty', 'class'] as $case) {
            yield [$case];
        }
    }
}
