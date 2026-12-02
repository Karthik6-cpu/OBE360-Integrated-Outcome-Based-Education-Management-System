# OBE360 — System Architecture & Engineering Specification

**Version:** 1.1 (Phase 1 Final Approved Architecture)  
**Product:** OBE360 — Outcome-Based Education & Academic Intelligence Platform  
**Architecture Style:** Modular Server-Rendered PHP 8+ Web Application with REST-style JSON API Endpoints, PDO MySQL 8+ Persistence, and Vanilla ES6+ Interactive Frontend.  
**Deployment Target:** Local XAMPP / Apache + MySQL 8+ (Zero external CDNs, zero paid/AI APIs, 100% offline-capable).

---

## 1. Requirements Analysis & Core Workflow

OBE360 unifies academic governance, assessment generation, evaluation, analytics, and personalized remediation into a single closed-loop data pipeline:

1. **Outcome Definition:** HOD defines institutional Program Outcomes (`PO1–PO12`) and institutional/course OBE thresholds (`obe_settings`, `courses`). Faculty defines Course Outcomes (`CO1–COn`) linked to `course_units` and builds the `CO–PO Correlation Matrix` (`0–3`).
2. **Question Bank Partitioning:** Faculty authors MCQ and Descriptive items tagged by Course, Unit, CO, Bloom's Taxonomy (`L1–L6`), Difficulty (`easy/medium/hard`), Marks, and Pool (`exam` vs `practice`).
3. **Balanced Exam Paper Generation:** Exam Cell configures a blueprint (total marks, Part-A MCQs, Part-B Descriptive, unit distribution, Bloom's targets, difficulty mix). A constraint-satisfaction solver builds a duplicate-free balanced paper solely from `pool_type = 'exam'`.
4. **Versioned Governance & Locking:** `Draft → Submitted → Approved / Rejected → Locked → Published`, with immutable revision snapshots (`exam_paper_revisions`), mandatory reasons on corrections/resubmissions, and non-destructive version branching (`v1`, `v2`, ...) that preserves approved revisions.
5. **Evaluation & Marks Ingestion:** Faculty links a published exam paper (or creates an internal assessment), explicitly records student statuses (`present`, `absent`, `exempted`, `unevaluated`), uploads question-level marks via transactional CSV (`roll_number,question_number,marks_obtained`), or grades descriptive questions using criterion rubrics (`descriptive_rubrics`).
6. **Attainment Engine:** Computes individual student mastery (CO, Unit, Bloom) and class-level Direct + Indirect CO Attainment (with automatic weight normalization when one component is unavailable), then aggregates weighted PO Attainment via `co_po_matrix`.
7. **Diagnostics & Remediation:** Weak COs trigger alerts and faculty-assigned `remedial_actions`. Students inspect diagnostics, complete remedial tasks, take self-practice tests (`pool_type = 'practice'` only), and track multi-exam improvement.
8. **Decision Support, Audit & Backup:** HOD performs Gap Analysis, runs non-destructive What-If Simulations, inspects append-only Audit Logs (`old_values`/`new_values`), exports Accreditation Evidence reports, and follows the local Backup & Recovery strategy.

---

## 2. Architectural Conflicts & Missing Requirements Resolved

| # | Conflict / Gap | Resolution |
|---|---|---|
| 1 | **HOD vs. Admin Role Split** (`hod/` & `admin/` vs. 4 stakeholders) | Support `hod` and `admin` roles in RBAC. `hod` acts as Departmental Academic Admin with full access to `hod/*` and `admin/users.php`; `admin` shares system/user admin capabilities. |
| 2 | **Paper Approval, Versioning & Locking** | State machine: `draft` / `rejected` (editable) $\rightarrow$ `submitted` (frozen snapshot) $\rightarrow$ `approved` / `rejected` (HOD). Once `approved`, `exam_paper_questions` is immutable; any post-approval revision spawns a new `version_number` (`parent_paper_id`) leaving prior approved revisions untouched in `exam_papers` & `exam_paper_revisions`. Exam Cell transitions `approved → locked → published`. |
| 3 | **Correction & Resubmission Accountability** | Rejections, correction requests, resubmissions, and new revisions require non-empty `comments` / `revision_reason` stored in `paper_approvals` and `exam_papers`. |
| 4 | **Direct vs. Indirect Weight Normalization** | Direct and Indirect weights are configurable per course (`courses`) and globally (`obe_settings`). When Indirect (or Direct) data is missing (`NULL`), weights normalize across available components so Direct attainment is **never** reduced to 80% when Indirect is absent. |
| 5 | **Missing Marks vs. Zero Score** | Explicit `assessment_student_statuses` (`present`, `absent`, `exempted`, `unevaluated`) + nullable `student_question_marks.marks_obtained` (`evaluation_status` ENUM) ensure unentered marks remain `unevaluated` (`NULL`) and are never treated as `0`. |
| 6 | **Configurable NBA Levels (0–3) & Percentage Scale** | Primary calculations output **0–100%** alongside configurable **NBA Level 0–3** cutoffs (`level_1_min_pct`, `level_2_min_pct`, `level_3_min_pct`). |
| 7 | **Single CO vs. Multi-CO Question Mapping** | `question_bank.primary_co_id` supports blueprint constraints; `question_co_mapping` stores `weight_pct` splits (default 100%) used by the attainment engine. |
| 8 | **Rubric Evaluation vs. CSV Marks Sync** | Saving `descriptive_rubric_scores` runs inside a PDO transaction that sums criterion marks and atomically upserts `student_question_marks` (`evaluation_status = 'evaluated'`, `evaluation_source = 'rubric'`). |
| 9 | **Exam Pool Leakage Risk** | Student APIs enforce `pool_type = 'practice'` and never expose `answer_key` or exam questions. |
| 10 | **Offline Charting & Print/PDF** | Locally bundled `Chart.js` (`assets/js/vendor/chart.umd.min.js`) + `@media print` (`assets/css/print.css`) with zero external CDNs. |

---

## 3. CO & PO Attainment Calculation Methodology

### 3.1 Student Assessment Statuses & Attainment Rules

Every enrolled student in an assessment has an explicit participation status (`assessment_student_statuses.attendance_status`) and question-level evaluation state (`student_question_marks.evaluation_status`):

| Status | `marks_obtained` Allowed | Student-Level Diagnostics | Class CO Attainment Denominator & Numerator |
|---|---|---|---|
| **`present` / `evaluated`** | `0.00` to `max_marks` (explicit numeric score) | Actual % calculated for CO, Unit, and Bloom L1–L6. Explicit `0` is counted as `0%`. | **Included** in `students_present_evaluated` (denominator). Added to `students_attained` if $\text{Student CO \%} \ge \text{student\_pass\_threshold\_pct}$. |
| **`unevaluated`** | `NULL` (never coerced to `0`) | Marked *"Pending Evaluation"* — excluded from student's average until graded. | **Excluded** from denominator & numerator. Tracked in `students_unevaluated` and triggers an *"Incomplete Grading Warning"* banner in UI. |
| **`exempted`** | `NULL` | Marked *"Exempted"* — excluded from student's CO % denominator. | **Excluded** from denominator & numerator (`students_exempted`), ensuring valid academic exemptions do not penalize course attainment. |
| **`absent`** | `NULL` | Marked *"Absent"* (never shown as `0 marks`). | Controlled by `obe_settings.absent_policy`:<br>• **`exclude` (default):** Excluded from denominator & numerator; reported separately in `students_absent`.<br>• **`count_not_attained`:** Included in denominator (`students_present_evaluated + students_absent`) with `0` attainment credit (never in numerator). |

> **Critical Integrity Rule:** If a `present` student attempts a paper and scores `0` on a question, faculty/CSV must explicitly provide `0` (`evaluation_status = 'evaluated'`). Any missing/unsubmitted row stays `unevaluated` (`NULL`) and is never defaulted to `0`.

### 3.2 Student-Level Calculation Methodology
For an assessment $A$, student $s$ with status `present`, and CO $c$:
1. Collect all evaluated questions $q \in A$ mapped to CO $c$ via `question_co_mapping` with weight $w_{q,c} \in (0, 100]$ (or via `assessment_co_mapping` for non-paper assessments):
   $$\text{Student CO Score}_{s,c,A} = \sum_{q} \left(\text{marks\_obtained}_{s,q} \times \frac{w_{q,c}}{100}\right)$$
   $$\text{Student CO Max}_{s,c,A} = \sum_{q} \left(\text{max\_marks}_{q} \times \frac{w_{q,c}}{100}\right)$$
   $$\text{Student CO \%}_{s,c,A} = \begin{cases} \frac{\text{Student CO Score}_{s,c,A}}{\text{Student CO Max}_{s,c,A}} \times 100 & \text{if } \text{Student CO Max}_{s,c,A} > 0 \\ \text{NULL (not measured)} & \text{otherwise} \end{cases}$$
2. **Overall Student CO Mastery (Across Course Assessments):** Weighted average of $\text{Student CO \%}_{s,c,A}$ across all published assessments measuring CO $c$ where student $s$ is `evaluated`, normalized by the sum of `weight_in_direct_pct` of those assessments.
3. **Unit (1–5) and Bloom (L1–L6) Student Diagnostics:** Computed by grouping `evaluated` question scores by `question_bank.unit_id` and `question_bank.bloom_level` respectively.

### 3.3 Course-Level Direct CO Attainment Calculation
1. **Per-Assessment Direct CO Attainment ($\text{Direct CO \%}_{c,A}$):**
   Let $N_{c,A}$ be the count of eligible students evaluated for CO $c$ in assessment $A$ (according to §3.1), and $M_{c,A}$ be the count of those students with $\text{Student CO \%}_{s,c,A} \ge \text{courses.student\_pass\_threshold\_pct}$ (default `50.00%`):
   $$\text{Direct CO \%}_{c,A} = \frac{M_{c,A}}{N_{c,A}} \times 100$$
   *(Class Average Score % for CO $c$ is also computed alongside as a supplementary diagnostic.)*
2. **Course-Level Direct CO Attainment ($\text{Direct CO \%}_c$):**
   Normalized across all published direct assessments $A$ that actually measure CO $c$ and have $N_{c,A} > 0$:
   $$\text{Direct CO \%}_c = \frac{\sum_{A \text{ measuring } c} \left(\text{Direct CO \%}_{c,A} \times \text{weight\_in\_direct\_pct}_A\right)}{\sum_{A \text{ measuring } c} \text{weight\_in\_direct\_pct}_A}$$
   *(If no direct assessment has evaluated data for CO $c$, $\text{Direct CO \%}_c = \text{NULL}$.)*

### 3.4 Final CO Attainment & Dynamic Weight Normalization
Let configured course weights be $W_d = \text{courses.direct\_weight\_pct}$ (default `80.00`) and $W_i = \text{courses.indirect\_weight\_pct}$ (default `20.00`), with $\text{Direct CO \%}_c = D_c$ and $\text{Indirect CO \%}_c = I_c$ (from `indirect_attainment`):

$$\text{Final CO \%}_c = \begin{cases}
\dfrac{D_c \cdot W_d + I_c \cdot W_i}{W_d + W_i} & \text{if both } D_c \text{ and } I_c \text{ are available and } (W_d + W_i) > 0 \\[8pt]
D_c & \text{if } D_c \text{ is available and } I_c \text{ is unavailable (effective weight: } 100\% \text{ Direct)} \\[8pt]
I_c & \text{if } D_c \text{ is unavailable and } I_c \text{ is available (effective weight: } 100\% \text{ Indirect)} \\[8pt]
\text{NULL} & \text{if neither is available}
\end{cases}$$

> **Guarantee:** Direct CO attainment is **never** multiplied by `0.80` when indirect survey data is absent. `attainment_snapshots` explicitly records `effective_direct_weight_pct` and `effective_indirect_weight_pct` (`100.00 / 0.00` or `80.00 / 20.00`) for full auditability.

### 3.5 Configurable NBA Level (0–3) Mapping
Using per-course thresholds (initialized from `obe_settings`, editable by HOD/Admin):
- **Level 3:** $\text{Final CO \%}_c \ge \text{level\_3\_min\_pct}$ (default `70.00%`)
- **Level 2:** $\text{Final CO \%}_c \ge \text{level\_2\_min\_pct}$ (default `60.00%`)
- **Level 1:** $\text{Final CO \%}_c \ge \text{level\_1\_min\_pct}$ (default `50.00%`)
- **Level 0:** $\text{Final CO \%}_c < \text{level\_1\_min\_pct}$

### 3.6 Weighted PO Attainment Calculation
Using `co_po_matrix` correlation weights $r_{c,p} \in \{0, 1, 2, 3\}$:
$$\text{Course PO \%}_p = \frac{\sum_{c:\, r_{c,p} > 0 \land \text{Final CO \%}_c \neq \text{NULL}} \left(\text{Final CO \%}_c \times r_{c,p}\right)}{\sum_{c:\, r_{c,p} > 0 \land \text{Final CO \%}_c \neq \text{NULL}} r_{c,p}}$$
- Outcomes with `correlation_level = 0` are strictly excluded from numerator and denominator.
- Institutional PO Attainment averages `Course PO %_p` across all active courses mapped to PO $p$.

---

## 4. Examination Paper Workflow, Versioning & Revision Preservation

### 4.1 State Machine
```text
[draft] ──(submit)──► [submitted] ──(approve)──► [approved] ──(lock)──► [locked] ──(publish)──► [published]
   ▲                      │                          │
   │                      ▼ (reject / corrections)   │ (HOD-authorized new revision before lock)
   └──(resubmit + reason)──[rejected]                └──► creates v(N+1) [draft], marks v(N) [superseded]
                                                          while preserving v(N) snapshot intact!
```

### 4.2 Versioning & Revision Rules
1. **Immutable Approved Revisions:** Once a paper version reaches `approved`, `locked`, or `published`, its `exam_paper_questions` rows can **never** be modified or deleted.
2. **Frozen Revision Snapshots:** Every `submitted`, `approved`, `rejected`, `locked`, `published`, and `superseded` transition writes a complete immutable snapshot into `exam_paper_revisions` (`paper_metadata_json` + `questions_snapshot_json`).
3. **Mandatory Reasons:**
   - HOD `rejected` or `correction_requested` transitions **require** non-empty `comments` and optional `reason_code` in `paper_approvals`.
   - Exam Cell `resubmitted` (from `rejected` back to `submitted`) or `revision_created` (cloning a new version `v(N+1)` with `parent_paper_id = v(N).id`) **requires** a non-empty `revision_reason` explaining what was corrected.
4. **Version Lineage:** `exam_papers` preserves `root_paper_id`, `parent_paper_id`, `version_number`, and `is_latest_version`. `paper_history.php` and `paper_approvals.php` display the full timeline across all versions.

---

## 5. Role-Based Access Control (RBAC) & Append-Only Audit Trail

### 5.1 RBAC Matrix
Every page and `/api/*.php` endpoint enforces: authenticated session (`401`), authorized role (`403`), record ownership, and CSRF validation (`403`/`422`).

| Capability / Module | `hod` / `admin` | `exam_cell` | `faculty` | `student` |
|---|:---:|:---:|:---:|:---:|
| User, Course & `obe_settings` Admin | Full | Read courses | Read assigned | Read enrolled |
| Program Outcomes (`PO1–PO12`) CRUD | Full | Read | Read | Read |
| Course Outcomes & CO–PO Matrix | Read / Audit | Read | Assigned courses | Read enrolled |
| Question Bank (`exam` & `practice`) | Read / Audit | Read `exam` metadata | Assigned courses | Practice (`practice` pool only) |
| Blueprint, Generation & Swap | Read | `draft`/`rejected` only | — | — |
| Exam Approval / Rejection (with reason) | `submitted → approved/rejected` | — | — | — |
| Exam Versioning, Locking & Publishing | View / Approve revisions | `approved → locked → published` | — | — |
| Print Official Exam Paper | Approved+ | Yes | — | Never |
| Student Statuses, CSV Marks & Rubrics | Read | — | Assigned courses | — |
| CO & PO Attainment & What-If Simulator | Full (Simulator non-persistent) | — | Assigned courses | Own diagnostics only |
| Remedial Actions | Read / Overview | — | Create / Track (own) | View & update own status |
| Accreditation Reports | Full Export | Exam Report | Course Report | — |
| Audit Trail Viewer (`audit_logs`) | Read-only (Full) | Read-only (Own) | Read-only (Own courses) | No access |

### 5.2 Append-Only Audit History (`audit_logs`)
- **Zero Mutation for Ordinary Users:** No UI or API endpoint allows `UPDATE` or `DELETE` on `audit_logs`.
- **Database Enforcement:** `database.sql` installs `BEFORE UPDATE` and `BEFORE DELETE` triggers (`trg_audit_logs_no_update`, `trg_audit_logs_no_delete`) raising `SQLSTATE '45000'` (`"Audit logs are append-only"`), and documents least-privilege MySQL grant recommendations (`SELECT, INSERT` only on `audit_logs` for the app DB user).
- **Before/After Diff Capture:** Critical academic operations (`PO_UPDATED`, `CO_UPDATED`, `OBE_SETTINGS_UPDATED`, `CO_PO_MAPPED`, `QUESTION_UPDATED`, `PAPER_STATUS_CHANGED`, `MARKS_UPDATED`, `RUBRIC_SCORED`, `REMEDIAL_UPDATED`) record `old_values`, `new_values`, and `changed_fields` in JSON.

---

## 6. Database Backup & Recovery Strategy

To protect institutional academic records against hardware failure, accidental operator error, or schema upgrade issues in local XAMPP/MySQL deployments:

1. **Automated Logical Backup Script (`scripts/backup_db.ps1`):**
   - Uses `mysqldump --single-transaction --routines --triggers --events --hex-blob obe360 > backups/obe360_YYYYMMDD_HHMMSS.sql` (InnoDB consistent point-in-time snapshot without locking reads).
   - Stores backups in a secured `backups/` directory protected by `.htaccess` (`Require all denied` / `Deny from all`) so backup files are never downloadable via HTTP.
   - Retains rolling local backups (e.g., last 14 daily / pre-operation dumps).
2. **Pre-Operation Checkpoints:**
   - Recommend running a backup checkpoint before schema updates, `setup.php` re-initialization (if reset in dev), or large end-semester marks bulk imports.
3. **Transaction & Snapshot Safeguards:**
   - Multi-row mutations (CSV marks import, rubric scoring sync, paper generation, attainment snapshot generation) run inside explicit PDO transactions (`beginTransaction()` / `commit()` / `rollBack()`).
4. **Recovery Procedure (`README.md` & `scripts/restore_db.ps1`):**
   - Stop Apache (prevent concurrent writes) $\rightarrow$ Verify backup checksum/completeness $\rightarrow$ Restore into a verification database or target database via `mysql -u root obe360 < backups/obe360_backup.sql` $\rightarrow$ Run integrity row-count & `audit_logs` trigger verification $\rightarrow$ Restart Apache.

---

## 7. Modular Application Folder Structure

```text
obe360/
├── index.php, login.php, logout.php, setup.php, database.sql
├── README.md, ARCHITECTURE.md, DATABASE_DESIGN.md, FEATURE_TRACKER.md, PROJECT_STATUS.md
├── config/          # config.php, db.php
├── includes/        # auth.php, csrf.php, functions.php, attainment_engine.php, paper_generator.php, notifications.php, header.php, sidebar.php, footer.php
├── api/             # auth_check.php, courses.php, co_po_matrix.php, questions.php, generate_paper.php, swap_question.php, paper_workflow.php, upload_marks.php, rubrics.php, attainment.php, remedial.php, practice.php, notifications.php
├── admin/           # dashboard.php, users.php
├── hod/             # dashboard.php, po_setup.php, attainment_overview.php, coverage_heatmap.php, paper_approvals.php, gap_analysis.php, attainment_simulator.php, accreditation_reports.php
├── exam_cell/       # dashboard.php, generate_paper.php, view_paper.php, approval_status.php, paper_history.php
├── faculty/         # dashboard.php, course_outcomes.php, co_po_matrix.php, question_bank.php, upload_marks.php, attainment.php, evaluation_rubrics.php, remedial_plan.php
├── student/         # dashboard.php, diagnostic.php, practice_generator.php, practice_history.php, remedial_tasks.php, performance_trends.php
├── reports/         # attainment_report.php, co_po_report.php, examination_report.php
├── assets/          # css/{style,dashboard,print}.css, js/{vendor/chart.umd.min.js,app,dashboard,exam,analytics}.js, images/
├── scripts/         # backup_db.ps1, restore_db.ps1
├── backups/         # Protected by .htaccess (Deny from all)
└── sample_data/     # sample_marks.csv, sample_questions.csv
```

---

## 8. Reusable UI Design System Specification

- **Palette:** Deep Navy `#0F172A`, Indigo `#3730A3` / `#4F46E5`, Clean White `#FFFFFF` & Soft Neutral `#F8FAFC`, Restrained Teal/Emerald `#0D9488` / `#059669`, Amber `#D97706`, Rose `#DC2626`.
- **Components:** Collapsible sidebar, sticky topbar with search/notifications/profile menu, breadcrumbs, KPI cards with tabular numerals, data tables with loading/empty states, interactive CO–PO heatmap with popover inspection, accessible modals & confirmation dialogs, toast queue, and print-ready `@media print` layouts.

---

## 9. Phased Implementation Roadmap

1. **Phase 1 — Architecture & Database Design** *(Current — Final Review)*
2. **Phase 2 — DB Schema, Installer, Auth & Seed Data** *(Gated on PHP 8+ & Apache runtime readiness)*
3. **Phase 3 — Design System & Dashboard Shell**
4. **Phase 4 — HOD / Admin Portal**
5. **Phase 5 — Faculty Portal**
6. **Phase 6 — Examination Cell Portal**
7. **Phase 7 — Student Portal**
8. **Phase 8 — Attainment Engine & Analytics**
9. **Phase 9 — Reports, Audit Trail & Backup Scripts**
10. **Phase 10 — Security Testing, Integration & Final Validation**

---

## 10. Environment Requirements & Technical Risks

### 10.1 Required Execution Environment (PHP 8+ & Apache + MySQL 8+)
Current host verification status:
- **MySQL Server 8.0:** Installed at `C:\Program Files\MySQL\MySQL Server 8.0`.
- **PHP 8+ & Apache (XAMPP):** **Not currently present** (`php.exe` not in `PATH`; `C:\xampp` contains only `MercuryMail`).

**Required Installation Specifications before Phase 2 Implementation:**
1. **PHP 8.1+ (8.2+ recommended)** with extensions enabled in `php.ini`:
   - `pdo_mysql`, `mysqli`, `mbstring`, `json`, `fileinfo`, `openssl`, `session`
   - Recommended `php.ini` settings: `upload_max_filesize = 10M`, `post_max_size = 12M`, `session.cookie_httponly = 1`, `session.use_strict_mode = 1`, `display_errors = Off` (log errors to file).
2. **Apache 2.4+ (via XAMPP)** with modules enabled:
   - `mod_rewrite`, `mod_headers`, `AllowOverride All` (to enforce `.htaccess` protection on `config/`, `backups/`, `includes/`, and `scripts/`).
3. **Deployment Path:** Project hosted under `C:\xampp\htdocs\obe360` (or configured Apache VirtualHost pointing to `C:\Users\USER\.gemini\antigravity\scratch\obe360`).
4. **Execution Gate:** Per Phase 1 review policy, **application implementation (Phase 2) will not start until the PHP 8+ and Apache environment is verified working, or an alternative local setup (e.g., standalone PHP 8+ built-in server `php -S` + MySQL 8.0, or XAMPP install) is explicitly approved.**

### 10.2 Technical Risks & Mitigations
- **Environment Gate Delay:** Resolved by verifying XAMPP / PHP 8+ + Apache availability before writing Phase 2 code.
- **Blueprint Solver Deadlocks:** Pre-flight pool sufficiency check reports exact unit/Bloom/type/marks shortfalls before generation.
- **Missing Marks vs. Zero Distortion:** Enforced via nullable `marks_obtained`, `evaluation_status`, and `assessment_student_statuses`.
- **Audit Tampering:** Enforced via DB `BEFORE UPDATE`/`BEFORE DELETE` triggers and append-only application design.
- **Exam Question Leakage:** Enforced via strict `pool_type = 'practice'` query isolation and DTO projection.
