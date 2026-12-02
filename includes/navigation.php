<?php
declare(strict_types=1);

/**
 * Role-based navigation menu definitions.
 * Active items link to live implemented routes; upcoming Phase 5-9 modules are clearly labelled as disabled.
 *
 * @return array<int, array<string, mixed>>
 */
function get_role_navigation(string $role): array
{
    return match ($role) {
        'hod' => [
            ['section' => 'Overview'],
            ['id' => 'dashboard',           'label' => 'Institutional Dashboard',   'href' => 'hod/dashboard.php',           'icon' => 'dashboard'],
            ['id' => 'attainment-overview', 'label' => 'Attainment Analysis',       'href' => 'hod/attainment_overview.php', 'icon' => 'chart'],
            ['id' => 'faculty-monitoring',  'label' => 'Faculty Monitoring',        'href' => 'hod/faculty_monitoring.php',  'icon' => 'users'],
            ['section' => 'OBE Governance'],
            ['id' => 'po-setup',            'label' => 'Program Outcomes (PO1–12)', 'href' => 'hod/po_setup.php',            'icon' => 'target'],
            ['id' => 'courses',             'label' => 'Courses & Outcomes (COs)',  'href' => 'hod/courses.php',             'icon' => 'book'],
            ['id' => 'co-po-matrix',        'label' => 'CO–PO Mapping Matrix',      'href' => 'hod/co_po_matrix.php',        'icon' => 'grid'],
            ['id' => 'attainment-settings', 'label' => 'Attainment Configuration',  'href' => 'hod/attainment_settings.php', 'icon' => 'sliders'],
            ['id' => 'paper-approvals',     'label' => 'Exam Paper Approvals',      'href' => 'hod/paper_approvals.php',     'icon' => 'file-check'],
            ['section' => 'Advanced Analytics'],
            ['id' => 'heatmap',             'label' => 'Detailed Coverage Heatmap', 'href' => 'hod/coverage_heatmap.php',    'icon' => 'grid'],
            ['id' => 'gap-analysis',        'label' => 'Academic Gap Analysis',     'href' => 'hod/gap_analysis.php',        'icon' => 'trending'],
            ['id' => 'simulator',           'label' => 'What-If Simulator',         'href' => 'hod/attainment_simulator.php','icon' => 'sliders'],
            ['id' => 'reports',             'label' => 'Accreditation Evidence',    'href' => 'hod/accreditation_reports.php','icon' => 'award'],
        ],
        'admin' => [
            ['section' => 'System Administration'],
            ['id' => 'dashboard',     'label' => 'System Dashboard',    'href' => 'admin/dashboard.php',     'icon' => 'dashboard'],
            ['id' => 'users',         'label' => 'User & Role Manager', 'href' => 'admin/users.php',         'icon' => 'users'],
            ['id' => 'system-config', 'label' => 'System Configuration','href' => 'admin/system_config.php', 'icon' => 'sliders'],
            ['id' => 'audit-logs',    'label' => 'Audit Log Viewer',    'href' => 'admin/audit_logs.php',    'icon' => 'shield'],
        ],
        'exam_cell' => [
            ['section' => 'Examination Cell'],
            ['id' => 'dashboard',      'label' => 'Examination Dashboard', 'href' => 'exam_cell/dashboard.php',       'icon' => 'dashboard'],
            ['id' => 'papers',         'label' => 'Official Paper Print',  'href' => 'exam_cell/view_paper.php',      'icon' => 'printer'],
            ['id' => 'assessments',    'label' => 'Compliance Reports',    'href' => 'reports/examination_report.php','icon' => 'file-text'],
            ['section' => 'Paper Operations'],
            ['id' => 'generate',       'label' => 'Blueprint & Generator', 'href' => 'exam_cell/generate_paper.php',  'icon' => 'sliders'],
            ['id' => 'approval-track', 'label' => 'Approval & Locking',    'href' => 'exam_cell/approval_status.php', 'icon' => 'file-check'],
            ['id' => 'history',        'label' => 'Version History',       'href' => 'exam_cell/paper_history.php',   'icon' => 'book'],
        ],
        'faculty' => [
            ['section' => 'Teaching & Overview'],
            ['id' => 'dashboard',     'label' => 'Faculty Dashboard',     'href' => 'faculty/dashboard.php',          'icon' => 'dashboard'],
            ['id' => 'attainment',    'label' => 'CO & PO Attainment',    'href' => 'faculty/attainment.php',         'icon' => 'chart'],
            ['id' => 'remedial-plan', 'label' => 'Remedial Planning',     'href' => 'faculty/remedial_plan.php',      'icon' => 'check-circle'],
            ['section' => 'Course Modules'],
            ['id' => 'co-setup',      'label' => 'Course Outcomes',       'href' => 'faculty/course_outcomes.php',    'icon' => 'target'],
            ['id' => 'co-po',         'label' => 'CO–PO Mapping Matrix',  'href' => 'faculty/co_po_matrix.php',       'icon' => 'grid'],
            ['id' => 'qbank',         'label' => 'Question Bank',         'href' => 'faculty/question_bank.php',      'icon' => 'layers'],
            ['id' => 'marks',         'label' => 'Marks & Status Upload', 'href' => 'faculty/upload_marks.php',       'icon' => 'upload'],
            ['id' => 'rubrics',       'label' => 'Descriptive Rubrics',   'href' => 'faculty/evaluation_rubrics.php', 'icon' => 'clipboard'],
        ],
        'student' => [
            ['section' => 'My Academics'],
            ['id' => 'dashboard',  'label' => 'Student Dashboard',    'href' => 'student/dashboard.php',          'icon' => 'dashboard'],
            ['id' => 'diagnostic', 'label' => 'Diagnostic Breakdown', 'href' => 'student/diagnostic.php',         'icon' => 'target'],
            ['id' => 'remedial',   'label' => 'Remedial Learning',    'href' => 'student/remedial_tasks.php',     'icon' => 'clipboard'],
            ['id' => 'trends',     'label' => 'Performance Trends',   'href' => 'student/performance_trends.php', 'icon' => 'trending'],
            ['section' => 'Self-Practice'],
            ['id' => 'practice',   'label' => 'Practice Generator',   'href' => 'student/practice_generator.php', 'icon' => 'layers'],
            ['id' => 'history',    'label' => 'Practice History',     'href' => 'student/practice_history.php',   'icon' => 'clock'],
        ],
        default => [],
    };
}
