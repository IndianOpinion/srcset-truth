<?php

declare(strict_types=1);

namespace IndianOpinion\SrcsetTruth\Tests\Integration;

use IndianOpinion\SrcsetTruth\Backfill\Backfill;
use IndianOpinion\SrcsetTruth\Files\SkipLedger;
use IndianOpinion\SrcsetTruth\Plugin;
use IndianOpinion\SrcsetTruth\Settings;
use IndianOpinion\SrcsetTruth\Tests\TestCase;

/**
 * Issue #24: on multisite each site keeps its own options and cron array,
 * and the backfill event is scheduled on every site. Uninstall and a
 * network deactivation must clear all of them.
 */
final class MultisiteTest extends TestCase
{
    private function seedSite(int $site): void
    {
        switch_to_blog($site);
        update_option(Settings::OPTION, Settings::defaults());
        update_option(Backfill::STATE_OPTION, ['cursor' => 3]);
        update_option(Backfill::LOCK_OPTION, time() + 60);
        update_option(SkipLedger::OPTION, ['a' => ['m' => 1, 's' => 1, 'r' => 'x', 't' => 1]]);
        update_option('another_plugin', 'kept');
        \WPStub::$cron[Backfill::HOOK] = ['time' => time(), 'schedule' => Backfill::SCHEDULE];
        \WPStub::$cron['another_hook'] = ['time' => time(), 'schedule' => 'hourly'];
        \WPStub::$postMeta[7]['_srcset_truth'] = ['old'];
        restore_current_blog();
    }

    /** @return array{options: list<string>, cron: list<string>, meta: bool} */
    private function siteState(int $site): array
    {
        switch_to_blog($site);
        $state = [
            'options' => array_keys(\WPStub::$options),
            'cron' => array_keys(\WPStub::$cron),
            'meta' => isset(\WPStub::$postMeta[7]['_srcset_truth']),
        ];
        restore_current_blog();

        return $state;
    }

    public function testUninstallClearsEverySite(): void
    {
        \WPStub::$multisite = true;
        \WPStub::$sites = [1, 2, 3];
        foreach (\WPStub::$sites as $site) {
            $this->seedSite($site);
        }

        if (!defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'srcset-truth/srcset-truth.php');
        }
        require dirname(__DIR__, 2) . '/uninstall.php';

        self::assertSame(1, get_current_blog_id(), 'uninstall returns to the site it started on');
        foreach (\WPStub::$sites as $site) {
            self::assertSame(
                ['options' => ['another_plugin'], 'cron' => ['another_hook'], 'meta' => false],
                $this->siteState($site),
                'site ' . $site
            );
        }
    }

    public function testNetworkDeactivationClearsTheEventOnEverySite(): void
    {
        \WPStub::$multisite = true;
        \WPStub::$sites = [1, 2];
        $this->seedSite(1);
        $this->seedSite(2);

        Plugin::deactivate(true);

        self::assertSame(1, get_current_blog_id());
        foreach ([1, 2] as $site) {
            self::assertSame(['another_hook'], $this->siteState($site)['cron'], 'site ' . $site);
        }
    }

    public function testDeactivationOnOneSiteLeavesTheOthers(): void
    {
        \WPStub::$multisite = true;
        \WPStub::$sites = [1, 2];
        $this->seedSite(1);
        $this->seedSite(2);

        switch_to_blog(2);
        Plugin::deactivate(false);
        restore_current_blog();

        self::assertSame(['another_hook'], $this->siteState(2)['cron']);
        self::assertSame([Backfill::HOOK, 'another_hook'], $this->siteState(1)['cron']);
    }
}
