# Progress

## 2026-11-29

- Repo created: https://github.com/littlegreenman70/iworksie-link-checker
- Branch `claude/iworksie-link-checker-1.0.0` from main (README + LICENSE only on main).
- Scaffolded from the existing suite plugin layout (composer, Strauss, CI, phpcs, phpstan, phpunit).
- Built LC1–LC11. PR #1 opened (not merged).
- Final commit `bde328077e70320e791f05fd0623a710c584b0a5`. CI all green. PR #1 not merged.
- Readme `== External services ==` is a top-level section.
- Transport `other`/`blocked` grouped as Couldn't verify (L13), not Broken.
- Resume stays available after a failed AJAX start, and on reload if a scan is in progress (LC10).
- Local: lint/analyse/unit 32 / integration 4 green. Plugin Check on unzipped shipped zip: 0 errors, 0 warnings.
- Zip SHA-256: `018039f3d2c88320c4d2b6f0afdba8080e218021b2ce33201ec922304f73f136`
- Installed on www.iworks.new from the zip, version 1.0.0, no `.git`.
- Playwright screenshots in `~/Downloads/iworks-new-plugins/screens/iworksie-link-checker/`.
- Next: push, wait for CI green on the final commit, then Stage 1 gate for this plugin.

## 2026-11-30

- Working on review fixes for 1.0.1 on branch `claude/iworksie-link-checker-1.0.0` (PR #1, not merged).
- Finding 1: `checked_scan_id` so every scan re-checks existing links.
- Finding 2: redirects graded by final status.
- Finding 3: keep text domain; `SUBMISSION-NOTES.md` (not in the zip).
- Finding 4: GET fallback after any HEAD 4xx.
- Finding 5: tick lock, UNIQUE `(post_id, url_hash)`, weekly scan will not restart a running scan.
- Finding 6 and 13: CSV formula prefix and unbounded batched export.
- Finding 7: dropped `iwielc_url_cache`.
- Findings 8-12, 14-15: schemes, fragments, join_relative, JS notices, multisite uninstall, settings saved notice, phpcs summaries, version 1.0.1.
- Local: composer lint/analyse, 57 unit, 8 integration. Plugin Check on unzipped zip: 0 errors, 0 warnings.
- Zip SHA-256: `0b7b26087d8997886a71c8e809282a16bbe6d4458768d6aec14e735c31068038`
- PR #1 title set to 1.0.1. Final commit `9d6e793dfb94213a70813759d71c0867ee3c22d5`. CI all green including PHP 7.4 smoke (`PASS  version 1.0.1` on WordPress 6.5.15, PHP 7.4.33).
- 1.0.0 → 1.0.1 upgrade on www.iworks.new: 164 rows kept, UNIQUE `post_url`, `checked_scan_id` added. Version 1.0.1, no `.git`.
- Playwright screens in `~/Downloads/iworks-new-plugins/screens/iworksie-link-checker/1.0.1/`.
- Live iworks.ie not touched. PR not merged.

- Prompt 13: version aligned to 1.2.19 with the rest of the iWorks.ie suite. No functional changes.
- `Installer::DB_VERSION` stays 1.0.1 (schema).
- Added `== Screenshots ==` captions for wordpress.org assets.

## v1.2.20 Cokama rename (2026-12-01 Europe/Dublin)

- Renamed to Cokama Link Checker (`cokama-link-checker`, `COKAMA_LC_`, `cokama_lc_`).
- Shared core 1.3.0 (`cokama/tools-core`).
- Path helpers use WordPress directory APIs. Output escaped late.

## 2026-12-01 (Prompt 15 follow-up)

- Require tagged `cokama/tools-core` ^1.3 so CI can resolve the renamed core on GitHub main.

## Prompt 15: translation pass (2026-12-15)

- Every PHP, JS and user-facing literal wrapped with gettext functions using the literal `cokama-link-checker` domain, with `/* translators: */` comments and numbered placeholders where needed.
- `languages/cokama-link-checker.pot` regenerated after the core domain rewrite so it includes bundled core strings.
- Draft `de_DE`, `fr_FR`, `es_ES`, `it_IT`, `nl_NL` `.po`, `.mo` and JS `.json` files added; `bin/build-i18n.sh` and `bin/build.php` include `languages/` in builds.
- `bin/check-i18n.sh` added and wired into CI; readme changelog and translate.wordpress.org FAQ entry added under 1.2.21.
- Translation proof PHPUnit integration test added; quick targeted run passed. Next: nightly review (full PHPUnit, Playwright, screenshots, local smoke, Plugin Check, zip build, CI checks).
