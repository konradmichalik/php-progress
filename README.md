<div align="center">

![icon](https://raw.githubusercontent.com/konradmichalik/php-progress/main/icon.png)

# php-progress

[![Latest Version](https://img.shields.io/packagist/v/konradmichalik/php-progress?label=version&logo=packagist)](https://packagist.org/packages/konradmichalik/php-progress)
[![Coverage](https://img.shields.io/coverallsCoverage/github/konradmichalik/php-progress?logo=coveralls)](https://coveralls.io/github/konradmichalik/php-progress)
[![Tests](https://img.shields.io/github/actions/workflow/status/konradmichalik/php-progress/tests.yml?label=tests&logo=github)](https://github.com/konradmichalik/php-progress/actions/workflows/tests.yml)
[![CGL](https://img.shields.io/github/actions/workflow/status/konradmichalik/php-progress/cgl.yml?label=cgl&logo=github)](https://github.com/konradmichalik/php-progress/actions/workflows/cgl.yml)
[![Supported PHP Versions](https://img.shields.io/packagist/dependency-v/konradmichalik/php-progress/php?logo=php)](https://packagist.org/packages/konradmichalik/php-progress)
[![License](https://img.shields.io/packagist/l/konradmichalik/php-progress)](LICENSE.md)
[![Packagist Downloads](https://img.shields.io/packagist/dt/konradmichalik/php-progress?color=brightgreen)](https://packagist.org/packages/konradmichalik/php-progress)

</div>

A modern, **framework-agnostic** CLI progress bar & spinner library for PHP: a single dynamic line with sub-cell smooth bars and truecolor gradients that reflows as information appears. Inspired by [Rich](https://github.com/Textualize/rich), [tqdm](https://github.com/tqdm/tqdm) and [ora](https://github.com/sindresorhus/ora); no runtime dependencies beyond `ext-mbstring`.

<div align="center">

![php-progress screencast](https://raw.githubusercontent.com/konradmichalik/php-progress/main/docs/screencast.gif)

</div>

## ✨ Features

- **One engine, two presets**: a bar and a spinner are just column sets over the same live line
- **Sub-cell smooth bar**: ⅛-block steps, truecolor gradient, wall-clock animation smooth at any update rate
- **Dynamic fields**: `set()` / `clear()` reflow the line; sticky fields survive width pressure
- **Rich spinners**: frame styles, procedural `wave` / `comet`, or your own closure
- **Honest degradation**: 256/basic/`NO_COLOR`, ASCII fallback, plain log lines without a TTY
- **Batteries included & safe**: `track()`, process runner, Symfony/TYPO3 output; untrusted input sanitized

## 🔥 Installation

### Requirements

| php-progress | PHP |
| --- | --- |
| 0.2 | 8.3 to 8.6 |
| 0.1 | 8.1 and later |

`ext-mbstring` is required. `ext-pcntl` is optional: with it, the cursor is restored when the process is interrupted by `SIGINT` or `SIGTERM`. `ext-posix` is optional too and only changes how the process exits afterwards. A new PHP minor version is added to the constraint with a release.

### Composer

```bash
composer require konradmichalik/php-progress
```

## 🚀 Quick start

```php
use KonradMichalik\PhpProgress\Progress;

$bar = Progress::bar(total: count($records), label: 'Import');

foreach ($records as $record) {
    import($record);
    $bar->advance();
}

$bar->finish('Import complete');
```

On a terminal this is one live line that ends as `✔ Import complete`; without one, php-progress prints plain lines such as `[ok] Import complete 100% (3/3) elapsed 0:00`.

## ⚡ Usage

### Progress bar

```php
use KonradMichalik\PhpProgress\Progress;

$bar = Progress::bar(total: 500, label: 'Content Migration')->start();
// ->start() shows the line right away, so an empty $records still reports completion

foreach ($records as $record) {
    $bar->set('table', $record->table);   // extra info appears on the line
    migrate($record);
    $bar->advance();
}

$bar->clear('table');                      // disappears, line reflows
$bar->finish('Migration complete');        // ✔ persists
```

Default columns: `label, bar, percent, count, fields, rate, eta`. Pick your own and tune the bar:

```php
$bar = Progress::bar(100, 'Upload')
    ->columns('label', 'bar', 'percent', 'fields', 'elapsed')
    ->unit('bytes')          // count/rate render as 3.2 MB / 1.1 MB/s
    ->barWidth(30)           // or ->expand() to fill the terminal
    ->transient();           // clear the line on finish instead of persisting

$bar->set('mode', 'IRRE', sticky: true);   // sticky fields are never dropped under width pressure
```

On a TTY, bars and spinners also report progress to the terminal's taskbar or tab (OSC 9;4). Turn it off with `->taskbar(false)` if your terminal misreads it, e.g. iTerm2 before 3.6.6 shows a desktop notification.

### Spinner

```php
$sp = Progress::spinner('Connecting')->style('dots');

$sp->set('host', $host);          // extra info appears
$sp->text('Fetching schema');     // swap the label
$sp->clear('host');

$sp->succeed('Schema up to date');   // ✔  (also: fail(), warn(), stop())
```

Built-in styles: `dots`, `dots2`, `line`, `arc`, `circleHalves`, `moon`, `point`, `star` (a Claude Code-style twinkle) plus the procedural `wave` and `comet`. Bring your own frames or a phase-driven closure:

```php
use KonradMichalik\PhpProgress\Frame;

Progress::spinner('Working')->frames(['◐', '◓', '◑', '◒'], intervalMs: 120)->color('#7c9cff');

Progress::spinner('Loading')->spinnerFn(function (float $phase, Frame $f): string {
    $n = (int) round($phase * 3) % 4;
    return str_repeat('=', $n) . '>' . str_repeat(' ', 3 - $n);
}, periodMs: 500);
```

Colours passed to `color()` and to the `Theme` constructor are `#rrggbb` or `#rgb`; anything else throws an `InvalidArgumentException`.

### Iteration wrapper

```php
foreach (Progress::track($items, 'Indexing') as $item) {
    index($item);   // counting, rendering, finishing: automatic
}
```

### External processes

The poll loop doubles as the render tick, so the line stays animated even while the child is silent. `\r`-updated output (rsync!) is handled:

```php
Progress::process(['rsync', '-a', '--info=progress2', '--no-i-r', $src, $dst])
    ->label('rsync media')
    ->parse(fn (string $line) => preg_match('/(\d+)%/', $line, $m) ? (float) $m[1] : null)
    ->run();   // returns the exit code; non-zero renders ✖ automatically
```

The array form runs the binary directly (no shell), so use it for untrusted input. The string form (`Progress::process('a | b')`) runs via `/bin/sh -c` for pipelines.

### Wrap a unit of work

```php
Progress::spinner('Deploying')->run(fn () => deploy());   // ✔ on return, ✖ + rethrow on exception
```

### Symfony / TYPO3

No bridge needed: `to()` accepts a stream or any object exposing `getStream()` (Symfony's `StreamOutput`, hence TYPO3 command output). php-progress writes to `STDERR` by default, so your command's stdout stays pipeable:

```php
$bar = Progress::bar(500, 'Import')->to($output)->start();
```

With ext-pcntl, php-progress restores the cursor on Ctrl+C by handling `SIGINT` and `SIGTERM`, but only if your application has not installed its own handler for them; then restoring the cursor is up to you (see `handleSignals()`).

## 🧑‍💻 Contributing

Issues and pull requests are welcome, see [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

This project is licensed under [GPL-3.0-or-later](LICENSE.md).
