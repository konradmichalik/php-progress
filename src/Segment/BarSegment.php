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

namespace KonradMichalik\PhpProgress\Segment;

use KonradMichalik\PhpProgress\{Frame, Status, Task};
use KonradMichalik\PhpProgress\Render\{Chunk, FlexSegment};
use KonradMichalik\PhpProgress\Terminal\Ansi;

/**
 * Sub-cell smooth bar: full blocks + 1/8 partials, truecolor gradient,
 * wall-clock shimmer. Falls back to a travelling pulse when total is unknown.
 */
final class BarSegment implements FlexSegment
{
    public function key(): string
    {
        return 'bar';
    }

    public function priority(): int
    {
        return 100;
    }

    public function canDegrade(int $level): bool
    {
        return false;
    }

    public function minWidth(): int
    {
        return 6;
    }

    public function render(Task $task, Frame $frame, int $level): Chunk
    {
        return $this->renderFlex($task, $frame, $this->minWidth());
    }

    public function renderFlex(Task $task, Frame $frame, int $width): Chunk
    {
        $frac = $task->fraction();
        if (null === $frac) {
            return $this->pulse($task, $frame, $width);
        }

        $th = $frame->theme;
        $depth = $frame->caps->colors;
        $colored = $frame->colored();
        $from = Ansi::hex($th->gradientFrom);
        $to = Ansi::hex($th->gradientTo);
        $mutedRgb = Ansi::hex($th->muted);
        $white = [255, 255, 255];

        $exact = $frac * $width;
        $full = (int) floor($exact);
        $eighth = [] !== $th->eighths ? (int) floor(($exact - $full) * 8) : 0;

        $shimmer = $th->shimmer && $colored && Status::Running === $task->status && $frac < 1.0;
        $shimmerPos = fmod($frame->nowMs / 16.0, $width + 24.0) - 12.0;

        $plain = '';
        $cells = [];
        for ($i = 0; $i < $width; ++$i) {
            if ($i < $full || ($i === $full && $eighth > 0)) {
                $ch = $i < $full ? $th->doneChar : $th->eighths[$eighth - 1];
                $plain .= $ch;
                if ($colored) {
                    $rgb = Ansi::mix($from, $to, $width > 1 ? $i / ($width - 1) : 0.0);
                    if ($shimmer) {
                        $d = $i - $shimmerPos;
                        $boost = exp(-($d * $d) / 9.0) * 0.55;
                        if ($boost > 0.02) {
                            $rgb = Ansi::mix($rgb, $white, $boost);
                        }
                    }
                    $cells[] = [Ansi::fg($rgb, $depth), $ch];
                }
            } else {
                $plain .= $th->trackChar;
                if ($colored) {
                    $cells[] = [Ansi::fg($mutedRgb, $depth), $th->trackChar];
                }
            }
        }

        return new Chunk($plain, $colored ? self::style($cells) : null);
    }

    private function pulse(Task $task, Frame $frame, int $width): Chunk
    {
        $th = $frame->theme;
        $depth = $frame->caps->colors;
        $colored = $frame->colored();
        $accent = Ansi::hex($th->accent);
        $mutedRgb = Ansi::hex($th->muted);

        $tail = max(4.0, $width / 4.0);
        $pos = Status::Running === $task->status
            ? fmod($frame->nowMs / 22.0, (float) $width)
            : 0.0;

        $plain = '';
        $cells = [];
        for ($i = 0; $i < $width; ++$i) {
            $d = fmod($pos - $i + $width, (float) $width);
            $t = 1.0 - min(1.0, $d / $tail);
            if ($t > 0.05) {
                $plain .= $th->doneChar;
                if ($colored) {
                    $rgb = Ansi::mix($mutedRgb, $accent, $t);
                    $cells[] = [Ansi::fg($rgb, $depth), $th->doneChar];
                }
            } else {
                $plain .= $th->trackChar;
                if ($colored) {
                    $cells[] = [Ansi::fg($mutedRgb, $depth), $th->trackChar];
                }
            }
        }

        return new Chunk($plain, $colored ? self::style($cells) : null);
    }

    /**
     * Write a colour sequence only where it differs from the previous cell: track
     * runs and cells that quantise to the same colour otherwise cost bytes over SSH.
     *
     * @param list<array{string, string}> $cells colour sequence and character
     */
    private static function style(array $cells): string
    {
        $out = '';
        $last = null;
        foreach ($cells as [$sgr, $char]) {
            if ($sgr !== $last) {
                $out .= $sgr;
                $last = $sgr;
            }
            $out .= $char;
        }

        return $out.Ansi::RESET;
    }
}
