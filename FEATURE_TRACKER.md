# OBE360 — Feature Implementation & QA Tracker

Legend: `[ ]` Pending | `[/]` In Progress | `[x]` Completed & Verified

---

## Core Platform, Security & Operations
- [x] PHP 8+ and Apache local execution environment verified *(Apache 2.4.58 + PHP 8.1.25 + MySQL 8.0.43)*
- [x] One-time `setup.php` / `scripts/install_db.php` installer + `database.sql` schema (28 tables + audit triggers) & demo seed data *(Verified live on MySQL 8.0.43)*
- [x] Reinstallation lock guard on `setup.php` *(Verified `HTTP 403` when `config/.installed.lock` exists)*
- [x] PDO prepared statements (`config/db.php`) with no exposed credentials (`config/env.local.php`, `.env.example`, `.gitignore`, `.htaccess`)
- [x] Secure login (`password_verify()`, session regeneration) & logout (`logout.php`) *(Verified across all 5 roles)*
- [x] CSRF token protection across all state-changing forms & Fetch API calls *(Verified `HTTP 403` rejection on invalid token)*
- [x] Server-side RBAC (`401`/`403`/`422`) & record ownership enforcement *(Verified across all 5 roles + APIs)*
- [x] Output escaping (`htmlspecialchars()`) across all views (`e()`)
- [x] Append-only `audit_logs` (`BEFORE UPDATE`/`DELETE` triggers + privilege restriction + `old_values`/`new_values`/`changed_fields`) *(Verified `Error 1644` even under `root`)*
- [x] In-app notifications (`notifications`) *(Bell dropdown + `api/notifications.php` mark-read / mark-all-read implemented & verified)*
- [x] Database backup & recovery scripts (`scripts/backup_db.ps1`, `scripts/restore_db.ps1`) + `.htaccess`-protected `backups/` *(Verified dump + restore roundtrip + `HTTP 403`)*

## UI/UX Design System
- [x] Collapsible left sidebar + sticky topbar + breadcrumbs + profile menu *(Implemented in `includes/sidebar.php`, `includes/header.php`, `assets/js/dashboard.js`)*
- [x] Navy/Indigo/Teal SaaS palette (`variables.css`, `reset.css`, `typography.css`, `components.css`, `layout.css`, `dashboard.css`, `responsive.css`, `style.css`)
- [x] Local Chart.js bundle (`assets/js/vendor/chart.umd.min.js`) — zero external CDNs
- [x] Reusable modals, confirmation dialogs, toast notifications, loading/empty states
- [x] Print-friendly stylesheets (`print.css`) hiding navigation and controls

## A. HOD / Admin Portal
- [x] Institutional Dashboard (live DB KPIs, CO/PO attainment, weak courses, pending approvals, activity)
- [x] User, Course & Institutional OBE Thresholds (`admin/users.php`, `admin/system_config.php`, `hod/courses.php`, `hod/attainment_settings.php`: `obe_settings`, NBA Level 0–3 cutoffs, weights, absent policy)
- [x] Program Outcome Management (`hod/po_setup.php`: `PO1–PO12`, descriptions, targets, active toggle, duplicate/reference guards)
- [x] CO–PO Attainment Overview (`hod/attainment_overview.php`: course-wise CO/PO, target vs achieved, Chart.js analytics, historical snapshots; exports in Phase 9)
- [x] Interactive CO–PO Coverage Heatmap (`hod/co_po_matrix.php` + `api/co_po_matrix.php`: `0–3` heatmap, coverage summary, audit diff)
- [x] Examination Paper Approval (`hod/paper_approvals.php` + `api/paper_workflow.php`: blueprint/questions review, approve/reject with mandatory reason, revision snapshots & notifications)
- [x] Faculty Activity & Assessment Monitoring (`hod/faculty_monitoring.php`: course assignment, syllabus/CO counts, dual-pool readiness, evaluation & remedial completion)
- [x] Append-Only Audit Log Viewer (`admin/audit_logs.php`: user/action/date/search filters, JSON old/new value diff, pagination)
- [x] Institutional CO–PO Coverage Heatmap (`hod/coverage_heatmap.php`: cross-course PO density, Strong/Moderate/Poor/Unmapped POs, unmapped CO warnings)
- [x] Academic Gap Analysis (`hod/gap_analysis.php`: weak COs, poorly covered/below-target POs, incomplete evaluation risks, historical snapshot trends)
- [x] Attainment What-If Simulator (`hod/attainment_simulator.php` + `api/simulator.php` + `assets/js/simulator.js`: editable COs/weights/thresholds, non-destructive before/after Chart.js comparison)
- [x] Accreditation Evidence Management & Export (`hod/accreditation_reports.php`, `reports/attainment_report.php`, `reports/co_po_report.php` — Phase 9)

