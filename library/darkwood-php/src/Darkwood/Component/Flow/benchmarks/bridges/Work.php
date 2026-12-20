<?php

declare(strict_types=1);
require getcwd() . '/vendor/autoload.php';
use Flow\Driver\FiberDriver;
use Flow\Flow\TransportFlow;
use Flow\FlowFactory;
use Flow\Ip;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Worker;

final readonly class Work
{
    public function __construct(public int $x) {}
}
$driver = new FiberDriver();
$factory = new FlowFactory($driver);
$input = new InMemoryTransport();
$target = new InMemoryTransport();
$input->send(new Envelope(new Work(20)));
$flow = $factory->createFlow(static fn (Envelope $e) => $e);
$bridge = new TransportFlow($flow, $input, $target, $driver);
$cancel = $bridge->pull(1);
$timeout = hrtime(true) + 3000000000;
$stop = $driver->tick(.01, static function () use (&$stop, $cancel, $input, $timeout): void {
    if ($input->getAcknowledged() || hrtime(true) > $timeout) {
        $cancel();
        $stop();
    }
});
$bridge->await();
if (count($input->getAcknowledged()) !== 1 || $target->getMessageCount() !== 1) {
    throw new Exception('transport');
}
$results = [];
$handler = static function (Work $w) use (&$results): void {
    $flow = (new FlowFactory())->create(static function () use (&$results) {
        yield static fn ($x) => $x + 1;
        yield static function ($v) use (&$results) {return $results[] = $v * 2; };
    });
    $flow(new Ip($w->x));
    $flow->await();
};
$bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([Work::class => [$handler]]))]);
$events = new EventDispatcher();
$worker = new Worker(['local' => $target], $bus, $events);
$events->addListener(WorkerMessageHandledEvent::class, static fn () => $worker->stop());
$worker->run();
if ($results !== [42] || count($target->getAcknowledged()) !== 1) {
    throw new Exception('receiver');
}
echo "TransportFlow → Messenger → Worker → Flow = 42, 2 ACK\n";
