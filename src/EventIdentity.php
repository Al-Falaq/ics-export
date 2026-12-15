<?php

declare(strict_types=1);

namespace AlFalaq\Export\Ics;

use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

/**
 * Stable ICS UID over the P1 §10 event identity tuple.
 *
 * The canonical record contains only coordinates, local date, the Prayer value
 * and the caller's policy id (a profile id or dataset id). A schema id or
 * schema version is never part of it, so a schema bump updates the same event
 * while a changed policy revision legitimately creates a new one. Coordinate
 * floats are encoded from their IEEE-754 bits — the same hardened approach as
 * the core CacheKey — so PHP's serialize_precision and locale cannot change a
 * UID.
 */
final class EventIdentity
{
    private function __construct() {}

    /**
     * Derive a UID from coordinates, local date, prayer and policy id.
     *
     * @param Coordinates $coordinates Observer coordinates.
     * @param string $localDate ISO civil date (YYYY-MM-DD) the event belongs to.
     * @param Prayer $prayer Prayer marker.
     * @param string $policyId Profile id or dataset id supplied by the caller.
     * @return string 64 lowercase hexadecimal SHA-256 characters.
     * @throws ValidationException When the date is not a valid ISO civil date or the policy id is blank.
     */
    public static function uid(
        Coordinates $coordinates,
        string $localDate,
        Prayer $prayer,
        string $policyId,
    ): string {
        self::assertIsoDate($localDate);
        self::assertPolicyId($policyId);

        $record = [
            'latitude' => bin2hex(pack('E', $coordinates->latitude)),
            'longitude' => bin2hex(pack('E', $coordinates->longitude)),
            'local_date' => $localDate,
            'prayer' => $prayer->value,
            'policy_id' => $policyId,
        ];

        return hash('sha256', json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Guard the local date against non-ISO or overflowing calendar values.
     *
     * @param string $localDate Candidate ISO civil date.
     * @return void Throws on an invalid date.
     * @throws ValidationException When the value is not a real YYYY-MM-DD date.
     */
    private static function assertIsoDate(string $localDate): void
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $localDate);

        if ($parsed === false || $parsed->format('Y-m-d') !== $localDate) {
            throw new ValidationException(sprintf(
                'Invalid localDate %s: expected an ISO civil date in YYYY-MM-DD form.',
                $localDate,
            ));
        }
    }

    /**
     * Guard against an empty or whitespace-only policy identity.
     *
     * @param string $policyId Candidate profile or dataset id.
     * @return void Throws on a blank value.
     * @throws ValidationException When the policy id is blank.
     */
    private static function assertPolicyId(string $policyId): void
    {
        if (trim($policyId) === '') {
            throw new ValidationException('policyId must be a non-blank profile id or dataset id.');
        }
    }
}
