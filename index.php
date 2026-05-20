<?php
ob_start(); // Buffer all output — prevents stray notices/warnings from corrupting JSON responses

// ══════════════════════════════════════════════════════════════════
//  VELOSSA — index.php
//  Database-driven homepage connected to velossa_db (MySQL)
// ══════════════════════════════════════════════════════════════════

session_start();

// ─── AJAX Auth Handlers (run before any output) ───────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    // Suppress PHP's HTML error output so it never corrupts the JSON response
    ini_set('display_errors', '0');
    error_reporting(E_ALL);

    // Wipe anything buffered before us (PHP notices, BOM, whitespace, etc.)
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');

    // Catch fatal errors (E_ERROR, E_PARSE, etc.) that bypass try/catch
    register_shutdown_function(function () {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            ob_clean();
            echo json_encode([
                'success' => false,
                'message' => 'Server error: ' . $err['message'] . ' (line ' . $err['line'] . ')',
            ]);
        }
    });

    // Helper: clean buffer, send JSON, die
    $jsonResponse = function(bool $ok, string $msg) {
        ob_clean();
        echo json_encode(['success' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    };

    // ── Shared DB bootstrap for AJAX ──────────────────────────────
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'velossa_db');
    define('DB_USER',    'root');
    define('DB_PASS',    '');
    define('DB_CHARSET', 'utf8mb4');

    try {
        $pdoAjax = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET),
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES   => false]
        );
    } catch (PDOException $e) {
        $jsonResponse(false, 'Database connection failed.');
    }

    $action = $_POST['ajax_action'];

    try {

    // ── LOGIN ──────────────────────────────────────────────────────
    if ($action === 'login') {
        $email    = trim($_POST['email']    ?? '');
        $password =      $_POST['password'] ?? '';

        if (!$email || !$password) {
            $jsonResponse(false, 'Please fill in all fields.');
        }

        $stmt = $pdoAjax->prepare("SELECT id, first_name, password_hash FROM customers WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $customer = $stmt->fetch();

        if (!$customer || !password_verify($password, $customer['password_hash'])) {
            $jsonResponse(false, 'Invalid email or password.');
        }

        $_SESSION['customer_id']         = $customer['id'];
        $_SESSION['customer_first_name'] = $customer['first_name'];
        $jsonResponse(true, 'Welcome back, ' . htmlspecialchars($customer['first_name']) . '!');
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

        if (!$firstName || !$lastName || !$email || !$password) {
            $jsonResponse(false, 'First name, last name, email, and password are required.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $jsonResponse(false, 'Please enter a valid email address.');
        }
        if (strlen($password) < 8) {
            $jsonResponse(false, 'Password must be at least 8 characters.');
        }

        // Check duplicate email
        $check = $pdoAjax->prepare("SELECT id FROM customers WHERE email = ? LIMIT 1");
        $check->execute([$email]);
        if ($check->fetch()) {
            $jsonResponse(false, 'An account with this email already exists.');
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $ins  = $pdoAjax->prepare(
            "INSERT INTO customers (first_name, last_name, email, password_hash, phone, country, city, address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$firstName, $lastName, $email, $hash,
                       $phone ?: null, $country ?: null, $city ?: null, $address ?: null]);

        $newId = (int)$pdoAjax->lastInsertId();
        $_SESSION['customer_id']         = $newId;
        $_SESSION['customer_first_name'] = $firstName;
        $jsonResponse(true, 'Welcome, ' . htmlspecialchars($firstName) . '! Your account has been created.');
    }

    // ── LOGOUT ─────────────────────────────────────────────────────
    if ($action === 'logout') {
        session_destroy();
        $jsonResponse(true, 'Logged out.');
    }

    $jsonResponse(false, 'Unknown action.');

    } catch (Throwable $e) {
        $jsonResponse(false, 'Server error: ' . $e->getMessage());
    }

} // end AJAX handler


// ─── Database Configuration ───────────────────────────────────────
if (!defined('DB_HOST')) {
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'velossa_db');
    define('DB_USER',    'root');      // ← change to your DB user
    define('DB_PASS',    '');          // ← change to your DB password
    define('DB_CHARSET', 'utf8mb4');
}

// ─── PDO Connection ───────────────────────────────────────────────
try {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST, DB_NAME, DB_CHARSET
    );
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

// ──────────────────────────────────────────────────────────────────
//  DATA FETCHING
// ──────────────────────────────────────────────────────────────────

// 1. Company info (tagline, description, legal name)
$company = $pdo->query("SELECT * FROM company LIMIT 1")->fetch();

// 2. Nav links (split into normal links and CTA)
$allNavLinks  = $pdo->query("SELECT * FROM nav_links ORDER BY sort_order")->fetchAll();
$navLinks     = array_filter($allNavLinks, fn($l) => !$l['is_cta']);
$navCtaLink   = current(array_filter($allNavLinks, fn($l) =>  $l['is_cta'])) ?: ['label' => 'Configure', 'href' => '#'];

// 3. Social links
$socialLinks  = $pdo->query("SELECT * FROM social_links ORDER BY sort_order")->fetchAll();

// 4. Hero image
$heroImg = $pdo->query(
    "SELECT file_path, alt_text FROM images
     WHERE file_path = 'images/hero-car.png' AND is_lazy = 0
     LIMIT 1"
)->fetch() ?: ['file_path' => 'images/hero-car.png', 'alt_text' => 'Velossa SR-900 Tempesta — hero shot'];

// 5. Featured model (is_featured = 1) — used for hero tag + model year
$featuredModel = $pdo->query(
    "SELECT m.*, ms.power_hp, ms.accel_0_100_s, ms.top_speed_kmh, ms.max_rpm
     FROM car_models m
     JOIN model_specs ms ON ms.model_id = m.id
     WHERE m.is_featured = 1
     LIMIT 1"
)->fetch();

// 6. Models grid — first 3 by sort_order, with specs and card images
$models = $pdo->query(
    "SELECT m.*, ms.power_hp, ms.accel_0_100_s, ms.top_speed_kmh,
            ci.file_path AS card_img, ci.alt_text AS card_alt
     FROM car_models m
     JOIN model_specs ms ON ms.model_id = m.id
     JOIN images ci      ON ci.id = m.card_image_id
     ORDER BY m.sort_order
     LIMIT 3"
)->fetchAll();

// 7. Performance section data (SR-900 engine + chassis info)
$perfData = $pdo->query(
    "SELECT ms.max_rpm,
            es.displacement_litres, es.peak_torque_nm,
            es.transmission, es.drive_layout
     FROM car_models m
     JOIN model_specs  ms ON ms.model_id = m.id
     JOIN engine_specs es ON es.model_id = m.id
     WHERE m.model_code = 'SR-900'
     LIMIT 1"
)->fetch();

// Parse transmission string → badge "7spd" + label "Dual Clutch"
$gearNum   = '7';
$gearLabel = 'Dual Clutch';
if ($perfData) {
    preg_match('/(\d+)/', $perfData['transmission'], $gm);
    $gearNum   = $gm[1] ?? '7';
    $gearLabel = str_contains($perfData['transmission'], 'DCT') ? 'Dual Clutch' : 'Gearbox';
}

// 8. SR-900 feature list (Performance section)
$features = $pdo->query(
    "SELECT feature FROM model_features
     WHERE model_id = (SELECT id FROM car_models WHERE model_code = 'SR-900')
     ORDER BY sort_order"
)->fetchAll();

// 9. Heritage milestones (show 4 on homepage)
$milestones = $pdo->query(
    "SELECT hm.year, hm.title, hm.description
     FROM heritage_milestones hm
     ORDER BY hm.sort_order
     LIMIT 4"
)->fetchAll();

// 10. Heritage vintage image
$heritageImg = $pdo->query(
    "SELECT file_path, alt_text FROM images
     WHERE file_path = 'images/car-vintage.png'
     LIMIT 1"
)->fetch() ?: ['file_path' => 'images/car-vintage.png', 'alt_text' => 'Velossa — the original'];

// 11. Footer columns + links
$footerColumns  = $pdo->query("SELECT * FROM footer_columns ORDER BY sort_order")->fetchAll();
$footerLinksAll = $pdo->query("SELECT * FROM footer_links ORDER BY column_id, sort_order")->fetchAll();

// Group footer links by column_id
$footerByCol = [];
foreach ($footerLinksAll as $fl) {
    $footerByCol[$fl['column_id']][] = $fl;
}

