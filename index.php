<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';
$csrf = htmlspecialchars((string)($_SESSION['csrf'] ?? ''), ENT_QUOTES, 'UTF-8');
$maintenanceMode = false;
$allowSignIn = isset($_GET['signin']) && $_GET['signin'] === '1';
if ((session_user()['role'] ?? '') !== 'admin' && !$allowSignIn) {
    try {
        $maintenance = db()->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
        $maintenance->execute();
        $maintenanceMode = (string)$maintenance->fetchColumn() === '1';
    } catch (Throwable $error) {
        $maintenanceMode = false;
    }
}
if ($maintenanceMode):
?>
<!doctype html><html lang="en" data-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#07182c"><title>TREVORA | Scheduled Maintenance</title><link rel="icon" href="assets/images/trevora-logo-transparent.png" type="image/png"><link rel="stylesheet" href="assets/css/app.css?v=4.6.0"></head><body><main class="maintenance-screen"><section class="maintenance-card glass"><img src="assets/images/trevora-logo-transparent.png" alt="TREVORA logo"><span class="eyebrow">PLATFORM MAINTENANCE</span><h1>We’ll be back shortly.</h1><p>TREVORA is receiving a planned platform update. Your account and community data remain protected.</p><div class="maintenance-pulse"><span></span>Maintenance in progress</div><a class="button secondary" href="index.php?signin=1">Sign in</a></section></main></body></html>
<?php
exit;
endif;
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="description" content="TREVORA — one trusted digital campus for university life.">
  <meta name="theme-color" content="#07182c">
  <meta name="csrf-token" content="<?= $csrf ?>">
  <title>TREVORA | University Ecosystem</title>
  <link rel="icon" href="assets/images/trevora-logo-transparent.png" type="image/png">
  <link rel="stylesheet" href="assets/css/app.css?v=4.6.0">
