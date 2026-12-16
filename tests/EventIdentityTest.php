<?php

declare(strict_types=1);

namespace AlFalaq\Export\Ics\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Export\Ics\EventIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventIdentityTest extends TestCase
{
    public function testUidIsStableForTheSameTupleAndChangesWithTheLocalDate(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        $a = EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim');
        $b = EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim');
        $c = EventIdentity::uid($coordinates, '2026-12-15', Prayer::FAJR, 'prayer.profile.legacy.jakim');

        self::assertSame($a, $b);
        self::assertNotSame($a, $c);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $a);
    }

    public function testProfileOrDatasetRevisionChangesTheUid(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertNotSame(
            EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim.v1'),
            EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim.v2'),
        );
        self::assertNotSame(
            EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim'),
            EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'hijri.dataset.umm_al_qura.saudi.v1'),
        );
    }

    public function testEachPrayerGetsADistinctUid(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $uids = [];

        foreach (Prayer::cases() as $prayer) {
            $uids[] = EventIdentity::uid($coordinates, '2026-12-14', $prayer, 'prayer.profile.legacy.jakim');
        }

        self::assertCount(count(Prayer::cases()), array_unique($uids));
    }

    public function testCoordinatePrecisionDoesNotCollapseDistinctLocations(): void
    {
        $a = Coordinates::fromDegrees(3.1390123456789, 101.6869123456789);
        $b = Coordinates::fromDegrees(3.1390123456790, 101.6869123456789);

        self::assertNotSame(
            EventIdentity::uid($a, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim'),
            EventIdentity::uid($b, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim'),
        );
    }

    public function testUidIsIndependentOfSerializePrecision(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390123456789, 101.6869123456789);
        $original = ini_get('serialize_precision');

        try {
            ini_set('serialize_precision', '17');
            $high = EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim');
            ini_set('serialize_precision', '2');
            $low = EventIdentity::uid($coordinates, '2026-12-14', Prayer::FAJR, 'prayer.profile.legacy.jakim');

            self::assertSame($high, $low);
        } finally {
            ini_set('serialize_precision', (string) $original);
        }
    }

    #[DataProvider('invalidLocalDates')]
    public function testInvalidLocalDateIsRejected(string $localDate): void
    {
        $this->expectException(ValidationException::class);

        EventIdentity::uid(Coordinates::fromDegrees(0.0, 0.0), $localDate, Prayer::FAJR, 'a.profile.id');
    }

    /**
     * @return list<array{string}>
     */
    public static function invalidLocalDates(): array
    {
        return [
            [''],
            ['2026-1-1'],
            ['2026-13-01'],
            ['2026-02-30'],
            ['not-a-date'],
        ];
    }

    public function testBlankPolicyIdIsRejected(): void
    {
        $this->expectException(ValidationException::class);

        EventIdentity::uid(Coordinates::fromDegrees(0.0, 0.0), '2026-12-14', Prayer::FAJR, '   ');
    }
}
