<?php

declare(strict_types=1);

namespace AlFalaq\Export\Ics\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\Contracts\FormatsLabels;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocaleId;
use AlFalaq\Export\Ics\EventIdentity;
use AlFalaq\Export\Ics\IcsWriter;
use AlFalaq\Export\Ics\ValueObjects\ExportEvent;
use PHPUnit\Framework\TestCase;

final class IcsWriterTest extends TestCase
{
    private const LOCAL_DATE = '2026-12-14';
    private const POLICY = 'prayer.profile.legacy.jakim';

    public function testWriterEmitsStableUidAndCallerZone(): void
    {
        $event = self::event(
            Prayer::FAJR,
            '2026-12-14 05:12:00',
            new \DateTimeZone('Asia/Kuala_Lumpur'),
        );
        $writer = IcsWriter::default()->with(
            self::labelFormatter(),
            ['Asia/Kuala_Lumpur' => self::standardBlock('+0800')],
        );

        $ics = $writer->write([$event]);

        self::assertStringContainsString('BEGIN:VEVENT', $ics);
        self::assertStringContainsString('SUMMARY:Fajr', $ics);
        self::assertStringContainsString(
            'UID:' . EventIdentity::uid(self::coordinates(), self::LOCAL_DATE, Prayer::FAJR, self::POLICY),
            $ics,
        );
        self::assertStringContainsString('BEGIN:VTIMEZONE', $ics);
        self::assertStringContainsString('TZID:Asia/Kuala_Lumpur', $ics);
        self::assertStringContainsString('DTSTART;TZID=Asia/Kuala_Lumpur:20261214T131200', $ics);
        self::assertStringNotContainsString('SCHEMA-VERSION', $ics);
    }

    public function testCallerSuppliesDstTimezoneDefinition(): void
    {
        $event = self::event(
            Prayer::FAJR,
            '2026-12-14 10:00:00',
            new \DateTimeZone('America/New_York'),
            Coordinates::fromDegrees(40.7, -74.0),
        );
        $blocks = ['America/New_York' => [
            'BEGIN:STANDARD',
            'DTSTART:20251102T020000',
            'TZOFFSETFROM:-0400',
            'TZOFFSETTO:-0500',
            'TZNAME:EST',
            'END:STANDARD',
            'BEGIN:DAYLIGHT',
            'DTSTART:20260308T020000',
            'TZOFFSETFROM:-0500',
            'TZOFFSETTO:-0400',
            'TZNAME:EDT',
            'END:DAYLIGHT',
        ]];

        $ics = IcsWriter::default()->with(null, $blocks)->write([$event]);

        self::assertStringContainsString('TZID:America/New_York', $ics);
        self::assertStringContainsString('BEGIN:STANDARD', $ics);
        self::assertStringContainsString('BEGIN:DAYLIGHT', $ics);
        self::assertStringContainsString('TZNAME:EDT', $ics);
    }

    public function testMissingTimezoneBodyThrows(): void
    {
        $event = self::event(Prayer::FAJR, '2026-12-14 05:12:00', new \DateTimeZone('Asia/Kuala_Lumpur'));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Asia/Kuala_Lumpur');

        IcsWriter::default()->write([$event]);
    }

    public function testUndefinedPrayerIsSkippedNotFabricatedFromRealSchedule(): void
    {
        $coordinates = self::coordinates();
        $schedule = PrayerTimesCalculator::default()->calculate(
            $coordinates,
            CivilDate::fromYmd(2026, 12, 14),
            CalculationMethod::JAKIM->defaultParameters(),
        );

        $slots = [];

        foreach ($schedule->all() as $prayerValue => $instant) {
            $slots[$prayerValue] = $prayerValue === Prayer::FAJR->value ? null : $instant;
        }

        $events = ExportEvent::fromSlots(
            $slots,
            new \DateTimeZone('UTC'),
            self::LOCAL_DATE,
            self::POLICY,
            $coordinates,
        );
        self::assertCount(9, $events);

        $ics = IcsWriter::default()
            ->with(null, ['UTC' => self::standardBlock('+0000')])
            ->write($events);

        self::assertSame(9, substr_count($ics, 'BEGIN:VEVENT'));
        self::assertStringNotContainsString(
            'UID:' . EventIdentity::uid($coordinates, self::LOCAL_DATE, Prayer::FAJR, self::POLICY),
            $ics,
        );
    }

