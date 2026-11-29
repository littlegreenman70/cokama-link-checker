# Decisions

| Date (Europe/Dublin) | Decision | Reason |
|----------------------|----------|--------|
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
