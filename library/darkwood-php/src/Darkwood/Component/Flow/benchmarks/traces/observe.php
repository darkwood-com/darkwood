<?php

declare(strict_types=1);

use Flow\Driver\FiberDriver;
use Flow\Event;
use Flow\Flow\Flow;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use Symfony\Component\EventDispatcher\EventDispatcher;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
// Load Flow exclusively from the selected snapshot, even with optimized Composer maps.
$src = realpath($argv[1]);
spl_autoload_register(static function (string $class) use ($src): void {
    if (str_starts_with($class, 'Flow\\')) {
        require $src . '/' . str_replace('\\', '/', substr($class, 5)) . '.php';
    }
}, true, true);
if ((new ReflectionClass(Flow::class))->getFileName() !== $src . '/Flow/Flow.php') {
    throw new LogicException('Unexpected Flow revision');
}

$capacity = (int) $argv[2];
$fault = (int) $argv[3];
$dispatcher = new EventDispatcher();
$count = $errors = 0;
$output = [];
$dispatcher->addListener(Event::POP, static function () use (&$count, $fault): void {
    if (++$count === $fault) {
        throw new LogicException('Injected POP failure');
    }
});
$strategy = new BurstIpStrategy($capacity);
$flow = new Flow(static function (int $id) use (&$output): void {
    $output[] = $id;
}, null, $strategy, $dispatcher, null, new FiberDriver());
foreach (range(1, 6) as $id) {
    $flow(new Ip($id));
}
for ($attempt = 0; $attempt < 2; ++$attempt) {
    try {
        $flow->await();
    } catch (LogicException $exception) {
        if ($exception->getMessage() !== 'Injected POP failure') {
            throw $exception;
        }
        ++$errors;
    }
    $used = (new ReflectionProperty($strategy, 'active'))->getValue($strategy);
    fwrite(STDOUT, json_encode([$output, $errors, $used], JSON_THROW_ON_ERROR) . "\n");
    if (!$errors) {
        break;
    }
}
if (($argv[4] ?? '') === 'seventh') {
    $flow(new Ip(7));
    $flow->await();
    fwrite(STDOUT, json_encode($output, JSON_THROW_ON_ERROR) . "\n");
}
