# AGENTS.md

## Project overview

`konradmichalik/php-progress` is a dependency-free CLI progress bar and spinner library for PHP. It renders a single dynamic line with sub-cell smooth bars and truecolor gradients that reflows as information appears.

- PHP `~8.3.0 || ~8.4.0 || ~8.5.0 || ~8.6.0`, only `ext-mbstring` at runtime
- Framework-agnostic. Symfony Console or TYPO3 commands pass `$output->getStream()` to `->to()`
- License: GPL-3.0-or-later

## Structure

- `src/`: library code, PSR-4 namespace `KonradMichalik\PhpProgress\`
  - `Progress.php` is the facade with the entry points, `Live.php` drives a live bar or spinner
  - `Render/`: `Layout` and `Renderer` compose the line from segments (`Segment`, `FlexSegment`, `Chunk`)
  - `Segment/`: one class per line element (bar, spinner, percent, count, elapsed, ETA, rate, label, fields)
  - `Style/`: `Theme` and `Spinners`
  - `Terminal/`: `Ansi` and `Capabilities` (color and width detection)
  - `Process/`: `Proc` for wrapping external processes
  - `Support/`: `Text` helpers
- `tests/`: PHPUnit tests, mirrors the `src/` layout (namespace `KonradMichalik\PhpProgress\Tests\`)
- `examples/`: runnable demos (`demo.php`, `showcase.php`)
- `docs/`: screencast for the README

## Development commands

```bash
composer install
composer test                # phpunit
composer test:coverage       # line coverage, needs Xdebug or PCOV
composer sca:php             # phpstan analyse
composer lint                # composer.json, .editorconfig and php-cs-fixer dry run, `composer fix` applies them
composer migration:rector    # rector process, review the diff before committing
composer check               # lint + sca + test, the same tools as CI
composer validate            # also run in CI
php examples/showcase.php all   # see it in a real terminal
```

CI also runs `docs-check.yml`, the shared repo-docs check (check-docs and markdownlint), on every pull request.

## Testing

- PHPUnit `^10.5`, config in `phpunit.xml`. `failOnWarning` and `failOnRisky` are on, and tests must not produce output (`beStrictAboutOutputDuringTests`)
- Tests stay deterministic through an injected fake clock (`tests/Clock.php`) and simulated terminal capabilities. Never depend on a real TTY, the wall clock or the environment
- Base class is `tests/TestCase.php`, signal handling is covered by `tests/SignalTest.php` with `tests/signal_worker.php`
- Run a single test:

```bash
vendor/bin/phpunit --filter testFooBar
vendor/bin/phpunit tests/Render/LayoutTest.php
```

## Code style and static analysis

- Every PHP file starts with `declare(strict_types=1);`
- PHPStan runs at level `max` on `src/` and `tests/` (`phpstan.neon`)
- Keep code compatible with PHP 8.3, the tests run on 8.3 to 8.6
- PHP-CS-Fixer with `konradmichalik/php-cs-fixer-preset` (`.php-cs-fixer.php`), run `composer fix` before committing (it also normalizes `composer.json` with `ergebnis/composer-normalize` and applies `.editorconfig` with `armin/editorconfig-cli`)
- Rector (`rector.php`, PHP 8.3 level set plus dead code, code quality and type declarations) via `composer migration:rector` (manual, not part of `composer check` or CI), then `composer fix`

## Git workflow

- Commit format: `<type>: <description>` with type one of feat, fix, refactor, docs, test, chore, perf, ci
- No co-author trailers
- CI (`.github/workflows/`) calls the reusable workflows of `konradmichalik/reusable-github-actions`, pinned to a commit SHA of `1.1.1`: `cgl.yml` (static checks), `tests.yml` (PHP 8.3 to 8.6, highest and lowest dependencies, coverage) and `release.yml` (GitHub release for tags like `1.2.3`). `composer check` runs the same lint, static analysis and tests. Only `composer-require-checker` (config in `composer-require-checker.json`, it whitelists the optional ext-pcntl and ext-posix symbols) and `composer-unused` run in CI alone
- Open a pull request, ideally referencing an issue. See `CONTRIBUTING.md`