// ─── Helper: escape output ────────────────────────────────────────
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── Derived values ───────────────────────────────────────────────
$pageTitle   = h($company['name'] ?? 'VELOSSA') . ' — ' . h($company['tagline'] ?? 'Born From Speed');
$foundedYear = (int)($company['founded_year'] ?? 1963);
$currentYear = date('Y');
$yearsLegend = $currentYear - $foundedYear;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?></title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow+Condensed:wght@300;400;600;700&family=Barlow:wght@300;400;500&display=swap" rel="stylesheet">
<style>
  :root {
    --gold: #C9A84C;
    --gold-light: #E8C96D;
    --red: #D42B2B;
    --red-glow: rgba(212,43,43,0.6);
    --dark: #080808;
    --dark-2: #111111;
    --dark-3: #1a1a1a;
    --white: #F5F0E8;
    --gray: #888;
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

  /* ── CUSTOM CURSOR (desktop only) ── */
  .cursor, .cursor-ring { display: none; }

  @media (pointer: fine) {
    .cursor {
      display: block;
      width: 12px; height: 12px;
      background: var(--gold);
      border-radius: 50%;
      position: fixed; top:0; left:0;
      pointer-events: none;
      z-index: 99999;
      transform: translate(-50%,-50%);
      transition: width 0.3s, height 0.3s, background 0.3s;
      mix-blend-mode: difference;
    }
    .cursor-ring {
      display: block;
      width: 36px; height: 36px;
      border: 1px solid var(--gold);
      border-radius: 50%;
      position: fixed; top:0; left:0;
      pointer-events: none;
      z-index: 99998;
      transform: translate(-50%,-50%);
      transition: width 0.3s, height 0.3s, opacity 0.3s;
      opacity: 0.6;
    }
    body { cursor: none; }
    .cursor.hover { width: 20px; height: 20px; }
    .cursor-ring.hover { width: 60px; height: 60px; opacity: 0.3; }
  }

  /* ── NAV ── */
  nav {
    position: fixed; top:0; left:0; right:0;
    z-index: 1000;
    display: flex; align-items: center; justify-content: space-between;
    padding: 0 60px;
    height: 80px;
    background: linear-gradient(to bottom, rgba(0,0,0,0.85) 0%, transparent 100%);
    transition: background 0.4s, backdrop-filter 0.4s;
  }
  nav.scrolled {
    background: rgba(8,8,8,0.95);
    backdrop-filter: blur(20px);
    border-bottom: 1px solid rgba(201,168,76,0.15);
  }

  .nav-logo {
    font-family: 'Bebas Neue', sans-serif;
    font-size: 32px;
    letter-spacing: 8px;
    color: var(--white);
    text-decoration: none;
    display: flex; align-items: center; gap: 12px;
    z-index: 10;
  }
  .logo-emblem {
    width: 32px; height: 32px;
    border: 2px solid var(--gold);
    transform: rotate(45deg);
    display: flex; align-items: center; justify-content: center;
    position: relative;
    flex-shrink: 0;
  }
  .logo-emblem::after {
    content: 'V';
    font-family: 'Bebas Neue';
    font-size: 16px;
    color: var(--gold);
    transform: rotate(-45deg);
    position: absolute;
  }

  .nav-links {
    display: flex; gap: 40px; list-style: none;
  }
  .nav-links a {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 13px;
    letter-spacing: 3px;
    text-transform: uppercase;
    color: rgba(245,240,232,0.7);
    text-decoration: none;
    transition: color 0.3s;
    position: relative;
  }
  .nav-links a::after {
    content:'';
    position: absolute; bottom:-4px; left:0; right:0; height:1px;
    background: var(--gold);
    transform: scaleX(0);
    transition: transform 0.3s;
  }
  .nav-links a:hover { color: var(--white); }
  .nav-links a:hover::after { transform: scaleX(1); }

  .nav-cta {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px;
    letter-spacing: 3px;
    text-transform: uppercase;
    color: var(--dark);
    background: var(--gold);
    padding: 10px 28px;
    text-decoration: none;
    clip-path: polygon(10px 0%, 100% 0%, calc(100% - 10px) 100%, 0% 100%);
    transition: background 0.3s;
  }
  .nav-cta:hover { background: var(--gold-light); }

  /* Hamburger */
  .nav-hamburger {
    display: none;
    flex-direction: column;
    gap: 5px;
    background: none;
    border: none;
    cursor: pointer;
    padding: 6px;
    z-index: 1010;
  }
  .nav-hamburger span {
    display: block;
    width: 26px; height: 2px;
    background: var(--white);
    transition: transform 0.3s, opacity 0.3s, background 0.3s;
  }
  .nav-hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); background: var(--gold); }
  .nav-hamburger.open span:nth-child(2) { opacity: 0; }
  .nav-hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); background: var(--gold); }

  /* Mobile menu drawer */
  .mobile-menu {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(8,8,8,0.97);
    backdrop-filter: blur(24px);
    z-index: 999;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.35s;
  }
  .mobile-menu.open {
    opacity: 1;
    pointer-events: all;
  }
  .mobile-menu a {
    font-family: 'Bebas Neue', sans-serif;
    font-size: 42px;
    letter-spacing: 6px;
    color: rgba(245,240,232,0.6);
    text-decoration: none;
    transition: color 0.25s;
    padding: 8px 0;
    border-bottom: 1px solid rgba(255,255,255,0.06);
    width: 80%;
    text-align: center;
  }
  .mobile-menu a:hover, .mobile-menu a:active { color: var(--gold); }
  .mobile-menu .mobile-cta {
    margin-top: 24px;
    background: var(--gold);
    color: var(--dark);
    font-size: 14px;
    letter-spacing: 4px;
    padding: 14px 40px;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    border-bottom: none;
    width: auto;
    font-family: 'Barlow Condensed', sans-serif;
    text-transform: uppercase;
  }

  /* ── HERO ── */
  #hero {
    height: 100vh;
    min-height: 600px;
    position: relative;
    display: flex; align-items: center;
    overflow: hidden;
  }

  .hero-bg {
    position: absolute; inset:0;
    background:
      radial-gradient(ellipse 80% 60% at 70% 50%, rgba(212,43,43,0.08) 0%, transparent 70%),
      radial-gradient(ellipse 60% 80% at 20% 80%, rgba(201,168,76,0.05) 0%, transparent 60%),
      linear-gradient(135deg, #080808 0%, #0d0d0d 50%, #0a0808 100%);
  }

  .hero-grid {
    position: absolute; inset:0; opacity: 0.04;
    background-image:
      linear-gradient(rgba(245,240,232,1) 1px, transparent 1px),
      linear-gradient(90deg, rgba(245,240,232,1) 1px, transparent 1px);
    background-size: 80px 80px;
    transform: perspective(800px) rotateX(60deg) translateY(30%);
    transform-origin: bottom;
  }

  .hero-glow {
    position: absolute;
    right: -5%; top: 50%;
    transform: translateY(-50%);
    width: 70vw; height: 70vh;
    background: radial-gradient(ellipse at center, rgba(212,43,43,0.12) 0%, transparent 70%);
    pointer-events: none;
    animation: glowPulse 4s ease-in-out infinite;
  }
  @keyframes glowPulse {
    0%,100% { opacity:0.6; transform:translateY(-50%) scale(1); }
    50% { opacity:1; transform:translateY(-50%) scale(1.05); }
  }

  /* ── HERO CAR IMAGE ── */
  .hero-car {
    position: absolute;
    right: -2%; top: 50%;
    transform: translateY(-50%) translateX(120vw); /* starts off-screen right */
    width: 65vw;
    max-width: 900px;
    pointer-events: none;
    opacity: 0;
    will-change: transform, opacity;
  }
  .hero-car img {
    width: 100%;
    height: auto;
    display: block;
    mix-blend-mode: lighten;
    filter: drop-shadow(0 30px 80px rgba(212,43,43,0.35))
            drop-shadow(0 0 60px rgba(212,43,43,0.18));
  }
  @keyframes carFloat {
    0%,100% { transform: translateY(-50%) translateX(0px); }
    50% { transform: translateY(-51%) translateX(-8px); }
  }
  @keyframes carEntrance {
    0%   { transform: translateY(-50%) translateX(120vw); opacity: 0; }
    15%  { opacity: 1; }
    70%  { transform: translateY(-50%) translateX(-18px); opacity: 1; }
    82%  { transform: translateY(-50%) translateX(10px); }
    92%  { transform: translateY(-50%) translateX(-6px); }
    100% { transform: translateY(-50%) translateX(0px); opacity: 1; }
  }

  .hero-content {
    position: relative; z-index:10;
    padding-left: 8vw;
    max-width: 700px;
  }

  .hero-tag {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px;
    letter-spacing: 6px;
    text-transform: uppercase;
    color: var(--gold);
    display: flex; align-items: center; gap: 12px;
    margin-bottom: 24px;
    animation: fadeUp 1s 0.2s both;
  }
  .hero-tag::before {
    content:''; width: 40px; height: 1px;
    background: var(--gold);
  }

  .hero-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(72px, 12vw, 160px);
    line-height: 0.88;
    letter-spacing: -2px;
    animation: fadeUp 1s 0.4s both;
  }
  .hero-title span {
    color: transparent;
    -webkit-text-stroke: 1px rgba(245,240,232,0.3);
    display: block;
  }
  .hero-title em { font-style: normal; color: var(--gold); }

  .hero-sub {
    font-size: 15px;
    font-weight: 300;
    letter-spacing: 1px;
    color: rgba(245,240,232,0.55);
    margin-top: 28px;
    max-width: 380px;
    line-height: 1.7;
    animation: fadeUp 1s 0.6s both;
  }

  .hero-actions {
    display: flex; gap: 20px; align-items: center; flex-wrap: wrap;
    margin-top: 44px;
    animation: fadeUp 1s 0.8s both;
  }

  .btn-primary {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px;
    letter-spacing: 4px;
    text-transform: uppercase;
    color: var(--dark);
    background: var(--gold);
    padding: 16px 40px;
    text-decoration: none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: background 0.3s, transform 0.2s;
    display: inline-block;
  }
  .btn-primary:hover { background: var(--gold-light); transform: translateY(-2px); }

  .btn-ghost {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px;
    letter-spacing: 4px;
    text-transform: uppercase;
    color: var(--white);
    background: transparent;
    border: 1px solid rgba(245,240,232,0.25);
    padding: 15px 40px;
    text-decoration: none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: border-color 0.3s, color 0.3s, transform 0.2s;
    display: inline-block;
  }
  .btn-ghost:hover { border-color: var(--gold); color: var(--gold); transform: translateY(-2px); }

  .scroll-hint {
    position: absolute; bottom: 60px; right: 8vw;
    display: flex; flex-direction: column; align-items: center; gap: 12px;
    animation: fadeUp 1s 1.2s both;
  }
  .scroll-hint span {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--gray); writing-mode: vertical-rl; transform: rotate(180deg);
  }
  .scroll-line {
    width: 1px; height: 60px;
    background: linear-gradient(to bottom, transparent, var(--gold));
    animation: scrollLine 2s ease-in-out infinite;
  }
  @keyframes scrollLine {
    0% { transform: scaleY(0); transform-origin: top; }
    50% { transform: scaleY(1); transform-origin: top; }
    51% { transform: scaleY(1); transform-origin: bottom; }
    100% { transform: scaleY(0); transform-origin: bottom; }
  }

  @keyframes fadeUp {
    from { opacity:0; transform: translateY(40px); }
    to { opacity:1; transform: translateY(0); }
  }

  /* ── MARQUEE ── */
  .marquee-strip {
    background: var(--gold);
    padding: 14px 0; overflow: hidden;
  }
  .marquee-track {
    display: flex; width: max-content;
    animation: marquee 30s linear infinite;
  }
  .marquee-track span {
    font-family: 'Bebas Neue', sans-serif;
    font-size: 14px; letter-spacing: 6px; color: var(--dark);
    padding: 0 40px; white-space: nowrap;
    display: flex; align-items: center; gap: 40px;
  }
  .marquee-track span::after { content: '◆'; font-size: 8px; }
  @keyframes marquee {
    from { transform: translateX(0); }
    to { transform: translateX(-50%); }
  }

  /* ── MODELS ── */
  #models { padding: 140px 8vw; position: relative; }

  .section-header {
    display: flex; justify-content: space-between; align-items: flex-end;
    margin-bottom: 80px;
  }
  .section-eyebrow {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 5px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 16px;
  }
  .section-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(40px, 7vw, 96px);
    line-height: 0.9; letter-spacing: -1px;
  }
  .section-link {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--gold); text-decoration: none;
    display: flex; align-items: center; gap: 10px;
    border-bottom: 1px solid rgba(201,168,76,0.3);
    padding-bottom: 4px; transition: color 0.3s; white-space: nowrap;
  }
  .section-link:hover { color: var(--gold-light); }
  .section-link::after { content: '→'; font-size: 16px; }

  .models-grid {
    display: grid;
    grid-template-columns: 1.6fr 1fr;
    grid-template-rows: auto auto;
    gap: 2px;
  }

  .model-card {
    position: relative; overflow: hidden;
    background: var(--dark-2); cursor: none;
  }
  .model-card.featured { grid-row: 1 / 3; }

  .car-scene {
    width: 100%; aspect-ratio: 4/3;
    background: linear-gradient(135deg, #111 0%, #080808 100%);
    position: relative; overflow: hidden;
    transition: transform 0.8s cubic-bezier(0.25,0.46,0.45,0.94);
  }
  .model-card:hover .car-scene { transform: scale(1.04); }
  .model-card.featured .car-scene { aspect-ratio: 4/5; min-height: 500px; }

  .model-overlay {
    position: absolute; inset:0;
    background: linear-gradient(to top, rgba(8,8,8,0.95) 0%, rgba(8,8,8,0.4) 40%, transparent 70%);
    pointer-events: none; /* let clicks pass through to swatches */
  }
  .model-info {
    position: absolute; bottom:0; left:0; right:0;
    padding: 36px 36px 32px; z-index: 10;
    pointer-events: none; /* swatches beneath must be clickable */
  }
  .model-type {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 8px;
  }
  .model-name {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(28px, 4vw, 56px); line-height: 0.95; letter-spacing: 1px;
  }
  .model-specs {
    display: flex; gap: 28px; margin-top: 16px;
    opacity: 0; transform: translateY(12px);
    transition: opacity 0.4s, transform 0.4s;
  }
  .model-card:hover .model-specs { opacity:1; transform: translateY(0); }
  .model-spec-v {
    font-family: 'Bebas Neue', sans-serif; font-size: 22px; color: var(--white);
  }
  .model-spec-l {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 2px; text-transform: uppercase;
    color: var(--gray); margin-top: 2px;
  }

  /* ── CAR IMAGE inside model cards ── */
  .car-img-wrap {
    position: absolute; inset: 0;
    display: flex; align-items: center; justify-content: center;
    padding: 30px;
  }
  .car-img-wrap img {
    width: 85%;
    height: 100%;
    object-fit: contain;
    mix-blend-mode: lighten;
    filter: drop-shadow(0 20px 40px rgba(0,0,0,0.8))
            drop-shadow(0 0 30px rgba(212,43,43,0.2));
    transition: filter 0.4s;
  }
  .model-card:hover .car-img-wrap img {
    filter: drop-shadow(0 20px 60px rgba(0,0,0,0.9))
            drop-shadow(0 0 50px rgba(212,43,43,0.35));
  }

  .car-floor {
    position: absolute; bottom:0; left:0; right:0; height:30%;
    background: linear-gradient(to bottom, transparent, rgba(201,168,76,0.03));
  }

  /* ── PERFORMANCE ── */
  #performance {
    padding: 120px 8vw;
    background: linear-gradient(135deg, #0a0a0a 0%, #080808 100%);
    position: relative; overflow: hidden;
  }
  .perf-bg-text {
    position: absolute; top:50%; left:50%;
    transform: translate(-50%, -50%);
    font-family: 'Bebas Neue', sans-serif;
    font-size: 28vw; color: transparent;
    -webkit-text-stroke: 1px rgba(245,240,232,0.025);
    pointer-events: none; white-space: nowrap; letter-spacing: -5px;
  }
  .perf-grid {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 100px; align-items: center; position: relative; z-index:1;
  }
  .rpm-gauge {
    width: 100%; aspect-ratio: 1; max-width: 420px;
    position: relative; margin: 0 auto;
  }
  .gauge-ring {
    position: absolute; inset: 0;
    border-radius: 50%; border: 1px solid rgba(201,168,76,0.15);
  }
  .gauge-ring:nth-child(2) { inset:8%; border-color: rgba(201,168,76,0.08); }
  .gauge-ring:nth-child(3) { inset:16%; border-color: rgba(212,43,43,0.12); }
  .gauge-center {
    position: absolute; inset:20%;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    border: 1px solid rgba(201,168,76,0.2); border-radius: 50%;
    background: radial-gradient(circle, rgba(212,43,43,0.05) 0%, transparent 70%);
  }
  .gauge-rpm {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(36px, 6vw, 72px); line-height: 1; color: var(--white);
  }
  .gauge-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 4px; text-transform: uppercase; color: var(--gold);
  }
  .gauge-arc { position: absolute; inset:4%; }

  .perf-stats {
    display: grid; grid-template-columns: 1fr 1fr; gap: 2px; margin-top: 32px;
  }
  .perf-stat-box {
    background: var(--dark-2); padding: 28px 24px;
    border: 1px solid rgba(255,255,255,0.04); position: relative; overflow: hidden;
    transition: border-color 0.3s;
  }
  .perf-stat-box:hover { border-color: rgba(201,168,76,0.2); }
  .perf-stat-box::before {
    content:''; position: absolute; top:0; left:0; right:0; height:2px;
    background: var(--gold); transform: scaleX(0);
    transform-origin: left; transition: transform 0.5s;
  }
  .perf-stat-box:hover::before { transform: scaleX(1); }
  .psb-v {
    font-family: 'Bebas Neue', sans-serif; font-size: 42px; color: var(--white); line-height: 1;
  }
  .psb-v em { font-style: normal; font-size: 22px; color: var(--gold); }
  .psb-l {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gray); margin-top: 6px;
  }
  .perf-content .section-title { margin-bottom: 32px; }
  .perf-desc {
    font-size: 15px; font-weight: 300;
    color: rgba(245,240,232,0.5); line-height: 1.8;
    max-width: 480px; margin-bottom: 48px;
  }
  .feature-list { list-style: none; display: flex; flex-direction: column; gap: 0; }
  .feature-item {
    padding: 20px 0; border-bottom: 1px solid rgba(255,255,255,0.06);
    display: flex; align-items: center; gap: 20px;
    transition: padding-left 0.3s; cursor: default;
  }
  .feature-item:hover { padding-left: 8px; }
  .feature-item::before {
    content: ''; width: 6px; height: 6px;
    background: var(--gold); transform: rotate(45deg); flex-shrink: 0;
  }
  .feature-item span {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 16px; letter-spacing: 2px; color: rgba(245,240,232,0.75); text-transform: uppercase;
  }

  /* ── HERITAGE ── */
  #heritage { padding: 140px 8vw; position: relative; overflow: hidden; }
  .heritage-layout {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 80px; align-items: center;
  }
  .year-block {
    display: flex; gap: 40px; align-items: flex-start;
    padding: 36px 0; border-top: 1px solid rgba(255,255,255,0.07);
    transition: padding-left 0.3s; cursor: default;
  }
  .year-block:hover { padding-left: 12px; }
  .year-block:first-child { border-top: none; }
  .year-num {
    font-family: 'Bebas Neue', sans-serif; font-size: 52px;
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,0.4);
    line-height: 1; flex-shrink: 0; width: 120px;
    transition: color 0.3s, -webkit-text-stroke 0.3s;
  }
  .year-block:hover .year-num { color: var(--gold); -webkit-text-stroke: 1px var(--gold); }
  .year-title {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 18px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase;
    color: var(--white); margin-bottom: 8px;
  }
  .year-desc {
    font-size: 13px; font-weight: 300;
    color: rgba(245,240,232,0.45); line-height: 1.7;
  }
  .heritage-img-frame {
    position: relative; aspect-ratio: 3/4;
    background: var(--dark-2); overflow: hidden;
  }
  .heritage-img-frame::before {
    content:''; position: absolute; inset:-1px;
    border: 1px solid rgba(201,168,76,0.2); z-index: 2; pointer-events: none;
  }
  .heritage-img-frame::after {
    content:''; position: absolute; top:20px; left:20px; right:-20px; bottom:-20px;
    border: 1px solid rgba(201,168,76,0.08); z-index: -1;
  }

  .heritage-img-inner {
    width:100%; height:100%;
    background: radial-gradient(ellipse at 50% 30%, rgba(212,43,43,0.08) 0%, transparent 60%),
                linear-gradient(180deg, #1a1a1a 0%, #0d0d0d 100%);
    display: flex; align-items: center; justify-content: center; position: relative;
    overflow: hidden;
  }
  .heritage-img-inner img {
    width: 75%;
    height: auto;
    object-fit: contain;
    opacity: 0.85;
    mix-blend-mode: lighten;
    filter: sepia(0.3) drop-shadow(0 20px 40px rgba(0,0,0,0.8));
  }

  .heritage-badge {
    position: absolute; bottom: -20px; right: -20px;
    width: 120px; height: 120px; background: var(--gold);
    clip-path: polygon(50% 0%, 100% 25%, 100% 75%, 50% 100%, 0% 75%, 0% 25%);
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    z-index: 10;
  }
  .hb-year { font-family: 'Bebas Neue', sans-serif; font-size: 28px; color: var(--dark); line-height: 1; }
  .hb-text { font-family: 'Barlow Condensed', sans-serif; font-size: 9px; letter-spacing: 2px; color: var(--dark); text-transform: uppercase; }

  /* ── CTA ── */
  #cta {
    padding: 120px 8vw;
    background: radial-gradient(ellipse at 50% 0%, rgba(212,43,43,0.1) 0%, transparent 60%), var(--dark);
    text-align: center; position: relative; overflow: hidden;
  }
  .cta-tagline {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px; letter-spacing: 6px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 24px;
  }
  .cta-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(48px, 10vw, 130px);
    line-height: 0.88; letter-spacing: -2px; margin-bottom: 48px;
  }
  .cta-title span {
    color: transparent; -webkit-text-stroke: 1px rgba(245,240,232,0.2); display: block;
  }
  .cta-actions { display: flex; gap: 20px; justify-content: center; flex-wrap: wrap; }

  /* ── FOOTER ── */
  footer {
    background: var(--dark-2);
    border-top: 1px solid rgba(201,168,76,0.12);
    padding: 60px 8vw 40px;
  }
  .footer-top {
    display: grid; grid-template-columns: 2fr 1fr 1fr 1fr;
    gap: 60px; padding-bottom: 60px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
  }
  .footer-logo {
    font-family: 'Bebas Neue', sans-serif; font-size: 28px;
    letter-spacing: 8px; color: var(--white); display: block; margin-bottom: 16px;
  }
  .footer-brand p { font-size: 13px; font-weight: 300; color: var(--gray); line-height: 1.7; max-width: 260px; }
  .footer-col h4 {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 24px;
  }
  .footer-col ul { list-style: none; }
  .footer-col ul li { margin-bottom: 12px; }
  .footer-col ul a { font-size: 13px; font-weight: 300; color: var(--gray); text-decoration: none; transition: color 0.3s; }
  .footer-col ul a:hover { color: var(--white); }
  .footer-bottom {
    display: flex; justify-content: space-between; align-items: center; padding-top: 32px;
  }
  .footer-copy {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 2px; color: rgba(136,136,136,0.5); text-transform: uppercase;
  }
  .footer-social { display: flex; gap: 24px; }
  .social-link {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gray); text-decoration: none; transition: color 0.3s;
  }
  .social-link:hover { color: var(--gold); }

  /* ── REVEAL ANIMATION ── */
  .reveal {
    opacity: 0; transform: translateY(50px);
    transition: opacity 0.8s ease, transform 0.8s ease;
  }
  .reveal.visible { opacity: 1; transform: translateY(0); }


  /* ════════════════════════════════════════
     RESPONSIVE — TABLET  (≤ 1024px)
  ════════════════════════════════════════ */
  @media (max-width: 1024px) {
    nav { padding: 0 32px; }
    .nav-links { gap: 24px; }
    .nav-links li:nth-child(n+4) { display: none; }
    .hero-car { width: 55vw; right: -4%; }
    .perf-grid { gap: 60px; }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 40px; }
    .footer-brand { grid-column: 1 / -1; }
  }


  /* ════════════════════════════════════════
     RESPONSIVE — MOBILE  (≤ 768px)
  ════════════════════════════════════════ */
  @media (max-width: 768px) {
    body { cursor: auto; }

    nav { padding: 0 20px; height: 68px; }
    .nav-logo { font-size: 24px; letter-spacing: 5px; }
    .nav-links, .nav-cta { display: none; }
    .nav-hamburger { display: flex; }
    .mobile-menu { display: flex; }

    #hero {
      height: auto;
      min-height: 100svh;
      align-items: flex-end;
      padding-bottom: 0;
    }

    .hero-car {
      width: 130vw;
      right: -30vw;
      top: 12%;
      transform: none;
      opacity: 0.35;
      animation: none;
    }

    .hero-glow {
      width: 100vw; height: 50vh;
      right: 0; top: 10%;
      transform: none;
    }

    .hero-content {
      padding: 120px 20px 0;
      max-width: 100%;
      width: 100%;
      position: relative;
      z-index: 10;
    }

    .hero-tag { font-size: 11px; letter-spacing: 4px; margin-bottom: 16px; }
    .hero-tag::before { width: 24px; }
    .hero-title { font-size: clamp(72px, 20vw, 120px); letter-spacing: -1px; }
    .hero-sub { font-size: 14px; max-width: 100%; margin-top: 20px; }
    .hero-actions { margin-top: 32px; gap: 12px; }
    .btn-primary, .btn-ghost { padding: 14px 28px; font-size: 11px; }

    .scroll-hint { display: none; }

    #models { padding: 80px 20px 60px; }
    .section-header { flex-direction: column; align-items: flex-start; gap: 20px; margin-bottom: 40px; }
    .section-title { font-size: clamp(40px, 12vw, 64px); }
    .models-grid { grid-template-columns: 1fr; grid-template-rows: auto; }
    .model-card.featured { grid-row: auto; }
    .model-card.featured .car-scene { aspect-ratio: 16/9; min-height: 0; }
    .model-specs { opacity: 1 !important; transform: translateY(0) !important; }
    .model-info { padding: 24px 20px 20px; }
    .model-name { font-size: clamp(28px, 8vw, 40px); }

    #performance { padding: 80px 20px; }
    .perf-bg-text { font-size: 50vw; }
    .perf-grid { grid-template-columns: 1fr; gap: 48px; }
    .rpm-gauge { max-width: 280px; }
    .gauge-rpm { font-size: 42px; }
    .perf-stats { grid-template-columns: 1fr 1fr; gap: 2px; }
    .psb-v { font-size: 32px; }
    .psb-v em { font-size: 18px; }
    .perf-stat-box { padding: 20px 16px; }
    .perf-desc { font-size: 14px; margin-bottom: 32px; }
    .feature-item { padding: 16px 0; }
    .feature-item span { font-size: 14px; }

    #heritage { padding: 80px 20px 100px; }
    .heritage-layout { grid-template-columns: 1fr; gap: 60px; }
    .heritage-visual { order: -1; }
    .heritage-img-frame { aspect-ratio: 4/3; max-width: 420px; margin: 0 auto; }
    .heritage-img-frame::after { display: none; }
    .heritage-badge { bottom: -16px; right: 0; width: 90px; height: 90px; }
    .hb-year { font-size: 22px; }
    .year-block { gap: 20px; padding: 24px 0; }
    .year-num { font-size: 38px; width: 86px; }

    #cta { padding: 80px 20px; }
    .cta-title { font-size: clamp(44px, 14vw, 80px); margin-bottom: 36px; }
    .cta-actions { flex-direction: column; align-items: center; gap: 12px; }
    .cta-actions .btn-primary,
    .cta-actions .btn-ghost { width: 100%; max-width: 320px; text-align: center; }

    footer { padding: 48px 20px 32px; }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 32px; padding-bottom: 40px; }
    .footer-brand { grid-column: 1 / -1; }
    .footer-brand p { max-width: 100%; }
    .footer-bottom { flex-direction: column; gap: 20px; text-align: center; }
  }


  /* ════════════════════════════════════════
     RESPONSIVE — SMALL MOBILE  (≤ 480px)
  ════════════════════════════════════════ */
  @media (max-width: 480px) {
    .hero-title { font-size: clamp(64px, 22vw, 100px); }
    .models-grid { gap: 4px; }
    .footer-top { grid-template-columns: 1fr; gap: 28px; }
    .perf-stats { grid-template-columns: 1fr 1fr; }
    .psb-v { font-size: 28px; }
    .mobile-menu a { font-size: 34px; }
    .marquee-track span { font-size: 12px; padding: 0 24px; gap: 24px; }
  }
  /* ── AUTH MODAL ── */
  .auth-overlay {
    display: none;
    position: fixed; inset: 0; z-index: 99000;
    background: rgba(0,0,0,0.82);
    backdrop-filter: blur(12px);
    align-items: center; justify-content: center;
  }
  .auth-overlay.active { display: flex; }

  .auth-modal {
    background: var(--dark-2);
    border: 1px solid rgba(201,168,76,0.22);
    width: 100%; max-width: 460px;
    padding: 52px 44px 44px;
    position: relative;
    animation: modalIn 0.35s cubic-bezier(0.34,1.56,0.64,1) both;
  }
  @keyframes modalIn {
    from { opacity: 0; transform: translateY(30px) scale(0.96); }
    to   { opacity: 1; transform: translateY(0)    scale(1); }
  }

  .auth-modal-close {
    position: absolute; top: 16px; right: 20px;
    background: none; border: none; cursor: pointer;
    font-size: 22px; color: var(--gray);
    transition: color 0.2s; line-height: 1;
  }
  .auth-modal-close:hover { color: var(--gold); }

  .auth-modal-eyebrow {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 5px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 10px;
  }
  .auth-modal-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: 38px; letter-spacing: 2px; margin-bottom: 32px;
  }

  .auth-field { margin-bottom: 18px; }
  .auth-field label {
    display: block;
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 3px; text-transform: uppercase;
    color: rgba(245,240,232,0.55); margin-bottom: 8px;
  }
  .auth-field input {
    width: 100%;
    background: rgba(255,255,255,0.04);
    border: 1px solid rgba(255,255,255,0.1);
    color: var(--white);
    font-family: 'Barlow', sans-serif;
    font-size: 14px;
    padding: 13px 16px;
    outline: none;
    transition: border-color 0.25s;
  }
  .auth-field input:focus { border-color: rgba(201,168,76,0.5); }
  .auth-field input::placeholder { color: rgba(245,240,232,0.2); }

  .auth-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }

  .auth-btn {
    width: 100%; margin-top: 8px;
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 13px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--dark); background: var(--gold);
    border: none; cursor: pointer;
    padding: 16px;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: background 0.25s, opacity 0.25s;
  }
  .auth-btn:hover { background: var(--gold-light); }
  .auth-btn:disabled { opacity: 0.5; cursor: not-allowed; }

  .auth-switch {
    text-align: center; margin-top: 22px;
    font-size: 13px; color: rgba(245,240,232,0.45);
  }
  .auth-switch a {
    color: var(--gold); text-decoration: none;
    border-bottom: 1px solid rgba(201,168,76,0.3);
    padding-bottom: 1px; transition: color 0.2s;
    cursor: pointer;
  }
  .auth-switch a:hover { color: var(--gold-light); }

  .auth-error {
    background: rgba(212,43,43,0.12);
    border: 1px solid rgba(212,43,43,0.3);
    color: #f08080;
    font-size: 13px; padding: 11px 14px;
    margin-bottom: 16px; display: none;
  }
  .auth-success {
    background: rgba(76,175,80,0.1);
    border: 1px solid rgba(76,175,80,0.3);
    color: #a5d6a7;
    font-size: 13px; padding: 11px 14px;
    margin-bottom: 16px; display: none;
  }

  .auth-divider {
    height: 1px; background: rgba(255,255,255,0.07);
    margin: 28px 0 24px;
  }

  @media (max-width: 520px) {
    .auth-modal { padding: 44px 22px 36px; margin: 16px; }
    .auth-row { grid-template-columns: 1fr; }
  }

  /* ── CAR COLOR SELECTOR ─────────────────────────────────────────── */
  .color-selector {
    position: absolute;
    top: 12px;
    right: 12px;
    bottom: auto;
    left: auto;
    z-index: 20;
    display: flex;
    flex-direction: row;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
    padding: 7px 10px;
    background: rgba(8,8,8,0.65);
    backdrop-filter: blur(6px);
    border: 1px solid rgba(255,255,255,0.07);
    border-radius: 40px;
    opacity: 0;
    transform: translateY(-6px);
    transition: opacity 0.35s ease, transform 0.35s ease;
    pointer-events: none;
    max-width: calc(100% - 24px);
  }
  .model-card:hover .color-selector {
    opacity: 1;
    transform: translateY(0);
    pointer-events: all;
  }
  @media (max-width: 768px) {
    .color-selector { opacity: 1; transform: translateY(0); pointer-events: all; }
  }

  .color-selector-heading {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 8px;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: rgba(245,240,232,0.35);
    white-space: nowrap;
    margin-right: 3px;
  }

  /* compact dot-only swatch — no name label */
  .cs-swatch {
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    background: none;
    border: none;
    padding: 0;
    transition: transform 0.2s ease;
    flex-shrink: 0;
  }
  .cs-swatch:hover { transform: scale(1.25); }

  .cs-ring {
    width: 18px; height: 18px;
    border-radius: 50%;
    border: 2px solid transparent;
    padding: 2px;
    transition: border-color 0.2s ease;
    flex-shrink: 0;
  }
  .cs-swatch.active .cs-ring { border-color: var(--gold); }

  .cs-dot {
    width: 100%; height: 100%;
    border-radius: 50%;
    position: relative;
    overflow: hidden;
    box-shadow: 0 2px 6px rgba(0,0,0,0.5);
  }
  .cs-dot::after {
    content: '';
    position: absolute;
    top: 2px; left: 2px;
    width: 45%; height: 35%;
    background: radial-gradient(ellipse, rgba(255,255,255,0.5), transparent);
    border-radius: 50%;
  }

  /* hide name labels on card swatches — too small for text */
  .color-selector .cs-name { display: none; }

  /* ── HERO COLOR SELECTOR ─────────────────────────────────────────── */
  .hero-color-selector {
    position: absolute;
    bottom: 80px;         /* above the scroll-hint */
    right: 8vw;
    z-index: 20;
    display: flex;
    flex-direction: row;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
    padding: 7px 10px;
    background: rgba(8,8,8,0.65);
    backdrop-filter: blur(6px);
    border: 1px solid rgba(255,255,255,0.07);
    border-radius: 40px;
    max-width: calc(100% - 48px);
    animation: fadeUp 1s 1.4s both;
  }
  .hero-color-selector .color-selector-heading {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 8px;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: rgba(245,240,232,0.35);
    white-space: nowrap;
    margin-right: 3px;
  }
  .hero-color-selector .swatches-row {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
    align-items: center;
  }
  /* hero swatches same compact size as model cards */
  .hero-color-selector .cs-ring { width: 18px; height: 18px; }
  .hero-color-selector .cs-name { display: none; }
  @media (max-width: 768px) {
    .hero-color-selector { bottom: 60px; right: 20px; }
  }
