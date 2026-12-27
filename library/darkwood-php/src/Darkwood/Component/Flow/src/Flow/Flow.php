<?php

declare(strict_types=1);

namespace Flow\Flow;

use Closure;
use Flow\AsyncHandler\AsyncHandler;
use Flow\AsyncHandlerInterface;
use Flow\Driver\FiberDriver;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PoolEvent;
use Flow\Event\PopEvent;
use Flow\Event\PushEvent;
use Flow\Exception\IncompleteRunException;
use Flow\Exception\LogicException;
use Flow\Exception\RuntimeException;
use Flow\Exception\UnhandledErrorsException;
use Flow\ExceptionInterface;
use Flow\FlowFactory;
use Flow\FlowInterface;
use Flow\Internal\Dispatcher;
use Flow\Ip;
use Flow\IpStrategy\LinearIpStrategy;
use Flow\IpStrategyInterface;
use Flow\JobInterface;
use ReflectionObject;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Throwable;
use TypeError;
use WeakMap;

use function count;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;

/**
 * @template T1
 * @template T2
 *
 * @implements FlowInterface<T1>
 */
class Flow implements FlowInterface
{
    private const int KEPT_UNHANDLED_ERRORS = 20;
    /**
     * @var array<mixed>
     */
    private array $stream = [
        'fnFlows' => [],
        'dispatchers' => [],
    ];

    /**
     * @var Closure(T1): T2|JobInterface<T1,T2>
     */
    private $job;

    /**
     * @var null|Closure(ExceptionInterface): void|JobInterface<ExceptionInterface,void>
     */
    private $errorJob;

    private readonly Dispatcher|EventDispatcherInterface $dispatcher;

    /**
     * @var DriverInterface<T1,T2>
     */
    private readonly DriverInterface $driver;

    /**
     * @var IpStrategyInterface<T1>
     */
    private readonly IpStrategyInterface $ipStrategy;

    private ?Throwable $failure = null;

    /**
     * @var list<array{stage: int, error: RuntimeException, cause: ?RuntimeException}>
     */
    private array $unhandledErrors = [];

    private int $unhandledErrorCount = 0;

    /**
     * Stage whose job raised each error value; error values may travel through later stages.
     *
     * @var WeakMap<RuntimeException, int>
     */
    private WeakMap $errorOrigins;

    /**
     * For an error raised because a typed job received an error value (TypeError), the first error of the cascade.
     *
     * @var WeakMap<RuntimeException, RuntimeException>
     */
    private WeakMap $errorCauses;

    /**
     * @var null|Closure(RuntimeException, int, ?RuntimeException): void
     */
    private readonly ?Closure $onUnhandledError;

    /**
     * @param Closure(T1): T2|JobInterface<T1,T2>                                          $job
     * @param null|Closure(ExceptionInterface): void|JobInterface<ExceptionInterface,void> $errorJob
     * @param null|IpStrategyInterface<T1>                                                 $ipStrategy
     * @param null|AsyncHandlerInterface<T1>                                               $asyncHandler
     * @param null|DriverInterface<T1,T2>                                                  $driver
     * @param bool                                                                         $strict           await() throws UnhandledErrorsException when job errors reached the end of the flow without an errorJob
     * @param null|Closure(RuntimeException, int, ?RuntimeException): void                 $onUnhandledError called with each such error, the index of the stage whose job raised it and, when a typed job rejected an earlier error value, that first error, as it happens
     */
    public function __construct(
        Closure|JobInterface $job,
        Closure|JobInterface|null $errorJob = null,
        ?IpStrategyInterface $ipStrategy = null,
        ?EventDispatcherInterface $dispatcher = null,
        ?AsyncHandlerInterface $asyncHandler = null,
        ?DriverInterface $driver = null,
        private readonly bool $strict = false,
        ?Closure $onUnhandledError = null,
    ) {
        $this->onUnhandledError = $onUnhandledError;
        $this->errorOrigins = new WeakMap();
        $this->errorCauses = new WeakMap();
        $this->job = $job;
        $this->errorJob = $errorJob;
        $this->stream['fnFlows'][] = [
            'job' => $this->job,
            'errorJob' => $this->errorJob,
        ];
        $this->dispatcher = $dispatcher ?? Dispatcher::create();
        $this->ipStrategy = $ipStrategy ?? new LinearIpStrategy();
        $this->dispatcher->addSubscriber($this->ipStrategy);
        $this->dispatcher->addSubscriber($asyncHandler ?? new AsyncHandler());
        $this->stream['dispatchers'][] = $this->dispatcher;
        $this->stream['strategies'][] = $this->ipStrategy;
        $this->stream['complete'] = $this->completeIp(...);
        $this->stream['failIp'] = $this->failIp(...);
        $this->stream['reportFailure'] = $this->reportFailure(...);
        $this->stream['hasFailure'] = fn (): bool => $this->failure instanceof Throwable;
        $this->driver = $driver ?? new FiberDriver();
    }

