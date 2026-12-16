# Decisions

| Date (Europe/Dublin) | Decision | Reason |
|----------------------|----------|--------|
| 2026-12-01 | Rename to Cokama Link Checker 1.2.21 (`cokama-link-checker`). | wordpress.org pending review: iWorks.ie overlaps another publisher. |
| 2026-11-29 | Prefix `iwielc` / `IWIELC`, namespace `IWorksIE\LinkChecker` | Prompt 12. |
| 2026-11-29 | No automatic editing of post content in 1.0.0 | Prompt: list Recheck/Ignore only; rewriting HTML is a later, riskier feature. |
| 2026-11-29 | Capability is `manage_options` even on multisite | Prompt: every screen and AJAX handler checks `manage_options`; the plugin works per site. |
| 2026-11-29 | No WP-CLI command in 1.0.0 | Not requested; keeps the first release smaller. |
| 2026-11-29 | HEAD with `redirection => 0` so 301/302/307/308 stay in Redirected | Following redirects would turn them into 200 OK and hide the redirect. |
| 2026-11-29 | Draft at `~/Downloads/gentle-link-checker-draft.txt` used as the idea, not shipped | Draft loaded every post at once and truncated the table. |
| 2026-11-29 | Rate link still points at wordpress.org/plugins/iworksie-link-checker/ | Matches the rest of the suite footer. This plugin is not submitted from this work. |
| 2026-11-29 | Tested up to 7.1 | Latest WordPress tag is 7.1.5. |
| 2026-11-29 | Uninstall integration test asserts the DROP SQL, not SHOW TABLES | WP's PHPUnit harness rewrites `DROP TABLE` to `DROP TEMPORARY TABLE`, so the real table remains in the test DB. Smoke/Docker uninstall is the real drop. |
| 2026-11-29 | Transport errors that are not DNS, refused or timeout are "Couldn't verify", never Broken | L13: loopback blocked by `wp_safe_remote_*` is a check that could not run, not a 404. |
| 2026-11-29 | Resume is enabled after a failed Start AJAX call, and on reload if a scan is still in progress | LC10: the user must be able to continue from where it stopped. A failed start must not leave Resume disabled. |
| 2026-11-30 | Keep text domain `iworksie-link-checker` | Review finding 3. wordpress.org would likely slug this as `iworks-ie-gentle-link-checker` from the plugin name. Ask for `iworksie-link-checker` on the submission form (`SUBMISSION-NOTES.md`). If wordpress.org assigns a different slug, the text domain and `wporg_url` must be changed to match before release. |
| 2026-11-30 | Drop `iwielc_url_cache` | Review finding 7. `apply_cached_hash` already copies a result to other rows with the same hash in the current scan. |
| 2026-11-30 | `INSERT ... ON DUPLICATE KEY UPDATE` with duplicated bind params | Avoid MySQL 8.0.20 `VALUES()` alias so MariaDB 12 and MySQL 8 both work. |
| 2026-11-30 | Grade redirects by the final status | A 301 that ends at 200 is Redirected; a 301 that ends at 404/410/DNS/refused is Broken; 5xx is Server error; 401/403/429/999/timeout is Couldn't verify; hop limit is Couldn't verify ("Too many redirects"). Status column shows `301 -> 404`. |
| 2026-11-30 | Tested up to 7.1 | wordpress.org core version-check current offer is 7.1.5 (Europe/Dublin, 2026-11-30). |
| 2026-11-30 | CSV formula prefix with a single quote | Cells starting with `=`, `+`, `-`, `@`, tab or CR are prefixed so spreadsheets do not run them as formulas. |
| 2026-11-30 | Plugin URI and Author URI stay different | Plugin URI `https://iworks.ie/wp-tools/link-checker/`, Author URI `https://iworks.ie/`. |
| 2026-11-30 | Bump plugin to 1.2.19; leave `DB_VERSION` at 1.0.1 | Align with the suite. Schema did not change. |

## Prompt 15: translation pass (2026-12-15)

- Shipped draft translations for de_DE, fr_FR, es_ES, it_IT and nl_NL; Irish (ga_IE) excluded for v1. Every .po header carries `X-Generator: Cokama draft` and a translator comment asking for a native speaker review.
- Core text domain is the literal `cokama-tools-core` in `cokama-tools-core` source; the build/Strauss post-step rewrites it to the plugin slug in bundled `vendor-prefixed`, so the plugin POT includes core strings and core strings translate under the plugin domain.
- Free wordpress.org plugins do not call `load_plugin_textdomain()`; `Domain Path: /languages` is kept. JavaScript uses `wp.i18n`, `wp_set_script_translations()` and `wp i18n make-json --no-purge`.
- `bin/check-i18n.sh` skips `build/` artifacts so prebuilt bundles are not scanned as source.
- Version stays 1.2.21, Stable tag unchanged. No zip built or replaced, no SVN commit and no wordpress.org submission in this prompt.
