<?php

declare(strict_types=1);

namespace IndianOpinion\SrcsetTruth\Tests\Integration;

use IndianOpinion\SrcsetTruth\Backfill\Backfill;
use IndianOpinion\SrcsetTruth\Backfill\Lock;
use IndianOpinion\SrcsetTruth\Tests\TestCase;

/**
 * Issue #25: each Lock instance stands for one process. All of them share
 * the options table double, which applies MySQL's semantics to the lock's
 * statements.
 */
final class LockTest extends TestCase
{
    public function testALateReleaseKeepsTheTakeoverHoldersLock(): void
    {
        $a = new Lock(Backfill::LOCK_OPTION);
        $b = new Lock(Backfill::LOCK_OPTION);
        $c = new Lock(Backfill::LOCK_OPTION);

        self::assertTrue($a->acquire(time() + 60));
        self::assertFalse($b->acquire(time() + 60), 'held');

        // A overruns: its expiry passes while it is still running.
        $aRow = (string) get_option(Backfill::LOCK_OPTION);
        update_option(Backfill::LOCK_OPTION, (string) (time() - 5) . substr($aRow, (int) strpos($aRow, ':')));
        self::assertTrue($b->acquire(time() + 60), 'takeover of an expired lock');
        $bRow = get_option(Backfill::LOCK_OPTION);

        $a->release();
        self::assertSame($bRow, get_option(Backfill::LOCK_OPTION), "A's late release leaves B's row");
        self::assertFalse($c->acquire(time() + 60), 'C is refused while B holds the lock');

        $b->release();
        self::assertFalse(get_option(Backfill::LOCK_OPTION, false));
        self::assertTrue($c->acquire(time() + 60));
    }

    public function testOnlyOneOfTwoTakersWinsAnExpiredLock(): void
    {
        update_option(Backfill::LOCK_OPTION, (string) (time() - 5) . ':00aa00aa00aa00aa');
        $first = new Lock(Backfill::LOCK_OPTION);
        $second = new Lock(Backfill::LOCK_OPTION);
        self::assertTrue($first->acquire(time() + 60));
        self::assertFalse($second->acquire(time() + 60), 'the second taker sees a live lock');

        // Both read the same expired value; the compare-and-swap lets one win.
        update_option(Backfill::LOCK_OPTION, (string) (time() - 5) . ':00bb00bb00bb00bb');
        $wpdb = $GLOBALS['wpdb'];
        $expired = (string) get_option(Backfill::LOCK_OPTION);
        $sql = "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s";
        self::assertSame(1, $wpdb->query($wpdb->prepare($sql, (time() + 60) . ':01', Backfill::LOCK_OPTION, $expired)));
        self::assertSame(0, $wpdb->query($wpdb->prepare($sql, (time() + 60) . ':02', Backfill::LOCK_OPTION, $expired)));
    }

    public function testALockWrittenBy010StillExpiresAndIsReplaced(): void
    {
        add_option(Backfill::LOCK_OPTION, time() + 100, '', false);
        $lock = new Lock(Backfill::LOCK_OPTION);
        self::assertFalse($lock->acquire(time() + 60), 'an old-format live lock holds');
        self::assertStringStartsWith('held until ', Backfill::lockState());

        update_option(Backfill::LOCK_OPTION, time() - 5);
        self::assertSame('expired', Backfill::lockState());
        self::assertTrue($lock->acquire(time() + 60));
        self::assertMatchesRegularExpression('/^\d+:[0-9a-f]{16}$/', (string) get_option(Backfill::LOCK_OPTION));
        self::assertStringStartsWith('held until ', Backfill::lockState());
    }

    public function testReleasingALockNeverTakenDeletesNothing(): void
    {
        $holder = new Lock(Backfill::LOCK_OPTION);
        self::assertTrue($holder->acquire(time() + 60));
        $row = get_option(Backfill::LOCK_OPTION);
        (new Lock(Backfill::LOCK_OPTION))->release();
        self::assertSame($row, get_option(Backfill::LOCK_OPTION));
    }

    public function testABackfillRunReleasesOnlyItsOwnLock(): void
    {
        Backfill::setSource($this->source([]));
        self::assertTrue(Backfill::run()['ran']);
        self::assertFalse(get_option(Backfill::LOCK_OPTION, false), 'released after the run');

        $other = new Lock(Backfill::LOCK_OPTION);
        self::assertTrue($other->acquire(time() + 60));
        self::assertFalse(Backfill::run()['ran'], 'another process holds it');
        Backfill::unlock();
        self::assertNotFalse(get_option(Backfill::LOCK_OPTION, false), "a run that did not take the lock leaves it");
    }
}
