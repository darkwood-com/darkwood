<?php

declare(strict_types=1);
require getcwd() . '/vendor/autoload.php';
use Flow\FlowFactory;
use Flow\Ip;
use Illuminate\Bus\Dispatcher;
use Illuminate\Container\Container;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Queue\DatabaseQueue;

final class CountJob implements ShouldQueue
{
    public static array $done = [];

    public function __construct(public int $id) {}

    public function handle(): void
    {
        self::$done[] = $this->id;
    }
}
$app = new Container();
Container::setInstance($app);
$app->instance(Illuminate\Contracts\Container\Container::class, $app);
$db = new SQLiteConnection(new PDO('sqlite::memory:'));
$db->statement('create table jobs(id integer primary key,queue text,payload text,attempts integer,reserved_at integer,available_at integer,created_at integer)');
$q = new DatabaseQueue($db, 'jobs');
$q->setContainer($app);
$q->setConnectionName('sqlite');
$d = new Dispatcher($app, static fn () => $q);
$app->instance(Bus::class, $d);
$app->singleton(FlowFactory::class, static fn () => new FlowFactory());
$flow = $app->make(FlowFactory::class)->createFlow(static fn (int $id) => $d->dispatch(new CountJob($id)));
$flow(new Ip(42));
$flow->await();
if (CountJob::$done !== [] || $q->size() !== 1) {
    throw new LogicException('Expected pending work');
}
$q->pop()->fire();
if (CountJob::$done !== [42]) {
    throw new LogicException('Expected completed work');
}
echo "Flow → Laravel Queue → SQLite → 42\n";
