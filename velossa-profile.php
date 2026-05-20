<?php
// ══════════════════════════════════════════════════════════════════
//  VELOSSA — velossa-profile.php
//  Customer profile page: info, purchase history, pending requests
// ══════════════════════════════════════════════════════════════════

session_start();

// ─── Database Configuration ───────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'velossa_db');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ─── PDO Connection ───────────────────────────────────────────────
try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    die('<h1 style="font-family:sans-serif;color:#c00;">Database connection failed.</h1>
         <pre>' . htmlspecialchars($e->getMessage()) . '</pre>');
}

// ─── Helper: escape output ────────────────────────────────────────
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── Auth Guard ───────────────────────────────────────────────────
$customer_id = (int)($_SESSION['customer_id'] ?? $_GET['id'] ?? 0);
if (!$customer_id) {
    header('Location: index.php');
    exit;
}

// ─── Logout ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    session_unset();
    session_destroy();
    header('Location: index.php');
    exit;
}

// ─── Upload directory ─────────────────────────────────────────────
$uploadDir = 'uploads/profile_pictures/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// ══════════════════════════════════════════════════════════════════
//  POST HANDLERS
// ══════════════════════════════════════════════════════════════════

$successMsg = '';
$errorMsg   = '';

// ── 1. Edit Profile Info ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name']  ?? '');
    $email      = trim($_POST['email']      ?? '');
    $phone      = trim($_POST['phone']      ?? '');
    $country    = trim($_POST['country']    ?? '');
    $city       = trim($_POST['city']       ?? '');
    $address    = trim($_POST['address']    ?? '');

    if (!$first_name || !$last_name || !$email) {
        $errorMsg = 'First name, last name, and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Please enter a valid email address.';
    } else {
        // Handle profile picture upload
        $profilePicPath = null;
        if (!empty($_FILES['profile_picture']['name'])) {
            $file      = $_FILES['profile_picture'];
            $allowed   = ['image/jpeg', 'image/png', 'image/webp'];
            $maxSize   = 5 * 1024 * 1024; // 5MB

            if (!in_array($file['type'], $allowed)) {
                $errorMsg = 'Profile picture must be JPEG, PNG, or WebP.';
            } elseif ($file['size'] > $maxSize) {
                $errorMsg = 'Profile picture must be under 5MB.';
            } else {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'customer_' . $customer_id . '_' . time() . '.' . $ext;
                $dest     = $uploadDir . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $profilePicPath = $dest;
                } else {
                    $errorMsg = 'Failed to upload profile picture.';
                }
            }
        }

        if (!$errorMsg) {
            try {
                if ($profilePicPath) {
                    $stmt = $pdo->prepare("
                        UPDATE customers SET
                            first_name = :fn, last_name = :ln, email = :em,
                            phone = :ph, country = :co, city = :ci,
                            address = :ad, profile_picture = :pp
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':fn' => $first_name, ':ln' => $last_name, ':em' => $email,
                        ':ph' => $phone ?: null, ':co' => $country ?: null,
                        ':ci' => $city ?: null, ':ad' => $address ?: null,
                        ':pp' => $profilePicPath, ':id' => $customer_id,
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE customers SET
                            first_name = :fn, last_name = :ln, email = :em,
                            phone = :ph, country = :co, city = :ci, address = :ad
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':fn' => $first_name, ':ln' => $last_name, ':em' => $email,
                        ':ph' => $phone ?: null, ':co' => $country ?: null,
                        ':ci' => $city ?: null, ':ad' => $address ?: null,
                        ':id' => $customer_id,
                    ]);
                }
                $successMsg = 'Profile updated successfully.';
            } catch (PDOException $e) {
                $errorMsg = 'Could not update profile. Email may already be in use.';
            }
        }
    }
}

