<?php

/**
 * The slice of wpdb the backfill lock uses, over the stub options array,
 * with MySQL's semantics for the three lock statements: INSERT IGNORE
 * inserts only when the name is free, and UPDATE and DELETE affect a row
 * only when every condition matches. Each call is one statement, as on a
 * real server. The object cache stubs record what was dropped.
 */

declare(strict_types=1);

final class WPStubWpdb
{
    public string $options = 'wp_options';

    /** @var list<string> */
    public array $queries = [];

    /** @param mixed ...$args */
    public function prepare(string $query, ...$args): string
    {
        $i = 0;

        return (string) preg_replace_callback('/%s/', static function () use (&$i, $args): string {
            return "'" . addslashes((string) $args[$i++]) . "'";
        }, $query);
    }

    public function query(string $sql): int|false
    {
        $this->queries[] = $sql;
        $v = self::values($sql);
        if (str_starts_with($sql, 'INSERT IGNORE INTO wp_options')) {
            [$name, $value] = $v;
            if (array_key_exists($name, WPStub::$options)) {
                return 0;
            }
            WPStub::$options[$name] = $value;
            WPStub::$autoload[$name] = false;

            return 1;
        }
        if (str_starts_with($sql, 'UPDATE wp_options SET option_value')) {
            [$new, $name, $old] = $v;
            if (!array_key_exists($name, WPStub::$options) || (string) WPStub::$options[$name] !== $old) {
                return 0;
            }
            WPStub::$options[$name] = $new;

            return 1;
        }
        if (str_starts_with($sql, 'DELETE FROM wp_options')) {
            [$name, $value] = $v;
            if (!array_key_exists($name, WPStub::$options) || (string) WPStub::$options[$name] !== $value) {
                return 0;
            }
            unset(WPStub::$options[$name]);

            return 1;
        }

        return false;
    }

    public function get_var(string $sql): ?string
    {
        $this->queries[] = $sql;
        if (str_starts_with($sql, 'SELECT option_value FROM wp_options WHERE option_name')) {
            $name = self::values($sql)[0];

            return array_key_exists($name, WPStub::$options) ? (string) WPStub::$options[$name] : null;
        }

        return null;
    }

    /** @return list<string> */
    private static function values(string $sql): array
    {
        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $sql, $m);

        return array_values(array_filter(
            array_map('stripslashes', $m[1]),
            static fn (string $value): bool => $value !== 'no'
        ));
    }
}

/** @var array<string, array<string, mixed>> */
$GLOBALS['wpstub_cache'] = [];

function wp_cache_get(string $key, string $group = ''): mixed
{
    return $GLOBALS['wpstub_cache'][$group][$key] ?? false;
}

function wp_cache_set(string $key, mixed $data, string $group = ''): bool
{
    $GLOBALS['wpstub_cache'][$group][$key] = $data;

    return true;
}

function wp_cache_delete(string $key, string $group = ''): bool
{
    $had = isset($GLOBALS['wpstub_cache'][$group][$key]);
    unset($GLOBALS['wpstub_cache'][$group][$key]);

    return $had;
}
