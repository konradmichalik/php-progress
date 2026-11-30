<?php

declare(strict_types=1);

/*
 * This file is part of the "php-progress" Composer package.
 *
 * (c) Konrad Michalik
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\PhpProgress\Process;

use InvalidArgumentException;
use KonradMichalik\PhpProgress\Live;
use Throwable;

use function is_resource;
use function sprintf;
use function strlen;

/**
 * Runs an external command (rsync, mysqldump | pv, ...) and feeds a live line
 * from its output. The stream_select poll loop doubles as the render tick, so
 * animations stay smooth even while the child is silent.
 */
final class Proc
{
    /** Cap on retained capture per stream, and on a single un-terminated line. */
    private const int CAPTURE_TAIL = 65536;
    private const int MAX_LINE = 1048576;
    /** Captured output, bounded to the last CAPTURE_TAIL bytes per stream (diagnostics only). */
    public string $stdout = '';
    public string $stderr = '';
    /** @var (callable(string): (float|null))|null */
    private $parser;
    /** @var (callable(Live, string, string): void)|null */
    private $onLine;
    private string $watch = 'stdout';
    private ?Live $live = null;
    private string $label = '';

    /**
     * @param list<string>|string $cmd Array form runs the binary directly with NO shell —
     *                                 use it whenever any argument is dynamic/untrusted (no injection possible).
     *                                 String form runs via `/bin/sh -c` for pipelines/redirection; never interpolate
     *                                 untrusted input into it, or you have a shell-injection hole.
     */
    public function __construct(private readonly array|string $cmd) {}

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /** Which stream carries progress info: 'stdout' | 'stderr' (pv -n uses stderr). */
    public function from(string $stream): self
    {
        if ('stdout' !== $stream && 'stderr' !== $stream) {
            throw new InvalidArgumentException(sprintf("Unknown stream '%s', expected one of: stdout, stderr", $stream));
        }
        $this->watch = $stream;

        return $this;
    }

    /** Return 0-100 to drive the bar, null to just keep animating. */
    public function parse(callable $parser): self
    {
        $this->parser = $parser;

        return $this;
    }

    /** Observe every line (both streams) e.g. to ->set() fields on the live line. */
    public function onLine(callable $cb): self
    {
        $this->onLine = $cb;

        return $this;
    }

    /** Provide a pre-configured Live (custom columns, stream, theme...). */
    public function live(Live $live): self
    {
        $this->live = $live;

        return $this;
    }

    public function run(): int
    {
        $live = $this->live ?? $this->defaultLive();
        $live->start();

        $spec = [
            0 => ['file', \PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        // @ suppresses the PHP warning when the program cannot be spawned; the
        // false return is handled explicitly below.
        $proc = @proc_open($this->cmd, $spec, $pipes);
        if (!is_resource($proc)) {
            return $this->failedToStart($live);
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $partial = ['stdout' => '', 'stderr' => ''];
        $exitCode = null;

        // A throwing parse()/onLine() callback fails the live line; the finally keeps
        // the child process and its pipes from leaking.
        try {
            while (true) {
                $read = [];
                if (!feof($pipes[1])) {
                    $read[] = $pipes[1];
                }
                if (!feof($pipes[2])) {
                    $read[] = $pipes[2];
                }
                if ([] === $read) {
                    usleep(20000);
                } else {
                    $w = null;
                    $e = null;
                    @stream_select($read, $w, $e, 0, 80000);
                    foreach ($read as $r) {
                        $name = $r === $pipes[1] ? 'stdout' : 'stderr';
                        $data = (string) fread($r, 65536);
                        if ('' === $data) {
                            continue;
                        }
                        $this->{$name} .= $data;
                        if (strlen($this->{$name}) > self::CAPTURE_TAIL) {
                            // Keep only the tail: enough to diagnose a failure, bounded memory.
                            $this->{$name} = substr($this->{$name}, -self::CAPTURE_TAIL);
                        }
                        $partial[$name] .= $data;
                        // rsync & friends update in place via \r -- treat \r like \n.
                        $lines = preg_split('/\r\n|\r|\n/', $partial[$name]) ?: [];
                        $partial[$name] = array_pop($lines) ?? '';
                        // A process emitting no line terminator must not grow $partial without bound.
                        // Flush the first MAX_LINE bytes as a line, but keep the remainder buffered
                        // so nothing between the cut and the buffer end is lost.
                        if (strlen($partial[$name]) > self::MAX_LINE) {
                            $this->handleLine($live, $name, substr($partial[$name], 0, self::MAX_LINE));
                            $partial[$name] = substr($partial[$name], self::MAX_LINE);
                        }
                        foreach ($lines as $line) {
                            $this->handleLine($live, $name, $line);
                        }
                    }
                }

                $live->tick();

                $status = proc_get_status($proc);
                if (!$status['running']) {
                    $exitCode ??= $status['exitcode'];
                    if ([] === $read) {
                        break;
                    }
                }
            }

            foreach (['stdout', 'stderr'] as $name) {
                if ('' !== $partial[$name]) {
                    $this->handleLine($live, $name, $partial[$name]);
                }
            }
        } catch (Throwable $e) {
            $live->fail();

            throw $e;
        } finally {
            // $proc is still open here (proc_close runs only below): terminate the
            // child if we are unwinding while it is still alive, then close handles.
            if (proc_get_status($proc)['running']) {
                proc_terminate($proc);
            }
            foreach ([$pipes[1], $pipes[2]] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_close($proc);
        }

        // $exitCode is guaranteed set: the loop only breaks after reading a finished status.
        if (0 === $exitCode) {
            $live->finish();
        } else {
            $live->fail(('' !== $this->label ? $this->label.' ' : '')."failed (exit {$exitCode})");
        }

        return $exitCode;
    }

    /**
     * @codeCoverageIgnore proc_open returns false only in rare, platform-specific
     * conditions (e.g. a malformed spec); it is not deterministically
     * reproducible across the supported PHP versions -- on Linux a missing
     * binary still yields a resource whose child exits 127.
     */
    private function failedToStart(Live $live): int
    {
        $live->fail('failed to start process');

        return 1;
    }

    /** The Live used when the caller did not supply one via ->live(). */
    private function defaultLive(): Live
    {
        return null !== $this->parser
            ? Live::bar(100.0, $this->label)->columns('label', 'bar', 'percent', 'fields', 'elapsed')
            : Live::spinner($this->label);
    }

    private function handleLine(Live $live, string $stream, string $line): void
    {
        if ('' === $line) {
            return;
        }
        if (null !== $this->onLine) {
            ($this->onLine)($live, $stream, $line);
        }
        if (null !== $this->parser && $stream === $this->watch) {
            $pct = ($this->parser)($line);
            if (null !== $pct) {
                $live->progress(max(0.0, min(100.0, (float) $pct)));
            }
        }
    }
}
