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

enum Status: string
{
    case Idle = 'idle';
    case Running = 'running';
    case Success = 'success';
    case Failure = 'failure';
    case Warning = 'warning';
    case Stopped = 'stopped';

    public function finished(): bool
    {
        return self::Idle !== $this && self::Running !== $this;
    }
}
