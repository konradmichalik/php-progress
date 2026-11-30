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

namespace KonradMichalik\PhpProgress\Render;

use KonradMichalik\PhpProgress\{Frame, Task};

/**
 * A segment is a pure function (Task, Frame) -> Chunk.
 * Layout may raise its degrade $level under width pressure before dropping it.
 */
interface Segment
{
    public function key(): string;

    /** Higher survives longer. >= 95 is never dropped (may still degrade). */
    public function priority(): int;

    /** Whether one more degrade level exists beyond $level. */
    public function canDegrade(int $level): bool;

    /** Null = segment absent this frame (its separator collapses too). */
    public function render(Task $task, Frame $frame, int $level): ?Chunk;
}