</style>
</head>
<body>

<div class="cursor" id="cursor"></div>
<div class="cursor-ring" id="cursorRing"></div>

<!-- ══ MOBILE MENU DRAWER ══════════════════════════════════════════ -->
<div class="mobile-menu" id="mobileMenu">
  <?php foreach ($navLinks as $link): ?>
    <a href="<?= h($link['href']) ?>" onclick="closeMobileMenu()">
      <?= h($link['label']) ?>
    </a>
  <?php endforeach; ?>
  <a href="<?= h($navCtaLink['href']) ?>" class="mobile-cta" onclick="closeMobileMenu()">
    <?= h($navCtaLink['label']) ?> Now
  </a>
</div>

<!-- ══ NAV ════════════════════════════════════════════════════════ -->
<nav id="navbar">
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    <?= h($company['name'] ?? 'VELOSSA') ?>
  </a>
  <ul class="nav-links">
    <?php foreach ($navLinks as $link): ?>
      <li><a href="<?= h($link['href']) ?>"><?= h($link['label']) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <a href="<?= h($navCtaLink['href']) ?>" class="nav-cta">
    <?= h($navCtaLink['label']) ?>
  </a>
  <button class="nav-hamburger" id="hamburger" aria-label="Menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- ══ HERO ═══════════════════════════════════════════════════════ -->
