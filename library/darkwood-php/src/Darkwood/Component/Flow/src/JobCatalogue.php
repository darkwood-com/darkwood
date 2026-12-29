<?php

declare(strict_types=1);

namespace Flow;

use Closure;
use Flow\Attribute\AsJob;
use Flow\IpStrategy\BurstIpStrategy;
use Generator;
use InvalidArgumentException;
use ReflectionFunction;

use function array_key_exists;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

/** Application-owned allow list. Metadata describes trusted code and cannot sandbox it. */
final class JobCatalogue
{
    /** @var array<string, array{job:Closure,effects:list<string>,description:string}> */
    private array $jobs = [];

    /** @param list<string> $effects */
    public function register(Closure $job, ?string $name = null, array $effects = []): self
    {
        $reflection = new ReflectionFunction($job);
        $parameters = $reflection->getParameters();
        $attribute = ($reflection->getAttributes(AsJob::class)[0] ?? null)?->newInstance();
        $name ??= $attribute?->name;
        if ($name === null || trim($name) === '' || isset($this->jobs[$name])) {
            throw new InvalidArgumentException('Missing or duplicate job name.');
        }
        if (count($parameters) !== 1 || $parameters[0]->isPassedByReference() || $parameters[0]->isVariadic()) {
            throw new InvalidArgumentException('Expected one value parameter for ' . $name);
        }
        foreach ($effects as $effect) {
            if (trim($effect) === '') {
                throw new InvalidArgumentException('Invalid effect.');
            }
        }
        $this->jobs[$name] = ['job' => $job, 'effects' => $effects, 'description' => $attribute->description ?? ''];

        return $this;
    }

    /**
     * @param array<mixed> $steps
     *
     * @return array{errors:list<string>,unchecked:list<string>,effects:list<string>}
     */
    public function check(array $steps): array
    {
        $effects = [];
        $jobs = [];
        if (!$steps || !array_is_list($steps)) {
            throw new InvalidArgumentException('Expected a non-empty list of steps.');
        }
        foreach ($steps as $step) {
            if (!is_array($step) || !is_string($step['job'] ?? null) || array_diff_key($step, ['job' => true, 'capacity' => true])) {
                throw new InvalidArgumentException('Invalid job configuration.');
            }
            $entry = $this->jobs[$step['job']] ?? throw new InvalidArgumentException('Unknown job.');
            if (array_key_exists('capacity', $step) && (!is_int($step['capacity']) || $step['capacity'] < 1)) {
                throw new InvalidArgumentException('Invalid capacity.');
            }
            $jobs[] = $entry['job'];
            foreach ($entry['effects'] as $effect) {
                if (!in_array($effect, $effects, true)) {
                    $effects[] = $effect;
                }
            }
        }

        return PipelineCheck::inspect(static function () use ($jobs): Generator {
            yield from $jobs;
        }) + ['effects' => $effects];
    }

    /**
     * @param array<mixed> $plan
     * @param list<string> $allowed
     *
     * @return FlowInterface<mixed>
     */
    public function prepare(array $plan, array $allowed = [], ?FlowFactory $factory = null): FlowInterface
    {
        if (($plan['version'] ?? null) !== 1 || !is_array($plan['steps'] ?? null) || count($plan) !== 2) {
            throw new InvalidArgumentException('Invalid pipeline version or shape.');
        }
        $report = $this->check($plan['steps']);
        if ($report['errors']) {
            throw new InvalidArgumentException(implode(', ', $report['errors']));
        }
        foreach ($report['effects'] as $effect) {
            if (!in_array($effect, $allowed, true)) {
                throw new InvalidArgumentException('Denied effect: ' . $effect);
            }
        }

        return ($factory ?? new FlowFactory())->create(function () use ($plan): Generator {
            foreach ($plan['steps'] as $step) {
                $job = $this->jobs[$step['job']]['job'];
                yield isset($step['capacity']) ? [$job, null, new BurstIpStrategy($step['capacity'])] : $job;
            }
        }, ['strict' => true]);
    }
}
