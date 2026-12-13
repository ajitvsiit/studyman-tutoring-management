# StudyMan Tutoring Management v0.1.3 — Phase 1 Test Report

**Build:** `0.1.3` (Phase 1 — Deep Hardening & Permanent Audit Table)  
**Report Date:** 2026-12-13  
**Environment Checked:** Windows local workspace (no PHP, MySQL/MariaDB, WordPress, WP-CLI, Docker, WSL, or Git installed)

> [!IMPORTANT]
> **Runtime Disclaimer:** No PHP interpreter, MySQL/MariaDB server, or WordPress instance is available in this environment. Only static source checks and ZIP integrity checks were executed and passed. All PHP CLI, database schema/transaction/rollback, seeder retry, concurrency lock, and WordPress staging tests are strictly reported as **Not Run**.

---

## 1. Summary

| Category | Passed | Failed | Not Run |
| --- | --- | --- | --- |
| Release Preservation & Packaging Checks (`L1–L4`, `L12`) | 5 | 0 | 0 |
| Static Code, Attribute & Structure Checks (`L5–L11`) | 7 | 0 | 0 |
| PHP CLI Syntax & Unit Failure-Path Checks (`R1–R2`, `R4`) | 0 | 0 | 3 |
| WordPress / Staging Runtime Checklist (`A1–A10`, `B1–B9`, `C1–C12`, `D1–D9`, `E1–E8`, `F1–F6`, `G1–G15`, `H1–H4`, `I1–I2`) | 0 | 0 | 75 |
| **Total** | **12** | **0** | **78** |

---

## 2. Tests Executed and Passed (Static / Packaging Only)

| ID | Check | Scope | Result | Observed Output |
| --- | --- | --- | --- | --- |
| L1 | v0.1.0 preservation check | `0.1.0` ZIP vs `original-source/` | **Passed** | 35 files verified, 0 SHA-256 mismatches. |
| L2 | v0.1.1 preservation check | `0.1.1` ZIP vs `working-copy/` | **Passed** | 35 files verified, 0 SHA-256 mismatches. |
| L3 | v0.1.2 preservation check | `0.1.2` ZIP vs `working-copy-0.1.2/` | **Passed** | 35 files verified, 0 SHA-256 mismatches. |
| L4 | v0.1.3 modified file inventory | `working-copy-0.1.2/` vs `working-copy-0.1.3/` | **Passed** | Expected 0.1.3 files updated only in `working-copy-0.1.3/`. |
| L5 | UTF-8 BOM check | All 29 PHP files in `working-copy-0.1.3/` | **Passed** | 0 BOM hits. |
| L6 | Leading `<?php` & trailing `?>` check | All 29 PHP files in `working-copy-0.1.3/` | **Passed** | 0 missing `<?php`; 0 trailing `?>`. |
| L7 | Line ending check | All 29 PHP files in `working-copy-0.1.3/` | **Passed** | 0 CRLF hits. |
| L8 | Brace, parenthesis & bracket balance | All 29 PHP files in `working-copy-0.1.3/` | **Passed** | 0 balance issues across `{ }`, `( )`, `[ ]`. |
| L9 | Static `SMTM_*::method()` resolution | All 29 PHP files in `working-copy-0.1.3/` | **Passed** | 0 unresolved static calls. |
| L10 | Hook callback resolution | All `array(__CLASS__ / $this / 'SMTM_*', 'method')` in `working-copy-0.1.3/` | **Passed** | 0 unresolved or non-public callbacks. |
| L11 | `expected_schema()` attribute parity vs `CREATE TABLE` SQL | All 17 tables (including `audit_log`) in `includes/class-database.php` | **Passed** | Column types, nullability, defaults, `AUTO_INCREMENT`, and index names/columns/uniqueness in `expected_schema()` match all 17 `CREATE TABLE` definitions with 0 mismatches. |
| L12 | v0.1.3 deliverable ZIP entry path & SHA-256 check | `studyman-tutoring-management-0.1.3-phase1.zip` & `0.1.3-source.zip` | **Passed** | Forward-slash entries only, 0 SHA-256 mismatches vs `working-copy-0.1.3/` & `releases/v0.1.3/`. |

---

## 3. Tests Failed

None among the static and packaging checks executed locally.

---

## 4. Tests Not Run (Environment Unavailable)

| ID | Test Scope | Reason Not Run | Required Environment |
| --- | --- | --- | --- |
| R1 | `php -l` syntax check across all 29 PHP files (PHP 7.4 and 8.x) | No PHP binary installed locally | PHP CLI 7.4+ / 8.x |
| R2 | Helper & validator unit tests (`paise_from_input`, `bp_from_percent`, `hmac_key`, `SMTM_Meeting_Links::validate` `G1–G15`) | No PHP / WP runtime locally | PHP CLI / WP-CLI |
| R4 | Runtime fault-injection tests for `replace_scoped_rows()` (`DELETE`, `INSERT`, `\Throwable`, `COMMIT`, `ROLLBACK` failures), `refresh_lock()` (simultaneous acquisition, expired-lock takeover, failed refresh, stalled-owner release, mid-upgrade ownership change), and `seed_links()` (partial initial seed, failed insert, retry, admin-edited mappings, missing link types) | No PHP / MySQL / WordPress runtime locally | WordPress + MySQL/MariaDB (InnoDB) |
| S1 | Full `PHASE-1-STAGING-CHECKLIST.md` (`A1–A10`, `B1–B9`, `C1–C12`, `D1–D9`, `E1–E8`, `F1–F6`, `G1–G15`, `H1–H4`, `I1–I2`) | No WordPress staging environment locally | WordPress 6.2+ staging with MySQL/MariaDB, WooCommerce, Razorpay, Tutor LMS, WP Mail SMTP, StudyMan v4 |
