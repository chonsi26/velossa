<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — login.php
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';

session_start_once();

if (is_logged_in()) {
    header('Location: ' . admin_url('index.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';
    if (admin_login($user, $pass)) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user']      = $user;
        session_regenerate_id(true);
        header('Location: ' . admin_url('index.php'));
        exit;
    }
    $error = 'Invalid username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA Admin — Login</title>
<style>
:root{--gold:#C9A84C;--bg:#0d0d0d;--bg2:#141414;--bg3:#1c1c1c;--border:#2a2a2a;--text:#e8e0d0;--muted:#777;--danger:#e74c3c}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
body{font-family:system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;align-items:center;justify-content:center}
.login-box{width:340px;background:var(--bg2);border:1px solid var(--border);border-radius:8px;padding:40px 36px}
.login-logo{text-align:center;margin-bottom:30px}
.login-logo .name{font-size:22px;font-weight:800;letter-spacing:6px;color:var(--gold)}
.login-logo .sub{font-size:10px;color:var(--muted);letter-spacing:2px;margin-top:4px}
.form-group{margin-bottom:14px}
label{display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:var(--muted);margin-bottom:5px}
input{width:100%;background:var(--bg3);border:1px solid var(--border);color:var(--text);padding:10px 12px;border-radius:4px;font-size:13px}
input:focus{outline:none;border-color:var(--gold)}
.btn-login{width:100%;margin-top:20px;padding:11px;background:var(--gold);color:#000;border:none;border-radius:4px;font-size:13px;font-weight:700;letter-spacing:.5px;cursor:pointer}
.btn-login:hover{opacity:.9}
.error{background:rgba(231,76,60,.12);border:1px solid rgba(231,76,60,.3);color:var(--danger);padding:10px 12px;border-radius:4px;font-size:12px;margin-bottom:16px}
.hint{text-align:center;margin-top:18px;font-size:11px;color:var(--muted)}
</style>
</head>
<body>
<div class="login-box">
  <div class="login-logo">
    <div class="name">VELOSSA</div>
    <div class="sub">ADMIN PANEL</div>
  </div>
  <?php if ($error): ?>
  <div class="error"><?= h($error) ?></div>
  <?php endif; ?>
  <form method="POST">
    <div class="form-group">
      <label>Username</label>
      <input type="text" name="username" value="<?= h($_POST['username'] ?? '') ?>" autofocus autocomplete="username" required>
    </div>
    <div class="form-group">
      <label>Password</label>
      <input type="password" name="password" autocomplete="current-password" required>
    </div>
    <button type="submit" class="btn-login">Sign In</button>
  </form>
  <div class="hint">Default: admin / velossa2026</div>
</div>
</body>
</html>