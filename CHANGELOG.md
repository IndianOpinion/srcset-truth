# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- Tests use PHPUnit attributes instead of doc-comment tags (four
  `@dataProvider`, and `@runInSeparateProcess` with `@preserveGlobalState`
  on the file-mode test), so the suite runs without deprecations on
  PHPUnit 11 and keeps every case on PHPUnit 12. A new test fails if
  doc-comment metadata comes back. No change to the plugin.
- README: the Composer install now works while the Packagist listing is
  pending. It adds the GitHub repository as a `vcs` source with
  `"no-api": true`, so no GitHub token is needed, and gives the steps that
  put the plugin in the site's plugins folder rather than `vendor/`:
  allowing and requiring `composer/installers`, and `installer-paths` when
  `composer.json` is not in the WordPress root. (#10)

### Fixed

- `wp srcset-truth remove-siblings --yes` runs again. The synopsis declared
  `--yes` bare, which WP-CLI cannot parse, so it warned on every run and
  rejected the flag, while the command refused to run without it; the
  documented removal could never happen. The synopsis is now `[--yes]`, and
  the command still refuses without it (#22).
- `wp srcset-truth status` refuses unknown flags and positional arguments
  with exit 1, as WP-CLI does for commands with a synopsis. Before, a typo
  such as `--formt=json` was silently ignored (#23).
- Sizes values and width maps accept every CSS length unit, not only `px`,
  `vw`, `em` and `rem`: the small, large and dynamic viewport units (`svw`,
  `dvw`, `lvh` and the rest), `vi`, `vb`, `vmin`, `vmax`, container query
  units (`cqw` and the rest), absolute units (`pt`, `cm` and so on) and
  font units (`ch`, `ex`, `lh` and so on). Before, a theme using them got
  no correction. The audit evaluates the width-based ones and absolute
  units, and reports the rest as unknown. `300pt` is now valid. (#12)
- The audit compares the port as well as the host when it decides whether a
  URL is this site's: the page it fetches, redirects it follows and images
  it sizes with HEAD. A scheme's default port counts as no port. Before, a
  URL on another port of the same host was treated as this site. (#5)
- Mapping an image URL to its upload file treats a scheme's default port as
  no port, so `https://example.org:443/wp-content/uploads/...` and
  `http://example.org:80/...` are the site's own files. Before, such an image
  got no WebP `<source>` and the audit reported it differently from the same
  image written without the port.

### Planned

- AVIF as a second `<source>` (deferred from 0.1.0: AVIF encodes are several
  times slower than WebP and encoder support is patchy).

## [0.1.0] - 2026-11-13

### Added

- Sizes correction: detects core's default `sizes`, resolves a template key
  and a slot, and replaces the value from a width map supplied by filters or
  the `grid` preset. Validated grammar, capping at the image width, the
  `auto` rule, one classifier for every path.
- Slot API: `with_slot()`, `push_slot()`, `pop_slot()`, `current_slot()`,
  `sibling_path()`, `sibling_url()`, `compile_sizes()`.
- WebP siblings at upload for the main file and `medium`, `medium_large`,
  `large`, with Imagick or GD: real-type detection, alpha, colour profiles,
  animated GIFs, atomic writes, size and frame limits, keep-only-if-smaller.
- Background backfill: cursor from the newest ID, 45 s budget, single-run
  lock, full-pass tracking.
- Serving: `<picture>` wrapping with a WebP `<source>` (default), so browsers
  without WebP fall back to the untouched `<img>`; type-aware in-place
  rewriting of `srcset` and `src` is an opt-in (`srcset_truth_picture_wrap`
  returning `false`) because it breaks images in those browsers. Images
  printed with `wp_get_attachment_image()` are wrapped through its output
  filter.
- Buffer mode for theme-hard-coded tags, and an opt-in LCP fix with preload.
- WP-CLI: `audit`, `generate`, `status`, `map`, `remove-siblings`.
- Site Health checks, an administrator slot probe, a Settings, Media section.
- `SRCSET_TRUTH_DISABLE` constant.

[Unreleased]: https://github.com/IndianOpinion/srcset-truth/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/srcset-truth/releases/tag/v0.1.0
