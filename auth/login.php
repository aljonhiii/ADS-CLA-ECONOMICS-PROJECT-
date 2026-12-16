<?php
/**
 * Login Page — Academic Management System
 */

require_once __DIR__ . '/../includes/permissions.php';

// If already logged in, redirect to dashboard
if (is_logged_in()) {
    $user = current_user();
    header('Location: ' . get_dashboard_url($user['role']));
    exit;
}

$error = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please enter your username or email and password.';
    } else {
        $result = login($username, $password);
        if ($result['success']) {
            header('Location: ' . get_dashboard_url($result['role']));
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — Faculty & Admin Academic Portal</title>
    <meta name="description" content="Sign in to the Faculty & Admin Academic Class, Attendance, and Grade Management System.">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Caveat:wght@600;700&family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link href="<?php echo APP_BASE; ?>/assets/css/style.css?v=20261125-carousel" rel="stylesheet">
    <link href="<?php echo APP_BASE; ?>/assets/css/dev-showcase.css?v=20261216-team6" rel="stylesheet">
</head>
<body class="auth-login-page">

<div class="auth-split-wrapper">
    <div class="auth-compact-card">
        <div class="auth-form-column">
            <div class="auth-brand-header">
                <img class="brand-logo" src="<?php echo APP_BASE; ?>/assets/css/images/1.jpg" alt="WMSU College of Home Economics logo">
                <span>Academic Portal</span>
            </div>

            <div class="auth-form-container">
                <div class="auth-eyebrow">WELCOME BACK</div>
                <h1 class="auth-title">Sign In</h1>
                <p class="auth-intro">Sign in to continue to your academic portal.</p>

                <!-- Error Message -->
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center py-2 px-3 mb-3" role="alert">
                        <i class="bi bi-exclamation-circle-fill me-2 fs-6"></i>
                        <span class="small flex-grow-1"><?php echo htmlspecialchars($error); ?></span>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" action="" autocomplete="on">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="username" class="form-label">Username or Email</label>
                        <div class="auth-input-group">
                            <i class="bi bi-person auth-input-icon" aria-hidden="true"></i>
                            <input type="text" class="form-control" id="username" name="username"
                                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                                   placeholder="Enter your username or email" autocomplete="username" required autofocus>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="password" class="form-label">Password</label>
                        <div class="auth-input-group">
                            <i class="bi bi-lock auth-input-icon" aria-hidden="true"></i>
                            <input type="password" class="form-control" id="password" name="password"
                                   placeholder="Enter your password" autocomplete="current-password" required>
                            <button type="button" class="auth-password-toggle" id="togglePasswordBtn" aria-label="Show password">
                                Show
                            </button>
                        </div>
                    </div>

                    <div class="auth-options-row">
                        <label class="auth-remember">
                            <input type="checkbox" name="remember_me" value="1">
                            <span>Remember me</span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-forest w-100 auth-submit-btn">
                        <span>Sign In</span>
                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                    </button>
                </form>

                <div class="auth-card-divider"></div>

                <div class="auth-devs-row">
                    <button type="button"
                            class="auth-devs-trigger"
                            id="openDevShowcaseBtn"
                            aria-haspopup="dialog"
                            aria-controls="devShowcaseOverlay"
                            aria-expanded="false">
                        <span class="auth-devs-trigger-left">
                            <span class="auth-devs-swatch" aria-hidden="true"></span>
                            <span>About the Devs</span>
                        </span>
                        <span class="auth-devs-trigger-right">
                            <span>06 Builders</span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </span>
                    </button>
                </div>

                <?php if (defined('APP_DEBUG') && APP_DEBUG): ?>
                <div class="auth-debug-credentials">
                    <div class="auth-debug-heading">
                        <span>Quick Test Credentials</span>
                        <span class="auth-debug-mode">Debug Mode</span>
                    </div>
                    <div class="auth-debug-list">
                        <div>
                            <span><code>dean</code> / <code>password123</code></span>
                            <span class="auth-debug-role">Admin</span>
                        </div>
                        <div>
                            <span><code>prof_smith</code> / <code>password123</code></span>
                            <span class="auth-debug-role">Faculty</span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="auth-form-footer">
                Copyright &copy; Academic Management System &middot; All Rights Reserved
            </div>
        </div>

        <figure class="auth-hero-column m-0">
            <img class="auth-hero-image" src="<?php echo APP_BASE; ?>/assets/css/images/12.jpg" alt="Western Mindanao State University College of Home Economics campus and identity">
            <figcaption class="auth-image-caption">
                <span class="auth-image-mark" aria-hidden="true"><i class="bi bi-mortarboard-fill"></i></span>
                <div class="auth-copy-carousel" data-auth-copy-carousel role="region" aria-roledescription="carousel" aria-label="Academic portal highlights">
                    <div class="auth-copy-viewport" aria-live="polite">
                        <div class="auth-copy-track">
                            <section class="auth-copy-slide" aria-hidden="false">
                                <h2>A Unified Hub for Smarter Academic Management</h2>
                                <p>Empowers deans and faculty with transparent grade computation, real-time attendance monitoring, and centralized class management.</p>
                            </section>
                            <section class="auth-copy-slide" aria-hidden="true" inert>
                                <h2>Attendance, by class session</h2>
                                <p>Record student attendance and review participation across class sessions.</p>
                            </section>
                            <section class="auth-copy-slide" aria-hidden="true" inert>
                                <h2>Grades, component by component</h2>
                                <p>Configure class weights, enter scores, and prepare final grades for review.</p>
                            </section>
                        </div>
                    </div>
                    <div class="auth-carousel-controls" role="group" aria-label="Choose a portal highlight">
                        <button class="auth-carousel-indicator is-active" type="button" aria-label="Show highlight 1 of 3" aria-current="true"></button>
                        <button class="auth-carousel-indicator" type="button" aria-label="Show highlight 2 of 3" aria-current="false"></button>
                        <button class="auth-carousel-indicator" type="button" aria-label="Show highlight 3 of 3" aria-current="false"></button>
                    </div>
                </div>
            </figcaption>
        </figure>
    </div>
</div>

<?php include __DIR__ . '/../includes/dev_showcase.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous"></script>
<script src="<?php echo APP_BASE; ?>/assets/js/script.js"></script>
<script src="<?php echo APP_BASE; ?>/assets/js/dev-showcase.js?v=20261216" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('togglePasswordBtn');
    const passwordInput = document.getElementById('password');
    if (toggleBtn && passwordInput) {
        toggleBtn.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            toggleBtn.textContent = isHidden ? 'Hide' : 'Show';
            toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    }
});
</script>
</body>
</html>
