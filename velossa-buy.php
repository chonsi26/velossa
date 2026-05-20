<?php
// ══════════════════════════════════════════════════════════════════
//  VELOSSA — velossa-buy.php
//  Vehicle detail page + purchase request form
// ══════════════════════════════════════════════════════════════════

ob_start();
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

// ══════════════════════════════════════════════════════════════════
//  AJAX HANDLERS (must run before any HTML output)
// ══════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    ini_set('display_errors', '0');
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');

    register_shutdown_function(function () {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Server error: ' . $err['message']]);
        }
    });

    $jsonResponse = function(bool $ok, string $msg, array $extra = []) {
        ob_clean();
        echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    };

    $action = $_POST['ajax_action'];

    try {

    // ── LOGIN ──────────────────────────────────────────────────────
    if ($action === 'login') {
        $email    = trim($_POST['email']    ?? '');
        $password =      $_POST['password'] ?? '';
        if (!$email || !$password) $jsonResponse(false, 'Please fill in all fields.');

        $stmt = $pdo->prepare("SELECT id, first_name, password_hash FROM customers WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $customer = $stmt->fetch();

        if (!$customer || !password_verify($password, $customer['password_hash']))
            $jsonResponse(false, 'Invalid email or password.');

        $_SESSION['customer_id']         = $customer['id'];
        $_SESSION['customer_first_name'] = $customer['first_name'];
        $jsonResponse(true, 'Welcome back, ' . h($customer['first_name']) . '!');
    }

    // ── REGISTER ───────────────────────────────────────────────────
    if ($action === 'register') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name']  ?? '');
        $email     = trim($_POST['email']      ?? '');
        $password  =      $_POST['password']   ?? '';
        $phone     = trim($_POST['phone']      ?? '');
        $country   = trim($_POST['country']    ?? '');
        $city      = trim($_POST['city']       ?? '');
        $address   = trim($_POST['address']    ?? '');

        if (!$firstName || !$lastName || !$email || !$password)
            $jsonResponse(false, 'First name, last name, email, and password are required.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))
            $jsonResponse(false, 'Please enter a valid email address.');
        if (strlen($password) < 8)
            $jsonResponse(false, 'Password must be at least 8 characters.');

        $check = $pdo->prepare("SELECT id FROM customers WHERE email = ? LIMIT 1");
        $check->execute([$email]);
        if ($check->fetch()) $jsonResponse(false, 'An account with this email already exists.');

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $ins  = $pdo->prepare(
            "INSERT INTO customers (first_name, last_name, email, password_hash, phone, country, city, address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$firstName, $lastName, $email, $hash,
                       $phone ?: null, $country ?: null, $city ?: null, $address ?: null]);

        $newId = (int)$pdo->lastInsertId();
        $_SESSION['customer_id']         = $newId;
        $_SESSION['customer_first_name'] = $firstName;
        $jsonResponse(true, 'Welcome, ' . h($firstName) . '! Your account has been created.');
    }

    // ── PURCHASE REQUEST ───────────────────────────────────────────
    if ($action === 'purchase') {
        $customerId = (int)($_SESSION['customer_id'] ?? 0);
        if (!$customerId) $jsonResponse(false, 'You must be logged in to request a purchase.');

        $modelId = (int)($_POST['model_id'] ?? 0);
        $notes   = trim($_POST['notes'] ?? '');

        if (!$modelId) $jsonResponse(false, 'Invalid vehicle selection.');

        // Fetch model price
        $mStmt = $pdo->prepare("SELECT id, base_price_eur, is_sold_out FROM car_models WHERE id = ? LIMIT 1");
        $mStmt->execute([$modelId]);
        $model = $mStmt->fetch();

        if (!$model) $jsonResponse(false, 'Vehicle not found.');
        if ($model['is_sold_out']) $jsonResponse(false, 'This vehicle is sold out.');

        // Check for existing pending purchase
        $dupStmt = $pdo->prepare(
            "SELECT id FROM purchases WHERE customer_id = ? AND model_id = ? AND status IN ('pending','confirmed','production') LIMIT 1"
        );
        $dupStmt->execute([$customerId, $modelId]);
        if ($dupStmt->fetch()) $jsonResponse(false, 'You already have an active request for this vehicle.');

        $insStmt = $pdo->prepare(
            "INSERT INTO purchases (customer_id, model_id, purchase_price_eur, status, notes)
             VALUES (?, ?, ?, 'pending', ?)"
        );
        $insStmt->execute([$customerId, $modelId, $model['base_price_eur'], $notes ?: null]);
        $refId = (int)$pdo->lastInsertId();
        $refNum = 'VLS-' . date('Y') . '-' . str_pad($refId, 5, '0', STR_PAD_LEFT);

        $jsonResponse(true, 'Your purchase request has been submitted.', ['reference' => $refNum]);
    }

    $jsonResponse(false, 'Unknown action.');
    } catch (Throwable $e) {
        $jsonResponse(false, 'Server error: ' . $e->getMessage());
    }
}

// ══════════════════════════════════════════════════════════════════
//  FETCH MODEL BY ID
// ══════════════════════════════════════════════════════════════════
$modelId = (int)($_GET['id'] ?? 0);
if (!$modelId) {
    header('Location: velossa-models.php');
    exit;
}

