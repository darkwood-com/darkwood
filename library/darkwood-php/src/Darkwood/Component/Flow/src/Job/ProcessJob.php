<?php

declare(strict_types=1);

namespace Flow\Job;

use Closure;
use Flow\JobInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

use function array_key_exists;
use function function_exists;
use function is_array;
use function is_resource;
use function strlen;

/**
 * @template Input
 * @template Output
 *
 * @implements JobInterface<Input, Output>
 */
final class ProcessJob implements JobInterface
{
    /** @var array<int,array{resource,resource,resource}> */
    private array $workers = [];
    /** @var array<int,true> */
    private array $busy = [];
    private int $sequence = 0;
    private bool $checked = false;
    private bool $closed = false;

    /**
     * Register one operation in trusted application code. Never forward a user-supplied command.
     *
     * @param non-empty-list<string> $command
     * @param Closure(mixed):Output  $decode
     * @param null|Closure():void    $pause
     * @param null|Closure():bool    $cancelled
     */
    public function __construct(
        private readonly array $command,
        private readonly string $operation,
        private readonly Closure $decode,
        private readonly int $capacity = 1,
        private readonly int $timeoutMs = 3000,
        private readonly bool $persistent = true,
        private readonly ?Closure $pause = null,
        private readonly ?Closure $cancelled = null,
    ) {
        if ($capacity < 1 || $timeoutMs < 1 || $operation === '') {
            throw new InvalidArgumentException('Invalid worker settings');
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    public function __invoke($data): mixed
    {
        $deadline = hrtime(true) + $this->timeoutMs * 1000000;
        $id = ++$this->sequence;
        $request = json_encode(['v' => 1, 'id' => $id, 'op' => $this->operation, 'data' => $data], JSON_THROW_ON_ERROR) . "\n";
        if (strlen($request) > 1048576) {
            throw new InvalidArgumentException('Request too large');
        }
        $this->check($deadline);
        for ($slot = 0; isset($this->busy[$slot]); $slot++);
        if ($slot >= $this->capacity) {
            throw new RuntimeException('Worker capacity exhausted');
        }
        $this->busy[$slot] = true;

        try {
            if (!isset($this->workers[$slot])) {
                if (!$this->checked) {
                    foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'stream_set_blocking', 'stream_select', 'fwrite', 'fread', 'feof', 'fclose'] as $function) {
                        if (!function_exists($function)) {
                            throw new RuntimeException('Worker requires ' . $function);
                        }
                    }
                    $this->checked = true;
                }
                $process = proc_open($this->command, [['pipe', 'r'], ['pipe', 'w'], ['file', 'php://stderr', 'a']], $pipes);
                if (!is_resource($process)) {
                    throw new RuntimeException('Worker startup failed');
                }
                $this->workers[$slot] = [$process, $pipes[0], $pipes[1]];
                if (!stream_set_blocking($pipes[0], false) || !stream_set_blocking($pipes[1], false)) {
                    throw new RuntimeException('Nonblocking pipes required');
                }
            }
            [, $in,$out] = $this->workers[$slot];
            $buffer = '';
            $offset = 0;
            while (!str_contains($buffer, "\n")) {
                $this->check($deadline);
                $write = $offset < strlen($request) ? [$in] : [];
                $read = $write !== [] ? [] : [$out];
                $except = [];
                $ready = stream_select($read, $write, $except, 0, $this->pause instanceof Closure ? 0 : 1000);
                if ($ready === false) {
                    throw new RuntimeException('Worker I/O failed');
                }
                if (!$ready) {
                    if ($this->pause instanceof Closure) {
                        ($this->pause)();
                    }
                } elseif ($write !== []) {
                    $bytes = fwrite($in, substr($request, $offset, 65536));
                    if (!$bytes) {
                        throw new RuntimeException('Worker input closed');
                    }
                    $offset += $bytes;
                    if (!$this->persistent && $offset === strlen($request)) {
                        fclose($in);
                    }
                } else {
                    $part = fread($out, 65536);
                    if ($part === false || ($part === '' && feof($out))) {
                        throw new RuntimeException('Incomplete worker response');
                    }
                    $buffer .= $part;
                    if (strlen($buffer) > 1048576) {
                        throw new RuntimeException('Worker response too large');
                    }
                }
            }
            $this->check($deadline);
            $reply = json_decode($buffer, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($reply) || ($reply['v'] ?? null) !== 1 || ($reply['id'] ?? null) !== $id || !array_key_exists('result', $reply) || !array_key_exists('error', $reply) || $reply['error'] !== null) {
                throw new RuntimeException('Worker rejected request or returned invalid data');
            }

            return ($this->decode)($reply['result']);
        } catch (Throwable $e) {
            try {
                $this->stop($slot);
            } catch (Throwable $cleanup) {
                error_log('Worker cleanup failed: ' . $cleanup->getMessage());
            }

            throw $e;
        } finally {
            unset($this->busy[$slot]);
            if (!$this->persistent) {
                $this->stop($slot);
            }
        }
    }

    public function close(): void
    {
        $this->closed = true;
        foreach (array_keys($this->workers) as $slot) {
            $this->stop($slot);
        }
    }

    private function check(int $deadline): void
    {
        if ($this->closed || ($this->cancelled instanceof Closure && ($this->cancelled)())) {
            throw new RuntimeException('Worker cancelled');
        }
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('Worker timeout');
        }
    }

    private function stop(int $slot): void
    {
        if (!isset($this->workers[$slot])) {
            return;
        }
        [$process,$in,$out] = $this->workers[$slot];
        unset($this->workers[$slot]);
        if (is_resource($in)) {
            fclose($in);
        }
        fclose($out);

        try {
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
        } finally {
            proc_close($process);
        }
    }
}
