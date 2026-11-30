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

use KonradMichalik\PhpProgress\{Frame, Live, Task};
use KonradMichalik\PhpProgress\Render\{Chunk, Segment};
use KonradMichalik\PhpProgress\Terminal\Capabilities;

use function count;

/**
 * Display text is sanitized where it enters the task, so a segment that reads
 * the task directly (a custom one included) never sees control sequences.
 */
final class SanitizeBoundaryTest extends TestCase
{
    private const string HOSTILE = "evil\e]0;pwned\x07\e[2J\r\u{009b}2Jtext";
    private const string CLEAN = 'eviltext';

    public function testTaskConstructorSanitizesTheLabel(): void
    {
        self::assertSame(self::CLEAN, (new Task(10.0, self::HOSTILE))->label);
    }

    public function testClearFindsTheSanitizedKey(): void
    {
        $task = new Task();
        $task->set("k\e[2Jey", 'v', sticky: true);
        $task->set("k\e[2Jey", null);

        self::assertSame([], $task->fields());
        self::assertFalse($task->hasStickyFields());
    }

    public function testCustomSegmentSeesSanitizedLabelFieldsAndFinalText(): void
    {
        $spy = new class implements Segment {
            /** @var list<array{string, array<string, string>, ?string}> */
            public array $seen = [];

            public function key(): string
            {
                return 'spy';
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
                $this->seen[] = [$task->label, $task->fields(), $task->finalText];

                return null;
            }
        };

        [$stream] = $this->memStream();
        $live = Live::bar(10, self::HOSTILE)->columns($spy)->to($stream)->caps($this->tty(60))
            ->clock(new Clock())->handleSignals(false)->start();
        $live->set(self::HOSTILE, self::HOSTILE);
        $live->succeed(self::HOSTILE);

        [$label, $fields, $final] = $spy->seen[count($spy->seen) - 1];
        self::assertSame(self::CLEAN, $label);
        self::assertSame([self::CLEAN => self::CLEAN], $fields);
        self::assertSame(self::CLEAN, $final);
    }

    public function testNoHostileBytesReachATtyOrPlainOutput(): void
    {
        foreach ([$this->tty(80), new Capabilities(false, 80, 'none', true)] as $caps) {
            [$stream, $read] = $this->memStream();
            $live = Live::bar(10, self::HOSTILE)->to($stream)->caps($caps)->clock(new Clock())->handleSignals(false)
                ->start();
            $live->set(self::HOSTILE, self::HOSTILE);
            $live->text(self::HOSTILE);
            $live->succeed(self::HOSTILE);

            $raw = $read();
            self::assertStringNotContainsString('pwned', $raw);
            self::assertStringNotContainsString("\e[2J", $raw);
            self::assertStringNotContainsString("\u{009b}", $raw);
            self::assertStringContainsString(self::CLEAN, $raw);
        }
    }
}