$modelStmt = $pdo->prepare("
    SELECT
        m.id, m.model_code, m.model_name, m.subtitle, m.model_year,
        m.model_type_label, m.tagline, m.cta_label,
        m.base_price_eur, m.is_featured, m.is_new, m.is_sold_out, m.limited_units,
        c.label AS category_label,
        s.power_hp, s.accel_0_100_s, s.top_speed_kmh, s.max_rpm, s.dry_weight_kg,
        es.configuration, es.displacement_litres, es.induction_type,
        es.max_power_bhp, es.peak_torque_nm, es.redline_rpm,
        es.transmission, es.drive_layout,
        ci.file_path AS card_image_path, ci.alt_text AS card_image_alt,
        bi.file_path AS bg_image_path
    FROM car_models m
    JOIN car_categories c   ON c.id       = m.category_id
    JOIN model_specs    s   ON s.model_id  = m.id
    LEFT JOIN engine_specs es ON es.model_id = m.id
    JOIN images        ci   ON ci.id       = m.card_image_id
    LEFT JOIN images   bi   ON bi.id       = m.bg_image_id
    WHERE m.id = ?
    LIMIT 1
");
$modelStmt->execute([$modelId]);
$model = $modelStmt->fetch();

if (!$model) {
    header('Location: velossa-models.php');
    exit;
}

// ── Extra spec tables (optional — only exist for some models) ────
$brakeStmt = $pdo->prepare("SELECT * FROM braking_specs WHERE model_id = ? LIMIT 1");
$brakeStmt->execute([$modelId]);
$brakes = $brakeStmt->fetch() ?: [];

$tyreStmt = $pdo->prepare("SELECT * FROM tyre_specs WHERE model_id = ? LIMIT 1");
$tyreStmt->execute([$modelId]);
$tyres = $tyreStmt->fetch() ?: [];

$featuresStmt = $pdo->prepare("SELECT feature FROM model_features WHERE model_id = ? ORDER BY sort_order");
$featuresStmt->execute([$modelId]);
$features = $featuresStmt->fetchAll(PDO::FETCH_COLUMN);

// ── Company & Nav ─────────────────────────────────────────────────
$company     = $pdo->query("SELECT * FROM company LIMIT 1")->fetch();
$nav_links   = $pdo->query("SELECT * FROM nav_links ORDER BY sort_order")->fetchAll();
$social_links= $pdo->query("SELECT * FROM social_links ORDER BY sort_order")->fetchAll();

// ── Session state ─────────────────────────────────────────────────
$isLoggedIn    = isset($_SESSION['customer_id']);
$customerName  = h($_SESSION['customer_first_name'] ?? '');
$customerIdSess= (int)($_SESSION['customer_id'] ?? 0);

// ── Helpers ───────────────────────────────────────────────────────
$price   = '€' . number_format((float)$model['base_price_eur'], 0, '.', ',');
$power   = number_format((int)$model['power_hp'], 0, '.', ',');
$bgStyle = $model['bg_image_path']
           ? 'background-image:url(' . h($model['bg_image_path']) . ');'
           : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA — <?= h($model['model_name']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow+Condensed:wght@300;400;600;700&family=Barlow:wght@300;400;500&display=swap" rel="stylesheet">
<style>
:root {
  --gold:      #C9A84C;
  --gold-light:#E8C96D;
  --gold-dim:  rgba(201,168,76,0.15);
  --red:       #D42B2B;
  --red-glow:  rgba(212,43,43,0.5);
  --dark:      #080808;
  --dark-2:    #111111;
  --dark-3:    #1a1a1a;
  --dark-4:    #222222;
  --white:     #F5F0E8;
  --gray:      #888;
  --gray-light:#555;
}

*, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
html { scroll-behavior: smooth; }

body {
  background: var(--dark);
  color: var(--white);
  font-family: 'Barlow', sans-serif;
  overflow-x: hidden;
  cursor: none;
}

/* ── CURSOR ── */
.cursor, .cursor-ring { display:none; }
@media (pointer: fine) {
  .cursor {
    display:block; width:12px; height:12px;
    background:var(--gold); border-radius:50%;
    position:fixed; top:0; left:0; pointer-events:none;
    z-index:99999; transform:translate(-50%,-50%);
    transition:width .3s, height .3s; mix-blend-mode:difference;
  }
  .cursor-ring {
    display:block; width:36px; height:36px;
    border:1px solid var(--gold); border-radius:50%;
    position:fixed; top:0; left:0; pointer-events:none;
    z-index:99998; transform:translate(-50%,-50%);
    transition:width .3s, height .3s, opacity .3s; opacity:.6;
  }
  body { cursor:none; }
  .cursor.hover  { width:20px; height:20px; }
  .cursor-ring.hover { width:60px; height:60px; opacity:.3; }
}

/* ── NAV ── */
nav {
  position:fixed; top:0; left:0; right:0; z-index:1000;
  display:flex; align-items:center; justify-content:space-between;
  padding:0 60px; height:80px;
  background:rgba(8,8,8,0.96);
  backdrop-filter:blur(20px);
  border-bottom:1px solid var(--gold-dim);
}
.nav-logo {
  font-family:'Bebas Neue',sans-serif; font-size:32px;
  letter-spacing:8px; color:var(--white); text-decoration:none;
  display:flex; align-items:center; gap:12px; z-index:10;
}
.logo-emblem {
  width:32px; height:32px; border:2px solid var(--gold);
  transform:rotate(45deg); display:flex; align-items:center;
  justify-content:center; position:relative; flex-shrink:0;
}
.logo-emblem::after {
  content:'V'; font-family:'Bebas Neue'; font-size:16px;
  color:var(--gold); transform:rotate(-45deg); position:absolute;
}
.nav-links { display:flex; gap:40px; list-style:none; }
.nav-links a {
  font-family:'Barlow Condensed',sans-serif; font-size:13px;
  letter-spacing:3px; text-transform:uppercase;
  color:rgba(245,240,232,.7); text-decoration:none;
  transition:color .3s; position:relative;
}
.nav-links a::after {
  content:''; position:absolute; bottom:-4px; left:0; right:0; height:1px;
  background:var(--gold); transform:scaleX(0); transition:transform .3s;
}
.nav-links a:hover { color:var(--white); }
.nav-links a:hover::after { transform:scaleX(1); }
.nav-right { display:flex; align-items:center; gap:20px; }
.nav-user {
  font-family:'Barlow Condensed',sans-serif; font-size:12px;
  letter-spacing:2px; text-transform:uppercase; color:var(--gold);
  text-decoration:none; display:flex; align-items:center; gap:8px;
}
.nav-user .user-dot {
  width:6px; height:6px; background:var(--gold); border-radius:50%;
  animation:pulse 2s infinite;
}
@keyframes pulse {
  0%,100% { opacity:1; }
  50% { opacity:.3; }
}
.nav-cta {
  font-family:'Barlow Condensed',sans-serif; font-size:12px;
  letter-spacing:3px; text-transform:uppercase; color:var(--dark);
  background:var(--gold); padding:10px 28px; text-decoration:none;
  clip-path:polygon(10px 0%, 100% 0%, calc(100% - 10px) 100%, 0% 100%);
  transition:background .3s;
}
.nav-cta:hover { background:var(--gold-light); }
.nav-hamburger {
  display:none; flex-direction:column; gap:5px;
  background:none; border:none; cursor:pointer; padding:4px;
}
.nav-hamburger span {
  display:block; width:24px; height:1px; background:var(--white); transition:.3s;
}
.nav-hamburger.open span:nth-child(1) { transform:translateY(6px) rotate(45deg); }
.nav-hamburger.open span:nth-child(2) { opacity:0; }
.nav-hamburger.open span:nth-child(3) { transform:translateY(-6px) rotate(-45deg); }
.mobile-menu {
  display:none; position:fixed; inset:0; background:rgba(8,8,8,.98);
  z-index:999; flex-direction:column; align-items:center;
  justify-content:center; gap:32px; padding-top:80px;
}
.mobile-menu.open { display:flex; }
.mobile-menu a {
  font-family:'Bebas Neue',sans-serif; font-size:36px; letter-spacing:6px;
  color:var(--white); text-decoration:none;
}
@media (max-width:768px) {
  nav { padding:0 24px; }
  .nav-links, .nav-right { display:none; }
  .nav-hamburger { display:flex; }
}

/* ── HERO SECTION ── */
.buy-hero {
  min-height: 100vh;
  display: grid;
  grid-template-columns: 1fr 1fr;
  padding-top: 80px;
  position: relative;
  overflow: hidden;
}
.buy-hero::before {
  content: '';
  position: absolute; inset: 0;
  background: radial-gradient(ellipse at 60% 50%, rgba(201,168,76,0.05) 0%, transparent 70%);
  pointer-events: none;
}

/* Left: car visual */
.hero-visual {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 60px 40px 60px 80px;
  overflow: hidden;
}
.hero-visual-bg {
  position: absolute; inset: 0;
  background-size: cover;
  background-position: center;
  filter: brightness(0.15) saturate(0.4);
  <?= $bgStyle ?>
}
.hero-visual-bg::after {
  content: '';
  position: absolute; inset: 0;
  background: linear-gradient(to right, transparent 40%, var(--dark) 100%);
}
.hero-car-wrap {
  position: relative; z-index: 2;
  width: 100%; max-width: 700px;
}
.hero-car-wrap img {
  width: 100%;
  filter: drop-shadow(0 40px 80px rgba(201,168,76,0.2));
  animation: floatCar 6s ease-in-out infinite;
}
@keyframes floatCar {
  0%,100% { transform:translateY(0); }
  50% { transform:translateY(-12px); }
}
.hero-car-reflection {
  position: absolute; bottom: -30px; left: 0; right: 0;
  height: 80px;
  background: linear-gradient(to bottom, rgba(201,168,76,0.08), transparent);
  filter: blur(10px);
  transform: scaleY(-0.3);
}
.hero-badge-wrap {
  position: absolute; top: 40px; left: 80px; z-index: 3;
  display: flex; flex-direction: column; gap: 8px;
}
.hero-badge {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 6px 16px;
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 3px; text-transform: uppercase;
}
.badge-new {
  background: var(--red); color: #fff;
  clip-path: polygon(6px 0%, 100% 0%, calc(100% - 6px) 100%, 0% 100%);
}
.badge-featured {
  background: var(--gold); color: var(--dark);
  clip-path: polygon(6px 0%, 100% 0%, calc(100% - 6px) 100%, 0% 100%);
}
.badge-limited {
  border: 1px solid var(--gold); color: var(--gold);
}

/* Right: info & form */
.hero-info {
  display: flex;
  flex-direction: column;
  justify-content: center;
  padding: 60px 80px 60px 40px;
  position: relative;
  z-index: 2;
}
.model-eyebrow {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 12px; letter-spacing: 4px; text-transform: uppercase;
  color: var(--gold); margin-bottom: 16px;
  display: flex; align-items: center; gap: 12px;
}
.model-eyebrow::before {
  content: ''; display: block; width: 40px; height: 1px; background: var(--gold);
}
.model-name {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(52px, 6vw, 96px);
  line-height: 0.9;
  letter-spacing: 4px;
  color: var(--white);
  margin-bottom: 8px;
}
.model-name .subtitle {
  color: var(--gold);
  display: block;
}
.model-type-tag {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 13px; letter-spacing: 2px; text-transform: uppercase;
  color: var(--gray); margin-bottom: 20px;
}
.model-tagline {
  font-size: 16px; font-weight: 300; line-height: 1.7;
  color: rgba(245,240,232,.65); margin-bottom: 36px;
  max-width: 440px;
}
.price-row {
  display: flex; align-items: baseline; gap: 12px; margin-bottom: 40px;
}
.price-from {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 12px; letter-spacing: 3px; text-transform: uppercase; color: var(--gray);
}
.price-value {
  font-family: 'Bebas Neue', sans-serif; font-size: 48px;
  letter-spacing: 2px; color: var(--gold);
}

/* ── SPECS STRIP ── */
.specs-strip {
  display: grid; grid-template-columns: repeat(4, 1fr);
  border: 1px solid var(--gold-dim); margin-bottom: 40px;
}
.spec-item {
  padding: 20px; text-align: center; position: relative;
}
.spec-item + .spec-item {
  border-left: 1px solid var(--gold-dim);
}
.spec-v {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 28px; letter-spacing: 2px; color: var(--white);
}
.spec-l {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 2px; text-transform: uppercase;
  color: var(--gray); margin-top: 4px;
}

/* ── PURCHASE FORM PANEL ── */
.purchase-panel {
  background: var(--dark-2);
  border: 1px solid var(--gold-dim);
  padding: 32px;
  position: relative;
  overflow: hidden;
}
.purchase-panel::before {
  content: '';
  position: absolute; top: 0; left: 0; right: 0; height: 2px;
  background: linear-gradient(to right, transparent, var(--gold), transparent);
}
.panel-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 22px; letter-spacing: 4px; text-transform: uppercase;
  color: var(--white); margin-bottom: 6px;
}
.panel-sub {
  font-size: 13px; color: var(--gray); margin-bottom: 20px; line-height: 1.5;
}
.form-field { margin-bottom: 16px; }
.form-field label {
  display: block; font-family: 'Barlow Condensed', sans-serif;
  font-size: 11px; letter-spacing: 2px; text-transform: uppercase;
  color: var(--gray); margin-bottom: 6px;
}
.form-field textarea {
  width: 100%; background: var(--dark-3); border: 1px solid rgba(201,168,76,0.2);
  color: var(--white); font-family: 'Barlow', sans-serif; font-size: 14px;
  padding: 12px 16px; outline: none; resize: vertical; min-height: 90px;
  transition: border-color .3s;
}
.form-field textarea:focus { border-color: var(--gold); }

.btn-purchase {
  width: 100%; font-family: 'Bebas Neue', sans-serif;
  font-size: 18px; letter-spacing: 5px; text-transform: uppercase;
  color: var(--dark); background: var(--gold); border: none; cursor: pointer;
  padding: 18px; clip-path: polygon(12px 0%,100% 0%,calc(100% - 12px) 100%,0% 100%);
  transition: background .3s, transform .2s;
  position: relative; overflow: hidden;
}
.btn-purchase::after {
  content: '';
  position: absolute; inset: 0;
  background: linear-gradient(45deg, transparent 40%, rgba(255,255,255,0.15) 50%, transparent 60%);
  transform: translateX(-100%);
  transition: transform .5s;
}
.btn-purchase:hover { background: var(--gold-light); }
.btn-purchase:hover::after { transform: translateX(100%); }
.btn-purchase:disabled { opacity: .5; cursor: not-allowed; }

.btn-login-prompt {
  width: 100%; font-family: 'Bebas Neue', sans-serif;
  font-size: 18px; letter-spacing: 5px; text-transform: uppercase;
  color: var(--dark); background: var(--gold); border: none; cursor: pointer;
  padding: 18px; clip-path: polygon(12px 0%,100% 0%,calc(100% - 12px) 100%,0% 100%);
  transition: background .3s;
}
.btn-login-prompt:hover { background: var(--gold-light); }
.btn-ghost-link {
  display: block; text-align: center; margin-top: 12px;
  font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
  letter-spacing: 2px; text-transform: uppercase; color: var(--gray);
  cursor: pointer; transition: color .3s; text-decoration: none;
}
.btn-ghost-link:hover { color: var(--gold); }

.panel-user-info {
  display: flex; align-items: center; gap: 12px; margin-bottom: 20px;
  padding: 12px 16px; background: rgba(201,168,76,0.06);
  border-left: 2px solid var(--gold);
}
.panel-user-info .user-icon {
  width: 32px; height: 32px; border: 1px solid var(--gold);
  border-radius: 50%; display: flex; align-items: center; justify-content: center;
  font-family: 'Bebas Neue'; color: var(--gold); font-size: 14px; flex-shrink: 0;
}
.panel-user-info span {
  font-family: 'Barlow Condensed', sans-serif; font-size: 13px;
  letter-spacing: 1px; color: var(--gray);
}
.panel-user-info strong { color: var(--white); }

.msg-box {
  padding: 12px 16px; margin-bottom: 16px;
  font-family: 'Barlow Condensed', sans-serif; font-size: 13px; letter-spacing: 1px;
  display: none;
}
.msg-error   { background: rgba(212,43,43,0.12); border-left: 2px solid var(--red); color: #f99; }
.msg-success { background: rgba(201,168,76,0.12); border-left: 2px solid var(--gold); color: var(--gold); }
.sold-out-notice {
  text-align: center; padding: 20px;
  font-family: 'Bebas Neue', sans-serif; font-size: 18px;
  letter-spacing: 4px; color: var(--red);
  border: 1px solid rgba(212,43,43,0.3);
}

/* ── DETAIL SECTION ── */
.detail-section {
  padding: 100px 80px;
  background: var(--dark-2);
  border-top: 1px solid var(--gold-dim);
}
.detail-grid {
  max-width: 1400px; margin: 0 auto;
  display: grid; grid-template-columns: 1fr 1fr; gap: 80px;
  align-items: start;
}
.section-eyebrow {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 12px; letter-spacing: 4px; text-transform: uppercase;
  color: var(--gold); margin-bottom: 16px;
  display: flex; align-items: center; gap: 12px;
}
.section-eyebrow::before {
  content: ''; display: block; width: 30px; height: 1px; background: var(--gold);
}
.section-title {
  font-family: 'Bebas Neue', sans-serif; font-size: 48px;
  letter-spacing: 3px; color: var(--white); margin-bottom: 24px;
}
.spec-table { width: 100%; border-collapse: collapse; }
.spec-table tr {
  border-bottom: 1px solid rgba(201,168,76,0.08);
  transition: background .2s;
}
.spec-table tr:hover { background: rgba(201,168,76,0.03); }
.spec-table td {
  padding: 12px 0; vertical-align: top;
}
.spec-table td:first-child {
  font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
  letter-spacing: 2px; text-transform: uppercase; color: var(--gray);
  width: 45%;
}
.spec-table td:last-child {
  font-family: 'Barlow Condensed', sans-serif; font-size: 15px;
  letter-spacing: 1px; color: var(--white); font-weight: 600;
}
.spec-highlight td:last-child { color: var(--gold); }

/* ── WHY VELOSSA ── */
.why-section {
  padding: 80px;
  background: var(--dark);
  border-top: 1px solid var(--gold-dim);
}
.why-inner { max-width: 1400px; margin: 0 auto; }
.why-grid {
  display: grid; grid-template-columns: repeat(3,1fr); gap: 2px;
  margin-top: 48px;
}
.why-item {
  background: var(--dark-2);
  padding: 40px 32px;
  position: relative; overflow: hidden;
  transition: background .3s;
}
.why-item::before {
  content: '';
  position: absolute; top: 0; left: 0; right: 0; height: 2px;
  background: linear-gradient(to right, transparent, var(--gold-dim), transparent);
  transform: scaleX(0); transition: transform .4s;
}
.why-item:hover { background: var(--dark-3); }
.why-item:hover::before { transform: scaleX(1); }
.why-num {
  font-family: 'Bebas Neue', sans-serif; font-size: 60px;
  letter-spacing: 2px; color: var(--gold-dim); line-height: 1;
  margin-bottom: 16px;
}
.why-title {
  font-family: 'Bebas Neue', sans-serif; font-size: 22px;
  letter-spacing: 3px; color: var(--white); margin-bottom: 10px;
}
.why-desc {
  font-size: 14px; font-weight: 300; line-height: 1.7; color: var(--gray);
}

/* ── PROCESS STRIP ── */
.process-section {
  padding: 80px;
  background: var(--dark-2);
  border-top: 1px solid var(--gold-dim);
}
.process-inner { max-width: 1400px; margin: 0 auto; }
.process-steps {
  display: grid; grid-template-columns: repeat(4,1fr); gap: 0;
  margin-top: 48px;
}
.process-step {
  padding: 32px 24px; position: relative;
  border-right: 1px solid var(--gold-dim);
}
.process-step:last-child { border-right: none; }
.process-step-num {
  font-family: 'Bebas Neue', sans-serif; font-size: 13px;
  letter-spacing: 3px; color: var(--gold); margin-bottom: 12px;
}
.process-step-icon {
  font-size: 28px; margin-bottom: 12px; display: block;
}
.process-step-title {
  font-family: 'Bebas Neue', sans-serif; font-size: 20px;
  letter-spacing: 2px; color: var(--white); margin-bottom: 8px;
}
.process-step-desc {
  font-size: 13px; font-weight: 300; color: var(--gray); line-height: 1.6;
}
.process-step::after {
  content: '›';
  position: absolute; right: -12px; top: 50%; transform: translateY(-50%);
  font-size: 20px; color: var(--gold-dim); z-index: 1;
}
.process-step:last-child::after { display: none; }

/* ── FOOTER ── */
footer {
  background: var(--dark); border-top: 1px solid var(--gold-dim);
  padding: 60px 80px 32px;
}
.footer-top {
  display: grid; grid-template-columns: 2fr 1fr 1fr 1fr;
  gap: 60px; margin-bottom: 48px;
}
.footer-brand .footer-logo {
  font-family: 'Bebas Neue', sans-serif; font-size: 28px;
  letter-spacing: 8px; color: var(--white); display: block; margin-bottom: 12px;
}
.footer-brand p {
  font-size: 13px; font-weight: 300; color: var(--gray);
  line-height: 1.7; max-width: 260px;
}
footer h4 {
  font-family: 'Barlow Condensed', sans-serif; font-size: 11px;
  letter-spacing: 3px; text-transform: uppercase; color: var(--gold);
  margin-bottom: 20px;
}
footer ul { list-style: none; }
footer ul li { margin-bottom: 10px; }
footer ul li a {
  font-size: 13px; color: var(--gray); text-decoration: none; transition: color .3s;
}
footer ul li a:hover { color: var(--white); }
.footer-bottom {
  display: flex; justify-content: space-between; align-items: center;
  border-top: 1px solid var(--gold-dim); padding-top: 24px;
}
.footer-copy {
  font-size: 12px; font-family: 'Barlow Condensed', sans-serif;
  letter-spacing: 1px; color: var(--gray);
}
.footer-social { display: flex; gap: 24px; }
.footer-social a {
  font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
  letter-spacing: 2px; text-transform: uppercase;
  color: var(--gray); text-decoration: none; transition: color .3s;
}
.footer-social a:hover { color: var(--gold); }

/* ── REVEAL ANIMATION ── */
.reveal {
  opacity: 0; transform: translateY(32px);
  transition: opacity .7s ease, transform .7s ease;
}
.reveal.visible { opacity: 1; transform: none; }

/* ── RESPONSIVE ── */
@media (max-width: 1100px) {
  .buy-hero { grid-template-columns: 1fr; }
  .hero-visual { min-height: 50vh; padding: 100px 40px 40px; }
  .hero-badge-wrap { left: 40px; }
  .hero-info { padding: 40px; }
  .specs-strip { grid-template-columns: repeat(2, 1fr); }
  .spec-item:nth-child(3) { border-top: 1px solid var(--gold-dim); }
  .spec-item:nth-child(3), .spec-item:nth-child(4) { border-left: none; }
  .spec-item:nth-child(4) { border-left: 1px solid var(--gold-dim); border-top: 1px solid var(--gold-dim); }
  .detail-section { padding: 60px 40px; }
  .detail-grid { grid-template-columns: 1fr; gap: 48px; }
  .why-section, .process-section { padding: 60px 40px; }
  .why-grid { grid-template-columns: 1fr; gap: 2px; }
  .process-steps { grid-template-columns: 1fr 1fr; }
  .process-step:nth-child(2) { border-right: none; }
  .process-step:nth-child(3) { border-top: 1px solid var(--gold-dim); }
  .process-step:nth-child(4) { border-top: 1px solid var(--gold-dim); border-right: none; }
  footer { padding: 40px 24px 24px; }
  .footer-top { grid-template-columns: 1fr 1fr; gap: 32px; }
}
@media (max-width: 640px) {
  .model-name { font-size: 52px; }
  .hero-info { padding: 32px 24px; }
  .specs-strip { grid-template-columns: 1fr 1fr; }
  .process-steps { grid-template-columns: 1fr; }
  .process-step { border-right: none; border-bottom: 1px solid var(--gold-dim); }
  .process-step::after { display: none; }
  .footer-top { grid-template-columns: 1fr; }
}

/* ══════════════════════════════════════════════════════
   AUTH MODAL (matches index.php exactly)
══════════════════════════════════════════════════════ */
.auth-overlay {
  display:none; position:fixed; inset:0; z-index:9000;
  background:rgba(8,8,8,0.92); backdrop-filter:blur(12px);
  align-items:center; justify-content:center;
}
.auth-overlay.active { display:flex; }
.auth-modal {
  background:var(--dark-2); border:1px solid var(--gold-dim);
  padding:40px; width:100%; max-width:480px; position:relative;
  max-height:90vh; overflow-y:auto;
}
.auth-modal::before {
  content:''; position:absolute; top:0; left:0; right:0; height:2px;
  background:linear-gradient(to right,transparent,var(--gold),transparent);
}
.auth-close {
  position:absolute; top:16px; right:20px;
  background:none; border:none; color:var(--gray); font-size:22px;
  cursor:pointer; transition:color .3s; line-height:1;
}
.auth-close:hover { color:var(--white); }
.auth-logo {
  font-family:'Bebas Neue',sans-serif; font-size:20px;
  letter-spacing:6px; color:var(--gold); margin-bottom:6px;
}
.auth-title {
  font-family:'Bebas Neue',sans-serif; font-size:32px;
  letter-spacing:3px; color:var(--white); margin-bottom:4px;
}
.auth-sub {
  font-size:13px; color:var(--gray); margin-bottom:28px;
}
.auth-field { margin-bottom:16px; }
.auth-field label {
  display:block; font-family:'Barlow Condensed',sans-serif;
  font-size:11px; letter-spacing:2px; text-transform:uppercase;
  color:var(--gray); margin-bottom:6px;
}
.auth-field input {
  width:100%; background:var(--dark-3);
  border:1px solid rgba(201,168,76,0.2); color:var(--white);
  font-family:'Barlow',sans-serif; font-size:14px; padding:12px 16px;
  outline:none; transition:border-color .3s;
}
.auth-field input:focus { border-color:var(--gold); }
.auth-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.auth-btn {
  width:100%; font-family:'Bebas Neue',sans-serif; font-size:18px;
  letter-spacing:4px; text-transform:uppercase;
  color:var(--dark); background:var(--gold); border:none;
  padding:16px; cursor:pointer; margin-top:4px;
  clip-path:polygon(10px 0%,100% 0%,calc(100%-10px) 100%,0% 100%);
  transition:background .3s;
}
.auth-btn:hover { background:var(--gold-light); }
.auth-btn:disabled { opacity:.5; cursor:not-allowed; }
.auth-divider {
  border:none; border-top:1px solid var(--gold-dim); margin:20px 0;
}
.auth-switch {
  text-align:center; font-size:13px; color:var(--gray);
}
.auth-switch a {
  color:var(--gold); cursor:pointer; text-decoration:none;
}
.auth-switch a:hover { text-decoration:underline; }
.auth-msg {
  padding:10px 14px; margin-bottom:14px;
  font-family:'Barlow Condensed',sans-serif; font-size:13px;
  letter-spacing:1px; display:none;
}
.auth-error   { background:rgba(212,43,43,.12); border-left:2px solid var(--red); color:#f99; }
.auth-success { background:rgba(201,168,76,.12); border-left:2px solid var(--gold); color:var(--gold); }

/* Success State */
.purchase-success {
  text-align: center; padding: 32px 24px; display: none;
}
.success-icon {
  width: 64px; height: 64px; border: 2px solid var(--gold);
  transform: rotate(45deg); display: flex; align-items: center;
  justify-content: center; margin: 0 auto 24px;
}
.success-icon::after {
  content: '✓'; font-size: 24px; color: var(--gold);
  transform: rotate(-45deg); display: block;
}
.success-ref {
  font-family: 'Bebas Neue', sans-serif; font-size: 22px;
  letter-spacing: 4px; color: var(--gold); margin-bottom: 8px;
}
.success-msg {
  font-size: 14px; color: var(--gray); line-height: 1.6;
}
.success-actions {
  display: flex; gap: 12px; margin-top: 24px; justify-content: center;
}
.success-actions a {
  font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
  letter-spacing: 2px; text-transform: uppercase; color: var(--gold);
  border: 1px solid var(--gold-dim); padding: 10px 20px;
  text-decoration: none; transition: border-color .3s, color .3s;
}
.success-actions a:hover { border-color: var(--gold); color: var(--white); }

/* ── COLOR SELECTOR ── */
.color-selector {
  position: absolute;
  bottom: 28px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 10;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  white-space: nowrap;
}
.color-selector-label {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 10px; letter-spacing: 3px; text-transform: uppercase;
  color: rgba(245,240,232,.35);
}
.color-swatches {
  display: flex; gap: 10px; align-items: center;
}
.color-swatch {
  width: 26px; height: 26px; border-radius: 50%;
  cursor: pointer; border: 2px solid rgba(201,168,76,0.2);
  transition: transform .25s ease, border-color .25s ease, box-shadow .25s ease;
  position: relative; outline: none; background: none;
  flex-shrink: 0;
}
.color-swatch:hover { transform: scale(1.2); border-color: rgba(201,168,76,0.6); }
.color-swatch.active {
  border-color: var(--gold);
  box-shadow: 0 0 0 3px rgba(201,168,76,0.22);
  transform: scale(1.15);
}
/* "Original" swatch — spectrum ring */
.color-swatch--original {
  background: conic-gradient(
    #c0392b 0deg 40deg,
    #e67e22 40deg 80deg,
    #f0c030 80deg 120deg,
    #27ae60 120deg 160deg,
    #1a4fa0 160deg 200deg,
    #8e44ad 200deg 240deg,
    #f0ede8 240deg 280deg,
    #1a1a1a 280deg 320deg,
    #C9A84C 320deg 360deg
  ) !important;
}
.color-name-display {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 12px; letter-spacing: 3px; text-transform: uppercase;
  color: var(--gold-light); min-height: 16px;
  transition: opacity .2s ease;
}
@media (max-width: 640px) {
  .color-selector { bottom: 16px; }
  .color-swatch { width: 22px; height: 22px; }
}
</style>
</head>
<body>

<!-- CURSOR -->
<div class="cursor" id="cursor"></div>
<div class="cursor-ring" id="cursorRing"></div>

<!-- NAV -->
<nav>
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    <?= h($company['name']) ?>
  </a>
  <ul class="nav-links">
    <?php foreach ($nav_links as $nl): if ($nl['is_cta']) continue; ?>
      <li><a href="<?= h($nl['href']) ?>"><?= h($nl['label']) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <div class="nav-right">
    <?php if ($isLoggedIn): ?>
      <a href="velossa-profile.php" class="nav-user">
        <span class="user-dot"></span>
        <?= $customerName ?>
      </a>
    <?php else: ?>
      <a onclick="openAuthModal('login')" class="nav-user" style="cursor:pointer;">
        Sign In
      </a>
    <?php endif; ?>
    
  </div>
  <button class="nav-hamburger" id="hamburger" aria-label="Menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- MOBILE MENU -->
<div class="mobile-menu" id="mobileMenu">
  <?php foreach ($nav_links as $nl): ?>
    <a href="<?= h($nl['href']) ?>" onclick="closeMobileMenu()"><?= h($nl['label']) ?></a>
  <?php endforeach; ?>
  <?php if (!$isLoggedIn): ?>
    <a onclick="closeMobileMenu(); openAuthModal('login');">Sign In</a>
  <?php endif; ?>
</div>

<!-- ════════════ BUY HERO ════════════ -->
<section class="buy-hero">

  <!-- LEFT: Car Visual -->
  <div class="hero-visual">
    <div class="hero-visual-bg"></div>
    <div class="hero-badge-wrap">
      <?php if ($model['is_new']): ?>
        <span class="hero-badge badge-new">New <?= (int)$model['model_year'] ?></span>
      <?php endif; ?>
      <?php if ($model['is_featured']): ?>
        <span class="hero-badge badge-featured">Featured</span>
      <?php endif; ?>
      <?php if ($model['limited_units']): ?>
        <span class="hero-badge badge-limited">Limited · <?= (int)$model['limited_units'] ?> Units</span>
      <?php endif; ?>
    </div>
    <div class="hero-car-wrap">
      <img src="<?= h($model['card_image_path']) ?>" alt="<?= h($model['card_image_alt']) ?>" loading="eager" id="heroCarImg">
      <div class="hero-car-reflection"></div>
    </div>

    <!-- ── Colour Selector ── -->
    <div class="color-selector" id="colorSelector">
      <div class="color-name-display" id="colorNameDisplay">Original</div>
      <div class="color-swatches" id="colorSwatches"></div>
      <div class="color-selector-label">Select Colour</div>
    </div>
  </div>

  <!-- RIGHT: Info & Purchase -->
  <div class="hero-info">

    <div class="model-eyebrow"><?= h($model['category_label']) ?> · <?= (int)$model['model_year'] ?></div>
    <div class="model-name">
      <?= h($model['model_code']) ?><span class="subtitle"><?= h($model['subtitle']) ?></span>
    </div>
    <div class="model-type-tag"><?= h($model['model_type_label']) ?></div>
    <p class="model-tagline"><?= h($model['tagline']) ?></p>

    <div class="price-row">
      <span class="price-from">Starting From</span>
      <span class="price-value"><?= $price ?></span>
    </div>

    <!-- Specs Strip -->
    <div class="specs-strip">
      <div class="spec-item">
        <div class="spec-v"><?= $power ?>hp</div>
        <div class="spec-l">Power</div>
      </div>
      <div class="spec-item">
        <div class="spec-v"><?= h($model['accel_0_100_s']) ?>s</div>
        <div class="spec-l">0–100 km/h</div>
      </div>
      <div class="spec-item">
        <div class="spec-v"><?= (int)$model['top_speed_kmh'] ?></div>
        <div class="spec-l">Top Speed (km/h)</div>
      </div>
      <div class="spec-item">
        <div class="spec-v"><?= number_format((int)$model['max_rpm'], 0, '.', ',') ?></div>
        <div class="spec-l">Max RPM</div>
      </div>
    </div>

    <!-- Purchase Panel -->
    <div class="purchase-panel" id="purchasePanel">

      <!-- Success State (hidden initially) -->
      <div class="purchase-success" id="purchaseSuccess">
        <div class="success-icon"></div>
        <div class="success-ref" id="successRef"></div>
        <p class="success-msg">Your purchase request has been received. A Velossa specialist will contact you within 48 hours to discuss your bespoke configuration and next steps.</p>
        <div class="success-actions">
          <a href="velossa-profile.php">View My Requests</a>
          <a href="velossa-models.php">Explore Models</a>
        </div>
      </div>

      <!-- Form State -->
      <div id="purchaseForm">
        <div class="panel-title">Request Purchase</div>
        <p class="panel-sub">Submit your enquiry and a Velossa specialist will contact you within 48 hours to discuss your bespoke configuration.</p>

        <?php if ($model['is_sold_out']): ?>
          <div class="sold-out-notice">
            ◆ &nbsp; This Vehicle Is Sold Out
          </div>

        <?php elseif ($isLoggedIn): ?>
          <div class="panel-user-info">
            <div class="user-icon"><?= strtoupper(substr($_SESSION['customer_first_name'] ?? 'V', 0, 1)) ?></div>
            <div>
              <span>Requesting as &nbsp;</span><strong><?= $customerName ?></strong><br>
              <span style="font-size:11px;">Not you? <a href="velossa-profile.php" style="color:var(--gold);">Visit profile</a></span>
            </div>
          </div>
          <div class="msg-box msg-error"   id="purchaseError"></div>
          <div class="msg-box msg-success" id="purchaseSuccess2"></div>
          <div class="form-field">
            <label>Configuration Notes &amp; Preferences (optional)</label>
            <textarea id="purchaseNotes" placeholder="Preferred colour, interior options, delivery timeline or anything else you'd like us to know…"></textarea>
          </div>
          <button class="btn-purchase" id="purchaseBtn" onclick="doPurchase()">
            Submit Purchase Request
          </button>
          <a href="velossa-models.php" class="btn-ghost-link">← Back to Collection</a>

        <?php else: ?>
          <div class="msg-box msg-error" id="purchaseError"></div>
          <p style="font-size:13px;color:var(--gray);margin-bottom:20px;line-height:1.6;">
            You must be signed in to submit a purchase request. Join thousands of Velossa owners worldwide.
          </p>
          <button class="btn-login-prompt" onclick="openAuthModal('login')">
            Sign In to Request
          </button>
          <a onclick="openAuthModal('register')" class="btn-ghost-link">
            No account yet? Create one — it's free
          </a>
        <?php endif; ?>
      </div><!-- /purchaseForm -->

    </div><!-- /purchase-panel -->

  </div><!-- /hero-info -->

</section>

<!-- ════════════ FULL SPECS ════════════ -->
<section class="detail-section">
  <div class="detail-grid">

    <div class="reveal">
      <div class="section-eyebrow">Technical Data</div>
      <div class="section-title">ENGINE &amp;<br>DRIVETRAIN</div>
      <table class="spec-table">
        <?php if (!empty($model['configuration'])): ?>
        <tr>
          <td>Configuration</td>
          <td><?= h($model['configuration']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($model['displacement_litres']) && (float)$model['displacement_litres'] > 0): ?>
        <tr>
          <td>Displacement</td>
          <td><?= number_format((float)$model['displacement_litres'], 1) ?> L</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($model['induction_type'])): ?>
        <tr>
          <td>Induction</td>
          <td><?= h($model['induction_type']) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="spec-highlight">
          <td>Power Output</td>
          <td><?= $power ?> hp</td>
        </tr>
        <?php if (!empty($model['peak_torque_nm'])): ?>
        <tr class="spec-highlight">
          <td>Peak Torque</td>
          <td><?= number_format((int)$model['peak_torque_nm'], 0, '.', ',') ?> Nm</td>
        </tr>
        <?php endif; ?>
        <?php $rpm = $model['redline_rpm'] ?? $model['max_rpm']; if (!empty($rpm)): ?>
        <tr>
          <td>Redline</td>
          <td><?= number_format((int)$rpm, 0, '.', ',') ?> rpm</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($model['transmission'])): ?>
        <tr>
          <td>Transmission</td>
          <td><?= h($model['transmission']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($model['drive_layout'])): ?>
        <tr>
          <td>Drive Layout</td>
          <td><?= h($model['drive_layout']) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="spec-highlight">
          <td>0–100 km/h</td>
          <td><?= h($model['accel_0_100_s']) ?> seconds</td>
        </tr>
        <tr class="spec-highlight">
          <td>Top Speed</td>
          <td><?= (int)$model['top_speed_kmh'] ?> km/h</td>
        </tr>
      </table>
    </div>

    <div class="reveal">
      <div class="section-eyebrow">Chassis</div>
      <div class="section-title">WEIGHT &amp;<br>CHASSIS</div>
      <table class="spec-table">
        <?php if (!empty($model['dry_weight_kg'])): ?>
        <tr class="spec-highlight">
          <td>Dry Weight</td>
          <td><?= number_format((int)$model['dry_weight_kg'], 0, '.', ',') ?> kg</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($brakes['front_rotor_mm'])): ?>
        <tr>
          <td>Front Brakes</td>
          <td><?= (int)$brakes['front_rotor_mm'] ?>mm · <?= (int)$brakes['front_piston_count'] ?>-piston</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($brakes['rear_rotor_mm'])): ?>
        <tr>
          <td>Rear Brakes</td>
          <td><?= (int)$brakes['rear_rotor_mm'] ?>mm · <?= (int)$brakes['rear_piston_count'] ?>-piston</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($brakes['rotor_material'])): ?>
        <tr>
          <td>Rotor Material</td>
          <td><?= h($brakes['rotor_material']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($brakes['stopping_distance_100_0_m'])): ?>
        <tr class="spec-highlight">
          <td>100–0 km/h</td>
          <td><?= (int)$brakes['stopping_distance_100_0_m'] ?> m</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($tyres['brand'])): ?>
        <tr>
          <td>Tyres</td>
          <td><?= h($tyres['brand']) ?> <?= h($tyres['compound']) ?></td>
        </tr>
        <tr>
          <td>Front / Rear</td>
          <td><?= h($tyres['front_size']) ?> / <?= h($tyres['rear_size']) ?></td>
        </tr>
        <?php endif; ?>
        <tr>
          <td>Category</td>
          <td><?= h($model['category_label']) ?></td>
        </tr>
        <tr>
          <td>Model Year</td>
          <td><?= (int)$model['model_year'] ?></td>
        </tr>
        <tr class="spec-highlight">
          <td>Starting Price</td>
          <td><?= $price ?></td>
        </tr>
        <?php if (!empty($features)): ?>
        <tr>
          <td>Key Features</td>
          <td style="line-height:1.8;"><?= implode('<br>', array_map('h', $features)) ?></td>
        </tr>
        <?php endif; ?>
      </table>
    </div>

  </div>
