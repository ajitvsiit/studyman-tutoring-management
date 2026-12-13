# Phase 1 staging test checklist

Use a **staging copy only**. Take a full backup first. Nothing here has been run yet: every row starts as **Not run**. Fill in the Result column as you test, and report back.

Record the environment first:

| Item | Version found |
| --- | --- |
| PHP | |
| WordPress | |
| WooCommerce | |
| Razorpay plugin (name and version) | |
| Tutor LMS | |
| Forminator | |
| WP Mail SMTP | |
| StudyMan Theme | v4 |

## A. Install and schema

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| A1 | Upload and activate the zip | Activates with no PHP notice or error. Admin menu "Tutoring" appears | Not run |
| A2 | Run `wp db query "SHOW TABLES LIKE '%smtm_%'"` (or look in phpMyAdmin) | 17 tables | Not run |
| A3 | Tutoring > Dashboard, Environment panel | "Plugin tables present: Yes". Versions shown. WooCommerce, Razorpay, Tutor LMS, WP Mail SMTP detected correctly | Not run |
| A4 | Deactivate, then reactivate | No data lost. Tutors, catalogue, plans still present | Not run |
| A5 | Set `smtm_db_version` to `0.0.0`, `1.0.0`, and `1.0.2` in turn, then open an admin page | Upgrade runs cleanly to `1.0.3` from each version; `verify_schema()` passes across all 17 tables including `audit_log`; Audit Log shows `db_upgraded`; no existing data lost | Not run |
| A6 | Set `smtm_hmac_key` to `''` or `'short'`, reload admin, then run `wp option get smtm_hmac_key` twice | Replaced with a 64-char hex key and remains identical across reloads | Not run |
| A7 | Simulate schema drift across all 17 tables (missing column, wrong column type/nullability/default/auto_increment, wrong index column order, or non-unique index marked unique) with `smtm_db_version = 0.0.0` | `verify_schema()` rejects mismatch, `install()` returns `WP_Error`, `smtm_db_version` is NOT updated to `1.0.3`; after repair, next load verifies and advances to `1.0.3` | Not run |
| A8 | Test `seed_links(true)`: (a) partial initial seed (one `link_type` has 1 custom link, others missing, `smtm_seed_links_done` incomplete); (b) failed insert on one `link_type` followed by retry; (c) intentional admin wipe of a completed `link_type` | (a) Custom link preserved while missing defaults added via `insert_missing_links()`; (b) incomplete `link_type` resumes on retry without overwriting completed types; (c) emptied link type in `smtm_seed_links_done` is never overwritten | Not run |
| A9 | Test `SMTM_Database::replace_scoped_rows()` failure paths: non-InnoDB refusal, `START TRANSACTION` failure, `DELETE` failure, `INSERT` failure, `\Throwable` exception during insert, `COMMIT` failure, and `ROLLBACK` failure | Pre-tx refusals touch 0 rows; `DELETE`/`INSERT`/`Throwable` roll back and claim preservation only after row-count verification; `ROLLBACK` failure reports error; `COMMIT` failure reports uncertain state without claiming preservation | Not run |
| A10 | Test `SMTM_Upgrader` lock concurrency: simultaneous acquisition, expired-lock CAS takeover, `refresh_lock()` on expired lock or SQL error, stalled-owner release, and mid-upgrade ownership change | Concurrent caller blocked; single winner on expired CAS; `refresh_lock()` returns `false` for expired lock or lost ownership; stalled owner stops before next phase and deletes 0 rows in `release_lock()` | Not run |

