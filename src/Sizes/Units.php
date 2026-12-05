<?php

declare(strict_types=1);

namespace IndianOpinion\SrcsetTruth\Sizes;

/**
 * CSS length units accepted in a sizes value, and how the audit turns them
 * into CSS px (PRD cases 22 and 78).
 *
 * The list is every length unit in CSS Values and Units Level 4 plus the
 * container query units of CSS Containment Level 3. The HTML standard
 * allows any <length> in sizes except percentages, and says units relative
 * to the viewport use the document's viewport while every other unit is
 * read as in a media query: font-relative units use the initial font
 * (16 px), and container query units, having no container, fall back to the
 * small viewport.
 *
 * The audit knows only a viewport width. It converts absolute units, em and
 * rem, and the width-axis viewport and container units (inline axis read as
 * width, the initial writing mode being horizontal). Height-axis units,
 * vmin and vmax, and units that depend on font metrics (ex, ch, cap, ic, lh
 * and their root forms) are valid but evaluate to unknown.
 */
final class Units
{
    /** CSS px per unit. */
    private const ABSOLUTE = [
        'px' => 1.0,
        'cm' => 96.0 / 2.54,
        'mm' => 96.0 / 25.4,
        'q' => 96.0 / 101.6,
        'in' => 96.0,
        'pt' => 96.0 / 72.0,
        'pc' => 16.0,
    ];

    /** The initial font size, which em and rem resolve against in sizes. */
    public const ROOT_FONT_PX = 16.0;

    private const FONT_SIZE = ['em', 'rem'];

    private const FONT_METRIC = ['ex', 'ch', 'cap', 'ic', 'lh', 'rex', 'rch', 'rcap', 'ric', 'rlh'];

    /** 1% of the viewport width (container units fall back to the viewport). */
    private const VIEWPORT_WIDTH = ['vw', 'vi', 'svw', 'svi', 'lvw', 'lvi', 'dvw', 'dvi', 'cqw', 'cqi'];

    /** Need the viewport height. */
    private const VIEWPORT_OTHER = [
        'vh', 'vb', 'vmin', 'vmax',
        'svh', 'svb', 'svmin', 'svmax',
        'lvh', 'lvb', 'lvmin', 'lvmax',
        'dvh', 'dvb', 'dvmin', 'dvmax',
        'cqh', 'cqb', 'cqmin', 'cqmax',
    ];

    /**
     * Every accepted unit, lower case.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_merge(
            array_keys(self::ABSOLUTE),
            self::FONT_SIZE,
            self::FONT_METRIC,
            self::VIEWPORT_WIDTH,
            self::VIEWPORT_OTHER
        );
    }

    public static function isUnit(string $unit): bool
    {
        return in_array(strtolower($unit), self::all(), true);
    }

    /**
     * A regular expression alternation of every unit, longest first.
     */
    public static function pattern(): string
    {
        $units = self::all();
        usort($units, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return implode('|', $units);
    }

    /**
     * CSS px for one of the unit at the given viewport width, or null when
     * the audit cannot know it.
     */
    public static function toPx(string $unit, float $viewportWidth): ?float
    {
        $unit = strtolower($unit);
        if (isset(self::ABSOLUTE[$unit])) {
            return self::ABSOLUTE[$unit];
        }
        if (in_array($unit, self::FONT_SIZE, true)) {
            return self::ROOT_FONT_PX;
        }
        if (in_array($unit, self::VIEWPORT_WIDTH, true)) {
            return $viewportWidth / 100.0;
        }

        return null;
    }
}
