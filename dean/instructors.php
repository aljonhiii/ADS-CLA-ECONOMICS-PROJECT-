<?php
/**
 * Dean — Faculty & Instructor Account Management
 */

require_once __DIR__ . '/../includes/permissions.php';
require_admin_permission('view_instructors');
$pdo = db_connect();
$can_manage_instructors = has_admin_permission('manage_instructors', $pdo);
$form_mode = ($can_manage_instructors && isset($_GET['add'])) ? 'add' : '';
$edit_id = $can_manage_instructors ? (int)($_GET['edit'] ?? 0) : 0;
$form_data = [];
$form_error = '';

if ($edit_id > 0) {
    $form_mode = 'edit';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin_permission('manage_instructors', $pdo);
    verify_csrf();
    $action_value = $_POST['action'] ?? '';
    $action = is_scalar($action_value) ? (string)$action_value : '';

    if ($action === 'create' || $action === 'update') {
        $form_mode = $action === 'create' ? 'add' : 'edit';
        $edit_id = (int)($_POST['instructor_id'] ?? 0);
        $form_data = [];
        foreach (['first_name', 'middle_name', 'last_name', 'department', 'username', 'email'] as $field) {
            $value = $_POST[$field] ?? '';
            $form_data[$field] = is_scalar($value) ? trim((string)$value) : '';
        }
        $password_value = $_POST['password'] ?? '';
        $password = is_scalar($password_value) ? (string)$password_value : '';
        $password_confirm_value = $_POST['password_confirm'] ?? '';
        $password_confirm = is_scalar($password_confirm_value) ? (string)$password_confirm_value : '';

        $errors = [];
        if ($form_data['first_name'] === '' || strlen($form_data['first_name']) > 50) {
            $errors[] = 'First name is required and must be 50 characters or fewer.';
        }
        if (strlen($form_data['middle_name']) > 50) {
            $errors[] = 'Middle name must be 50 characters or fewer.';
        }
        if ($form_data['last_name'] === '' || strlen($form_data['last_name']) > 50) {
            $errors[] = 'Last name is required and must be 50 characters or fewer.';
        }
        if ($form_data['department'] === '' || strlen($form_data['department']) > 100) {
            $errors[] = 'Department is required and must be 100 characters or fewer.';
        }
        if ($form_data['username'] === '' || strlen($form_data['username']) > 50) {
            $errors[] = 'Username is required and must be 50 characters or fewer.';
        }
        if (strlen($form_data['email']) > 100 || ($form_data['email'] !== '' && !filter_var($form_data['email'], FILTER_VALIDATE_EMAIL))) {
            $errors[] = 'Enter a valid email address with at most 100 characters.';
        }
        if (($action === 'create' || $password !== '' || $password_confirm !== '') && strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if (($action === 'create' || $password !== '' || $password_confirm !== '') && $password !== $password_confirm) {
            $errors[] = 'Passwords do not match.';
        }
        if ($action === 'update' && $edit_id <= 0) {
            $errors[] = 'Select a valid instructor account to update.';
        }

        if (!$errors && $form_data['email'] !== '') {
            if ($action === 'create') {
                $email_check = $pdo->prepare('SELECT user_id FROM users WHERE email IS NOT NULL AND LOWER(email) = LOWER(?) LIMIT 1');
                $email_check->execute([$form_data['email']]);
            } else {
                $email_check = $pdo->prepare(
                    'SELECT u.user_id FROM users u
                     JOIN instructors i ON i.user_id = u.user_id
                     WHERE u.email IS NOT NULL AND LOWER(u.email) = LOWER(?) AND i.instructor_id != ?
                     LIMIT 1'
                );
                $email_check->execute([$form_data['email'], $edit_id]);
            }
            if ($email_check->fetchColumn()) {
                $errors[] = 'That email address is already in use.';
            }
        }

        if ($errors) {
            $form_error = implode(' ', $errors);
        } else {
            try {
                $pdo->beginTransaction();
                $actor_id = (int)current_user()['user_id'];

                if ($action === 'create') {
                    $user_stmt = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash, role, account_status)
                         VALUES (?, ?, ?, "instructor", "active")'
                    );
                    $user_stmt->execute([
                        $form_data['username'],
                        $form_data['email'] !== '' ? $form_data['email'] : null,
                        password_hash($password, PASSWORD_DEFAULT)
                    ]);
                    $user_id = (int)$pdo->lastInsertId();

                    $instructor_stmt = $pdo->prepare(
                        'INSERT INTO instructors (user_id, first_name, middle_name, last_name, department)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $instructor_stmt->execute([
                        $user_id,
                        $form_data['first_name'],
                        $form_data['middle_name'] !== '' ? $form_data['middle_name'] : null,
                        $form_data['last_name'],
                        $form_data['department']
                    ]);

                    $audit = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                    $audit->execute([$actor_id, 'INSTRUCTOR_ACCOUNT_CREATED', "Created instructor account for {$form_data['first_name']} {$form_data['last_name']} ({$form_data['username']})."]);
                    $pdo->commit();
                    set_flash('success', 'Instructor account created.');
                    header('Location: instructors.php');
                    exit;
                }

                $lookup = $pdo->prepare(
                    'SELECT i.user_id FROM instructors i
                     JOIN users u ON i.user_id = u.user_id
                     WHERE i.instructor_id = ? AND u.role = "instructor"
                     FOR UPDATE'
                );
                $lookup->execute([$edit_id]);
                $user_id = (int)$lookup->fetchColumn();
                if ($user_id <= 0) {
                    $pdo->rollBack();
                    $form_error = 'Instructor account not found.';
                } else {
                    $user_stmt = $pdo->prepare('UPDATE users SET username = ?, email = ? WHERE user_id = ? AND role = "instructor"');
                    $user_stmt->execute([
                        $form_data['username'],
                        $form_data['email'] !== '' ? $form_data['email'] : null,
                        $user_id
                    ]);

                    $instructor_stmt = $pdo->prepare(
                        'UPDATE instructors SET first_name = ?, middle_name = ?, last_name = ?, department = ?
                         WHERE instructor_id = ? AND user_id = ?'
                    );
                    $instructor_stmt->execute([
                        $form_data['first_name'],
                        $form_data['middle_name'] !== '' ? $form_data['middle_name'] : null,
                        $form_data['last_name'],
                        $form_data['department'],
                        $edit_id,
                        $user_id
                    ]);

                    if ($password !== '') {
                        $password_stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ? AND role = "instructor"');
                        $password_stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user_id]);
                    }

                    $audit = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                    $audit->execute([$actor_id, 'INSTRUCTOR_ACCOUNT_UPDATED', "Updated instructor account for {$form_data['first_name']} {$form_data['last_name']} ({$form_data['username']})."]);
                    $pdo->commit();
                    set_flash('success', 'Instructor account updated.');
                    header('Location: instructors.php');
                    exit;
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Instructor account save error: ' . $ex->getMessage());
                $form_error = $ex->getCode() === '23000'
                    ? 'That username is already in use.'
                    : 'Unable to save the instructor account. Please try again.';
            }
        }
    } elseif ($action === 'toggle_status') {
        $instructor_id = (int)($_POST['instructor_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $lookup = $pdo->prepare(
                'SELECT i.user_id, u.account_status, i.first_name, i.last_name
                 FROM instructors i JOIN users u ON i.user_id = u.user_id
                 WHERE i.instructor_id = ? AND u.role = "instructor"
                 FOR UPDATE'
            );
            $lookup->execute([$instructor_id]);
            $target = $lookup->fetch();
            if (!$target) {
                $pdo->rollBack();
                set_flash('danger', 'Instructor account not found.');
            } else {
                $new_status = $target['account_status'] === 'active' ? 'inactive' : 'active';
                $update = $pdo->prepare('UPDATE users SET account_status = ? WHERE user_id = ? AND role = "instructor"');
                $update->execute([$new_status, (int)$target['user_id']]);
                $audit = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                $audit->execute([
                    (int)current_user()['user_id'],
                    'INSTRUCTOR_ACCOUNT_STATUS',
                    "Set {$target['first_name']} {$target['last_name']} account to {$new_status}."
                ]);
                $pdo->commit();
                set_flash('success', 'Instructor account ' . ($new_status === 'active' ? 'activated.' : 'deactivated.'));
                header('Location: instructors.php');
                exit;
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Instructor account status error: ' . $ex->getMessage());
            set_flash('danger', 'Unable to update the instructor account status.');
        }
    } else {
        set_flash('danger', 'Invalid instructor account action.');
        header('Location: instructors.php');
        exit;
    }
}