## B. Examination Cell Portal
- [x] Examination Dashboard (paper counts by state, pool readiness, assessments, recent workflow activity)
- [x] Examination Blueprint Configuration (`exam_cell/generate_paper.php`: course, date, marks, duration, Part-A/B, unit/Bloom/difficulty targets, Exam Pool inventory)
- [x] Constraint-Satisfaction Balanced Paper Generator (`includes/paper_generator.php` + `api/generate_paper.php`: `exam` pool only, zero duplicates, exact marks, shortfall reporting)
- [x] Interactive AJAX Question Swapping (`api/swap_question.php` + `assets/js/exam_cell.js`: constraint-matched non-duplicate replacements, lock/approval-aware)
- [x] Workflow & Versioning (`exam_cell/approval_status.php` + `api/exam_workflow.php`: `Draft -> Submitted -> Approved/Rejected -> Locked -> Published`, immutable `exam_paper_revisions`, non-destructive `v(N+1)` branching, mandatory resubmission/revision reasons)
- [x] Official University Examination Paper View & Print/PDF Layout (`exam_cell/view_paper.php`, `reports/examination_report.php`)
- [x] Versioned Paper History (`exam_cell/paper_history.php`: version lineage, family approval trail, frozen snapshots)

## C. Faculty Portal
- [x] Faculty Dashboard (assigned courses strictly scoped, students, CO attainment, dual-pool summary, assessment progress, remedials)
- [x] Course Outcome Management (`faculty/course_outcomes.php`: `CO1–COn`, targets, unit mapping, syllabus units)
- [x] Interactive CO–PO Mapping Matrix (`faculty/co_po_matrix.php` + `api/co_po_matrix.php`: `0–3`, heatmap, coverage summary, unmapped warnings)
- [x] Dual-Pool Question Bank (`faculty/question_bank.php` + `api/questions.php`: `exam` & `practice`, MCQ & Descriptive, search/filter, CSV import, SHA-256 duplicate check)
- [x] Student Assessment Statuses (`faculty/upload_marks.php` + `api/upload_marks.php`: `present`, `absent`, `exempted`, `unevaluated`) — missing marks remain `NULL` and are never treated as `0`
- [x] Transactional CSV Marks Upload (`faculty/upload_marks.php` + `sample_data/sample_marks.csv`: `fgetcsv`, student/question/max marks checks, duplicate prevention, rollback)
- [x] Direct & Indirect CO + Weighted PO Attainment (`faculty/attainment.php` + `includes/attainment_engine.php` + `api/attainment.php`: configurable weights, dynamic normalization so Direct never drops to 80% when Indirect is absent, configurable NBA Level 0–3, snapshot persistence)
- [x] Descriptive Evaluation Rubrics (`faculty/evaluation_rubrics.php` + `api/rubrics.php`: criterion setup, scoring, feedback, atomic sync to `student_question_marks`)
- [x] Remedial Action Management (`faculty/remedial_plan.php` + `api/remedial.php`: auto weak CO & at-risk student detection, resources, deadlines, improvement tracking & notifications)

## D. Student Portal
- [x] Student Dashboard (profile, enrolled courses, CO/Unit/Bloom diagnostics, explicit evaluation status, pending remedials, practice history)
- [x] Individual Diagnostic Analysis (`student/diagnostic.php`: CO, Unit 1–5, Bloom's L1–L6; distinct handling of Absent / Exempted / Unevaluated vs Evaluated `0`, rubric feedback)
- [x] Personalized Remedial Learning (`student/remedial_tasks.php`: weak CO, resources, baseline/post %, deadline, student progress updates)
- [x] Practice Test Generator (`student/practice_generator.php` + `api/practice.php`: `practice` pool only, instant MCQ grading + explanations, descriptive hints, zero exam/answer-key leakage)
- [x] Performance Trend Analysis (`student/performance_trends.php`: multi-exam comparison, improved/declining COs, remedial effectiveness)
- [x] Practice History (`student/practice_history.php`: attempts, scores, detailed attempt review, frequently weak units)

## QA & Negative Security Verification (Phase 10)
- [ ] Scenarios 1–18 end-to-end functional walkthrough
- [ ] CO normalization test (Direct-only = 100% Direct; Direct+Indirect = normalized weighted blend)
- [ ] Attendance status tests (`unevaluated` excluded & warned, `exempted` excluded, `absent` policy respected, explicit `0` evaluated)
- [ ] Paper versioning & revision preservation tests (approved v1 intact after v2 created; empty rejection/resubmission reason blocked)
- [ ] Audit immutability test (`UPDATE`/`DELETE` on `audit_logs` blocked by trigger; `old_values`/`new_values` populated)
- [ ] Negative security tests: invalid login, unauthorized URL access, CSRF failure, duplicate CSV, invalid marks, missing pool questions, wrong exam totals, duplicate question selection, cross-student access, locked/approved paper modification
