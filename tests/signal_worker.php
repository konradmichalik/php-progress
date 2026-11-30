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

// Worker for the SIGINT/SIGTERM regression test. Starts a live bar with
// simulated TTY caps, signals readiness via $argv[2], then spins until a
// signal arrives. php-progress's handler must restore the cursor and re-raise.

require __DIR__.'/../vendor/autoload.php';

use KonradMichalik\PhpProgress\Live;
use KonradMichalik\PhpProgress\Terminal\Capabilities;

$args = $_SERVER['argv'] ?? [];
if (!is_array($args) || !isset($args[1], $args[2]) || !is_string($args[1]) || !is_string($args[2])) {
    fwrite(\STDERR, "usage: signal_worker.php <output file> <ready file> [app-handler|ignore]\n");
    exit(2);
}
$outFile = $args[1];
$readyFile = $args[2];
$mode = $args[3] ?? '';

// Optional mode 'app-handler' or 'ignore': simulates an application that
// owns SIGINT before the live line starts.
if ('app-handler' === $mode) {
    pcntl_async_signals(true);
    pcntl_signal(\SIGINT, static function () use ($readyFile): void {
        file_put_contents($readyFile, 'app-handler');
        exit(0);
    });
} elseif ('ignore' === $mode) {
    pcntl_signal(\SIGINT, \SIG_IGN);
}

$out = fopen($outFile, 'w') ?: throw new RuntimeException('cannot open '.$outFile);
$caps = new Capabilities(true, 80, 'truecolor', true);
$bar = Live::bar(1000, 'interruptible')->to($out)->caps($caps)->start();

file_put_contents($readyFile, 'ready');

// Ends on its own once the test removes the ready file, so an orphaned worker cannot spin forever.
$i = 0;
while (is_file($readyFile)) {
    clearstatcache();
    usleep(5000);
    $bar->progress($i++ % 1000);
}
