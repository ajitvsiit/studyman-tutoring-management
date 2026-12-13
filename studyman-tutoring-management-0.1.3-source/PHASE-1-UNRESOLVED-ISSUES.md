# StudyMan Tutoring Management v0.1.3 — Unresolved & Runtime-Pending Items

**Build:** `0.1.3` (Phase 1 — Deep Hardening & Permanent Audit Table)  
**Date:** 2026-12-13

---

## 1. Mandatory Runtime Verification Pending (Before Phase 1 Acceptance)

1. **PHP Syntax & Multi-Version Compatibility (`php -l`, PHP 7.4–8.3):** Execute syntax linting and runtime checks across all 29 PHP files.
2. **Exact Schema Verification Across MySQL 5.7 / 8.0 / MariaDB (`A5`, `A7`):** Verify `SMTM_Database::verify_schema()` passes cleanly on fresh install and upgrades from `0.0.0`, `1.0.0`, `1.0.1`, and `1.0.2` (confirming `normalize_column_type()` and `normalize_column_default()` handle the staging DB engine's `SHOW COLUMNS` and `SHOW INDEX` output without false positives, and reject injected column/index/uniqueness drift across all 17 tables including `smtm_audit_log`).
3. **Transaction & Exception Failure Paths (`A9`):** Test `SMTM_Database::replace_scoped_rows()` against simulated `DELETE` failure, `INSERT` failure, `\Throwable` exception inside insert callback, `COMMIT` failure (verifying uncertain error without false preservation claim), and `ROLLBACK` failure.
4. **Upgrade Lock Concurrency & Expiry (`A10`):** Test simultaneous lock acquisition, expired-lock CAS takeover, `refresh_lock()` failure on expired lock and SQL error, stalled-owner release, and mid-upgrade ownership change.
5. **Seed-Link Completeness & Admin Edit Preservation (`A8`):** Test partial initial seeding, failed insertion on one link type followed by retry, pre-existing/admin-edited mappings merged without overwrite via `insert_missing_links()`, and intentional admin emptying after `smtm_seed_links_done` completion.
6. **Full Staging Acceptance Checklist (`A1–I2`):** Execute all 75 checklist items including WooCommerce HPOS, Razorpay detection, Tutor LMS, WP Mail SMTP, StudyMan v4 front-end isolation, Coordinator Dashboard isolation (`F6`), privacy export/erasure (`E6–E8`), and uninstall cleanup (`I1–I2`).
7. **Git Repository Initialisation:** `git` is not installed in this environment; initialise Git with `0.1.0`, `0.1.1`, `0.1.2`, and `0.1.3` commits once in a Git-enabled environment if desired.

---

## 2. Deferred Low-Priority Architectural Notes (Outside Phase 1 Remediation Scope)

1. **Multisite Network Activation:** Single-site only (`PHASE-1-HANDOFF.md` §8).
2. **Translation `.pot` & i18n Wrappers:** Deferred to Phase 6 per `PHASE-1-HANDOFF.md` §8.
3. **Catalogue Links `max_input_vars` Scaling:** Safe for current 101-checkbox default matrices; future large catalogues may need chunked/JSON submission.
4. **Tutor Draft/Trash Reactivation Audit Trail & Request Redirect Query Preservation:** Minor UX items deferred.
