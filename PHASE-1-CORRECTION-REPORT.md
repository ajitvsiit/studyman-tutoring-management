# StudyMan Tutoring Management v0.1.3 — Phase 1 Correction Report

**Release:** `0.1.3` (Deep Hardening & Permanent Audit Table)  
**Baselines Preserved Unchanged:** `0.1.0` (`original-source/` & `release-archive/`), `0.1.1` (`working-copy/` & `releases/v0.1.1/`), `0.1.2` (`working-copy-0.1.2/` & `releases/v0.1.2/`)  
**Working Copy:** `working-copy-0.1.3/studyman-tutoring-management/`

---

## Permanent Architecture Decision — `smtm_audit_log`

- **Status:** Formally approved as a permanent table in the plugin schema.
- **Files Updated:** [includes/class-logger.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-logger.php), [includes/class-privacy.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-privacy.php), [includes/class-database.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-database.php), [docs/PHASE-1-HANDOFF.md](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/docs/PHASE-1-HANDOFF.md).
- **Controls & Retention:** Independent of `bookings`; append-only via `SMTM_Logger::audit()` (no update/delete endpoints); Audit Log viewer gated by `manage_options`; recursive sensitive-key/PII redaction on write; full column/index verification in `SMTM_Database::verify_schema()`; preserved across upgrades, deactivation, and default uninstall; purged only when double-guarded uninstall deletion is explicitly confirmed.

---

## Technical Corrections Applied in v0.1.3

### 1. Exact Database Schema Verification
- **File:** [includes/class-database.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-database.php)
- **Functions:** `expected_schema()`, `normalize_column_type()` *(new)*, `normalize_column_default()` *(new)*, `verify_schema()`, `install()`
- **Technical Explanation:**
  - `expected_schema()` now specifies each column as a 4-tuple `(normalized_type, nullable, default, auto_increment)` across all 17 tables (including `audit_log`).
  - `verify_schema()` inspects `SHOW COLUMNS` and `SHOW INDEX` for every table and validates:
    - Exact column `Type` (normalising integer display widths such as `int(11)` -> `int` and `bigint(20) unsigned` -> `bigint unsigned` via `normalize_column_type()` so MySQL 5.7, MySQL 8.0.17+, and MariaDB variations are accepted while actual type/width mismatches fail).
    - Column nullability (`YES`/`NO`), default values (`normalize_column_default()` handling SQL `NULL` vs `'NULL'` and quoted MariaDB string literals), and `AUTO_INCREMENT` attribute (`Extra`).
    - Index column order (`ksort(..., SORT_NUMERIC)` on `Seq_in_index`) and **bidirectional uniqueness** (`$actual_unique !== $expected_unique`, rejecting both missing uniqueness and unexpected `UNIQUE` constraints on non-unique keys).
  - `install()` refuses to advance `smtm_db_version` (`1.0.3`) unless `verify_schema()['ok']` is `true`.

### 2. Transaction Outcome and Exception Safety
- **File:** [includes/class-database.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-database.php)
- **Functions:** `count_scoped_rows()` *(new)*, `rollback_with_verification()` *(new)*, `replace_scoped_rows()`
- **Technical Explanation:**
  - Before `START TRANSACTION`, `count_scoped_rows()` captures the exact pre-transaction row count for the target scope (aborting untouched if unreadable).
  - The `$insert_fn` callback is wrapped in `try { ... } catch ( \Throwable $e ) { ... }` so PHP exceptions/errors during insertion trigger rollback instead of leaving an open/unclean transaction.
  - On `DELETE` failure, `INSERT` failure (`WP_Error` or non-`true`), or `\Throwable` exception, `rollback_with_verification()` executes `ROLLBACK`, checks both `$rb === false` and `$wpdb->last_error`, and re-queries `count_scoped_rows()`; it claims existing records were preserved **only** when rollback succeeds and post-rollback row count matches `$pre_count` (otherwise returning `smtm_tx_rollback_failed` or `smtm_tx_unverified`).
  - On `COMMIT` failure (`false === $wpdb->query('COMMIT') || '' !== $wpdb->last_error`), `replace_scoped_rows()` attempts `ROLLBACK` and returns `smtm_tx_commit_uncertain` or `smtm_tx_commit_rollback_failed`—never claiming records were preserved because commit outcomes across failed connections/deadlocks are inherently ambiguous.

### 3. Upgrade Lock Expiry Verification
- **File:** [includes/class-upgrader.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-upgrader.php)
- **Functions:** `refresh_lock()`, `acquire_lock()`
- **Technical Explanation:**
  - `refresh_lock( $token )` now reads the live `smtm_upgrade_lock` row from `$wpdb->options` (bypassing option cache), verifies `$wpdb->last_error === ''`, verifies the owner token prefix (`0 === strpos($current, $token . '|')`), and checks `parse_lock_expiry( $current ) >= time()` **before** attempting renewal.
  - Expired locks are never extended and never return `true`.
  - Renewal performs an atomic Compare-And-Swap `UPDATE ... WHERE option_name = %s AND option_value = %s`, checks `false === $updated || '' !== $wpdb->last_error || 1 !== (int) $updated`, and re-reads the live row to verify both ownership and unexpired timestamp.
  - `acquire_lock()` also checks `$wpdb->last_error` on both `SELECT` and CAS `UPDATE`, and `release_lock()` deletes only `WHERE option_value LIKE 'token|%'`, preventing a stalled owner from deleting or overwriting a newer process's lock.

### 4. Seed-Link Completeness and Administrator Edits
- **Files:** [includes/class-catalog.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/includes/class-catalog.php), [uninstall.php](file:///C:/Users/ajitg/.gemini/antigravity/scratch/studyman-tutoring/working-copy-0.1.3/studyman-tutoring-management/uninstall.php)
- **Functions / Constants:** `SMTM_Catalog::LINKS_SEED_OPTION` (`smtm_seed_links_done`), `SMTM_Catalog::insert_missing_links()` *(new)*, `SMTM_Catalog::seed_links()`
- **Technical Explanation:**
  - `smtm_seed_links_done` records completion per `link_type` (`subject_class`, `class_board`, `subject_board`) immediately after each `link_type` succeeds.
  - During initial/retry seeding (`$only_if_empty = true`), link types already marked complete in `smtm_seed_links_done` are skipped even if an administrator later edited or intentionally emptied them.
  - For incomplete link types: if `0` rows exist, `save_links()` seeds all default pairs in an InnoDB transaction; if `> 0` rows already exist (partial initial seed or pre-existing manual links), `insert_missing_links()` runs a non-destructive InnoDB `INSERT IGNORE` transaction so existing administrator mappings are never overwritten while missing default pairs are added.
  - `uninstall.php` deletes `smtm_seed_links_done` alongside the other plugin options on confirmed full uninstall.