## B. Seed data

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| B1 | Subjects screen | Physics, Biology, Mathematics, Science, English | Not run |
| B2 | Classes screen | Class 6 to 12, After 12. Classes 6 to 12 marked "Minor by default" | Not run |
| B3 | Boards / Exams screen | CBSE, BSEB, ICSE, Other Boards, IIT-JEE, NEET, Other, Specify (typed name) | Not run |
| B4 | Catalogue Links | Subject to class 30 ticks, class to board 42 ticks, subject to board 29 ticks | Not run |
| B5 | Learning Plans | 13 plans: Demo, Single, 2/4/8, weekly 3/4/5/6 (7 days), monthly 12/16/20/24 (30 days). No discounts | Not run |
| B6 | Tutors list | AKG, Raju Sir, S.B. Raman Sir, Mohit Sir. All Inactive, 0 scope rows, no rate, no email | Not run |
| B7 | Open S.B. Raman Sir | Scope builder pre-selects English and Classes 9 to 12, with a warning that nothing is saved yet | Not run |
| B8 | Open Mohit Sir | Pre-selects Mathematics, Science, English and Classes 6 to 10 | Not run |
| B9 | Check the four profiles | No qualifications, experience or rates anywhere | Not run |

## C. Tutors

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| C1 | Tick Active on a tutor with no scope or rate, click Update | Refused with a clear reason. Tutor stays Inactive | Not run |
| C2 | Add a scope group (Physics, Class 11 and 12, IIT-JEE and NEET, Online) and a rate, then Update | Scope rows = 1 x 2 x 2 = 4. Dashboard shows 4 | Not run |
| C3 | Same, with both Online and Offline ticked | Rows saved with mode "both" (still 4 rows) | Not run |
| C4 | Add a combination the links do not offer (for example Science, Class 12) | Warning that it will not be shown to students | Not run |
| C5 | Leave boards unticked in a group | Group ignored with a warning. Nothing saved for it | Not run |
| C6 | Activate a ready tutor | Activated. Audit Log shows `tutor_activated` | Not run |
| C7 | Set demo to paid with no fee, then activate | Refused: demo fee missing | Not run |
| C8 | Discount override: percentage 10 on one plan, then reload | Saved and shown. Entering 150 shows an error and skips it | Not run |
| C9 | Enter an invalid notification email | Error, previous value kept | Not run |
| C10 | Enter a rate like `999.5`, `abc`, `1,299`, `1,2,3` | 999.50 saved. `abc` and `1,2,3` rejected. 1299.00 saved | Not run |
| C11 | Save a 10% discount override on one plan, reload, enter `150` on that same plan and click Update | Error notice shown and the previous 10% override is preserved | Not run |
| C12 | Enter `abc` in Session length, Demo length, or Demo limit and click Update | Error notice shown and the previous value is kept | Not run |

## D. Catalogue, plans, settings

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| D1 | Add a subject with a name already used | Error about the duplicate short name | Not run |
| D2 | Delete a subject used by a tutor scope | Refused. Deactivate offered | Not run |
| D3 | Add and delete an unused class | Deleted. Its links are removed | Not run |
| D4 | Add a plan of an existing type and count | Duplicate error | Not run |
| D5 | Edit a weekly plan validity to blank | Shows "No automatic expiry" | Not run |
| D6 | Settings: deposit percentage with 0 | Reverted to Fixed with a notice | Not run |
| D7 | Settings: reminder longer than the window | Reminder switched off with a notice | Not run |
| D8 | Settings: retention left blank | Stays 0 and the dashboard says it is not set | Not run |
| D9 | Settings: tick uninstall delete without the phrase | Phrase cleared when the box is unticked. Data kept on uninstall | Not run |

## E. Tutor requests

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| E1 | Record a request with a name and contact but no consent | Saved without name and contact | Not run |
| E2 | Record one with consent | Name and contact visible to an administrator | Not run |
| E3 | new to reviewing to sourcing to fulfilled | Each step allowed. Invalid jumps (new to fulfilled) refused | Not run |
| E4 | Close without a reason | Refused. With a reason: closed, then reopen to reviewing | Not run |
| E5 | Demand table | Counts open requests by subject, class, board, mode | Not run |
| E6 | Tools > Export Personal Data for the contact used in E2 | Export includes the request | Not run |
| E7 | Tools > Erase Personal Data for the same contact | Name and contact cleared. Row kept for demand counts | Not run |
| E8 | Record a phone/WhatsApp request with consent, then click "Erase contact" on the Tutor Requests screen | Name, contact and consent cleared. Demand summary count unchanged | Not run |

