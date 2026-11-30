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

/** The one segment that absorbs remaining width (the bar). */
interface FlexSegment extends Segment
{
    public function minWidth(): int;

    public function renderFlex(Task $task, Frame $frame, int $width): Chunk;
}