<section id="hero">
  <div class="hero-bg"></div>
  <div class="hero-grid"></div>
  <div class="hero-glow"></div>

  <div class="hero-car">
    <img
      src="<?= h($heroImg['file_path']) ?>"
      alt="<?= h($heroImg['alt_text']) ?>"
      loading="eager"
      decoding="async"
    />
  </div>

  <div class="hero-content">
    <?php if ($featuredModel): ?>
      <div class="hero-tag">New Model <?= (int)$featuredModel['model_year'] ?></div>
    <?php else: ?>
      <div class="hero-tag">New Model <?= $currentYear ?></div>
    <?php endif; ?>
    <h1 class="hero-title">
      <span>BEYOND</span>
      <em>LIMITS</em>
    </h1>
    <?php if ($company): ?>
      <p class="hero-sub"><?= h($company['tagline']) ?> — <?= h($company['headquarters']) ?></p>
    <?php endif; ?>
    <div class="hero-actions">
      <a href="velossa-models.php" class="btn-primary">Explore Models</a>
      <a href="velossa-profile.php" class="btn-ghost" onclick="goToProfile(event)">Go To My Profile</a>
    </div>
  </div>

  <div class="scroll-hint">
    <div class="scroll-line"></div>
    <span>Scroll</span>
  </div>

  <!-- ── Hero Car Color Selector ── -->
  <div class="hero-color-selector" id="heroColorSelector">
    <span class="color-swatch-label">Color</span>
    <!-- swatches injected by JS -->
  </div>
