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

namespace KonradMichalik\PhpProgress\Tests;

use KonradMichalik\PhpProgress\Frame;
use KonradMichalik\PhpProgress\Style\Theme;
use KonradMichalik\PhpProgress\Terminal\Capabilities;
use PHPUnit\Framework\TestCase;

final class FrameTest extends TestCase
{
    public function testColoredWhenColorDepthPresent(): void
    {
        $frame = new Frame(0.0, 80, new Capabilities(true, 80, 'truecolor', true), new Theme());
        self::assertTrue($frame->colored());
    }

    public function testNotColoredWhenDepthNone(): void
    {
        $frame = new Frame(0.0, 80, new Capabilities(true, 80, 'none', true), new Theme());
        self::assertFalse($frame->colored());
    }
}
