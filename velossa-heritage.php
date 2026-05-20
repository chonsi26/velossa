<?php
// ============================================================
// VELOSSA — Heritage Page  |  velossa-heritage.php
// Powered by velossa_db (MySQL)
// ============================================================

// ── Database Configuration ─────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'velossa_db');
define('DB_USER',    'root');          // ← change as needed
define('DB_PASS',    '');              // ← change as needed
define('DB_CHARSET', 'utf8mb4');

// ── PDO Connection ─────────────────────────────────────────
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // In production: log $e->getMessage() — never expose it
    http_response_code(500);
    die('<p style="font-family:sans-serif;color:#c00;">Database connection failed. Check your DB credentials in velossa-heritage.php.</p>');
}

// ── Helper: safe HTML output ────────────────────────────────
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ── Fetch: Company ──────────────────────────────────────────
$company = $pdo->query("SELECT * FROM company LIMIT 1")->fetch();

// ── Fetch: Navigation Links ─────────────────────────────────
$nav_links = $pdo->query("SELECT * FROM nav_links ORDER BY sort_order")->fetchAll();

// ── Fetch: Social Links ─────────────────────────────────────
$social_links = $pdo->query("SELECT * FROM social_links ORDER BY sort_order")->fetchAll();

// ── Fetch: Heritage Milestones (with linked image) ──────────
$milestones = $pdo->query("
    SELECT hm.*, i.file_path AS image_path, i.alt_text AS image_alt
    FROM   heritage_milestones hm
    LEFT JOIN images i ON i.id = hm.image_id
    ORDER BY hm.sort_order
")->fetchAll();

// ── Fetch: Milestone Stats (grouped by milestone_id) ────────
$all_stats = $pdo->query("
    SELECT * FROM heritage_milestone_stats
    ORDER BY milestone_id, sort_order
")->fetchAll();
$milestone_stats = [];
foreach ($all_stats as $s) {
    $milestone_stats[(int)$s['milestone_id']][] = $s;
}

// ── Fetch: Heritage Racing Victories ────────────────────────
$victories = $pdo->query("
    SELECT * FROM heritage_victories ORDER BY sort_order
")->fetchAll();

// ── Fetch: Footer Columns + Links ───────────────────────────
$footer_cols = $pdo->query("SELECT * FROM footer_columns ORDER BY sort_order")->fetchAll();
$footer_raw  = $pdo->query("SELECT * FROM footer_links ORDER BY column_id, sort_order")->fetchAll();
$footer_links = [];
foreach ($footer_raw as $fl) {
    $footer_links[(int)$fl['column_id']][] = $fl;
}

// ── Numbers Section ──────────────────────────────────────────
$founded_year   = (int)$company['founded_year'];
$heritage_years = (int)date('Y') - $founded_year;
$victory_count  = (int)$pdo->query("SELECT COUNT(*) FROM heritage_victories")->fetchColumn();
// Cars built & family generations are not stored in DB — kept as brand constants
define('CARS_HAND_BUILT',    892);
define('FAMILY_GENERATIONS', 3);

// ── Current page (for active nav link) ──────────────────────
$current_file = basename($_SERVER['PHP_SELF']); // velossa-heritage.php
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA — Heritage</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow+Condensed:wght@300;400;600;700&family=Barlow:wght@300;400;500&display=swap" rel="stylesheet">
<style>
  :root {
    --gold: #C9A84C;
    --gold-light: #E8C96D;
    --gold-dim: rgba(201,168,76,0.15);
    --red: #D42B2B;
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
    -webkit-tap-highlight-color: transparent;
    overscroll-behavior-x: none;
  }

  /* ── CURSOR ── */
  .cursor, .cursor-ring { display: none; }
  @media (pointer: fine) {
    .cursor {
      display: block; width: 12px; height: 12px;
      background: var(--gold); border-radius: 50%;
      position: fixed; top:0; left:0;
      pointer-events: none; z-index: 99999;
      transform: translate(-50%,-50%);
      transition: width .3s, height .3s; mix-blend-mode: difference;
    }
    .cursor-ring {
      display: block; width: 36px; height: 36px;
      border: 1px solid var(--gold); border-radius: 50%;
      position: fixed; top:0; left:0;
      pointer-events: none; z-index: 99998;
      transform: translate(-50%,-50%);
      transition: width .3s, height .3s, opacity .3s; opacity: .6;
    }
    body { cursor: none; }
    .cursor.hover { width: 20px; height: 20px; }
    .cursor-ring.hover { width: 60px; height: 60px; opacity: .3; }
  }

  /* ── NAV ── */
  nav {
    position: fixed; top:0; left:0; right:0; z-index: 1000;
    display: flex; align-items: center; justify-content: space-between;
    padding: 0 60px; height: 80px;
    background: linear-gradient(to bottom, rgba(0,0,0,.85) 0%, transparent 100%);
    transition: background .4s, backdrop-filter .4s;
  }
  nav.scrolled {
    background: rgba(8,8,8,.95);
    backdrop-filter: blur(20px);
    border-bottom: 1px solid rgba(201,168,76,.15);
  }
  .nav-logo {
    font-family: 'Bebas Neue', sans-serif; font-size: 32px; letter-spacing: 8px;
    color: var(--white); text-decoration: none;
    display: flex; align-items: center; gap: 12px; z-index: 10;
  }
  .logo-emblem {
    width: 32px; height: 32px; border: 2px solid var(--gold);
    transform: rotate(45deg);
    display: flex; align-items: center; justify-content: center;
    position: relative; flex-shrink: 0;
  }
  .logo-emblem::after {
    content: 'V'; font-family: 'Bebas Neue'; font-size: 16px;
    color: var(--gold); transform: rotate(-45deg); position: absolute;
  }
  .nav-links { display: flex; gap: 40px; list-style: none; }
  .nav-links a {
    font-family: 'Barlow Condensed', sans-serif; font-size: 13px;
    letter-spacing: 3px; text-transform: uppercase;
    color: rgba(245,240,232,.7); text-decoration: none; transition: color .3s;
    position: relative;
  }
  .nav-links a::after {
    content:''; position: absolute; bottom:-4px; left:0; right:0; height:1px;
    background: var(--gold); transform: scaleX(0); transition: transform .3s;
  }
  .nav-links a:hover { color: var(--white); }
  .nav-links a:hover::after { transform: scaleX(1); }
  .nav-links a.active { color: var(--gold); }
  .nav-links a.active::after { transform: scaleX(1); }
  .nav-cta {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 3px; text-transform: uppercase;
    color: var(--dark); background: var(--gold); padding: 10px 28px;
    text-decoration: none;
    clip-path: polygon(10px 0%, 100% 0%, calc(100% - 10px) 100%, 0% 100%);
    transition: background .3s;
  }
  .nav-cta:hover { background: var(--gold-light); }
  .nav-hamburger {
    display: none; flex-direction: column; gap: 5px;
    background: none; border: none; cursor: pointer; padding: 6px; z-index: 1010;
    min-width: 44px; min-height: 44px; align-items: center; justify-content: center;
  }
  .nav-hamburger span {
    display: block; width: 26px; height: 2px;
    background: var(--white); transition: transform .3s, opacity .3s, background .3s;
  }
  .nav-hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); background: var(--gold); }
  .nav-hamburger.open span:nth-child(2) { opacity: 0; }
  .nav-hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); background: var(--gold); }
  .mobile-menu {
    display: none; position: fixed; inset:0;
    background: rgba(8,8,8,.97); backdrop-filter: blur(24px);
    z-index: 999; flex-direction: column; align-items: center; justify-content: center;
    gap: 8px; opacity: 0; pointer-events: none; transition: opacity .35s;
  }
  .mobile-menu.open { opacity: 1; pointer-events: all; }
  .mobile-menu a {
    font-family: 'Bebas Neue', sans-serif; font-size: 42px; letter-spacing: 6px;
    color: rgba(245,240,232,.6); text-decoration: none; transition: color .25s;
    padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,.06);
    width: 80%; text-align: center;
    min-height: 56px; display: flex; align-items: center; justify-content: center;
  }
  .mobile-menu a:hover { color: var(--gold); }
  .mobile-menu .mobile-cta {
    margin-top: 24px; background: var(--gold); color: var(--dark);
    font-size: 14px; letter-spacing: 4px; padding: 14px 40px;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    border-bottom: none; width: auto;
    font-family: 'Barlow Condensed', sans-serif; text-transform: uppercase;
    min-height: 52px;
  }

  /* ══ HERO ══ */
  #hero-heritage {
    height: 100vh; min-height: 640px;
    position: relative; display: flex; align-items: center; justify-content: center;
    overflow: hidden; text-align: center;
  }
  .hero-bg-film {
    position: absolute; inset: 0;
    background:
      radial-gradient(ellipse 100% 60% at 50% 40%, rgba(212,43,43,.06) 0%, transparent 60%),
      linear-gradient(180deg, #050505 0%, #0c0806 50%, #080808 100%);
  }
  .hero-grain {
    position: absolute; inset:0;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='300' height='300'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='300' height='300' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");
    opacity: .5; pointer-events: none;
  }
  .hero-grid-h {
    position: absolute; inset:0; opacity:.03;
    background-image:
      linear-gradient(rgba(245,240,232,1) 1px, transparent 1px),
      linear-gradient(90deg, rgba(245,240,232,1) 1px, transparent 1px);
    background-size: 80px 80px;
    transform: perspective(800px) rotateX(60deg) translateY(30%);
    transform-origin: bottom;
  }
  .hero-ghost-year {
    position: absolute;
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(180px, 35vw, 520px);
    color: transparent;
    -webkit-text-stroke: 1px rgba(201,168,76,.04);
    letter-spacing: -10px;
    top: 50%; left: 50%; transform: translate(-50%, -50%);
    pointer-events: none; white-space: nowrap; user-select: none;
    animation: driftIn 2s 0s cubic-bezier(.16,1,.3,1) both;
  }
  @keyframes driftIn {
    from { opacity:0; transform: translate(-50%,-46%) scale(.95); }
    to   { opacity:1; transform: translate(-50%,-50%) scale(1); }
  }
  .hero-content-h {
    position: relative; z-index:10;
    display: flex; flex-direction: column; align-items: center;
    padding: 0 20px;
  }
  .hero-eyebrow {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 8px; text-transform: uppercase; color: var(--gold);
    display: flex; align-items: center; gap: 16px; margin-bottom: 28px;
    animation: fadeUp .9s .3s both;
  }
  .hero-eyebrow::before, .hero-eyebrow::after {
    content:''; height:1px; width: 50px; background: var(--gold);
  }
  .hero-title-h {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(80px, 16vw, 200px);
    line-height: .85; letter-spacing: -3px;
    animation: fadeUp .9s .5s both;
  }
  .hero-title-h em { font-style:normal; color: var(--gold); }
  .hero-title-h span {
    color: transparent; -webkit-text-stroke: 1px rgba(245,240,232,.25); display: block;
  }
  .hero-sub-h {
    font-size: 15px; font-weight: 300; letter-spacing: 1px;
    color: rgba(245,240,232,.45); margin-top: 24px; max-width: 440px;
    line-height: 1.8; animation: fadeUp .9s .7s both;
  }
  .hero-scroll-cue {
    position: absolute; bottom: 48px; left: 50%; transform: translateX(-50%);
    display: flex; flex-direction: column; align-items: center; gap: 10px;
    animation: fadeUp 1s 1.2s both;
  }
  .hero-scroll-cue span {
    font-family: 'Barlow Condensed', sans-serif; font-size: 10px;
    letter-spacing: 5px; text-transform: uppercase; color: var(--gray);
  }
  .scroll-pip {
    width: 1px; height: 56px;
    background: linear-gradient(to bottom, transparent, var(--gold));
    animation: scrollLine 2s ease-in-out infinite;
  }
  @keyframes scrollLine {
    0%  { transform: scaleY(0); transform-origin: top; }
    50% { transform: scaleY(1); transform-origin: top; }
    51% { transform: scaleY(1); transform-origin: bottom; }
    100%{ transform: scaleY(0); transform-origin: bottom; }
  }
  @keyframes fadeUp {
    from { opacity:0; transform: translateY(40px); }
    to   { opacity:1; transform: translateY(0); }
  }

  /* ══ MARQUEE ══ */
  .marquee-strip { background: var(--gold); padding: 14px 0; overflow: hidden; }
  .marquee-track {
    display: flex; width: max-content;
    animation: marquee 40s linear infinite;
  }
  .marquee-track span {
    font-family: 'Bebas Neue', sans-serif; font-size: 14px; letter-spacing: 6px;
    color: var(--dark); padding: 0 40px; white-space: nowrap;
    display: flex; align-items: center; gap: 40px;
  }
  .marquee-track span::after { content: '◆'; font-size: 8px; }
  @keyframes marquee {
    from { transform: translateX(0); }
    to   { transform: translateX(-50%); }
  }

  /* ══ FOUNDER INTRO ══ */
  #founder {
    padding: 140px 8vw;
    display: grid; grid-template-columns: 1fr 1.2fr; gap: 100px; align-items: center;
    position: relative; overflow: hidden;
  }
  .founder-number {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(140px, 24vw, 320px);
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,.07);
    line-height: 1; position: absolute; right: 0; top: 50%;
    transform: translateY(-50%); pointer-events: none;
    letter-spacing: -6px; user-select: none;
  }
  .founder-img-wrap {
    position: relative; aspect-ratio: 3/4;
    background: var(--dark-2); overflow: hidden;
  }
  .founder-img-wrap::before {
    content:''; position: absolute; inset:-1px;
    border: 1px solid rgba(201,168,76,.2); z-index:2; pointer-events:none;
  }
  .founder-img-wrap::after {
    content:''; position: absolute; top:16px; left:16px; right:-16px; bottom:-16px;
    border: 1px solid rgba(201,168,76,.07); z-index:-1;
  }
  .founder-img-inner {
    width:100%; height:100%;
    background: radial-gradient(ellipse at 50% 30%, rgba(212,43,43,.06) 0%, transparent 60%),
                linear-gradient(180deg, #1c1208 0%, #0d0808 100%);
    display: flex; align-items: flex-end; justify-content: center;
    position: relative; overflow: hidden;
  }
  .founder-img-inner img {
    width: 80%; height: auto; object-fit: contain;
    mix-blend-mode: lighten;
    filter: sepia(.25) drop-shadow(0 30px 60px rgba(0,0,0,.9));
    position: absolute; bottom: 0;
  }
  .img-corner-tag {
    position: absolute; bottom: 20px; left: 20px; z-index: 10;
    background: rgba(8,8,8,.85); backdrop-filter: blur(8px);
    border: 1px solid rgba(201,168,76,.25); padding: 12px 18px;
  }
  .ict-year { font-family: 'Bebas Neue', sans-serif; font-size: 28px; color: var(--gold); line-height:1; }
  .ict-label { font-family: 'Barlow Condensed', sans-serif; font-size: 9px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--gray); margin-top: 2px; }

  .founder-text { position: relative; z-index:1; }
  .section-eyebrow {
    font-family: 'Barlow Condensed', sans-serif; font-size: 11px;
    letter-spacing: 5px; text-transform: uppercase; color: var(--gold); margin-bottom: 20px;
  }
  .section-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(40px, 7vw, 88px); line-height: .9; letter-spacing: -1px;
    margin-bottom: 36px;
  }
  .body-text {
    font-size: 15px; font-weight: 300; color: rgba(245,240,232,.55);
    line-height: 1.85; margin-bottom: 20px;
  }
  .quote-block {
    border-left: 2px solid var(--gold); padding-left: 28px; margin: 40px 0;
  }
  .quote-text {
    font-family: 'Barlow Condensed', sans-serif; font-size: 22px; font-weight: 300;
    color: var(--white); letter-spacing: 1px; line-height: 1.5; font-style: italic;
    margin-bottom: 12px;
  }
  .quote-attr {
    font-family: 'Barlow Condensed', sans-serif; font-size: 11px;
    letter-spacing: 3px; text-transform: uppercase; color: var(--gold);
  }

  /* ══ TIMELINE ══ */
  #timeline { padding: 100px 0; position: relative; background: var(--dark); }
  .timeline-heading { text-align: center; padding: 0 8vw 80px; }
  .timeline-heading .section-title { font-size: clamp(48px, 9vw, 120px); margin-bottom: 0; }
  .timeline-spine {
    position: absolute; left: 50%; top: 200px; bottom: 0;
    width: 1px; background: linear-gradient(to bottom, transparent, rgba(201,168,76,.15) 8%, rgba(201,168,76,.15) 92%, transparent);
    transform: translateX(-50%);
  }
  .spine-glow {
    position: absolute; top: 0; left: 50%; width: 1px;
    background: var(--gold); transform-origin: top;
    transform: scaleY(0) translateX(-50%); transition: none;
  }
  .timeline-era {
    display: grid; grid-template-columns: 1fr 80px 1fr;
    align-items: start; padding: 0 8vw; margin-bottom: 0;
    position: relative;
  }
  .era-content { padding: 60px 40px 60px 0; }
  .era-content.right { padding: 60px 0 60px 40px; grid-column: 3; }
  .era-content.left { grid-column: 1; text-align: right; }
  .era-node-col {
    grid-column: 2; display: flex; flex-direction: column; align-items: center;
    padding-top: 72px; position: relative;
  }
  .era-node {
    width: 18px; height: 18px;
    background: var(--dark); border: 2px solid var(--gold);
    transform: rotate(45deg); flex-shrink: 0;
    position: relative; z-index:1;
    transition: background .4s, box-shadow .4s;
  }
  .era-node.lit {
    background: var(--gold);
    box-shadow: 0 0 24px rgba(201,168,76,.6), 0 0 60px rgba(201,168,76,.2);
  }
  .era-year-badge {
    font-family: 'Bebas Neue', sans-serif; font-size: 13px; letter-spacing: 3px;
    color: var(--gold); margin-top: 10px; white-space: nowrap;
  }
  .era-spacer { grid-column: 1; }
  .era-spacer.right { grid-column: 3; }
  .era-title {
    font-family: 'Bebas Neue', sans-serif; font-size: clamp(28px, 4vw, 52px);
    line-height: .9; letter-spacing: .5px; margin-bottom: 16px;
  }
  .era-date-tag {
    font-family: 'Barlow Condensed', sans-serif; font-size: 11px;
    letter-spacing: 4px; text-transform: uppercase; color: var(--gold); margin-bottom: 12px;
  }
  .era-body {
    font-size: 14px; font-weight: 300; color: rgba(245,240,232,.5); line-height: 1.8;
    max-width: 360px;
  }
  .era-content.left .era-body { margin-left: auto; }
  .era-stat-row { display: flex; gap: 28px; margin-top: 24px; }
  .era-content.left .era-stat-row { justify-content: flex-end; }
  .era-stat-v { font-family: 'Bebas Neue', sans-serif; font-size: 36px; color: var(--white); line-height:1; }
  .era-stat-v em { font-style:normal; font-size: 18px; color: var(--gold); }
  .era-stat-l {
    font-family: 'Barlow Condensed', sans-serif; font-size: 9px;
    letter-spacing: 2px; text-transform: uppercase; color: var(--gray); margin-top: 4px;
  }
  .era-img {
    margin-top: 28px; position: relative; overflow: hidden;
    background: var(--dark-3); aspect-ratio: 16/9;
  }
  .era-img img {
    width:100%; height:100%; object-fit:cover;
    mix-blend-mode: lighten; opacity:.75;
    filter: sepia(.2) drop-shadow(0 10px 30px rgba(0,0,0,.8));
    transition: opacity .4s, transform .6s;
  }
  .timeline-era:hover .era-img img { opacity:.9; transform: scale(1.03); }
  .era-img::after {
    content:''; position: absolute; inset:0;
    background: linear-gradient(135deg, transparent 60%, rgba(8,8,8,.7));
    pointer-events:none;
  }
  /* Full-width milestone */
  .timeline-era.full-width {
    grid-template-columns: 1fr; padding: 80px 8vw;
    background: var(--dark-2);
    border-top: 1px solid rgba(201,168,76,.06);
    border-bottom: 1px solid rgba(201,168,76,.06);
  }
  .era-full-inner {
    display: grid; grid-template-columns: 1fr 1fr; gap: 80px; align-items: center;
  }
  .era-full-img {
    aspect-ratio: 16/10; background: var(--dark-3); overflow:hidden; position:relative;
  }
  .era-full-img img {
    width:100%; height:100%; object-fit:cover;
    mix-blend-mode: lighten; opacity:.8;
    filter: drop-shadow(0 20px 50px rgba(0,0,0,.8));
    transition: transform .8s cubic-bezier(.25,.46,.45,.94);
  }
  .timeline-era.full-width:hover .era-full-img img { transform: scale(1.04); }
  .era-full-img::after {
    content:''; position:absolute; inset:0;
    background: linear-gradient(to right, transparent 50%, rgba(8,8,8,.6));
    pointer-events:none;
  }
  .era-full-img .era-full-label {
    position: absolute; top: 20px; left: 20px;
    font-family: 'Bebas Neue', sans-serif; font-size: 100px;
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,.12);
    line-height:1; pointer-events: none; user-select: none;
  }
  .era-full-content .era-title { font-size: clamp(40px, 5.5vw, 72px); }
  .era-full-content .era-body { max-width: 100%; }
  .era-full-content .era-stat-row { gap: 40px; }

  /* ══ RACING LEGACY ══ */
  #racing { padding: 140px 8vw; position:relative; overflow:hidden; }
  .racing-bg-text {
    position: absolute; bottom: -6vw; left:-2vw;
    font-family: 'Bebas Neue', sans-serif; font-size: 28vw;
    color: transparent; -webkit-text-stroke: 1px rgba(212,43,43,.04);
    line-height:1; pointer-events:none; user-select:none; letter-spacing:-5px;
  }
  .racing-header {
    display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 80px;
  }
  .victories-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 2px; }
  .victory-card {
    background: var(--dark-2); padding: 40px 36px; position:relative; overflow:hidden;
    border: 1px solid rgba(255,255,255,.04); transition: border-color .3s; cursor: default;
  }
  .victory-card:hover { border-color: rgba(201,168,76,.18); }
  .victory-card::before {
    content:''; position:absolute; top:0; left:0; right:0; height:2px;
    background: var(--gold); transform: scaleX(0); transform-origin:left;
    transition: transform .5s;
  }
  .victory-card:hover::before { transform: scaleX(1); }
  .vc-year { font-family: 'Bebas Neue', sans-serif; font-size: 14px; letter-spacing: 4px;
    color: var(--gold); margin-bottom: 8px; }
  .vc-race { font-family: 'Bebas Neue', sans-serif; font-size: clamp(22px, 3vw, 36px);
    line-height:.95; margin-bottom: 12px; }
  .vc-desc { font-size: 13px; font-weight: 300; color: rgba(245,240,232,.45); line-height:1.7; }
  .vc-ghost {
    position: absolute; bottom: -10px; right:-10px;
    font-family: 'Bebas Neue', sans-serif; font-size: 80px;
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,.06);
    pointer-events:none; user-select:none;
  }
  .vc-trophy {
    font-size: 11px; color: var(--gold); letter-spacing: 2px;
    font-family: 'Barlow Condensed', sans-serif; text-transform: uppercase;
    margin-top: 16px; display: flex; align-items: center; gap: 8px;
  }
  .vc-trophy::before { content:'▲'; font-size: 7px; color: var(--gold); }

  /* ══ NUMBERS ══ */
  #numbers {
    padding: 100px 8vw;
    background: radial-gradient(ellipse 80% 60% at 50% 50%, rgba(212,43,43,.06) 0%, transparent 70%), var(--dark-2);
    border-top: 1px solid rgba(201,168,76,.07);
    border-bottom: 1px solid rgba(201,168,76,.07);
    position:relative; overflow:hidden;
  }
  .numbers-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 2px; }
  .num-block {
    padding: 48px 36px; background: rgba(8,8,8,.4); text-align:center;
    position:relative; overflow:hidden; transition: background .3s;
  }
  .num-block:hover { background: rgba(8,8,8,.7); }
  .num-block::after {
    content:''; position:absolute; bottom:0; left:20%; right:20%; height:1px;
    background: var(--gold); transform: scaleX(0); transition: transform .5s;
  }
  .num-block:hover::after { transform: scaleX(1); }
  .nb-value { font-family: 'Bebas Neue', sans-serif; font-size: clamp(52px, 7vw, 88px);
    line-height:1; color: var(--white); }
  .nb-value em { font-style:normal; font-size: .55em; color: var(--gold); }
  .nb-label { font-family: 'Barlow Condensed', sans-serif; font-size: 11px;
    letter-spacing: 4px; text-transform: uppercase; color: var(--gray); margin-top: 8px; }

  /* ══ ATELIER ══ */
  #atelier { padding: 140px 8vw; position:relative; }
  .atelier-layout { display: grid; grid-template-columns: 1.1fr 1fr; gap: 100px; align-items:center; }
  .atelier-img-stack { position:relative; }
  .atelier-main-img {
    width:100%; aspect-ratio: 4/5; background: var(--dark-2); overflow:hidden; position:relative;
  }
  .atelier-main-img img {
    width:100%; height:100%; object-fit:cover; mix-blend-mode:lighten;
    filter: sepia(.1) drop-shadow(0 20px 50px rgba(0,0,0,.9));
    transition: transform .8s cubic-bezier(.25,.46,.45,.94);
  }
  #atelier:hover .atelier-main-img img { transform: scale(1.03); }
  .atelier-main-img::before {
    content:''; position:absolute; inset:-1px;
    border: 1px solid rgba(201,168,76,.2); z-index:2; pointer-events:none;
  }
  .atelier-float-card {
    position: absolute; bottom:-30px; right:-30px; z-index:10;
    background: var(--gold); padding: 24px 28px;
    clip-path: polygon(10px 0%, 100% 0%, calc(100% - 10px) 100%, 0% 100%);
    min-width: 180px;
  }
  .afc-v { font-family: 'Bebas Neue', sans-serif; font-size: 40px; color: var(--dark); line-height:1; }
  .afc-l { font-family: 'Barlow Condensed', sans-serif; font-size: 10px;
    letter-spacing: 3px; text-transform: uppercase; color: rgba(8,8,8,.7); }
  .atelier-text { position:relative; z-index:1; }
  .atelier-process { list-style:none; margin-top: 40px; }
  .ap-item {
    display: flex; gap: 24px; align-items: flex-start;
    padding: 24px 0; border-bottom: 1px solid rgba(255,255,255,.06);
    transition: padding-left .3s; cursor:default;
  }
  .ap-item:hover { padding-left: 8px; }
  .ap-num { font-family: 'Bebas Neue', sans-serif; font-size: 36px;
    color: var(--gold); opacity:.35; line-height:1; width:42px; flex-shrink:0;
    transition: opacity .3s; }
  .ap-item:hover .ap-num { opacity: 1; }
  .ap-title { font-family: 'Barlow Condensed', sans-serif; font-size: 17px;
    font-weight: 600; letter-spacing: 2px; text-transform: uppercase;
    color: var(--white); margin-bottom: 6px; }
  .ap-desc { font-size: 13px; font-weight: 300; color: rgba(245,240,232,.45); line-height:1.7; }

  /* ══ CTA ══ */
  #cta-h {
    padding: 120px 8vw;
    background: radial-gradient(ellipse at 50% 0%, rgba(212,43,43,.1) 0%, transparent 60%), var(--dark);
    text-align:center; position:relative; overflow:hidden;
  }
  .cta-tagline-h { font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 6px; text-transform: uppercase; color: var(--gold); margin-bottom: 24px; }
  .cta-title-h { font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(48px, 10vw, 130px); line-height: .88;
    letter-spacing: -2px; margin-bottom: 48px; }
  .cta-title-h span { color: transparent; -webkit-text-stroke: 1px rgba(245,240,232,.2); display:block; }
  .cta-actions-h { display:flex; gap:20px; justify-content:center; flex-wrap:wrap; }
  .btn-primary {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 4px; text-transform: uppercase; color: var(--dark);
    background: var(--gold); padding: 16px 40px; text-decoration:none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: background .3s, transform .2s; display:inline-block;
  }
  .btn-primary:hover { background: var(--gold-light); transform: translateY(-2px); }
  .btn-ghost {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 4px; text-transform: uppercase; color: var(--white);
    background: transparent; border: 1px solid rgba(245,240,232,.25);
    padding: 15px 40px; text-decoration:none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: border-color .3s, color .3s, transform .2s; display:inline-block;
  }
  .btn-ghost:hover { border-color: var(--gold); color: var(--gold); transform: translateY(-2px); }

  /* ══ FOOTER ══ */
  footer {
    background: var(--dark-2); border-top: 1px solid rgba(201,168,76,.12);
    padding: 60px 8vw 40px;
  }
  .footer-top {
    display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 60px;
    padding-bottom: 60px; border-bottom: 1px solid rgba(255,255,255,.05);
  }
  .footer-logo { font-family: 'Bebas Neue', sans-serif; font-size: 28px; letter-spacing: 8px;
    color: var(--white); display:block; margin-bottom:16px; }
  .footer-brand p { font-size:13px; font-weight:300; color:var(--gray); line-height:1.7; max-width:260px; }
  .footer-col h4 { font-family: 'Barlow Condensed', sans-serif; font-size:11px; letter-spacing:4px;
    text-transform:uppercase; color:var(--gold); margin-bottom:24px; }
  .footer-col ul { list-style:none; }
  .footer-col ul li { margin-bottom:12px; }
  .footer-col ul a { font-size:13px; font-weight:300; color:var(--gray); text-decoration:none; transition:color .3s; }
  .footer-col ul a:hover { color: var(--white); }
  .footer-bottom { display:flex; justify-content:space-between; align-items:center; padding-top:32px; }
  .footer-copy { font-family: 'Barlow Condensed', sans-serif; font-size:11px; letter-spacing:2px;
    color: rgba(136,136,136,.5); text-transform:uppercase; }
  .footer-social { display:flex; gap:24px; }
  .social-link { font-family: 'Barlow Condensed', sans-serif; font-size:11px; letter-spacing:3px;
    text-transform:uppercase; color:var(--gray); text-decoration:none; transition:color .3s; }
  .social-link:hover { color: var(--gold); }

  /* ══ REVEAL ══ */
  .reveal       { opacity:0; transform: translateY(50px);  transition: opacity .8s ease, transform .8s ease; }
  .reveal-left  { opacity:0; transform: translateX(-50px); transition: opacity .8s ease, transform .8s ease; }
  .reveal-right { opacity:0; transform: translateX(50px);  transition: opacity .8s ease, transform .8s ease; }
  .reveal.visible, .reveal-left.visible, .reveal-right.visible { opacity:1; transform: none; }

  /* ══ RESPONSIVE ══ */
  @media (max-width:1024px) {
    nav { padding: 0 32px; }
    .nav-links { gap: 24px; }
    .nav-links li:nth-child(n+4) { display:none; }
    #founder { gap:60px; }
    .era-full-inner { gap:50px; }
    .numbers-grid { grid-template-columns: repeat(2,1fr); }
    .atelier-layout { gap:60px; }
    .footer-top { grid-template-columns:1fr 1fr; gap:40px; }
    .footer-brand { grid-column: 1 / -1; }
  }

  /* ══ MOBILE (≤768px) ══ */
  @media (max-width:768px) {
    body { cursor:auto; }

    /* Nav */
    nav { padding:0 20px; height:68px; }
    .nav-logo { font-size:22px; letter-spacing:4px; gap: 8px; }
    .logo-emblem { width:26px; height:26px; }
    .logo-emblem::after { font-size:13px; }
    .nav-links, .nav-cta { display:none; }
    .nav-hamburger { display:flex; }
    .mobile-menu { display:flex; }

    /* Mobile menu links — generous tap targets */
    .mobile-menu a { font-size: 36px; letter-spacing: 4px; min-height: 60px; }
    .mobile-menu .mobile-cta { font-size: 13px; padding: 16px 36px; }

    /* Hero */
    #hero-heritage {
      height: auto; min-height: 100svh; padding-top: 68px;
      display: flex; align-items: center; justify-content: center;
    }
    .hero-content-h { padding: 0 24px; width: 100%; }
    .hero-title-h { font-size: clamp(68px, 22vw, 110px); }
    .hero-eyebrow { font-size: 10px; letter-spacing: 5px; gap: 10px; }
    .hero-eyebrow::before, .hero-eyebrow::after { width: 30px; }
    .hero-sub-h { font-size: 14px; margin-top: 20px; }
    .hero-scroll-cue { bottom: 32px; }
    .hero-ghost-year { font-size: clamp(120px, 40vw, 240px); }

    /* Marquee */
    .marquee-track span { font-size: 12px; letter-spacing: 4px; padding: 0 24px; gap: 24px; }

    /* Founder */
    #founder { grid-template-columns:1fr; padding: 80px 24px; gap: 48px; }
    .founder-number { display:none; }
    .founder-img-wrap::after { display:none; }
    .founder-img-wrap { aspect-ratio: unset; height: auto; max-width: 100%; }
    .founder-img-inner { height: auto; min-height: 0; }
    .founder-img-inner img { position: relative; bottom: auto; width: 100%; height: auto; display: block; }
    .section-title { font-size: clamp(38px, 11vw, 60px); margin-bottom: 24px; }
    .body-text { font-size: 14px; }
    .quote-text { font-size: 18px; }
    .quote-block { padding-left: 20px; margin: 28px 0; }

    /* Timeline */
    #timeline { padding: 60px 0; }
    .timeline-heading { padding: 0 24px 48px; }
    .timeline-heading .section-title { font-size: clamp(44px, 13vw, 72px); }
    .timeline-spine, .spine-glow { display:none; }

    /* Mobile timeline: left-rail layout */
    .timeline-era {
      display: block;
      padding: 0;
      border-left: 1px solid rgba(201,168,76,.15);
      margin: 0 24px 0 36px;
      position: relative;
    }
    .timeline-era::before {
      content: '';
      position: absolute;
      left: -5px; top: 28px;
      width: 9px; height: 9px;
      background: var(--gold);
      transform: rotate(45deg);
      box-shadow: 0 0 12px rgba(201,168,76,.5);
    }
    .era-content,
    .era-content.left,
    .era-content.right {
      display: block;
      grid-column: unset;
      text-align: left;
      padding: 28px 20px 36px 28px;
      order: unset;
    }
    .era-content .era-body { max-width: 100%; margin: 0; }
    .era-content.left .era-stat-row { justify-content: flex-start; }
    .era-node-col { display:none; }
    .era-spacer {
      display: block !important;
      grid-column: unset;
      padding: 0 0 0 28px;
    }
    .era-spacer .era-img {
      aspect-ratio: unset;
      height: auto;
      margin-top: 0;
    }
    .era-spacer .era-img img {
      height: auto;
      object-fit: contain;
      opacity: 1;
    }
    .era-spacer .era-img::after { display: none; }
    .era-title { font-size: clamp(26px, 7vw, 42px); }
    .era-body { font-size: 13px; }
    .era-stat-row { gap: 20px; flex-wrap: wrap; }
    .era-stat-v { font-size: 28px; }

    /* Full-width timeline eras */
    .timeline-era.full-width {
      display: block;
      padding: 48px 24px;
      margin: 0;
      border-left: none;
    }
    .timeline-era.full-width::before { display: none; }
    .era-full-inner {
      grid-template-columns: 1fr; gap: 32px;
      direction: ltr !important;
    }
    .era-full-inner > * { direction: ltr !important; }
    .era-full-img { aspect-ratio: unset; height: auto; }
    .era-full-img img { height: auto; object-fit: contain; opacity: 1; }
    .era-full-img::after { display: none; }
    .era-full-img .era-full-label { font-size: 56px; }
    .era-full-content .era-title { font-size: clamp(32px, 9vw, 52px); }
    .era-full-content .era-stat-row { gap: 24px; flex-wrap: wrap; }

    /* Racing */
    #racing { padding: 72px 24px; }
    .racing-header { flex-direction: column; align-items: flex-start; gap: 20px; margin-bottom: 40px; }
    .racing-bg-text { display: none; }
    .victories-grid { grid-template-columns: 1fr; gap: 3px; }
    .victory-card { padding: 28px 24px; }

    /* Numbers */
    #numbers { padding: 64px 24px; }
    .numbers-grid { grid-template-columns: 1fr 1fr; gap: 2px; }
    .num-block { padding: 32px 20px; }
    .nb-value { font-size: clamp(38px, 10vw, 60px); }
    .nb-label { font-size: 10px; letter-spacing: 2px; }

    /* Atelier */
    #atelier { padding: 72px 24px; }
    .atelier-layout { grid-template-columns: 1fr; gap: 72px; }
    .atelier-main-img { aspect-ratio: unset; height: auto; }
    .atelier-main-img img { height: auto; object-fit: contain; opacity: 1; }
    .atelier-main-img::before { display: none; }
    .atelier-float-card {
      right: 0; bottom: -20px;
      padding: 18px 22px; min-width: 150px;
    }
    .afc-v { font-size: 30px; }
    .ap-item { gap: 16px; padding: 20px 0; }
    .ap-num { font-size: 28px; width: 34px; }
    .ap-title { font-size: 15px; }
    .ap-desc { font-size: 13px; }

    /* CTA */
    #cta-h { padding: 72px 24px; }
    .cta-title-h { font-size: clamp(44px, 14vw, 80px); margin-bottom: 36px; }
    .cta-actions-h { flex-direction: column; align-items: center; gap: 14px; }
    .cta-actions-h .btn-primary,
    .cta-actions-h .btn-ghost {
      width: 100%; max-width: 320px; text-align: center;
      padding: 18px 24px; font-size: 11px;
      clip-path: polygon(8px 0%, 100% 0%, calc(100% - 8px) 100%, 0% 100%);
    }

    /* Footer */
    footer { padding: 48px 24px 32px; }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 32px; padding-bottom: 40px; }
    .footer-brand { grid-column: 1 / -1; }
    .footer-brand p { max-width: 100%; }
    .footer-col h4 { margin-bottom: 16px; }
    .footer-col ul li { margin-bottom: 14px; }
    .footer-col ul a { font-size: 14px; min-height: 32px; display: inline-block; line-height: 2; }
    .footer-bottom { flex-direction: column; gap: 20px; text-align: center; }
    .footer-social { gap: 20px; flex-wrap: wrap; justify-content: center; }
    .social-link { min-height: 36px; display: inline-flex; align-items: center; }
  }

  /* ══ SMALL MOBILE (≤480px) ══ */
  @media (max-width:480px) {
    nav { padding: 0 16px; }
    .nav-logo { font-size: 20px; letter-spacing: 3px; }

    .hero-title-h { font-size: clamp(56px, 24vw, 84px); }
    .hero-eyebrow::before, .hero-eyebrow::after { width: 20px; }
    .hero-ghost-year { font-size: clamp(100px, 42vw, 180px); }

    #founder { padding: 60px 16px; }
    #racing { padding: 60px 16px; }
    #numbers { padding: 52px 16px; }
    .numbers-grid { grid-template-columns: 1fr 1fr; gap: 2px; }
    .num-block { padding: 28px 16px; }

    #atelier { padding: 60px 16px; }
    .atelier-float-card { right: 0; bottom: -16px; }
    #cta-h { padding: 60px 16px; }

    footer { padding: 40px 16px 28px; }
    .footer-top { grid-template-columns: 1fr; gap: 32px; }
    .footer-brand { grid-column: 1; }

    .mobile-menu a { font-size: 30px; letter-spacing: 3px; }

    .timeline-era { margin: 0 16px 0 28px; }
    .era-content,
    .era-content.left,
    .era-content.right { padding: 20px 14px 28px 22px; }

    .victory-card { padding: 24px 18px; }
    .victories-grid { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>

<div class="cursor" id="cursor"></div>
<div class="cursor-ring" id="cursorRing"></div>

<!-- ── Mobile Menu ─────────────────────────────────────────── -->
<div class="mobile-menu" id="mobileMenu">
<?php foreach ($nav_links as $nl): ?>
  <?php if ($nl['is_cta']): ?>
    <a href="<?= h($nl['href']) ?>" class="mobile-cta" onclick="closeMobileMenu()"><?= h($nl['label']) ?></a>
  <?php else: ?>
    <a href="<?= h($nl['href']) ?>" onclick="closeMobileMenu()"><?= h($nl['label']) ?></a>
  <?php endif; ?>
<?php endforeach; ?>
</div>

<!-- ── Navigation ─────────────────────────────────────────── -->
<nav id="navbar">
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    <?= h($company['name']) ?>
  </a>
  <ul class="nav-links">
    <?php foreach ($nav_links as $nl): ?>
      <?php if (!$nl['is_cta']): ?>
        <?php
          // Mark this page as active
          $href_base   = basename($nl['href']);
          $is_active   = ($href_base === $current_file)
                      || ($href_base === 'velossa-heritage.php' && strpos($current_file, 'heritage') !== false);
        ?>
        <li><a href="<?= h($nl['href']) ?>"<?= $is_active ? ' class="active"' : '' ?>><?= h($nl['label']) ?></a></li>
      <?php endif; ?>
    <?php endforeach; ?>
  </ul>
  <?php foreach ($nav_links as $nl): ?>
    <?php if ($nl['is_cta']): ?>
      <a href="<?= h($nl['href']) ?>" class="nav-cta"><?= h($nl['label']) ?></a>
    <?php endif; ?>
  <?php endforeach; ?>
  <button class="nav-hamburger" id="hamburger" aria-label="Menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- ── HERO ──────────────────────────────────────────────── -->
<section id="hero-heritage">
  <div class="hero-bg-film"></div>
  <div class="hero-grain"></div>
  <div class="hero-grid-h"></div>
  <div class="hero-ghost-year"><?= h((string)$founded_year) ?></div>
  <div class="hero-content-h">
    <div class="hero-eyebrow">Est. <?= h($company['headquarters']) ?>, <?= h((string)$founded_year) ?></div>
    <h1 class="hero-title-h">
      <span>FORGED</span>
      <em>IN FIRE</em>
    </h1>
    <p class="hero-sub-h">
      Six decades of obsession, sacrifice, and mechanical genius.
      This is the story of a marque that refused to be anything but extraordinary.
    </p>
  </div>
  <div class="hero-scroll-cue">
    <div class="scroll-pip"></div>
    <span>The Journey</span>
  </div>
</section>

<!-- ── MARQUEE ────────────────────────────────────────────── -->
<div class="marquee-strip">
  <div class="marquee-track">
    <?php
    // Repeat marquee items twice for seamless loop
    $marquee_items = [
        'Est. ' . $founded_year,
        $heritage_years . ' Years of Legend',
        'Le Mans Champions',
        h($company['headquarters']),
        'Hand Crafted Excellence',
    ];
    $marquee_doubled = array_merge($marquee_items, $marquee_items);
    foreach ($marquee_doubled as $item): ?>
      <span><?= $item ?></span>
    <?php endforeach; ?>
  </div>
</div>

<!-- ── FOUNDER ───────────────────────────────────────────── -->
<section id="founder">
  <div class="founder-number"><?= h((string)$founded_year) ?></div>

  <div class="founder-img-wrap reveal-left">
    <div class="founder-img-inner">
      <img src="images/founder.png" alt="<?= h($company['founder']) ?> — Founder"
           loading="lazy" decoding="async" />
    </div>
    <div class="img-corner-tag">
      <div class="ict-year"><?= h((string)$founded_year) ?></div>
      <div class="ict-label"><?= h($company['headquarters']) ?> Workshop</div>
    </div>
  </div>

  <div class="founder-text reveal-right">
    <div class="section-eyebrow">The Founder</div>
    <h2 class="section-title">THE MAN<br><em style="font-style:normal;color:var(--gold)">WHO DARED</em></h2>
    <p class="body-text">
      <?= h($company['founder']) ?> was not a businessman. He was a sculptor of velocity —
      a man who believed that an automobile could carry the soul of its creator at every revolution
      of its engine. Born in Modena in 1924, he apprenticed under the great coachbuilders of his era
      before striking out alone with nothing but a workshop, a vision, and an uncompromising refusal
      to settle for the ordinary.
    </p>
    <p class="body-text">
      His first car, the V-1 Corsa, was built entirely by hand over fourteen months.
      Only six were ever made. All six still exist today.
    </p>
    <div class="quote-block">
      <div class="quote-text">"I do not build cars. I build emotions that happen to have wheels."</div>
      <div class="quote-attr"><?= h($company['founder']) ?>, <?= h((string)$founded_year) ?></div>
    </div>
    <p class="body-text">
      That philosophy — passion before profit, emotion before efficiency — has permeated every
      <?= h($company['name']) ?> ever produced. It is the invisible ingredient in every
      900-horsepower roar, every hand-stitched interior, every precisely machined component.
    </p>
  </div>
</section>

<!-- ── TIMELINE ──────────────────────────────────────────── -->
<section id="timeline">
  <div class="timeline-spine"></div>
  <div class="spine-glow" id="spineGlow"></div>

  <div class="timeline-heading reveal">
    <div class="section-eyebrow">The Journey</div>
    <h2 class="section-title">SIX<br><em style="font-style:normal;color:var(--gold)">DECADES</em></h2>
  </div>

<?php
$side_counter = 0; // tracks alternation for non-full-width milestones

foreach ($milestones as $m):
    $mid   = (int)$m['id'];
    $stats = $milestone_stats[$mid] ?? [];
    $year  = (int)$m['year'];
    // Short year for the ghost label on full-width eras (last 2 digits)
    $short_year = substr((string)$year, -2);

    if ($m['is_full_width']):
        // Full-width milestone — determine image direction (even/odd iteration)
        $is_rtl = ($side_counter % 2 === 0); // alternate image/text sides
?>
  <!-- Full-Width Era: <?= $year ?> -->
  <div class="timeline-era full-width reveal">
    <div class="era-full-inner"<?= $is_rtl ? ' style="direction:rtl;"' : '' ?>>
      <div class="era-full-img"<?= $is_rtl ? ' style="direction:ltr;"' : '' ?>>
        <div class="era-full-label"><?= h($short_year) ?></div>
        <?php if ($m['image_path']): ?>
          <img src="<?= h($m['image_path']) ?>" alt="<?= h($m['image_alt'] ?? $m['title']) ?>"
               loading="lazy" decoding="async" />
        <?php endif; ?>
      </div>
      <div class="era-full-content"<?= $is_rtl ? ' style="direction:ltr;"' : '' ?>>
        <div class="era-date-tag"><?= h((string)$year) ?></div>
        <h3 class="era-title"><?= nl2br(strtoupper(h($m['title']))) ?></h3>
        <p class="era-body"><?= h($m['description']) ?></p>
        <?php if ($stats): ?>
          <div class="era-stat-row">
            <?php foreach ($stats as $st): ?>
              <div>
                <div class="era-stat-v"><?= h($st['stat_value']) ?></div>
                <div class="era-stat-l"><?= h($st['stat_label']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

<?php
    else:
        $side_counter++;
        $is_left = ($side_counter % 2 !== 0); // odd = left, even = right
?>
  <!-- Era: <?= $year ?> (<?= $is_left ? 'left' : 'right' ?>) -->
  <div class="timeline-era">
    <?php if ($is_left): ?>
      <!-- Content on LEFT -->
      <div class="era-content left reveal-left">
        <div class="era-date-tag"><?= h((string)$year) ?></div>
        <h3 class="era-title"><?= nl2br(strtoupper(h($m['title']))) ?></h3>
        <p class="era-body"><?= h($m['description']) ?></p>
        <?php if ($stats): ?>
          <div class="era-stat-row">
            <?php foreach ($stats as $st): ?>
              <div>
                <div class="era-stat-v"><?= h($st['stat_value']) ?></div>
                <div class="era-stat-l"><?= h($st['stat_label']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="era-node-col">
        <div class="era-node" data-node></div>
        <div class="era-year-badge"><?= h((string)$year) ?></div>
      </div>
      <div class="era-spacer right reveal-right">
        <?php if ($m['image_path']): ?>
          <div class="era-img" style="margin-top:72px;">
            <img src="<?= h($m['image_path']) ?>" alt="<?= h($m['image_alt'] ?? $m['title']) ?>"
                 loading="lazy" decoding="async" />
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <!-- Content on RIGHT -->
      <div class="era-spacer reveal-left">
        <?php if ($m['image_path']): ?>
          <div class="era-img" style="margin-top:72px;">
            <img src="<?= h($m['image_path']) ?>" alt="<?= h($m['image_alt'] ?? $m['title']) ?>"
                 loading="lazy" decoding="async" />
          </div>
        <?php endif; ?>
      </div>
      <div class="era-node-col">
        <div class="era-node" data-node></div>
        <div class="era-year-badge"><?= h((string)$year) ?></div>
      </div>
      <div class="era-content right reveal-right">
        <div class="era-date-tag"><?= h((string)$year) ?></div>
        <h3 class="era-title"><?= nl2br(strtoupper(h($m['title']))) ?></h3>
        <p class="era-body"><?= h($m['description']) ?></p>
        <?php if ($stats): ?>
          <div class="era-stat-row">
            <?php foreach ($stats as $st): ?>
              <div>
                <div class="era-stat-v"><?= h($st['stat_value']) ?></div>
                <div class="era-stat-l"><?= h($st['stat_label']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

<?php
    endif; // is_full_width
endforeach; // milestones
?>

</section>

<!-- ── RACING LEGACY ─────────────────────────────────────── -->
<section id="racing">
  <div class="racing-bg-text">RACE</div>
  <div class="racing-header reveal">
    <div>
      <div class="section-eyebrow">Competition Record</div>
      <h2 class="section-title">BORN<br><em style="font-style:normal;color:var(--gold)">TO RACE</em></h2>
    </div>
    <a href="#"
       style="font-family:'Barlow Condensed';font-size:12px;letter-spacing:4px;text-transform:uppercase;color:var(--gold);text-decoration:none;border-bottom:1px solid rgba(201,168,76,.3);padding-bottom:4px;white-space:nowrap;display:flex;align-items:center;gap:10px;"
       class="reveal">Full Racing History →</a>
  </div>

  <div class="victories-grid">
    <?php foreach ($victories as $v): ?>
    <div class="victory-card reveal">
      <div class="vc-year"><?= h((string)$v['year']) ?></div>
      <div class="vc-race"><?= nl2br(h($v['race_name'])) ?></div>
      <div class="vc-desc"><?= h($v['description']) ?></div>
      <div class="vc-trophy"><?= h($v['trophy_text']) ?></div>
      <div class="vc-ghost"><?= h(substr((string)$v['year'], -2)) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ── NUMBERS ───────────────────────────────────────────── -->
<section id="numbers">
  <div class="numbers-grid">
    <div class="num-block reveal">
      <div class="nb-value"><?= h((string)$heritage_years) ?><em>yrs</em></div>
      <div class="nb-label">Years of Heritage</div>
    </div>
    <div class="num-block reveal">
      <div class="nb-value"><?= h((string)$victory_count) ?></div>
      <div class="nb-label">Race Victories</div>
    </div>
    <div class="num-block reveal">
      <div class="nb-value"><?= CARS_HAND_BUILT ?></div>
      <div class="nb-label">Cars Hand Built</div>
    </div>
    <div class="num-block reveal">
      <div class="nb-value"><?= FAMILY_GENERATIONS ?><em>gen</em></div>
      <div class="nb-label">Family Generations</div>
    </div>
  </div>
</section>

<!-- ── ATELIER ───────────────────────────────────────────── -->
<!-- Atelier process steps are brand constants, not stored in DB -->
<section id="atelier">
  <div class="atelier-layout">
    <div class="atelier-img-stack reveal-left">
      <div class="atelier-main-img">
        <img src="images/atelier.png" alt="<?= h($company['name']) ?> Modena Atelier"
             loading="lazy" decoding="async" />
      </div>
      <div class="atelier-float-card">
        <div class="afc-v"><?= h(explode(',', $company['headquarters'])[0]) ?></div>
        <div class="afc-l">Since <?= h((string)$founded_year) ?></div>
      </div>
    </div>
    <div class="atelier-text reveal-right">
      <div class="section-eyebrow">The Workshop</div>
      <h2 class="section-title">THE<br><em style="font-style:normal;color:var(--gold)">ATELIER</em></h2>
      <p class="body-text">
        Every <?= h($company['name']) ?> is born in the same building where <?= h($company['founder']) ?>
        first drew his ideas in chalk on a workshop floor. The Modena atelier has been expanded three times,
        yet the ethos has never changed: human hands above all else.
      </p>
      <p class="body-text">
        It takes 2,100 hours to build a single SR-900 Tempesta. Six master craftsmen sign each car upon
        completion — their signatures hidden inside the door sill, invisible to all but those who know to look.
      </p>
      <ul class="atelier-process">
        <li class="ap-item">
          <div class="ap-num">01</div>
          <div>
            <div class="ap-title">Chassis Sculpture</div>
            <div class="ap-desc">Each carbon monocoque is laid up by hand over a precisely machined aluminium mandrel. 48 individual carbon weaves. 72 hours of cure time.</div>
          </div>
        </li>
        <li class="ap-item">
          <div class="ap-num">02</div>
          <div>
            <div class="ap-title">Engine Assembly</div>
            <div class="ap-desc">The V12 is assembled by a single engineer over 11 days. The engine is then run on a dyno for 8 hours before installation.</div>
          </div>
        </li>
        <li class="ap-item">
          <div class="ap-num">03</div>
          <div>
            <div class="ap-title">Coachwork</div>
            <div class="ap-desc">Body panels are shaped, fitted, and finished entirely by hand. Each panel gap is measured to 0.3mm tolerance before paint approval.</div>
          </div>
        </li>
        <li class="ap-item">
          <div class="ap-num">04</div>
          <div>
            <div class="ap-title">Interior Tailoring</div>
            <div class="ap-desc">Hides are selected individually and stitched by the atelier's in-house saddlers using techniques unchanged since <?= h((string)$founded_year) ?>.</div>
          </div>
        </li>
        <li class="ap-item">
          <div class="ap-num">05</div>
          <div>
            <div class="ap-title">Final Sign-Off</div>
            <div class="ap-desc">Before delivery, every car completes a 500km validation route through the Apennine mountains — the same roads <?= h($company['founder']) ?> drove to test his first creation.</div>
          </div>
        </li>
      </ul>
    </div>
  </div>
</section>

<!-- ── CTA ───────────────────────────────────────────────── -->
<section id="cta-h">
  <div class="cta-tagline-h">Become Part of the Story</div>
  <h2 class="cta-title-h reveal">
    YOUR<br>
    <span>CHAPTER</span><br>
    AWAITS
  </h2>
  <div class="cta-actions-h reveal">
    <a href="velossa-heritage.php" class="btn-primary">Choose Your <?= h($company['name']) ?></a>
    <a href="velossa-performance.php" class="btn-ghost">Learn our Car Performance</a>
  </div>
</section>

<!-- ── FOOTER ────────────────────────────────────────────── -->
<footer>
  <div class="footer-top">
    <div class="footer-brand">
      <span class="footer-logo"><?= h($company['name']) ?></span>
      <p><?= h($company['description']) ?></p>
    </div>
    <?php foreach ($footer_cols as $col): ?>
      <div class="footer-col">
        <h4><?= h($col['heading']) ?></h4>
        <ul>
          <?php foreach ($footer_links[(int)$col['id']] ?? [] as $fl): ?>
            <li><a href="<?= h($fl['href']) ?>"><?= h($fl['label']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="footer-bottom">
    <div class="footer-copy">
      © <?= date('Y') ?> <?= h($company['legal_name']) ?> — All Rights Reserved
    </div>
    <div class="footer-social">
      <?php foreach ($social_links as $sl): ?>
        <a href="<?= h($sl['url']) ?>" class="social-link"><?= h($sl['platform']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</footer>

<script>
  /* ── Custom cursor ── */
  const cursor = document.getElementById('cursor');
  const ring   = document.getElementById('cursorRing');
  if (window.matchMedia('(pointer: fine)').matches && cursor && ring) {
    let mx=0,my=0,rx=0,ry=0;
    document.addEventListener('mousemove', e => {
      mx=e.clientX; my=e.clientY;
      cursor.style.left=mx+'px'; cursor.style.top=my+'px';
    });
    (function animateRing(){
      rx+=(mx-rx)*.12; ry+=(my-ry)*.12;
      ring.style.left=rx+'px'; ring.style.top=ry+'px';
      requestAnimationFrame(animateRing);
    })();
    document.querySelectorAll('a,button,.victory-card,.ap-item,.num-block').forEach(el=>{
      el.addEventListener('mouseenter',()=>{ cursor.classList.add('hover'); ring.classList.add('hover'); });
      el.addEventListener('mouseleave',()=>{ cursor.classList.remove('hover'); ring.classList.remove('hover'); });
    });
  }

  /* ── Navbar scroll ── */
  const navbar = document.getElementById('navbar');
  window.addEventListener('scroll', () => {
    navbar.classList.toggle('scrolled', window.scrollY > 60);
  }, { passive:true });

  /* ── Hamburger ── */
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
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMobileMenu(); });

  /* ── Reveal on scroll ── */
  const allReveals = document.querySelectorAll('.reveal, .reveal-left, .reveal-right');
  const revealObs = new IntersectionObserver((entries) => {
    entries.forEach((entry, i) => {
      if (entry.isIntersecting) {
        setTimeout(() => entry.target.classList.add('visible'), i * 80);
        revealObs.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08 });
  allReveals.forEach(el => revealObs.observe(el));

  /* ── Timeline nodes light up on scroll ── */
  const nodes = document.querySelectorAll('[data-node]');
  const nodeObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) entry.target.classList.add('lit');
    });
  }, { threshold: 0.5 });
  nodes.forEach(n => nodeObs.observe(n));

  /* ── Spine glow scroll progress ── */
  const spineGlow = document.getElementById('spineGlow');
  const timelineSection = document.getElementById('timeline');
  if (spineGlow && timelineSection) {
    window.addEventListener('scroll', () => {
      const rect = timelineSection.getBoundingClientRect();
      const total = timelineSection.offsetHeight;
      const scrolled = Math.max(0, -rect.top);
      const pct = Math.min(1, scrolled / total);
      spineGlow.style.height = (total * pct) + 'px';
      spineGlow.style.transform = 'translateX(-50%)';
      spineGlow.style.top = '200px';
      spineGlow.style.opacity = pct > 0 ? '0.6' : '0';
    }, { passive: true });
  }
</script>
</body>
</html>