    public function testMultipleEventsAndZonesEmitOneBlockEachDeterministically(): void
    {
        $kl = new \DateTimeZone('Asia/Kuala_Lumpur');
        $utc = new \DateTimeZone('UTC');
        $events = [
            self::event(Prayer::FAJR, '2026-12-14 05:12:00', $kl),
            self::event(Prayer::DHUHR, '2026-12-14 05:12:00', $kl),
            self::event(Prayer::MAGHRIB, '2026-12-14 11:12:00', $utc),
        ];
        $blocks = [
            'Asia/Kuala_Lumpur' => self::standardBlock('+0800'),
            'UTC' => self::standardBlock('+0000'),
        ];

        $ics = IcsWriter::default()->with(null, $blocks)->write($events);
        $reordered = IcsWriter::default()
            ->with(null, array_reverse($blocks, true))
            ->write($events);

        self::assertSame(2, substr_count($ics, 'BEGIN:VTIMEZONE'));
        self::assertSame(3, substr_count($ics, 'BEGIN:VEVENT'));
        self::assertSame($ics, $reordered);
    }

    public function testSchemaIdentifiersNeverAppearInOutput(): void
    {
        $event = self::event(Prayer::FAJR, '2026-12-14 05:12:00', new \DateTimeZone('UTC'));
        $ics = IcsWriter::default()
            ->with(null, ['UTC' => self::standardBlock('+0000')])
            ->write([$event]);

        foreach (['SCHEMA-VERSION', 'schema_version', 'alfalaq.', 'schemaId'] as $needle) {
            self::assertStringNotContainsString($needle, $ics);
        }
    }

    public function testReExportPreservesUidsAndBytes(): void
    {
        $utc = new \DateTimeZone('UTC');
        $events = [
            self::event(Prayer::FAJR, '2026-12-14 05:12:00', $utc),
            self::event(Prayer::MAGHRIB, '2026-12-14 11:12:00', $utc),
        ];
        $writer = IcsWriter::default()->with(null, ['UTC' => self::standardBlock('+0000')]);

        $first = $writer->write($events);
        $second = $writer->write($events);

        self::assertSame($first, $second);
        self::assertStringContainsString("\r\n", $first);
        self::assertStringNotContainsString("\n", str_replace("\r\n", '', $first));

        foreach ($events as $event) {
            $uid = 'UID:' . EventIdentity::uid(
                $event->coordinates,
                $event->localDate,
                $event->prayer,
                $event->policyId,
            );
            self::assertStringContainsString($uid, $first);
            self::assertStringContainsString($uid, $second);
        }
    }

    public function testUnknownLabelFallsBackToTheKey(): void
    {
        $event = self::event(Prayer::ISHRAQ, '2026-12-14 05:12:00', new \DateTimeZone('UTC'));
        $ics = IcsWriter::default()
            ->with(self::labelFormatter(), ['UTC' => self::standardBlock('+0000')])
            ->write([$event]);

        self::assertStringContainsString('SUMMARY:ishraq', $ics);
    }

    public function testMalformedTimezoneBodyIsRejected(): void
    {
        $this->expectException(ValidationException::class);

        IcsWriter::default()->with(null, ['UTC' => ["TZID:UTC\nX-INJECTED:1"]]);
    }

    private static function coordinates(): Coordinates
    {
        return Coordinates::fromDegrees(3.1390, 101.6869);
    }

    private static function event(
        Prayer $prayer,
        string $utc,
        \DateTimeZone $zone,
        ?Coordinates $coordinates = null,
    ): ExportEvent {
        return new ExportEvent(
            $prayer,
            new \DateTimeImmutable($utc, new \DateTimeZone('UTC')),
            $zone,
            self::LOCAL_DATE,
            self::POLICY,
            $coordinates ?? self::coordinates(),
        );
    }

    /**
     * @return list<string>
     */
    private static function standardBlock(string $offset): array
    {
        return [
            'BEGIN:STANDARD',
            'DTSTART:19700101T000000',
            'TZOFFSETFROM:' . $offset,
            'TZOFFSETTO:' . $offset,
            'TZNAME:STD',
            'END:STANDARD',
        ];
    }

    private static function labelFormatter(): FormatsLabels
    {
        return new class implements FormatsLabels {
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
                return $domain === 'prayer' && $key === 'fajr' ? 'Fajr' : $key;
            }
        };
    }
}
