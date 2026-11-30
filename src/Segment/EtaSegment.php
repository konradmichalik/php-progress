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

final class EtaSegment implements Segment
{
    public function key(): string
    {
        return 'eta';
    }

    public function priority(): int
    {
        return 45;
    }

    public function canDegrade(int $level): bool
    {
        return false;
    }

    public function render(Task $task, Frame $frame, int $level): ?Chunk
    {
        if ($task->status->finished()) {
            return null;
        }
        $eta = $task->rate->eta($task->total, $task->completed);
        if (null === $eta) {
            return null;
        }
        $plain = 'eta '.Text::duration($eta);
        $styled = $frame->colored() ? Ansi::DIM.$plain.Ansi::RESET : null;

        return new Chunk($plain, $styled);
    }
}
