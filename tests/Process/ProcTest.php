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

namespace KonradMichalik\PhpProgress\Tests\Process;

use Closure;
use InvalidArgumentException;
use KonradMichalik\PhpProgress\{Live, Progress, Status};
use KonradMichalik\PhpProgress\Process\Proc;
use KonradMichalik\PhpProgress\Support\Text;
use KonradMichalik\PhpProgress\Terminal\Ansi;
use KonradMichalik\PhpProgress\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;

use function strlen;

final class ProcTest extends TestCase
{
    public function testParsesPercentFromChildOutput(): void
    {
        [$stream, $read] = $this->memStream();
        $live = $this->barLive($stream);
        $code = Progress::process(['bash', '-c', 'for i in 10 35 60 85 100; do echo "$i% done"; sleep 0.02; done'])
            ->parse(static fn (string $l): ?float => preg_match('/^(\d+)%/', $l, $m) ? (float) $m[1] : null)
            ->live($live)
            ->run();
        self::assertSame(0, $code);
        $frames = $this->frames($read());
        self::assertStringContainsString('100%', (string) end($frames));
    }

    public function testFailureStateRendersIcon(): void
    {
        [$stream, $read] = $this->memStream();
        $live = Live::spinner('doomed')->to($stream)->caps($this->tty(60))->handleSignals(false)->fps(1000.0);
        $code = Progress::process(['bash', '-c', 'echo boom >&2; exit 3'])->live($live)->run();
        self::assertSame(3, $code);
        self::assertStringContainsString('✖', Text::stripAnsi($read()));
    }

    public function testStringFormRunsViaShell(): void
    {
        [$stream, $read] = $this->memStream();
        $live = $this->barLive($stream);
        $code = Progress::process('echo 77%')
            ->parse(static fn (string $l): ?float => preg_match('/(\d+)%/', $l, $m) ? (float) $m[1] : null)
            ->live($live)
            ->run();
        self::assertSame(0, $code);
        self::assertStringContainsString('77%', implode("\n", $this->frames($read())));
    }

    public function testWatchStderr(): void
    {
        [$stream, $read] = $this->memStream();
        $live = $this->barLive($stream);
        $code = Progress::process(['bash', '-c', 'echo 30% >&2; sleep 0.02'])
            ->from('stderr')
            ->parse(static fn (string $l): ?float => preg_match('/(\d+)%/', $l, $m) ? (float) $m[1] : null)
            ->live($live)
            ->run();
        self::assertSame(0, $code);
        self::assertStringContainsString('30%', implode("\n", $this->frames($read())));
    }

    public function testOnLineObservesLines(): void
    {
        [$stream, $read] = $this->memStream();
        $live = Live::spinner('x')->to($stream)->caps($this->tty(60))->handleSignals(false)->fps(1000.0);
        $seen = [];
        Progress::process(['bash', '-c', 'echo hello; echo world'])
            ->onLine(static function (Live $l, string $s, string $line) use (&$seen): void {
                $seen[] = $line;
            })
            ->live($live)
            ->run();
        self::assertContains('hello', $seen);
        self::assertContains('world', $seen);
    }

    public function testCaptureBufferIsBounded(): void
    {
        [$stream] = $this->memStream();
        $live = $this->barLive($stream);
        $proc = Progress::process(['bash', '-c', 'head -c 200000 /dev/zero | tr "\0" "A"']);
        $code = $proc->live($live)->run();
        self::assertSame(0, $code);
        self::assertLessThanOrEqual(65536, strlen($proc->stdout));
    }

    public function testUnterminatedOverflowRemainderIsPreserved(): void
    {
        [$stream] = $this->memStream();
        $live = Live::spinner('x')->to($stream)->caps($this->tty(60))->handleSignals(false)->fps(1000.0);
        $seen = '';
        Progress::process(['bash', '-c', 'printf "%1048576s" "" | tr " " A; printf "MARKER"; printf "%80s" "" | tr " " B; printf "\n"'])
            ->onLine(static function (Live $l, string $s, string $line) use (&$seen): void {
                $seen .= $line;
            })
            ->live($live)
            ->run();
        self::assertStringContainsString('MARKER', $seen);
    }

    /** @return array<string, array{Closure(Proc): Proc}> */
    public static function throwingCallbacks(): array
    {
        $boom = static fn (): never => throw new RuntimeException('boom');

        return [
            'parse' => [static fn (Proc $p): Proc => $p->parse($boom)],
            'onLine' => [static fn (Proc $p): Proc => $p->onLine($boom)],
        ];
    }

    /** @param Closure(Proc): Proc $attach */
    #[DataProvider('throwingCallbacks')]
    public function testThrowingCallbackFailsTheLiveLineBeforePropagating(Closure $attach): void
    {
        [$stream, $read] = $this->memStream();
        $live = $this->barLive($stream);
        try {
            // exec: the child is the sleeping process itself, so terminating it ends the test promptly.
            $attach(Progress::process(['bash', '-c', 'echo 1%; exec sleep 30']))->live($live)->run();
            self::fail('exception expected');
        } catch (RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        }

        self::assertSame(Status::Failure, $live->task()->status);
        self::assertStringEndsWith(Ansi::SHOW_CURSOR, $read(), 'cursor restored before the exception left run()');
    }

    public function testLabelIsUsedForDefaultLive(): void
    {
        $proc = Progress::process(['true'])->label('rsync media');
        $method = new ReflectionMethod(Proc::class, 'defaultLive');
        $live = $method->invoke($proc);
        self::assertInstanceOf(Live::class, $live);
    }

    public function testDefaultLiveBarWhenParserSet(): void
    {
        $proc = Progress::process(['true'])->parse(static fn (): ?float => null);
        $method = new ReflectionMethod(Proc::class, 'defaultLive');
        self::assertInstanceOf(Live::class, $method->invoke($proc));
    }

    public function testBlankChildLinesAreSkipped(): void
    {
        [$stream, $read] = $this->memStream();
        $live = Live::spinner('x')->to($stream)->caps($this->tty(60))->handleSignals(false)->fps(1000.0);
        $seen = [];
        Progress::process(['bash', '-c', 'echo; echo kept'])
            ->onLine(static function (Live $l, string $s, string $line) use (&$seen): void {
                $seen[] = $line; // handleLine returns early on '' so blanks never reach here
            })
            ->live($live)
            ->run();
        self::assertContains('kept', $seen);
        self::assertNotContains('', $seen);
    }

    public function testUnknownWatchStreamThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown stream 'stdrr', expected one of: stdout, stderr");
        Progress::process(['true'])->from('stdrr');
    }

    /** @param resource $stream */
    private function barLive($stream): Live
    {
        return Live::bar(100.0, 'proc')->columns('label', 'bar', 'percent')
            ->to($stream)->caps($this->tty(60))->handleSignals(false)->fps(1000.0);
    }
}
