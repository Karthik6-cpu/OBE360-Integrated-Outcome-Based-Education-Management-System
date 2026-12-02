# OBE360 — Phase 6 Implementation Report

**Date:** 2026-12-02  
**Scope:** Phase 6 — Examination Cell Portal, Balanced Solver, Paper Versioning & Print Views  
**Runtime Verified:** Apache `2.4.58` · PHP `8.1.25` · MySQL `8.0.43` (`http://localhost/obe360/`)

---

## 1. Approved Scope
Per `FEATURE_TRACKER.md` (§B Examination Cell Portal), `ARCHITECTURE.md` (§4, §7 & §9), and `includes/navigation.php`, Phase 6 covers all Examination Cell workflows without starting Phase 7 (Student Portal) or later phases:
- Examination Blueprint Configuration (course, title, exam date, duration, Part-A/B counts & marks, unit/Bloom/difficulty targets, instructions)
- Constraint-Satisfaction Balanced Paper Generator strictly restricted to `pool_type = 'exam'` with zero duplicates, exact marks validation, and diagnostic shortfall reporting
- Interactive AJAX Question Swapping (`api/swap_question.php`) matching section type & allocated marks, strictly disabled once submitted/approved/locked/published
- Paper Lifecycle Workflow & Non-Destructive Versioning (`Draft -> Submitted -> Approved/Rejected -> Locked -> Published`, immutable `exam_paper_revisions`, non-destructive `v(N+1)` branching keeping approved revisions intact, and mandatory reasons for resubmissions/revisions)
- Official University Examination Paper Print/PDF Layout (`exam_cell/view_paper.php`) and Examination Compliance Report (`reports/examination_report.php`)
- Versioned Paper History viewer (`exam_cell/paper_history.php`)

---

## 2. Implemented Features
1. **Balanced Solver & Blueprint Configurator (`includes/paper_generator.php`, `exam_cell/generate_paper.php`):**
   - Queries active Exam Pool readiness (`exam_get_pool_readiness()`) summarizing eligible MCQs, Descriptive items, Units, Bloom levels, and Difficulty counts.
   - Solves exact mark-sum Part-A (`mcq`) + Part-B (`descriptive`) combinations from `pool_type = 'exam'` using bounded DFS subset search + multi-objective target/spread scoring (`exam_solve_balanced_paper()`), reporting exact shortfalls when pool inventory or marks cannot satisfy the blueprint.
   - Persists Draft `v1` (`exam_papers` + `exam_paper_questions`) atomically in a transaction with `PAPER_GENERATED` audit log.
2. **Interactive AJAX Question Swapping (`api/swap_question.php`, `assets/js/exam_cell.js`):**
   - Lists and swaps replacement `exam` pool items matching section type and `allocated_marks` without duplicating any question already in the paper, exclusively when `status IN ('draft', 'rejected')`.
   - Enforces `FOR UPDATE` row locking and logs `PAPER_QUESTION_SWAPPED` diffs in `audit_logs`.
3. **Workflow State Machine & Non-Destructive Versioning (`exam_cell/approval_status.php`, `api/exam_workflow.php`):**
   - Transitions `draft -> submitted` (`submit`), `rejected -> submitted` (`resubmit`, requiring non-empty reason), `approved -> locked` (`lock`), `locked -> published` (`publish`), and `approved -> v(N+1) draft` (`create_revision`, requiring non-empty reason).
   - Preserves `v(N)`'s `approved` revision snapshot in `exam_paper_revisions` and `exam_paper_questions` completely untouched when `v(N+1)` is branched and modified.
   - Reuses `hod_list_exam_papers()` and `hod_get_exam_paper_detail()` from `includes/hod_service.php` cleanly without duplicating HOD review logic.
4. **Official Print View, Compliance Report & Version History:**
   - `exam_cell/view_paper.php` renders print-ready Part A / Part B institutional paper formatting using `assets/css/print.css` with optional restricted evaluation key (`?show_key=1`).
   - `reports/examination_report.php` compiles Unit/CO/Bloom/Difficulty marks coverage and chronological sign-off history.
   - `exam_cell/paper_history.php` inspects full version lineage, series approvals, and frozen JSON snapshots (`exam_paper_revisions`).

