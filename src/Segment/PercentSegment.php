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

use KonradMichalik\PhpProgress\{Frame, Task};
use KonradMichalik\PhpProgress\Render\{Chunk, Segment};
use KonradMichalik\PhpProgress\Terminal\Ansi;

use function sprintf;

final class PercentSegment implements Segment
{
    public function key(): string
    {
        return 'percent';
    }

    public function priority(): int
    {
        return 95;
    }

    public function canDegrade(int $level): bool
    {
        return false;
    }

    public function render(Task $task, Frame $frame, int $level): ?Chunk
    {
        $frac = $task->fraction();
        if (null === $frac) {
            return null;
        }
        // Fixed 4-char width so the bar never shifts when crossing 9% -> 10% -> 100%.
        $plain = sprintf('%3d%%', (int) floor($frac * 100));
        $styled = $frame->colored()
            ? Ansi::BOLD.Ansi::fg(Ansi::hex($frame->theme->accent), $frame->caps->colors).$plain.Ansi::RESET
            : null;

        return new Chunk($plain, $styled);
    }
}
