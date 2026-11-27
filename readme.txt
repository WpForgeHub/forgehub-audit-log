=== ForgeHub Admin Activity & Audit Log Lite ===
Contributors: wpforgehub
Tags: audit log, activity log, security, user login, admin log
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track post deletions, plugin activations/deletions, and user logins with user ID, IP, and timestamp (50-record Free log), plus Pro export and alerts.

== Description ==

**ForgeHub Admin Activity & Audit Log Lite** gives you a lightweight, zero-bloat local audit trail of critical admin actions—without cloud SaaS dependencies, external API calls, or database bloat.

### Key Features (Free Version)
* **Core Security Event Tracking**: Automatically logs post/page trash & permanent deletion, plugin activation/deactivation/deletion, and user logins (plus optional failed logins).
* **Complete Actor Context**: Every record captures User ID, Username, Event Type, Target Object, sanitized IP Address, and UTC Timestamp in a dedicated indexed database table.
* **Rolling 50-Record Limit (Zero Bloat)**: Keeps the latest 50 events automatically pruned in Free so your database stays fast and compact.
* **Clean Admin Viewer**: Inspect recent activity right from **Settings > Audit Log** with one-click log clearing and WCAG 2.1 AA high-contrast badges.
* **Zero External Calls & Emergency Bypass**: 100% local PHP/SQL with zero frontend assets. Add `define( 'WPFH_AAL_DISABLE', true );` in `wp-config.php` to pause logging anytime.

### Pro Features (Separate Commercial Plugin)
Need long-term compliance logs and instant escalation alerts? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/audit-log/) and is not bundled in this free plugin:
* **Unlimited Log Retention**: Remove the 50-record cap or configure custom retention windows (e.g., 90, 180, or 365 days).
* **Advanced Filtering & Pagination**: Filter logs by User, Event Type, Date Range, and keyword search across IPs and objects.
* **One-Click CSV Export**: Download filtered or full audit trails as UTF-8 CSV with spreadsheet formula-injection protection.
* **Instant New Administrator Email Alerts**: Receive an immediate security email whenever a new Administrator account is created or an existing user is promoted to Administrator.

== Installation ==

1. Upload the `forgehub-audit-log` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Open **Settings > Audit Log** to inspect recent events and configure tracking toggles.

== Frequently Asked Questions ==

= Does this plugin send audit data to an external server? =
No. All logs are stored 100% locally in your site's own database (`wpfh_aal_logs` table) with zero external API calls.

= How many records are kept in the Free version? =
Free automatically retains the latest 50 activity records so your database never grows unbounded. Upgrade to Pro for unlimited retention or custom day-based pruning.

= Does it slow down my site's frontend? =
No. The plugin loads zero frontend CSS or JavaScript and only writes to the database when a tracked admin or login event occurs.

= Can I export logs for client or compliance audits? =
Yes. The Pro edition includes one-click UTF-8 CSV export supporting all active user, event, and date-range filters.

== Screenshots ==

1. ForgeHub Admin Activity & Audit Log Lite settings and live activity log viewer showing KPI cards, event badges, IP addresses, and tracking controls.

== Changelog ==

= 1.0.0 =
* Initial stable release with post deletion, plugin activation/deactivation/deletion, and user login tracking (50-record Free rolling log) plus Pro unlimited retention, advanced filtering, CSV export, and instant new-administrator email alerts.
