<?php
/**
 * Instructor — Grading Components Configuration
 * 
 * Configure grading components (Quizzes, Activities, Exams, Attendance)
 * with weight percentages and maximum scores per class.
 * Weights must total 100% for a complete setup.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/grading_scale.php';
require_role(['instructor']);

$pdo = db_connect();
$instructor = get_current_instructor($pdo);

$class_id = (int)($_GET['class_id'] ?? 0);

// Fetch instructor's classes
$stmt = $pdo->prepare(
    'SELECT c.class_id, s.subject_code, s.subject_name, c.school_year, c.school_semester
     FROM classes c JOIN subjects s ON c.subject_id = s.subject_id
     WHERE c.instructor_id = ?
     ORDER BY c.school_year DESC, s.subject_code ASC'
);
$stmt->execute([$instructor['instructor_id']]);
$my_classes = $stmt->fetchAll();

$parse_number = static function ($value): ?float {
    if (!is_scalar($value)) {
        return null;
    }
    $value = trim((string)$value);
    if ($value === '' || !is_numeric($value)) {
        return null;
    }
    $number = (float)$value;
    return is_finite($number) ? $number : null;
};

if ($class_id > 0 && !instructor_owns_class($pdo, $class_id)) {
    set_flash('danger', 'Access denied.');
    header('Location: grading-components.php');
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $class_id > 0) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if (gradebook_is_finalized($pdo, $class_id)) {
        set_flash('warning', 'Grades for this class are already finalized and locked. Grading components cannot be modified.');
        header("Location: grading-components.php?class_id=$class_id");
        exit;
    }

    if ($action === 'add') {
        $name_input = $_POST['component_name'] ?? '';
        $name = is_scalar($name_input) ? trim((string)$name_input) : '';
        $weight = $parse_number($_POST['weight_percentage'] ?? null);
        $max = $parse_number($_POST['maximum_score'] ?? null);

        if ($name === '' || strlen($name) > 50 || $weight === null || $weight < 0.01 || $weight > 100 || round($weight, 2) !== $weight || $max === null || $max < 0.01 || $max > 99999999.99 || round($max, 2) !== $max) {
            set_flash('danger', 'Enter a component name (up to 50 characters), a weight from 0.01 to 100%, and a valid positive maximum score.');
        } else {
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(weight_percentage), 0) FROM grading_components WHERE class_id = ?');
            $stmt->execute([$class_id]);
            if ((float)$stmt->fetchColumn() + $weight > 100) {
                set_flash('danger', 'Configured weights cannot exceed 100%. Reduce another component weight first.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO grading_components (class_id, component_name, weight_percentage, maximum_score)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$class_id, $name, $weight, $max]);
                set_flash('success', 'Component "' . $name . '" added.');
            }
        }
        header("Location: grading-components.php?class_id=$class_id");
        exit;
    }

    if ($action === 'delete') {
        $component_id = (int)($_POST['component_id'] ?? 0);
        // Check for existing grades
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM grades WHERE component_id = ?');
        $stmt->execute([$component_id]);
        if ($stmt->fetchColumn() > 0) {
            set_flash('warning', 'Cannot delete — grades have been recorded for this component.');
        } else {
            $stmt = $pdo->prepare('DELETE FROM grading_components WHERE component_id = ? AND class_id = ?');
            $stmt->execute([$component_id, $class_id]);
            set_flash('success', 'Component deleted.');
        }
        header("Location: grading-components.php?class_id=$class_id");
        exit;
    }

    if ($action === 'update') {
        $component_id = (int)($_POST['component_id'] ?? 0);
        $name_input = $_POST['component_name'] ?? '';
        $name = is_scalar($name_input) ? trim((string)$name_input) : '';
        $weight = $parse_number($_POST['weight_percentage'] ?? null);
        $max = $parse_number($_POST['maximum_score'] ?? null);

        if ($name === '' || strlen($name) > 50 || $weight === null || $weight < 0.01 || $weight > 100 || round($weight, 2) !== $weight || $max === null || $max < 0.01 || $max > 99999999.99 || round($max, 2) !== $max) {
            set_flash('danger', 'Enter a component name (up to 50 characters), a weight from 0.01 to 100%, and a valid positive maximum score.');
        } else {
            $stmt = $pdo->prepare('SELECT component_id FROM grading_components WHERE component_id = ? AND class_id = ?');
            $stmt->execute([$component_id, $class_id]);
            if (!$stmt->fetchColumn()) {
                set_flash('danger', 'The selected component could not be found.');
            } else {
                $max_stmt = $pdo->prepare('SELECT MAX(score) FROM grades WHERE component_id = ?');
                $max_stmt->execute([$component_id]);
                $highest_score = $max_stmt->fetchColumn();

                $stmt = $pdo->prepare('SELECT COALESCE(SUM(weight_percentage), 0) FROM grading_components WHERE class_id = ? AND component_id <> ?');
                $stmt->execute([$class_id, $component_id]);
                if ($highest_score !== null && $max < (float)$highest_score) {
                    set_flash('danger', 'Maximum score cannot be lower than the highest recorded student score (' . number_format((float)$highest_score, 2) . ').');
                } elseif ((float)$stmt->fetchColumn() + $weight > 100.0001) {
                    set_flash('danger', 'Configured weights cannot exceed 100%. Reduce another component weight first.');
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE grading_components SET component_name = ?, weight_percentage = ?, maximum_score = ?
                         WHERE component_id = ? AND class_id = ?'
                    );
                    $stmt->execute([$name, $weight, $max, $component_id, $class_id]);
                    set_flash('success', 'Component updated.');
                }
            }
        }
        header("Location: grading-components.php?class_id=$class_id");
        exit;
    }
}

// Fetch components
$components = [];
$total_weight = 0;
$class_info = null;
$is_finalized = false;
if ($class_id > 0) {
    $stmt = $pdo->prepare('SELECT c.*, s.subject_code, s.subject_name FROM classes c JOIN subjects s ON c.subject_id = s.subject_id WHERE c.class_id = ?');
    $stmt->execute([$class_id]);
    $class_info = $stmt->fetch();

    $is_finalized = gradebook_is_finalized($pdo, $class_id);

    $stmt = $pdo->prepare('SELECT * FROM grading_components WHERE class_id = ? ORDER BY component_id');
    $stmt->execute([$class_id]);
    $components = $stmt->fetchAll();

    foreach ($components as $comp) {
        $total_weight += $comp['weight_percentage'];
    }
}
$edit_component_id = $is_finalized ? 0 : (int)($_GET['edit_component_id'] ?? 0);
$editing_component = null;
foreach ($components as $component) {
    if ((int)$component['component_id'] === $edit_component_id) {
        $editing_component = $component;
        break;
    }
}
$weight_valid = abs($total_weight - 100) < 0.01;
$page_title = 'Grading Components';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col-md-7">
        <h3 class="fw-bold mb-1" style="color: var(--neutral-900);">Grading Components</h3>
        <p class="text-muted mb-0">Configure grading weights for each class. Weights must total exactly 100%.</p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end">
        <?php if ($class_id > 0): ?>
            <a href="grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-subtle">
                <i class="bi bi-pencil-square me-1"></i> Enter Grades
            </a>
            <a href="finalize-grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-subtle">
                <i class="bi bi-check-circle me-1"></i> Finalize Grades
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Class Selector -->
<div class="card mb-4 border-0 shadow-sm">
    <div class="card-body p-4">
        <form method="GET" class="row g-3 align-items-center">
            <div class="col-auto">
                <label for="componentClassSelect" class="form-label fw-bold mb-0 text-muted small text-uppercase">Select Class</label>
            </div>
            <div class="col-md-7">
                <select id="componentClassSelect" name="class_id" class="form-select" onchange="this.form.submit()">
                    <option value="">— Choose a class —</option>
                    <?php foreach ($my_classes as $cls): ?>
                        <option value="<?php echo $cls['class_id']; ?>" <?php echo $cls['class_id'] == $class_id ? 'selected' : ''; ?>>
                            <?php echo e($cls['subject_code'] . ' — ' . $cls['subject_name'] . ' (' . $cls['school_year'] . ' ' . $cls['school_semester'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<?php if ($class_id > 0 && $class_info): ?>
    <?php if ($is_finalized): ?>
        <div class="alert alert-warning d-flex align-items-center mb-4">
            <i class="bi bi-lock-fill fs-5 me-3 text-warning"></i>
            <div>
                <strong>Gradebook Finalized &amp; Locked.</strong>
                Grading components and weights are read-only once final grades have been submitted for this class.
            </div>
        </div>
    <?php endif; ?>

    <!-- Weight Summary Card -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-card-icon" style="background: <?php echo $weight_valid ? 'var(--forest-50)' : '#fef2f2'; ?>; color: <?php echo $weight_valid ? 'var(--forest-700)' : '#dc2626'; ?>;">
                    <i class="bi <?php echo $weight_valid ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'; ?> fs-4"></i>
                </div>
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Configured Weight</div>
                    <div class="d-flex align-items-baseline gap-2 mt-1">
                        <span id="weightTotal" class="fs-4 fw-bold <?php echo $weight_valid ? 'text-success' : 'text-danger'; ?>">
                            <?php echo number_format($total_weight, 2); ?>%
                        </span>
                        <span id="weightStatus" class="<?php echo $weight_valid ? 'badge bg-success' : 'badge bg-danger'; ?>">
                            <?php echo $weight_valid ? '✓ Valid (100%)' : '✗ Must equal 100%'; ?>
                        </span>
                    </div>
                </div>
            </div>
            <span class="badge bg-primary px-3 py-2 fs-6">
                <i class="bi bi-book me-1"></i><?php echo e($class_info['subject_code']); ?> &bull; <?php echo e($class_info['school_year'] . ' ' . $class_info['school_semester']); ?>
            </span>
        </div>
    </div>

    <!-- Segmented Weight Visualizer & Quick Presets (UI/UX Pro Max) -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-bold text-dark text-uppercase"><i class="bi bi-pie-chart-fill me-1 text-primary"></i>100% Weight Distribution Visualizer</span>
                <span class="small text-muted fw-bold"><?php echo number_format($total_weight, 1); ?>% / 100.0%</span>
            </div>
            <div class="weight-progress-segmented mb-3">
                <?php 
                $colors = ['#10b981', '#3b82f6', '#f59e0b', '#8b5cf6', '#ec4899', '#06b6d4'];
                $color_idx = 0;
                foreach ($components as $c): 
                    $w = (float)$c['weight_percentage'];
                    $col = $colors[$color_idx % count($colors)];
                    $color_idx++;
                ?>
                    <div class="weight-segment" style="width: <?php echo min(100, $w); ?>%; background: <?php echo $col; ?>;" data-title="<?php echo e($c['component_name']); ?>: <?php echo number_format($w, 1); ?>%"></div>
                <?php endforeach; ?>
                <?php if ($total_weight < 100): ?>
                    <div class="weight-segment" style="width: <?php echo (100 - $total_weight); ?>%; background: #e2e8f0; border-left: 1px dashed #94a3b8;" data-title="Remaining needed: <?php echo number_format(100 - $total_weight, 1); ?>%"></div>
                <?php endif; ?>
            </div>
            <?php if (!$is_finalized): ?>
            <!-- Quick Preset Template Badges -->
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small text-muted fw-semibold me-1"><i class="bi bi-lightning-charge me-1"></i>Quick Presets:</span>
                <button type="button" class="preset-badge-btn" data-preset-weights="true" data-name="Quizzes" data-weight="30" data-max="100">
                    <i class="bi bi-plus-circle text-primary"></i> Quizzes (30%)
                </button>
                <button type="button" class="preset-badge-btn" data-preset-weights="true" data-name="Midterm Exam" data-weight="30" data-max="100">
                    <i class="bi bi-plus-circle text-primary"></i> Midterm (30%)
                </button>
                <button type="button" class="preset-badge-btn" data-preset-weights="true" data-name="Final Exam" data-weight="40" data-max="100">
                    <i class="bi bi-plus-circle text-primary"></i> Final Exam (40%)
                </button>
                <button type="button" class="preset-badge-btn" data-preset-weights="true" data-name="Attendance" data-weight="10" data-max="100">
                    <i class="bi bi-plus-circle text-primary"></i> Attendance (10%)
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$is_finalized): ?>
    <!-- Add Component Form -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header bg-white py-3 border-bottom d-flex align-items-center">
            <h6 class="mb-0 fw-bold" style="color: var(--neutral-900);">
                <i class="bi bi-plus-circle me-2 text-primary"></i>Add Grading Component
            </h6>
        </div>
        <div class="card-body p-4">
            <form method="POST" class="row g-3 align-items-end">
                <input type="hidden" name="action" value="add">
                <?php echo csrf_field(); ?>
                <div class="col-md-4">
                    <label for="newComponentName" class="form-label small fw-semibold text-muted">Component Name</label>
                    <input id="newComponentName" type="text" name="component_name" class="form-control" maxlength="50" placeholder="e.g. Quizzes, Midterm Exam" required>
                </div>
                <div class="col-md-3">
                    <label for="newComponentWeight" class="form-label small fw-semibold text-muted">Weight (%)</label>
                    <input id="newComponentWeight" type="number" name="weight_percentage" class="form-control weight-input" step="0.01" min="0.01" max="100" placeholder="25.00" required>
                </div>
                <div class="col-md-3">
                    <label for="newComponentMaximum" class="form-label small fw-semibold text-muted">Max Score</label>
                    <input id="newComponentMaximum" type="number" name="maximum_score" class="form-control" step="0.01" min="0.01" max="99999999.99" placeholder="100.00" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-forest w-100">
                        <i class="bi bi-plus-lg me-1"></i>Add
                    </button>
                </div>
                <div class="col-12">
                    <p id="weightPreview" class="form-text mb-0" aria-live="polite" data-configured-total="<?php echo number_format($total_weight, 2, '.', ''); ?>">
                        Configured: <?php echo number_format($total_weight, 2); ?>%. Enter a weight to preview the total after adding.
                    </p>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($editing_component): ?>
        <div class="card mb-4 border-0 shadow-sm" id="editComponentForm">
            <div class="card-header bg-white py-3 border-bottom">
                <h6 class="mb-0 fw-bold" style="color: var(--neutral-900);">
                    <i class="bi bi-pencil-square me-2 text-primary"></i>Edit <?php echo e($editing_component['component_name']); ?>
                </h6>
            </div>
            <div class="card-body p-4">
                <div class="alert alert-warning py-2" role="note">
                    Changing the weight or maximum score changes how existing scores count toward calculated grades.
                </div>
                <form method="POST" action="grading-components.php?class_id=<?php echo $class_id; ?>" class="row g-3 align-items-end" onsubmit="return confirm('Changing the weight or maximum score may change calculated grades for existing scores. Continue?');">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="component_id" value="<?php echo (int)$editing_component['component_id']; ?>">
                    <?php echo csrf_field(); ?>
                    <div class="col-md-4">
                        <label for="editComponentName" class="form-label small fw-semibold text-muted">Component Name</label>
                        <input id="editComponentName" type="text" name="component_name" class="form-control" maxlength="50" value="<?php echo e($editing_component['component_name']); ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label for="editComponentWeight" class="form-label small fw-semibold text-muted">Weight (%)</label>
                        <input id="editComponentWeight" type="number" name="weight_percentage" class="form-control" step="0.01" min="0.01" max="100" value="<?php echo e($editing_component['weight_percentage']); ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label for="editComponentMaximum" class="form-label small fw-semibold text-muted">Max Score</label>
                        <input id="editComponentMaximum" type="number" name="maximum_score" class="form-control" step="0.01" min="0.01" max="99999999.99" value="<?php echo e($editing_component['maximum_score']); ?>" required>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-forest flex-grow-1"><i class="bi bi-check-lg me-1"></i>Save</button>
                        <a href="grading-components.php?class_id=<?php echo $class_id; ?>" class="btn btn-subtle" aria-label="Cancel editing component"><i class="bi bi-x-lg" aria-hidden="true"></i></a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Components Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold" style="color: var(--neutral-900);">
                <i class="bi bi-list-ul me-2 text-primary"></i>Configured Components
            </h6>
            <span class="badge bg-secondary"><?php echo count($components); ?> defined</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 60px;">#</th>
                            <th>Component Name</th>
                            <th>Weight Percentage</th>
                            <th>Maximum Score</th>
                            <th class="text-end" style="width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($components)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-1 d-block mb-2 text-muted"></i>
                                    No grading components configured yet. Add your first component above.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($components as $i => $comp): ?>
                                <tr>
                                    <td class="text-muted"><?php echo $i + 1; ?></td>
                                    <td>
                                        <div class="fw-bold" style="color: var(--neutral-900);"><?php echo e($comp['component_name']); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary fs-6"><?php echo number_format($comp['weight_percentage'], 2); ?>%</span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-muted"><?php echo number_format($comp['maximum_score'], 2); ?> pts</span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($is_finalized): ?>
                                            <span class="badge bg-secondary"><i class="bi bi-lock-fill me-1"></i>Locked</span>
                                        <?php else: ?>
                                            <a href="grading-components.php?class_id=<?php echo $class_id; ?>&amp;edit_component_id=<?php echo (int)$comp['component_id']; ?>#editComponentForm" class="btn btn-sm btn-subtle" aria-label="Edit <?php echo e($comp['component_name']); ?>">
                                                <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Edit</span>
                                            </a>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete component &quot;<?php echo e($comp['component_name']); ?>&quot;?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="component_id" value="<?php echo $comp['component_id']; ?>">
                                                <?php echo csrf_field(); ?>
                                                <button type="submit" class="btn btn-sm btn-subtle text-danger" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php elseif ($class_id === 0): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <div class="stat-card-icon mx-auto mb-3" style="background: var(--forest-50); color: var(--forest-700); width: 64px; height: 64px;">
            <i class="bi bi-sliders fs-2"></i>
        </div>
        <h5 class="fw-bold" style="color: var(--neutral-900);">Select a Class</h5>
        <p class="text-muted mb-0">Choose a class from the dropdown above to view and configure its grading components.</p>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
