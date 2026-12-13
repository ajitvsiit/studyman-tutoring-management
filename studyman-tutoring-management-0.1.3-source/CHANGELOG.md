# Changelog

## 0.1.3 (Phase 1: Foundation — Deep Hardening & Permanent Audit Table)
Hardened staging release addressing the v0.1.2 review findings and formalising `smtm_audit_log` as a permanent table. Runtime testing in a PHP/WordPress/MySQL environment remains pending.

Approved Architecture
- **Permanent `smtm_audit_log` Table:** Formally retained `smtm_audit_log` independent of bookings to record administrative actions (tutor activation/deactivation, pricing/discount updates, settings/catalogue/plan/request changes). Protected by `manage_options` access control, append-only writes with automatic PII/secret redaction (`SMTM_Logger::audit()`), full schema verification, upgrade preservation, and default-preserve uninstall retention.

Fixed & Hardened
- **Exact Schema Verification (`includes/class-database.php`):** Upgraded `SMTM_Database::expected_schema()` and `SMTM_Database::verify_schema()` to check bidirectional index uniqueness (`actual_unique === expected_unique`), exact index column order, and column attributes (`Type`, `Null`, `Default`, `AUTO_INCREMENT`) across all 17 tables including `audit_log`, while normalising integer display widths and SQL `NULL` default formatting across MySQL 5.7/8.0 and MariaDB.
- **Transaction Exception & Uncertain COMMIT Handling (`includes/class-database.php`):** Protected `$insert_fn` against PHP `\Throwable` exceptions in `SMTM_Database::replace_scoped_rows()`, captured pre-transaction row counts and verified post-rollback row counts via `rollback_with_verification()` before claiming preservation, checked `ROLLBACK` failures explicitly, and treated `COMMIT` failures as uncertain database state without claiming preservation.
- **Upgrade Lock Expiry & SQL Verification (`includes/class-upgrader.php`):** Hardened `SMTM_Upgrader::refresh_lock()` and `acquire_lock()` to verify both owner token and live expiry timestamp (`$cur_expires >= $now`), check `$wpdb->last_error` and CAS `UPDATE` row counts, reject renewal of expired locks, and prevent stalled processes from continuing or altering another process's lock.
- **Per-Link-Type Seed Completion Tracking (`includes/class-catalog.php`, `uninstall.php`):** Added `smtm_seed_links_done` option tracking per `link_type` in `SMTM_Catalog::seed_links()`, added transactional non-destructive `insert_missing_links()` (`INSERT IGNORE`) when partial rows exist before completion so administrator mappings are never overwritten, distinguished intentionally emptied link types from incomplete initial seeding, and added `smtm_seed_links_done` cleanup to `uninstall.php`.

## 0.1.2 (Phase 1: Foundation — Pre-Staging Hardening)
Pre-staging correction release addressing the four technical review findings on v0.1.1. Runtime testing in a PHP/WordPress environment remains pending.

Fixed & Hardened
- **Strict InnoDB Transactions (`includes/class-database.php`, `includes/class-tutors.php`, `includes/class-catalog.php`):** Removed the unsafe in-memory snapshot-and-restore fallback from `SMTM_Database::replace_scoped_rows()`. Replacement operations (`save_scope_groups()`, `save_discounts()`, `save_links()`) now require a verified InnoDB table (`supports_transactions()`) and a successful `START TRANSACTION` before touching existing rows; check `DELETE`, `INSERT`, `COMMIT`, and `ROLLBACK` outcomes (including `$wpdb->last_error`); report rollback failures explicitly without falsely claiming preservation; and propagate `WP_Error` directly to calling tutor and catalogue handlers.
- **Full Schema Verification (`includes/class-database.php`, `admin/class-admin.php`):** Added `SMTM_Database::expected_schema()` and `SMTM_Database::verify_schema()` to verify table existence, every required column, and every required index (columns, order, and uniqueness) across all 17 plugin tables. `SMTM_Database::install()` now collects `dbDelta()` errors, refuses to update `smtm_db_version` (`1.0.2`) until `verify_schema()` succeeds, preserves existing data during upgrades (`0.0.0` / `1.0.0` / `1.0.1` -> `1.0.2`), and surfaces schema verification status on the Dashboard.
- **Idempotent Seeding & Automatic Retry (`includes/class-catalog.php`, `includes/class-plans.php`, `includes/class-tutors.php`, `includes/class-seeder.php`, `includes/class-upgrader.php`, `includes/class-plugin.php`):** Fixed `SMTM_Catalog::seed_links( true )` to check and seed per `link_type` rather than skipping all link types when one exists; fixed `SMTM_Plans::seed()` to check and insert missing default plans individually by `(category, sessions_count)` without overwriting admin edits; added post-seed database verification in `seed_items()`, `seed_links()`, `SMTM_Plans::seed()`, and `SMTM_Tutors::seed()`; updated `SMTM_Upgrader::maybe_upgrade()` to retry incomplete seeding (`smtm_seed_version !== SEED_VERSION`) even when `smtm_db_version` is already current; and gated `smtm_seed_version` on full verification.
- **Concurrency-Safe Upgrade Lock (`includes/class-upgrader.php`):** Replaced the plain-timestamp lock with unique owner tokens (`token|expires`), atomic SQL Compare-And-Swap (`UPDATE ... WHERE option_value = %s`) for stale-lock takeover, owner-scoped lock release (`DELETE ... WHERE option_value LIKE 'token|%'`), cache-bypassed reads/clears, and `refresh_lock()` ownership checks between upgrade phases for long-running upgrades (`LOCK_TTL = 300s`).

