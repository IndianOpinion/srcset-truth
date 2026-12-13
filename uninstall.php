<?php

/**
 * Uninstall: removes options, the lock, the cron event and any post meta
 * from older builds, on every site of a multisite network. Sibling files
 * are kept on purpose: cached pages and CDNs may still reference them. Run
 * `wp srcset-truth remove-siblings --yes` first, after a cache purge, to
 * delete them.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    return;
}

$srcset_truth_uninstall_site = static function (): void {
    foreach (['srcset_truth_settings', 'srcset_truth_backfill_state', 'srcset_truth_backfill_lock', 'srcset_truth_skips'] as $option) {
        delete_option($option);
    }
    wp_clear_scheduled_hook('srcset_truth_backfill');
    delete_post_meta_by_key('_srcset_truth');
};

if (is_multisite()) {
    // Each site has its own options and cron array; the backfill event is
    // scheduled on every site the plugin ran on.
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $srcset_truth_site) {
        switch_to_blog((int) $srcset_truth_site);
        $srcset_truth_uninstall_site();
        restore_current_blog();
    }
} else {
    $srcset_truth_uninstall_site();
}
