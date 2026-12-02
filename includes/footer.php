<?php
declare(strict_types=1);
?>
        </main>

        <footer class="app-footer">
            <span>&copy; <?= e(date('Y')) ?> <?= e(APP_NAME . ' — ' . APP_FULL_NAME) ?></span>
            <span><?= e(APP_INSTITUTION) ?> &middot; v<?= e(APP_VERSION) ?></span>
        </footer>
    </div>
</div>

<!-- Reusable Confirmation Dialog -->
<div id="obeConfirmModal" class="obe-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="obeConfirmTitle">
    <div class="obe-modal">
        <div class="obe-modal-hdr">
            <h2 id="obeConfirmTitle" data-confirm-title>Confirm Action</h2>
            <button type="button" class="obe-btn obe-btn--ghost obe-btn--sm" data-confirm-cancel aria-label="Close modal">&times;</button>
        </div>
        <div class="obe-modal-body">
            <p data-confirm-message>Are you sure you want to proceed?</p>
        </div>
        <div class="obe-modal-ftr">
            <button type="button" class="obe-btn obe-btn--secondary" data-confirm-cancel>Cancel</button>
            <button type="button" class="obe-btn obe-btn--danger" data-confirm-ok>Confirm</button>
        </div>
    </div>
</div>

<div id="obeToastStack" class="obe-toast-stack" aria-live="polite"></div>

<?php if (!empty($loadCharts)): ?>
<script src="<?= e(app_url('assets/js/vendor/chart.umd.min.js')) ?>"></script>
<script src="<?= e(app_url('assets/js/analytics.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<script src="<?= e(app_url('assets/js/dashboard.js')) ?>"></script>
<?php if (!empty($loadHodAdminJs)): ?>
<script src="<?= e(app_url('assets/js/hod_admin.js')) ?>"></script>
<?php endif; ?>
<?php if (!empty($loadFacultyJs)): ?>
<script src="<?= e(app_url('assets/js/faculty.js')) ?>"></script>
<?php endif; ?>
<?php if (!empty($loadExamJs)): ?>
<script src="<?= e(app_url('assets/js/exam_cell.js')) ?>"></script>
<?php endif; ?>
<?php if (!empty($loadStudentJs)): ?>
<script src="<?= e(app_url('assets/js/student.js')) ?>"></script>
<?php endif; ?>
<?php if (!empty($loadSimulatorJs)): ?>
<script src="<?= e(app_url('assets/js/simulator.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
