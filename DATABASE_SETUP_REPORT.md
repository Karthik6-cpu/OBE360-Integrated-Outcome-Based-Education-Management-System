# OBE360 — Database Setup & Validation Report (Phase 2)

**Report Date:** 2026-12-02  
**Database Engine:** MySQL Community Server `8.0.43` (`MYSQL80`, `127.0.0.1:3306`)  
**Connection & Provisioning Method:** Authenticated via existing MySQL Workbench `8.0.43 CE` saved vault (`Local instance MYSQL80`) without decrypting/logging passwords, preserving `root@localhost` and all existing databases.

---

## 1. Database & Account Provisioning Summary

| Item | Observed Result | Status |
|---|---|---|
| `MYSQL80` Windows Service | `Running` (`Automatic`), never stopped or reset | **PASS** |
| Existing Databases Preserved | `flaskdb`, `sakila`, `staff_management`, `student_management`, `student_table*`, `studentdatabase*`, `studentdb*`, `world`, `test`, `sys`, `mysql`, `information_schema`, `performance_schema` all intact | **PASS** |
| `obe360` Database Created | `CREATE DATABASE IF NOT EXISTS obe360 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` | **PASS** |
| Schema & Relationships (`database.sql`) | **28 InnoDB tables**, FKs, unique constraints, indexes, and `CHECK` constraints verified | **PASS** |
| Append-Only Audit Triggers | `trg_audit_logs_no_update`, `trg_audit_logs_no_delete` (`SQLSTATE 45000` / MySQL error `1644`) verified even under `root` | **PASS** |
| Dedicated Installer Account (`obe360_installer`) | Created via Workbench; temporary `SUPER`/`CREATE USER` privileges revoked after installation (holds `obe360.*` only) | **PASS** |
| Least-Privilege Runtime Account (`obe360_app`) | `GRANT USAGE ON *.*`; `SELECT, INSERT` **only** on `obe360.audit_logs`; `SELECT, INSERT, UPDATE, DELETE` on remaining 27 tables; stored in `config/env.local.php` | **PASS** |
| Reinstallation Lock | `config/.installed.lock` active; `setup.php` returns `HTTP 403` | **PASS** |

---

## 2. Seeded Data Verification Counts

| Table | Verified Count | Key Contents |
|---|---|---|
| `users` | `10` | 1 HOD (`hod_cs`), 1 Admin (`admin`), 1 Exam Cell (`exam_cell`), 2 Faculty (`fac_sharma`, `fac_nair`), 5 Students (`stu_101`–`stu_105`), all `password_hash()` |
| `obe_settings` | `1` | Configurable weights (`80/20`), pass threshold (`50%`), CO target (`60%`), NBA Level `0–3` cutoffs (`50/60/70`), `absent_policy='exclude'` |
| `program_outcomes` | `12` | `PO1`–`PO12` |
| `courses` | `3` | `CS301` Data Structures, `CS302` DBMS, `CS303` Operating Systems |
| `course_units` | `15` | Units 1–5 per course |
| `course_outcomes` | `15` | `CO1`–`CO5` per course |
| `question_bank` | `54` | 27 `exam` pool + 27 `practice` pool across MCQ & Descriptive, Bloom L1–L5 |
| `exam_papers` | `3` | Published (`CS301`), Submitted (`CS302`), Approved (`CS303`) with `paper_approvals` & `exam_paper_revisions` |
| `assessments` | `2` | `CS301 CIA-1 Exam` (linked to published paper) & `CS301 Graph & Sorting Lab` |
| `remedial_actions` | `2` | Assigned to `23CS103` and `23CS104` for weak `CS301 CO3` |

---

## 3. Automated Security, Transaction, Backup & RBAC Validation

Executed `scripts/verify_phase2.php` (**66 passed, 0 failed**) plus direct MySQL trigger & backup/restore tests:

1. **SQL Injection Protection:** Prepared statement with `' OR '1'='1` blocked (`fetch() === false`).
2. **Password Hashing:** `password_verify()` passed for all 5 roles (`hod_cs`, `admin`, `exam_cell`, `fac_sharma`, `stu_101`).
3. **Session Regeneration & Logout:** `OBE360_SESSID` regenerated on every role login; POST-only CSRF-verified logout invalidates access (`302` redirect on subsequent dashboard request).
4. **CSRF Rejection:** Invalid `_csrf_token` on `login.php` rejected with `HTTP 403`.
5. **RBAC & Direct URL Protection:**
   - Unauthenticated `api/session_status.php` $\rightarrow$ `HTTP 401`
   - Unauthenticated direct dashboard URL $\rightarrow$ `HTTP 302` to `login.php`
   - Each of the 5 roles returned `HTTP 200` on its authorized portal and `HTTP 403` on cross-role portals and cross-role API scopes
   - Sensitive files (`database.sql`, `config/env.local.php`, `includes/auth.php`, `scripts/*.php`, `.env.example`, `DEMO_CREDENTIALS.local.md`, `backups/*.sql`) returned `HTTP 403`
6. **Transaction Rollback & Constraints:**
   - PDO `beginTransaction()` $\rightarrow$ `INSERT` $\rightarrow$ `rollBack()` left zero side effects.
   - `student_question_marks` `CHECK` constraint rejected numeric `0.00` marks on an `unevaluated` record.
   - `audit_logs` `UPDATE` and `DELETE` blocked for both `obe360_app` and `root` (`Error 1644: Audit logs are append-only`).
7. **Backup & Restore Roundtrip:**
   - `mysqldump` generated BOM-free UTF-8 backup `backups/obe360_baseline_verified.sql` (`111,509` bytes, `HTTP 403` over Apache).
   - Restored cleanly into temporary verification schema (`28` tables, `10` users, `54` questions verified), then removed temporary test schema.
