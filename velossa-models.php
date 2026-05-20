<?php
// ============================================================
//  VELOSSA — The Collection  |  velossa-models.php
//  Database-connected PHP version of velossa-models.html
// ============================================================

// ── DB CONFIG — update credentials as needed ────────────────
$db_host = 'localhost';
$db_name = 'velossa_db';
$db_user = 'root';
$db_pass = '';
$db_charset = 'utf8mb4';

// ── PDO CONNECTION ───────────────────────────────────────────
try {
    $dsn = "mysql:host={$db_host};dbname={$db_name};charset={$db_charset}";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('<p style="color:red;font-family:monospace;padding:40px;">DB connection failed: ' . htmlspecialchars($e->getMessage()) . '</p>');
}

// ── FETCH ALL MODELS (with specs, images, category) ─────────
$models = $pdo->query("
    SELECT
        m.id,
        m.model_code,
        m.model_name,
        m.subtitle,
        m.model_year,
        m.model_type_label,
        m.tagline,
        m.cta_label,
        m.base_price_eur,
        m.is_featured,
        m.is_new,
        m.is_sold_out,
        m.limited_units,
        c.slug   AS category_slug,
        c.label  AS category_label,
        s.power_hp,
        s.accel_0_100_s,
        s.top_speed_kmh,
        s.max_rpm,
        s.dry_weight_kg,
        ci.file_path AS card_image_path,
        ci.alt_text  AS card_image_alt,
        bi.file_path AS bg_image_path
    FROM car_models m
    JOIN car_categories c  ON c.id = m.category_id
    JOIN model_specs    s  ON s.model_id = m.id
    JOIN images        ci  ON ci.id = m.card_image_id
    LEFT JOIN images   bi  ON bi.id = m.bg_image_id
    ORDER BY m.sort_order
")->fetchAll();

// ── FETCH CATEGORIES for filter tabs ────────────────────────
$categories = $pdo->query("
    SELECT slug, label FROM car_categories ORDER BY id
")->fetchAll();

// ── FLEET-WIDE HIGHLIGHT STATS ───────────────────────────────
$fleet = $pdo->query("
    SELECT
        MAX(s.power_hp)      AS max_power,
        MIN(s.accel_0_100_s) AS fastest_0_100,
        MAX(s.top_speed_kmh) AS top_speed
    FROM model_specs s
")->fetch();

// Find which model holds each record
$max_power_model  = $pdo->query("
    SELECT m.model_name FROM car_models m JOIN model_specs s ON s.model_id=m.id
    ORDER BY s.power_hp DESC LIMIT 1
")->fetchColumn();

$fastest_model = $pdo->query("
    SELECT m.model_name FROM car_models m JOIN model_specs s ON s.model_id=m.id
    ORDER BY s.accel_0_100_s ASC LIMIT 1
")->fetchColumn();

$top_speed_model = $pdo->query("
    SELECT m.model_name FROM car_models m JOIN model_specs s ON s.model_id=m.id
    ORDER BY s.top_speed_kmh DESC LIMIT 1
")->fetchColumn();

// ── COMPANY INFO ─────────────────────────────────────────────
$company = $pdo->query("SELECT * FROM company LIMIT 1")->fetch();
$heritage_years = date('Y') - (int)$company['founded_year'];

// ── NAVIGATION LINKS ─────────────────────────────────────────
$nav_links = $pdo->query("SELECT * FROM nav_links ORDER BY sort_order")->fetchAll();

// ── FOOTER DATA ──────────────────────────────────────────────
$footer_cols = $pdo->query("SELECT * FROM footer_columns ORDER BY sort_order")->fetchAll();
$footer_links_all = $pdo->query("SELECT * FROM footer_links ORDER BY column_id, sort_order")->fetchAll();

// ── SOCIAL LINKS ─────────────────────────────────────────────
$social_links = $pdo->query("SELECT * FROM social_links ORDER BY sort_order")->fetchAll();

// ── HELPERS ──────────────────────────────────────────────────
$total_models = count($models);
$model_count_str = str_pad($total_models, 2, '0', STR_PAD_LEFT);

function fmt_price(float $price): string {
    return '€' . number_format($price, 0, '.', ',');
}

function fmt_power(int $hp): string {
    return number_format($hp, 0, '.', ',') . 'hp';
}

function fmt_speed(float $s): string {
    return $s . 's';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA — The Collection</title>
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

  /* ── CUSTOM CURSOR ── */
  .cursor, .cursor-ring { display: none; }
  @media (pointer: fine) {
    .cursor {
      display: block; width: 12px; height: 12px;
      background: var(--gold); border-radius: 50%;
      position: fixed; top:0; left:0; pointer-events: none;
      z-index: 99999; transform: translate(-50%,-50%);
      transition: width 0.3s, height 0.3s; mix-blend-mode: difference;
    }
    .cursor-ring {
      display: block; width: 36px; height: 36px;
      border: 1px solid var(--gold); border-radius: 50%;
      position: fixed; top:0; left:0; pointer-events: none;
      z-index: 99998; transform: translate(-50%,-50%);
      transition: width 0.3s, height 0.3s, opacity 0.3s; opacity: 0.6;
    }
    body { cursor: none; }
    .cursor.hover { width: 20px; height: 20px; }
    .cursor-ring.hover { width: 60px; height: 60px; opacity: 0.3; }
  }

  /* ── NAV ── */
  nav {
    position: fixed; top:0; left:0; right:0; z-index: 1000;
    display: flex; align-items: center; justify-content: space-between;
    padding: 0 60px; height: 80px;
    background: rgba(8,8,8,0.95);
    backdrop-filter: blur(20px);
    border-bottom: 1px solid rgba(201,168,76,0.15);
  }
  .nav-logo {
    font-family: 'Bebas Neue', sans-serif; font-size: 32px;
    letter-spacing: 8px; color: var(--white); text-decoration: none;
    display: flex; align-items: center; gap: 12px; z-index: 10;
  }
  .logo-emblem {
    width: 32px; height: 32px; border: 2px solid var(--gold);
    transform: rotate(45deg); display: flex; align-items: center;
    justify-content: center; position: relative; flex-shrink: 0;
  }
  .logo-emblem::after {
    content: 'V'; font-family: 'Bebas Neue'; font-size: 16px;
    color: var(--gold); transform: rotate(-45deg); position: absolute;
  }
  .nav-links { display: flex; gap: 40px; list-style: none; }
  .nav-links a {
    font-family: 'Barlow Condensed', sans-serif; font-size: 13px;
    letter-spacing: 3px; text-transform: uppercase;
    color: rgba(245,240,232,0.7); text-decoration: none;
    transition: color 0.3s; position: relative;
  }
  .nav-links a.active { color: var(--gold); }
  .nav-links a::after {
    content:''; position: absolute; bottom:-4px; left:0; right:0; height:1px;
    background: var(--gold); transform: scaleX(0); transition: transform 0.3s;
  }
  .nav-links a:hover { color: var(--white); }
  .nav-links a:hover::after, .nav-links a.active::after { transform: scaleX(1); }
  .nav-cta {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 3px; text-transform: uppercase; color: var(--dark);
    background: var(--gold); padding: 10px 28px; text-decoration: none;
    clip-path: polygon(10px 0%, 100% 0%, calc(100% - 10px) 100%, 0% 100%);
    transition: background 0.3s;
  }
  .nav-cta:hover { background: var(--gold-light); }
  .nav-hamburger {
    display: none; flex-direction: column; gap: 5px;
    background: none; border: none; cursor: pointer; padding: 6px; z-index: 1010;
  }
  .nav-hamburger span {
    display: block; width: 26px; height: 2px; background: var(--white);
    transition: transform 0.3s, opacity 0.3s;
  }
  .nav-hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); background: var(--gold); }
  .nav-hamburger.open span:nth-child(2) { opacity: 0; }
  .nav-hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); background: var(--gold); }
  .mobile-menu {
    display: none; position: fixed; inset: 0;
    background: rgba(8,8,8,0.97); backdrop-filter: blur(24px);
    z-index: 999; flex-direction: column; align-items: center;
    justify-content: center; gap: 8px; opacity: 0;
    pointer-events: none; transition: opacity 0.35s;
  }
  .mobile-menu.open { opacity: 1; pointer-events: all; }
  .mobile-menu a {
    font-family: 'Bebas Neue', sans-serif; font-size: 42px; letter-spacing: 6px;
    color: rgba(245,240,232,0.6); text-decoration: none; transition: color 0.25s;
    padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.06);
    width: 80%; text-align: center;
  }
  .mobile-menu a:hover { color: var(--gold); }
  .mobile-menu .mobile-cta {
    margin-top: 24px; background: var(--gold); color: var(--dark);
    font-size: 14px; letter-spacing: 4px; padding: 14px 40px;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    border-bottom: none; width: auto; font-family: 'Barlow Condensed', sans-serif;
    text-transform: uppercase;
  }

  /* ── PAGE HERO ── */
  .page-hero {
    padding-top: 80px;
    height: 52vh; min-height: 380px;
    position: relative; display: flex; align-items: center;
    overflow: hidden;
  }
  .page-hero-bg {
    position: absolute; inset:0;
    background:
      radial-gradient(ellipse 70% 100% at 100% 50%, rgba(212,43,43,0.07) 0%, transparent 70%),
      radial-gradient(ellipse 50% 60% at 0% 100%, rgba(201,168,76,0.05) 0%, transparent 60%),
      linear-gradient(160deg, #0a0a0a 0%, #080808 100%);
  }
  .page-hero-grid {
    position: absolute; inset:0; opacity: 0.03;
    background-image:
      linear-gradient(rgba(245,240,232,1) 1px, transparent 1px),
      linear-gradient(90deg, rgba(245,240,232,1) 1px, transparent 1px);
    background-size: 80px 80px;
    transform: perspective(800px) rotateX(60deg) translateY(30%);
    transform-origin: bottom;
  }
  .page-hero-line {
    position: absolute; top:0; right: 20%;
    width: 1px; height: 100%;
    background: linear-gradient(to bottom, transparent, rgba(201,168,76,0.15), transparent);
  }
  .page-hero-content { position: relative; z-index: 10; padding-left: 8vw; }
  .breadcrumb {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--gray); margin-bottom: 20px;
    display: flex; align-items: center; gap: 12px;
    animation: fadeUp 0.8s 0.1s both;
  }
  .breadcrumb a { color: var(--gray); text-decoration: none; transition: color 0.3s; }
  .breadcrumb a:hover { color: var(--gold); }
  .breadcrumb span { color: var(--gold); }
  .breadcrumb::before { content:''; width: 30px; height: 1px; background: var(--gray); }
  .page-hero-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(64px, 12vw, 150px);
    line-height: 0.88; letter-spacing: -2px;
    animation: fadeUp 0.8s 0.3s both;
  }
  .page-hero-title span { color: transparent; -webkit-text-stroke: 1px rgba(245,240,232,0.2); }
  .page-hero-sub {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 13px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gold); margin-top: 20px;
    animation: fadeUp 0.8s 0.5s both;
  }
  .page-hero-count {
    position: absolute; right: 8vw; bottom: 40px;
    font-family: 'Bebas Neue', sans-serif; font-size: 120px;
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,0.08);
    line-height: 1; letter-spacing: -4px;
    animation: fadeUp 0.8s 0.6s both;
    pointer-events: none;
  }

  @keyframes fadeUp {
    from { opacity:0; transform: translateY(30px); }
    to { opacity:1; transform: translateY(0); }
  }

  /* ── MARQUEE ── */
  .marquee-strip { background: var(--gold); padding: 12px 0; overflow: hidden; }
  .marquee-track { display: flex; width: max-content; animation: marquee 30s linear infinite; }
  .marquee-track span {
    font-family: 'Bebas Neue', sans-serif; font-size: 13px;
    letter-spacing: 6px; color: var(--dark); padding: 0 36px;
    white-space: nowrap; display: flex; align-items: center; gap: 36px;
  }
  .marquee-track span::after { content: '◆'; font-size: 7px; }
  @keyframes marquee { from { transform: translateX(0); } to { transform: translateX(-50%); } }

  /* ── FILTER BAR ── */
  .filter-section {
    padding: 48px 8vw 0;
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: 24px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    padding-bottom: 32px;
  }
  .filter-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 4px; text-transform: uppercase; color: var(--gray);
  }
  .filter-tabs { display: flex; gap: 4px; flex-wrap: wrap; }
  .filter-tab {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px; letter-spacing: 3px; text-transform: uppercase;
    color: rgba(245,240,232,0.5); background: transparent;
    border: 1px solid rgba(255,255,255,0.08); padding: 8px 20px;
    clip-path: polygon(8px 0%, 100% 0%, calc(100% - 8px) 100%, 0% 100%);
    cursor: pointer; transition: all 0.3s;
  }
  .filter-tab:hover { color: var(--white); border-color: rgba(255,255,255,0.2); }
  .filter-tab.active { color: var(--dark); background: var(--gold); border-color: var(--gold); }
  .sort-wrap { display: flex; align-items: center; gap: 16px; }
  .sort-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 3px; text-transform: uppercase; color: var(--gray);
  }
  .sort-select {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px; letter-spacing: 2px; text-transform: uppercase;
    color: var(--white); background: var(--dark-2);
    border: 1px solid rgba(255,255,255,0.1); padding: 8px 16px;
    outline: none; cursor: pointer; appearance: none;
    -webkit-appearance: none; min-width: 160px;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%23C9A84C' stroke-width='1.5' fill='none'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
    padding-right: 36px;
  }
  .sort-select option { background: var(--dark-2); }
  .model-count-tag {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gold); background: rgba(201,168,76,0.08);
    padding: 6px 14px; border: 1px solid rgba(201,168,76,0.15);
  }

  /* ── MODELS GRID ── */
  .models-section { padding: 60px 8vw 120px; }
  .cards-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 3px; }
  .cards-grid.view-list { grid-template-columns: 1fr; gap: 2px; }

  /* ── MODEL CARD ── */
  .model-card {
    position: relative; overflow: hidden;
    background: var(--dark-2); cursor: none;
    transition: transform 0.4s cubic-bezier(0.25,0.46,0.45,0.94);
  }
  .model-card.hidden { display: none; }

  .car-scene {
    width: 100%; aspect-ratio: 4/3;
    position: relative; overflow: hidden;
    background: var(--dark-3);
    transition: transform 0.8s cubic-bezier(0.25,0.46,0.45,0.94);
  }
  .model-card:hover .car-scene { transform: scale(1.04); }
  .model-card.large .car-scene { aspect-ratio: 16/9; }

  .car-img {
    width: 100%; height: 100%;
    object-fit: cover; object-position: center center;
    display: block;
    transition: transform 0.8s cubic-bezier(0.25,0.46,0.45,0.94);
  }
  .model-card:hover .car-img { transform: scale(1.03); }

  .car-scene::before {
    content: ''; position: absolute; inset: 0; z-index: 0;
    background: linear-gradient(135deg, #1a1a1a 0%, #0d0d0d 100%);
  }
  .car-img { position: relative; z-index: 1; }

  .model-overlay {
    position: absolute; inset:0; z-index: 2;
    background: linear-gradient(to top, rgba(8,8,8,0.92) 0%, rgba(8,8,8,0.28) 45%, transparent 70%);
  }
  .car-floor {
    position: absolute; bottom:0; left:0; right:0; height:25%; z-index: 2;
    background: linear-gradient(to bottom, transparent, rgba(8,8,8,0.3));
  }

  .new-badge {
    position: absolute; top: 20px; left: 20px; z-index: 20;
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--dark); background: var(--gold); padding: 5px 14px;
    clip-path: polygon(6px 0%, 100% 0%, calc(100% - 6px) 100%, 0% 100%);
  }
  .sold-out-badge {
    position: absolute; top: 20px; right: 20px; z-index: 20;
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 4px; text-transform: uppercase;
    color: var(--white); background: rgba(212,43,43,0.85); padding: 5px 14px;
    clip-path: polygon(6px 0%, 100% 0%, calc(100% - 6px) 100%, 0% 100%);
    backdrop-filter: blur(4px);
  }

  .model-info {
    position: absolute; bottom:0; left:0; right:0;
    padding: 28px 28px 24px; z-index: 10;
  }
  .model-type {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 4px; text-transform: uppercase; color: var(--gold);
    margin-bottom: 6px;
  }
  .model-name {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(24px, 3.5vw, 48px); line-height: 0.92; letter-spacing: 1px;
  }
  .model-tagline {
    font-size: 12px; font-weight: 300;
    color: rgba(245,240,232,0.4); margin-top: 8px; line-height: 1.5;
    max-width: 280px;
  }
  .model-specs {
    display: flex; gap: 24px; margin-top: 14px; flex-wrap: wrap;
    opacity: 0; transform: translateY(10px);
    transition: opacity 0.4s, transform 0.4s;
  }
  .model-card:hover .model-specs { opacity:1; transform: translateY(0); }
  .model-spec-v { font-family: 'Bebas Neue', sans-serif; font-size: 20px; color: var(--white); }
  .model-spec-l {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 9px; letter-spacing: 2px; text-transform: uppercase;
    color: var(--gray); margin-top: 2px;
  }
  .model-price {
    position: absolute; top: 24px; right: 24px; z-index: 20;
    text-align: right;
    opacity: 0; transform: translateY(-6px);
    transition: opacity 0.4s, transform 0.4s;
  }
  .model-card:hover .model-price { opacity: 1; transform: translateY(0); }
  .price-from {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 9px; letter-spacing: 3px; text-transform: uppercase; color: var(--gray);
  }
  .price-val { font-family: 'Bebas Neue', sans-serif; font-size: 24px; color: var(--gold); line-height: 1.1; }

  .model-cta {
    position: absolute; bottom: 24px; right: 24px; z-index: 20;
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--dark); background: var(--gold); padding: 8px 18px;
    clip-path: polygon(8px 0%, 100% 0%, calc(100% - 8px) 100%, 0% 100%);
    text-decoration: none; opacity: 0; transform: translateY(6px);
    transition: opacity 0.4s, transform 0.4s, background 0.3s;
  }
  .model-card:hover .model-cta { opacity: 1; transform: translateY(0); }
  .model-cta:hover { background: var(--gold-light); }

  /* ── FEATURED BANNER ── */
  .featured-banner {
    grid-column: 1 / -1;
    position: relative; overflow: hidden;
    background: var(--dark-2); height: 420px;
    display: flex; align-items: flex-end; cursor: none;
  }
  .featured-banner .car-scene {
    position: absolute; inset:0;
    width: 100%; height: 100%;
    aspect-ratio: unset;
    transition: transform 0.8s cubic-bezier(0.25,0.46,0.45,0.94);
  }
  .featured-banner:hover .car-scene { transform: scale(1.03); }
  .featured-banner .car-img { object-position: right center; }
  .featured-banner .model-overlay {
    background: linear-gradient(to right,
      rgba(8,8,8,0.97) 0%,
      rgba(8,8,8,0.7) 40%,
      rgba(8,8,8,0.15) 70%,
      transparent 100%);
  }
  .featured-banner .model-info {
    position: absolute; z-index: 10;
    padding: 56px 8vw; max-width: 55%;
    bottom: 0; left: 0;
  }
  .featured-banner .model-name { font-size: clamp(40px, 6vw, 80px); }
  .featured-banner .model-specs { opacity: 1; transform: none; margin-top: 20px; }
  .featured-banner .model-cta {
    position: relative; bottom: auto; right: auto;
    opacity: 1; transform: none; display: inline-block; margin-top: 28px;
    padding: 12px 32px; font-size: 11px;
  }
  .featured-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 5px; text-transform: uppercase;
    color: var(--gold); display: flex; align-items: center; gap: 10px;
    margin-bottom: 14px;
  }
  .featured-label::before { content:''; width: 28px; height: 1px; background: var(--gold); }

  /* ── LIST VIEW ── */
  .cards-grid.view-list .model-card { display: flex; height: 160px; }
  .cards-grid.view-list .car-scene { width: 280px; flex-shrink: 0; aspect-ratio: unset; height: 100%; }
  .cards-grid.view-list .car-img { object-position: center center; }
  .cards-grid.view-list .model-overlay {
    background: linear-gradient(to right, transparent 60%, rgba(8,8,8,0.9) 100%);
  }
  .cards-grid.view-list .model-info {
    position: relative; bottom: auto; left: auto; right: auto;
    padding: 28px 32px; display: flex; flex-direction: column;
    justify-content: center; flex: 1;
  }
  .cards-grid.view-list .model-name { font-size: 36px; }
  .cards-grid.view-list .model-specs { opacity: 1; transform: none; margin-top: 12px; }
  .cards-grid.view-list .model-price {
    position: relative; top: auto; right: auto; opacity: 1; transform: none;
    text-align: left; margin-left: auto; padding: 28px 32px;
    display: flex; flex-direction: column; justify-content: center;
  }
  .cards-grid.view-list .model-cta {
    position: relative; bottom: auto; right: auto;
    opacity: 1; transform: none; display: block; width: fit-content; margin-top: 12px;
  }
  .cards-grid.view-list .featured-banner { height: auto; }
  .cards-grid.view-list .featured-banner .car-scene { width: 340px; flex-shrink: 0; height: 100%; aspect-ratio: unset; }
  .cards-grid.view-list .featured-banner .model-overlay {
    background: linear-gradient(to right, transparent, rgba(8,8,8,0.8) 100%);
  }
  .cards-grid.view-list .featured-banner .model-info { max-width: 100%; padding: 32px; position: relative; }
  .cards-grid.view-list .featured-banner .model-name { font-size: 40px; }

  /* ── VIEW TOGGLE ── */
  .view-toggle { display: flex; gap: 4px; }
  .view-btn {
    width: 36px; height: 36px; background: var(--dark-2);
    border: 1px solid rgba(255,255,255,0.08);
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; transition: all 0.3s; color: var(--gray);
  }
  .view-btn.active { border-color: var(--gold); color: var(--gold); background: rgba(201,168,76,0.08); }
  .view-btn svg { width: 16px; height: 16px; }

  /* ── SPEC HIGHLIGHT ROW ── */
  .spec-highlight {
    background: var(--dark-2); border-top: 1px solid rgba(255,255,255,0.04);
    padding: 40px 8vw;
    display: grid; grid-template-columns: repeat(4, 1fr);
    gap: 2px; position: relative; overflow: hidden;
  }
  .spec-highlight::before {
    content:''; position: absolute; top:0; left:0; right:0; height:1px;
    background: linear-gradient(to right, transparent, var(--gold), transparent);
    opacity: 0.3;
  }
  .sh-item {
    padding: 24px 28px; border-right: 1px solid rgba(255,255,255,0.04);
    position: relative;
  }
  .sh-item:last-child { border-right: none; }
  .sh-icon { width: 32px; height: 32px; margin-bottom: 16px; color: var(--gold); opacity: 0.6; }
  .sh-val { font-family: 'Bebas Neue', sans-serif; font-size: 36px; color: var(--white); line-height: 1; }
  .sh-val em { font-style: normal; font-size: 20px; color: var(--gold); }
  .sh-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 10px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gray); margin-top: 6px;
  }
  .sh-sub { font-size: 12px; font-weight: 300; color: rgba(245,240,232,0.3); margin-top: 4px; }

  /* ── MINI CTA ── */
  .mini-cta {
    padding: 80px 8vw;
    background: radial-gradient(ellipse at 50% 0%, rgba(212,43,43,0.07) 0%, transparent 60%);
    text-align: center; position: relative;
  }
  .mini-cta-eyebrow {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 5px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 20px;
  }
  .mini-cta-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(36px, 6vw, 72px); line-height: 0.9;
    letter-spacing: -1px; margin-bottom: 36px;
  }
  .mini-cta-title span { color: transparent; -webkit-text-stroke: 1px rgba(245,240,232,0.2); }
  .cta-actions { display: flex; gap: 16px; justify-content: center; flex-wrap: wrap; }
  .btn-primary {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 4px; text-transform: uppercase; color: var(--dark);
    background: var(--gold); padding: 14px 36px; text-decoration: none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: background 0.3s, transform 0.2s; display: inline-block;
  }
  .btn-primary:hover { background: var(--gold-light); transform: translateY(-2px); }
  .btn-ghost {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 4px; text-transform: uppercase; color: var(--white);
    background: transparent; border: 1px solid rgba(245,240,232,0.2);
    padding: 13px 36px; text-decoration: none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: border-color 0.3s, color 0.3s, transform 0.2s; display: inline-block;
  }
  .btn-ghost:hover { border-color: var(--gold); color: var(--gold); transform: translateY(-2px); }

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

  /* ── REVEAL ── */
  .reveal { opacity: 0; transform: translateY(40px); transition: opacity 0.7s ease, transform 0.7s ease; }
  .reveal.visible { opacity: 1; transform: translateY(0); }

  /* ── NO RESULTS ── */
  .no-results { grid-column: 1 / -1; padding: 80px 0; text-align: center; display: none; }
  .no-results.show { display: block; }
  .no-results-icon { font-size: 48px; opacity: 0.2; margin-bottom: 20px; }
  .no-results h3 { font-family: 'Bebas Neue', sans-serif; font-size: 36px; color: rgba(245,240,232,0.3); letter-spacing: 3px; }
  .no-results p { font-size: 14px; color: var(--gray); margin-top: 8px; }

  /* ══════ RESPONSIVE ══════ */
  @media (max-width: 1024px) {
    nav { padding: 0 32px; }
    .nav-links li:nth-child(n+4) { display: none; }
    .cards-grid { grid-template-columns: repeat(2, 1fr); }
    .spec-highlight { grid-template-columns: repeat(2, 1fr); }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 40px; }
    .footer-brand { grid-column: 1 / -1; }
  }

  @media (max-width: 768px) {
    body { cursor: auto; }
    nav { padding: 0 20px; height: 68px; }
    .nav-logo { font-size: 24px; letter-spacing: 5px; }
    .nav-links, .nav-cta { display: none; }
    .nav-hamburger { display: flex; }
    .mobile-menu { display: flex; }

    .page-hero { height: auto; min-height: 280px; padding-top: 68px; padding-bottom: 20px; }
    .page-hero-content { padding: 36px 20px 0; }
    .page-hero-title { font-size: clamp(56px, 16vw, 80px); }
    .page-hero-count { display: none; }

    .filter-section { padding: 28px 20px; }
    .filter-tabs { gap: 6px; }
    .filter-tab { font-size: 11px; padding: 7px 14px; letter-spacing: 2px; }
    .sort-wrap { display: none; }

    .models-section { padding: 40px 20px 80px; }
    .cards-grid { grid-template-columns: 1fr; gap: 4px; }
    .cards-grid.view-list .model-card { flex-direction: column; height: auto; }
    .cards-grid.view-list .car-scene { width: 100%; height: 220px; }
    .cards-grid.view-list .model-info { padding: 20px; }
    .cards-grid.view-list .model-price { padding: 0 20px 20px; margin-left: 0; }
    .cards-grid.view-list .model-name { font-size: 28px; }

    .featured-banner { height: auto; flex-direction: column; }
    .featured-banner .car-scene { position: relative; height: 260px; width: 100%; }
    .featured-banner .car-img { object-position: center center; }
    .featured-banner .model-overlay { background: linear-gradient(to top, rgba(8,8,8,0.95) 0%, transparent 60%); }
    .featured-banner .model-info { max-width: 100%; padding: 28px 20px 24px; position: relative; }
    .featured-banner .model-name { font-size: 36px; }
    .featured-banner .model-specs { opacity: 1; }
    .featured-banner .model-cta { margin-top: 20px; }

    .model-specs { opacity: 1 !important; transform: translateY(0) !important; }
    .model-price { opacity: 1 !important; transform: translateY(0) !important; }
    .model-cta { opacity: 1 !important; transform: translateY(0) !important; }

    .spec-highlight { grid-template-columns: 1fr 1fr; padding: 32px 20px; }
    .sh-item { padding: 20px 16px; border-right: none; border-bottom: 1px solid rgba(255,255,255,0.04); }

    .mini-cta { padding: 60px 20px; }
    .cta-actions { flex-direction: column; align-items: center; }
    .btn-primary, .btn-ghost { width: 100%; max-width: 300px; text-align: center; }

    footer { padding: 40px 20px 28px; }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 28px; padding-bottom: 32px; }
    .footer-brand { grid-column: 1 / -1; }
    .footer-bottom { flex-direction: column; gap: 16px; text-align: center; }
    .view-toggle { display: none; }
  }

  @media (max-width: 480px) {
    .filter-tabs { gap: 4px; }
    .filter-tab { font-size: 10px; padding: 6px 12px; }
    .spec-highlight { grid-template-columns: 1fr; }
    .sh-item { border-right: none; border-bottom: 1px solid rgba(255,255,255,0.04); }
    .footer-top { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>

<div class="cursor" id="cursor"></div>
<div class="cursor-ring" id="cursorRing"></div>

<!-- Mobile Menu -->
<div class="mobile-menu" id="mobileMenu">
  <?php foreach ($nav_links as $link): ?>
    <?php if ($link['is_cta']): ?>
      <a href="<?= htmlspecialchars($link['href']) ?>" class="mobile-cta" onclick="closeMobileMenu()">
        <?= htmlspecialchars($link['label']) ?>
      </a>
    <?php else: ?>
      <a href="<?= htmlspecialchars($link['href']) ?>"
         class="<?= $link['label'] === 'Models' ? 'active' : '' ?>"
         onclick="closeMobileMenu()">
        <?= htmlspecialchars($link['label']) ?>
      </a>
    <?php endif; ?>
  <?php endforeach; ?>
</div>

<!-- NAV -->
<nav>
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    <?= htmlspecialchars($company['name']) ?>
  </a>
  <ul class="nav-links">
    <?php foreach ($nav_links as $link): if ($link['is_cta']) continue; ?>
      <li>
        <a href="<?= htmlspecialchars($link['href']) ?>"
           class="<?= $link['label'] === 'Models' ? 'active' : '' ?>">
          <?= htmlspecialchars($link['label']) ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php foreach ($nav_links as $link): if (!$link['is_cta']) continue; ?>
    <a href="<?= htmlspecialchars($link['href']) ?>" class="nav-cta">
      <?= htmlspecialchars($link['label']) ?>
    </a>
  <?php endforeach; ?>
  <button class="nav-hamburger" id="hamburger" aria-label="Menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- PAGE HERO -->
<section class="page-hero">
  <div class="page-hero-bg"></div>
  <div class="page-hero-grid"></div>
  <div class="page-hero-line"></div>
  <div class="page-hero-content">
    <div class="breadcrumb">
      <a href="index.php">Home</a> / <span>Models</span>
    </div>
    <h1 class="page-hero-title">
      THE<br><span>COLLECTION</span>
    </h1>
    <div class="page-hero-sub">
      <?= $total_models ?> extraordinary machine<?= $total_models !== 1 ? 's' : '' ?> · Born from speed
    </div>
  </div>
  <div class="page-hero-count"><?= $model_count_str ?></div>
</section>

<!-- MARQUEE — dynamically duplicated for seamless loop -->
<div class="marquee-strip">
  <div class="marquee-track">
    <?php
      // Two full passes for seamless CSS marquee
      for ($pass = 0; $pass < 2; $pass++):
        foreach ($models as $m): ?>
          <span><?= htmlspecialchars($m['model_name']) ?></span>
        <?php endforeach;
      endfor;
    ?>
  </div>
</div>

<!-- FLEET HIGHLIGHTS — pulled from DB -->
<div class="spec-highlight">
  <div class="sh-item">
    <svg class="sh-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
      <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>
    </svg>
    <div class="sh-val"><?= number_format((int)$fleet['max_power'], 0, '.', ',') ?><em>hp</em></div>
    <div class="sh-label">Peak Output</div>
    <div class="sh-sub"><?= htmlspecialchars($max_power_model) ?></div>
  </div>
  <div class="sh-item">
    <svg class="sh-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
      <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
    </svg>
    <div class="sh-val"><?= rtrim(rtrim((string)$fleet['fastest_0_100'], '0'), '.') ?><em>s</em></div>
    <div class="sh-label">Fastest 0–100</div>
    <div class="sh-sub"><?= htmlspecialchars($fastest_model) ?></div>
  </div>
  <div class="sh-item">
    <svg class="sh-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
      <path d="M12 2a10 10 0 1 0 0 20A10 10 0 0 0 12 2z"/><path d="M12 8v4l3 3"/>
    </svg>
    <div class="sh-val"><?= (int)$fleet['top_speed'] ?><em>km/h</em></div>
    <div class="sh-label">Top Speed</div>
    <div class="sh-sub"><?= htmlspecialchars($top_speed_model) ?></div>
  </div>
  <div class="sh-item">
    <svg class="sh-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
      <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
    </svg>
    <div class="sh-val"><?= $heritage_years ?><em>yrs</em></div>
    <div class="sh-label">Racing Heritage</div>
    <div class="sh-sub">Since <?= htmlspecialchars($company['headquarters']) ?>, <?= (int)$company['founded_year'] ?></div>
  </div>
</div>

<!-- FILTER + SORT BAR -->
<div class="filter-section">
  <div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
    <div class="filter-label">Filter by</div>
    <div class="filter-tabs">
      <button class="filter-tab active" data-filter="all">All Models</button>
      <?php foreach ($categories as $cat): ?>
        <button class="filter-tab" data-filter="<?= htmlspecialchars($cat['slug']) ?>">
          <?= htmlspecialchars($cat['label']) ?>
        </button>
      <?php endforeach; ?>
    </div>
    <div class="model-count-tag" id="countTag"><?= $total_models ?> Models</div>
  </div>
  <div style="display:flex;align-items:center;gap:20px;">
    <div class="sort-wrap">
      <div class="sort-label">Sort</div>
      <select class="sort-select" id="sortSelect">
        <option value="featured">Featured</option>
        <option value="power-desc">Highest Power</option>
        <option value="power-asc">Lowest Power</option>
        <option value="speed-asc">Fastest 0–100</option>
        <option value="price-asc">Price: Low to High</option>
        <option value="price-desc">Price: High to Low</option>
      </select>
    </div>
    <div class="view-toggle">
      <button class="view-btn active" id="gridBtn" title="Grid View" onclick="setView('grid')">
        <svg viewBox="0 0 16 16" fill="currentColor"><rect x="1" y="1" width="6" height="6"/><rect x="9" y="1" width="6" height="6"/><rect x="1" y="9" width="6" height="6"/><rect x="9" y="9" width="6" height="6"/></svg>
      </button>
      <button class="view-btn" id="listBtn" title="List View" onclick="setView('list')">
        <svg viewBox="0 0 16 16" fill="currentColor"><rect x="1" y="2" width="14" height="3"/><rect x="1" y="7" width="14" height="3"/><rect x="1" y="12" width="14" height="3"/></svg>
      </button>
    </div>
  </div>
</div>

<!-- MODELS GRID -->
<section class="models-section">
  <div class="cards-grid" id="cardsGrid">

    <?php foreach ($models as $m):
      $isFeatured = (bool)$m['is_featured'];
      $isNew      = (bool)$m['is_new'];
      $isSoldOut  = (bool)$m['is_sold_out'];
      $price_fmt  = fmt_price((float)$m['base_price_eur']);
      $power_fmt  = number_format((int)$m['power_hp'], 0, '.', ',');
      $speed_fmt  = $m['accel_0_100_s'] . 's';
      $topspd_fmt = (int)$m['top_speed_kmh'] . 'km/h';

      // Split model name into line 1 / line 2 for display
      $name_parts = explode(' ', $m['model_name'], 2);
      $name_line1 = $name_parts[0];
      $name_line2 = $name_parts[1] ?? '';

      // Image paths
      $card_img = htmlspecialchars($m['card_image_path']);
      $card_alt = htmlspecialchars($m['card_image_alt']);

      // data-* attributes for JS filter + sort
      $data_attrs = 'data-category="' . htmlspecialchars($m['category_slug']) . '"'
        . ' data-power="' . (int)$m['power_hp'] . '"'
        . ' data-speed="' . (float)$m['accel_0_100_s'] . '"'
        . ' data-price="' . (int)$m['base_price_eur'] . '"';
    ?>

      <?php if ($isFeatured): ?>
        <!-- ═══ FEATURED BANNER: <?= htmlspecialchars($m['model_name']) ?> ═══ -->
        <div class="featured-banner model-card reveal" <?= $data_attrs ?>>
          <div class="car-scene">
            <img class="car-img" src="<?= $card_img ?>" alt="<?= $card_alt ?>" loading="eager">
            <div class="car-floor"></div>
          </div>
          <div class="model-overlay"></div>
          <div class="model-info">
            <div class="featured-label">Flagship Model · <?= (int)$m['model_year'] ?></div>
            <div class="model-type"><?= htmlspecialchars($m['model_type_label']) ?></div>
            <div class="model-name">
              <?= htmlspecialchars($name_line1) ?><br>
              <?= htmlspecialchars($name_line2) ?>
            </div>
            <div class="model-tagline"><?= htmlspecialchars($m['tagline']) ?></div>
            <div class="model-specs">
              <div>
                <div class="model-spec-v"><?= $power_fmt ?>hp</div>
                <div class="model-spec-l">Power</div>
              </div>
              <div>
                <div class="model-spec-v"><?= $speed_fmt ?></div>
                <div class="model-spec-l">0–100</div>
              </div>
              <div>
                <div class="model-spec-v"><?= $topspd_fmt ?></div>
                <div class="model-spec-l">Top Speed</div>
              </div>
              <?php if ($m['max_rpm']): ?>
              <div>
                <div class="model-spec-v"><?= number_format((int)$m['max_rpm'], 0, '.', ',') ?></div>
                <div class="model-spec-l">Max RPM</div>
              </div>
              <?php endif; ?>
            </div>
            <a href="velossa-buy.php?id=<?= (int)$m['id'] ?>" class="model-cta"><?= htmlspecialchars($m['cta_label']) ?></a>
          </div>
          <?php if ($isNew): ?>
            <div class="new-badge">New <?= (int)$m['model_year'] ?></div>
          <?php endif; ?>
          <div class="model-price">
            <div class="price-from">From</div>
            <div class="price-val"><?= $price_fmt ?></div>
          </div>
        </div>

      <?php else: ?>
        <!-- <?= htmlspecialchars($m['model_name']) ?> -->
        <div class="model-card reveal" <?= $data_attrs ?>>
          <div class="car-scene">
            <img class="car-img" src="<?= $card_img ?>" alt="<?= $card_alt ?>" loading="lazy">
            <div class="car-floor"></div>
          </div>
          <div class="model-overlay"></div>
          <div class="model-info">
            <div class="model-type"><?= htmlspecialchars($m['model_type_label']) ?></div>
            <div class="model-name">
              <?= htmlspecialchars($name_line1) ?><br>
              <?= htmlspecialchars($name_line2) ?>
            </div>
            <div class="model-tagline"><?= htmlspecialchars($m['tagline']) ?></div>
            <div class="model-specs">
              <div>
                <div class="model-spec-v"><?= $power_fmt ?>hp</div>
                <div class="model-spec-l">Power</div>
              </div>
              <div>
                <div class="model-spec-v"><?= $speed_fmt ?></div>
                <div class="model-spec-l">0–100</div>
              </div>
              <div>
                <div class="model-spec-v"><?= $topspd_fmt ?></div>
                <div class="model-spec-l">Top Speed</div>
              </div>
            </div>
          </div>

          <?php if ($isNew): ?>
            <div class="new-badge">New <?= (int)$m['model_year'] ?></div>
          <?php endif; ?>

          <?php if ($isSoldOut): ?>
            <div class="sold-out-badge">
              <?= $m['limited_units'] ? 'Limited · ' . (int)$m['limited_units'] . ' Units' : 'Sold Out' ?>
            </div>
          <?php elseif ($m['limited_units']): ?>
            <div class="sold-out-badge">Limited · <?= (int)$m['limited_units'] ?> Units</div>
          <?php endif; ?>

          <div class="model-price">
            <div class="price-from">From</div>
            <div class="price-val"><?= $price_fmt ?></div>
          </div>
          <a href="velossa-buy.php?id=<?= (int)$m['id'] ?>" class="model-cta"><?= htmlspecialchars($m['cta_label']) ?></a>
        </div>
      <?php endif; ?>

    <?php endforeach; ?>

    <div class="no-results" id="noResults">
      <div class="no-results-icon">◆</div>
      <h3>No Models Found</h3>
      <p>Try a different filter to explore our lineup.</p>
    </div>

  </div>
</section>

<!-- MINI CTA -->
<section class="mini-cta">
  <div class="mini-cta-eyebrow">Your Legend Awaits</div>
  <h2 class="mini-cta-title reveal">
    CONFIGURE<br><span>YOUR <?= htmlspecialchars($company['name']) ?></span>
  </h2>
  <div class="cta-actions reveal">
    <a href="index.php" class="btn-primary">Open Homepage</a>
    <a href="car.html" class="btn-ghost">Book a Test Drive</a>
  </div>
</section>

<!-- FOOTER -->
<footer>
  <div class="footer-top">
    <div class="footer-brand">
      <span class="footer-logo"><?= htmlspecialchars($company['name']) ?></span>
      <p><?= htmlspecialchars($company['description']) ?></p>
    </div>
    <?php
      // Group footer links by column_id
      $grouped = [];
      foreach ($footer_links_all as $fl) {
          $grouped[$fl['column_id']][] = $fl;
      }
      foreach ($footer_cols as $col):
    ?>
    <div class="footer-col">
      <h4><?= htmlspecialchars($col['heading']) ?></h4>
      <ul>
        <?php foreach ($grouped[$col['id']] ?? [] as $fl): ?>
          <li><a href="<?= htmlspecialchars($fl['href']) ?>"><?= htmlspecialchars($fl['label']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="footer-bottom">
    <div class="footer-copy">© <?= date('Y') ?> <?= htmlspecialchars($company['legal_name']) ?> — All Rights Reserved</div>
    <div class="footer-social">
      <?php foreach ($social_links as $sl): ?>
        <a href="<?= htmlspecialchars($sl['url']) ?>" class="social-link">
          <?= htmlspecialchars($sl['platform']) ?>
        </a>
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
      mx = e.clientX; my = e.clientY;
      cursor.style.left = mx + 'px'; cursor.style.top = my + 'px';
    });
    (function tick() {
      rx += (mx - rx) * 0.12; ry += (my - ry) * 0.12;
      ring.style.left = rx + 'px'; ring.style.top = ry + 'px';
      requestAnimationFrame(tick);
    })();
    document.querySelectorAll('a, button, .model-card, .filter-tab, .view-btn').forEach(el => {
      el.addEventListener('mouseenter', () => { cursor.classList.add('hover'); ring.classList.add('hover'); });
      el.addEventListener('mouseleave', () => { cursor.classList.remove('hover'); ring.classList.remove('hover'); });
    });
  }

  /* ── Hamburger ── */
  const hamburger  = document.getElementById('hamburger');
  const mobileMenu = document.getElementById('mobileMenu');
  hamburger.addEventListener('click', () => {
    const open = mobileMenu.classList.toggle('open');
    hamburger.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
  });
  function closeMobileMenu() {
    mobileMenu.classList.remove('open'); hamburger.classList.remove('open');
    document.body.style.overflow = '';
  }
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMobileMenu(); });

  /* ── Reveal on scroll ── */
  const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach((entry, i) => {
      if (entry.isIntersecting) {
        setTimeout(() => entry.target.classList.add('visible'), i * 90);
        revealObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08 });
  document.querySelectorAll('.reveal').forEach(el => revealObserver.observe(el));

  /* ── Filter Logic ── */
  const filterTabs = document.querySelectorAll('.filter-tab');
  const cards      = document.querySelectorAll('.cards-grid .model-card');
  const countTag   = document.getElementById('countTag');
  const noResults  = document.getElementById('noResults');
  let currentFilter = 'all';

  function applyFilter(filter) {
    currentFilter = filter;
    let visible = 0;
    cards.forEach(card => {
      const cat  = card.dataset.category;
      const show = filter === 'all' || cat === filter;
      card.classList.toggle('hidden', !show);
      if (show) visible++;
    });
    countTag.textContent = visible + ' Model' + (visible !== 1 ? 's' : '');
    noResults.classList.toggle('show', visible === 0);
  }

  filterTabs.forEach(tab => {
    tab.addEventListener('click', () => {
      filterTabs.forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      applyFilter(tab.dataset.filter);
    });
  });

  /* ── Sort Logic ── */
  const sortSelect = document.getElementById('sortSelect');
  const cardsGrid  = document.getElementById('cardsGrid');

  sortSelect && sortSelect.addEventListener('change', () => {
    const val     = sortSelect.value;
    const cardArr = [...cards].filter(c => !c.classList.contains('no-results'));
    cardArr.sort((a, b) => {
      if (val === 'power-desc')  return +b.dataset.power - +a.dataset.power;
      if (val === 'power-asc')   return +a.dataset.power - +b.dataset.power;
      if (val === 'speed-asc')   return +a.dataset.speed - +b.dataset.speed;
      if (val === 'price-asc')   return +a.dataset.price - +b.dataset.price;
      if (val === 'price-desc')  return +b.dataset.price - +a.dataset.price;
      return 0;
    });
    cardArr.forEach(c => cardsGrid.appendChild(c));
    cardsGrid.appendChild(noResults);
  });

  /* ── View Toggle ── */
  function setView(mode) {
    cardsGrid.classList.toggle('view-list', mode === 'list');
    document.getElementById('gridBtn').classList.toggle('active', mode === 'grid');
    document.getElementById('listBtn').classList.toggle('active', mode === 'list');
  }
</script>
</body>
</html>