</section>

<!-- ══ MARQUEE ════════════════════════════════════════════════════ -->
<div class="marquee-strip">
  <div class="marquee-track">
    <?php
    // Marquee items repeated twice for seamless loop
    $marqueeItems = [
      h($company['tagline'] ?? 'Born From Speed'),
      h(($featuredModel['model_code'] ?? 'SR-900') . ' Hybrid'),
      'V12 Excellence',
      'Italian Craftsmanship',
    ];
    $repeated = array_merge($marqueeItems, $marqueeItems, $marqueeItems, $marqueeItems);
    foreach ($repeated as $item): ?>
      <span><?= $item ?></span>
    <?php endforeach; ?>
  </div>
</div>

<!-- ══ MODELS ═════════════════════════════════════════════════════ -->
<section id="models">
  <div class="section-header reveal">
    <div>
      <div class="section-eyebrow">Our Lineup</div>
      <h2 class="section-title">THE<br>COLLECTION</h2>
    </div>
    <a href="velossa-models.php" class="section-link">View All Models</a>
  </div>

  <div class="models-grid reveal">

    <?php foreach ($models as $i => $model):
      $isFeatured = ($i === 0); // First model by sort_order is the featured one
    ?>
    <div class="model-card<?= $isFeatured ? ' featured' : '' ?>">
      <div class="car-scene">
        <div class="car-img-wrap">
          <img
            src="<?= h($model['card_img']) ?>"
            alt="<?= h($model['card_alt']) ?>"
            loading="<?= $isFeatured ? 'eager' : 'lazy' ?>"
            decoding="async"
          />
        </div>
        <div class="car-floor"></div>
      </div>
      <div class="model-overlay"></div>
      <div class="model-info">
        <div class="model-type"><?= h($model['model_type_label']) ?></div>
        <div class="model-name">
          <?= h($model['model_code']) ?><br><?= h($model['subtitle']) ?>
        </div>
        <div class="model-specs">
          <div>
            <div class="model-spec-v"><?= (int)$model['power_hp'] ?>hp</div>
            <div class="model-spec-l">Power</div>
          </div>
          <div>
            <div class="model-spec-v"><?= h($model['accel_0_100_s']) ?>s</div>
            <div class="model-spec-l">0–100</div>
          </div>
          <?php if ($isFeatured): ?>
          <div>
            <div class="model-spec-v"><?= (int)$model['top_speed_kmh'] ?></div>
            <div class="model-spec-l">Top km/h</div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>

  </div>
