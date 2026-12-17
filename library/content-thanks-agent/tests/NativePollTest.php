<?php

declare(strict_types=1);

namespace App\Tests;

use App\Flow\IO\NativePollPoller;
use PHPUnit\Framework\TestCase;

final class NativePollTest extends TestCase
{
    public function testOnlyReadyStreamsAreReturned(): void
    {
        [$first, $second] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        try {
            fwrite($first, 'x');
            [$ready, $write] = (new NativePollPoller())->poll([$first, $second], [], 0.1);
            self::assertSame([$second], $ready);
            self::assertSame([], $write);
        } finally {
            fclose($first);
            fclose($second);
        }
    }
}
