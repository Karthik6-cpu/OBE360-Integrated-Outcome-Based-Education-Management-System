# OBE360 — Phase 5 Implementation Report

**Date:** 2026-12-02  
**Scope:** Phase 5 — Faculty Portal & Attainment Engine  
**Runtime Verified:** Apache `2.4.58` · PHP `8.1.25` · MySQL `8.0.43` (`http://localhost/obe360/`)

---

## 1. Approved Phase 5 Scope
Per `FEATURE_TRACKER.md` (§C Faculty Portal), `ARCHITECTURE.md` (§7 & §9), and `includes/navigation.php`, Phase 5 covers the complete Faculty Portal and OBE Attainment Engine without beginning Phases 6–10:
- Course Outcome (`CO1–COn`) and syllabus unit management scoped to faculty-assigned courses
- Interactive CO–PO Mapping Matrix (`0–3` heatmap, coverage summary, unmapped CO/PO alerts)
- Dual-Pool Question Bank (`exam` & `practice`, MCQ & Descriptive, search/filter, CSV import, normalized SHA-256 duplicate prevention)
- Explicit student assessment participation statuses (`present`, `absent`, `exempted`, `unevaluated`) with strict `NULL` preservation so missing marks are never treated as `0`
- Transactional CSV marks ingestion (`fgetcsv`) and inline manual grading
- Descriptive Evaluation Rubrics with criterion setup, student scoring/feedback, and atomic sync to `student_question_marks`
- Direct & Indirect CO + Weighted PO Attainment Engine (`100% Direct` dynamic normalization when Indirect is absent, configurable NBA Level `0–3` cutoffs, incomplete grading warning, snapshot persistence)
- Auto weak CO / at-risk student detection and Remedial Action management with student notifications

---

## 2. Features Implemented
1. **Course Outcome & Syllabus Management (`faculty/course_outcomes.php`):**
   - Strictly scoped to `courses.faculty_id = $user['id']`. Manages `course_units` (1–10) and `course_outcomes` (`CO1–COn`, unit mapping, Bloom L1–L6, target %, active flag) reusing `hod_save_course_unit()`, `hod_create_course_outcome()`, and `hod_update_course_outcome()`.
2. **Interactive CO–PO Articulation Matrix (`faculty/co_po_matrix.php`):**
   - Displays unmapped CO/PO warnings, matrix coverage KPIs, `0–3` heatmap matrix editor backed by `api/co_po_matrix.php`, and PO coverage pills.
3. **Dual-Pool Question Bank (`faculty/question_bank.php`):**
   - Partitions `exam` vs `practice` and `mcq` vs `descriptive` items, checks normalized SHA-256 `content_hash` duplicates via `normalize_text_hash()`, supports multi-filter search, AJAX enable/disable toggles (`api/questions.php`), and transactional `fgetcsv()` batch import (`sample_data/sample_questions.csv`).
4. **Assessments, Participation Statuses & CSV Marks Upload (`faculty/upload_marks.php`):**
   - Creates assessments linked to approved/locked/published `exam_papers` or CO-mapped labs/assignments, automatically initializing enrolled students as `unevaluated`.
   - Manages `present`, `absent`, `exempted`, and `unevaluated` states, keeping non-present marks strictly `NULL` while preserving explicit `0.00` scores on `present` students.
   - Provides transactional CSV marks upload (`roll_number,question_number,marks_obtained[,attendance_status]`) rejecting duplicate keys, out-of-range marks, wrong questions, or unenrolled rolls with full PDO rollback (`sample_data/sample_marks.csv`).
5. **Descriptive Evaluation Rubrics (`faculty/evaluation_rubrics.php`):**
   - Configures criterion rubrics (`descriptive_rubrics`) capped at question `allocated_marks` and grades `present` students (`descriptive_rubric_scores`), atomically syncing criterion totals into `student_question_marks` (`evaluation_status = 'evaluated'`, `evaluation_source = 'rubric'`).
6. **Direct & Indirect CO + Weighted PO Attainment Engine (`includes/attainment_engine.php`, `faculty/attainment.php`):**
   - Computes per-student CO % and course-level Direct CO %, records course exit `indirect_attainment`, applies dynamic weight normalization (`100% Direct` when Indirect is missing; weighted blend when both exist), applies configurable NBA Level `0–3` thresholds, computes Weighted PO Attainment excluding `correlation_level = 0`, warns on `unevaluated` students, renders `#facultyEngineCoChart`, and saves `attainment_snapshots`.
7. **Remedial Action Planning (`faculty/remedial_plan.php`):**
   - Detects weak COs (`Final CO % < Target %`) and underperforming students (`Student CO % < Student Pass Cutoff`), offers one-click form pre-fill, creates `remedial_actions` + student `notifications`, and tracks post-remedial CO % improvements.

