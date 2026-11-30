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
use KonradMichalik\PhpProgress\Support\Text;
use KonradMichalik\PhpProgress\Terminal\Ansi;

use function sprintf;

final class RateSegment implements Segment
{
    public function key(): string
    {
        return 'rate';
    }

    public function priority(): int
    {
        return 40;
    }

    public function canDegrade(int $level): bool
    {
        return false;
    }

    public function render(Task $task, Frame $frame, int $level): ?Chunk
    {
        $rate = $task->rate->rate();
        if (null === $rate) {
            return null;
        }
        $plain = 'bytes' === $task->unit
            ? Text::bytes($rate).'/s'
            : ($rate >= 100 ? sprintf('%d it/s', (int) $rate) : sprintf('%.1f it/s', $rate));
        $styled = $frame->colored() ? Ansi::DIM.$plain.Ansi::RESET : null;

        return new Chunk($plain, $styled);
    }
}
