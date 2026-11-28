=== TraceMetrik – WordPress Performance & Impact Analyzer ===
Contributors: Riddhi sharma 
Tags: debugging, performance, plugin monitoring, diagnostics
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compare WordPress website diagnostics before and after plugin changes. Monitor PHP execution time, memory usage, database queries, HTTP response duration, and observed plugin activity. Compare diagnostic snapshots and export reports to CSV.

== Description ==

Understand what changes on your WordPress website when plugins are installed, updated, or modified.

TraceMetrik – WordPress Performance & Impact Analyzer helps administrators investigate website performance changes using diagnostic snapshots and plugin activity observations.

Key Features

Website Performance Monitoring: Measure HTTP response duration, HTTP status, PHP execution duration, peak PHP memory, and database query count during diagnostic scans.
Before-and-After Comparison: Compare the latest two diagnostic snapshots to identify changes in measured performance metrics.
Plugin Activity Tracking: Capture active plugin versions and observed plugin lifecycle events.
Diagnostic Reports: View scan results and compare changes in website performance.
CSV Export: Export diagnostic records and associated page URLs for further analysis.
Selected Page Scanning: Run diagnostic scans against the homepage or a selected public page.
Local Data Storage: Keep diagnostic records in your WordPress database.
Privacy Focused: No external service, telemetry, or automatic plugin modifications.
How It Works

Run a baseline diagnostic scan.
Install, update, or change a plugin.
Run another scan on the same page.
Compare the latest two diagnostic snapshots.
Export diagnostic data to CSV when needed.
TraceMetrik retains up to 30 diagnostic scans and 30 plugin activity records locally. Existing scan history is retained across upgrades.

Important Technical Notes

HTTP response duration is not equivalent to browser page-load time, Time to First Byte (TTFB), or Core Web Vitals.

The diagnostic results provide performance observations and correlations. They do not establish confirmed plugin conflicts or prove that a particular plugin caused a performance change.

Some diagnostic metrics may be unavailable if the probe cannot execute successfully.

== Installation ==

1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate TraceMetrik.
3. Open Tools > TraceMetrik – Impact Analyzer.
4. Run a baseline scan on a staging website.
5. Change or update a plugin.
6. Run another scan and compare the results.


== Frequently Asked Questions ==

= Why are some diagnostic metrics unavailable? =

Caching, firewall restrictions, redirects, blocked loopback requests, or early PHP failures may prevent the diagnostic probe from executing.

HTTP duration is not browser page-load time or TTFB. The fatal-error indicator is limited and is not a comprehensive PHP error log.

Results show correlations and observed changes, not confirmed causation. Plugin installation events may lack plugin identifiers in some upgrader flows.

= Does TraceMetrik test checkout functionality or JavaScript performance? =

No. Browser-based testing, JavaScript profiling, visual comparisons, automatic plugin isolation, scheduled scans, alerts, and rollback are outside the current MVP.

= Does TraceMetrik automatically deactivate plugins? =

No. TraceMetrik does not automatically deactivate, modify, or roll back plugins.

= Is multisite supported? =

The current version targets single-site WordPress installations. Network-wide monitoring and cleanup are not implemented.

== Privacy ==

Diagnostic records are stored in the local WordPress database.

Records may include public page URLs, plugin names and versions, external HTTP hostnames observed during the probe, and plugin-relative error locations.

SQL text, credentials, and raw error messages are not recorded.

The plugin itself does not transmit diagnostic records to third parties.

A manually initiated scan loads a public page on the same website, which may trigger existing website integrations.

Administrators can export or clear diagnostic records. Uninstalling the plugin removes records for the current site.

== Screenshots ==

1. Main dashboard showing the diagnostic summary and scan information.
2. Website diagnostic scan results showing HTTP response duration, PHP execution duration, memory usage, and database query count.
3. Comparison between two diagnostic snapshots showing changes in measured website performance.
4. Plugin activity information showing observed plugin lifecycle events and version details.
5. CSV export interface for downloading diagnostic records.
6. CSV export interface for downloading diagnostic records.

== Changelog ==
= 1.0.0 =
* Initial diagnostic MVP.