$edit_instructor = null;
if ($form_mode === 'edit' && $edit_id > 0) {
    $edit_stmt = $pdo->prepare(
        'SELECT i.instructor_id, i.first_name, i.middle_name, i.last_name, i.department,
                u.username, u.email
         FROM instructors i JOIN users u ON i.user_id = u.user_id
         WHERE i.instructor_id = ? AND u.role = "instructor"'
    );
    $edit_stmt->execute([$edit_id]);
    $edit_instructor = $edit_stmt->fetch();
    if (!$edit_instructor) {
        $form_mode = '';
        set_flash('danger', 'Instructor account not found.');
    }
}

$page_title = 'Faculty Directory';
$search = trim($_GET['search'] ?? '');
$dept_filter = trim($_GET['department'] ?? '');

$dept_stmt = $pdo->query('SELECT DISTINCT department FROM instructors WHERE department IS NOT NULL AND department != "" ORDER BY department ASC');
$departments = $dept_stmt->fetchAll(PDO::FETCH_COLUMN);

$query = 'SELECT i.instructor_id, i.user_id, i.first_name, i.middle_name, i.last_name, i.department,
                 u.username, u.email, u.account_status,
                 w.total_classes, w.total_students_taught, w.subjects_taught
          FROM instructors i
          JOIN users u ON i.user_id = u.user_id
          JOIN v_faculty_teaching_workload w ON w.instructor_id = i.instructor_id
          WHERE 1=1';

