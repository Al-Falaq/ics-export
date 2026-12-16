<?php

declare(strict_types=1);

namespace AlFalaq\Export\Ics;

use AlFalaq\AlFalaq\SharedKernel\Contracts\FormatsLabels;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocaleId;
use AlFalaq\Export\Ics\ValueObjects\ExportEvent;

/**
 * Deterministic ICS writer over explicit events; no clock, no I/O.
 *
 * VTIMEZONE bodies are caller-supplied, keyed by TZID, and emitted once per
 * zone. The writer never synthesises a zone from one event's offset and never
 * infers one from coordinates or the clock; a missing body is a validation
 * failure. The caller writes the returned string.
 */
final class IcsWriter
{
    /**
     * @param array<string, list<string>> $timezoneBlocks Caller-supplied VTIMEZONE bodies keyed by TZID.
     */
    private function __construct(
        private readonly FormatsLabels $formatter,
        private readonly array $timezoneBlocks,
    ) {}

    /**
     * Default writer uses machine keys as labels and no timezone bodies.
     *
     * @return self Ready writer; call with() to supply zones for real events.
     */
    public static function default(): self
    {
        return new self(new class implements FormatsLabels {
            public function locale(): LocaleId
            {
                return LocaleId::fromString('en');
            }

            public function direction(): string
            {
                return 'ltr';
            }

            public function number(int|float $value): string
            {
                return (string) $value;
            }

            public function label(string $domain, string $key): string
            {
                return $key;
            }
        }, []);
    }

    /**
     * Inject a formatter and/or caller-supplied VTIMEZONE bodies.
     *
     * Empty arguments keep the current values. Bodies are lists of complete
     * ICS content lines (STANDARD/DAYLIGHT blocks included); a null formatter
     * keeps the machine-key fallback.
     *
     * @param FormatsLabels|null $formatter Label source, or null to keep the current one.
     * @param array<array-key, mixed> $timezoneBlocks VTIMEZONE bodies keyed by TZID.
     * @return self New writer; this instance is unchanged.
     * @throws ValidationException When a body is malformed or contains embedded line breaks.
     */
    public function with(?FormatsLabels $formatter = null, array $timezoneBlocks = []): self
    {
        $validated = self::validateBlocks($timezoneBlocks);

        return new self(
            $formatter ?? $this->formatter,
            $validated !== [] ? $validated : $this->timezoneBlocks,
        );
    }

    /**
     * Render events as one deterministic VCALENDAR string with CRLF line endings.
     *
     * @param list<ExportEvent> $events Events built from real schedule rows.
     * @return string ICS text; the caller performs any I/O.
     * @throws ValidationException When an event's zone has no caller-supplied VTIMEZONE body.
     */
    public function write(array $events): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Al-Falaq//ICS Export//EN'];
        $emittedZones = [];

        foreach ($events as $event) {
            $zoneName = $event->zone->getName();

            if (! isset($emittedZones[$zoneName])) {
                $block = $this->timezoneBlocks[$zoneName] ?? null;

                if ($block === null) {
                    throw new ValidationException(sprintf(
                        'No caller-supplied VTIMEZONE body for %s; provide one through with().',
                        $zoneName,
                    ));
                }

                $emittedZones[$zoneName] = true;
                $lines[] = 'BEGIN:VTIMEZONE';
                $lines[] = 'TZID:' . $zoneName;

                foreach ($block as $line) {
                    $lines[] = $line;
                }

                $lines[] = 'END:VTIMEZONE';
            }

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . EventIdentity::uid(
                $event->coordinates,
                $event->localDate,
                $event->prayer,
                $event->policyId,
            );
            $lines[] = 'SUMMARY:' . self::escapeText($this->formatter->label('prayer', $event->prayer->value));
            $local = $event->utcInstant->setTimezone($event->zone)->format('Ymd\THis');
            $lines[] = 'DTSTART;TZID=' . $zoneName . ':' . $local;
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Validate and normalize caller-supplied timezone bodies.
     *
     * @param array<array-key, mixed> $timezoneBlocks Raw bodies keyed by TZID.
     * @return array<string, list<string>> Validated bodies.
     * @throws ValidationException When a TZID or body is malformed.
     */
    private static function validateBlocks(array $timezoneBlocks): array
    {
        $validated = [];

        foreach ($timezoneBlocks as $tzid => $lines) {
            if (! is_string($tzid) || trim($tzid) === '') {
                throw new ValidationException('VTIMEZONE TZID must be a non-blank string.');
            }

            if (! is_array($lines) || ! array_is_list($lines) || $lines === []) {
                throw new ValidationException(sprintf(
                    'VTIMEZONE body for %s must be a non-empty list of lines.',
                    $tzid,
                ));
            }

            foreach ($lines as $line) {
                if (! is_string($line) || str_contains($line, "\r") || str_contains($line, "\n")) {
                    throw new ValidationException(sprintf('VTIMEZONE body for %s contains an invalid line.', $tzid));
                }
            }

            /** @var list<string> $lines */
            $validated[$tzid] = $lines;
        }

        return $validated;
    }

    /**
     * Escape RFC 5545 text values (SUMMARY is the only formatted field).
     *
     * @param string $text Raw label.
     * @return string Escaped text value.
     */
    private static function escapeText(string $text): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $text,
        );
    }
}
