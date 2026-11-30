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

namespace KonradMichalik\PhpProgress\Tests;

use PHPUnit\Framework\TestCase;

use function assert;
use function function_exists;
use function is_string;

/**
 * The SIGINT/SIGTERM handling cannot be exercised in-process (the handler
 * re-raises the signal to preserve the 128+signo exit code, which would kill the
 * test runner). It is validated end-to-end in a real child process instead.
 */
final class SignalTest extends TestCase
{
    protected function setUp(): void
    {
        if (!function_exists('pcntl_signal') || !function_exists('posix_kill') || 0 === stripos(\PHP_OS, 'WIN')) {
            self::markTestSkipped('pcntl/posix unavailable or Windows');
        }
    }

    public function testSigintRestoresCursorAndReRaises(): void
    {
        $r = $this->interruptWorker(null);

        self::assertTrue($r['signaled'], 'worker terminated by a signal');
        self::assertSame(\SIGINT, $r['termsig'], 'terminated by re-raised SIGINT');
        self::assertStringContainsString("\e[?25h", $r['output'], 'cursor restored');
        self::assertStringContainsString("\e]9;4;0;0\x07", $r['output'], 'taskbar progress cleared');
        self::assertStringContainsString("\e[?25h", substr($r['output'], -12), 'restore is at the very end');
    }

    public function testExistingApplicationHandlerIsKept(): void
    {
        $r = $this->interruptWorker('app-handler');

        self::assertFalse($r['signaled'], 'application handler exited normally');
        self::assertSame(0, $r['exitcode']);
        self::assertSame('app-handler', $r['marker'], 'application handler ran');
        self::assertStringContainsString("\e[?25h", $r['output'], 'shutdown function still restores the cursor');
    }

    public function testSignalIgnoredFromPhpIsKept(): void
    {
        $r = $this->interruptWorker('ignore', terminateAfterwards: true);

        self::assertStringContainsString("\e[?25l", $r['output'], 'worker started the live line');
        self::assertTrue($r['stillRunning'], 'worker survived SIGINT');
        self::assertFalse($r['stoppedBySigint'], 'SIGINT stayed ignored');
    }

    /**
     * Runs signal_worker.php in a real child process and sends it SIGINT, since the
     * handler cannot be exercised in-process.
     *
     * @return array{signaled: bool, termsig: int, exitcode: int, output: string, marker: string, stoppedBySigint: bool, stillRunning: bool}
     */
    private function interruptWorker(?string $mode, bool $terminateAfterwards = false): array
    {
        $out = tempnam(sys_get_temp_dir(), 'phpprogress_sig_out_');
        $ready = tempnam(sys_get_temp_dir(), 'phpprogress_sig_rdy_');
        assert(is_string($out) && is_string($ready));
        @unlink($ready);

        // Array form runs php directly (no /bin/sh wrapper), so the pid is the PHP
        // process and a plain SIGINT reaches php-progress's handler.
        $proc = proc_open(
            array_filter(['php', __DIR__.'/signal_worker.php', $out, $ready, $mode]),
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($proc);
        $pid = proc_get_status($proc)['pid'];

        for ($i = 0; $i < 200 && !is_file($ready); ++$i) {
            usleep(10000);
        }
        usleep(100000);

        posix_kill($pid, \SIGINT);

        $deadline = microtime(true) + ($terminateAfterwards ? 0.5 : 3.0);
        do {
            $st = proc_get_status($proc);
            usleep(20000);
        } while ($st['running'] && microtime(true) < $deadline);

        $stoppedBySigint = !$st['running'] && $st['signaled'] && \SIGINT === $st['termsig'];
        $stillRunning = $st['running'];
        if ($stillRunning) {
            posix_kill($pid, \SIGKILL);
            usleep(50000);
        }

        $result = [
            'signaled' => $st['signaled'],
            'termsig' => $st['termsig'],
            'exitcode' => $st['exitcode'],
            'output' => (string) @file_get_contents($out),
            'marker' => (string) @file_get_contents($ready),
            'stoppedBySigint' => $stoppedBySigint,
            'stillRunning' => $stillRunning,
        ];
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        @proc_close($proc);
        @unlink($out);
        @unlink($ready);

        return $result;
    }
}