</section>

<!-- ════════════ WHY VELOSSA ════════════ -->
<section class="why-section">
  <div class="why-inner">
    <div class="section-eyebrow reveal">The Velossa Promise</div>
    <div class="section-title reveal">YOUR OWNERSHIP<br>EXPERIENCE</div>
    <div class="why-grid">
      <div class="why-item reveal">
        <div class="why-num">01</div>
        <div class="why-title">Bespoke Configuration</div>
        <p class="why-desc">Every Velossa is tailored to its owner. From paint colour to cabin leather, your specialist guides you through every detail in our Modena atelier.</p>
      </div>
      <div class="why-item reveal">
        <div class="why-num">02</div>
        <div class="why-title">Dedicated Specialist</div>
        <p class="why-desc">A single point of contact from first enquiry to delivery day. Your specialist knows your vehicle — and your preferences — intimately.</p>
      </div>
      <div class="why-item reveal">
        <div class="why-num">03</div>
        <div class="why-title">Lifetime Partnership</div>
        <p class="why-desc">Velossa ownership extends beyond delivery. Priority servicing, exclusive owner events, and resale assistance are included for the life of the vehicle.</p>
      </div>
    </div>
  </div>
</section>

<!-- ════════════ PROCESS ════════════ -->
<section class="process-section">
  <div class="process-inner">
    <div class="section-eyebrow reveal">How It Works</div>
    <div class="section-title reveal">THE PURCHASE<br>PROCESS</div>
    <div class="process-steps">
      <div class="process-step reveal">
        <div class="process-step-num">STEP 01</div>
        <span class="process-step-icon">✦</span>
        <div class="process-step-title">Submit Enquiry</div>
        <p class="process-step-desc">Fill in your purchase request above. A Velossa specialist will reach out within 48 hours.</p>
      </div>
      <div class="process-step reveal">
        <div class="process-step-num">STEP 02</div>
        <span class="process-step-icon">◈</span>
        <div class="process-step-title">Configure</div>
        <p class="process-step-desc">Collaborate with your specialist to design every detail — paint, interior, options, and performance packages.</p>
      </div>
      <div class="process-step reveal">
        <div class="process-step-num">STEP 03</div>
        <span class="process-step-icon">◉</span>
        <div class="process-step-title">Production</div>
        <p class="process-step-desc">Your vehicle is handcrafted in Modena. Build progress updates are shared throughout the process.</p>
      </div>
      <div class="process-step reveal">
        <div class="process-step-num">STEP 04</div>
        <span class="process-step-icon">◆</span>
        <div class="process-step-title">Delivery</div>
        <p class="process-step-desc">White-glove delivery to your door, or collect in person at our Modena factory. Your legend begins.</p>
      </div>
    </div>
  </div>
