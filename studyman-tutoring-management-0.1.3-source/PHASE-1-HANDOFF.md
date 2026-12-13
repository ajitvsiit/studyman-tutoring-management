# StudyMan Tutoring Management: Phase 1 completion report

Version 0.1.3 · Phase 1 (Foundation — deep hardening) · built to the approved Phase 0 v0.3 specification.
**Status: hardened and statically checked only. Not runtime-tested. Not production-ready.** Staging use only.

## 1. Summary of completed functionality

- Plugin bootstrap with requirement check (PHP 7.4+, WordPress 6.2+), safe activation and deactivation (neither deletes data), HPOS compatibility declaration, text domain.
- Versioned database schema and an additive, lock-protected upgrade routine.
- Custom capabilities and an optional StudyMan Coordinator role.
- Settings: admin notification email, offline location, payment window and reminder, deposit rules (fixed or percentage, minimum, plan categories), demo and session defaults, tutor payout split, policy texts and messages, retention (blank by default), and a double-guarded uninstall option. Tax is deliberately not a setting: it follows WooCommerce.
- Editable catalogue (subjects, classes, boards / examinations) and editable catalogue links, seeded with the approved mapping as defaults only.
- Learning plans (demo, single, 2/4/8, weekly 3 to 6, monthly 12 to 24) with validity and default discount, seeded with the approved quantities. No recurring subscriptions.
- Tutor profiles as a private custom post type: photograph (featured image), short introduction, detailed profile, internal notes, notification email, scope builder, pricing and demo settings, per-plan discount overrides, and an activation guard.
- Four seed profiles (AKG, Raju Sir, S.B. Raman Sir, Mohit Sir), created **Inactive**, with no rates, no scope rows and no invented qualifications. Intended subjects and classes are only a note that pre-fills the scope builder.
- Tutor request foundation: table, lifecycle, manual entry, demand summary, consent-only contact storage, WordPress privacy export and erase.
- Meeting-link validator for the external Zoom / Google Meet model (https only, `zoom.us` or `meet.google.com`). The session screen that uses it arrives in Phase 4. The plugin never calls a meeting API and never asks for or stores tutor credentials.
- Audit log for configuration changes, with an admin screen.
- Admin dashboard: counts, tutor readiness table, setup checklist and a read-only environment panel (detects WooCommerce, a Razorpay gateway by ID only, Tutor LMS and WP Mail SMTP without reading any credential).

The plugin adds **nothing to the public website** in Phase 1.

## 2. Database and upgrade details

17 tables, all prefixed `{wp_prefix}smtm_`, created with `dbDelta` in `SMTM_Database::install()`. Amounts are integer paise. Times are UTC. Percent discounts are basis points (1000 = 10.00%).

| Table | Phase 1 use |
| --- | --- |
| `catalog_items`, `catalog_links` | Subjects, classes, boards / examinations and their links. Active |
| `tutor_scopes` | Explicit subject, class, board, mode rows per tutor. `board_id` is required (no wildcard). Active |
| `tutor_pricing`, `tutor_plan_discounts`, `plans` | Rates, demo settings, discount overrides, plans. Active |
| `tutor_requests` | Request lifecycle. Active |
| `audit_log` | Configuration audit trail. Active (see below) |
| `bookings`, `booking_orders`, `booking_log`, `alt_offers`, `sessions`, `validity_extensions`, `feedback`, `payouts`, `refunds` | Created now so the schema is complete and versioned. Empty until Phases 2 to 5 |

**Permanent `smtm_audit_log` architecture decision (approved).** `audit_log` is a permanent table independent of `bookings` so tutor activations, pricing/discount changes, settings updates, catalogue/plan changes, and request lifecycle events maintain an accountable trail even when no booking exists. Access to the Audit Log viewer requires `manage_options`; writes are append-only via `SMTM_Logger::audit()` with recursive redaction of sensitive/PII keys; the table is verified in `SMTM_Database::verify_schema()`; records are preserved across normal upgrades, deactivation, and default uninstall; and records are purged only under the double-guarded uninstall deletion policy (not silently purged by `retention_months`).

Other schema notes (all inside the approved design):

- `plans` has a unique key on (category, sessions_count), so two plans of the same type and size cannot exist.
- `sessions.status` defaults to `unscheduled` until Phase 4 defines the full session workflow.
- The two indexes you asked for remain: `student_key` + `subject_id` on bookings, and `valid_until`.

**Upgrade mechanism.** `smtm_db_version` stores the schema version (`1.0.3` in v0.1.3). On `admin_init` (and `init` under WP-CLI) the plugin checks both `smtm_db_version` and `smtm_seed_version`. When an upgrade or incomplete seed retry is needed, it acquires an owner-tokened `smtm_upgrade_lock` option (`300s` TTL, atomic SQL Compare-And-Swap takeover for stale locks, expiry- and SQL-verified `refresh_lock()` between phases, and owner-scoped release in `finally`), runs `dbDelta` (additive only), verifies all 17 tables including column types, nullability, defaults, auto-increment, and bidirectional index uniqueness/order via `SMTM_Database::verify_schema()` before updating `smtm_db_version`, re-checks capabilities (including `smtm_coordinator`) and the HMAC key, retries incomplete seed steps idempotently (`smtm_seed_links_done` per-link-type completion + non-destructive merge for pre-existing rows) without overwriting admin edits, and writes an audit entry. Critical scope/discount/link replacements require verified InnoDB transactions (`SMTM_Database::replace_scoped_rows()`), protect against PHP `\Throwable` exceptions, verify post-rollback row counts before claiming preservation, and report failed `COMMIT` outcomes as uncertain.

