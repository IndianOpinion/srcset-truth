<?php

declare(strict_types=1);

namespace IndianOpinion\SrcsetTruth\Backfill;

use IndianOpinion\SrcsetTruth\Logger;

/**
 * A run lock in one options row, written straight to the table so each
 * step is a single statement:
 *
 * - take a free lock: `INSERT IGNORE`, won when one row was inserted;
 * - take over an expired lock: `UPDATE ... WHERE option_value = <the
 *   expired value read>`, a compare-and-swap that only one taker wins;
 * - release: `DELETE ... WHERE option_value = <the value this holder
 *   wrote>`, so a holder that overran never deletes its successor's lock.
 *
 * The value is `<expiry>:<owner token>`. A bare number, as 0.1.0 wrote,
 * is read as an expiry with no owner, so a lock left by an update still
 * expires.
 */
final class Lock
{
    private string $name;

    private ?string $held = null;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function acquire(int $until): bool
    {
        global $wpdb;
        $value = $until . ':' . bin2hex(random_bytes(8));
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $this->name,
            $value
        ));
        if ($inserted === 1) {
            return $this->won($value);
        }
        $current = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $this->name
        ));
        if (!is_string($current)) {
            // Released between the two statements; the next run takes it.
            return false;
        }
        $expiry = self::expiry($current);
        if ($expiry !== null && $expiry >= time()) {
            return false;
        }
        $swapped = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $value,
            $this->name,
            $current
        ));
        if ($swapped !== 1) {
            return false;
        }
        Logger::log('Backfill lock had expired; taken over.');

        return $this->won($value);
    }

    /** Delete the row only if it still holds the value this holder wrote. */
    public function release(): void
    {
        if ($this->held === null) {
            return;
        }
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            $this->name,
            $this->held
        ));
        $this->held = null;
        $this->forgetCache();
    }

    /** The expiry in a lock value, old (bare number) or new format. */
    public static function expiry(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value) || preg_match('/^(\d+)(?::[0-9a-f]+)?$/', $value, $m) !== 1) {
            return null;
        }

        return (int) $m[1];
    }

    private function won(string $value): bool
    {
        $this->held = $value;
        $this->forgetCache();

        return true;
    }

    /** The row was written behind the options API; drop its cached copies. */
    private function forgetCache(): void
    {
        wp_cache_delete($this->name, 'options');
        $missing = wp_cache_get('notoptions', 'options');
        if (is_array($missing) && isset($missing[$this->name])) {
            unset($missing[$this->name]);
            wp_cache_set('notoptions', $missing, 'options');
        }
    }
}
