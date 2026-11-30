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

namespace KonradMichalik\PhpProgress;

use KonradMichalik\PhpProgress\Style\Theme;
use KonradMichalik\PhpProgress\Terminal\Capabilities;

/** Per-render context: wall clock drives all animation, never the progress value. */
final class Frame
{
    public function __construct(
        public readonly float $nowMs,
        public readonly int $width,
        public readonly Capabilities $caps,
        public readonly Theme $theme,
    ) {}

    public function colored(): bool
    {
        return 'none' !== $this->caps->colors;
    }
}