$params = [];
if ($search !== '') {
    $query .= ' AND (i.first_name LIKE ? OR i.last_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
}
if ($dept_filter !== '') {
    $query .= ' AND i.department = ?';
    $params[] = $dept_filter;
}
$query .= ' ORDER BY i.last_name ASC, i.first_name ASC';
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$instructors = $stmt->fetchAll();

$form_values = $form_data ?: ($edit_instructor ?: []);
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header (Donezo Style) -->
<div class="page-header-row">
    <div>
        <h1 class="page-title">
            <i class="bi bi-person-badge text-success me-1"></i>Faculty & Instructors
        </h1>
        <p class="page-subtitle">Create and manage professor accounts, departments, and teaching assignments.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-secondary px-3 py-2">
            Total Faculty: <strong class="text-dark ms-1"><?php echo count($instructors); ?></strong>
        </span>
        <?php if ($can_manage_instructors && $form_mode === ''): ?>
            <button type="button" class="btn btn-forest" data-modal-open="#instructorAccountModal">
                <i class="bi bi-person-plus" aria-hidden="true"></i> Add Account
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($can_manage_instructors): ?>
<div class="modal<?php echo $form_mode !== '' ? ' show' : ''; ?>" id="instructorAccountModal" role="dialog" aria-modal="true" aria-labelledby="instructorAccountModalTitle" data-modal-open-on-load="<?php echo $form_mode !== '' ? 'true' : 'false'; ?>">
    <div class="modal-dialog instructor-account-modal">
        <form method="POST" action="instructors.php<?php echo $form_mode === 'edit' ? '?edit=' . $edit_id : ($form_mode === 'add' ? '?add=1' : ''); ?>" class="account-form">
            <div class="modal-header">
                <div>
                    <div class="small text-muted mb-1">Faculty account</div>
                    <h2 class="modal-title" id="instructorAccountModalTitle"><?php echo $form_mode === 'edit' ? 'Manage Professor Account' : 'Add Professor Account'; ?></h2>
                </div>
                <button type="button" class="btn-close" data-modal-close aria-label="Close account form"></button>
            </div>
            <div class="modal-body">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="<?php echo $form_mode === 'edit' ? 'update' : 'create'; ?>">
                <?php if ($form_mode === 'edit'): ?>
                    <input type="hidden" name="instructor_id" value="<?php echo $edit_id; ?>">
                <?php endif; ?>
                <?php if ($form_error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?php echo e($form_error); ?></div>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="profFirstName">First name</label>
                        <input class="form-control" id="profFirstName" name="first_name" maxlength="50" autocomplete="given-name" value="<?php echo e($form_values['first_name'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="profMiddleName">Middle name</label>
                        <input class="form-control" id="profMiddleName" name="middle_name" maxlength="50" autocomplete="additional-name" value="<?php echo e($form_values['middle_name'] ?? ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="profLastName">Last name</label>
                        <input class="form-control" id="profLastName" name="last_name" maxlength="50" autocomplete="family-name" value="<?php echo e($form_values['last_name'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="profDepartment">Department</label>
                        <input class="form-control" id="profDepartment" name="department" maxlength="100" value="<?php echo e($form_values['department'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="profEmail">Email</label>
                        <input class="form-control" id="profEmail" name="email" type="email" maxlength="100" autocomplete="email" value="<?php echo e($form_values['email'] ?? ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="profUsername">Username</label>
                        <input class="form-control" id="profUsername" name="username" maxlength="50" autocomplete="username" value="<?php echo e($form_values['username'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profPassword"><?php echo $form_mode === 'edit' ? 'Reset password (optional)' : 'Initial password'; ?></label>
                        <div class="input-group">
                            <input class="form-control" id="profPassword" name="password" type="password" minlength="8" autocomplete="new-password" <?php echo $form_mode === 'add' || $form_mode === '' ? 'required' : ''; ?>>
                            <button type="button" class="btn btn-subtle" data-password-toggle="profPassword" aria-label="Show password" aria-pressed="false">
                                <i class="bi bi-eye" aria-hidden="true"></i> Show
                            </button>
                        </div>
                        <div class="form-text"><?php echo $form_mode === 'edit' ? 'Leave blank to keep the current password.' : 'Use at least 8 characters.'; ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profPasswordConfirm"><?php echo $form_mode === 'edit' ? 'Confirm new password' : 'Confirm password'; ?></label>
                        <div class="input-group">
                            <input class="form-control" id="profPasswordConfirm" name="password_confirm" type="password" minlength="8" autocomplete="new-password" <?php echo $form_mode === 'add' || $form_mode === '' ? 'required' : ''; ?>>
                            <button type="button" class="btn btn-subtle" data-password-toggle="profPasswordConfirm" aria-label="Show confirm password" aria-pressed="false">
                                <i class="bi bi-eye" aria-hidden="true"></i> Show
                            </button>
                        </div>
                        <div class="form-text" id="profPasswordMatchFeedback">Re-enter the password to confirm.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-forest">
                    <i class="bi bi-check-lg" aria-hidden="true"></i>
                    <?php echo $form_mode === 'edit' ? 'Save Account Changes' : 'Create Professor Account'; ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Filter and Search Card -->
<div class="card mb-4">
    <div class="card-body p-3">
        <form method="GET" action="instructors.php" class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="search" data-table-search="deanInstructorsTable" class="form-control border-start-0 ps-0" placeholder="Search by name, username, or email (live search)..." value="<?php echo e($search); ?>">
                </div>
            </div>
            <div class="col-md-4">
                <select name="department" class="form-select">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?php echo e($d); ?>" <?php echo ($dept_filter === $d) ? 'selected' : ''; ?>>
                            <?php echo e($d); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-forest flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <?php if ($search !== '' || $dept_filter !== ''): ?>
                    <a href="instructors.php" class="btn btn-subtle">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Faculty Table (Clean Light Data Table) -->
<div class="card" id="deanInstructorsCard">
    <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <h2 class="h6 mb-0 fw-bold"><i class="bi bi-person-badge text-success me-1"></i>Faculty Directory</h2>
            <span class="badge bg-secondary" data-count-for="deanInstructorsTable"><?php echo count($instructors); ?> shown</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <div class="input-group input-group-sm" style="max-width: 220px;">
                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" class="form-control border-start-0 ps-0" placeholder="Quick filter..." data-table-search="deanInstructorsTable">
            </div>
            <button type="button" class="btn btn-subtle btn-sm" data-fullscreen-target="#deanInstructorsCard" data-fullscreen-mode="viewport" aria-expanded="false" title="View faculty directory in full screen">
                <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Full Screen
            </button>
        </div>
    </div>
    <div class="table-responsive table-responsive-sticky" style="max-height: 700px;">
        <table class="table table-hover align-middle mb-0" id="deanInstructorsTable">
            <thead>
                <tr>
                    <th style="width: 50px;">#</th>
                    <th>Faculty Name</th>
                    <th>Department</th>
                    <th>User & Email</th>
                    <th>Subjects Taught</th>
                    <th class="text-center">Assigned Classes</th>
                    <th class="text-center">Students Taught</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($instructors)): ?>
                    <tr>
                        <td colspan="9" class="text-center py-5 text-muted">
                            <i class="bi bi-person-x fs-2 d-block mb-2 text-subtle"></i>
                            No faculty members match your search criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($instructors as $idx => $inst): ?>
                        <tr>
                            <td class="text-muted small"><?php echo $idx + 1; ?></td>
                            <td>
                                <div class="fw-bold text-dark">
                                    <?php echo e($inst['last_name'] . ', ' . $inst['first_name'] . ' ' . $inst['middle_name']); ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-secondary">
                                    <?php echo e($inst['department'] ?: 'Unassigned'); ?>
                                </span>
                            </td>
                            <td>
                                <div class="small text-dark fw-medium">@<?php echo e($inst['username']); ?></div>
                                <div class="small text-muted"><?php echo e($inst['email'] ?: '—'); ?></div>
                            </td>
                            <td>
                                <small class="text-muted"><?php echo e($inst['subjects_taught'] ?: 'No classes yet'); ?></small>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary">
                                    <?php echo $inst['total_classes']; ?> Classes
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-secondary">
                                    <?php echo $inst['total_students_taught']; ?> Students
                                </span>
                            </td>
                            <td class="text-center">
                                <?php if ($inst['account_status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <a href="instructor-records.php?instructor_id=<?php echo (int)$inst['instructor_id']; ?>" class="btn btn-subtle btn-sm" aria-label="View records for <?php echo e($inst['first_name'] . ' ' . $inst['last_name']); ?>">
                                        <i class="bi bi-journal-text" aria-hidden="true"></i> Records
                                    </a>
                                    <?php if ($can_manage_instructors): ?>
                                        <a href="instructors.php?edit=<?php echo (int)$inst['instructor_id']; ?>#instructorAccountModal" class="btn btn-subtle btn-sm" aria-label="Manage <?php echo e($inst['first_name'] . ' ' . $inst['last_name']); ?> account">
                                            <i class="bi bi-pencil-square" aria-hidden="true"></i> Manage
                                        </a>
                                        <form method="POST" action="instructors.php" onsubmit="return confirm('<?php echo $inst['account_status'] === 'active' ? 'Deactivate' : 'Activate'; ?> this professor account?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="instructor_id" value="<?php echo (int)$inst['instructor_id']; ?>">
                                            <button type="submit" class="btn btn-subtle btn-sm <?php echo $inst['account_status'] === 'active' ? 'text-danger' : 'text-success'; ?>">
                                                <?php echo $inst['account_status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(btn.getAttribute('data-password-toggle'));
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.innerHTML = show
                ? '<i class="bi bi-eye-slash" aria-hidden="true"></i> Hide'
                : '<i class="bi bi-eye" aria-hidden="true"></i> Show';
        });
    });

    const passwordInput = document.getElementById('profPassword');
    const confirmInput = document.getElementById('profPasswordConfirm');
    const matchFeedback = document.getElementById('profPasswordMatchFeedback');
    const accountForm = document.querySelector('#instructorAccountModal form.account-form');
    const isEditMode = <?php echo $form_mode === 'edit' ? 'true' : 'false'; ?>;

    function syncPasswordValidation() {
        if (!passwordInput || !confirmInput) return true;
        const pass = passwordInput.value;
        const confirm = confirmInput.value;
        const hasInput = pass !== '' || confirm !== '';

        if (isEditMode) {
            passwordInput.required = hasInput;
            confirmInput.required = hasInput;
        }

        if (!hasInput) {
            confirmInput.setCustomValidity('');
            if (matchFeedback) {
                matchFeedback.textContent = 'Re-enter the password to confirm.';
                matchFeedback.className = 'form-text';
            }
            return true;
        }

        if (confirm === '') {
            confirmInput.setCustomValidity('Please confirm the password.');
            if (matchFeedback) {
                matchFeedback.textContent = 'Re-enter the password to confirm.';
                matchFeedback.className = 'form-text';
            }
            return false;
        }

        if (pass !== confirm) {
            confirmInput.setCustomValidity('Passwords do not match.');
            if (matchFeedback) {
                matchFeedback.textContent = 'Passwords do not match.';
                matchFeedback.className = 'form-text text-danger';
            }
            return false;
        }

        confirmInput.setCustomValidity('');
        if (matchFeedback) {
            matchFeedback.textContent = 'Passwords match.';
            matchFeedback.className = 'form-text text-success';
        }
        return true;
    }

    if (passwordInput && confirmInput) {
        passwordInput.addEventListener('input', syncPasswordValidation);
        confirmInput.addEventListener('input', syncPasswordValidation);
        if (accountForm) {
            accountForm.addEventListener('submit', function (e) {
                if (!syncPasswordValidation()) {
                    e.preventDefault();
                    confirmInput.reportValidity();
                }
            });
        }
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
