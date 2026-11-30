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

use Closure;
use InvalidArgumentException;
use KonradMichalik\PhpProgress\Live;
use KonradMichalik\PhpProgress\Segment\LabelSegment;
use KonradMichalik\PhpProgress\Style\Theme;
use KonradMichalik\PhpProgress\Terminal\Capabilities;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

final class LiveConfigurationTest extends TestCase
{
    public function testUnknownColumnNameThrowsAndListsValidOnes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown column 'percnt', expected one of: label, bar, percent");
        Live::bar(10)->columns('label', 'bar', 'percnt');
    }

    public function testCustomSegmentColumnsStayValid(): void
    {
        [$stream, $read] = $this->memStream();
        $live = Live::bar(10, 'custom-label')->columns('bar', new LabelSegment())
            ->to($stream)->caps($this->tty(80))->clock(new Clock())->handleSignals(false)
            ->start();
        $live->finish();

        self::assertStringContainsString('custom-label', $read());
    }

    public function testEveryAcceptedColumnNameBuildsASegment(): void
    {
        [$stream, $read] = $this->memStream();
        $live = Live::bar(10, 'x')
            ->columns('label', 'bar', 'percent', 'count', 'fields', 'rate', 'eta', 'elapsed', 'spinner')
            ->to($stream)->caps($this->tty(120))->clock(new Clock())->handleSignals(false)
            ->start();
        $live->finish();

        self::assertNotSame('', $read());
    }

    public function testUnknownUnitThrowsAndListsValidOnes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown unit 'byte', expected one of: it, bytes");
        Live::bar(10)->unit('byte');
    }

    /** @return array<string, array{Closure(Live): mixed}> */
    public static function setupCalls(): array
    {
        return [
            'to' => [static fn (Live $l): Live => $l->to(\STDERR)],
            'columns' => [static fn (Live $l): Live => $l->columns('label')],
            'theme' => [static fn (Live $l): Live => $l->theme(new Theme())],
            'fps' => [static fn (Live $l): Live => $l->fps(5)],
            'barWidth' => [static fn (Live $l): Live => $l->barWidth(20)],
            'expand' => [static fn (Live $l): Live => $l->expand()],
            'transient' => [static fn (Live $l): Live => $l->transient()],
            'handleSignals' => [static fn (Live $l): Live => $l->handleSignals(false)],
            'unit' => [static fn (Live $l): Live => $l->unit('bytes')],
            'style' => [static fn (Live $l): Live => $l->style('star')],
            'frames' => [static fn (Live $l): Live => $l->frames(['a', 'b'])],
            'spinnerFn' => [static fn (Live $l): Live => $l->spinnerFn(static fn (): string => 'x')],
            'color' => [static fn (Live $l): Live => $l->color('#fff')],
            'taskbar' => [static fn (Live $l): Live => $l->taskbar(false)],
            'caps' => [static fn (Live $l): Live => $l->caps(new Capabilities(true, 80, 'none', true))],
            'clock' => [static fn (Live $l): Live => $l->clock(static fn (): float => 0.0)],
        ];
    }

    /** @param Closure(Live): mixed $call */
    #[DataProvider('setupCalls')]
    public function testSetupAfterStartThrows(Closure $call): void
    {
        [$stream] = $this->memStream();
        $live = $this->bar(10.0, 'x', 60, new Clock(), $stream)->start();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must be called before the live line starts');
        try {
            $call($live);
        } finally {
            $live->stop();
        }
    }

    public function testRuntimeMethodsStillWorkAfterStart(): void
    {
        [$stream] = $this->memStream();
        $live = $this->bar(10.0, 'x', 60, new Clock(), $stream)->start();

        $live->total(20.0)->advance(2)->set('k', 'v')->text('y')->clear('k')->println('log');
        $live->finish();

        self::assertSame(20.0, $live->task()->total);
    }

    public function testAutoStartAlsoLocksSetup(): void
    {
        [$stream] = $this->memStream();
        $live = $this->bar(10.0, 'x', 60, new Clock(), $stream);
        $live->advance();

        $this->expectException(LogicException::class);
        try {
            $live->fps(5);
        } finally {
            $live->stop();
        }
    }

    /** @param resource $stream */
    private function bar(float $total, string $label, int $width, Clock $clock, $stream): Live
    {
        return Live::bar($total, $label)
            ->to($stream)->caps($this->tty($width))->clock($clock)->handleSignals(false);
    }
}
