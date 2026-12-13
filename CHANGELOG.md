# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project
uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- The compatible provider base URL must use https and resolve only to
  public addresses. A loopback, private, link-local, carrier-grade NAT,
  reserved or IPv6 unique-local address, a host with any such address, or
  plain http is refused each time the caller is built, before any request,
  and the settings screen says why. A provider on the same machine or the
  local network needs the new filter `headline_options_allow_local_base_url`
  to return true. It is a filter and not a setting, so a site administrator
  on a network cannot switch it on.

- `wp headline-options reset-usage` now works as documented. 0.1.0 registered
  it only as `reset_usage`, which stays as an alias.

- `examples/score-without-wordpress.php` runs on a fresh clone. It loads
  `bootstrap.php`, which falls back to the plugin's own autoloader when there
  is no `vendor/`, instead of requiring `vendor/autoload.php`.

- Digits glued to any letter of a spaced script on their left (`COVID19`,
  `iPhone16`, `G20`, `A320`, `PM2.5`, `Under19`, `Top10`, `MP3`) are no
  longer read as numbers, so the numeral rules stop crediting and failing on
  them. The whole glued run is skipped, so `PM2.5` leaves no stray `5`. A
  currency short form (`Rs500`, `Re1`, `INR500`, `PKR500`, `Tk500`,
  `Rp5000`, `रु500`), an `x` between figures (`10x20`) and a fiscal or
  calendar period (`FY24`, `FY2025`, `CY25`, `Q1` to `Q4`, `H1`, `H2`,
  `Q3FY25`, upper case only) still make a number, and digits next to
  Chinese, Japanese, Korean, Thai or similar characters are still read as
  figures. Applies to headline and article alike.
- No longer checked: a number written straight after letters, unless the
  letters are one of the currency short forms or period prefixes above. A
  headline that says `iPhone17` when the article says `iPhone16`, or
  `Top20` when it says `Top10`, now passes the numeral rules.

- README: the Composer install now works while the Packagist listing is
  pending. It adds this repository, llm-json-php and script-share as `vcs`
  sources with `"no-api": true`, so no GitHub token is needed, gives the
  steps that put the plugin in the site's plugins folder rather than
  `vendor/` (allowing and requiring `composer/installers`, and
  `installer-paths` when `composer.json` is not in the WordPress root), and
  says that the site must load the project's `vendor/autoload.php` for the
  plugin to find the libraries. The old text said `composer/installers`
  would place the plugin, but nothing installed it.

## [0.1.0] - 2026-11-18

### Added

- "Suggest headlines" in the block editor panel and a reduced classic editor
  meta box: one model call per click through llm-json-php with a fixed JSON
  schema, or through a caller supplied by the `headline_options_caller`
  filter.
- Ten deterministic scoring rules: length in graphemes, clickbait phrases,
  withheld subject, numeral presence and support, entity support, shouting,
  punctuation, emoji, and script match (with script-share).
- Candidate cleaning: list markers, quotes, Markdown, HTML, label prefixes,
  controls; duplicates, the current headline and over-long lines dropped.
- "Use" edits the unsaved editor title only, with confirmation, a Previous
  list and a recorded choice. Free scoring of any typed headline.
- Site and per-user daily caps, a per-user rate limit, atomic counters, a
  per-post lock, the kill switch and `HEADLINE_OPTIONS_DISABLED`.
- spend-meter (contract 1) and prompt-library integration through their
  hooks.
- REST routes, PHP functions, actions and filters, and WP-CLI commands.
- Uninstall that removes every option, lock row, transient and meta key.
