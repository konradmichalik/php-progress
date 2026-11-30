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

namespace KonradMichalik\PhpProgress\Terminal;

use function function_exists;

final class Capabilities
{
    public function __construct(
        public readonly bool $tty,
        public readonly int $width,
        public readonly string $colors,   // 'truecolor' | '256' | 'basic' | 'none'
        public readonly bool $unicode,
    ) {}

    /** @param resource $stream */
    public static function detect($stream): self
    {
        $tty = @stream_isatty($stream);

        return self::classify($tty, self::detectWidth($tty));
    }

    /**
     * Resolve colour depth and unicode support from the environment. Split from
     * detect() (which performs the stream I/O) so these env-driven decisions are
     * unit-testable without a real terminal.
     */
    public static function classify(bool $tty, int $width): self
    {
        $colors = 'none';
        // no-color.org: the variable only counts when it is set and not empty.
        $noColor = getenv('NO_COLOR');
        if ($tty && (false === $noColor || '' === $noColor)) {
            $ct = strtolower((string) getenv('COLORTERM'));
            $term = strtolower((string) getenv('TERM'));
            if (str_contains($ct, 'truecolor') || str_contains($ct, '24bit')) {
                $colors = 'truecolor';
            } elseif (str_contains($term, '256color')) {
                $colors = '256';
            } elseif ('' !== $term && 'dumb' !== $term) {
                $colors = 'basic';
            }
        }

        $lang = strtoupper((string) (getenv('LC_ALL') ?: getenv('LC_CTYPE') ?: getenv('LANG')));
        $unicode = str_contains($lang, 'UTF-8') || str_contains($lang, 'UTF8');

        return new self($tty, $width, $colors, $unicode);
    }

    /** Live width lookup -- also used by the renderer to follow terminal resizes. */
    public static function detectWidth(bool $tty): int
    {
        $width = (int) (getenv('COLUMNS') ?: 0);
        if ($width <= 0 && $tty && function_exists('exec')) {
            // Ask the controlling terminal, not stdin, which may be redirected. stderr
            // is silenced first so a missing terminal does not print a shell error.
            $width = self::parseSttySize((string) @exec('stty size 2>/dev/null </dev/tty')) ?? 0;
        }

        return $width > 0 ? $width : 80;
    }

    /** Extract the column count from `stty size` output ("<rows> <cols>"); null if unparseable. */
    public static function parseSttySize(string $out): ?int
    {
        return 1 === preg_match('/^\d+\s+(\d+)$/', trim($out), $m) ? (int) $m[1] : null;
    }
}
