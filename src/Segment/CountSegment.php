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
use function strlen;

final class CountSegment implements Segment
{
    public function key(): string
    {
        return 'count';
    }

    public function priority(): int
    {
        return 50;
    }

    public function canDegrade(int $level): bool
    {
        return false;
    }

    public function render(Task $task, Frame $frame, int $level): ?Chunk
    {
        if (null === $task->total) {
            return null;
        }
        if ('bytes' === $task->unit) {
            $plain = Text::bytes($task->completed).'/'.Text::bytes($task->total);
        } else {
            $digits = strlen((string) (int) $task->total);
            $plain = sprintf("%{$digits}d/%d", (int) $task->completed, (int) $task->total);
        }
        $styled = $frame->colored() ? Ansi::DIM.$plain.Ansi::RESET : null;

        return new Chunk($plain, $styled);
    }
}