---

## 3. Files Created
- `includes/paper_generator.php`
- `api/generate_paper.php`
- `api/swap_question.php`
- `api/exam_workflow.php`
- `exam_cell/generate_paper.php`
- `exam_cell/approval_status.php`
- `exam_cell/paper_history.php`
- `exam_cell/view_paper.php`
- `reports/examination_report.php`
- `assets/js/exam_cell.js`
- `scripts/verify_phase6.php`
- `PHASE6_IMPLEMENTATION_REPORT.md`

---

## 4. Files Modified
- `includes/hod_service.php` — Made `hod_review_exam_paper()` transaction-aware (`$ownTx = !$pdo->inTransaction()`) for clean nested rollback verification.
- `includes/icons.php` — Added `printer` SVG icon to `obe_icon()`.
- `includes/footer.php` — Added conditional `$loadExamJs` script loading `assets/js/exam_cell.js`.
- `includes/navigation.php` — Enabled live Phase 6 Examination Cell navigation routes.
- `exam_cell/dashboard.php` — Connected quick-action buttons to `exam_cell/approval_status.php` and `exam_cell/generate_paper.php`.
- `FEATURE_TRACKER.md` & `PROJECT_STATUS.md` — Marked Phase 6 items complete with verification snapshot.

---

## 5. Database Integration
Zero schema changes were required. Reused existing tables:
- `exam_papers`, `exam_paper_questions`, `exam_paper_revisions`, `paper_approvals`
- `question_bank` (strictly `pool_type = 'exam'`), `courses`, `course_units`, `course_outcomes`
- `users`, `notifications`, `audit_logs`
- Existing SQL `CHECK` constraint `chk_pa_reason_required` complements PHP validation requiring non-empty reasons on rejections, resubmissions, and revisions.

---

## 6. APIs Created
| Endpoint | Methods | Roles | Security & Integrity Controls |
|---|---|---|---|
| `api/generate_paper.php` | `GET`, `POST` | `['exam_cell']` | `api_bootstrap(['exam_cell'])`, CSRF validation, pool shortfall & marks validation (`422`), `exam` pool filter |
| `api/swap_question.php` | `GET`, `POST` | `['exam_cell']` | `api_bootstrap(['exam_cell'])`, CSRF validation, draft/rejected lock guard, zero-duplicate & matching type/marks enforcement |
| `api/exam_workflow.php` | `POST` | `['exam_cell']` | `api_bootstrap(['exam_cell'])`, CSRF validation, strict state transitions, mandatory reason (`422`), immutable revision snapshots |

*(Existing `api/paper_workflow.php` remains restricted to `['hod']` for `POST` approvals/rejections.)*

---

## 7. Security Controls
- **Authentication & RBAC:** `exam_cell/generate_paper.php`, `approval_status.php`, `paper_history.php`, and all 3 new APIs enforce `['exam_cell']` strictly (`401`/`403` otherwise).
- **Anti-Leakage Print Access:** `exam_cell/view_paper.php` and `reports/examination_report.php` enforce `require_role(['exam_cell', 'hod'])`, blocking `student`, `faculty`, and `admin` with `HTTP 403` and logging `UNAUTHORIZED_ACCESS_ATTEMPT`.
- **Immutability & Audit Trail:** Submitted, approved, locked, published, and superseded papers reject swaps at both service and API layers; key operations write JSON records to append-only `audit_logs`.

---