## 0.1.1 (Phase 1: Foundation — Audit Remediation)
Remediated staging build addressing all High and Medium findings from the independent Phase 1 technical audit. Runtime testing in a PHP/WordPress environment remains pending.

Fixed & Hardened
- **Persistence & Transactions:** Added InnoDB engine detection (`SMTM_Database::supports_transactions`) and transactional replacement with snapshot-and-restore fallback (`SMTM_Database::replace_scoped_rows`) for `tutor_scopes`, `tutor_plan_discounts`, and `catalog_links`, preventing data loss if insertion fails.
- **Database Error Propagation:** Checked `$wpdb->insert()`, `$wpdb->update()`, `$wpdb->delete()`, and `$wpdb->query()` return values across `SMTM_Requests::update()`, `SMTM_Tutors::save_pricing()`, `SMTM_Tutors::save_discounts()`, `SMTM_Tutors::save_scope_groups()`, `SMTM_Catalog`, `SMTM_Plans`, and `SMTM_Privacy::erase()`, returning `WP_Error` and suppressing false success notices/audit entries on DB failure.
- **Discount Override Preservation:** Entering an invalid discount override on a tutor profile now preserves that plan's previously saved override instead of deleting it.
- **HMAC Key Persistence:** Fixed `SMTM_Helpers::hmac_key()` to persist via `update_option` when empty/short and re-read on concurrent `add_option` races.
- **Installer, Upgrader & Seeder:** Verified `tables_exist()` before setting `smtm_db_version` (`1.0.1`), moved `SMTM_Upgrader::maybe_upgrade()` to `admin_init` (and `WP_CLI` `init`), replaced the non-atomic transient lock with an atomic `smtm_upgrade_lock` option and `try/finally` release, refreshed `smtm_coordinator` capabilities on upgrade, gated `smtm_seed_version` on all seed steps succeeding, guarded `SMTM_Catalog::seed_links( true )` against overwriting admin-edited links, and updated `uninstall.php` to clean both transient and option locks plus notice transients.
- **Coordinator Isolation:** Restricted Dashboard (`SMTM_Admin::dashboard()`) so Coordinators (`smtm_manage_bookings` without `smtm_manage_tutors` / `manage_options`) never see tutor notification emails, base rates, inaccessible edit links (also preventing PHP 8.1+ `esc_url(null)` deprecation), setup checklist, or system environment details. Added `current_user_can( 'edit_post', $post_id )` check in `SMTM_Admin_Tutor::save()`.
- **Privacy & Tutor Requests:** Added a manual `"Erase contact"` action on Tutor Requests (`SMTM_Requests::anonymise()`) for phone/WhatsApp/name-only consent records while retaining anonymous demand rows, added case-insensitive/trimmed paginated matching in `SMTM_Privacy`, allowed clearing `fulfilled_tutor_post_id` back to `0`, and made `SMTM_Requests::demand()` `ONLY_FULL_GROUP_BY` compliant.
- **Input, Meeting-Link & Audit Hardening:** Tightened monetary comma/space validation in `SMTM_Helpers::paise_from_input()`, added strict whole-number validation notices in Settings and Tutor pricing, hardened `SMTM_Meeting_Links::validate()` subdomain regex, backslash/empty-userinfo rejection and URL normalisation, added defensive sensitive-key redaction and size capping in `SMTM_Logger::audit()`, and used `mb_substr()` in Audit Log rendering.

## 0.1.0 (Phase 1: Foundation) 
First installable build. Staging use only. Not production-ready: runtime testing has not been performed.

Added
- Plugin bootstrap, requirement check (PHP 7.4+, WordPress 6.2+), activation and deactivation that never delete data, HPOS compatibility declaration.
- Versioned database schema (17 tables: the 16 approved plus the audit log) created with dbDelta, with an upgrade routine that is additive and lock-protected.
- Custom capabilities (`smtm_manage_tutors`, `smtm_manage_bookings`, `smtm_manage_payouts`, `smtm_view_private_data`) and an optional StudyMan Coordinator role.
- Settings: notifications, offline location, payment window, deposit rules (fixed or percentage, minimum, plan categories), demo and session defaults, payout split, policy and message texts, retention (blank by default) and a guarded uninstall option.
- Editable catalogue (subjects, classes, boards / examinations) and editable catalogue links, seeded with the approved defaults.
- Learning plans (demo, single, multi-session, weekly, monthly) with validity and default discount, seeded with the approved quantities.
- Tutor profiles (private custom post type) with scope builder (explicit subject, class, board / examination, mode rows, no wildcard), tutor-wise pricing and demo settings, per-plan discount overrides, notification email, and activation guard.
- Four seed tutor profiles created Inactive with intended-scope notes only: AKG, Raju Sir, S.B. Raman Sir, Mohit Sir.
- Tutor request foundation: table, lifecycle (new, reviewing, sourcing, fulfilled, closed), manual entry, demand summary, consent-only contact storage, WordPress privacy export and erase.
- Meeting-link validator for the external Zoom / Google Meet model (https only, zoom.us or meet.google.com).
- Audit log for configuration changes with an admin screen.
- Admin dashboard with readiness table, setup checklist and a read-only environment panel.

Not included (later phases)
- Frontend booking form, payments, balance orders, refunds, sessions screens, feedback, payouts.
