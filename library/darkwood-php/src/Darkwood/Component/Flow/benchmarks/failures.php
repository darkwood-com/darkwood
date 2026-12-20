<?php

declare(strict_types=1);

use Flow\Job\ProcessJob;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
$worker = <<<'WORKER'
while ($line=fgets(STDIN)) {
    $r=json_decode($line,true);
    switch ($r['data']) {
        case 'bad': echo "not-json\n";break;
        case 'late': sleep(5);break;
        case 'eof': exit;
        case 'large': echo str_repeat('x',1100000)."\n";break;
        case 'wrong': echo "{}\n";break;
        default: echo json_encode(['v'=>1,'id'=>$r['id'],'result'=>42,'error'=>null])."\n";
    }
}
WORKER;
$cancel = false;
$job = new ProcessJob([PHP_BINARY, '-r', $worker], 'fixed', static fn ($x) => $x, timeoutMs: 500, cancelled: static function () use (&$cancel) {return $cancel; });
foreach (['bad', 'late', 'wrong', 'large', 'eof', 'cancel', str_repeat('x', 1048576)] as $case) {
    $cancel = $case === 'cancel';

    try {
        $job($case);

        throw new LogicException('Expected failure');
    } catch (InvalidArgumentException|JsonException|RuntimeException $e) {
        echo $e->getMessage() . "\n";
    }
    $cancel = false;
    if ($job('ok') !== 42) {
        throw new LogicException('Failed restart');
    }
}
$job->close();