## 8. Test Results (`scripts/verify_phase6.php`)
- **`scripts/verify_phase6.php`:** **55 passed, 0 failed**:
  - Exam Pool inventory & shortfall/marks-mismatch rejections (`InvalidArgumentException`).
  - Balanced draft generation (`7` unique `pool_type = 'exam'` questions totaling `26.00` marks).
  - Draft question swap (blocks `practice` pool and duplicate question IDs; swaps valid replacement atomically).
  - Lifecycle transitions (`draft -> submitted -> rejected -> resubmitted -> approved -> create_revision v2 -> submitted -> approved -> locked -> published`) inside rolled-back transaction, verifying empty resubmission/revision reasons blocked, swap blocked on submitted/approved/published papers, and `v1` questions + approved snapshot completely preserved after `v2` edits.
  - Transaction rollback restored `exam_papers`, `exam_paper_questions`, `exam_paper_revisions`, and `paper_approvals` row counts cleanly.
  - HTTP `200` / zero PHP errors / zero CDNs on all 7 Exam Cell & Report views, HOD `200` on print/report vs `403` on generator/locking, Student/Faculty/Admin `403` on print & report views, API `401`/`403`/`422`/`200`, and CSRF `403` rejection.

---

## 9. Regression Results
Executed after the final code edit:
- **PHP Syntax Lint (`php -l`):** `73/73` PHP files OK (`0` failures).
- **Phase 2 Suite (`scripts/verify_phase2.php`):** `66 passed, 0 failed`.
- **Phase 3 Suite (`scripts/verify_phase3.php`):** `74 passed, 0 failed`.
- **Phase 4 Suite (`scripts/verify_phase4.php`):** `59 passed, 0 failed`.
- **Phase 5 Suite (`scripts/verify_phase5.php`):** `65 passed, 0 failed`.
- **Phase 6 Suite (`scripts/verify_phase6.php`):** `55 passed, 0 failed`.

---

## 10. Browser Testing Evidence
Tested live in Chromium against `http://localhost/obe360/`:
- **Desktop (`1280x800`) as `exam_cell`:** Verified `exam_cell/dashboard.php` (`#examStatusChart` `346x230` & `#examPoolChart` `510x230`), `exam_cell/generate_paper.php`, `exam_cell/approval_status.php` (tested both `submitted` and `approved` CS303 views), `exam_cell/paper_history.php`, `exam_cell/view_paper.php`, `exam_cell/view_paper.php?paper_id=1&show_key=1`, and `reports/examination_report.php?paper_id=1`: `0` JS console errors, `0` PHP errors, `0` unexpected failed HTTP requests, and `0` horizontal card protrusion or overflow.
- **Mobile (`390x844`):** Verified `exam_cell/generate_paper.php`, `exam_cell/approval_status.php`, and `exam_cell/view_paper.php` (`bodyBox.width = 375 <= 390`, `cardBox.right = 361`, `0` overflow).
- **Student Anti-Leakage Check (`1280x800`):** Logged in as `stu_101` and navigated to `exam_cell/view_paper.php?paper_id=1` -> confirmed `HTTP 403 Forbidden` (`Access Denied`) with zero paper disclosure.
- **Host-Verified Origin & Screenshot (`BROWSER_HOST_FACTS`):** Origin `http://localhost` (zero blocked origins); latest recorded screenshot `C:/Users/USER/.gemini/antigravity/brain/9d3ce991-5c43-4f75-b28a-70ebd52527cf/browser_evidence/85bd8f51-c6d3-4022-875c-c8d6e16509de/final_step_39.png`.

---

## 11. Remaining Limitations
- Blueprint unit/Bloom/difficulty mark targets optimize balance using weighted penalties and select the highest-scoring feasible exact-mark combination; strict per-unit hard locks are left advisory so small Exam Pools do not deadlock unnecessarily.
- Separate manual PDF binary export (`dompdf`/`tcpdf`) is intentionally omitted per zero-external-dependency constraints; crisp print/PDF output uses `@media print` (`assets/css/print.css`).

---

## 12. Future-Phase Work
- **Phase 7:** Student Portal (`student/diagnostic.php`, `student/practice_generator.php` strictly from `practice` pool, `practice_history.php`, `remedial_tasks.php`, `performance_trends.php`).
- **Phase 8–9:** HOD Gap Analysis, Detailed Coverage Heatmap, What-If Attainment Simulator, and Institutional Accreditation Exports.
- **Phase 10:** End-to-End Scenarios 1–18 Integration & Final Negative Security Sign-Off.
