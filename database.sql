-- ============================================================================
-- OBE360 — Outcome-Based Education & Academic Intelligence Platform
-- MySQL 8.0+ Relational Schema (3NF, InnoDB, utf8mb4_unicode_ci)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+05:30';
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. users
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `username` VARCHAR(60) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('hod','admin','exam_cell','faculty','student') NOT NULL,
    `department` VARCHAR(100) NOT NULL DEFAULT 'Computer Science & Engineering',
    `roll_number` VARCHAR(40) NULL,
    `employee_id` VARCHAR(40) NULL,
    `semester` TINYINT UNSIGNED NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_roll_number` (`roll_number`),
    UNIQUE KEY `uq_users_employee_id` (`employee_id`),
    KEY `idx_users_role_active` (`role`, `is_active`),
    KEY `idx_users_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. obe_settings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `obe_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_scope` VARCHAR(40) NOT NULL DEFAULT 'institutional',
    `default_student_pass_threshold_pct` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `default_co_target_pct` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    `default_direct_weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 80.00,
    `default_indirect_weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 20.00,
    `level_3_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 70.00,
    `level_2_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    `level_1_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `absent_policy` ENUM('exclude','count_not_attained') NOT NULL DEFAULT 'exclude',
    `updated_by` INT UNSIGNED NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_obe_setting_scope` (`setting_scope`),
    KEY `idx_obe_updated_by` (`updated_by`),
    CONSTRAINT `fk_obe_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_obe_levels` CHECK (`level_1_min_pct` < `level_2_min_pct` AND `level_2_min_pct` < `level_3_min_pct`),
    CONSTRAINT `chk_obe_weights` CHECK (`default_direct_weight_pct` >= 0 AND `default_indirect_weight_pct` >= 0 AND (`default_direct_weight_pct` + `default_indirect_weight_pct`) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. courses
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `courses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_code` VARCHAR(20) NOT NULL,
    `course_name` VARCHAR(150) NOT NULL,
    `department` VARCHAR(100) NOT NULL,
    `semester` TINYINT UNSIGNED NOT NULL,
    `credits` TINYINT UNSIGNED NOT NULL DEFAULT 4,
    `academic_year` VARCHAR(20) NOT NULL,
    `faculty_id` INT UNSIGNED NULL,
    `co_target_pct` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    `student_pass_threshold_pct` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `direct_weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 80.00,
    `indirect_weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 20.00,
    `level_3_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 70.00,
    `level_2_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    `level_1_min_pct` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_courses_code` (`course_code`),
    KEY `idx_courses_faculty` (`faculty_id`),
    KEY `idx_courses_dept_sem` (`department`, `semester`),
    CONSTRAINT `fk_courses_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_courses_levels` CHECK (`level_1_min_pct` < `level_2_min_pct` AND `level_2_min_pct` < `level_3_min_pct`),
    CONSTRAINT `chk_courses_weights` CHECK (`direct_weight_pct` >= 0 AND `indirect_weight_pct` >= 0 AND (`direct_weight_pct` + `indirect_weight_pct`) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. course_units
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `course_units` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `unit_number` TINYINT UNSIGNED NOT NULL,
    `unit_title` VARCHAR(180) NOT NULL,
    `description` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_course_unit` (`course_id`, `unit_number`),
    CONSTRAINT `fk_course_units_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. student_courses
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_courses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `academic_year` VARCHAR(20) NOT NULL,
    `status` ENUM('enrolled','completed','dropped') NOT NULL DEFAULT 'enrolled',
    `enrolled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_student_course_year` (`student_id`, `course_id`, `academic_year`),
    KEY `idx_sc_course` (`course_id`),
    CONSTRAINT `fk_sc_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_sc_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. program_outcomes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `program_outcomes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `po_code` VARCHAR(15) NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `description` TEXT NOT NULL,
    `category` ENUM('PO','PSO') NOT NULL DEFAULT 'PO',
    `target_attainment_pct` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_po_code` (`po_code`),
    KEY `idx_po_active` (`is_active`),
    CONSTRAINT `fk_po_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. course_outcomes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `course_outcomes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `unit_id` INT UNSIGNED NULL,
    `co_code` VARCHAR(15) NOT NULL,
    `description` TEXT NOT NULL,
    `bloom_level` ENUM('L1','L2','L3','L4','L5','L6') NOT NULL DEFAULT 'L2',
    `target_attainment_pct` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_course_co` (`course_id`, `co_code`),
    KEY `idx_co_unit` (`unit_id`),
    CONSTRAINT `fk_co_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_co_unit` FOREIGN KEY (`unit_id`) REFERENCES `course_units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. co_po_matrix
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `co_po_matrix` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `co_id` INT UNSIGNED NOT NULL,
    `po_id` INT UNSIGNED NOT NULL,
    `correlation_level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `rationale` VARCHAR(255) NULL,
    `updated_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_co_po` (`co_id`, `po_id`),
    KEY `idx_copo_po` (`po_id`),
    CONSTRAINT `fk_copo_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_copo_po` FOREIGN KEY (`po_id`) REFERENCES `program_outcomes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_copo_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_copo_level` CHECK (`correlation_level` BETWEEN 0 AND 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. question_bank
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `question_bank` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `unit_id` INT UNSIGNED NOT NULL,
    `primary_co_id` INT UNSIGNED NOT NULL,
    `question_type` ENUM('mcq','descriptive') NOT NULL,
    `pool_type` ENUM('exam','practice') NOT NULL DEFAULT 'practice',
    `bloom_level` ENUM('L1','L2','L3','L4','L5','L6') NOT NULL,
    `difficulty` ENUM('easy','medium','hard') NOT NULL DEFAULT 'medium',
    `marks` DECIMAL(5,2) NOT NULL,
    `question_text` TEXT NOT NULL,
    `option_a` VARCHAR(500) NULL,
    `option_b` VARCHAR(500) NULL,
    `option_c` VARCHAR(500) NULL,
    `option_d` VARCHAR(500) NULL,
    `correct_option` ENUM('A','B','C','D') NULL,
    `explanation` TEXT NULL,
    `descriptive_hints` TEXT NULL,
    `answer_key` TEXT NULL,
    `content_hash` CHAR(64) NOT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_qb_filter` (`course_id`, `pool_type`, `unit_id`, `question_type`, `bloom_level`, `difficulty`, `is_active`),
    KEY `idx_qb_hash` (`course_id`, `content_hash`),
    KEY `idx_qb_primary_co` (`primary_co_id`),
    CONSTRAINT `fk_qb_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_qb_unit` FOREIGN KEY (`unit_id`) REFERENCES `course_units` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_qb_co` FOREIGN KEY (`primary_co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_qb_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_qb_marks` CHECK (`marks` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. question_co_mapping
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `question_co_mapping` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `question_id` INT UNSIGNED NOT NULL,
    `co_id` INT UNSIGNED NOT NULL,
    `weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_q_co` (`question_id`, `co_id`),
    KEY `idx_qcm_co` (`co_id`),
    CONSTRAINT `fk_qcm_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_qcm_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_qcm_weight` CHECK (`weight_pct` > 0 AND `weight_pct` <= 100.00)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. exam_papers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `exam_papers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `root_paper_id` INT UNSIGNED NULL,
    `parent_paper_id` INT UNSIGNED NULL,
    `paper_code` VARCHAR(50) NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `exam_date` DATE NOT NULL,
    `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 180,
    `total_marks` DECIMAL(6,2) NOT NULL,
    `part_a_count` TINYINT UNSIGNED NOT NULL DEFAULT 10,
    `part_b_count` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `blueprint_config` JSON NOT NULL,
    `instructions` TEXT NULL,
    `status` ENUM('draft','submitted','approved','rejected','locked','published','superseded') NOT NULL DEFAULT 'draft',
    `version_number` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `is_latest_version` TINYINT(1) NOT NULL DEFAULT 1,
    `revision_reason` TEXT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `approved_by` INT UNSIGNED NULL,
    `approved_at` DATETIME NULL,
    `locked_by` INT UNSIGNED NULL,
    `locked_at` DATETIME NULL,
    `published_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ep_paper_code` (`paper_code`),
    KEY `idx_ep_course_status` (`course_id`, `status`, `is_latest_version`),
    KEY `idx_ep_root_ver` (`root_paper_id`, `version_number`),
    CONSTRAINT `fk_ep_root` FOREIGN KEY (`root_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ep_parent` FOREIGN KEY (`parent_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ep_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ep_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ep_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ep_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. exam_paper_revisions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `exam_paper_revisions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `exam_paper_id` INT UNSIGNED NOT NULL,
    `version_number` SMALLINT UNSIGNED NOT NULL,
    `snapshot_event` ENUM('submitted','approved','rejected','locked','published','superseded') NOT NULL,
    `reason` TEXT NULL,
    `paper_metadata_json` JSON NOT NULL,
    `questions_snapshot_json` JSON NOT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_epr_paper` (`exam_paper_id`, `version_number`),
    CONSTRAINT `fk_epr_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_epr_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. exam_paper_questions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `exam_paper_questions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `exam_paper_id` INT UNSIGNED NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `section_name` ENUM('Part A','Part B') NOT NULL,
    `question_number` VARCHAR(15) NOT NULL,
    `display_order` SMALLINT UNSIGNED NOT NULL,
    `allocated_marks` DECIMAL(5,2) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ep_question` (`exam_paper_id`, `question_id`),
    UNIQUE KEY `uq_ep_qnum` (`exam_paper_id`, `question_number`),
    KEY `idx_epq_question` (`question_id`),
    CONSTRAINT `fk_epq_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_epq_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. paper_approvals
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `paper_approvals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `exam_paper_id` INT UNSIGNED NOT NULL,
    `version_number` SMALLINT UNSIGNED NOT NULL,
    `reviewer_id` INT UNSIGNED NOT NULL,
    `from_status` VARCHAR(30) NOT NULL,
    `to_status` VARCHAR(30) NOT NULL,
    `action` ENUM('submitted','resubmitted','approved','rejected','correction_requested','revision_created','locked','published') NOT NULL,
    `reason_code` VARCHAR(60) NULL,
    `comments` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pa_paper_time` (`exam_paper_id`, `created_at`),
    CONSTRAINT `fk_pa_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_pa_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_pa_reason_required` CHECK (`action` NOT IN ('rejected','correction_requested','resubmitted','revision_created') OR CHAR_LENGTH(TRIM(`comments`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. assessment_types
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assessment_types` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `category` ENUM('direct','indirect') NOT NULL DEFAULT 'direct',
    `default_weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_at_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. assessments
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assessments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `assessment_type_id` INT UNSIGNED NOT NULL,
    `exam_paper_id` INT UNSIGNED NULL,
    `title` VARCHAR(150) NOT NULL,
    `assessment_date` DATE NOT NULL,
    `max_marks` DECIMAL(6,2) NOT NULL,
    `weight_in_direct_pct` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    `is_published` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_assess_course` (`course_id`, `is_published`),
    KEY `idx_assess_paper` (`exam_paper_id`),
    CONSTRAINT `fk_assess_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_assess_type` FOREIGN KEY (`assessment_type_id`) REFERENCES `assessment_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_assess_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_assess_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. assessment_co_mapping
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assessment_co_mapping` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `assessment_id` INT UNSIGNED NOT NULL,
    `co_id` INT UNSIGNED NOT NULL,
    `max_marks_for_co` DECIMAL(6,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_assess_co` (`assessment_id`, `co_id`),
    CONSTRAINT `fk_acm_assess` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_acm_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. assessment_student_statuses
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assessment_student_statuses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `assessment_id` INT UNSIGNED NOT NULL,
    `student_id` INT UNSIGNED NOT NULL,
    `attendance_status` ENUM('present','absent','exempted','unevaluated') NOT NULL DEFAULT 'unevaluated',
    `status_reason` VARCHAR(255) NULL,
    `updated_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_assess_student_status` (`assessment_id`, `student_id`),
    KEY `idx_ass_student` (`student_id`),
    CONSTRAINT `fk_ass_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ass_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ass_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. student_question_marks
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_question_marks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `assessment_id` INT UNSIGNED NOT NULL,
    `student_id` INT UNSIGNED NOT NULL,
    `exam_paper_question_id` INT UNSIGNED NULL,
    `question_id` INT UNSIGNED NULL,
    `question_number` VARCHAR(15) NOT NULL,
    `max_marks` DECIMAL(5,2) NOT NULL,
    `marks_obtained` DECIMAL(5,2) NULL,
    `evaluation_status` ENUM('evaluated','absent','exempted','unevaluated') NOT NULL DEFAULT 'unevaluated',
    `evaluation_source` ENUM('csv','rubric','manual') NOT NULL DEFAULT 'csv',
    `entered_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sqm_student_q` (`assessment_id`, `student_id`, `question_number`),
    KEY `idx_sqm_student` (`student_id`, `assessment_id`),
    KEY `idx_sqm_epq` (`exam_paper_question_id`),
    CONSTRAINT `fk_sqm_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sqm_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_sqm_epq` FOREIGN KEY (`exam_paper_question_id`) REFERENCES `exam_paper_questions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_sqm_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_sqm_entered_by` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_sqm_marks_status` CHECK (
        (`evaluation_status` = 'evaluated' AND `marks_obtained` IS NOT NULL AND `marks_obtained` >= 0 AND `marks_obtained` <= `max_marks`)
        OR
        (`evaluation_status` <> 'evaluated' AND `marks_obtained` IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. descriptive_rubrics
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `descriptive_rubrics` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `exam_paper_question_id` INT UNSIGNED NOT NULL,
    `criterion_name` VARCHAR(120) NOT NULL,
    `max_marks` DECIMAL(5,2) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_dr_epq` (`exam_paper_question_id`, `display_order`),
    CONSTRAINT `fk_dr_epq` FOREIGN KEY (`exam_paper_question_id`) REFERENCES `exam_paper_questions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_dr_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_dr_max_marks` CHECK (`max_marks` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 21. descriptive_rubric_scores
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `descriptive_rubric_scores` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `assessment_id` INT UNSIGNED NOT NULL,
    `rubric_id` INT UNSIGNED NOT NULL,
    `student_id` INT UNSIGNED NOT NULL,
    `marks_awarded` DECIMAL(5,2) NOT NULL,
    `feedback` TEXT NULL,
    `evaluated_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rubric_student` (`assessment_id`, `rubric_id`, `student_id`),
    KEY `idx_drs_student` (`student_id`),
    CONSTRAINT `fk_drs_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_drs_rubric` FOREIGN KEY (`rubric_id`) REFERENCES `descriptive_rubrics` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_drs_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_drs_evaluated_by` FOREIGN KEY (`evaluated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_drs_marks` CHECK (`marks_awarded` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. indirect_attainment
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `indirect_attainment` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `co_id` INT UNSIGNED NOT NULL,
    `academic_year` VARCHAR(20) NOT NULL,
    `survey_responses_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `indirect_attainment_pct` DECIMAL(5,2) NOT NULL,
    `remarks` VARCHAR(255) NULL,
    `recorded_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_indirect_co_year` (`course_id`, `co_id`, `academic_year`),
    CONSTRAINT `fk_ind_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ind_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ind_recorded_by` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_ind_pct` CHECK (`indirect_attainment_pct` BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 23. attainment_snapshots
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attainment_snapshots` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `assessment_id` INT UNSIGNED NULL,
    `snapshot_type` ENUM('assessment','course_overall','po_overall') NOT NULL,
    `outcome_type` ENUM('CO','PO') NOT NULL,
    `outcome_id` INT UNSIGNED NOT NULL,
    `direct_pct` DECIMAL(5,2) NULL,
    `indirect_pct` DECIMAL(5,2) NULL,
    `effective_direct_weight_pct` DECIMAL(5,2) NOT NULL,
    `effective_indirect_weight_pct` DECIMAL(5,2) NOT NULL,
    `final_pct` DECIMAL(5,2) NOT NULL,
    `target_pct` DECIMAL(5,2) NOT NULL,
    `attainment_level` TINYINT UNSIGNED NOT NULL,
    `students_present_evaluated` INT UNSIGNED NOT NULL DEFAULT 0,
    `students_attained` INT UNSIGNED NOT NULL DEFAULT 0,
    `students_absent` INT UNSIGNED NOT NULL DEFAULT 0,
    `students_exempted` INT UNSIGNED NOT NULL DEFAULT 0,
    `students_unevaluated` INT UNSIGNED NOT NULL DEFAULT 0,
    `calculated_by` INT UNSIGNED NOT NULL,
    `calculated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_snap_course_type` (`course_id`, `snapshot_type`, `outcome_type`, `calculated_at`),
    KEY `idx_snap_assessment` (`assessment_id`),
    CONSTRAINT `fk_snap_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_snap_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_snap_calc_by` FOREIGN KEY (`calculated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_snap_level` CHECK (`attainment_level` BETWEEN 0 AND 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 24. remedial_actions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `remedial_actions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `course_id` INT UNSIGNED NOT NULL,
    `co_id` INT UNSIGNED NOT NULL,
    `student_id` INT UNSIGNED NOT NULL,
    `assigned_by` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `resource_title` VARCHAR(180) NULL,
    `resource_url` VARCHAR(500) NULL,
    `baseline_co_pct` DECIMAL(5,2) NULL,
    `post_remedial_co_pct` DECIMAL(5,2) NULL,
    `deadline` DATE NOT NULL,
    `status` ENUM('assigned','in_progress','submitted','completed','overdue') NOT NULL DEFAULT 'assigned',
    `student_notes` TEXT NULL,
    `completed_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rem_student` (`student_id`, `status`),
    KEY `idx_rem_course_co` (`course_id`, `co_id`),
    CONSTRAINT `fk_rem_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rem_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rem_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rem_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 25. student_practice_attempts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_practice_attempts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `unit_id` INT UNSIGNED NULL,
    `difficulty_filter` ENUM('all','easy','medium','hard') NOT NULL DEFAULT 'all',
    `question_type_filter` ENUM('all','mcq','descriptive') NOT NULL DEFAULT 'all',
    `total_questions` SMALLINT UNSIGNED NOT NULL,
    `mcq_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `mcq_correct` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `scored_marks` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `score_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
    `started_at` DATETIME NOT NULL,
    `completed_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_spa_student_course` (`student_id`, `course_id`, `started_at`),
    CONSTRAINT `fk_spa_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_spa_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_spa_unit` FOREIGN KEY (`unit_id`) REFERENCES `course_units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 26. student_practice_responses
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_practice_responses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `attempt_id` INT UNSIGNED NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `selected_option` ENUM('A','B','C','D') NULL,
    `descriptive_response` TEXT NULL,
    `is_correct` TINYINT(1) NULL,
    `marks_awarded` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `answered_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_attempt_q` (`attempt_id`, `question_id`),
    KEY `idx_spr_question` (`question_id`),
    CONSTRAINT `fk_spr_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `student_practice_attempts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_spr_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 27. audit_logs (Append-Only Compliance Trail)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL,
    `user_role` VARCHAR(30) NULL,
    `action` VARCHAR(80) NOT NULL,
    `entity_type` VARCHAR(60) NOT NULL,
    `entity_id` INT UNSIGNED NULL,
    `old_values` JSON NULL,
    `new_values` JSON NULL,
    `changed_fields` JSON NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_action_time` (`action`, `created_at`),
    KEY `idx_audit_entity` (`entity_type`, `entity_id`),
    KEY `idx_audit_user` (`user_id`, `created_at`),
    CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 28. notifications
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `category` ENUM('info','warning','success','action_required') NOT NULL DEFAULT 'info',
    `link_url` VARCHAR(255) NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notif_user_read` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- Append-Only Triggers for audit_logs
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_audit_logs_no_update`;
DROP TRIGGER IF EXISTS `trg_audit_logs_no_delete`;

DELIMITER //
CREATE TRIGGER `trg_audit_logs_no_update`
BEFORE UPDATE ON `audit_logs`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit logs are append-only: updates are prohibited.';
END//

CREATE TRIGGER `trg_audit_logs_no_delete`
BEFORE DELETE ON `audit_logs`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit logs are append-only: deletions are prohibited.';
END//
DELIMITER ;
