<?php

declare(strict_types=1);

namespace KonradMichalik\PhpProgress\Tests\Style;

use KonradMichalik\PhpProgress\Style\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeTest extends TestCase
{
    public function testDefaultsAreUnicode(): void
    {
        $theme = new Theme();
        self::assertSame('█', $theme->doneChar);
        self::assertSame('─', $theme->trackChar);
        self::assertNotSame([], $theme->eighths);
        self::assertTrue($theme->shimmer);
        self::assertSame('✔', $theme->iconSuccess);
    }

    public function testAsciiFallback(): void
    {
        $theme = Theme::ascii();
        self::assertSame('#', $theme->doneChar);
        self::assertSame('-', $theme->trackChar);
        self::assertSame([], $theme->eighths);
        self::assertFalse($theme->shimmer);
        self::assertSame('OK', $theme->iconSuccess);
        self::assertSame('FAIL', $theme->iconFailure);
    }

    private const COLOUR_FIELDS = ['gradientFrom', 'gradientTo', 'accent', 'good', 'bad', 'warn', 'muted'];

    /** @return array<string, array{string}> */
    public static function colourFields(): array
    {
        return array_combine(self::COLOUR_FIELDS, array_map(static fn (string $f): array => [$f], self::COLOUR_FIELDS));
    }

    #[DataProvider('colourFields')]
    public function testShortColourIsExpandedForEveryField(string $field): void
    {
        // Distinct values per field catch a constructor that normalises the wrong argument.
        $values = array_combine(
            self::COLOUR_FIELDS,
            ['#111', '#222', '#333', '#444', '#555', '#666', '#777'],
        );
        $theme = new Theme(...$values);

        self::assertSame('#' . str_repeat(substr($values[$field], 1, 1), 6), $theme->{$field});
    }

    #[DataProvider('colourFields')]
    public function testInvalidColourThrowsAtConstruction(string $field): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Theme(...[$field => 'grey']);
    }
}
