=== StudyMan Tutoring Management ===
Contributors: studyman
Requires at least: 6.2
Tested up to: not yet tested
Requires PHP: 7.4
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

One-to-one tutoring management for StudyMan. Phase 1 (foundation) build for staging.

== Description ==

Foundation for the StudyMan one-to-one tutoring service: catalogue, tutors with explicit eligibility scopes, pricing, plans, tutor requests, settings and audit log. Booking, payments, sessions, feedback and payouts arrive in later phases. The plugin does not depend on any theme function.

== Installation ==

1. Use a staging copy of the website and take a full backup first.
2. Plugins > Add New > Upload Plugin, choose the zip, install and activate.
3. Open Tutoring > Dashboard and follow the setup checklist.

== Frequently Asked Questions ==

= Does deactivating or deleting the plugin remove data? =
No. Data is kept unless "Delete all plugin data on uninstall" is ticked in Settings and the confirmation phrase is typed.

= Does it handle payments? =
Not yet. From Phase 3 it will create WooCommerce orders and reuse your existing Razorpay gateway. It never reads or changes gateway credentials.

== Changelog ==

= 0.1.3 =
Phase 1 deep hardening release (bidirectional index & column-attribute schema verification, Throwable-safe transactions with uncertain COMMIT handling, expiry-verified lock renewal, per-link-type seed completion tracking, and permanent smtm_audit_log approval). See CHANGELOG.md.

= 0.1.2 =
Phase 1 pre-staging hardening release (strict InnoDB transactions, full schema verification, idempotent per-item seeding & retry, and CAS owner-token upgrade locking). See CHANGELOG.md.

= 0.1.1 =
Phase 1 audit remediation build. See CHANGELOG.md.

= 0.1.0 =
Phase 1 foundation build. See CHANGELOG.md.
