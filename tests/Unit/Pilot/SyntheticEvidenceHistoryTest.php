<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\Tests\Support\Pilot\SyntheticEvidenceHistory;
use App\Tests\Support\Pilot\SyntheticEvidenceRecord;
use App\Tests\Support\Pilot\SyntheticNumericEvidence;
use App\Tests\Support\Pilot\SyntheticNumericPolicy;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SyntheticEvidenceHistoryTest extends TestCase
{
    #[DataProvider('historyCases')]
    public function testHistory(array $records, string $expected, bool $archive = false): void
    {
        $history = new SyntheticEvidenceHistory(new SyntheticNumericPolicy());
        foreach ([$records, array_reverse($records)] as $ordered) {
            self::assertSame($expected, $history->assess(
                $ordered, 'fixture:v1:segment-a:forward', 'minimum-width', self::time('12:00'),
                minimum: 900, archivedRestriction: $archive,
            ));
        }
    }

    public static function historyCases(): iterable
    {
        $first = self::record('first');
        $replace = self::record('replace', 'first', recorded: '10:15', reviewed: '11:15');
        yield 'empty' => [[], 'unknown'];
        yield 'current reviewed fact' => [[$first], 'compatible'];
        yield 'unreviewed correction does not supersede' => [[$first, self::record('replace', 'first', recorded: '10:15', independent: false)], 'compatible'];
        yield 'future review does not supersede' => [[$first, self::record('replace', 'first', recorded: '10:15', reviewed: '13:00')], 'compatible'];
        yield 'future withdrawal ignored' => [[self::record('first', withdrawn: '13:00')], 'compatible'];
        yield 'future dispute ignored' => [[self::record('first', disputed: '13:00')], 'compatible'];
        yield 'FE-13 reviewed correction' => [[$first, $replace], 'compatible'];
        yield 'FE-13 expired correction never revives original' => [[$first, self::record('replace', 'first', recorded: '10:15', expires: '12:00')], 'unknown'];
        yield 'FE-13 withdrawn correction never revives original' => [[$first, self::record('replace', 'first', recorded: '10:15', withdrawn: '12:00')], 'unknown'];
        yield 'withdrawal before review never supersedes' => [[$first, self::record('replace', 'first', recorded: '10:15', withdrawn: '10:30')], 'compatible'];
        yield 'review at expiry never supersedes' => [[$first, self::record('replace', 'first', recorded: '10:15', expires: '11:00')], 'compatible'];
        yield 'withdrawal equality' => [[self::record('first', withdrawn: '12:00')], 'unknown'];
        yield 'FE-15 expiry equality' => [[self::record('first', expires: '12:00')], 'unknown'];
        yield 'FE-12 disputed fact' => [[self::record('first', disputed: '12:00')], 'review-required'];
        yield 'FE-12 overlapping compatible intervals' => [[$first, self::record('other', width: 915)], 'compatible'];
        yield 'FE-12 disjoint compatible intervals conflict' => [[$first, self::record('other', width: 960)], 'conflict'];
        yield 'FE-12 opposite measurements conflict' => [[$first, self::record('other', width: 870)], 'conflict'];
        yield 'parallel reviewed corrections conflict' => [[$first, $replace, self::record('branch', 'first', recorded: '10:30')], 'conflict'];
        yield 'incomplete active extent is unknown' => [[$first, self::record('other', complete: false)], 'unknown'];
        yield 'FE-14 archive restriction preserved' => [[$first], 'archived-restriction', true];
        yield 'active restriction' => [[self::record('bad', width: 870)], 'incompatible'];
        yield 'expired historical restriction requires review' => [[self::record('bad', width: 870, expires: '12:00'), $first], 'review-required'];
        yield 'withdrawn historical restriction requires review' => [[self::record('bad', width: 870, withdrawn: '12:00'), $first], 'review-required'];
        yield 'positive correction cannot silently clear old restriction' => [[self::record('first', width: 870), $replace], 'review-required'];
        yield 'FE-10 other revision not inherited' => [[self::record('other', target: 'fixture:v2:segment-a:forward')], 'unknown'];
        yield 'dispute on another revision isolated' => [[$first, self::record('other', target: 'fixture:v2:segment-a:forward', disputed: '12:00')], 'compatible'];
        yield 'chained correction expiry never revives ancestors' => [[$first, $replace, self::record('third', 'replace', recorded: '10:45', reviewed: '11:30', expires: '12:00')], 'unknown'];
        yield 'reviewed descendant of unreviewed parent' => [
            [$first, self::record('replace', 'first', recorded: '10:15', independent: false), self::record('third', 'replace', recorded: '10:45', reviewed: '11:30')],
            'review-required',
        ];
        yield 'expired descendant of unreviewed parent cannot admit ancestor' => [
            [$first, self::record('replace', 'first', recorded: '10:15', independent: false), self::record('third', 'replace', recorded: '10:45', reviewed: '11:30', expires: '12:00')],
            'review-required',
        ];
        yield 'late review of parent cannot repair previous correction retroactively' => [
            [$first, self::record('replace', 'first', recorded: '10:15', reviewed: '11:45'), self::record('third', 'replace', recorded: '10:45', reviewed: '11:30')],
            'review-required',
        ];
    }

    #[DataProvider('invalidHistories')]
    public function testInvalidHistory(array $records): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SyntheticEvidenceHistory(new SyntheticNumericPolicy())->assess(
            $records, 'fixture:v1:segment-a:forward', 'minimum-width', self::time('12:00'), minimum: 900,
        );
    }

    public static function invalidHistories(): iterable
    {
        yield 'duplicate ID' => [[self::record('a'), self::record('a')]];
        yield 'missing parent' => [[self::record('a', 'missing')]];
        yield 'cross-revision correction' => [[self::record('a'), self::record('b', 'a', target: 'fixture:v2:segment-a:forward', recorded: '10:15')]];
        yield 'same-time correction' => [[self::record('a'), self::record('b', 'a')]];
        yield 'cycle' => [[self::record('a', 'b'), self::record('b', 'a', recorded: '10:15')]];
    }

    private static function record(
        string $id,
        ?string $parent = null,
        int $width = 910,
        string $target = 'fixture:v1:segment-a:forward',
        string $recorded = '10:00',
        string $reviewed = '11:00',
        string $expires = '23:00',
        ?string $withdrawn = null,
        ?string $disputed = null,
        bool $independent = true,
        bool $complete = true,
    ): SyntheticEvidenceRecord {
        $fact = new SyntheticNumericEvidence(
            $target, 'minimum-width', 'mm', $width, $width - 10, $width + 10,
            $complete, 'fictional-instrument', self::time('09:00'), self::time($recorded),
            self::time($reviewed), self::time($expires), $independent,
        );

        return new SyntheticEvidenceRecord(
            'fixture:'.$id, $fact, $parent === null ? null : 'fixture:'.$parent,
            $withdrawn === null ? null : self::time($withdrawn), $disputed === null ? null : self::time($disputed),
        );
    }

    private static function time(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-02T'.$time.':00Z');
    }
}
