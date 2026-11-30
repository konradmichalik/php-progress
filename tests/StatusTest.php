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

use KonradMichalik\PhpProgress\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StatusTest extends TestCase
{
    #[DataProvider('finishedProvider')]
    public function testFinished(Status $status, bool $finished): void
    {
        self::assertSame($finished, $status->finished());
    }

    /** @return list<array{Status, bool}> */
    public static function finishedProvider(): array
    {
        return [
            [Status::Idle, false],
            [Status::Running, false],
            [Status::Success, true],
            [Status::Failure, true],
            [Status::Warning, true],
            [Status::Stopped, true],
        ];
    }
}
