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

namespace KonradMichalik\PhpProgress\Tests\Segment;

use KonradMichalik\PhpProgress\Segment\BarSegment;
use KonradMichalik\PhpProgress\{Status, Task};
use KonradMichalik\PhpProgress\Style\Theme;
use KonradMichalik\PhpProgress\Support\Text;
use KonradMichalik\PhpProgress\Terminal\Ansi;
use KonradMichalik\PhpProgress\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class BarSegmentTest extends TestCase
{
    public function testMetadata(): void
    {
        $seg = new BarSegment();
        self::assertSame('bar', $seg->key());
        self::assertSame(100, $seg->priority());
        self::assertFalse($seg->canDegrade(0));
        self::assertSame(6, $seg->minWidth());
    }

    public function testRenderUsesMinWidth(): void
    {
        // The Segment (non-flex) render() draws at minWidth.
        $task = new Task(100.0);
        $task->setProgress(50.0, 0.0);
        $chunk = (new BarSegment())->render($task, $this->frame(colors: 'none'), 0);
        self::assertSame(6, Text::width($chunk->plain));
    }

    public function testDeterminateFillColored(): void
    {
        $task = new Task(100.0);
        $task->status = Status::Running;
        $task->setProgress(50.0, 0.0);
        $chunk = (new BarSegment())->renderFlex($task, $this->frame(colors: 'truecolor', nowMs: 500.0), 20);
        self::assertSame(20, Text::width($chunk->plain));
        self::assertNotNull($chunk->styled);
    }

    public function testDeterminateFill256AndBasicDepths(): void
    {
        $task = new Task(100.0);
        $task->status = Status::Running;
        $task->setProgress(30.0, 0.0);
        foreach (['256', 'basic'] as $depth) {
            $chunk = (new BarSegment())->renderFlex($task, $this->frame(colors: $depth), 16);
            self::assertSame(16, Text::width($chunk->plain));
            self::assertNotNull($chunk->styled);
        }
    }

    public function testIndeterminatePulse(): void
    {
        $task = new Task(null);
        $task->status = Status::Running;
        $chunk = (new BarSegment())->renderFlex($task, $this->frame(colors: 'truecolor', nowMs: 300.0), 20);
        self::assertSame(20, Text::width($chunk->plain));
    }

    public function testIndeterminatePulseMonochrome(): void
    {
        $task = new Task(null);
        $task->status = Status::Running;
        $chunk = (new BarSegment())->renderFlex($task, $this->frame(colors: 'none', nowMs: 300.0), 20);
        self::assertSame(20, Text::width($chunk->plain));
        self::assertNull($chunk->styled);
    }

    public function testTrackIsDrawnWithOneColourSequence(): void
    {
        $task = new Task(100.0);
        $task->setProgress(43.7, 0.0);
        $theme = new Theme(shimmer: false);
        $chunk = (new BarSegment())->renderFlex($task, $this->frame(colors: 'truecolor', theme: $theme), 40);

        $muted = Ansi::fg(Ansi::hex($theme->muted), 'truecolor');
        self::assertSame(1, substr_count((string) $chunk->styled, $muted));
    }

    /** @return array<string, array{string, bool}> */
    public static function depthsAndModes(): array
    {
        $cases = [];
        foreach (['truecolor', '256', 'basic'] as $depth) {
            $cases["{$depth} determinate"] = [$depth, true];
            $cases["{$depth} pulse"] = [$depth, false];
        }

        return $cases;
    }

    #[DataProvider('depthsAndModes')]
    public function testNoColourSequenceRepeatsItsPredecessor(string $depth, bool $determinate): void
    {
        $task = new Task($determinate ? 100.0 : null);
        $task->status = Status::Running;
        $task->setProgress(43.7, 0.0);
        $chunk = (new BarSegment())->renderFlex($task, $this->frame(colors: $depth, nowMs: 1500.0), 40);

        preg_match_all('/\e\[[0-9;]*m/', (string) $chunk->styled, $m);
        foreach ($m[0] as $i => $sgr) {
            if ($i > 0) {
                self::assertNotSame($m[0][$i - 1], $sgr, 'redundant repeat of '.json_encode($sgr));
            }
        }
        self::assertSame($chunk->plain, Text::stripAnsi((string) $chunk->styled));
        self::assertStringEndsWith(Ansi::RESET, (string) $chunk->styled);
    }
}