</section>

<!-- ══ PERFORMANCE ════════════════════════════════════════════════ -->
<section id="performance">
  <div class="perf-bg-text">POWER</div>
  <div class="perf-grid">

    <!-- Gauge + Stats -->
    <div class="perf-visual">
      <div class="rpm-gauge reveal">
        <div class="gauge-ring"></div>
        <div class="gauge-ring"></div>
        <div class="gauge-ring"></div>
        <div class="gauge-center">
          <div class="gauge-rpm">
            <?php
              // Format max_rpm with comma: 8500 → "8,500"
              $rpm = $perfData['max_rpm'] ?? 8500;
              echo number_format((int)$rpm);
            ?>
          </div>
          <div class="gauge-label">Max RPM</div>
        </div>
        <svg class="gauge-arc" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
          <circle cx="100" cy="100" r="90" fill="none" stroke="rgba(201,168,76,0.08)" stroke-width="1"/>
          <path d="M 100 10 A 90 90 0 1 1 10 100" fill="none" stroke="url(#arcGrad)" stroke-width="2" stroke-linecap="round"/>
          <defs>
            <linearGradient id="arcGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#D42B2B"/>
              <stop offset="100%" stop-color="#C9A84C"/>
            </linearGradient>
          </defs>
          <g stroke="rgba(245,240,232,0.2)" stroke-width="1">
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(0 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(30 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(60 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(90 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(120 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(150 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(180 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(210 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(240 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(270 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(300 100 100)"/>
            <line x1="100" y1="14" x2="100" y2="24" transform="rotate(330 100 100)"/>
          </g>
          <line x1="100" y1="100" x2="100" y2="20" stroke="var(--gold)" stroke-width="2" stroke-linecap="round"
            transform="rotate(280 100 100)"
            style="transform-origin:center;transform-box:fill-box;animation:needleSpin 3s ease-out forwards;"/>
        </svg>
      </div>

      <!-- Stat Boxes from DB -->
      <div class="perf-stats">
        <div class="perf-stat-box reveal">
          <div class="psb-v">
            <?= number_format((float)($perfData['displacement_litres'] ?? 6.5), 1) ?><em>L</em>
          </div>
          <div class="psb-l">Engine Displacement</div>
        </div>
        <div class="perf-stat-box reveal">
          <div class="psb-v">
            <?= (int)($perfData['peak_torque_nm'] ?? 850) ?><em>Nm</em>
          </div>
          <div class="psb-l">Peak Torque</div>
        </div>
        <div class="perf-stat-box reveal">
          <div class="psb-v">
            <?= h($gearNum) ?><em>spd</em>
          </div>
          <div class="psb-l"><?= h($gearLabel) ?></div>
        </div>
        <div class="perf-stat-box reveal">
          <div class="psb-v"><?= h($perfData['drive_layout'] ?? 'AWD') ?></div>
          <div class="psb-l">Traction System</div>
        </div>
      </div>
    </div><!-- /perf-visual -->

    <!-- Content + Feature List -->
    <div class="perf-content reveal">
      <div class="section-eyebrow">Engineering</div>
      <h2 class="section-title">
        RAW<br>
        <em style="font-style:normal;color:var(--gold)">POWER</em><br>
        REFINED
      </h2>
      <p class="perf-desc">
        The SR-900's naturally aspirated V12, paired with a 48V mild-hybrid system,
        delivers an orchestra of mechanical symphonies and electrifying acceleration
        that defies physics.
      </p>
      <?php if ($features): ?>
      <ul class="feature-list">
        <?php foreach ($features as $feat): ?>
          <li class="feature-item"><span><?= h($feat['feature']) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>

  </div>
</section>

<!-- ══ HERITAGE ═══════════════════════════════════════════════════ -->
<section id="heritage">
  <div class="heritage-layout">

    <!-- Timeline from DB -->
    <div class="heritage-year-stack reveal">
      <div class="section-eyebrow" style="margin-bottom:48px;">Our Story</div>
      <?php foreach ($milestones as $milestone): ?>
      <div class="year-block">
        <div class="year-num"><?= (int)$milestone['year'] ?></div>
        <div class="year-content">
          <div class="year-title"><?= h($milestone['title']) ?></div>
          <div class="year-desc"><?= h($milestone['description']) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Heritage image -->
    <div class="heritage-visual reveal">
      <div class="heritage-img-frame">
        <div class="heritage-img-inner">
          <img
            src="<?= h($heritageImg['file_path']) ?>"
            alt="<?= h($heritageImg['alt_text']) ?>"
            loading="lazy"
            decoding="async"
          />
        </div>
      </div>
      <div class="heritage-badge">
        <div class="hb-year"><?= $yearsLegend ?></div>
        <div class="hb-text">Years of</div>
        <div class="hb-text">Legend</div>
      </div>
    </div>

  </div>
</section>

<!-- ══ CTA ════════════════════════════════════════════════════════ -->
<section id="cta">
  <div class="cta-tagline">Your Legend Awaits</div>
  <h2 class="cta-title reveal">
    OWN THE<br>
    <span>UNFORGETTABLE</span>
  </h2>
  <div class="cta-actions reveal">
    <a href="velossa-models.php" class="btn-primary">Buy Your <?= h($company['name'] ?? 'Velossa') ?></a>
    <a href="velossa-profile.php" class="btn-ghost" onclick="goToProfile(event)">Go To My Profile</a>
  </div>
</section>

<!-- ══ FOOTER ═════════════════════════════════════════════════════ -->
<footer>
  <div class="footer-top">

    <!-- Brand column from DB -->
    <div class="footer-brand">
      <span class="footer-logo"><?= h($company['name'] ?? 'VELOSSA') ?></span>
      <p><?= h($company['description'] ?? '') ?></p>
    </div>

    <!-- Link columns from DB -->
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
    <div class="footer-copy">
      &copy; <?= $currentYear ?> <?= h($company['legal_name'] ?? 'Velossa S.p.A.') ?> — All Rights Reserved
    </div>
    <div class="footer-social">
      <?php foreach ($socialLinks as $social): ?>
        <a href="<?= h($social['url']) ?>" class="social-link">
          <?= h($social['platform']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</footer>

<script>
  /* ── Custom cursor (fine pointer only) ── */
  const cursor = document.getElementById('cursor');
  const ring   = document.getElementById('cursorRing');

  if (window.matchMedia('(pointer: fine)').matches && cursor && ring) {
    let mx=0, my=0, rx=0, ry=0;
    document.addEventListener('mousemove', e => {
      mx = e.clientX; my = e.clientY;
      cursor.style.left = mx + 'px';
      cursor.style.top  = my + 'px';
    });
    (function animateRing() {
      rx += (mx - rx) * 0.12;
      ry += (my - ry) * 0.12;
      ring.style.left = rx + 'px';
      ring.style.top  = ry + 'px';
      requestAnimationFrame(animateRing);
    })();
    document.querySelectorAll('a, button, .model-card, .year-block, .perf-stat-box, .feature-item').forEach(el => {
      el.addEventListener('mouseenter', () => { cursor.classList.add('hover'); ring.classList.add('hover'); });
      el.addEventListener('mouseleave', () => { cursor.classList.remove('hover'); ring.classList.remove('hover'); });
    });
  }

  /* ── Navbar scroll ── */
  const navbar = document.getElementById('navbar');
  window.addEventListener('scroll', () => {
    navbar.classList.toggle('scrolled', window.scrollY > 60);
  }, { passive: true });

  /* ── Hamburger / mobile menu ── */
  const hamburger  = document.getElementById('hamburger');
  const mobileMenu = document.getElementById('mobileMenu');

  hamburger.addEventListener('click', () => {
    const open = mobileMenu.classList.toggle('open');
    hamburger.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
  });

  function closeMobileMenu() {
    mobileMenu.classList.remove('open');
    hamburger.classList.remove('open');
    document.body.style.overflow = '';
  }

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeMobileMenu();
  });

  /* ── Reveal on scroll ── */
  const reveals = document.querySelectorAll('.reveal');
  const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach((entry, i) => {
      if (entry.isIntersecting) {
        setTimeout(() => entry.target.classList.add('visible'), i * 80);
        revealObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.1 });
  reveals.forEach(el => revealObserver.observe(el));

  /* ── Needle animation ── */
  const style = document.createElement('style');
  style.textContent = `
    @keyframes needleSpin {
      from { transform: rotate(-150deg); }
      to   { transform: rotate(130deg); }
    }
  `;
  document.head.appendChild(style);
</script>
<!-- ══ AUTH OVERLAY ════════════════════════════════════════════════ -->
<div class="auth-overlay" id="authOverlay">

  <!-- LOGIN PANEL -->
  <div class="auth-modal" id="loginModal">
    <button class="auth-modal-close" onclick="closeAuthModal()" aria-label="Close">&times;</button>
    <div class="auth-modal-eyebrow">Welcome Back</div>
    <div class="auth-modal-title">SIGN IN</div>

    <div class="auth-error"  id="loginError"></div>
    <div class="auth-success" id="loginSuccess"></div>

    <div class="auth-field">
      <label>Email Address</label>
      <input type="email" id="loginEmail" placeholder="your@email.com" autocomplete="email">
    </div>
    <div class="auth-field">
      <label>Password</label>
      <input type="password" id="loginPassword" placeholder="••••••••" autocomplete="current-password">
    </div>

    <button class="auth-btn" id="loginBtn" onclick="doLogin()">Sign In</button>

    <div class="auth-divider"></div>
    <div class="auth-switch">
      No account yet? <a onclick="switchToRegister()">Create one here</a>
    </div>
  </div>

  <!-- REGISTER PANEL -->
  <div class="auth-modal" id="registerModal" style="display:none; max-width:520px;">
    <button class="auth-modal-close" onclick="closeAuthModal()" aria-label="Close">&times;</button>
    <div class="auth-modal-eyebrow">Join Velossa</div>
    <div class="auth-modal-title">CREATE ACCOUNT</div>

    <div class="auth-error"   id="registerError"></div>
    <div class="auth-success" id="registerSuccess"></div>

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

    <div class="auth-divider"></div>
    <div class="auth-switch">
      Already have an account? <a onclick="switchToLogin()">Sign in here</a>
    </div>
  </div>

</div><!-- /auth-overlay -->

<script>
  /* ── Customer session state passed from PHP ── */
  const IS_LOGGED_IN = <?= isset($_SESSION['customer_id']) ? 'true' : 'false' ?>;

  /* ── Go to profile: redirect if logged in, else show login modal ── */
  function goToProfile(e) {
    if (IS_LOGGED_IN) return; // let the normal href work
    e.preventDefault();
    openAuthModal('login');
  }

  /* ── Modal open / close ── */
  function openAuthModal(panel) {
    document.getElementById('authOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
    panel === 'register' ? switchToRegister() : switchToLogin();
  }

  function closeAuthModal() {
    document.getElementById('authOverlay').classList.remove('active');
    document.body.style.overflow = '';
    clearMessages();
  }

  function switchToLogin() {
    document.getElementById('loginModal').style.display    = '';
    document.getElementById('registerModal').style.display = 'none';
    clearMessages();
  }

  function switchToRegister() {
    document.getElementById('loginModal').style.display    = 'none';
    document.getElementById('registerModal').style.display = '';
    clearMessages();
  }

  /* Close overlay on backdrop click */
  document.getElementById('authOverlay').addEventListener('click', function(e) {
    if (e.target === this) closeAuthModal();
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeAuthModal();
  });

  /* ── Helpers ── */
  function clearMessages() {
    ['loginError','loginSuccess','registerError','registerSuccess'].forEach(id => {
      const el = document.getElementById(id);
      el.style.display = 'none';
      el.textContent   = '';
    });
  }

  function showMsg(id, msg, isError) {
    clearMessages();
    const el = document.getElementById(id);
    el.textContent   = msg;
    el.style.display = 'block';
  }

  /* ── LOGIN ── */
  function doLogin() {
    const email    = document.getElementById('loginEmail').value.trim();
    const password = document.getElementById('loginPassword').value;
    const btn      = document.getElementById('loginBtn');

    if (!email || !password) {
      showMsg('loginError', 'Please fill in all fields.', true); return;
    }

    btn.disabled    = true;
    btn.textContent = 'Signing In…';

    const fd = new FormData();
    fd.append('ajax_action', 'login');
    fd.append('email',    email);
    fd.append('password', password);

    fetch('index.php', { method: 'POST', body: fd })
      .then(r => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(data => {
        if (data.success) {
          showMsg('loginSuccess', data.message, false);
          setTimeout(() => window.location.href = 'velossa-profile.php', 900);
        } else {
          showMsg('loginError', data.message, true);
          btn.disabled    = false;
          btn.textContent = 'Sign In';
        }
      })
      .catch(err => {
        showMsg('loginError', 'Request failed (' + err.message + '). Check your server connection.', true);
        btn.disabled    = false;
        btn.textContent = 'Sign In';
      });
  }

  /* ── REGISTER ── */
  function doRegister() {
    const btn = document.getElementById('registerBtn');

    const fields = {
      first_name: document.getElementById('regFirstName').value.trim(),
      last_name:  document.getElementById('regLastName').value.trim(),
      email:      document.getElementById('regEmail').value.trim(),
      password:   document.getElementById('regPassword').value,
      phone:      document.getElementById('regPhone').value.trim(),
      country:    document.getElementById('regCountry').value.trim(),
      city:       document.getElementById('regCity').value.trim(),
      address:    document.getElementById('regAddress').value.trim(),
    };

    if (!fields.first_name || !fields.last_name || !fields.email || !fields.password) {
      showMsg('registerError', 'First name, last name, email, and password are required.', true); return;
    }
    if (fields.password.length < 8) {
      showMsg('registerError', 'Password must be at least 8 characters.', true); return;
    }

    btn.disabled    = true;
    btn.textContent = 'Creating Account…';

    const fd = new FormData();
    fd.append('ajax_action', 'register');
    Object.entries(fields).forEach(([k, v]) => fd.append(k, v));

    fetch('index.php', { method: 'POST', body: fd })
      .then(r => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(data => {
        if (data.success) {
          showMsg('registerSuccess', data.message, false);
          setTimeout(() => window.location.href = 'velossa-profile.php', 1000);
        } else {
          showMsg('registerError', data.message, true);
          btn.disabled    = false;
          btn.textContent = 'Create Account';
        }
      })
      .catch(err => {
        showMsg('registerError', 'Request failed (' + err.message + '). Check your server connection.', true);
        btn.disabled    = false;
        btn.textContent = 'Create Account';
      });
  }

  /* ══════════════════════════════════════
     HERO CAR ENTRANCE → FLOAT SEQUENCE
  ══════════════════════════════════════ */
  (function () {
    const heroCar = document.querySelector('.hero-car');
    if (!heroCar) return;

    // Small delay so page paint is complete before the car flies in
    setTimeout(function () {
      heroCar.style.animation = 'carEntrance 1.55s cubic-bezier(0.16, 1, 0.3, 1) forwards';

      heroCar.addEventListener('animationend', function onEntranceDone() {
        heroCar.removeEventListener('animationend', onEntranceDone);
        // Lock the resting position then hand off to the idle float loop
        heroCar.style.transform  = 'translateY(-50%) translateX(0px)';
        heroCar.style.opacity    = '1';
        heroCar.style.animation  = 'carFloat 6s ease-in-out infinite';
      });
    }, 200);
  })();


  document.getElementById('loginPassword').addEventListener('keydown', e => {
    if (e.key === 'Enter') doLogin();
  });
  document.getElementById('regAddress').addEventListener('keydown', e => {
    if (e.key === 'Enter') doRegister();
  });

  /* ══════════════════════════════════════
     CAR COLOR SELECTOR
  ══════════════════════════════════════ */
  const CAR_COLORS = [
    { name: 'Giallo',   hex: '#f5c800', filter: 'hue-rotate(0deg) saturate(1.05) brightness(1)' },
    { name: 'Arancio',  hex: '#e85d00', filter: 'hue-rotate(-26deg) saturate(1.3) brightness(0.95)' },
    { name: 'Rosso',    hex: '#c8001e', filter: 'hue-rotate(-54deg) saturate(1.4) brightness(0.85)' },
    { name: 'Rosa',     hex: '#d4006e', filter: 'hue-rotate(-85deg) saturate(1.2) brightness(0.9)' },
    { name: 'Viola',    hex: '#7a00c8', filter: 'hue-rotate(-130deg) saturate(1.1) brightness(0.85)' },
    { name: 'Blu',      hex: '#0033cc', filter: 'hue-rotate(162deg) saturate(1.3) brightness(0.85)' },
    { name: 'Ciano',    hex: '#00c8e5', filter: 'hue-rotate(128deg) saturate(1.2) brightness(0.95)' },
    { name: 'Verde',    hex: '#00b830', filter: 'hue-rotate(85deg) saturate(1.3) brightness(0.9)' },
    { name: 'Bianco',   hex: '#e8e8e8', filter: 'grayscale(1) brightness(2.8) saturate(0)' },
    { name: 'Argento',  hex: '#909090', filter: 'grayscale(1) brightness(1.4) saturate(0)' },
    { name: 'Nero',     hex: '#1a1a1a', filter: 'grayscale(1) brightness(0.25) saturate(0)' },
  ];

  function buildFilter(colorFilter, hovered) {
    const shadow = hovered
      ? 'drop-shadow(0 20px 60px rgba(0,0,0,0.9)) drop-shadow(0 0 50px rgba(212,43,43,0.35))'
      : 'drop-shadow(0 20px 40px rgba(0,0,0,0.8)) drop-shadow(0 0 30px rgba(212,43,43,0.2))';
    return colorFilter ? colorFilter + ' ' + shadow : shadow;
  }

  function applyColor(img, colorFilter) {
    img.style.filter = buildFilter(colorFilter, false);
    img.dataset.colorFilter = colorFilter || '';
  }

  /** Build configurator-style ring+dot+name swatches into container */
  function buildSwatches(container, onSelect, firstActive) {
    CAR_COLORS.forEach((color, i) => {
      const sw = document.createElement('div');
      sw.className = 'cs-swatch' + (i === firstActive ? ' active' : '');
      sw.innerHTML = `
        <div class="cs-ring">
          <div class="cs-dot" style="background:${color.hex};"></div>
        </div>
        <span class="cs-name">${color.name}</span>
      `;
      sw.addEventListener('click', (e) => {
        e.stopPropagation();
        container.querySelectorAll('.cs-swatch').forEach(s => s.classList.remove('active'));
        sw.classList.add('active');
        onSelect(color);
      });
      container.appendChild(sw);
    });
  }

  /* ── Model cards ── */
  document.querySelectorAll('.model-card').forEach(card => {
    const img = card.querySelector('.car-img-wrap img');
    if (!img) return;

    const selector = document.createElement('div');
    selector.className = 'color-selector';
    selector.innerHTML = '<span class="color-selector-heading">Paint</span>';

    // Default first color applied to image on load
    applyColor(img, CAR_COLORS[0].filter);

    buildSwatches(selector, (color) => applyColor(img, color.filter), 0);
    card.appendChild(selector);

    card.addEventListener('mouseenter', () => {
      const f = img.dataset.colorFilter || '';
      img.style.filter = buildFilter(f, true);
    });
    card.addEventListener('mouseleave', () => {
      const f = img.dataset.colorFilter || '';
      img.style.filter = buildFilter(f, false);
    });
  });

  /* ── Hero car ── */
  (function () {
    const heroSelector = document.getElementById('heroColorSelector');
    const heroImg      = document.querySelector('.hero-car img');
    if (!heroSelector || !heroImg) return;

    const swatchesRow = document.createElement('div');
    swatchesRow.className = 'swatches-row';
    heroSelector.appendChild(swatchesRow);

    buildSwatches(swatchesRow, (color) => {
      const baseShadow = 'drop-shadow(0 30px 80px rgba(212,43,43,0.35)) drop-shadow(0 0 60px rgba(212,43,43,0.18))';
      heroImg.style.filter = color.filter ? color.filter + ' ' + baseShadow : baseShadow;
    }, -1); // -1 = none active by default (hero keeps its original look)
  })();

</script>
</body>
</html>