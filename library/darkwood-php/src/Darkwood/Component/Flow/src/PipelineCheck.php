<?php

declare(strict_types=1);

namespace Flow;

use Closure;
use Flow\Driver\StreamDriverTrait;
use Generator;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionType;
use Traversable;

use function count;
use function in_array;
use function is_array;

final class PipelineCheck
{
    /**
     * @param Closure(): Generator               $steps
     * @param null|DriverInterface<mixed, mixed> $driver the driver the flow will use, when known
     *
     * @return array{errors: list<string>, unchecked: list<string>}
     */
    public static function inspect(Closure $steps, ?DriverInterface $driver = null): array
    {
        $runsGenerators = $driver instanceof DriverInterface ? in_array(StreamDriverTrait::class, class_uses($driver), true) : null;
        $types = [];
        foreach ($steps() as $index => $step) {
            $job = is_array($step) ? ($step[0] ?? null) : $step;
            $number = $index + 1;
            if (!$job instanceof Closure) {
                $types[] = [$number, null, null, 'not a closure'];

                continue;
            }
            $reflection = new ReflectionFunction($job);
            $parameter = $reflection->getParameters()[0] ?? null;
            $types[] = [$number, self::typeName($parameter?->getType()), self::typeName($reflection->getReturnType()), null];
        }

        $errors = [];
        $unchecked = [];
        foreach ($types as [$number, , , $reason]) {
            if ($reason !== null) {
                $unchecked[] = "step {$number}: {$reason}";
            }
        }
        for ($i = 0; $i + 1 < count($types); $i++) {
            [$from, , $returns] = $types[$i];
            [$to, $accepts] = $types[$i + 1];
            if ($types[$i][3] !== null || $types[$i + 1][3] !== null) {
                continue;
            }
            if ($returns === Generator::class && $runsGenerators !== false) {
                $unchecked[] = "step {$from} → {$to}: step {$from} returns a Generator; " . ($runsGenerators === null
                    ? 'StreamSelectDriver and PollDriver pass on its return value, other drivers the Generator itself: give the driver'
                    : 'this driver passes on its return value, whose type is not declared');
            } elseif ($returns === 'void' || $returns === 'never') {
                $errors[] = "step {$from} returns {$returns}, but step {$to} expects a value";
            } elseif ($returns === null || $accepts === null) {
                $unchecked[] = "step {$from} → {$to}: " . ($returns === null ? "step {$from} has no single return type" : "step {$to} has no single parameter type");
            } elseif (self::fits($returns, $accepts) === null) {
                $unchecked[] = "step {$from} → {$to}: cannot prove {$returns} fits {$accepts}";
            } elseif (!self::fits($returns, $accepts)) {
                $errors[] = "step {$from} returns {$returns}, but step {$to} expects {$accepts}";
            }
        }

        return ['errors' => $errors, 'unchecked' => $unchecked];
    }

    private static function typeName(?ReflectionType $type): ?string
    {
        if (!$type instanceof ReflectionNamedType || $type->allowsNull() || $type->getName() === 'mixed') {
            return null;
        }

        return $type->getName();
    }

    private static function fits(string $returns, string $accepts): ?bool
    {
        if ($returns === $accepts || ($returns === 'int' && $accepts === 'float')
            || ($accepts === 'bool' && in_array($returns, ['true', 'false'], true))
            || ($accepts === 'iterable' && ($returns === 'array' || is_a($returns, Traversable::class, true)))) {
            return true;
        }
        if (in_array($returns, ['self', 'parent', 'static', 'object', 'iterable', 'callable'], true)
            || in_array($accepts, ['self', 'parent', 'static', 'callable'], true)) {
            return null;
        }
        if (class_exists($returns) || interface_exists($returns)) {
            if ($accepts === 'object' || is_a($returns, $accepts, true)) {
                return true;
            }
            if (interface_exists($returns) || interface_exists($accepts) || is_a($accepts, $returns, true)) {
                return null;
            }
        }
        if ($returns === 'bool' && in_array($accepts, ['true', 'false'], true)) {
            return null;
        }

        return false;
    }
}
