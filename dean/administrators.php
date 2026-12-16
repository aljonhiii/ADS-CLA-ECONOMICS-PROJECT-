<?php
/**
 * Dean — System Administrator & RBAC Management
 *
 * Allows authorized administrators to create and manage additional administrator
 * accounts with granular Role-Based Access Control (RBAC) checkboxes or Full Access,
 * using a 4-step progress wizard modal with real-time validation and full audit logging.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_admin_permission('manage_admins');

$pdo = db_connect();
$current_actor = current_user();
$actor_id = (int)$current_actor['user_id'];

// Load canonical RBAC permissions catalog grouped by category
$perm_rows = $pdo->query(
    'SELECT permission_id, permission_key, label, category, description
     FROM admin_permissions
     ORDER BY permission_id ASC'
)->fetchAll();

$permissions_by_key = [];
$permissions_by_category = [];
foreach ($perm_rows as $pr) {
    $permissions_by_key[$pr['permission_key']] = $pr;
    $permissions_by_category[$pr['category']][] = $pr;
}

$form_mode = isset($_GET['add']) ? 'add' : '';
$edit_user_id = (int)($_GET['edit'] ?? 0);
if ($edit_user_id > 0) {
    $form_mode = 'edit';
}
$form_data = [];
$form_error = '';
$form_step_on_error = 1;

// Helper: count active full-access admins excluding an optional user_id
$count_other_active_full_admins = static function (PDO $pdo, int $exclude_user_id): int {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM users u
         JOIN admin_profiles ap ON ap.user_id = u.user_id
         WHERE u.role = "dean" AND u.account_status = "active" AND ap.is_full_access = 1 AND u.user_id <> ?'
    );
    $stmt->execute([$exclude_user_id]);
    return (int)$stmt->fetchColumn();
};

// Handle POST actions (create, update, toggle_status)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action_raw = $_POST['action'] ?? '';
    $action = is_scalar($action_raw) ? (string)$action_raw : '';

    if ($action === 'create' || $action === 'update') {
        $form_mode = ($action === 'create') ? 'add' : 'edit';
        $edit_user_id = ($action === 'update') ? (int)($_POST['target_user_id'] ?? 0) : 0;

        $full_name = is_scalar($_POST['full_name'] ?? null) ? trim((string)$_POST['full_name']) : '';
        $title     = is_scalar($_POST['title'] ?? null) ? trim((string)$_POST['title']) : '';
        $email     = is_scalar($_POST['email'] ?? null) ? trim((string)$_POST['email']) : '';
        $username  = is_scalar($_POST['username'] ?? null) ? trim((string)$_POST['username']) : '';
        $password  = is_scalar($_POST['password'] ?? null) ? (string)$_POST['password'] : '';
        $password_confirm = is_scalar($_POST['password_confirm'] ?? null) ? (string)$_POST['password_confirm'] : '';
        $is_full_access = !empty($_POST['is_full_access']) ? 1 : 0;

        $raw_perms = $_POST['permissions'] ?? [];
        $selected_perms = [];
        if (is_array($raw_perms)) {
            foreach ($raw_perms as $pk) {
                if (is_string($pk) && isset($permissions_by_key[$pk])) {
                    $selected_perms[] = $pk;
                }
            }
        }
        $selected_perms = array_values(array_unique($selected_perms));
        // Implied dependency: manage_instructors implies view_instructors
        if (in_array('manage_instructors', $selected_perms, true) && !in_array('view_instructors', $selected_perms, true)) {
            $selected_perms[] = 'view_instructors';
        }

        $form_data = [
            'full_name'      => $full_name,
            'title'          => $title,
            'email'          => $email,
            'username'       => $username,
            'is_full_access' => $is_full_access,
            'permissions'    => $selected_perms,
        ];

        $errors = [];
        $first_err_step = null;
        $add_err = static function (string $msg, int $step) use (&$errors, &$first_err_step): void {
            $errors[] = $msg;
            if ($first_err_step === null) {
                $first_err_step = $step;
            }
        };

        if (strlen($full_name) < 2 || strlen($full_name) > 120) {
            $add_err('Full name is required (2–120 characters).', 1);
        }
        if (strlen($title) > 100) {
            $add_err('Role / Title must be 100 characters or fewer.', 1);
        }
        if (strlen($email) > 100 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $add_err('Enter a valid email address (max 100 characters).', 1);
        }
        if ($username === '' || strlen($username) < 3 || strlen($username) > 50 || !preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
            $add_err('Username must be 3–50 characters using letters, numbers, dots, underscores, or hyphens.', 2);
        }
        if (($action === 'create' || $password !== '' || $password_confirm !== '') && strlen($password) < 8) {
            $add_err('Password must be at least 8 characters.', 2);
        }
        if (($action === 'create' || $password !== '' || $password_confirm !== '') && $password !== $password_confirm) {
            $add_err('Passwords do not match.', 2);
        }
        if ($is_full_access === 0 && empty($selected_perms)) {
            $add_err('Select Full Access or at least one granular RBAC permission.', 3);
        }
        if ($action === 'update' && $edit_user_id <= 0) {
            $add_err('Invalid administrator account selected.', 1);
        }

        // Prevent removing own admin privileges or removing last full-access admin (update only!)
        if (!$errors && $action === 'update') {
            if ($edit_user_id === $actor_id && $is_full_access === 0 && !in_array('manage_admins', $selected_perms, true)) {
                $add_err('You cannot revoke your own System Administrator & RBAC access.', 3);
            }
            if ($is_full_access === 0 && $count_other_active_full_admins($pdo, $edit_user_id) === 0) {
                $add_err('At least one active Full Access administrator must remain in the system.', 3);
            }
        }

        // Check email uniqueness
        if (!$errors && $email !== '') {
            if ($action === 'create') {
                $em_chk = $pdo->prepare('SELECT user_id FROM users WHERE email IS NOT NULL AND LOWER(email) = LOWER(?) LIMIT 1');
                $em_chk->execute([$email]);
            } else {
                $em_chk = $pdo->prepare('SELECT user_id FROM users WHERE email IS NOT NULL AND LOWER(email) = LOWER(?) AND user_id <> ? LIMIT 1');
                $em_chk->execute([$email, $edit_user_id]);
            }
            if ($em_chk->fetchColumn()) {
                $add_err('That email address is already registered to another account.', 1);
            }
        }

        // Check username uniqueness
        if (!$errors) {
            if ($action === 'create') {
                $un_chk = $pdo->prepare('SELECT user_id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1');
                $un_chk->execute([$username]);
            } else {
                $un_chk = $pdo->prepare('SELECT user_id FROM users WHERE LOWER(username) = LOWER(?) AND user_id <> ? LIMIT 1');
                $un_chk->execute([$username, $edit_user_id]);
            }
            if ($un_chk->fetchColumn()) {
                $add_err('That username is already in use.', 2);
            }
        }

        if ($errors) {
            $form_error = implode(' ', $errors);
            $form_step_on_error = $first_err_step ?? 1;
        } else {
            try {
                $pdo->beginTransaction();

                if ($action === 'create') {
                    $u_ins = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash, role, account_status)
                         VALUES (?, ?, ?, "dean", "active")'
                    );
                    $u_ins->execute([
                        $username,
                        $email !== '' ? $email : null,
                        password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $new_user_id = (int)$pdo->lastInsertId();

                    $p_ins = $pdo->prepare(
                        'INSERT INTO admin_profiles (user_id, full_name, title, is_full_access, created_by)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $p_ins->execute([
                        $new_user_id,
                        $full_name,
                        $title !== '' ? $title : 'Administrator',
                        $is_full_access,
                        $actor_id,
                    ]);

                    if ($is_full_access === 0) {
                        $uap_ins = $pdo->prepare(
                            'INSERT INTO user_admin_permissions (user_id, permission_id, granted_by)
                             VALUES (?, ?, ?)'
                        );
                        foreach ($selected_perms as $pk) {
                            $uap_ins->execute([$new_user_id, (int)$permissions_by_key[$pk]['permission_id'], $actor_id]);
                        }
                    }

                    $scope_label = $is_full_access === 1
                        ? 'Full Access (all permissions)'
                        : 'Custom RBAC (' . implode(', ', $selected_perms) . ')';
                    $aud = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                    $aud->execute([
                        $actor_id,
                        'ADMIN_ACCOUNT_CREATED',
                        "Created admin account @{$username} ({$full_name}) with {$scope_label}."
                    ]);

                    $pdo->commit();
                    set_flash('success', "Administrator account @{$username} created successfully.");
                    header('Location: administrators.php');
                    exit;
                }

                // Update existing admin
                $chk = $pdo->prepare('SELECT user_id FROM users WHERE user_id = ? AND role = "dean" FOR UPDATE');
                $chk->execute([$edit_user_id]);
                if (!$chk->fetchColumn()) {
                    $pdo->rollBack();
                    $form_error = 'Administrator account not found.';
                } else {
                    $u_upd = $pdo->prepare('UPDATE users SET username = ?, email = ? WHERE user_id = ? AND role = "dean"');
                    $u_upd->execute([$username, $email !== '' ? $email : null, $edit_user_id]);

                    if ($password !== '') {
                        $pw_upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ? AND role = "dean"');
                        $pw_upd->execute([password_hash($password, PASSWORD_DEFAULT), $edit_user_id]);
                    }

                    $ap_upd = $pdo->prepare(
                        'INSERT INTO admin_profiles (user_id, full_name, title, is_full_access, created_by)
                         VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                            full_name = VALUES(full_name),
                            title = VALUES(title),
                            is_full_access = VALUES(is_full_access)'
                    );
                    $ap_upd->execute([
                        $edit_user_id,
                        $full_name,
                        $title !== '' ? $title : 'Administrator',
                        $is_full_access,
                        $actor_id,
                    ]);

                    // Replace granular permissions
                    $del_p = $pdo->prepare('DELETE FROM user_admin_permissions WHERE user_id = ?');
                    $del_p->execute([$edit_user_id]);
                    if ($is_full_access === 0) {
                        $uap_ins = $pdo->prepare(
                            'INSERT INTO user_admin_permissions (user_id, permission_id, granted_by)
                             VALUES (?, ?, ?)'
                        );
                        foreach ($selected_perms as $pk) {
                            $uap_ins->execute([$edit_user_id, (int)$permissions_by_key[$pk]['permission_id'], $actor_id]);
                        }
                    }

                    $scope_label = $is_full_access === 1
                        ? 'Full Access (all permissions)'
                        : 'Custom RBAC (' . implode(', ', $selected_perms) . ')';
                    $aud = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                    $aud->execute([
                        $actor_id,
                        'ADMIN_ACCOUNT_UPDATED',
                        "Updated admin account @{$username} ({$full_name}); RBAC scope set to {$scope_label}."
                    ]);

                    $pdo->commit();
                    clear_admin_access_cache($edit_user_id);
                    if ($edit_user_id === $actor_id) {
                        $_SESSION['display_name'] = $full_name;
                    }
                    set_flash('success', "Administrator account @{$username} and RBAC permissions updated.");
                    header('Location: administrators.php');
                    exit;
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Admin RBAC save error: ' . $ex->getMessage());
                $form_error = $ex->getCode() === '23000'
                    ? 'That username or email is already in use.'
                    : 'Unable to save administrator account. Please try again.';
                $form_step_on_error = 2;
            }
        }
    } elseif ($action === 'toggle_status') {
        $target_user_id = (int)($_POST['target_user_id'] ?? 0);
        if ($target_user_id <= 0) {
            set_flash('danger', 'Invalid administrator account.');
            header('Location: administrators.php');
            exit;
        }
        if ($target_user_id === $actor_id) {
            set_flash('warning', 'You cannot deactivate your own active administrator account.');
            header('Location: administrators.php');
            exit;
        }
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT u.user_id, u.username, u.account_status, COALESCE(ap.full_name, u.username) AS full_name,
                        COALESCE(ap.is_full_access, 1) AS is_full_access
                 FROM users u
                 LEFT JOIN admin_profiles ap ON ap.user_id = u.user_id
                 WHERE u.user_id = ? AND u.role = "dean"
                 FOR UPDATE'
            );
            $stmt->execute([$target_user_id]);
            $target = $stmt->fetch();

            if (!$target) {
                $pdo->rollBack();
                set_flash('danger', 'Administrator account not found.');
            } else {
                $new_status = ($target['account_status'] === 'active') ? 'inactive' : 'active';
                if ($new_status === 'inactive' && (int)$target['is_full_access'] === 1 && $count_other_active_full_admins($pdo, $target_user_id) === 0) {
                    $pdo->rollBack();
                    set_flash('warning', 'Cannot deactivate the only active Full Access administrator.');
                } else {
                    $upd = $pdo->prepare('UPDATE users SET account_status = ? WHERE user_id = ? AND role = "dean"');
                    $upd->execute([$new_status, $target_user_id]);

                    $aud = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                    $aud->execute([
                        $actor_id,
                        'ADMIN_ACCOUNT_STATUS',
                        "Set admin account @{$target['username']} ({$target['full_name']}) status to {$new_status}."
                    ]);
                    $pdo->commit();
                    set_flash('success', "Administrator @{$target['username']} " . ($new_status === 'active' ? 'activated.' : 'deactivated.'));
                }
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin status toggle error: ' . $ex->getMessage());
            set_flash('danger', 'Unable to update administrator account status.');
        }
        header('Location: administrators.php');
        exit;
    }
}

// Fetch edit record if in edit mode and not overridden by POST validation failure
$edit_admin = null;
if ($form_mode === 'edit' && $edit_user_id > 0 && empty($form_data)) {
    $e_stmt = $pdo->prepare(
        'SELECT u.user_id, u.username, u.email,
                COALESCE(ap.full_name, u.username) AS full_name,
                COALESCE(ap.title, "Administrator") AS title,
                COALESCE(ap.is_full_access, 1) AS is_full_access
         FROM users u
         LEFT JOIN admin_profiles ap ON ap.user_id = u.user_id
         WHERE u.user_id = ? AND u.role = "dean"'
    );
    $e_stmt->execute([$edit_user_id]);
    $edit_admin = $e_stmt->fetch();
    if ($edit_admin) {
        $p_stmt = $pdo->prepare(
            'SELECT ap.permission_key
             FROM user_admin_permissions uap
             JOIN admin_permissions ap ON ap.permission_id = uap.permission_id
             WHERE uap.user_id = ?'
        );
        $p_stmt->execute([$edit_user_id]);
        $edit_admin['permissions'] = $p_stmt->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $form_mode = '';
        set_flash('danger', 'Administrator account not found.');
    }
}

$form_values = $form_data ?: ($edit_admin ?: [
    'full_name'      => '',
    'title'          => '',
    'email'          => '',
    'username'       => '',
    'is_full_access' => 0,
    'permissions'    => ['view_dashboard'],
]);

// Fetch all administrator accounts & their RBAC permissions
$admins_stmt = $pdo->query(
    'SELECT u.user_id, u.username, u.email, u.account_status, u.created_at,
            COALESCE(ap.full_name, u.username) AS full_name,
            COALESCE(ap.title, "Administrator") AS title,
            COALESCE(ap.is_full_access, 1) AS is_full_access,
            creator.username AS created_by_username
     FROM users u
     LEFT JOIN admin_profiles ap ON ap.user_id = u.user_id
     LEFT JOIN users creator ON ap.created_by = creator.user_id
     WHERE u.role = "dean"
     ORDER BY COALESCE(ap.is_full_access, 1) DESC, u.created_at ASC'
);
$admins = $admins_stmt->fetchAll();

// Map user_id -> list of permission rows
$user_perms_map = [];
$uap_rows = $pdo->query(
    'SELECT uap.user_id, ap.permission_key, ap.label
     FROM user_admin_permissions uap
     JOIN admin_permissions ap ON ap.permission_id = uap.permission_id
     ORDER BY ap.permission_id ASC'
)->fetchAll();
foreach ($uap_rows as $ur) {
    $user_perms_map[(int)$ur['user_id']][] = $ur;
}

// Existing usernames & emails for instant real-time duplicate validation in the wizard
$existing_identities = $pdo->query('SELECT user_id, LOWER(username) AS username, LOWER(COALESCE(email, "")) AS email FROM users')->fetchAll();

$total_admins = count($admins);
$active_admins = 0;
$full_access_admins = 0;
$active_full_access_admins = 0;
$custom_rbac_admins = 0;
foreach ($admins as $adm) {
    if ($adm['account_status'] === 'active') {
        $active_admins++;
        if ((int)$adm['is_full_access'] === 1) $active_full_access_admins++;
    }
    if ((int)$adm['is_full_access'] === 1) $full_access_admins++;
    else $custom_rbac_admins++;
}

// Fetch recent admin/RBAC audit logs for database assurance transparency
$audit_stmt = $pdo->query(
    'SELECT al.log_id, al.action, al.details, al.created_at, u.username AS actor_username
     FROM audit_logs al
     LEFT JOIN users u ON al.user_id = u.user_id
     WHERE al.action LIKE "ADMIN_%"
     ORDER BY al.log_id DESC
     LIMIT 8'
);
$admin_audit_logs = $audit_stmt->fetchAll();

$page_title = 'System Administrator & RBAC';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header-row">
    <div>
        <h1 class="page-title">
            <i class="bi bi-shield-lock text-success me-1"></i>System Administrator &amp; RBAC
        </h1>
        <p class="page-subtitle">Provision administrator accounts, enforce least-privilege Role-Based Access Control, and audit administrative changes.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-secondary px-3 py-2">
            Total Admins: <strong class="text-dark ms-1"><?php echo $total_admins; ?></strong>
        </span>
        <button type="button" class="btn btn-forest" data-modal-open="#adminAccountWizardModal" id="openAddAdminWizardBtn">
            <i class="bi bi-person-plus-fill" aria-hidden="true"></i> Create Admin Account
        </button>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card stat-card-hero">
            <div class="stat-card-header">
                <span class="stat-card-title">TOTAL ADMINISTRATORS</span>
                <span class="stat-card-arrow"><i class="bi bi-shield-check"></i></span>
            </div>
            <div class="stat-card-value"><?php echo $total_admins; ?></div>
            <div class="stat-card-footer">
                <span class="trend-pill up">RBAC Active</span>
                <span>Database-enforced scopes</span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-card-header">
                <span class="stat-card-title">ACTIVE ACCOUNTS</span>
                <span class="stat-card-arrow"><i class="bi bi-person-check"></i></span>
            </div>
            <div class="stat-card-value text-dark"><?php echo $active_admins; ?></div>
            <div class="stat-card-footer">
                <span class="trend-pill up">Enabled</span>
                <span><?php echo $total_admins - $active_admins; ?> inactive</span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-card-header">
                <span class="stat-card-title">FULL ACCESS ADMINS</span>
                <span class="stat-card-arrow"><i class="bi bi-key"></i></span>
            </div>
            <div class="stat-card-value text-dark"><?php echo $full_access_admins; ?></div>
            <div class="stat-card-footer">
                <span class="badge bg-primary">Unrestricted</span>
                <span>All <?php echo count($perm_rows); ?> permissions</span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-card-header">
                <span class="stat-card-title">CUSTOM RBAC ADMINS</span>
                <span class="stat-card-arrow"><i class="bi bi-sliders"></i></span>
            </div>
            <div class="stat-card-value text-dark"><?php echo $custom_rbac_admins; ?></div>
            <div class="stat-card-footer">
                <span class="badge bg-info">Least Privilege</span>
                <span>Scoped by checkbox policy</span>
            </div>
        </div>
    </div>
</div>

<!-- Administrators Directory Table -->
<div class="card mb-4" id="adminAccountsCard">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-people-fill me-2 text-success"></i>Administrator Accounts &amp; Assigned RBAC Permissions</span>
        <div class="d-flex align-items-center gap-2">
            <div class="input-group input-group-sm" style="max-width: 240px;">
                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" class="form-control border-start-0 ps-0" placeholder="Filter admins or perms..." data-table-search="adminAccountsTable">
            </div>
            <button type="button" class="btn btn-sm btn-subtle" data-fullscreen-target="#adminAccountsCard" aria-expanded="false">
                <i class="bi bi-arrows-fullscreen me-1"></i>Full Screen
            </button>
        </div>
    </div>
    <div class="table-responsive table-responsive-sticky" style="max-height: 600px;">
        <table class="table table-hover align-middle mb-0" id="adminAccountsTable">
            <thead>
                <tr>
                    <th style="width: 50px;">#</th>
                    <th>Administrator</th>
                    <th>Username &amp; Email</th>
                    <th>Access Level &amp; Granted Permissions</th>
                    <th class="text-center">Status</th>
                    <th>Created</th>
                    <th class="text-end" style="width: 195px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($admins as $idx => $adm):
                    $uid = (int)$adm['user_id'];
                    $is_self = ($uid === $actor_id);
                    $is_full = ((int)$adm['is_full_access'] === 1);
                    $granted_list = $user_perms_map[$uid] ?? [];
                    $granted_keys = array_column($granted_list, 'permission_key');
                    $edit_payload = [
                        'user_id'        => $uid,
                        'full_name'      => $adm['full_name'],
                        'title'          => $adm['title'],
                        'email'          => $adm['email'] ?? '',
                        'username'       => $adm['username'],
                        'is_full_access' => $is_full,
                        'permissions'    => $granted_keys,
                        'is_self'        => $is_self,
                        'is_sole_full'   => ($is_full && $adm['account_status'] === 'active' && $active_full_access_admins <= 1),
                    ];
                ?>
                    <tr>
                        <td class="text-muted small"><?php echo $idx + 1; ?></td>
                        <td>
                            <div class="fw-bold text-dark">
                                <?php echo e($adm['full_name']); ?>
                                <?php if ($is_self): ?>
                                    <span class="badge bg-primary ms-1">You</span>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted"><?php echo e($adm['title']); ?></small>
                        </td>
                        <td>
                            <div class="small fw-semibold text-dark">@<?php echo e($adm['username']); ?></div>
                            <div class="small text-muted"><?php echo e($adm['email'] ?: '—'); ?></div>
                        </td>
                        <td>
                            <?php if ($is_full): ?>
                                <span class="badge bg-success"><i class="bi bi-shield-fill-check me-1"></i>Full Access (All <?php echo count($perm_rows); ?> Permissions)</span>
                            <?php elseif (empty($granted_list)): ?>
                                <span class="badge bg-warning">No Permissions Assigned</span>
                            <?php else: ?>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($granted_list as $gp): ?>
                                        <span class="badge bg-light text-dark border" style="font-size: 0.72rem;"><?php echo e($gp['label']); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($adm['account_status'] === 'active'): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted">
                            <div><?php echo date('M j, Y', strtotime($adm['created_at'])); ?></div>
                            <?php if (!empty($adm['created_by_username'])): ?>
                                <span class="small">by @<?php echo e($adm['created_by_username']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-1">
                                <button type="button"
                                        class="btn btn-subtle btn-sm"
                                        data-edit-admin="<?php echo e(json_encode($edit_payload)); ?>">
                                    <i class="bi bi-sliders me-1"></i>Edit &amp; RBAC
                                </button>
                                <?php if (!$is_self): ?>
                                    <button type="button"
                                            class="btn btn-subtle btn-sm <?php echo $adm['account_status'] === 'active' ? 'text-danger' : 'text-success'; ?>"
                                            data-admin-toggle-open="true"
                                            data-target-user-id="<?php echo $uid; ?>"
                                            data-target-name="<?php echo e($adm['full_name'] . ' (@' . $adm['username'] . ')'); ?>"
                                            data-next-action="<?php echo $adm['account_status'] === 'active' ? 'Deactivate' : 'Activate'; ?>">
                                        <?php echo $adm['account_status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Recent RBAC & Admin Audit Logs -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-check me-2 text-success"></i>Recent Administrator &amp; RBAC Audit Log</span>
        <span class="badge bg-secondary">Database Assurance Trail</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 170px;">Timestamp</th>
                    <th style="width: 140px;">Actor</th>
                    <th style="width: 210px;">Event</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($admin_audit_logs)): ?>
                    <tr>
                        <td colspan="4" class="text-center py-4 text-muted">No administrator provisioning or RBAC audit events recorded yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($admin_audit_logs as $log): ?>
                        <tr>
                            <td class="small text-muted"><?php echo date('M j, Y g:i A', strtotime($log['created_at'])); ?></td>
                            <td class="small fw-semibold text-dark">@<?php echo e($log['actor_username'] ?: 'system'); ?></td>
                            <td><span class="badge bg-primary font-monospace" style="font-size: 0.72rem;"><?php echo e($log['action']); ?></span></td>
                            <td class="small text-secondary"><?php echo e($log['details']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════ -->
<!-- 4-STEP PROGRESS WIZARD MODAL: Create / Edit Admin Account & RBAC -->
<!-- ═══════════════════════════════════════════════════════════════ -->
<div class="modal<?php echo $form_mode !== '' ? ' show' : ''; ?>"
     id="adminAccountWizardModal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="adminWizardModalTitle"
     data-modal-open-on-load="<?php echo $form_mode !== '' ? 'true' : 'false'; ?>">
    <div class="modal-dialog admin-wizard-dialog">
        <form method="POST"
              action="administrators.php"
              id="adminAccountWizardForm"
              class="account-form"
              novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" id="admWizardAction" value="<?php echo $form_mode === 'edit' ? 'update' : 'create'; ?>">
            <input type="hidden" name="target_user_id" id="admWizardTargetUserId" value="<?php echo $form_mode === 'edit' ? $edit_user_id : ''; ?>">

            <div class="modal-header">
                <div>
                    <div class="small text-muted mb-1" id="adminWizardSubtitle">System Administrator Provisioning</div>
                    <h2 class="modal-title" id="adminWizardModalTitle">
                        <i class="bi bi-shield-lock-fill text-success"></i>
                        <span id="adminWizardTitleText"><?php echo $form_mode === 'edit' ? 'Edit Administrator & RBAC Policy' : 'Create New Administrator Account'; ?></span>
                    </h2>
                </div>
                <button type="button" class="btn-close" data-modal-close aria-label="Close wizard"></button>
            </div>

            <!-- 4-Step Chevron Progress Tracker -->
            <div class="wizard-stepper-wrap">
                <ol class="wizard-chevron-stepper" id="adminWizardStepper" aria-label="Account creation progress">
                    <li class="wizard-step-item is-active" data-step-indicator="1">
                        <button type="button" class="wizard-step-btn" data-goto-step="1">
                            <span class="wizard-step-num">1</span>
                            <span class="wizard-step-label">Admin Profile</span>
                        </button>
                    </li>
                    <li class="wizard-step-item" data-step-indicator="2">
                        <button type="button" class="wizard-step-btn" data-goto-step="2">
                            <span class="wizard-step-num">2</span>
                            <span class="wizard-step-label">Credentials</span>
                        </button>
                    </li>
                    <li class="wizard-step-item" data-step-indicator="3">
                        <button type="button" class="wizard-step-btn" data-goto-step="3">
                            <span class="wizard-step-num">3</span>
                            <span class="wizard-step-label">RBAC Access</span>
                        </button>
                    </li>
                    <li class="wizard-step-item" data-step-indicator="4">
                        <button type="button" class="wizard-step-btn" data-goto-step="4">
                            <span class="wizard-step-num">4</span>
                            <span class="wizard-step-label">Review &amp; Submit</span>
                        </button>
                    </li>
                </ol>
                <div class="wizard-progress-track" aria-hidden="true">
                    <div class="wizard-progress-fill" id="adminWizardProgressFill" style="width: 25%;"></div>
                </div>
            </div>

            <div class="modal-body">
                <?php if ($form_error !== ''): ?>
                    <div class="alert alert-danger mb-3" id="adminWizardServerError" role="alert">
                        <i class="bi bi-exclamation-octagon-fill me-2"></i>
                        <span><?php echo e($form_error); ?></span>
                    </div>
                <?php endif; ?>

                <div class="alert alert-danger mb-3 d-none" id="adminWizardInlineError" role="alert"></div>

                <!-- STEP 1: Admin Profile -->
                <div class="wizard-step-pane is-active" data-wizard-step="1">
                    <div class="mb-3">
                        <h6 class="fw-bold text-dark mb-1">Step 1: Administrator Identity</h6>
                        <p class="small text-muted mb-0">Enter the administrator's display name, institutional title, and contact email.</p>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="admFullName">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="admFullName" name="full_name" minlength="2" maxlength="120"
                                   placeholder="e.g. Dr. Maria Elena Santos"
                                   value="<?php echo e($form_values['full_name'] ?? ''); ?>" required>
                            <span class="field-feedback" id="admFullNameFeedback"></span>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="admTitle">Role / Title</label>
                            <input type="text" class="form-control" id="admTitle" name="title" maxlength="100"
                                   placeholder="e.g. Assistant Dean, Records Auditor"
                                   value="<?php echo e($form_values['title'] ?? ''); ?>">
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                <button type="button" class="preset-badge-btn py-0 px-2" style="font-size:0.72rem;" data-title-chip="Assistant Dean">Assistant Dean</button>
                                <button type="button" class="preset-badge-btn py-0 px-2" style="font-size:0.72rem;" data-title-chip="Records Auditor">Records Auditor</button>
                                <button type="button" class="preset-badge-btn py-0 px-2" style="font-size:0.72rem;" data-title-chip="Faculty Coordinator">Faculty Coordinator</button>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="admEmail">Email Address</label>
                            <input type="email" class="form-control" id="admEmail" name="email" maxlength="100"
                                   placeholder="e.g. assistant.dean@wmsu.edu.ph"
                                   value="<?php echo e($form_values['email'] ?? ''); ?>">
                            <span class="field-feedback" id="admEmailFeedback">Optional institutional email used for account identification and login.</span>
                        </div>
                    </div>
                </div>

                <!-- STEP 2: Login Credentials -->
                <div class="wizard-step-pane" data-wizard-step="2">
                    <div class="mb-3">
                        <h6 class="fw-bold text-dark mb-1">Step 2: Login Credentials</h6>
                        <p class="small text-muted mb-0">Configure a unique sign-in username and a strong password (minimum 8 characters).</p>
                    </div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="admUsername">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="admUsername" name="username" minlength="3" maxlength="50"
                                   pattern="[A-Za-z0-9._-]+" autocomplete="username"
                                   placeholder="e.g. asst_dean_santos"
                                   value="<?php echo e($form_values['username'] ?? ''); ?>" required>
                            <span class="field-feedback" id="admUsernameFeedback">3–50 characters: letters, numbers, dots (.), underscores (_), or hyphens (-).</span>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="admPassword" id="admPasswordLabel">
                                <?php echo $form_mode === 'edit' ? 'Reset Password (Optional)' : 'Password <span class="text-danger">*</span>'; ?>
                            </label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="admPassword" name="password"
                                       minlength="8" autocomplete="new-password"
                                       <?php echo $form_mode === 'edit' ? '' : 'required'; ?>>
                                <button type="button" class="btn btn-subtle" data-adm-pw-toggle="admPassword" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="pw-strength-wrap" id="admPwStrengthWrap">
                                <div class="pw-strength-bar"><div class="pw-strength-fill" id="admPwStrengthFill"></div></div>
                                <div class="pw-checklist">
                                    <span class="pw-rule" data-pw-rule="len"><i class="bi bi-circle me-1"></i>8+ chars</span>
                                    <span class="pw-rule" data-pw-rule="alpha"><i class="bi bi-circle me-1"></i>Letter</span>
                                    <span class="pw-rule" data-pw-rule="num"><i class="bi bi-circle me-1"></i>Number</span>
                                    <span class="pw-rule" data-pw-rule="strong"><i class="bi bi-circle me-1"></i>Upper/Symbol</span>
                                </div>
                            </div>
                            <span class="field-feedback" id="admPasswordFeedback"></span>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="admPasswordConfirm" id="admPasswordConfirmLabel">
                                <?php echo $form_mode === 'edit' ? 'Confirm New Password' : 'Confirm Password <span class="text-danger">*</span>'; ?>
                            </label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="admPasswordConfirm" name="password_confirm"
                                       minlength="8" autocomplete="new-password"
                                       <?php echo $form_mode === 'edit' ? '' : 'required'; ?>>
                                <button type="button" class="btn btn-subtle" data-adm-pw-toggle="admPasswordConfirm" aria-label="Show confirm password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <span class="field-feedback" id="admPwMatchText">Re-enter password to confirm.</span>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: RBAC Permissions -->
                <div class="wizard-step-pane" data-wizard-step="3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h6 class="fw-bold text-dark mb-1">Step 3: Role-Based Access Control (RBAC)</h6>
                            <p class="small text-muted mb-0">Grant Full Access or check only the specific modules this administrator may use.</p>
                        </div>
                        <span class="badge bg-primary" id="rbacSelectedCounter">0 permissions selected</span>
                    </div>

                    <div class="alert alert-warning py-2 small mb-3 d-none" id="rbacSelfLockNotice">
                        <i class="bi bi-shield-exclamation me-1"></i>
                        <span>This account is currently the only active Full Access administrator. Create another Full Access administrator first before restricting this account.</span>
                    </div>

                    <!-- Full Access Toggle Banner -->
                    <label class="rbac-full-access-card mb-3" for="admFullAccessCheck">
                        <div class="d-flex align-items-start gap-3">
                            <input type="checkbox"
                                   class="form-check-input mt-1"
                                   id="admFullAccessCheck"
                                   name="is_full_access"
                                   value="1"
                                   <?php echo !empty($form_values['is_full_access']) ? 'checked' : ''; ?>>
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fw-bold text-dark">Full Access (Super Administrator)</span>
                                    <span class="badge bg-success">All <?php echo count($perm_rows); ?> Permissions</span>
                                </div>
                                <div class="small text-muted mt-1">
                                    Grants unrestricted access to every current admin module, faculty account management, oversight reports, and RBAC provisioning.
                                </div>
                            </div>
                        </div>
                    </label>

                    <!-- Quick RBAC Role Presets -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3" id="rbacPresetBar">
                        <span class="small text-muted fw-semibold">Quick Templates:</span>
                        <button type="button" class="preset-badge-btn" data-rbac-preset="view_dashboard,view_attendance,view_grades">
                            <i class="bi bi-clipboard-check text-success"></i> Audit Viewer (Attendance &amp; Grades)
                        </button>
                        <button type="button" class="preset-badge-btn" data-rbac-preset="view_dashboard,view_instructors,manage_instructors">
                            <i class="bi bi-person-badge text-success"></i> Faculty Manager
                        </button>
                        <button type="button" class="preset-badge-btn" data-rbac-preset="view_dashboard,view_students,view_subjects,view_classes">
                            <i class="bi bi-book text-success"></i> Academic Directory Viewer
                        </button>
                        <button type="button" class="preset-badge-btn" data-rbac-preset="">
                            <i class="bi bi-x-circle text-muted"></i> Clear
                        </button>
                    </div>

                    <!-- Granular Permission Checkboxes by Category -->
                    <div class="rbac-categories-grid" id="rbacPermissionsGrid">
                        <?php
                        $checked_keys = is_array($form_values['permissions'] ?? null) ? $form_values['permissions'] : [];
                        foreach ($permissions_by_category as $category => $cat_perms):
                        ?>
                            <div class="rbac-category-box">
                                <div class="rbac-category-title"><?php echo e($category); ?></div>
                                <div class="d-flex flex-column gap-2">
                                    <?php foreach ($cat_perms as $perm):
                                        $pk = $perm['permission_key'];
                                        $is_checked = !empty($form_values['is_full_access']) || in_array($pk, $checked_keys, true);
                                    ?>
                                        <label class="rbac-perm-option">
                                            <input type="checkbox"
                                                   class="form-check-input rbac-perm-checkbox"
                                                   name="permissions[]"
                                                   value="<?php echo e($pk); ?>"
                                                   data-perm-label="<?php echo e($perm['label']); ?>"
                                                   <?php echo $is_checked ? 'checked' : ''; ?>>
                                            <span class="rbac-perm-text">
                                                <span class="rbac-perm-name"><?php echo e($perm['label']); ?></span>
                                                <span class="rbac-perm-desc"><?php echo e($perm['description']); ?></span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- STEP 4: Review & Confirm -->
                <div class="wizard-step-pane" data-wizard-step="4">
                    <div class="mb-3">
                        <h6 class="fw-bold text-dark mb-1">Step 4: Review &amp; Confirm</h6>
                        <p class="small text-muted mb-0">Verify the administrator profile, username, and assigned RBAC scope before saving.</p>
                    </div>

                    <div class="rbac-review-card mb-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="small text-muted text-uppercase fw-bold">Full Name</span>
                                    <button type="button" class="btn btn-sm btn-subtle py-0 px-2" style="font-size:0.7rem;" data-goto-step="1">Edit</button>
                                </div>
                                <div class="fw-bold text-dark" id="revFullName">—</div>
                            </div>
                            <div class="col-md-6">
                                <div class="small text-muted text-uppercase fw-bold">Role / Title</div>
                                <div class="fw-semibold text-dark" id="revTitle">Administrator</div>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="small text-muted text-uppercase fw-bold">Username</span>
                                    <button type="button" class="btn btn-sm btn-subtle py-0 px-2" style="font-size:0.7rem;" data-goto-step="2">Edit</button>
                                </div>
                                <div class="font-monospace fw-bold text-dark" id="revUsername">—</div>
                            </div>
                            <div class="col-md-6">
                                <div class="small text-muted text-uppercase fw-bold">Email Address</div>
                                <div class="text-dark" id="revEmail">—</div>
                            </div>
                            <div class="col-12 border-top pt-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small text-muted text-uppercase fw-bold">RBAC Access Scope</span>
                                    <button type="button" class="btn btn-sm btn-subtle py-0 px-2" style="font-size:0.7rem;" data-goto-step="3">Edit</button>
                                </div>
                                <div id="revAccessScope" class="d-flex flex-wrap gap-1"></div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info mb-0 small">
                        <i class="bi bi-shield-check fs-5 me-2"></i>
                        <span>All permission changes are enforced server-side across Dean pages and export APIs and recorded in <code>audit_logs</code> for database assurance.</span>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-subtle d-none" id="adminWizardPrevBtn">
                        <i class="bi bi-arrow-left me-1"></i>Back
                    </button>
                    <button type="button" class="btn btn-forest" id="adminWizardNextBtn">
                        Next<i class="bi bi-arrow-right ms-1"></i>
                    </button>
                    <button type="submit" class="btn btn-forest d-none" id="adminWizardSubmitBtn">
                        <i class="bi bi-check-lg me-1"></i>
                        <span id="adminWizardSubmitText"><?php echo $form_mode === 'edit' ? 'Save Admin & RBAC' : 'Create Admin Account'; ?></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Confirm Activate/Deactivate Admin Modal -->
<div class="modal" id="adminToggleStatusModal" role="dialog" aria-modal="true" aria-labelledby="adminToggleStatusTitle">
    <div class="modal-dialog">
        <form method="POST" action="administrators.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="toggle_status">
            <input type="hidden" name="target_user_id" id="toggleAdminUserId" value="">
            <div class="modal-header">
                <div>
                    <div class="small text-muted mb-1">Administrator Status</div>
                    <h2 class="modal-title" id="adminToggleStatusTitle">Confirm Account Change</h2>
                </div>
                <button type="button" class="btn-close" data-modal-close aria-label="Close confirmation"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0" id="toggleAdminConfirmBody">Are you sure you want to update this administrator's account status?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-forest" id="toggleAdminConfirmBtn">Confirm</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wizardModal = document.getElementById('adminAccountWizardModal');
    const form = document.getElementById('adminAccountWizardForm');
    if (!form || !wizardModal) return;

    const existingIdentities = <?php echo json_encode($existing_identities, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    const actorUserId = <?php echo $actor_id; ?>;
    const totalSteps = 4;

    let isEditMode = <?php echo $form_mode === 'edit' ? 'true' : 'false'; ?>;
    let editingUserId = <?php echo $form_mode === 'edit' ? $edit_user_id : 0; ?>;
    let isSoleActiveFullAdmin = false;
    let currentStep = <?php echo (int)$form_step_on_error; ?>;
    let highestVisitedStep = isEditMode ? totalSteps : currentStep;

    const actionInput = document.getElementById('admWizardAction');
    const targetUserIdInput = document.getElementById('admWizardTargetUserId');
    const titleTextEl = document.getElementById('adminWizardTitleText');
    const submitTextEl = document.getElementById('adminWizardSubmitText');
    const serverErrorEl = document.getElementById('adminWizardServerError');
    const inlineError = document.getElementById('adminWizardInlineError');
    const selfLockNotice = document.getElementById('rbacSelfLockNotice');

    const panes = form.querySelectorAll('.wizard-step-pane');
    const stepItems = form.querySelectorAll('.wizard-step-item');
    const progressFill = document.getElementById('adminWizardProgressFill');
    const prevBtn = document.getElementById('adminWizardPrevBtn');
    const nextBtn = document.getElementById('adminWizardNextBtn');
    const submitBtn = document.getElementById('adminWizardSubmitBtn');

    const fullNameInput = document.getElementById('admFullName');
    const fullNameFeedback = document.getElementById('admFullNameFeedback');
    const titleInput = document.getElementById('admTitle');
    const emailInput = document.getElementById('admEmail');
    const emailFeedback = document.getElementById('admEmailFeedback');
    const usernameInput = document.getElementById('admUsername');
    const usernameFeedback = document.getElementById('admUsernameFeedback');
    const passInput = document.getElementById('admPassword');
    const passLabel = document.getElementById('admPasswordLabel');
    const passFeedback = document.getElementById('admPasswordFeedback');
    const confirmInput = document.getElementById('admPasswordConfirm');
    const confirmLabel = document.getElementById('admPasswordConfirmLabel');
    const pwMatchText = document.getElementById('admPwMatchText');
    const pwStrengthFill = document.getElementById('admPwStrengthFill');
    const pwRules = form.querySelectorAll('[data-pw-rule]');

    const fullAccessCheck = document.getElementById('admFullAccessCheck');
    const permCheckboxes = Array.from(form.querySelectorAll('.rbac-perm-checkbox'));
    const counterBadge = document.getElementById('rbacSelectedCounter');
    const presetBar = document.getElementById('rbacPresetBar');

    function setFieldState(input, feedbackEl, state, msg) {
        if (!input) return;
        input.classList.remove('is-valid', 'is-invalid');
        if (state === 'error') input.classList.add('is-invalid');
        else if (state === 'ok') input.classList.add('is-valid');

        if (feedbackEl) {
            feedbackEl.className = 'field-feedback' + (state === 'error' ? ' is-error' : (state === 'ok' ? ' is-ok' : ''));
            feedbackEl.textContent = msg;
        }
    }

    function showBannerError(msg) {
        if (!inlineError) return;
        inlineError.innerHTML = '<i class="bi bi-exclamation-circle-fill me-2"></i><span>' + msg + '</span>';
        inlineError.classList.remove('d-none');
    }
    function clearBannerError() {
        if (!inlineError) return;
        inlineError.textContent = '';
        inlineError.classList.add('d-none');
    }

    function isDuplicateUsername(val) {
        const lower = val.toLowerCase();
        return existingIdentities.some(u => u.username === lower && Number(u.user_id) !== editingUserId);
    }

    function isDuplicateEmail(val) {
        const lower = val.toLowerCase();
        if (!lower) return false;
        return existingIdentities.some(u => u.email !== '' && u.email === lower && Number(u.user_id) !== editingUserId);
    }

    function checkFullName(showEmptyError) {
        const v = fullNameInput.value.trim();
        if (v === '') {
            setFieldState(fullNameInput, fullNameFeedback, showEmptyError ? 'error' : '', showEmptyError ? 'Full name is required.' : '');
            return false;
        }
        if (v.length < 2) {
            setFieldState(fullNameInput, fullNameFeedback, 'error', 'Enter at least 2 characters.');
            return false;
        }
        setFieldState(fullNameInput, fullNameFeedback, 'ok', 'Looks good.');
        return true;
    }

    function checkEmail() {
        const v = emailInput.value.trim();
        if (v === '') {
            setFieldState(emailInput, emailFeedback, '', 'Optional institutional email used for account identification and login.');
            return true;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
            setFieldState(emailInput, emailFeedback, 'error', 'Enter a valid email address (e.g. name@wmsu.edu.ph).');
            return false;
        }
        if (isDuplicateEmail(v)) {
            setFieldState(emailInput, emailFeedback, 'error', 'That email address is already registered to another account.');
            return false;
        }
        setFieldState(emailInput, emailFeedback, 'ok', 'Email is available.');
        return true;
    }

    function checkUsername(showEmptyError) {
        const v = usernameInput.value.trim();
        if (v === '') {
            setFieldState(usernameInput, usernameFeedback, showEmptyError ? 'error' : '', showEmptyError ? 'Username is required.' : '3–50 characters: letters, numbers, dots (.), underscores (_), or hyphens (-).');
            return false;
        }
        if (v.length < 3 || !/^[A-Za-z0-9._-]+$/.test(v)) {
            setFieldState(usernameInput, usernameFeedback, 'error', 'Use 3–50 characters: letters, numbers, dots, underscores, or hyphens only.');
            return false;
        }
        if (isDuplicateUsername(v)) {
            setFieldState(usernameInput, usernameFeedback, 'error', 'That username is already taken. Choose another one.');
            return false;
        }
        setFieldState(usernameInput, usernameFeedback, 'ok', 'Username is available.');
        return true;
    }

    function updatePasswordStrength() {
        const p = passInput.value;
        const rules = {
            len: p.length >= 8,
            alpha: /[A-Za-z]/.test(p),
            num: /\d/.test(p),
            strong: /[A-Z]/.test(p) || /[^A-Za-z0-9]/.test(p)
        };
        let score = 0;
        pwRules.forEach(function (el) {
            const key = el.getAttribute('data-pw-rule');
            const met = Boolean(rules[key]);
            if (met) score++;
            el.classList.toggle('is-met', met);
            const icon = el.querySelector('i');
            if (icon) icon.className = met ? 'bi bi-check-circle-fill me-1' : 'bi bi-circle me-1';
        });

        if (pwStrengthFill) {
            const pct = p === '' ? 0 : Math.min(100, score * 25);
            const color = score <= 1 ? '#ef4444' : (score === 2 ? '#f59e0b' : (score === 3 ? '#0ea5e9' : '#16a34a'));
            pwStrengthFill.style.width = pct + '%';
            pwStrengthFill.style.backgroundColor = color;
        }
    }

    function checkPasswords(showEmptyError) {
        updatePasswordStrength();
        const p = passInput.value;
        const c = confirmInput.value;
        const requiredNow = !isEditMode || p !== '' || c !== '';

        if (!requiredNow) {
            setFieldState(passInput, passFeedback, '', 'Leave blank to keep the existing password.');
            setFieldState(confirmInput, pwMatchText, '', '');
            return true;
        }

        let valid = true;
        if (p === '') {
            setFieldState(passInput, passFeedback, showEmptyError ? 'error' : '', showEmptyError ? 'Password is required.' : '');
            valid = false;
        } else if (p.length < 8) {
            setFieldState(passInput, passFeedback, 'error', 'Password must be at least 8 characters.');
            valid = false;
        } else {
            setFieldState(passInput, passFeedback, 'ok', 'Password length met.');
        }

        if (c === '') {
            setFieldState(confirmInput, pwMatchText, showEmptyError ? 'error' : '', showEmptyError ? 'Please confirm the password.' : 'Re-enter password to confirm.');
            valid = false;
        } else if (p !== c) {
            setFieldState(confirmInput, pwMatchText, 'error', 'Passwords do not match.');
            valid = false;
        } else {
            setFieldState(confirmInput, pwMatchText, 'ok', 'Passwords match.');
        }

        return valid;
    }

    function syncRbacUI() {
        if (isEditMode && isSoleActiveFullAdmin) {
            fullAccessCheck.checked = true;
            if (selfLockNotice) selfLockNotice.classList.remove('d-none');
        } else if (selfLockNotice) {
            selfLockNotice.classList.add('d-none');
        }

        const full = fullAccessCheck.checked;
        permCheckboxes.forEach(function (cb) {
            if (full) {
                cb.checked = true;
                cb.disabled = true;
            } else {
                cb.disabled = false;
            }
            cb.closest('.rbac-perm-option')?.classList.toggle('is-checked', cb.checked);
        });
        if (presetBar) {
            presetBar.style.opacity = full ? '0.45' : '1';
            presetBar.style.pointerEvents = full ? 'none' : 'auto';
        }
        const checkedCount = permCheckboxes.filter(cb => cb.checked).length;
        if (counterBadge) {
            counterBadge.textContent = full
                ? `Full Access (All ${permCheckboxes.length} permissions)`
                : `${checkedCount} of ${permCheckboxes.length} selected`;
            counterBadge.className = full ? 'badge bg-success' : (checkedCount > 0 ? 'badge bg-primary' : 'badge bg-warning');
        }
    }

    function clearAllFieldStates() {
        [fullNameInput, emailInput, usernameInput, passInput, confirmInput].forEach(function (inp) {
            if (inp) inp.classList.remove('is-valid', 'is-invalid');
        });
        fullNameFeedback.textContent = '';
        fullNameFeedback.className = 'field-feedback';
        emailFeedback.textContent = 'Optional institutional email used for account identification and login.';
        emailFeedback.className = 'field-feedback';
        usernameFeedback.textContent = '3–50 characters: letters, numbers, dots (.), underscores (_), or hyphens (-).';
        usernameFeedback.className = 'field-feedback';
        passFeedback.textContent = '';
        passFeedback.className = 'field-feedback';
        pwMatchText.textContent = 'Re-enter password to confirm.';
        pwMatchText.className = 'field-feedback';
        if (serverErrorEl) serverErrorEl.classList.add('d-none');
        clearBannerError();
    }

    // Reset modal cleanly into CREATE mode (fixes edit->create mode contamination!)
    function openCreateWizard() {
        isEditMode = false;
        editingUserId = 0;
        isSoleActiveFullAdmin = false;
        highestVisitedStep = 1;

        form.action = 'administrators.php';
        actionInput.value = 'create';
        targetUserIdInput.value = '';
        if (titleTextEl) titleTextEl.textContent = 'Create New Administrator Account';
        if (submitTextEl) submitTextEl.textContent = 'Create Admin Account';
        if (passLabel) passLabel.innerHTML = 'Password <span class="text-danger">*</span>';
        if (confirmLabel) confirmLabel.innerHTML = 'Confirm Password <span class="text-danger">*</span>';
        passInput.required = true;
        confirmInput.required = true;

        fullNameInput.value = '';
        titleInput.value = '';
        emailInput.value = '';
        usernameInput.value = '';
        passInput.value = '';
        confirmInput.value = '';

        fullAccessCheck.checked = false;
        permCheckboxes.forEach(cb => { cb.checked = (cb.value === 'view_dashboard'); cb.disabled = false; });

        clearAllFieldStates();
        updatePasswordStrength();
        syncRbacUI();
        renderStep(1);

        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, '', 'administrators.php');
        }
    }

    // Populate modal cleanly into EDIT mode from button payload
    function openEditWizard(data) {
        isEditMode = true;
        editingUserId = Number(data.user_id) || 0;
        isSoleActiveFullAdmin = Boolean(data.is_sole_full);
        highestVisitedStep = totalSteps;

        form.action = 'administrators.php?edit=' + editingUserId;
        actionInput.value = 'update';
        targetUserIdInput.value = String(editingUserId);
        if (titleTextEl) titleTextEl.textContent = 'Edit Administrator & RBAC Policy';
        if (submitTextEl) submitTextEl.textContent = 'Save Admin & RBAC';
        if (passLabel) passLabel.textContent = 'Reset Password (Optional)';
        if (confirmLabel) confirmLabel.textContent = 'Confirm New Password';
        passInput.required = false;
        confirmInput.required = false;

        fullNameInput.value = data.full_name || '';
        titleInput.value = data.title || '';
        emailInput.value = data.email || '';
        usernameInput.value = data.username || '';
        passInput.value = '';
        confirmInput.value = '';

        fullAccessCheck.checked = Boolean(data.is_full_access);
        const granted = Array.isArray(data.permissions) ? data.permissions : [];
        permCheckboxes.forEach(cb => {
            cb.checked = fullAccessCheck.checked || granted.includes(cb.value);
        });

        clearAllFieldStates();
        updatePasswordStrength();
        syncRbacUI();
        renderStep(1);

        wizardModal.classList.add('show');
        document.body.style.overflow = 'hidden';
        setTimeout(() => fullNameInput.focus(), 100);
    }

    // Bind live field listeners
    fullNameInput.addEventListener('input', () => checkFullName(false));
    emailInput.addEventListener('input', checkEmail);
    usernameInput.addEventListener('input', () => {
        usernameInput.value = usernameInput.value.replace(/\s+/g, '');
        checkUsername(false);
    });
    passInput.addEventListener('input', () => checkPasswords(false));
    confirmInput.addEventListener('input', () => checkPasswords(false));

    // Title quick suggestion chips
    form.querySelectorAll('[data-title-chip]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            titleInput.value = this.getAttribute('data-title-chip');
            titleInput.focus();
        });
    });

    // RBAC checkboxes & Full Access toggle
    fullAccessCheck.addEventListener('change', function () {
        if (isEditMode && isSoleActiveFullAdmin && !fullAccessCheck.checked) {
            fullAccessCheck.checked = true;
            showBannerError('At least one active Full Access administrator must remain in the system.');
            return;
        }
        clearBannerError();
        syncRbacUI();
    });

    permCheckboxes.forEach(function (cb) {
        cb.addEventListener('change', function () {
            clearBannerError();
            if (cb.value === 'manage_instructors' && cb.checked) {
                const viewInst = permCheckboxes.find(c => c.value === 'view_instructors');
                if (viewInst) viewInst.checked = true;
            }
            if (cb.value === 'view_instructors' && !cb.checked) {
                const manageInst = permCheckboxes.find(c => c.value === 'manage_instructors');
                if (manageInst) manageInst.checked = false;
            }
            if (isEditMode && editingUserId === actorUserId && cb.value === 'manage_admins' && !cb.checked) {
                cb.checked = true;
                showBannerError('You cannot revoke your own System Administrator & RBAC permission.');
            }
            syncRbacUI();
        });
    });

    document.querySelectorAll('[data-rbac-preset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (isEditMode && isSoleActiveFullAdmin) return;
            const keys = (this.getAttribute('data-rbac-preset') || '').split(',').filter(Boolean);
            fullAccessCheck.checked = false;
            permCheckboxes.forEach(cb => { cb.checked = keys.includes(cb.value); });
            if (isEditMode && editingUserId === actorUserId) {
                const selfAdm = permCheckboxes.find(c => c.value === 'manage_admins');
                if (selfAdm) selfAdm.checked = true;
            }
            clearBannerError();
            syncRbacUI();
        });
    });

    // Password visibility toggles
    document.querySelectorAll('[data-adm-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(this.getAttribute('data-adm-pw-toggle'));
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            this.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });
    });

    function validateStep(step) {
        clearBannerError();
        if (step === 1) {
            const okName = checkFullName(true);
            const okEmail = checkEmail();
            if (!okName) { fullNameInput.focus(); return false; }
            if (!okEmail) { emailInput.focus(); return false; }
            return true;
        }
        if (step === 2) {
            const okUser = checkUsername(true);
            const okPw = checkPasswords(true);
            if (!okUser) { usernameInput.focus(); return false; }
            if (!okPw) {
                if (passInput.classList.contains('is-invalid')) passInput.focus();
                else confirmInput.focus();
                return false;
            }
            return true;
        }
        if (step === 3) {
            if (!fullAccessCheck.checked && !permCheckboxes.some(cb => cb.checked)) {
                showBannerError('Please enable Full Access or check at least one granular RBAC permission.');
                return false;
            }
            if (isEditMode && editingUserId === actorUserId && !fullAccessCheck.checked) {
                const selfAdm = permCheckboxes.find(c => c.value === 'manage_admins');
                if (!selfAdm || !selfAdm.checked) {
                    showBannerError('You cannot revoke your own System Administrator & RBAC access.');
                    return false;
                }
            }
            return true;
        }
        return true;
    }

    function populateReview() {
        document.getElementById('revFullName').textContent = fullNameInput.value.trim() || '—';
        document.getElementById('revTitle').textContent = titleInput.value.trim() || 'Administrator';
        document.getElementById('revUsername').textContent = '@' + (usernameInput.value.trim() || '—');
        document.getElementById('revEmail').textContent = emailInput.value.trim() || 'Not provided';

        const scopeEl = document.getElementById('revAccessScope');
        scopeEl.innerHTML = '';
        if (fullAccessCheck.checked) {
            const badge = document.createElement('span');
            badge.className = 'badge bg-success';
            badge.innerHTML = '<i class="bi bi-shield-fill-check me-1"></i>Full Access (Unrestricted Administrator)';
            scopeEl.appendChild(badge);
        } else {
            permCheckboxes.filter(cb => cb.checked).forEach(function (cb) {
                const badge = document.createElement('span');
                badge.className = 'badge bg-primary';
                badge.textContent = cb.getAttribute('data-perm-label') || cb.value;
                scopeEl.appendChild(badge);
            });
        }
    }

    function renderStep(step) {
        currentStep = step;
        if (step > highestVisitedStep) highestVisitedStep = step;
        clearBannerError();

        panes.forEach(p => p.classList.toggle('is-active', Number(p.getAttribute('data-wizard-step')) === currentStep));

        stepItems.forEach(function (item) {
            const idx = Number(item.getAttribute('data-step-indicator'));
            item.classList.toggle('is-active', idx === currentStep);
            item.classList.toggle('is-done', idx < currentStep);
            const numEl = item.querySelector('.wizard-step-num');
            if (numEl) numEl.innerHTML = idx < currentStep ? '<i class="bi bi-check-lg"></i>' : String(idx);
        });

        if (progressFill) progressFill.style.width = `${(currentStep / totalSteps) * 100}%`;

        prevBtn.classList.toggle('d-none', currentStep === 1);
        nextBtn.classList.toggle('d-none', currentStep === totalSteps);
        submitBtn.classList.toggle('d-none', currentStep !== totalSteps);

        if (currentStep === totalSteps) populateReview();
    }

    nextBtn.addEventListener('click', function () {
        if (validateStep(currentStep)) renderStep(Math.min(totalSteps, currentStep + 1));
    });
    prevBtn.addEventListener('click', function () {
        renderStep(Math.max(1, currentStep - 1));
    });

    // Enter key inside Steps 1-3 advances cleanly instead of submitting early
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && currentStep < totalSteps && e.target.tagName === 'INPUT') {
            e.preventDefault();
            if (validateStep(currentStep)) renderStep(currentStep + 1);
        }
    });

    form.querySelectorAll('[data-goto-step]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = Number(this.getAttribute('data-goto-step'));
            if (target < currentStep) {
                renderStep(target);
            } else if (target <= highestVisitedStep) {
                for (let s = currentStep; s < target; s++) {
                    if (!validateStep(s)) return;
                }
                renderStep(target);
            }
        });
    });

    form.addEventListener('submit', function (e) {
        for (let s = 1; s <= 3; s++) {
            if (!validateStep(s)) {
                e.preventDefault();
                renderStep(s);
                return;
            }
        }
    });

    // Always force CREATE mode cleanly when clicking "Create Admin Account"
    const openAddBtn = document.getElementById('openAddAdminWizardBtn');
    if (openAddBtn) {
        openAddBtn.addEventListener('click', openCreateWizard);
    }

    // Open EDIT mode cleanly when clicking "Edit & RBAC"
    document.querySelectorAll('[data-edit-admin]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            try {
                const payload = JSON.parse(this.getAttribute('data-edit-admin') || '{}');
                openEditWizard(payload);
            } catch (err) {
                console.error(err);
            }
        });
    });

    // Clean URL when closing wizard modal
    wizardModal.querySelectorAll('[data-modal-close]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (window.history && window.history.replaceState && window.location.search.includes('edit=')) {
                window.history.replaceState({}, '', 'administrators.php');
            }
        });
    });

    // Activate / Deactivate custom modal
    document.querySelectorAll('[data-admin-toggle-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const uid = this.getAttribute('data-target-user-id');
            const name = this.getAttribute('data-target-name');
            const nextAction = this.getAttribute('data-next-action');
            document.getElementById('toggleAdminUserId').value = uid;
            document.getElementById('adminToggleStatusTitle').textContent = `${nextAction} Administrator?`;
            document.getElementById('toggleAdminConfirmBody').innerHTML =
                `Are you sure you want to <strong>${nextAction.toLowerCase()}</strong> the administrator account for <strong>${name}</strong>?`;
            const confirmBtn = document.getElementById('toggleAdminConfirmBtn');
            confirmBtn.textContent = `Yes, ${nextAction}`;
            confirmBtn.className = nextAction === 'Deactivate' ? 'btn btn-danger' : 'btn btn-forest';

            const modal = document.getElementById('adminToggleStatusModal');
            if (modal) {
                modal.classList.add('show');
                document.body.style.overflow = 'hidden';
            }
        });
    });

    syncRbacUI();
    updatePasswordStrength();
    renderStep(currentStep);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