    public function __invoke(Ip $ip): void
    {
        $this->stream['dispatchers'][0]->dispatch(new PushEvent($ip), Event::PUSH);
    }

    public function fn(array|Closure|FlowInterface|JobInterface $flow): FlowInterface
    {
        $flow = (new FlowFactory($this->driver))->createFlow($flow);
        // A strategy or dispatcher keeps one queue: shared by two stages, each stage pulls the other's IPs,
        // which crashed, hung or silently mixed data depending on the driver (EXP-043).
        // Strategies wrapped by another one (MaxIpStrategy(2, $inner)) hold the queue too (EXP-044).
        $layers = self::strategyLayers($flow->ipStrategy);
        foreach ($this->stream['strategies'] as $index => $strategy) {
            $shared = array_uintersect(self::strategyLayers($strategy), $layers, static fn (object $a, object $b): int => spl_object_id($a) <=> spl_object_id($b));
            if ($shared !== [] || $this->stream['dispatchers'][$index] === $flow->dispatcher) {
                throw new LogicException(sprintf('Stage %d reuses the %s of stage %d: give each stage its own instance.', count($this->stream['strategies']), $shared !== [] ? 'IP strategy ' . reset($shared)::class : 'event dispatcher', $index));
            }
        }

        $this->stream['fnFlows'][] = [
            'job' => $flow->job,
            'errorJob' => $flow->errorJob,
        ];
        $this->stream['dispatchers'][] = $flow->dispatcher;
        $this->stream['strategies'][] = $flow->ipStrategy;

        return $this;
    }

    public function await(): void
    {
        try {
            $this->driver->await($this->stream);
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }

        if (!$this->failure instanceof Throwable) {
            // A driver must drain every queue before returning; if it stopped early, say so instead of losing IPs.
            $pending = 0;
            foreach ($this->stream['dispatchers'] as $dispatcher) {
                $pending += $dispatcher->dispatch(new PoolEvent(), Event::POOL)->size();
            }
            if ($pending > 0) {
                $this->failure = new IncompleteRunException($pending);
            }
        }

        $errors = $this->unhandledErrors;
        $count = $this->unhandledErrorCount;
        $this->unhandledErrors = [];
        $this->unhandledErrorCount = 0;

        if ($this->failure instanceof Throwable) {
            $failure = $this->failure;
            $this->failure = null;

            throw $failure;
        }

        if ($count > 0) {
            throw new UnhandledErrorsException($errors, $count);
        }
    }

    /**
     * The strategy and every strategy it wraps, found in its properties.
     *
     * @param IpStrategyInterface<mixed> $strategy
     *
     * @return list<IpStrategyInterface<mixed>>
     */
    private static function strategyLayers(IpStrategyInterface $strategy): array
    {
        $layers = [];
        $pending = [$strategy];
        while (($layer = array_pop($pending)) !== null) {
            if (in_array($layer, $layers, true)) {
                continue;
            }
            $layers[] = $layer;
            for ($class = new ReflectionObject($layer); $class !== false; $class = $class->getParentClass()) {
                foreach ($class->getProperties() as $property) {
                    if (!$property->isStatic() && $property->isInitialized($layer) && ($value = $property->getValue($layer)) instanceof IpStrategyInterface) {
                        $pending[] = $value;
                    }
                }
            }
        }

        return $layers;
    }