// ── 2. Pay (mark purchase as 'production' once confirmed) ─────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay') {
    $purchase_id = (int)($_POST['purchase_id'] ?? 0);
    if ($purchase_id) {
        $stmt = $pdo->prepare("
            SELECT id FROM purchases
            WHERE id = :pid AND customer_id = :cid AND status = 'confirmed'
        ");
        $stmt->execute([':pid' => $purchase_id, ':cid' => $customer_id]);
        if ($stmt->fetch()) {
            $pdo->prepare("
                UPDATE purchases SET status = 'production' WHERE id = :pid
            ")->execute([':pid' => $purchase_id]);
            $successMsg = 'Payment confirmed! Your vehicle has entered production.';
        } else {
            $errorMsg = 'Invalid payment request.';
        }
    }
}

// ══════════════════════════════════════════════════════════════════
//  DATA FETCHING
// ══════════════════════════════════════════════════════════════════

$customer = $pdo->prepare("SELECT * FROM customers WHERE id = :id");
$customer->execute([':id' => $customer_id]);
$customer = $customer->fetch();

if (!$customer) {
    header('Location: index.php');
    exit;
}

$historyStmt = $pdo->prepare("
    SELECT
        p.id,
        CONCAT('VLS-', YEAR(p.purchased_at), '-', LPAD(p.id, 5, '0')) AS reference_number,
        m.model_name,
        m.model_code,
        p.purchase_price_eur,
        p.status,
        p.notes,
        p.purchased_at,
        p.updated_at,
        ci.file_path AS card_img
    FROM purchases p
    JOIN car_models m ON m.id = p.model_id
    LEFT JOIN images ci ON ci.id = m.card_image_id
    WHERE p.customer_id = :cid
      AND p.status IN ('production', 'delivered', 'cancelled')
    ORDER BY p.purchased_at DESC
");
$historyStmt->execute([':cid' => $customer_id]);
$purchaseHistory = $historyStmt->fetchAll();

$pendingStmt = $pdo->prepare("
    SELECT
        p.id,
        CONCAT('VLS-', YEAR(p.purchased_at), '-', LPAD(p.id, 5, '0')) AS reference_number,
        m.model_name,
        m.model_code,
        p.purchase_price_eur,
        p.status,
        p.notes,
        p.purchased_at,
        p.updated_at,
        ci.file_path AS card_img
    FROM purchases p
    JOIN car_models m ON m.id = p.model_id
    LEFT JOIN images ci ON ci.id = m.card_image_id
    WHERE p.customer_id = :cid
      AND p.status IN ('pending', 'confirmed')
    ORDER BY p.purchased_at DESC
");
$pendingStmt->execute([':cid' => $customer_id]);
$pendingRequests = $pendingStmt->fetchAll();

$company      = $pdo->query("SELECT * FROM company LIMIT 1")->fetch();
$allNavLinks  = $pdo->query("SELECT * FROM nav_links ORDER BY sort_order")->fetchAll();
$navLinks     = array_filter($allNavLinks, fn($l) => !$l['is_cta']);
$socialLinks  = $pdo->query("SELECT * FROM social_links ORDER BY sort_order")->fetchAll();
$footerColumns  = $pdo->query("SELECT * FROM footer_columns ORDER BY sort_order")->fetchAll();
$footerLinksAll = $pdo->query("SELECT * FROM footer_links ORDER BY column_id, sort_order")->fetchAll();
$footerByCol = [];
foreach ($footerLinksAll as $fl) {
    $footerByCol[$fl['column_id']][] = $fl;
}

$currentYear = date('Y');

$fullName        = h($customer['first_name'] . ' ' . $customer['last_name']);
$initials        = strtoupper(substr($customer['first_name'], 0, 1) . substr($customer['last_name'], 0, 1));
$memberSince     = date('F Y', strtotime($customer['created_at']));
$hasProfilePic   = !empty($customer['profile_picture']) && file_exists($customer['profile_picture']);

function statusBadge(string $status): string {
    $map = [
        'pending'    => ['label' => 'Pending Review', 'class' => 'badge-pending'],
        'confirmed'  => ['label' => 'Confirmed — Action Required', 'class' => 'badge-confirmed'],
        'production' => ['label' => 'In Production', 'class' => 'badge-production'],
        'delivered'  => ['label' => 'Delivered', 'class' => 'badge-delivered'],
        'cancelled'  => ['label' => 'Cancelled', 'class' => 'badge-cancelled'],
    ];
    $b = $map[$status] ?? ['label' => ucfirst($status), 'class' => 'badge-pending'];
    return '<span class="status-badge ' . $b['class'] . '">' . $b['label'] . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile — VELOSSA</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow+Condensed:wght@300;400;600;700&family=Barlow:wght@300;400;500&display=swap" rel="stylesheet">
<style>
/* ══════════════════════════════════════════════════════════════
   CSS VARIABLES & RESET
══════════════════════════════════════════════════════════════ */
:root {
  --gold:       #C9A84C;
  --gold-light: #E8C96D;
  --gold-dim:   rgba(201,168,76,0.15);
  --red:        #D42B2B;
  --dark:       #080808;
  --dark-2:     #111111;
  --dark-3:     #1a1a1a;
  --dark-4:     #222222;
  --white:      #F5F0E8;
  --gray:       #888;
  --gray-dim:   #444;
  --success:    #2ecc71;
  --warning:    #f0a500;
}

*, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
html { scroll-behavior: smooth; }

body {
  background: var(--dark);
  color: var(--white);
  font-family: 'Barlow', sans-serif;
  overflow-x: hidden;
  cursor: none;
  min-height: 100vh;
}

/* Custom Cursor */
.cursor, .cursor-ring { display: none; }
@media (pointer: fine) {
  .cursor {
    display: block; width: 12px; height: 12px;
    background: var(--gold); border-radius: 50%;
    position: fixed; top: 0; left: 0; pointer-events: none;
    z-index: 99999; transform: translate(-50%,-50%);
    transition: width .3s, height .3s; mix-blend-mode: difference;
  }
  .cursor-ring {
    display: block; width: 36px; height: 36px;
    border: 1px solid var(--gold); border-radius: 50%;
    position: fixed; top: 0; left: 0; pointer-events: none;
    z-index: 99998; transform: translate(-50%,-50%);
    transition: width .3s, height .3s, opacity .3s; opacity: .6;
  }
  body { cursor: none; }
  .cursor.hover  { width: 20px; height: 20px; }
  .cursor-ring.hover { width: 60px; height: 60px; opacity: .3; }
}

/* ══ NAV ══════════════════════════════════════════════════════ */
nav {
  position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
  display: flex; align-items: center; justify-content: space-between;
  padding: 0 60px; height: 80px;
  background: rgba(8,8,8,0.95);
  backdrop-filter: blur(20px);
  border-bottom: 1px solid var(--gold-dim);
}
.nav-logo {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 32px; letter-spacing: 8px;
  color: var(--white); text-decoration: none;
  display: flex; align-items: center; gap: 12px;
}
.logo-emblem {
  width: 32px; height: 32px;
  border: 2px solid var(--gold); transform: rotate(45deg);
}
.nav-links { display: flex; gap: 40px; list-style: none; }
.nav-links a {
  color: rgba(245,240,232,0.7); text-decoration: none;
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 13px; letter-spacing: 3px; text-transform: uppercase;
  transition: color .3s;
}
.nav-links a:hover { color: var(--gold); }
.nav-profile-btn {
  display: flex; align-items: center; gap: 10px;
  background: var(--gold-dim); border: 1px solid var(--gold-dim);
  border-radius: 2px; padding: 8px 16px;
  color: var(--gold) !important; font-size: 12px !important;
  letter-spacing: 2px !important; text-decoration: none;
  font-family: 'Barlow Condensed', sans-serif; text-transform: uppercase;
  transition: background .3s !important;
}
.nav-profile-btn:hover { background: rgba(201,168,76,0.25) !important; }

@media (max-width: 768px) {
  nav { padding: 0 24px; }
  .nav-links { display: none; }
}

/* ══ PAGE LAYOUT ══════════════════════════════════════════════ */
.profile-page {
  padding-top: 80px;
  min-height: 100vh;
}

/* ── Hero Banner ── */
.profile-hero {
  background: linear-gradient(135deg, var(--dark-2) 0%, var(--dark) 60%);
  border-bottom: 1px solid var(--gold-dim);
  padding: 60px 80px 48px;
  position: relative;
  overflow: hidden;
}
.profile-hero::before {
  content: 'PROFILE';
  position: absolute; right: -20px; top: 50%; transform: translateY(-50%);
  font-family: 'Bebas Neue', sans-serif;
  font-size: 180px; color: rgba(201,168,76,0.04);
  letter-spacing: 20px; pointer-events: none; white-space: nowrap;
}
.profile-hero-inner {
  display: flex; align-items: center; gap: 40px;
  position: relative; z-index: 1; max-width: 1200px;
}
.avatar-wrapper {
  position: relative; flex-shrink: 0;
}
.avatar {
  width: 110px; height: 110px; border-radius: 50%;
  border: 2px solid var(--gold);
  background: var(--dark-3);
  object-fit: cover;
  display: block;
}
.avatar-placeholder {
  width: 110px; height: 110px; border-radius: 50%;
  border: 2px solid var(--gold);
  background: linear-gradient(135deg, var(--dark-3), var(--dark-4));
  display: flex; align-items: center; justify-content: center;
  font-family: 'Bebas Neue', sans-serif;
  font-size: 36px; color: var(--gold); letter-spacing: 3px;
}
.avatar-edit-btn {
  position: absolute; bottom: 0; right: 0;
  width: 30px; height: 30px; border-radius: 50%;
  background: var(--gold); border: 2px solid var(--dark);
  display: flex; align-items: center; justify-content: center;
  cursor: pointer; transition: background .3s;
}
.avatar-edit-btn:hover { background: var(--gold-light); }
.avatar-edit-btn svg { width: 13px; height: 13px; stroke: var(--dark); }

.profile-hero-info { flex: 1; }
.profile-eyebrow {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 4px; color: var(--gold);
  text-transform: uppercase; margin-bottom: 8px;
}
.profile-name {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 52px; letter-spacing: 4px; color: var(--white);
  line-height: 1; margin-bottom: 10px;
}
.profile-meta {
  display: flex; gap: 24px; flex-wrap: wrap;
}
.profile-meta-item {
  font-size: 13px; color: var(--gray);
  display: flex; align-items: center; gap: 6px;
}
.profile-meta-item svg { width: 13px; height: 13px; stroke: var(--gold-light); }

.profile-stats {
  display: flex; gap: 32px; margin-left: auto;
}
.pstat {
  text-align: center; padding: 16px 24px;
  border: 1px solid var(--gold-dim); background: rgba(201,168,76,0.04);
}
.pstat-num {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 36px; color: var(--gold); letter-spacing: 2px;
}
.pstat-label {
  font-size: 10px; letter-spacing: 3px; color: var(--gray);
  text-transform: uppercase; font-family: 'Barlow Condensed', sans-serif;
  margin-top: 2px;
}

@media (max-width: 900px) {
  .profile-hero { padding: 48px 24px 40px; }
  .profile-hero-inner { flex-wrap: wrap; gap: 24px; }
  .profile-stats { margin-left: 0; gap: 16px; }
  .profile-name { font-size: 38px; }
}

/* ══ MAIN CONTENT ════════════════════════════════════════════ */
.profile-content {
  max-width: 1200px; margin: 0 auto; padding: 60px 80px;
  display: grid; grid-template-columns: 380px 1fr; gap: 40px;
}
@media (max-width: 1100px) {
  .profile-content { padding: 40px 24px; grid-template-columns: 1fr; }
}

/* ── Section Headers ── */
.section-header {
  display: flex; align-items: center; justify-content: space-between;
  margin-bottom: 28px;
}
.section-title-bar {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 24px; letter-spacing: 4px; color: var(--white);
  position: relative; padding-left: 16px;
}
.section-title-bar::before {
  content: '';
  position: absolute; left: 0; top: 50%; transform: translateY(-50%);
  width: 3px; height: 70%; background: var(--gold);
}

/* ── Card Base ── */
.card {
  background: var(--dark-2);
  border: 1px solid rgba(255,255,255,0.06);
  border-top: 1px solid var(--gold-dim);
  padding: 32px;
  margin-bottom: 32px;
  transition: border-color .3s;
}

/* ══ PROFILE FORM (FIXED LAYOUT) ═══════════════════════════════ */
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px 30px;  /* row gap, column gap */
}
.form-group {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.form-group.full {
  grid-column: 1 / -1;
}
.form-label {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px;
  letter-spacing: 3px;
  color: var(--gold);
  text-transform: uppercase;
}
.form-input {
  background: var(--dark-3);
  border: 1px solid var(--gray-dim);
  color: var(--white);
  font-family: 'Barlow', sans-serif;
  font-size: 14px;
  padding: 12px 14px;
  transition: border-color .3s;
  outline: none;
  border-radius: 0;
  width: 100%;
}
.form-input:focus {
  border-color: var(--gold);
}
.file-upload-area {
  background: var(--dark-3);
  border: 1px dashed var(--gray-dim);
  padding: 20px;
  text-align: center;
  cursor: pointer;
  transition: border-color .3s, background .3s;
  position: relative;
  margin-top: 4px;
}
.file-upload-area:hover {
  border-color: var(--gold);
  background: rgba(201,168,76,0.04);
}
.file-upload-area input[type="file"] {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%;
  height: 100%;
}
.file-upload-text {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 12px;
  letter-spacing: 2px;
  color: var(--gray);
  text-transform: uppercase;
}
.file-upload-text span {
  color: var(--gold);
}
.btn-primary {
  background: var(--gold);
  color: var(--dark);
  font-family: 'Bebas Neue', sans-serif;
  font-size: 16px;
  letter-spacing: 3px;
  padding: 14px 32px;
  border: none;
  cursor: pointer;
  transition: background .3s, transform .2s;
  display: inline-block;
  text-decoration: none;
  text-align: center;
}
.btn-primary:hover {
  background: var(--gold-light);
  transform: translateY(-1px);
}

.btn-pay {
  background: var(--red); color: var(--white);
  font-family: 'Bebas Neue', sans-serif;
  font-size: 14px; letter-spacing: 2px;
  padding: 10px 24px; border: none; cursor: pointer;
  transition: background .3s, transform .2s; white-space: nowrap;
}
.btn-pay:hover { background: #e83434; transform: translateY(-1px); }

/* ══ ALERTS ══════════════════════════════════════════════════ */
.alert {
  padding: 14px 20px; margin-bottom: 24px;
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 14px; letter-spacing: 1px;
  border-left: 3px solid;
}
.alert-success { background: rgba(46,204,113,.1); border-color: var(--success); color: var(--success); }
.alert-error   { background: rgba(212,43,43,.1);  border-color: var(--red);     color: #ff6b6b; }

/* ══ STATUS BADGES ═══════════════════════════════════════════ */
.status-badge {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 2px; text-transform: uppercase;
  padding: 4px 10px; display: inline-block;
}
.badge-pending    { background: rgba(136,136,136,.15); color: #aaa; border: 1px solid #555; }
.badge-confirmed  { background: rgba(240,165,0,.15);   color: var(--warning); border: 1px solid rgba(240,165,0,.4); }
.badge-production { background: rgba(201,168,76,.12);  color: var(--gold);    border: 1px solid var(--gold-dim); }
.badge-delivered  { background: rgba(46,204,113,.12);  color: var(--success); border: 1px solid rgba(46,204,113,.3); }
.badge-cancelled  { background: rgba(212,43,43,.1);    color: #ff6b6b;        border: 1px solid rgba(212,43,43,.3); }

/* ══ PURCHASE CARDS ══════════════════════════════════════════ */
.purchase-card {
  background: var(--dark-3);
  border: 1px solid rgba(255,255,255,.06);
  border-left: 2px solid var(--gold-dim);
  padding: 22px 24px;
  margin-bottom: 16px;
  display: flex; align-items: center; gap: 20px;
  transition: border-left-color .3s, background .3s;
}
.purchase-card:hover { background: rgba(201,168,76,.03); border-left-color: var(--gold); }

.purchase-card.confirmed-card { border-left-color: var(--warning); }
.purchase-card.confirmed-card:hover { border-left-color: #ffbf00; }

.purchase-car-thumb {
  width: 80px; height: 50px; object-fit: contain; flex-shrink: 0;
  filter: brightness(0.9);
}
.purchase-car-thumb-placeholder {
  width: 80px; height: 50px; flex-shrink: 0;
  background: var(--dark-4); border: 1px solid var(--gold-dim);
  display: flex; align-items: center; justify-content: center;
}
.purchase-car-thumb-placeholder svg { width: 28px; height: 28px; stroke: var(--gold-dim); }

.purchase-info { flex: 1; min-width: 0; }
.purchase-ref {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 3px; color: var(--gold); margin-bottom: 4px;
}
.purchase-model {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 20px; letter-spacing: 2px; color: var(--white);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.purchase-meta {
  display: flex; gap: 16px; flex-wrap: wrap; margin-top: 6px;
  font-size: 12px; color: var(--gray);
}
.purchase-meta span { display: flex; align-items: center; gap: 4px; }
.purchase-meta svg { width: 12px; height: 12px; stroke: var(--gray); }

.purchase-price {
  text-align: right; flex-shrink: 0;
}
.purchase-price-num {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 22px; letter-spacing: 1px; color: var(--gold);
}
.purchase-price-label {
  font-size: 10px; letter-spacing: 2px; color: var(--gray);
  text-transform: uppercase; font-family: 'Barlow Condensed', sans-serif;
}

.purchase-action { flex-shrink: 0; }

.empty-state {
  text-align: center; padding: 48px 24px;
  border: 1px dashed var(--gray-dim);
}
.empty-state-icon { margin-bottom: 16px; }
.empty-state-icon svg { width: 40px; height: 40px; stroke: var(--gray-dim); }
.empty-state-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 22px; letter-spacing: 3px; color: var(--gray);
}
.empty-state-sub { font-size: 13px; color: var(--gray-dim); margin-top: 8px; }

/* ── Tabs for right panel ── */
.tab-nav { display: flex; border-bottom: 1px solid var(--gold-dim); margin-bottom: 28px; }
.tab-btn {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 13px; letter-spacing: 3px; text-transform: uppercase;
  color: var(--gray); background: none; border: none; cursor: pointer;
  padding: 12px 24px; position: relative; transition: color .3s;
}
.tab-btn::after {
  content: '';
  position: absolute; bottom: -1px; left: 0; right: 0;
  height: 2px; background: var(--gold); transform: scaleX(0);
  transition: transform .3s;
}
.tab-btn.active { color: var(--gold); }
.tab-btn.active::after { transform: scaleX(1); }
.tab-panel { display: none; }
.tab-panel.active { display: block; }

/* Notes tooltip */
.notes-preview {
  font-size: 12px; color: var(--gray); margin-top: 4px;
  max-width: 280px; overflow: hidden;
  white-space: nowrap; text-overflow: ellipsis; font-style: italic;
}

/* ══ FOOTER ══════════════════════════════════════════════════ */
footer {
  background: var(--dark-2);
  border-top: 1px solid var(--gold-dim);
  padding: 60px 80px 32px; margin-top: 60px;
}
.footer-top {
  display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 48px;
  margin-bottom: 48px;
}
.footer-logo {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 28px; letter-spacing: 8px; color: var(--white);
  display: block; margin-bottom: 16px;
}
.footer-brand p { font-size: 13px; color: var(--gray); line-height: 1.7; max-width: 280px; }
.footer-col h4 {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 3px; color: var(--gold);
  text-transform: uppercase; margin-bottom: 20px;
}
.footer-col ul { list-style: none; }
.footer-col ul li { margin-bottom: 10px; }
.footer-col ul li a { color: var(--gray); text-decoration: none; font-size: 13px; transition: color .3s; }
.footer-col ul li a:hover { color: var(--white); }
.footer-bottom {
  display: flex; justify-content: space-between; align-items: center;
  border-top: 1px solid rgba(255,255,255,.06); padding-top: 24px;
  font-size: 12px; color: var(--gray);
}
.footer-social { display: flex; gap: 24px; }
.social-link { color: var(--gray); text-decoration: none; font-size: 12px; letter-spacing: 2px; font-family: 'Barlow Condensed', sans-serif; text-transform: uppercase; transition: color .3s; }
.social-link:hover { color: var(--gold); }
@media (max-width: 768px) {
  footer { padding: 40px 24px 24px; }
  .footer-top { grid-template-columns: 1fr 1fr; }
  .footer-bottom { flex-direction: column; gap: 16px; text-align: center; }
}

/* ── Divider ── */
.gold-divider {
  height: 1px; background: linear-gradient(to right, var(--gold-dim), transparent);
  margin: 8px 0 24px;
}

/* ── Logout button ── */
.nav-logout-btn {
  display: flex; align-items: center; gap: 8px;
  background: transparent; border: 1px solid rgba(212,43,43,0.35);
  border-radius: 2px; padding: 8px 16px;
  color: #c0392b; font-family: 'Barlow Condensed', sans-serif;
  font-size: 12px; letter-spacing: 2px; text-transform: uppercase;
  cursor: pointer; transition: background .3s, border-color .3s, color .3s;
  line-height: 1;
}
.nav-logout-btn svg { width: 13px; height: 13px; stroke: currentColor; flex-shrink: 0; }
.nav-logout-btn:hover {
  background: rgba(212,43,43,0.12);
  border-color: #c0392b;
  color: #e74c3c;
}

/* Animate in */
@keyframes fadeUp {
  from { opacity: 0; transform: translateY(20px); }
  to   { opacity: 1; transform: translateY(0); }
}
.profile-hero-inner { animation: fadeUp .6s ease both; }
.card { animation: fadeUp .6s ease both; }
.card:nth-child(2) { animation-delay: .1s; }
</style>
</head>
<body>

<div class="cursor" id="cursor"></div>
<div class="cursor-ring" id="cursorRing"></div>

<!-- ══ NAV ══════════════════════════════════════════════════════════ -->
<nav id="navbar">
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    <?= h($company['name'] ?? 'VELOSSA') ?>
  </a>
  <ul class="nav-links">
    <?php foreach ($navLinks as $link): ?>
      <li><a href="<?= h($link['href']) ?>"><?= h($link['label']) ?></a></li>
    <?php endforeach; ?>
    <li><a href="velossa-profile.php" class="nav-profile-btn">
      <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
      My Profile
    </a></li>
    <li>
      <form method="POST" style="margin:0;" onsubmit="return confirm('Are you sure you want to log out?')">
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="nav-logout-btn">
          <svg fill="none" stroke-width="2" viewBox="0 0 24 24"><path d="M17 16l4-4m0 0l-4-4m4 4H7"/><path d="M3 12V7a2 2 0 012-2h6"/><path d="M3 12v5a2 2 0 002 2h6"/></svg>
          Log Out
        </button>
      </form>
    </li>
  </ul>
</nav>

<!-- ══ PROFILE PAGE ══════════════════════════════════════════════════ -->
<div class="profile-page">

  <!-- ── Hero Banner ── -->
  <div class="profile-hero">
    <div class="profile-hero-inner">

      <!-- Avatar -->
      <div class="avatar-wrapper">
        <?php if ($hasProfilePic): ?>
          <img src="<?= h($customer['profile_picture']) ?>" alt="Profile Picture" class="avatar" id="heroAvatarImg">
        <?php else: ?>
          <div class="avatar-placeholder" id="heroAvatarPlaceholder"><?= h($initials) ?></div>
        <?php endif; ?>
        <label class="avatar-edit-btn" title="Change profile picture" for="profile_pic_input">
          <svg fill="none" stroke-width="2.5" viewBox="0 0 24 24"><path d="M15.232 5.232l3.536 3.536M9 13l6.5-6.5M3 21l4-1.5L19.5 8a2.121 2.121 0 000-3l-1-1a2.121 2.121 0 00-3 0L3 16.5 3 21z"/></svg>
        </label>
      </div>

      <!-- Name + Meta -->
      <div class="profile-hero-info">
        <div class="profile-eyebrow">Velossa Member</div>
        <div class="profile-name"><?= $fullName ?></div>
        <div class="profile-meta">
          <span class="profile-meta-item">
            <svg fill="none" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4h16v16H4z" stroke="none"/><rect x="4" y="4" width="16" height="16" rx="1"/><path d="M16 2v4M8 2v4M4 10h16"/></svg>
            Member since <?= $memberSince ?>
          </span>
          <?php if ($customer['country']): ?>
          <span class="profile-meta-item">
            <svg fill="none" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 3a15 15 0 010 18M3 12h18"/></svg>
            <?= h($customer['country']) ?><?= $customer['city'] ? ', ' . h($customer['city']) : '' ?>
          </span>
          <?php endif; ?>
          <span class="profile-meta-item">
            <svg fill="none" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4h16v14H4z"/><path d="M4 4l8 9 8-9"/></svg>
            <?= h($customer['email']) ?>
          </span>
        </div>
      </div>

      <!-- Stats -->
      <div class="profile-stats">
        <div class="pstat">
          <div class="pstat-num"><?= count($pendingRequests) + count($purchaseHistory) ?></div>
          <div class="pstat-label">Total Orders</div>
        </div>
        <div class="pstat">
          <div class="pstat-num"><?= count(array_filter($purchaseHistory, fn($p) => $p['status'] === 'delivered')) ?></div>
          <div class="pstat-label">Delivered</div>
        </div>
        <div class="pstat">
          <div class="pstat-num"><?= count($pendingRequests) ?></div>
          <div class="pstat-label">Pending</div>
        </div>
      </div>

    </div>
  </div>
  <!-- /Hero -->

  <!-- ── Main Content Grid ── -->
  <div class="profile-content">

    <!-- LEFT: Edit Profile (FIXED LAYOUT) ── -->
    <div class="profile-left">

      <?php if ($successMsg): ?>
        <div class="alert alert-success"><?= h($successMsg) ?></div>
      <?php endif; ?>
      <?php if ($errorMsg): ?>
        <div class="alert alert-error"><?= h($errorMsg) ?></div>
      <?php endif; ?>

      <div class="card">
        <div class="section-header">
          <div class="section-title-bar">Personal Info</div>
        </div>
        <div class="gold-divider"></div>

        <form class="profile-form" method="POST" enctype="multipart/form-data">
          <input type="hidden" name="action" value="update_profile">

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="first_name">First Name</label>
              <input class="form-input" type="text" id="first_name" name="first_name"
                     value="<?= h($customer['first_name']) ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="last_name">Last Name</label>
              <input class="form-input" type="text" id="last_name" name="last_name"
                     value="<?= h($customer['last_name']) ?>" required>
            </div>
            <div class="form-group full">
              <label class="form-label" for="email">Email Address</label>
              <input class="form-input" type="email" id="email" name="email"
                     value="<?= h($customer['email']) ?>" required>
            </div>
            <div class="form-group full">
              <label class="form-label" for="phone">Phone</label>
              <input class="form-input" type="tel" id="phone" name="phone"
                     value="<?= h($customer['phone'] ?? '') ?>" placeholder="+39 000 000 0000">
            </div>
            <div class="form-group">
              <label class="form-label" for="country">Country</label>
              <input class="form-input" type="text" id="country" name="country"
                     value="<?= h($customer['country'] ?? '') ?>" placeholder="Italy">
            </div>
            <div class="form-group">
              <label class="form-label" for="city">City</label>
              <input class="form-input" type="text" id="city" name="city"
                     value="<?= h($customer['city'] ?? '') ?>" placeholder="Modena">
            </div>
            <div class="form-group full">
              <label class="form-label" for="address">Address</label>
              <input class="form-input" type="text" id="address" name="address"
                     value="<?= h($customer['address'] ?? '') ?>" placeholder="Via Roma 1">
            </div>

            <div class="form-group full">
              <label class="form-label">Profile Picture</label>
              <div class="file-upload-area" id="fileDropArea">
                <input type="file" name="profile_picture" id="profile_pic_input" accept="image/jpeg,image/png,image/webp">
                <div class="file-upload-text" id="fileLabel">
                  <span>Choose file</span> or drag & drop — JPEG, PNG, WebP · max 5MB
                </div>
              </div>
            </div>
          </div>

          <div style="margin-top: 24px;">
            <button type="submit" class="btn-primary">Save Changes</button>
          </div>
        </form>
      </div>

    </div><!-- /left -->

    <!-- RIGHT: Orders ── -->
    <div class="profile-right">

      <div class="tab-nav">
        <button class="tab-btn active" onclick="switchTab(event,'tab-pending')">
          Pending Requests
          <?php if (count($pendingRequests)): ?>
            <span style="display:inline-flex;align-items:center;justify-content:center;background:var(--gold);color:var(--dark);font-size:10px;width:18px;height:18px;border-radius:50%;margin-left:6px;font-family:'Barlow',sans-serif;">
              <?= count($pendingRequests) ?>
            </span>
          <?php endif; ?>
        </button>
        <button class="tab-btn" onclick="switchTab(event,'tab-history')">Purchase History</button>
      </div>

      <!-- ── Pending Requests ── -->
      <div class="tab-panel active" id="tab-pending">

        <?php if (empty($pendingRequests)): ?>
          <div class="empty-state">
            <div class="empty-state-icon">
              <svg fill="none" stroke-width="1.5" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 8v4l3 3"/></svg>
            </div>
            <div class="empty-state-title">No Pending Requests</div>
            <div class="empty-state-sub">Your purchase requests will appear here.</div>
          </div>
        <?php else: ?>
          <?php foreach ($pendingRequests as $p): ?>
            <div class="purchase-card <?= $p['status'] === 'confirmed' ? 'confirmed-card' : '' ?>">

              <?php if (!empty($p['card_img'])): ?>
                <img src="<?= h($p['card_img']) ?>" alt="<?= h($p['model_name']) ?>" class="purchase-car-thumb">
              <?php else: ?>
                <div class="purchase-car-thumb-placeholder">
                  <svg fill="none" stroke-width="1.5" viewBox="0 0 24 24"><path d="M3 12l2-4h14l2 4M3 12v5h18v-5M3 12h18M7 17v2M17 17v2"/></svg>
                </div>
              <?php endif; ?>

              <div class="purchase-info">
                <div class="purchase-ref"><?= h($p['reference_number']) ?></div>
                <div class="purchase-model"><?= h($p['model_name']) ?></div>
                <div class="purchase-meta">
                  <span>
                    <svg fill="none" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="1"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    <?= date('d M Y', strtotime($p['purchased_at'])) ?>
                  </span>
                  <span><?= statusBadge($p['status']) ?></span>
                </div>
                <?php if (!empty($p['notes'])): ?>
                  <div class="notes-preview"><?= h(substr($p['notes'], 0, 80)) ?><?= strlen($p['notes']) > 80 ? '…' : '' ?></div>
                <?php endif; ?>
              </div>

              <div style="display:flex;flex-direction:column;align-items:flex-end;gap:10px;flex-shrink:0;">
                <div class="purchase-price">
                  <div class="purchase-price-num">€<?= number_format((float)$p['purchase_price_eur'], 0, '.', ',') ?></div>
                  <div class="purchase-price-label">Order Value</div>
                </div>
                <?php if ($p['status'] === 'confirmed'): ?>
                  <form method="POST" onsubmit="return confirm('Confirm payment for <?= h($p['model_name']) ?>?')">
                    <input type="hidden" name="action" value="pay">
                    <input type="hidden" name="purchase_id" value="<?= (int)$p['id'] ?>">
                    <button type="submit" class="btn-pay">
                      &#128274; Pay Now
                    </button>
                  </form>
                <?php endif; ?>
              </div>

            </div>
          <?php endforeach; ?>
        <?php endif; ?>

      </div><!-- /tab-pending -->

      <!-- ── Purchase History ── -->
      <div class="tab-panel" id="tab-history">

        <?php if (empty($purchaseHistory)): ?>
          <div class="empty-state">
            <div class="empty-state-icon">
              <svg fill="none" stroke-width="1.5" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4"/><rect x="3" y="3" width="18" height="18" rx="2"/></svg>
            </div>
            <div class="empty-state-title">No Purchase History</div>
            <div class="empty-state-sub">Completed and delivered orders will appear here.</div>
          </div>
        <?php else: ?>
          <?php foreach ($purchaseHistory as $p): ?>
            <div class="purchase-card">

              <?php if (!empty($p['card_img'])): ?>
                <img src="<?= h($p['card_img']) ?>" alt="<?= h($p['model_name']) ?>" class="purchase-car-thumb">
              <?php else: ?>
                <div class="purchase-car-thumb-placeholder">
                  <svg fill="none" stroke-width="1.5" viewBox="0 0 24 24"><path d="M3 12l2-4h14l2 4M3 12v5h18v-5M3 12h18M7 17v2M17 17v2"/></svg>
                </div>
              <?php endif; ?>

              <div class="purchase-info">
                <div class="purchase-ref"><?= h($p['reference_number']) ?></div>
                <div class="purchase-model"><?= h($p['model_name']) ?></div>
                <div class="purchase-meta">
                  <span>
                    <svg fill="none" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="1"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    <?= date('d M Y', strtotime($p['purchased_at'])) ?>
                  </span>
                  <span><?= statusBadge($p['status']) ?></span>
                </div>
                <?php if ($p['status'] === 'delivered'): ?>
                <div style="font-size:12px;color:var(--success);margin-top:4px;font-family:'Barlow Condensed',sans-serif;letter-spacing:1px;">
                  Delivered <?= date('d M Y', strtotime($p['updated_at'])) ?>
                </div>
                <?php endif; ?>
              </div>

              <div class="purchase-price">
                <div class="purchase-price-num">€<?= number_format((float)$p['purchase_price_eur'], 0, '.', ',') ?></div>
                <div class="purchase-price-label">Order Value</div>
              </div>

            </div>
          <?php endforeach; ?>
        <?php endif; ?>

      </div><!-- /tab-history -->

    </div><!-- /right -->

  </div><!-- /profile-content -->

</div><!-- /profile-page -->

<!-- ══ FOOTER ══════════════════════════════════════════════════════ -->
<footer>
  <div class="footer-top">
    <div class="footer-brand">
      <span class="footer-logo"><?= h($company['name'] ?? 'VELOSSA') ?></span>
      <p><?= h($company['description'] ?? '') ?></p>
    </div>
    <?php foreach ($footerColumns as $col): ?>
    <div class="footer-col">
      <h4><?= h($col['heading']) ?></h4>
      <ul>
        <?php foreach (($footerByCol[$col['id']] ?? []) as $link): ?>
          <li><a href="<?= h($link['href']) ?>"><?= h($link['label']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="footer-bottom">
    <div>&copy; <?= $currentYear ?> <?= h($company['legal_name'] ?? 'Velossa S.p.A.') ?> — All Rights Reserved</div>
    <div class="footer-social">
      <?php foreach ($socialLinks as $social): ?>
        <a href="<?= h($social['url']) ?>" class="social-link"><?= h($social['platform']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</footer>

<script>
/* ── Custom cursor ── */
const cursor = document.getElementById('cursor');
const ring   = document.getElementById('cursorRing');
if (window.matchMedia('(pointer: fine)').matches && cursor && ring) {
  let mx=0, my=0, rx=0, ry=0;
  document.addEventListener('mousemove', e => {
    mx = e.clientX; my = e.clientY;
    cursor.style.left = mx + 'px'; cursor.style.top = my + 'px';
  });
  (function animateRing(){
    rx += (mx - rx) * 0.12; ry += (my - ry) * 0.12;
    ring.style.left = rx + 'px'; ring.style.top = ry + 'px';
    requestAnimationFrame(animateRing);
  })();
  document.querySelectorAll('a,button,.purchase-card,.tab-btn,.file-upload-area').forEach(el => {
    el.addEventListener('mouseenter', () => { cursor.classList.add('hover'); ring.classList.add('hover'); });
    el.addEventListener('mouseleave', () => { cursor.classList.remove('hover'); ring.classList.remove('hover'); });
  });
}

/* ── Tabs ── */
function switchTab(e, id) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  e.currentTarget.classList.add('active');
  document.getElementById(id).classList.add('active');
}

/* ── Single file input handler (for both pencil & drop area) ── */
const fileInput = document.getElementById('profile_pic_input');
const fileLabel = document.getElementById('fileLabel');
const heroAvatarImg = document.getElementById('heroAvatarImg');
const heroPlaceholder = document.getElementById('heroAvatarPlaceholder');

function updateFileLabel() {
  if (fileInput.files.length > 0) {
    fileLabel.innerHTML = '<span>' + fileInput.files[0].name + '</span> selected';
  } else {
    fileLabel.innerHTML = '<span>Choose file</span> or drag & drop — JPEG, PNG, WebP · max 5MB';
  }
}

function previewAvatar(file) {
  if (!file) return;
  const reader = new FileReader();
  reader.onload = function(e) {
    if (heroAvatarImg) {
      heroAvatarImg.src = e.target.result;
    } else if (heroPlaceholder) {
      const img = document.createElement('img');
      img.src = e.target.result;
      img.style.width = '110px';
      img.style.height = '110px';
      img.style.borderRadius = '50%';
      img.style.objectFit = 'cover';
      img.style.border = '2px solid var(--gold)';
      heroPlaceholder.parentNode.replaceChild(img, heroPlaceholder);
    }
  };
  reader.readAsDataURL(file);
}

fileInput.addEventListener('change', function() {
  updateFileLabel();
  if (this.files.length) {
    previewAvatar(this.files[0]);
  }
});

// Optional: drag & drop enhancement
const dropArea = document.getElementById('fileDropArea');
if (dropArea) {
  dropArea.addEventListener('dragover', (e) => {
    e.preventDefault();
    dropArea.style.borderColor = 'var(--gold)';
  });
  dropArea.addEventListener('dragleave', () => {
    dropArea.style.borderColor = '';
  });
  dropArea.addEventListener('drop', (e) => {
    e.preventDefault();
    dropArea.style.borderColor = '';
    const dt = e.dataTransfer;
    if (dt.files.length) {
      fileInput.files = dt.files;
      updateFileLabel();
      previewAvatar(dt.files[0]);
    }
  });
}
</script>
</body>
</html>