## F. Security and permissions

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| F1 | Log in as a Subscriber and open `/wp-admin/admin.php?page=smtm` | Access denied | Not run |
| F2 | Create a user with the StudyMan Coordinator role | Sees Dashboard and Tutor Requests. Cannot open Tutors, Catalogue, Plans, Settings or Audit Log | Not run |
| F3 | Post to `admin-post.php?action=smtm_catalog_save` without a valid nonce | Rejected with the "link expired" message | Not run |
| F4 | View page source of any admin screen | No secrets. No tutor personal data beyond what admins can see | Not run |
| F5 | Only the Coordinator or Administrator can see request contact details | Others see no Contact column | Not run |
| F6 | As StudyMan Coordinator, open Tutoring > Dashboard | Sees counts and tutor active status only; no tutor emails, base rates, Tutors/Plans links, Setup checklist, Environment panel, or PHP notices | Not run |

## G. Meeting-link validator (for Phase 4 use)

Run each with WP-CLI, for example `wp eval 'var_dump(SMTM_Meeting_Links::validate("https://us02web.zoom.us/j/123456789")["ok"]);'`.

| # | Link | Expected | Result |
| --- | --- | --- | --- |
| G1 | `https://us02web.zoom.us/j/123456789` | ok (zoom) | Not run |
| G2 | `https://zoom.us/j/123456789?pwd=abc` | ok (zoom) | Not run |
| G3 | `https://meet.google.com/abc-defg-hij` | ok (google_meet) | Not run |
| G4 | `http://meet.google.com/abc-defg-hij` | rejected (not https) | Not run |
| G5 | `https://evilzoom.us/j/1` | rejected (not a zoom.us host) | Not run |
| G6 | `https://zoom.us.evil.com/j/1` | rejected | Not run |
| G7 | `https://user:pass@zoom.us/j/1` | rejected (credentials in link) | Not run |
| G8 | `https://zoom.us/` | rejected (no specific meeting) | Not run |
| G9 | `https://meet.google.com:8443/abc` | rejected (custom port) | Not run |
| G10 | `javascript:alert(1)` | rejected | Not run |
| G11 | `https://zoom.us:443/j/123` | ok (normalised to `https://zoom.us/j/123`) | Not run |
| G12 | `https://..zoom.us/j/1` and `https://-bad.zoom.us/j/1` | rejected (invalid subdomain) | Not run |
| G13 | `https://@zoom.us/j/1` | rejected (userinfo delimiter) | Not run |
| G14 | `https://zoom.us\@evil.com/j/1` | rejected (backslash) | Not run |
| G15 | `https://meet.google.com./abc-defg-hij` | ok (normalised to `https://meet.google.com/abc-defg-hij`) | Not run |

## H. Compatibility

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| H1 | Activate with WooCommerce, Razorpay, Tutor LMS, WP Mail SMTP active | No PHP notice or error | Not run |
| H2 | WooCommerce > Settings > Advanced > Features | Plugin not listed as incompatible with HPOS | Not run |
| H3 | Open the StudyMan v4 site front end, including Ask StudyMan | No change. The plugin adds nothing to the front end in Phase 1 | Not run |
| H4 | Razorpay gateway settings | Unchanged. The plugin never opens them | Not run |

## I. Removal behaviour (staging only)

| # | Test | Expected | Result |
| --- | --- | --- | --- |
| I1 | Delete the plugin with the default settings | All tables and records remain | Not run |
| I2 | Reinstall, tick delete on uninstall, type `DELETE ALL STUDYMAN TUTORING DATA`, then delete the plugin | All plugin tables, tutor profiles, options and the Coordinator role are removed | Not run |
