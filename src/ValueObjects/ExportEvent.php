<?php

declare(strict_types=1);

namespace AlFalaq\Export\Ics\ValueObjects;

use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

/**
 * One exportable event; constructed only from a real, defined schedule instant.
 *
 * `fromSlots()` is the supported path from schedule data: it maps the ten
 * Prayer values onto caller-supplied UTC instants and skips undefined prayers
 * instead of fabricating a row. An undefined prayer never becomes an
 * ExportEvent.
 */
final readonly class ExportEvent
{
    /**
     * Bind one defined event.
     *
     * @param Prayer $prayer Prayer marker.
     * @param \DateTimeImmutable $utcInstant Real UTC instant for that prayer.
     * @param \DateTimeZone $zone Caller-supplied display zone (also the VTIMEZONE TZID).
     * @param string $localDate ISO civil date the event belongs to.
     * @param string $policyId Profile id or dataset id supplied by the caller.
     * @param Coordinates $coordinates Observer coordinates.
     */
    public function __construct(
        public Prayer $prayer,
        public \DateTimeImmutable $utcInstant,
        public \DateTimeZone $zone,
        public string $localDate,
        public string $policyId,
        public Coordinates $coordinates,
    ) {}

    /**
     * Build defined events from a prayer-slot map, skipping undefined prayers.
     *
     * A null slot is a per-row failure: the prayer is omitted, never fabricated
     * with an invented instant. Order follows `Prayer::cases()`, so output is
     * deterministic regardless of the input map's key order. This is the
     * bridge from a core PrayerSchedule (`$schedule->all()`) to export rows.
     *
     * @param array<string, \DateTimeImmutable|null> $instantsByPrayer Prayer value => UTC instant, or null when undefined.
     * @param \DateTimeZone $zone Caller-supplied display zone.
     * @param string $localDate ISO civil date the events belong to.
     * @param string $policyId Profile id or dataset id supplied by the caller.
     * @param Coordinates $coordinates Observer coordinates.
     * @return list<ExportEvent> Events for the defined prayers only.
     * @throws ValidationException When a defined instant is not in UTC.
     */
    public static function fromSlots(
        array $instantsByPrayer,
        \DateTimeZone $zone,
        string $localDate,
        string $policyId,
        Coordinates $coordinates,
    ): array {
        $events = [];

        foreach (Prayer::cases() as $prayer) {
            $instant = $instantsByPrayer[$prayer->value] ?? null;

            if ($instant === null) {
                continue;
            }

            if ($instant->getOffset() !== 0) {
                throw new ValidationException(sprintf(
                    'ExportEvent instant for %s must be in UTC.',
                    $prayer->value,
                ));
            }

            $events[] = new self($prayer, $instant, $zone, $localDate, $policyId, $coordinates);
        }

        return $events;
    }
}
