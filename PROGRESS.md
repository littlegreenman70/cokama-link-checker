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
