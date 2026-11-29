=== iWorks.ie Gentle Link Checker ===
Contributors: littlegreenman
Tags: broken links, link checker, seo, 404, crawl
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checks links on your pages in small batches and lists broken, redirected and blocked ones. It never edits your content.

== Description ==

iWorks.ie Gentle Link Checker looks through your posts and pages for links, then checks them a few at a time so shared hosting stays happy.

**Nothing locked, no Pro version.** The full checker is in this plugin.

It never edits your posts. Version 1.0.0 does not rewrite URLs in content. You get a list with Recheck, Ignore and a CSV export, plus Edit and View links for the post each URL sits in.

= What it does =

* Collects links in batches of 50 posts so large sites do not time out
* Checks five URLs per request, with a one-second pause between batches
* Sends a HEAD request first, then GET if needed, through WordPress's safe HTTP API (private and local IPs are blocked)
* Limits itself to two requests per host in each batch, and fetches each unique URL once per scan
* Treats 404 and 410 as broken, 5xx as server errors, 401/403/429 as "Couldn't verify" (many sites block bots), and 301/302/307/308 as redirected
* Checks relative and same-site links, including the www twin of your home host
* Optional weekly background scan (off by default)

More free plugins and help from iWorks: https://iworks.ie/wp-tools/

== Installation ==

1. Upload the `iworksie-link-checker` folder to `/wp-content/plugins/`, or install the zip from Plugins → Add New.
2. Activate the plugin.
3. Open **iWorks Tools → Link Checker** and click **Start scan**.

== Frequently Asked Questions ==

= Does this change my posts? =

No. It only reads them. There is no automatic find-and-replace in 1.0.0.

= Why is a link marked "Couldn't verify" instead of broken? =

A 401, 403, 429, 999 or a timeout often means the other site blocked the checker, not that the page is gone. Those are listed separately so you can decide.

= Nothing locked, no Pro version? =

Yes. There is no paid upgrade inside this plugin.

== External services ==

This plugin contacts each URL linked from your content to check it. It sends a HEAD request (and a GET of at most 32 KB if HEAD is not useful) with the User-Agent `iWorks.ie Link Checker/1.0 (+https://iworks.ie/wp-tools/link-checker/)`. That happens only when you run a scan, when a weekly scan you switched on is running, or when you click Recheck. Nothing is sent to iWorks.

== Changelog ==

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.0.0 =
First public release.
