# OBE360 — Database Design & Entity-Relationship Architecture

**Version:** 1.1 (Phase 1 Final Approved Architecture)  
**Database Engine:** MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`)  
**Normalization Target:** Third Normal Form (3NF) with strict referential integrity, composite unique keys, append-only audit triggers, and soft deletion for historical academic preservation.

---

## 1. Entity-Relationship Diagram (Mermaid)

```mermaid
erDiagram
    obe_settings ||--o{ courses : "provides defaults"
    users ||--o{ courses : "faculty_id / created_by"
    users ||--o{ student_courses : "student_id"
    courses ||--o{ student_courses : "course_id"
    courses ||--o{ course_units : "course_id"
    courses ||--o{ course_outcomes : "course_id"
    course_units ||--o{ course_outcomes : "unit_id"
    program_outcomes ||--o{ co_po_matrix : "po_id"
    course_outcomes ||--o{ co_po_matrix : "co_id"

    courses ||--o{ question_bank : "course_id"
    course_units ||--o{ question_bank : "unit_id"
    question_bank ||--o{ question_co_mapping : "question_id"
    course_outcomes ||--o{ question_co_mapping : "co_id"

    courses ||--o{ exam_papers : "course_id"
    exam_papers ||--o{ exam_papers : "parent_paper_id (versioning)"
    exam_papers ||--o{ exam_paper_revisions : "exam_paper_id"
    exam_papers ||--o{ exam_paper_questions : "exam_paper_id"
    question_bank ||--o{ exam_paper_questions : "question_id"
    exam_papers ||--o{ paper_approvals : "exam_paper_id"
    users ||--o{ paper_approvals : "reviewer_id"

    assessment_types ||--o{ assessments : "assessment_type_id"
    courses ||--o{ assessments : "course_id"
    exam_papers |o--o{ assessments : "exam_paper_id"
    assessments ||--o{ assessment_co_mapping : "assessment_id"
    course_outcomes ||--o{ assessment_co_mapping : "co_id"
    assessments ||--o{ assessment_student_statuses : "assessment_id"
    users ||--o{ assessment_student_statuses : "student_id"

    assessments ||--o{ student_question_marks : "assessment_id"
    users ||--o{ student_question_marks : "student_id"
    exam_paper_questions |o--o{ student_question_marks : "exam_paper_question_id"
    question_bank |o--o{ student_question_marks : "question_id"

    exam_paper_questions ||--o{ descriptive_rubrics : "exam_paper_question_id"
    descriptive_rubrics ||--o{ descriptive_rubric_scores : "rubric_id"
    users ||--o{ descriptive_rubric_scores : "student_id"

    courses ||--o{ indirect_attainment : "course_id"
    course_outcomes ||--o{ indirect_attainment : "co_id"
    courses ||--o{ attainment_snapshots : "course_id"
    assessments |o--o{ attainment_snapshots : "assessment_id"

    courses ||--o{ remedial_actions : "course_id"
    course_outcomes ||--o{ remedial_actions : "co_id"
    users ||--o{ remedial_actions : "student_id / assigned_by"

    courses ||--o{ student_practice_attempts : "course_id"
    users ||--o{ student_practice_attempts : "student_id"
    student_practice_attempts ||--o{ student_practice_responses : "attempt_id"
    question_bank ||--o{ student_practice_responses : "question_id"

    users ||--o{ audit_logs : "user_id"
    users ||--o{ notifications : "user_id"
```

---

## 2. Core Entities & Schema Specification

### 2.1 Institutional Configuration, Identity & Enrollment

#### 1. `obe_settings` *(Institutional OBE Policy & Configurable Thresholds)*
Stores global defaults for attainment weights, NBA Level 0–3 cutoffs, and absent-student policies (configurable by HOD/Admin).
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `setting_scope` `VARCHAR(40) NOT NULL UNIQUE DEFAULT 'institutional'`
- `default_student_pass_threshold_pct` `DECIMAL(5,2) NOT NULL DEFAULT 50.00`
- `default_co_target_pct` `DECIMAL(5,2) NOT NULL DEFAULT 60.00`
- `default_direct_weight_pct` `DECIMAL(5,2) NOT NULL DEFAULT 80.00`
- `default_indirect_weight_pct` `DECIMAL(5,2) NOT NULL DEFAULT 20.00`
- `level_3_min_pct` `DECIMAL(5,2) NOT NULL DEFAULT 70.00`
- `level_2_min_pct` `DECIMAL(5,2) NOT NULL DEFAULT 60.00`
- `level_1_min_pct` `DECIMAL(5,2) NOT NULL DEFAULT 50.00`
- `absent_policy` `ENUM('exclude','count_not_attained') NOT NULL DEFAULT 'exclude'`
- `updated_by` `INT UNSIGNED NULL`
- `updated_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`
- **Constraints:** `CHECK (level_1_min_pct < level_2_min_pct AND level_2_min_pct < level_3_min_pct)`

#### 2. `users`
Stores all stakeholders (`hod`, `admin`, `exam_cell`, `faculty`, `student`) with secure password hashing.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `full_name` `VARCHAR(120) NOT NULL`
- `email` `VARCHAR(150) NOT NULL UNIQUE`
- `username` `VARCHAR(60) NOT NULL UNIQUE`
- `password_hash` `VARCHAR(255) NOT NULL` (Bcrypt/Argon2id via `password_hash()`)
- `role` `ENUM('hod','admin','exam_cell','faculty','student') NOT NULL`
- `department` `VARCHAR(100) NOT NULL DEFAULT 'Computer Science & Engineering'`
- `roll_number` `VARCHAR(40) NULL UNIQUE` (Required for `student` role)
- `employee_id` `VARCHAR(40) NULL UNIQUE` (Optional for staff roles)
- `semester` `TINYINT UNSIGNED NULL`
- `is_active` `TINYINT(1) NOT NULL DEFAULT 1`
- `last_login_at` `DATETIME NULL`
- `created_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- `updated_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`
- `deleted_at` `DATETIME NULL`
- **Indexes:** `idx_users_role (role, is_active)`, `idx_users_roll (roll_number)`

#### 3. `courses`
Represents academic courses with per-course configurable OBE weights and NBA Level thresholds (defaulting from `obe_settings`).
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_code` `VARCHAR(20) NOT NULL UNIQUE`
- `course_name` `VARCHAR(150) NOT NULL`
- `department` `VARCHAR(100) NOT NULL`
- `semester` `TINYINT UNSIGNED NOT NULL`
- `credits` `TINYINT UNSIGNED NOT NULL DEFAULT 4`
- `academic_year` `VARCHAR(20) NOT NULL`
- `faculty_id` `INT UNSIGNED NULL FK -> users(id)`
- `co_target_pct` `DECIMAL(5,2) NOT NULL DEFAULT 60.00`
- `student_pass_threshold_pct` `DECIMAL(5,2) NOT NULL DEFAULT 50.00`
- `direct_weight_pct` `DECIMAL(5,2) NOT NULL DEFAULT 80.00`
- `indirect_weight_pct` `DECIMAL(5,2) NOT NULL DEFAULT 20.00`
- `level_3_min_pct` `DECIMAL(5,2) NOT NULL DEFAULT 70.00`
- `level_2_min_pct` `DECIMAL(5,2) NOT NULL DEFAULT 60.00`
- `level_1_min_pct` `DECIMAL(5,2) NOT NULL DEFAULT 50.00`
- `is_active` `TINYINT(1) NOT NULL DEFAULT 1`
- `created_at`, `updated_at`, `deleted_at`
- **Indexes:** `idx_courses_faculty (faculty_id)`, `idx_courses_dept_sem (department, semester)`

#### 4. `course_units`
Stores syllabus unit titles (Units 1–5+) per course.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id) ON DELETE CASCADE`
- `unit_number` `TINYINT UNSIGNED NOT NULL`
- `unit_title` `VARCHAR(180) NOT NULL`
- `description` `TEXT NULL`
- `created_at`, `updated_at`
- **Unique Key:** `uq_course_unit (course_id, unit_number)`

#### 5. `student_courses`
Enrolls students in courses per academic term.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `student_id` `INT UNSIGNED NOT NULL FK -> users(id)`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `academic_year` `VARCHAR(20) NOT NULL`
- `status` `ENUM('enrolled','completed','dropped') NOT NULL DEFAULT 'enrolled'`
- `enrolled_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- **Unique Key:** `uq_student_course_year (student_id, course_id, academic_year)`

---

### 2.2 Outcomes & CO–PO Mapping

#### 6. `program_outcomes`
Institutional PO1–PO12 (and optional PSOs) managed by HOD.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `po_code` `VARCHAR(15) NOT NULL UNIQUE`
- `title` `VARCHAR(150) NOT NULL`
- `description` `TEXT NOT NULL`
- `category` `ENUM('PO','PSO') NOT NULL DEFAULT 'PO'`
- `target_attainment_pct` `DECIMAL(5,2) NOT NULL DEFAULT 60.00`
- `is_active` `TINYINT(1) NOT NULL DEFAULT 1`
- `created_by` `INT UNSIGNED NULL FK -> users(id)`
- `created_at`, `updated_at`

#### 7. `course_outcomes`
Course-specific outcomes (CO1..COn) managed by Faculty.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `unit_id` `INT UNSIGNED NULL FK -> course_units(id)`
- `co_code` `VARCHAR(15) NOT NULL`
- `description` `TEXT NOT NULL`
- `bloom_level` `ENUM('L1','L2','L3','L4','L5','L6') NOT NULL DEFAULT 'L2'`
- `target_attainment_pct` `DECIMAL(5,2) NOT NULL DEFAULT 60.00`
- `is_active` `TINYINT(1) NOT NULL DEFAULT 1`
- `created_at`, `updated_at`, `deleted_at`
- **Unique Key:** `uq_course_co (course_id, co_code)`

#### 8. `co_po_matrix`
Correlation levels (`0 = None`, `1 = Low`, `2 = Medium`, `3 = High`).
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `co_id` `INT UNSIGNED NOT NULL FK -> course_outcomes(id) ON DELETE CASCADE`
- `po_id` `INT UNSIGNED NOT NULL FK -> program_outcomes(id) ON DELETE CASCADE`
- `correlation_level` `TINYINT UNSIGNED NOT NULL DEFAULT 0` (`CHECK (correlation_level BETWEEN 0 AND 3)`)
- `rationale` `VARCHAR(255) NULL`
- `updated_by` `INT UNSIGNED NULL FK -> users(id)`
- `created_at`, `updated_at`
- **Unique Key:** `uq_co_po (co_id, po_id)`

---

### 2.3 Question Bank & CO Mapping

#### 9. `question_bank`
Unified repository strictly partitioned by `pool_type` (`exam` vs `practice`).
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `unit_id` `INT UNSIGNED NOT NULL FK -> course_units(id)`
- `primary_co_id` `INT UNSIGNED NOT NULL FK -> course_outcomes(id)`
- `question_type` `ENUM('mcq','descriptive') NOT NULL`
- `pool_type` `ENUM('exam','practice') NOT NULL DEFAULT 'practice'`
- `bloom_level` `ENUM('L1','L2','L3','L4','L5','L6') NOT NULL`
- `difficulty` `ENUM('easy','medium','hard') NOT NULL DEFAULT 'medium'`
- `marks` `DECIMAL(5,2) NOT NULL`
- `question_text` `TEXT NOT NULL`
- `option_a`, `option_b`, `option_c`, `option_d` `VARCHAR(500) NULL`
- `correct_option` `ENUM('A','B','C','D') NULL`
- `explanation` `TEXT NULL` (Shown after practice MCQ submission)
- `descriptive_hints` `TEXT NULL` (Step-by-step hints for practice descriptive questions)
- `answer_key` `TEXT NULL` (Restricted faculty/exam reference; never exposed to students)
- `content_hash` `CHAR(64) NOT NULL` (SHA-256 normalized text hash for duplicate detection)
- `created_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `is_active` `TINYINT(1) NOT NULL DEFAULT 1`
- `created_at`, `updated_at`, `deleted_at`
- **Indexes:** `idx_qb_filter (course_id, pool_type, unit_id, question_type, bloom_level, difficulty, is_active)`, `idx_qb_hash (course_id, content_hash)`

#### 10. `question_co_mapping`
Supports single (100%) or multi-CO weighted attribution per question.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `question_id` `INT UNSIGNED NOT NULL FK -> question_bank(id) ON DELETE CASCADE`
- `co_id` `INT UNSIGNED NOT NULL FK -> course_outcomes(id)`
- `weight_pct` `DECIMAL(5,2) NOT NULL DEFAULT 100.00`
- **Unique Key:** `uq_q_co (question_id, co_id)`

---

### 2.4 Examination Blueprint, Paper Versioning & Approval Workflow

#### 11. `exam_papers`
Stores generated examination papers with explicit revision lineage (`root_paper_id`, `parent_paper_id`, `version_number`) so approved revisions are never overwritten.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `root_paper_id` `INT UNSIGNED NULL FK -> exam_papers(id)` (Points to v1 of the paper series; NULL on v1 or self-aligned)
- `parent_paper_id` `INT UNSIGNED NULL FK -> exam_papers(id)` (Prior version from which this version was branched)
- `paper_code` `VARCHAR(50) NOT NULL UNIQUE` (e.g., `EX-CS301-2026-001-V1`)
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `title` `VARCHAR(180) NOT NULL`
- `exam_date` `DATE NOT NULL`
- `duration_minutes` `SMALLINT UNSIGNED NOT NULL DEFAULT 180`
- `total_marks` `DECIMAL(6,2) NOT NULL`
- `part_a_count` `TINYINT UNSIGNED NOT NULL DEFAULT 10`
- `part_b_count` `TINYINT UNSIGNED NOT NULL DEFAULT 5`
- `blueprint_config` `JSON NOT NULL`
- `instructions` `TEXT NULL`
- `status` `ENUM('draft','submitted','approved','rejected','locked','published','superseded') NOT NULL DEFAULT 'draft'`
- `version_number` `SMALLINT UNSIGNED NOT NULL DEFAULT 1`
- `is_latest_version` `TINYINT(1) NOT NULL DEFAULT 1`
- `revision_reason` `TEXT NULL` (Mandatory when creating a new revision or resubmitting after rejection)
- `created_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `approved_by` `INT UNSIGNED NULL FK -> users(id)`
- `approved_at` `DATETIME NULL`
- `locked_by` `INT UNSIGNED NULL FK -> users(id)`
- `locked_at` `DATETIME NULL`
- `published_at` `DATETIME NULL`
- `created_at`, `updated_at`
- **Indexes:** `idx_ep_course_status (course_id, status, is_latest_version)`, `idx_ep_root_ver (root_paper_id, version_number)`

#### 12. `exam_paper_revisions` *(Immutable Revision Snapshot Archive)*
Captures an immutable frozen snapshot whenever a paper version is submitted, approved, locked, or superseded so historical approved revisions can always be inspected verbatim.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `exam_paper_id` `INT UNSIGNED NOT NULL FK -> exam_papers(id)`
- `version_number` `SMALLINT UNSIGNED NOT NULL`
- `snapshot_event` `ENUM('submitted','approved','rejected','locked','published','superseded') NOT NULL`
- `reason` `TEXT NULL`
- `paper_metadata_json` `JSON NOT NULL`
- `questions_snapshot_json` `JSON NOT NULL` (Question IDs, text, marks, CO, Bloom, unit at snapshot time)
- `created_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- **Indexes:** `idx_epr_paper (exam_paper_id, version_number)`

#### 13. `exam_paper_questions`
Maps selected questions into Part-A / Part-B slots on an exam paper version.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `exam_paper_id` `INT UNSIGNED NOT NULL FK -> exam_papers(id) ON DELETE CASCADE`
- `question_id` `INT UNSIGNED NOT NULL FK -> question_bank(id)`
- `section_name` `ENUM('Part A','Part B') NOT NULL`
- `question_number` `VARCHAR(15) NOT NULL`
- `display_order` `SMALLINT UNSIGNED NOT NULL`
- `allocated_marks` `DECIMAL(5,2) NOT NULL`
- `created_at`, `updated_at`
- **Unique Keys:** `uq_ep_question (exam_paper_id, question_id)`, `uq_ep_qnum (exam_paper_id, question_number)`

#### 14. `paper_approvals`
Immutable workflow history of every submission, approval, rejection, correction request, resubmission, lock, and publish event.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `exam_paper_id` `INT UNSIGNED NOT NULL FK -> exam_papers(id)`
- `version_number` `SMALLINT UNSIGNED NOT NULL`
- `reviewer_id` `INT UNSIGNED NOT NULL FK -> users(id)`
- `from_status` `VARCHAR(30) NOT NULL`
- `to_status` `VARCHAR(30) NOT NULL`
- `action` `ENUM('submitted','resubmitted','approved','rejected','correction_requested','revision_created','locked','published') NOT NULL`
- `reason_code` `VARCHAR(60) NULL`
- `comments` `TEXT NOT NULL` (Mandatory for rejections, correction requests, resubmissions, and new revisions)
- `created_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- **Indexes:** `idx_pa_paper_time (exam_paper_id, created_at)`

---

### 2.5 Assessments, Student Evaluation Statuses, Marks, Rubrics & Attainment

#### 15. `assessment_types`
Lookup separating direct assessments from indirect surveys.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `code` `VARCHAR(30) NOT NULL UNIQUE`
- `name` `VARCHAR(100) NOT NULL`
- `category` `ENUM('direct','indirect') NOT NULL DEFAULT 'direct'`
- `default_weight_pct` `DECIMAL(5,2) NOT NULL DEFAULT 100.00`

#### 16. `assessments`
Concrete assessment events for a course, optionally linked to a published `exam_papers` record.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `assessment_type_id` `INT UNSIGNED NOT NULL FK -> assessment_types(id)`
- `exam_paper_id` `INT UNSIGNED NULL FK -> exam_papers(id)`
- `title` `VARCHAR(150) NOT NULL`
- `assessment_date` `DATE NOT NULL`
- `max_marks` `DECIMAL(6,2) NOT NULL`
- `weight_in_direct_pct` `DECIMAL(5,2) NOT NULL DEFAULT 100.00`
- `is_published` `TINYINT(1) NOT NULL DEFAULT 1`
- `created_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at`, `updated_at`, `deleted_at`

#### 17. `assessment_co_mapping`
Maps non-paper assessments (e.g., assignments/labs) directly to COs.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `assessment_id` `INT UNSIGNED NOT NULL FK -> assessments(id) ON DELETE CASCADE`
- `co_id` `INT UNSIGNED NOT NULL FK -> course_outcomes(id)`
- `max_marks_for_co` `DECIMAL(6,2) NOT NULL`
- **Unique Key:** `uq_assess_co (assessment_id, co_id)`

#### 18. `assessment_student_statuses` *(Explicit Attendance & Evaluation State)*
Explicitly tracks each enrolled student's participation status per assessment so missing marks are **never** silently treated as `0`.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `assessment_id` `INT UNSIGNED NOT NULL FK -> assessments(id) ON DELETE CASCADE`
- `student_id` `INT UNSIGNED NOT NULL FK -> users(id)`
- `attendance_status` `ENUM('present','absent','exempted','unevaluated') NOT NULL DEFAULT 'unevaluated'`
- `status_reason` `VARCHAR(255) NULL` (e.g., Medical exemption, Credit transfer)
- `updated_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at`, `updated_at`
- **Unique Key:** `uq_assess_student_status (assessment_id, student_id)`

#### 19. `student_question_marks`
Stores granular question-level evaluation. `marks_obtained` is **NULLABLE** and allowed to be numeric **only** when `evaluation_status = 'evaluated'`.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `assessment_id` `INT UNSIGNED NOT NULL FK -> assessments(id) ON DELETE CASCADE`
- `student_id` `INT UNSIGNED NOT NULL FK -> users(id)`
- `exam_paper_question_id` `INT UNSIGNED NULL FK -> exam_paper_questions(id)`
- `question_id` `INT UNSIGNED NULL FK -> question_bank(id)`
- `question_number` `VARCHAR(15) NOT NULL`
- `max_marks` `DECIMAL(5,2) NOT NULL`
- `marks_obtained` `DECIMAL(5,2) NULL` (`NULL` when `absent`, `exempted`, or `unevaluated`)
- `evaluation_status` `ENUM('evaluated','absent','exempted','unevaluated') NOT NULL DEFAULT 'unevaluated'`
- `evaluation_source` `ENUM('csv','rubric','manual') NOT NULL DEFAULT 'csv'`
- `entered_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at`, `updated_at`
- **Unique Key:** `uq_sqm_student_q (assessment_id, student_id, question_number)`
- **Constraints:** `CHECK ((evaluation_status = 'evaluated' AND marks_obtained IS NOT NULL AND marks_obtained >= 0 AND marks_obtained <= max_marks) OR (evaluation_status <> 'evaluated' AND marks_obtained IS NULL))`

#### 20. `descriptive_rubrics`
Faculty-defined criterion breakdown for descriptive questions on an exam paper.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `exam_paper_question_id` `INT UNSIGNED NOT NULL FK -> exam_paper_questions(id) ON DELETE CASCADE`
- `criterion_name` `VARCHAR(120) NOT NULL`
- `max_marks` `DECIMAL(5,2) NOT NULL`
- `display_order` `TINYINT UNSIGNED NOT NULL DEFAULT 1`
- `created_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at`, `updated_at`

#### 21. `descriptive_rubric_scores`
Stores criterion-level marks awarded to a student; sums atomically sync to `student_question_marks` (`evaluation_status = 'evaluated'`, `evaluation_source = 'rubric'`).
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `assessment_id` `INT UNSIGNED NOT NULL FK -> assessments(id) ON DELETE CASCADE`
- `rubric_id` `INT UNSIGNED NOT NULL FK -> descriptive_rubrics(id) ON DELETE CASCADE`
- `student_id` `INT UNSIGNED NOT NULL FK -> users(id)`
- `marks_awarded` `DECIMAL(5,2) NOT NULL`
- `feedback` `TEXT NULL`
- `evaluated_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at`, `updated_at`
- **Unique Key:** `uq_rubric_student (assessment_id, rubric_id, student_id)`

#### 22. `indirect_attainment`
Stores course exit survey / stakeholder feedback attainment per CO.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `co_id` `INT UNSIGNED NOT NULL FK -> course_outcomes(id)`
- `academic_year` `VARCHAR(20) NOT NULL`
- `survey_responses_count` `INT UNSIGNED NOT NULL DEFAULT 0`
- `indirect_attainment_pct` `DECIMAL(5,2) NOT NULL`
- `remarks` `VARCHAR(255) NULL`
- `recorded_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `created_at`, `updated_at`
- **Unique Key:** `uq_indirect_co_year (course_id, co_id, academic_year)`

#### 23. `attainment_snapshots`
Persists historical CO and PO attainment snapshots including normalized weights and student status breakdown counts.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `assessment_id` `INT UNSIGNED NULL FK -> assessments(id)`
- `snapshot_type` `ENUM('assessment','course_overall','po_overall') NOT NULL`
- `outcome_type` `ENUM('CO','PO') NOT NULL`
- `outcome_id` `INT UNSIGNED NOT NULL`
- `direct_pct` `DECIMAL(5,2) NULL`
- `indirect_pct` `DECIMAL(5,2) NULL`
- `effective_direct_weight_pct` `DECIMAL(5,2) NOT NULL`
- `effective_indirect_weight_pct` `DECIMAL(5,2) NOT NULL`
- `final_pct` `DECIMAL(5,2) NOT NULL`
- `target_pct` `DECIMAL(5,2) NOT NULL`
- `attainment_level` `TINYINT UNSIGNED NOT NULL` (`0` to `3`)
- `students_present_evaluated` `INT UNSIGNED NOT NULL DEFAULT 0`
- `students_attained` `INT UNSIGNED NOT NULL DEFAULT 0`
- `students_absent` `INT UNSIGNED NOT NULL DEFAULT 0`
- `students_exempted` `INT UNSIGNED NOT NULL DEFAULT 0`
- `students_unevaluated` `INT UNSIGNED NOT NULL DEFAULT 0`
- `calculated_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `calculated_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- **Indexes:** `idx_snap_course_type (course_id, snapshot_type, outcome_type, calculated_at)`

---

### 2.6 Remedial Learning, Student Practice, Notifications & Append-Only Audit Trail

#### 24. `remedial_actions`
Tracks faculty-assigned remedial tasks for students underperforming in specific COs.
- `id` `INT UNSIGNED PK AUTO_INCREMENT`
- `course_id` `INT UNSIGNED NOT NULL FK -> courses(id)`
- `co_id` `INT UNSIGNED NOT NULL FK -> course_outcomes(id)`
- `student_id` `INT UNSIGNED NOT NULL FK -> users(id)`
- `assigned_by` `INT UNSIGNED NOT NULL FK -> users(id)`
- `title` `VARCHAR(180) NOT NULL`
- `description` `TEXT NOT NULL`
- `resource_title` `VARCHAR(180) NULL`
- `resource_url` `VARCHAR(500) NULL`
- `baseline_co_pct` `DECIMAL(5,2) NULL`
- `post_remedial_co_pct` `DECIMAL(5,2) NULL`
- `deadline` `DATE NOT NULL`
- `status` `ENUM('assigned','in_progress','submitted','completed','overdue') NOT NULL DEFAULT 'assigned'`
- `student_notes` `TEXT NULL`
- `completed_at` `DATETIME NULL`
- `created_at`, `updated_at`
- **Indexes:** `idx_rem_student (student_id, status)`, `idx_rem_course_co (course_id, co_id)`

#### 25. `student_practice_attempts` & 26. `student_practice_responses`
Records self-practice sessions strictly from `pool_type = 'practice'`.
- `student_practice_attempts`: `id`, `student_id`, `course_id`, `unit_id`, `difficulty_filter`, `question_type_filter`, `total_questions`, `mcq_count`, `mcq_correct`, `total_marks`, `scored_marks`, `score_pct`, `status`, `started_at`, `completed_at`.
- `student_practice_responses`: `id`, `attempt_id` FK, `question_id` FK, `selected_option`, `descriptive_response`, `is_correct`, `marks_awarded`, `answered_at`. (`uq_attempt_q (attempt_id, question_id)`)

#### 27. `audit_logs` *(Append-Only Security & Academic Compliance Trail)*
Protected at both **database trigger level** (`BEFORE UPDATE` and `BEFORE DELETE` triggers raise `SQLSTATE '45000'`) and **application/DB privilege level** (runtime DB user granted `SELECT, INSERT` only — no `UPDATE`/`DELETE`).
- `id` `BIGINT UNSIGNED PK AUTO_INCREMENT`
- `user_id` `INT UNSIGNED NULL FK -> users(id)`
- `user_role` `VARCHAR(30) NULL`
- `action` `VARCHAR(80) NOT NULL`
- `entity_type` `VARCHAR(60) NOT NULL`
- `entity_id` `INT UNSIGNED NULL`
- `old_values` `JSON NULL` (Captured before critical updates)
- `new_values` `JSON NULL` (Captured after critical creates/updates)
- `changed_fields` `JSON NULL` (List of modified column names)
- `ip_address` `VARCHAR(45) NULL`
- `user_agent` `VARCHAR(255) NULL`
- `created_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- **Indexes:** `idx_audit_action_time (action, created_at)`, `idx_audit_entity (entity_type, entity_id)`, `idx_audit_user (user_id, created_at)`

#### 28. `notifications`
In-app role and user alerts.
- `id` `BIGINT UNSIGNED PK AUTO_INCREMENT`
- `user_id` `INT UNSIGNED NOT NULL FK -> users(id) ON DELETE CASCADE`
- `title` `VARCHAR(150) NOT NULL`
- `message` `TEXT NOT NULL`
- `category` `ENUM('info','warning','success','action_required') NOT NULL DEFAULT 'info'`
- `link_url` `VARCHAR(255) NULL`
- `is_read` `TINYINT(1) NOT NULL DEFAULT 0`
- `created_at` `TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- **Indexes:** `idx_notif_user_read (user_id, is_read, created_at)`

---

## 3. Calculation Dependencies & Data Lineage

```text
obe_settings (global defaults) ──► courses (per-course weights, pass threshold, L1/L2/L3 cutoffs)
                                        │
question_bank (pool_type='exam') ───────┼──► exam_papers (versioned) + exam_paper_revisions (frozen)
                                        │           │
                                        │           ▼ (when status='published')
                                        └──► assessments ──► assessment_student_statuses (present/absent/exempted/unevaluated)
                                                    │
descriptive_rubrics + rubric_scores (sync) ─────────┼──► student_question_marks (NULL marks unless 'evaluated')
CSV Marks Upload (fgetcsv transaction) ─────────────┘
                                                    │
        ┌───────────────────────────────────────────┘
        ▼
[1] Student-Level Attribution (only 'evaluated' questions; 'unevaluated'/'exempted' never become 0)
        │
        ├──► [2] Individual Student CO / Unit / Bloom % ──► Student Diagnostics & Remedial Detection
        │
        └──► [3] Class Direct CO Attainment % (among eligible evaluated cohort)
                    │
                    ├── (+ indirect_attainment with dynamic weight normalization: 100% Direct if Indirect missing)
                    │
                    ├──► Final CO Attainment % & Configurable NBA Level (0–3)
                    │
                    └──► [4] co_po_matrix Weights (excluding correlation = 0)
                                │
                                ▼
                         Weighted PO Attainment % ──► attainment_snapshots & Accreditation Reports
```