</section>

<!-- ════════════ FOOTER ════════════ -->
<footer>
  <div class="footer-top">
    <div class="footer-brand">
      <span class="footer-logo"><?= h($company['name']) ?></span>
      <p><?= h($company['description']) ?></p>
    </div>
    <div>
      <h4>Models</h4>
      <ul>
        <li><a href="velossa-buy.php?id=1">SR-900 Tempesta</a></li>
        <li><a href="velossa-buy.php?id=2">VX-750 Aquila</a></li>
        <li><a href="velossa-buy.php?id=3">EV-X Fulmine</a></li>
        <li><a href="velossa-buy.php?id=4">GT-500 Veltro</a></li>
      </ul>
    </div>
    <div>
      <h4>Company</h4>
      <ul>
        <li><a href="velossa-heritage.php">Heritage</a></li>
        <li><a href="velossa-performance.php">Performance</a></li>
        <li><a href="velossa-racing.php">Racing</a></li>
        <li><a href="velossa-models.php">Models</a></li>
      </ul>
    </div>
    <div>
      <h4>Account</h4>
      <ul>
        <?php if ($isLoggedIn): ?>
          <li><a href="velossa-profile.php">My Profile</a></li>
          <li><a href="velossa-profile.php">My Orders</a></li>
        <?php else: ?>
          <li><a onclick="openAuthModal('login')" style="cursor:pointer;">Sign In</a></li>
          <li><a onclick="openAuthModal('register')" style="cursor:pointer;">Register</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="footer-copy">© <?= date('Y') ?> <?= h($company['legal_name']) ?> — All Rights Reserved</div>
    <div class="footer-social">
      <?php foreach ($social_links as $sl): ?>
        <a href="<?= h($sl['url']) ?>"><?= h($sl['platform']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</footer>

<!-- ════════════ AUTH OVERLAY (Login / Register) ════════════ -->
<div class="auth-overlay" id="authOverlay">

  <!-- LOGIN -->
  <div class="auth-modal" id="loginModal">
    <button class="auth-close" onclick="closeAuthModal()">✕</button>
    <div class="auth-logo">VELOSSA</div>
    <div class="auth-title">Welcome Back</div>
    <p class="auth-sub">Sign in to submit your purchase request.</p>
    <div class="auth-msg auth-error"   id="loginError"></div>
    <div class="auth-msg auth-success" id="loginSuccess"></div>
    <div class="auth-field">
      <label>Email Address</label>
      <input type="email" id="loginEmail" placeholder="your@email.com" autocomplete="email">
    </div>
    <div class="auth-field">
      <label>Password</label>
      <input type="password" id="loginPassword" placeholder="Your password" autocomplete="current-password">
    </div>
    <button class="auth-btn" id="loginBtn" onclick="doLogin()">Sign In</button>
    <hr class="auth-divider">
    <div class="auth-switch">
      New to Velossa? <a onclick="switchToRegister()">Create an account</a>
    </div>
  </div>

  <!-- REGISTER -->
  <div class="auth-modal" id="registerModal" style="display:none;">
    <button class="auth-close" onclick="closeAuthModal()">✕</button>
    <div class="auth-logo">VELOSSA</div>
    <div class="auth-title">Join Velossa</div>
    <p class="auth-sub">Create your account to request your vehicle.</p>
    <div class="auth-msg auth-error"   id="registerError"></div>
    <div class="auth-msg auth-success" id="registerSuccess"></div>
    <div class="auth-row">
      <div class="auth-field">
        <label>First Name <span style="color:var(--red)">*</span></label>
        <input type="text" id="regFirstName" placeholder="Enzo" autocomplete="given-name">
      </div>
      <div class="auth-field">
        <label>Last Name <span style="color:var(--red)">*</span></label>
        <input type="text" id="regLastName" placeholder="Velossa" autocomplete="family-name">
      </div>
    </div>
    <div class="auth-field">
      <label>Email Address <span style="color:var(--red)">*</span></label>
      <input type="email" id="regEmail" placeholder="your@email.com" autocomplete="email">
    </div>
    <div class="auth-row">
      <div class="auth-field">
        <label>Password <span style="color:var(--red)">*</span></label>
        <input type="password" id="regPassword" placeholder="Min. 8 characters" autocomplete="new-password">
      </div>
      <div class="auth-field">
        <label>Phone</label>
        <input type="tel" id="regPhone" placeholder="+39 000 000 0000" autocomplete="tel">
      </div>
    </div>
    <div class="auth-row">
      <div class="auth-field">
        <label>Country</label>
        <input type="text" id="regCountry" placeholder="Italy" autocomplete="country-name">
      </div>
      <div class="auth-field">
        <label>City</label>
        <input type="text" id="regCity" placeholder="Modena" autocomplete="address-level2">
      </div>
    </div>
    <div class="auth-field">
      <label>Address</label>
      <input type="text" id="regAddress" placeholder="Via Roma 1" autocomplete="street-address">
    </div>
    <button class="auth-btn" id="registerBtn" onclick="doRegister()">Create Account</button>
    <hr class="auth-divider">
    <div class="auth-switch">
      Already have an account? <a onclick="switchToLogin()">Sign in here</a>
    </div>
  </div>

</div><!-- /auth-overlay -->

<script>
/* ── Session state ── */
const IS_LOGGED_IN = <?= $isLoggedIn ? 'true' : 'false' ?>;
const MODEL_ID     = <?= (int)$model['id'] ?>;

/* ── Custom cursor ── */
const cursor = document.getElementById('cursor');
const ring   = document.getElementById('cursorRing');
if (window.matchMedia('(pointer: fine)').matches && cursor && ring) {
  let mx=0,my=0,rx=0,ry=0;
  document.addEventListener('mousemove', e => {
    mx=e.clientX; my=e.clientY;
    cursor.style.left=mx+'px'; cursor.style.top=my+'px';
  });
  (function tick(){
    rx+=(mx-rx)*.12; ry+=(my-ry)*.12;
    ring.style.left=rx+'px'; ring.style.top=ry+'px';
    requestAnimationFrame(tick);
  })();
  document.querySelectorAll('a,button,.why-item,.process-step').forEach(el => {
    el.addEventListener('mouseenter',()=>{ cursor.classList.add('hover'); ring.classList.add('hover'); });
    el.addEventListener('mouseleave',()=>{ cursor.classList.remove('hover'); ring.classList.remove('hover'); });
  });
}

/* ── Hamburger ── */
const hamburger  = document.getElementById('hamburger');
const mobileMenu = document.getElementById('mobileMenu');
hamburger.addEventListener('click',()=>{
  const open = mobileMenu.classList.toggle('open');
  hamburger.classList.toggle('open',open);
  document.body.style.overflow = open ? 'hidden' : '';
});
function closeMobileMenu(){
  mobileMenu.classList.remove('open'); hamburger.classList.remove('open');
  document.body.style.overflow='';
}
document.addEventListener('keydown', e => { if(e.key==='Escape'){ closeAuthModal(); closeMobileMenu(); }});

/* ── Scroll reveal ── */
const ro = new IntersectionObserver((entries)=>{
  entries.forEach((en,i)=>{
    if(en.isIntersecting){ setTimeout(()=>en.target.classList.add('visible'),i*90); ro.unobserve(en.target); }
  });
},{ threshold:0.08 });
document.querySelectorAll('.reveal').forEach(el=>ro.observe(el));

/* ══════ AUTH MODAL ══════ */
function openAuthModal(panel){
  document.getElementById('authOverlay').classList.add('active');
  document.body.style.overflow='hidden';
  panel==='register' ? switchToRegister() : switchToLogin();
}
function closeAuthModal(){
  document.getElementById('authOverlay').classList.remove('active');
  document.body.style.overflow='';
  clearMsgs();
}
function switchToLogin(){
  document.getElementById('loginModal').style.display='';
  document.getElementById('registerModal').style.display='none';
  clearMsgs();
}
function switchToRegister(){
  document.getElementById('loginModal').style.display='none';
  document.getElementById('registerModal').style.display='';
  clearMsgs();
}
document.getElementById('authOverlay').addEventListener('click',function(e){
  if(e.target===this) closeAuthModal();
});

function clearMsgs(){
  ['loginError','loginSuccess','registerError','registerSuccess'].forEach(id=>{
    const el=document.getElementById(id);
    el.style.display='none'; el.textContent='';
  });
}
function showAuthMsg(id,msg){
  clearMsgs();
  const el=document.getElementById(id);
  el.textContent=msg; el.style.display='block';
}

/* ── LOGIN ── */
function doLogin(){
  const email    = document.getElementById('loginEmail').value.trim();
  const password = document.getElementById('loginPassword').value;
  const btn      = document.getElementById('loginBtn');
  if(!email||!password){ showAuthMsg('loginError','Please fill in all fields.'); return; }

  btn.disabled=true; btn.textContent='Signing In…';
  const fd=new FormData();
  fd.append('ajax_action','login');
  fd.append('email',email);
  fd.append('password',password);

  fetch('velossa-buy.php?id='+MODEL_ID,{method:'POST',body:fd})
    .then(r=>r.json())
    .then(data=>{
      if(data.success){
        showAuthMsg('loginSuccess',data.message);
        setTimeout(()=>window.location.reload(), 900);
      } else {
        showAuthMsg('loginError',data.message);
        btn.disabled=false; btn.textContent='Sign In';
      }
    })
    .catch(err=>{
      showAuthMsg('loginError','Request failed. Please try again.');
      btn.disabled=false; btn.textContent='Sign In';
    });
}

/* ── REGISTER ── */
function doRegister(){
  const btn=document.getElementById('registerBtn');
  const fields={
    first_name: document.getElementById('regFirstName').value.trim(),
    last_name:  document.getElementById('regLastName').value.trim(),
    email:      document.getElementById('regEmail').value.trim(),
    password:   document.getElementById('regPassword').value,
    phone:      document.getElementById('regPhone').value.trim(),
    country:    document.getElementById('regCountry').value.trim(),
    city:       document.getElementById('regCity').value.trim(),
    address:    document.getElementById('regAddress').value.trim(),
  };
  if(!fields.first_name||!fields.last_name||!fields.email||!fields.password){
    showAuthMsg('registerError','First name, last name, email, and password are required.'); return;
  }
  if(fields.password.length<8){ showAuthMsg('registerError','Password must be at least 8 characters.'); return; }

  btn.disabled=true; btn.textContent='Creating Account…';
  const fd=new FormData();
  fd.append('ajax_action','register');
  Object.entries(fields).forEach(([k,v])=>fd.append(k,v));

  fetch('velossa-buy.php?id='+MODEL_ID,{method:'POST',body:fd})
    .then(r=>r.json())
    .then(data=>{
      if(data.success){
        showAuthMsg('registerSuccess',data.message);
        setTimeout(()=>window.location.reload(), 1000);
      } else {
        showAuthMsg('registerError',data.message);
        btn.disabled=false; btn.textContent='Create Account';
      }
    })
    .catch(()=>{
      showAuthMsg('registerError','Request failed. Please try again.');
      btn.disabled=false; btn.textContent='Create Account';
    });
}

/* Enter shortcuts */
document.getElementById('loginPassword').addEventListener('keydown',e=>{ if(e.key==='Enter') doLogin(); });

/* ══════ PURCHASE ══════ */
function doPurchase(){
  const btn   = document.getElementById('purchaseBtn');
  const notes = document.getElementById('purchaseNotes').value.trim();
  const errEl = document.getElementById('purchaseError');

  errEl.style.display='none';
  btn.disabled=true; btn.textContent='Submitting Request…';

  const fd=new FormData();
  fd.append('ajax_action','purchase');
  fd.append('model_id', MODEL_ID);
  fd.append('notes', notes);

  fetch('velossa-buy.php?id='+MODEL_ID,{method:'POST',body:fd})
    .then(r=>r.json())
    .then(data=>{
      if(data.success){
        // Show success state
        document.getElementById('purchaseForm').style.display='none';
        const succ = document.getElementById('purchaseSuccess');
        succ.style.display='block';
        document.getElementById('successRef').textContent = data.reference || '';
      } else {
        errEl.textContent=data.message;
        errEl.style.display='block';
        btn.disabled=false; btn.textContent='Submit Purchase Request';
      }
    })
    .catch(()=>{
      errEl.textContent='Request failed. Please try again.';
      errEl.style.display='block';
      btn.disabled=false; btn.textContent='Submit Purchase Request';
    });
}

/* ══════ COLOUR SELECTOR ══════ */
(function () {
  const carImg       = document.getElementById('heroCarImg');
  const nameDisplay  = document.getElementById('colorNameDisplay');
  const swatchWrap   = document.getElementById('colorSwatches');
  if (!carImg || !swatchWrap) return;

  const SHADOW = 'drop-shadow(0 40px 80px rgba(201,168,76,0.22))';

  const COLOURS = [
    { name: 'Original',       cls: 'color-swatch--original', filter: 'none' },
    { name: 'Obsidian Black', hex: '#111111',                 filter: 'grayscale(92%) brightness(0.38) contrast(1.25)' },
    { name: 'Pearl White',    hex: '#e8e4dc',                 filter: 'grayscale(22%) brightness(1.85) saturate(0.25) contrast(0.92)' },
    { name: 'Crimson Red',    hex: '#b52222',                 filter: 'hue-rotate(-22deg) saturate(2.6) brightness(0.84)' },
    { name: 'Cobalt Blue',    hex: '#1a4fa0',                 filter: 'hue-rotate(188deg) saturate(2.1) brightness(0.78)' },
    { name: 'Racing Green',   hex: '#1a5c30',                 filter: 'hue-rotate(108deg) saturate(1.9) brightness(0.72)' },
    { name: 'Solar Yellow',   hex: '#e8be20',                 filter: 'hue-rotate(42deg) saturate(2.8) brightness(1.05)' },
    { name: 'Velossa Gold',   hex: '#C9A84C',                 filter: 'hue-rotate(18deg) saturate(1.6) brightness(1.08) sepia(0.18)' },
    { name: 'Midnight Plum',  hex: '#4a1a6e',                 filter: 'hue-rotate(252deg) saturate(1.8) brightness(0.62)' },
  ];

  function applyColor(color, swatchEl) {
    /* update filter */
    const f = color.filter === 'none' ? SHADOW : color.filter + ' ' + SHADOW;
    carImg.style.transition = 'filter 0.48s ease';
    carImg.style.filter = f;

    /* update active swatch */
    swatchWrap.querySelectorAll('.color-swatch').forEach(s => s.classList.remove('active'));
    swatchEl.classList.add('active');

    /* update label with fade */
    nameDisplay.style.opacity = '0';
    setTimeout(() => {
      nameDisplay.textContent = color.name;
      nameDisplay.style.opacity = '1';
    }, 180);
  }

  COLOURS.forEach((color, i) => {
    const btn = document.createElement('button');
    btn.className = 'color-swatch' + (color.cls ? ' ' + color.cls : '') + (i === 0 ? ' active' : '');
    btn.title = color.name;
    btn.setAttribute('aria-label', color.name);
    if (color.hex) btn.style.backgroundColor = color.hex;
    /* subtle border tweak for white swatch */
    if (color.hex === '#e8e4dc') btn.style.borderColor = 'rgba(245,240,232,0.4)';
    btn.addEventListener('click', () => applyColor(color, btn));
    swatchWrap.appendChild(btn);
  });

  /* re-apply cursor hover effects to swatches */
  swatchWrap.querySelectorAll('.color-swatch').forEach(el => {
    el.addEventListener('mouseenter', () => {
      if (cursor) cursor.classList.add('hover');
      if (ring) ring.classList.add('hover');
    });
    el.addEventListener('mouseleave', () => {
      if (cursor) cursor.classList.remove('hover');
      if (ring) ring.classList.remove('hover');
    });
  });
})();
</script>
</body>
</html>