<?php

declare(strict_types=1);

use Flow\Driver\FiberDriver;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
foreach (['delay', 'blocking', 'cooperative', 'mixed'] as $mode) {
    $driver = new FiberDriver();
    $done = 0;
    $flow = (new FlowFactory($driver))->create(static function () use ($driver, $mode, &$done) {
        yield [static function (int $id) use ($driver, $mode, &$done): void {
            if ($mode === 'delay') {
                $driver->delay(.005);
            } else {
                $socket = stream_socket_client('tcp://127.0.0.1:' . (int) getenv('PORT'), $errno, $error, 2);
                if (!$socket) {
                    throw new RuntimeException($error);
                }
                stream_set_timeout($socket, 2);
                fwrite($socket, "GET /{$id} HTTP/1.0\r\nHost: localhost\r\n\r\n");
                stream_set_blocking($socket, $mode === 'blocking');
                $deadline = hrtime(true) + 2000000000;
                $text = '';
                while (!feof($socket)) {
                    if (hrtime(true) > $deadline) {
                        throw new RuntimeException('Timeout');
                    }
                    $text .= fread($socket, 4096);
                    if (!feof($socket) && $mode !== 'blocking') {
                        $driver->delay(.0001);
                    }
                }
                fclose($socket);
                if (!str_ends_with($text, "\r\n\r\n/{$id}")) {
                    throw new RuntimeException('Response');
                }
                if ($mode === 'mixed') {
                    $x = 1;
                    for ($i = 0; $i < 50000; $i++) {
                        $x = ($x * 48271 + 17) % 1000000007;
                    }
                    $file = tmpfile();
                    fwrite($file, (string) $x);
                    rewind($file);
                    if (stream_get_contents($file) !== (string) $x) {
                        throw new RuntimeException('File');
                    }
                    fclose($file);
                }
            }
            $done++;
        }, null, new BurstIpStrategy(4)];
    });
    for ($i = 0; $i < 24; $i++) {
        $flow(new Ip($i));
    }
    $t = hrtime(true);
    $flow->await();
    if ($done !== 24) {
        throw new LogicException('Incomplete');
    }
    echo json_encode(['mode' => $mode, 'ms' => (hrtime(true) - $t) / 1e6, 'peak' => memory_get_peak_usage()]) . "\n";
}
