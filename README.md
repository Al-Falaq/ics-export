# al-falaq/ics-export

[![CI](https://github.com/Al-Falaq/ics-export/actions/workflows/ci.yml/badge.svg)](https://github.com/Al-Falaq/ics-export/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/al-falaq/ics-export.svg)](https://packagist.org/packages/al-falaq/ics-export)
[![Total Downloads](https://img.shields.io/packagist/dt/al-falaq/ics-export.svg)](https://packagist.org/packages/al-falaq/ics-export)
[![PHP Version](https://img.shields.io/packagist/php-v/al-falaq/ics-export.svg)](https://www.php.net/)
[![License](https://img.shields.io/github/license/Al-Falaq/ics-export.svg)](LICENSE)

Deterministic ICS prayer-event export for
[al-falaq/al-falaq](https://github.com/Al-Falaq/al-falaq) timetables.

This package turns P1.6 schedule data into an `iCalendar` (`VCALENDAR`) string.
It is a pure writer: it reads no clock, performs no I/O and infers no timezone.
The caller supplies the zone definitions and writes the returned string.

## Installation

```sh
composer require al-falaq/ics-export
```

Requires PHP 8.2+ and `al-falaq/al-falaq` on the `^0.6.0` line. The package
declares its own SemVer (`0.1.0`) and the core range it supports; it does not
change core behavior or add a core dependency.

`al-falaq/locale` is an optional, suggested label source. It supplies a
`FormatsLabels` implementation for localized event names; without it the writer
uses machine keys unchanged.

## Usage

```php
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Export\Ics\IcsWriter;
use AlFalaq\Export\Ics\ValueObjects\ExportEvent;

$coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
$date = CivilDate::fromYmd(2026, 12, 14);
$zone = new DateTimeZone('Asia/Kuala_Lumpur');

$schedule = PrayerTimesCalculator::default()->calculate(
    $coordinates,
    $date,
    CalculationMethod::JAKIM->defaultParameters(),
);

// Undefined prayers are skipped here: they never become export rows.
$events = ExportEvent::fromSlots(
    $schedule->all(),
    $zone,
    '2026-12-14',
    'prayer.profile.legacy.jakim',
    $coordinates,
);

$ics = IcsWriter::default()
    ->with(null, [
        'Asia/Kuala_Lumpur' => [
            'BEGIN:STANDARD',
            'DTSTART:19700101T000000',
            'TZOFFSETFROM:+0800',
            'TZOFFSETTO:+0800',
            'TZNAME:+08',
            'END:STANDARD',
        ],
    ])
    ->write($events);

file_put_contents('prayers.ics', $ics); // I/O belongs to the caller.
```

A caller-supplied `FormatsLabels` (for example `AlFalaq\Locale\FallbackLabelFormatter`)
can be passed as the first argument to `with()` to localize `SUMMARY` values.
Unknown domains and keys fall back to the key unchanged; no label is invented.

## Stable event identity (UID)

A UID is `sha256` over exactly this tuple:

```
coordinates (IEEE-754 bits) | local_date | Prayer value | policy_id
```

- `policy_id` is a **profile id or dataset id supplied by the caller**. It is
  never a schema id or a schema version.
- A changed profile/dataset **revision** is a genuinely different policy and
  legitimately produces a new UID. A schema bump does not appear in the record,
  so re-exporting with a newer schema rewrites the same events rather than
  duplicating them.
- Each of the ten `Prayer` values on one date/location gets its own distinct UID.
- Float coordinates are encoded from their exact bits, so `serialize_precision`
  and locale settings cannot change a UID.
- `local_date` must be a real ISO `YYYY-MM-DD` date and `policy_id` must be
  non-blank; invalid input throws `ValidationException`.

## Timezones and DST

`VTIMEZONE` bodies are caller-supplied as `TZID`-keyed lists of complete ICS
content lines through `IcsWriter::with()`. Each zone is emitted once, in order
of first event appearance, regardless of the input map's key order. DST zones
are supported by supplying both `STANDARD` and `DAYLIGHT` blocks.

The writer never synthesizes a zone from one event's current offset (which is
wrong for DST zones) and never infers a zone from coordinates or the clock. An
event whose zone has no matching body throws `ValidationException`; malformed
bodies (empty, non-list, or containing embedded line breaks) are rejected too.

## Undefined prayers and determinism

Use `ExportEvent::fromSlots()` to map a schedule onto export rows. A `null` slot
is a per-row failure: that prayer is omitted, never fabricated with an invented
instant. `ExportEvent` only ever represents a real, defined instant.

Output is deterministic: repeated calls with the same events and writer produce
byte-identical CRLF-terminated text. UIDs are preserved across re-exports, so
importing the same file updates events instead of duplicating them. The emitted
`VEVENT` is deliberately minimal (no `DTSTAMP`) because the writer never reads
the clock; consumers that require it may enrich the string at the edge.

## Ownership

`al-falaq/ics-export` is maintained by the **Al-Falaq maintainers** (MIT, same
license as the package). It is an optional first-party package in **external
scope**: its `AlFalaq\Export\Ics\*` namespace stays `reserved`/`external` in the
core API inventory, it has no core SemVer impact, and it owns its own release
tag and CI. The core repository is not modified by this package.

## Development

```sh
composer install
composer ci
```

`composer ci` runs strict manifest validation, PHP lint, PER style check,
PHPStan max + strict rules and the PHPUnit suite. `composer.lock` is not
committed (this is a library). CI runs the suite on PHP 8.2, 8.3 and 8.4.
