=== TraceMetrik - Impact Analyzer ===
Contributors: YOUR_WORDPRESS_ORG_USERNAME
Tags: debugging, performance, plugin monitoring, diagnostics
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compare website diagnostics before and after plugin changes.

== Description ==

Run an anonymous homepage or selected public page loopback scan and compare the latest two snapshots. Records HTTP response duration and status, peak PHP memory, database query count, PHP duration, and a limited fatal-error indicator when the authenticated probe executes. Captures active plugin versions and observed plugin lifecycle events. Keeps up to 30 scans and 30 activity records locally. CSV exports contain scan metrics and page URL. Existing scan history is retained across upgrades. No external service, telemetry, or automatic plugin changes.

== Installation ==

1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open Tools > TraceMetrik – Impact Analyzer.
4. Run a baseline scan on staging, change one plugin, and run another scan.

== Frequently Asked Questions ==

= Why are metrics unavailable? =

Caching, firewall restrictions, redirects, blocked loopback requests, or early PHP failures may prevent the diagnostic probe from executing. HTTP duration is not browser page load or TTFB. The fatal indicator is not a comprehensive error log. Results show correlation, not confirmed causation. Installation events may lack plugin identifiers in some upgrader flows.

= Does this test checkout or JavaScript? =

No. Browser tests, visual comparisons, automatic isolation, scheduled scans, alerts and rollback are outside this MVP.

= Is multisite supported? =

This MVP targets single-site installations. Network-wide monitoring and cleanup are not implemented.

== Privacy ==

Diagnostic records are stored in the local WordPress database. Records may include public page URLs, plugin names and versions, external HTTP hostnames observed during the probe, and plugin-relative error locations. SQL text, credentials, and raw error messages are not recorded. The plugin itself does not transmit diagnostic records to third parties. A manually initiated scan loads a public page on the same site, which may trigger the site's existing integrations. Administrators can export or clear records. Uninstall removes records for the current site.

== Screenshots ==

1. Add an accurate description of screenshot-1.png.
2. Add an accurate description of screenshot-2.png.

== Changelog ==

= 1.3.5 =
* Rename to TraceMetrik and update slug, text domain and admin links. Preserve existing diagnostic storage.

= 1.3.4 =
* Remove restricted naming term from display name, slug and text domain.

= 1.3.3 =
* Prevent duplicate class declarations with the legacy plugin and avoid duplicate monitoring hooks during migration.

= 1.3.2 =
* Rename plugin and update text domain and admin links.
* Make scan nonce verification explicit and sanitize page selection.
* Render page options with individually escaped attributes and labels.

= 1.3.1 =
* Add dashboard feedback for completed scans, clearing data and invalid or busy requests.
* Prevent clearing records during an active scan and remove temporary probe data when clearing.
* Handle missing probe metrics and normalize fallback page selection.
* Add privacy documentation and bundled GPL license.

= 1.3.0 =
* Bounded probe-only database query attribution without storing SQL.
* Observed HTTP request timing and timed-call counts.
* Median response time from three to five matching successful scans.
* Profiling is partial and adds overhead; total per-plugin execution time is not measured.

= 1.2.0 =
* Probe-only HTTP call attribution and duplicate registered script source warnings.
* Retain selected page after scanning. Single-change association report.
* No automatic plugin deactivation or confirmed conflict diagnosis.

= 1.1.0 =
* Responsive dashboard, summary cards, response history chart and percentage changes.
* Selected public page scans with same-page comparison.
* Installed plugin display names and limited plugin-relative fatal error location.
* Existing storage keys and uninstall behavior retained.

= 1.0.0 =
* Initial diagnostic MVP.