---

## 3. Files Created
- `includes/attainment_engine.php`
- `includes/faculty_service.php`
- `api/questions.php`
- `api/upload_marks.php`
- `api/rubrics.php`
- `api/attainment.php`
- `api/remedial.php`
- `faculty/course_outcomes.php`
- `faculty/co_po_matrix.php`
- `faculty/question_bank.php`
- `faculty/upload_marks.php`
- `faculty/evaluation_rubrics.php`
- `faculty/attainment.php`
- `faculty/remedial_plan.php`
- `assets/js/faculty.js`
- `sample_data/sample_questions.csv`
- `sample_data/sample_marks.csv`
- `scripts/verify_phase5.php`
- `PHASE5_IMPLEMENTATION_REPORT.md`

---

## 4. Files Modified
- `includes/navigation.php` — Enabled live Faculty Portal navigation routes (`course_outcomes.php`, `co_po_matrix.php`, `question_bank.php`, `upload_marks.php`, `evaluation_rubrics.php`, `attainment.php`, `remedial_plan.php`) while preserving Phase 6–9 disabled placeholders.
- `includes/footer.php` — Added conditional `$loadFacultyJs` script include for `assets/js/faculty.js`.
- `faculty/dashboard.php` — Connected quick-action buttons to `faculty/upload_marks.php`, `faculty/remedial_plan.php`, and `faculty/attainment.php`.
- `FEATURE_TRACKER.md` & `PROJECT_STATUS.md` — Recorded Phase 5 completion and verification snapshot.

---

## 5. Database Tables Used
Zero schema modifications were required. Existing tables used:
- `courses`, `course_units`, `course_outcomes`, `program_outcomes`, `co_po_matrix`, `obe_settings`, `student_courses`, `users`
- `question_bank`, `question_co_mapping`, `exam_papers`, `exam_paper_questions`
- `assessment_types`, `assessments`, `assessment_co_mapping`, `assessment_student_statuses`, `student_question_marks`
- `descriptive_rubrics`, `descriptive_rubric_scores`
- `indirect_attainment`, `attainment_snapshots`, `remedial_actions`, `notifications`, `audit_logs`

---

## 6. APIs Created
| Endpoint | Methods | Roles | Ownership / Security Controls |
|---|---|---|---|
| `api/questions.php` | `GET`, `POST` | `['faculty']` | `api_bootstrap(['faculty'])`, course ownership guard (`403`), CSRF check, duplicate hash & input validation (`422`), `audit_logs` |
| `api/upload_marks.php` | `GET`, `POST` | `['faculty']` | `api_bootstrap(['faculty'])`, assessment-to-course ownership check (`403`), CSRF check, `NULL` status guard, transactional upsert |
| `api/rubrics.php` | `GET`, `POST` | `['faculty']` | `api_bootstrap(['faculty'])`, course/EPQ ownership check (`403`), CSRF check, max marks validation (`422`), atomic sync to `student_question_marks` |
| `api/attainment.php` | `GET`, `POST` | `['faculty', 'hod']` | `api_bootstrap(['faculty', 'hod'])`, `require_course_access()`, CSRF check, transactional `attainment_snapshots` insert |
| `api/remedial.php` | `GET`, `POST` | `['faculty']` | `api_bootstrap(['faculty'])`, course & student enrollment verification, CSRF check, student notification + audit trail |

*(Existing `api/co_po_matrix.php` already enforced `['hod', 'faculty']`, `require_course_access()`, and CSRF, and was reused cleanly by `faculty/co_po_matrix.php`.)*

---

## 7. Security Implementation
- **Authentication & RBAC:** Every page enforces `require_role(['faculty'])` (`302` if unauthenticated, `403` for `hod`, `admin`, `exam_cell`, `student`). Every API uses `api_bootstrap()` (`401` unauthenticated, `403` unauthorized role).
- **Course Ownership Isolation:** Both `require_course_access()` and `faculty_assert_owned_course()` reject cross-faculty URL/API tampering (e.g., `fac_sharma` requesting `CS302` or `fac_nair` requesting `CS301`) with `HTTP 403` and log `UNAUTHORIZED_COURSE_ACCESS`.
- **CSRF & SQL Injection:** All POST forms and Fetch JSON endpoints enforce `csrf_token()` verification (`403` on failure) and PDO prepared statements.
- **Academic Data Integrity & Auditability:** `student_question_marks` keeps `marks_obtained = NULL` on non-`present` rows; critical mutations log structured diffs into append-only `audit_logs`.

---