</head>
<body>
  <div class="ambient ambient-one" aria-hidden="true"></div>
  <div class="ambient ambient-two" aria-hidden="true"></div>

  <section id="noticeScreen" class="screen notice-screen" aria-labelledby="noticeTitle">
    <div class="notice-shell notice-only glass">
      <div class="notice-copy">
        <div class="notice-wordmark"><img class="brand-mini-logo" src="assets/images/trevora-logo-transparent.png" alt="TREVORA logo"><div><strong>TREVORA</strong><small>Community Notice</small></div></div>
        <div class="notice-meta"><span class="live-dot"></span><span id="noticeLabel">Important notice</span><span id="noticeDate">Today</span></div>
        <h2 id="noticeTitle">Welcome to TREVORA</h2>
        <div id="noticeBody" class="notice-body" tabindex="0">
          <p>TREVORA brings the essential parts of university life into one reliable, student-first platform.</p>
          <p>Discover opportunities, buy and sell safely, find rooms and rides, connect with clubs, and build your campus network.</p>
          <h3>Community promise</h3>
          <p>Be respectful, verify important details before transacting, and report anything that feels unsafe.</p>
        </div>
        <label class="agree-row"><input id="noticeAgree" type="checkbox"><span>I have read and understood this notice.</span></label>
        <button id="continueBtn" class="button primary wide" type="button" disabled>Continue to TREVORA <span>→</span></button>
        <p class="fine-print">By continuing, you agree to use TREVORA responsibly.</p>
      </div>
    </div>
  </section>

  <section id="authScreen" class="screen auth-screen hidden" aria-labelledby="authTitle">
    <div class="auth-shell glass">
      <div class="auth-art">
        <button class="logo-button" data-action="back-notice" type="button" aria-label="Back to notice">
          <img src="assets/images/trevora-logo-transparent.png" alt="TREVORA"><span>TREVORA</span>
        </button>
        <div class="auth-message"><span class="eyebrow">Welcome to your campus</span><h2>Connect. Discover.<br>Move forward.</h2><p>A trusted digital space made for university communities.</p></div>
        <div class="art-stats"><div><strong>9</strong><span>Core spaces</span></div><div><strong>24/7</strong><span>Connected</span></div><div><strong>1</strong><span>Community</span></div></div>
      </div>
      <div class="auth-panel">
        <div class="auth-heading"><span class="eyebrow">Secure access</span><h1 id="authTitle">Welcome back</h1><p id="authSubtitle">Your account access is detected automatically.</p></div>
        <div class="segmented" role="tablist"><button class="active" data-auth-tab="login" role="tab" type="button">Sign in</button><button data-auth-tab="register" role="tab" type="button">Create account</button></div>
        <form id="authForm" autocomplete="on">
          <p id="authRoleLegend" class="role-legend hidden">CREATE ACCOUNT AS</p>
          <div class="role-picker hidden" aria-labelledby="authRoleLegend">
            <button class="active" data-role="student" type="button"><span data-icon="graduation-cap"></span>Student</button>
            <button data-role="company" type="button"><span data-icon="building"></span>Company</button>
            <button data-role="public" type="button"><span data-icon="globe"></span>Public</button>
          </div>
          <div id="registerFields" class="register-fields hidden">
            <label>Full name<input id="authName" name="name" autocomplete="name" placeholder="Your full name"></label>
            <label id="universityField">University<input id="authUniversity" name="university" placeholder="Your university"></label>
          </div>
          <label>Email address<input id="authEmail" name="email" type="email" autocomplete="email" placeholder="name@example.com" required></label>
          <label>Password<span class="password-field"><input id="authPassword" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" minlength="8" required><button data-action="toggle-password" type="button" aria-label="Show password">Show</button></span></label>
          <div id="confirmWrap" class="hidden"><label>Confirm password<input id="authConfirm" name="confirm" type="password" autocomplete="new-password" placeholder="Enter it again"></label></div>
          <div id="forgotPasswordWrap" class="auth-inline-action"><button data-action="forgot-password" class="text-button" type="button">Forgot password?</button></div>
          <p id="authError" class="form-error" role="alert"></p>
          <button id="authSubmit" class="button primary wide" type="submit">Sign in securely <span>→</span></button>
        </form>
      </div>
    </div>
  </section>

  <div id="appShell" class="app-shell hidden">
    <aside id="sidebar" class="sidebar glass">
      <button class="side-brand" data-nav="home" type="button" aria-label="TREVORA home"><img class="sidebar-logo" src="assets/images/trevora-logo-transparent.png" alt=""><span class="nav-label">TREVORA</span></button>
      <button id="mobileMenuClose" class="mobile-menu-close" type="button" aria-label="Close navigation"><span data-icon="x"></span></button>
      <button id="sideToggle" class="side-toggle" type="button" aria-label="Pin expanded navigation" title="Pin navigation"><span data-icon="pin"></span></button>
      <nav id="mainNav" aria-label="Main navigation"></nav>
      <div id="sideBottom" class="side-bottom" aria-label="Account navigation"></div>
    </aside>
    <button id="mobileNavBackdrop" class="mobile-nav-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>

    <div class="app-column">
      <header class="topbar glass">
        <button id="mobileMenu" class="icon-button mobile-only" type="button" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><span data-icon="menu"></span></button>
        <div class="top-context"><span>University Ecosystem</span><strong id="topPageTitle">Home</strong></div>
        <div class="top-actions">
          <button id="createBtn" class="button primary compact create-cta" type="button" aria-label="Upload or create"><span data-icon="circle-plus"></span><span class="desktop-label">Create</span></button>
          <button class="icon-button badge-wrap" data-nav="messages" type="button" aria-label="Messages" title="Messages"><span data-icon="message-circle"></span><span id="messageBadge" class="badge hidden">0</span></button>
          <button class="icon-button badge-wrap" data-action="open-notifications" type="button" aria-label="Notifications" title="Notifications"><span data-icon="bell"></span><span id="notificationBadge" class="badge">0</span></button>
          <button id="themeShortcut" class="icon-button theme-shortcut" type="button" aria-label="Switch to light mode" aria-pressed="false" title="Switch to light mode"><span data-icon="sun"></span></button>
          <button id="profileMenu" class="profile-chip" data-action="open-profile" type="button" aria-label="Open profile"><span id="avatar" class="avatar">T</span><span class="profile-names"><strong id="topName">TREVORA User</strong><small id="topRole">Student</small></span><span data-icon="chevron-down"></span></button>
        </div>
      </header>
      <main id="mainContent" tabindex="-1"></main>
      <footer class="app-footer"><span>© <?= date('Y') ?> TREVORA</span><span>Built for university communities</span><button data-nav="about" type="button">About</button><button data-nav="support" type="button">Support</button></footer>
    </div>
  </div>

  <div id="modalRoot"></div>
  <div id="toastRoot" class="toast-root" aria-live="polite"></div>
  <script src="assets/js/app.js?v=4.6.0" defer></script>
</body>
</html>