## 3. Files and architecture

```
studyman-tutoring-management/
  studyman-tutoring-management.php   bootstrap, constants, HPOS declaration
  uninstall.php                      keeps data unless guarded setting is ticked and phrase typed
  readme.txt  CHANGELOG.md
  includes/
    class-plugin.php        loader, activation, deactivation
    class-database.php      schema and installer        class-upgrader.php  versioned upgrades
    class-helpers.php       money, percentages, notices, hash key
    class-logger.php        audit writer                class-capabilities.php  caps and role
    class-settings.php      settings registry           class-catalog.php   catalogue and links
    class-plans.php         learning plans              class-tutors.php    profiles, scopes, pricing
    class-requests.php      tutor requests              class-meeting-links.php  link validator
    class-privacy.php       policy text, export, erase  class-seeder.php    one-time seed data
  admin/
    class-admin.php         menu, dashboard, audit log  class-admin-catalog.php  catalogue screens
    class-admin-plans.php   plans screen                class-admin-tutor.php     tutor editor
    class-admin-requests.php requests screen            class-admin-settings.php  settings
    css/admin.css  js/admin.js
  docs/  PHASE-1-STAGING-CHECKLIST.md  PHASE-1-HANDOFF.md
```

It uses no theme PHP function, no external service and no third-party library. Admin assets load only on plugin screens.

## 4. Security and compatibility checks

By design (to verify on staging):

- Every form posts to `admin-post.php` with a nonce (`check_admin_referer`) and a capability check. Tutor metabox saves check a nonce and `smtm_manage_tutors`.
- All SQL with variable input uses `$wpdb->prepare` or integer casts. All output is escaped. All input is sanitised, and money and percentages are parsed strictly.
- Student and guardian data does not exist yet. Tutor request contact details are stored only with explicit consent and are visible only with `smtm_view_private_data`.
- Tutor emails and public keys never leave the admin. Nothing is public.
- No payment code, no gateway keys, no credentials. The Razorpay check reads gateway IDs only.
- Uninstall keeps data unless a setting and an exact phrase both confirm deletion.

Static checks actually performed on v0.1.3: SHA-256 verification preserving v0.1.0 (`original-source/`), v0.1.1 (`releases/v0.1.1/`), and v0.1.2 (`releases/v0.1.2/`) untouched; UTF-8 BOM, closing tag, line-ending, brace/bracket balance, static `SMTM_*::method()` resolution, hook callback resolution, and 17-table `expected_schema()` attribute parity across all 29 PHP files in `working-copy-0.1.3/`. PHP CLI `php -l` and WordPress/MySQL runtime testing remain pending.

Compatibility: written to PHP 7.4 syntax and WordPress 6.2 APIs. The compatibility report with tested versions comes in Phase 6.

## 5. Tests actually performed and not run

**Performed:** the static checks above. That is all.

**Not run:** everything that needs PHP and WordPress to execute, because neither the prior workspace nor the current local environment has PHP, MySQL, WP-CLI, or WordPress installed. That includes `php -l`, activation, schema creation, seeding, every admin screen, every form, permission checks, privacy export/erasure, upgrade routine, uninstall, and all compatibility tests with WooCommerce, Razorpay, Tutor LMS, WP Mail SMTP and theme v4. `docs/PHASE-1-STAGING-CHECKLIST.md` lists each one with an expected result. Expect that real execution may reveal syntax or logic errors that static checks cannot see. Please report anything you hit before Phase 2 begins.

## 6. Installable ZIP and source

`studyman-tutoring-management-0.1.3-phase1.zip` contains the deep-hardened installable plugin source in the folder `studyman-tutoring-management/`. (`0.1.0`, `0.1.1`, and `0.1.2` releases remain preserved untouched.)

## 7. Staging installation and verification

1. Make a staging copy of the site and take a full backup. Do not use the live site.
2. Record the WordPress, PHP, WooCommerce, Razorpay, Tutor LMS and WP Mail SMTP versions.
3. Plugins > Add New > Upload Plugin, choose the zip, Install Now, Activate.
4. Open Tutoring > Dashboard. Confirm "Plugin tables present: Yes" and the detected plugins.
5. Work through `PHASE-1-STAGING-CHECKLIST.md` and fill in the Result column.
6. Send me the filled checklist and any error messages (the exact text, and the URL). Do not activate any tutor on the live site.

## 8. Choices for your attention

- `smtm_audit_log` is formally approved as a permanent table (section 2).
- "Other, Specify" is linked to every class, and After 12 offers only IIT-JEE, NEET and Other, Specify. This is how I applied the approved mapping so the typed-name option is always reachable. It is an editable default.
- Defaults I had to choose: demo length 30 minutes, minimum deposit ₹99 (same as the default deposit), percentage deposit 0. Session length 60 minutes, payment window 48 hours, reminder 24 hours and tutor share 70% follow v0.3. All editable in Settings.
- A tutor has two switches: the WordPress Published status and the plugin's Active flag. A tutor is bookable only when both are on.
- The Coordinator role can use the dashboard (summary counts and tutor active/scope readiness without tutor emails, pricing, edit links, setup checklist, or system environment details) and tutor requests, and can see/manually erase request contacts. It cannot manage tutors, catalogue, plans, settings or the audit log.
- No translation file (`.pot`) yet. It comes with Phase 6.
- Single-site installation only. Multisite network activation is untested.