    /**
     * @param Ip<mixed> $ip
     */
    private function completeIp(int $index, Ip $ip, mixed $data): void
    {
        if ($data instanceof RuntimeException && !isset($this->errorOrigins[$data])) {
            // A step that rethrows the error value it received gets it wrapped again: keep the first stage.
            $previous = $data->getPrevious();
            $input = $ip->data;
            if ($previous instanceof RuntimeException && isset($this->errorOrigins[$previous])) {
                $this->errorOrigins[$data] = $this->errorOrigins[$previous];
            } elseif ($previous instanceof TypeError && $input instanceof RuntimeException && isset($this->errorOrigins[$input])) {
                // A typed job rejected the error value it received: report the error that started the cascade.
                $this->errorOrigins[$data] = $this->errorOrigins[$input];
                $this->errorCauses[$data] = $this->errorCauses[$input] ?? $input;
            } else {
                $this->errorOrigins[$data] = $index;
            }
        }

        if (!$this->failure instanceof Throwable) {
            try {
                if ($data instanceof RuntimeException && $this->stream['fnFlows'][$index]['errorJob'] !== null) {
                    $this->stream['fnFlows'][$index]['errorJob']($data);
                } elseif (isset($this->stream['fnFlows'][$index + 1])) {
                    $this->stream['dispatchers'][$index + 1]->dispatch(new PushEvent(new Ip($data)), Event::PUSH);
                } elseif ($data instanceof RuntimeException) {
                    $this->unhandledError($this->errorOrigins[$data], $data, $this->errorCauses[$data] ?? null);
                }
            } catch (Throwable $exception) {
                $this->reportFailure($exception);
            }
        }

        $this->finishIp($index, $ip);
    }

    /**
     * @param Ip<mixed> $ip
     */
    private function failIp(int $index, Ip $ip, Throwable $exception): void
    {
        $this->reportFailure($exception);
        $this->finishIp($index, $ip);
    }

    /**
     * @param Ip<mixed> $ip
     */
    private function finishIp(int $index, Ip $ip): void
    {
        $event = new PopEvent($ip);

        try {
            $this->stream['dispatchers'][$index]->dispatch($event, Event::POP);
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
            // A listener failed, possibly before the strategy saw POP: deliver it to the strategy
            // so its slot is freed. Strategies ignore an IP they have already released.
            $this->redeliverPop($this->stream['strategies'][$index], $event);
        }
    }

    /**
     * @param IpStrategyInterface<mixed> $strategy
     * @param PopEvent<mixed>            $event
     */
    private function redeliverPop(IpStrategyInterface $strategy, PopEvent $event): void
    {
        $listener = $strategy::getSubscribedEvents()[Event::POP] ?? null;
        $method = is_array($listener) ? $listener[0] : $listener;
        if (!is_string($method)) {
            return;
        }

        try {
            $strategy->{$method}($event);
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }
    }

    private function unhandledError(int $stage, RuntimeException $error, ?RuntimeException $cause): void
    {
        if ($this->onUnhandledError !== null) {
            ($this->onUnhandledError)($error, $stage, $cause);
        }

        if (!$this->strict) {
            return;
        }

        $this->unhandledErrorCount++;
        if (count($this->unhandledErrors) < self::KEPT_UNHANDLED_ERRORS) {
            $this->unhandledErrors[] = ['stage' => $stage, 'error' => $error, 'cause' => $cause];
        }
    }

    private function reportFailure(Throwable $exception): void
    {
        $this->failure ??= $exception;
    }
}