## 8. Test Results (`scripts/verify_phase5.php`)
- **`scripts/verify_phase5.php`:** **65 passed, 0 failed**:
  - Attainment engine normalization (Direct-only = 100%, Blended = 80/20, Indirect-only = 100%) and configurable NBA Level `0–3` boundary mapping.
  - Live `CS301` calculations (`CO1` 95.6% L3, `CO3` 52.4% weak alert, `CO4` ungraded `students_unevaluated=5`, `absent=1` preserved without zero coercion).
  - Transactional Question creation, SHA-256 duplicate rejection, `sample_questions.csv` import, assessment initialization (`unevaluated`), explicit `0.00` vs `NULL` (`exempted`) checks, `sample_marks.csv` ingestion, CSV duplicate/range rollback rejections, rubric criterion limit rejection, rubric atomic sync (`evaluation_source='rubric'`), snapshot insert, remedial creation, and clean transaction rollback restoring all row counts.
  - All 8 Faculty pages (`HTTP 200`, zero PHP errors, zero external CDNs, Chart.js config on `attainment.php`), cross-faculty `403` blocks, multi-role `403` blocks, API `401`/`403`/`422`/`200`, and CSRF `403` rejections.

---

## 9. Regression Results
Executed after the final code edit:
- **PHP Syntax Lint (`php -l`):** `63/63` PHP files OK (`0` failures).
- **Phase 2 Suite (`scripts/verify_phase2.php`):** `66 passed, 0 failed`.
- **Phase 3 Suite (`scripts/verify_phase3.php`):** `74 passed, 0 failed`.
- **Phase 4 Suite (`scripts/verify_phase4.php`):** `59 passed, 0 failed`.
- **Phase 5 Suite (`scripts/verify_phase5.php`):** `65 passed, 0 failed`.

---

## 10. Browser Testing Results
Tested in live Chromium against `http://localhost/obe360/` as `fac_sharma`:
- **Desktop (`1280x800`):** Visited all 8 Faculty routes (`dashboard.php`, `course_outcomes.php`, `co_po_matrix.php`, `question_bank.php`, `upload_marks.php`, `evaluation_rubrics.php`, `attainment.php`, `remedial_plan.php`): `0` JS console errors, `0` PHP errors, `0` unexpected failed HTTP requests, and `0` horizontal card protrusion (`cardRight <= 1241 <= mainRight`).
- **Interactive Controls & Chart.js:** Confirmed `Question Type` dropdown toggling MCQ options vs Descriptive hints cleanly on `question_bank.php`; confirmed `Attendance` select disabling mark inputs cleanly on `upload_marks.php`; confirmed `#facultyEngineCoChart` rendered (`551x280`), `Incomplete Grading Warning:` alert, and normalization badges on `attainment.php`.
- **Mobile (`390x844`):** Verified zero horizontal overflow on `faculty/attainment.php` and `faculty/upload_marks.php` (including after re-verifying the wrapped CSV header code label `roll_number, question_number, marks_obtained, attendance_status` inside the upload card: `right=281.75 <= cardBox.right=361`).
- **RBAC Access Denied Screen (`1280x800`):** Verified `faculty/attainment.php?course_id=2` (`CS302`) rendered `HTTP 403 — Course Access Denied` cleanly with `Return to Portal`.

---

## 11. Browser Evidence
- Host-verified Chromium inspection origin: `http://localhost` (zero blocked origins).
- Latest host-recorded browser screenshot from verification session: `C:/Users/USER/.gemini/antigravity/brain/9d3ce991-5c43-4f75-b28a-70ebd52527cf/browser_evidence/98639052-b60a-49c4-a9a3-80bd1af6687c/final_step_56.png`.

---

## 12. Known Limitations
- Multi-CO fractional weighting (`question_co_mapping`) is supported cleanly inside `obe_compute_course_attainment()` at evaluation time, whereas the Phase 5 Question Bank UI manages single primary CO (`100%` mapping) per question; multi-CO split weights can be extended in future if required.
- Wide question-by-question marks grids (e.g., 7+ slots on `faculty/upload_marks.php`) scroll horizontally inside `.obe-table-wrap` rather than shrinking input fields below readable widths.

---

## 13. Remaining Future-Phase Work
- **Phase 6:** Examination Cell Portal (`exam_cell/generate_paper.php`, blueprint solver using `exam` pool only, `api/swap_question.php`, `approval_status.php`, `paper_history.php`, printable exam layout).
- **Phase 7:** Student Portal (`student/diagnostic.php`, `student/practice_generator.php` strictly from `practice` pool, `practice_history.php`, `remedial_tasks.php`, `performance_trends.php`).
- **Phase 8–9:** HOD Gap Analysis, Coverage Heatmap, What-If Attainment Simulator, and Accreditation Reports & Exports.
- **Phase 10:** End-to-End Scenarios 1–18 Walkthrough & Security Sign-Off.
