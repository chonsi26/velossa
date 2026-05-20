<?php
// Database configuration
$host = 'localhost';
$dbname = 'velossa_db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// ========== FETCH DYNAMIC DATA ==========

// Hero counters from motorsport_stats
$heroStats = $pdo->query("SELECT stat_label, stat_value FROM motorsport_stats ORDER BY id")->fetchAll();

// Championship titles (trophy cabinet)
$trophies = $pdo->query("SELECT series, count, description, icon_emoji FROM championship_titles ORDER BY sort_order")->fetchAll();

// Racing timeline milestones
$timeline = $pdo->query("SELECT year, title, detail, badge_text, badge_style FROM racing_timeline ORDER BY sort_order")->fetchAll();

// Race cars
$raceCars = $pdo->query("
    SELECT rc.id, rc.car_code, rc.car_name, rc.class_tag, rc.race_number, rc.eyebrow, rc.description, rc.programme
    FROM racing_cars rc
    ORDER BY rc.id
")->fetchAll();

// Car specs for each race car
$carSpecs = [];
foreach ($raceCars as $car) {
    $specs = $pdo->prepare("SELECT spec_key, spec_value, unit FROM racing_car_specs WHERE racing_car_id = ? ORDER BY sort_order");
    $specs->execute([$car['id']]);
    $carSpecs[$car['id']] = $specs->fetchAll();
}

// Drivers
$drivers = $pdo->query("
    SELECT id, car_number, first_name, last_name, nationality, flag_emoji, initials, role, biography
    FROM drivers
    ORDER BY car_number
")->fetchAll();

// Driver stats
$driverStats = [];
foreach ($drivers as $driver) {
    $stats = $pdo->prepare("SELECT stat_value, stat_label FROM driver_stats WHERE driver_id = ? ORDER BY sort_order");
    $stats->execute([$driver['id']]);
    $driverStats[$driver['id']] = $stats->fetchAll();
}

// Race calendar with results
$calendar = $pdo->query("
    SELECT rc.round, rc.race_date, rc.race_name, rc.circuit, rc.series_class, rr.result_type, rr.position
    FROM race_calendar rc
    JOIN race_results rr ON rr.calendar_id = rc.id
    ORDER BY rc.sort_order
")->fetchAll();

// Telemetry data
$telemetry = $pdo->query("SELECT id, rpm, speed_kmh, hybrid_kw, best_lap_time FROM telemetry_data LIMIT 1")->fetch();
$lapComparisons = [];
$sectors = [];
if ($telemetry) {
    $lapComparisons = $pdo->prepare("SELECT entry_label, lap_time, bar_width_pct, entry_type FROM lap_time_comparisons WHERE telemetry_id = ? ORDER BY sort_order");
    $lapComparisons->execute([$telemetry['id']]);
    $lapComparisons = $lapComparisons->fetchAll();
    
    $sectors = $pdo->prepare("SELECT sector_name, sector_time, delta_vs_p2, is_faster FROM sector_analysis WHERE telemetry_id = ? ORDER BY sort_order");
    $sectors->execute([$telemetry['id']]);
    $sectors = $sectors->fetchAll();
}

// Academy tiers
$academyTiers = $pdo->query("SELECT tier_icon, title, description, price_label FROM academy_tiers ORDER BY sort_order")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA — Racing</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow+Condensed:wght@300;400;600;700&family=Barlow:wght@300;400;500&display=swap" rel="stylesheet">
<style>
  :root {
    --gold: #C9A84C;
    --gold-light: #E8C96D;
    --gold-dim: rgba(201,168,76,0.15);
    --gold-glow: rgba(201,168,76,0.25);
    --red: #D42B2B;
    --red-glow: rgba(212,43,43,0.5);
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
  }
  .mobile-menu a:hover { color: var(--gold); }
  .mobile-menu .mobile-cta {
    margin-top: 24px; background: var(--gold); color: var(--dark);
    font-size: 14px; letter-spacing: 4px; padding: 14px 40px;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    border-bottom: none; width: auto;
    font-family: 'Barlow Condensed', sans-serif; text-transform: uppercase;
  }

  /* ── REVEAL ANIMATIONS ── */
  .reveal {
    opacity: 0; transform: translateY(40px);
    transition: opacity .9s cubic-bezier(.16,1,.3,1), transform .9s cubic-bezier(.16,1,.3,1);
  }
  .reveal.visible { opacity: 1; transform: none; }
  .reveal-left {
    opacity: 0; transform: translateX(-50px);
    transition: opacity .9s cubic-bezier(.16,1,.3,1), transform .9s cubic-bezier(.16,1,.3,1);
  }
  .reveal-left.visible { opacity: 1; transform: none; }
  .reveal-right {
    opacity: 0; transform: translateX(50px);
    transition: opacity .9s cubic-bezier(.16,1,.3,1), transform .9s cubic-bezier(.16,1,.3,1);
  }
  .reveal-right.visible { opacity: 1; transform: none; }

  @keyframes fadeUp {
    from { opacity:0; transform: translateY(30px); }
    to   { opacity:1; transform: translateY(0); }
  }
  @keyframes fadeIn { from { opacity:0; } to { opacity:1; } }

  /* ══════════════════════════════
     HERO
  ══════════════════════════════ */
  #hero-racing {
    height: 100vh; min-height: 640px;
    position: relative; display: flex; align-items: center; justify-content: center;
    overflow: hidden; text-align: center; flex-direction: column;
  }
  .hero-bg-race {
    position: absolute; inset: 0;
    background:
      radial-gradient(ellipse 100% 70% at 50% 55%, rgba(212,43,43,.13) 0%, transparent 55%),
      radial-gradient(ellipse 50% 40% at 50% 100%, rgba(201,168,76,.06) 0%, transparent 50%),
      linear-gradient(160deg, #050505 0%, #0a0606 50%, #080808 100%);
  }
  .hero-scanlines {
    position: absolute; inset:0; pointer-events:none;
    background: repeating-linear-gradient(
      0deg, transparent, transparent 3px,
      rgba(0,0,0,.10) 3px, rgba(0,0,0,.10) 4px
    );
    opacity: .35;
  }
  .hero-grid-r {
    position: absolute; inset:0; opacity:.025;
    background-image:
      linear-gradient(rgba(245,240,232,1) 1px, transparent 1px),
      linear-gradient(90deg, rgba(245,240,232,1) 1px, transparent 1px);
    background-size: 80px 80px;
    transform: perspective(800px) rotateX(60deg) translateY(30%);
    transform-origin: bottom;
  }
  .hero-rays {
    position: absolute; inset:0; pointer-events:none;
    background: repeating-conic-gradient(from 0deg at 50% 110%,
      transparent 0deg, transparent 7deg,
      rgba(212,43,43,.022) 7deg, rgba(212,43,43,.022) 8deg
    );
    opacity: .8;
  }
  .hero-checker-stripe {
    position: absolute; top: 0; left: 0; right: 0; height: 4px;
    background: repeating-linear-gradient(
      90deg,
      var(--red) 0px, var(--red) 20px,
      transparent 20px, transparent 40px
    );
    opacity: .6;
    animation: fadeIn 1s .2s both;
  }
  .hero-ghost-text {
    position: absolute;
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(140px, 30vw, 440px);
    color: transparent;
    -webkit-text-stroke: 1px rgba(212,43,43,.04);
    letter-spacing: -8px;
    top: 50%; left: 50%; transform: translate(-50%, -50%);
    pointer-events: none; white-space: nowrap; user-select: none;
    animation: driftIn 2s .1s cubic-bezier(.16,1,.3,1) both;
  }
  @keyframes driftIn {
    from { opacity:0; transform: translate(-50%,-46%) scale(.94); }
    to   { opacity:1; transform: translate(-50%,-50%) scale(1); }
  }
  .hero-content-r {
    position: relative; z-index:10;
    display: flex; flex-direction: column; align-items: center;
    margin-bottom: 280px;
  }
  .hero-eyebrow-r {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 8px; text-transform: uppercase; color: var(--red);
    display: flex; align-items: center; gap: 16px; margin-bottom: 28px;
    animation: fadeUp .9s .3s both;
  }
  .hero-eyebrow-r::before, .hero-eyebrow-r::after {
    content:''; height:1px; width: 50px; background: var(--red);
  }
  .hero-title-r {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(80px, 18vw, 220px);
    line-height: .88;
    letter-spacing: 4px;
    color: var(--white);
    animation: fadeUp .9s .5s both;
  }
  .hero-title-r em {
    font-style: normal;
    color: transparent;
    -webkit-text-stroke: 2px var(--red);
    display: block;
    text-shadow: 0 0 100px rgba(212,43,43,.5);
  }
  .hero-sub-r {
    margin-top: 24px;
    font-family: 'Barlow Condensed', sans-serif; font-size: 16px;
    letter-spacing: 4px; text-transform: uppercase;
    color: rgba(245,240,232,.45);
    animation: fadeUp .9s .7s both;
  }

  /* Hero stats strip */
  .hero-stats-strip {
    position: absolute; bottom: 0; left: 0; right: 0;
    display: grid; grid-template-columns: repeat(4, 1fr);
    border-top: 1px solid rgba(201,168,76,.10);
    animation: fadeIn 1.2s 1s both;
  }
  .hss-item {
    padding: 28px 40px;
    border-right: 1px solid rgba(201,168,76,.07);
    display: flex; flex-direction: column; gap: 4px;
    background: rgba(8,8,8,.65); backdrop-filter: blur(10px);
    position: relative; overflow: hidden; transition: background .3s;
  }
  .hss-item:last-child { border-right: none; }
  .hss-item::before {
    content:''; position:absolute; left:0; top:0;
    width: 3px; height: 0; background: var(--red);
    transition: height .4s ease;
  }
  .hss-item:hover::before { height: 100%; }
  .hss-item:hover { background: rgba(15,6,6,.85); }
  .hss-num {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(36px, 4vw, 52px);
    line-height: 1; color: var(--white); letter-spacing: 2px;
  }
  .hss-num span { font-size: .55em; color: var(--gold); margin-left: 2px; }
  .hss-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 3px; text-transform: uppercase; color: var(--gray);
  }
  .hss-desc { font-size: 12px; color: rgba(245,240,232,.3); margin-top: 2px; }

  /* ── SECTION SHARED ── */
  section { padding: 120px 60px; }
  .section-eyebrow {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 6px; text-transform: uppercase;
    color: var(--gold); margin-bottom: 20px;
    display: flex; align-items: center; gap: 14px;
  }
  .section-eyebrow::after { content:''; height:1px; width:40px; background:var(--gold); opacity:.5; }
  .section-title {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(52px, 7vw, 96px);
    line-height: .9; letter-spacing: 2px; margin-bottom: 32px;
  }
  .body-text {
    font-family: 'Barlow', sans-serif; font-weight: 300;
    font-size: 16px; line-height: 1.8;
    color: rgba(245,240,232,.65); max-width: 520px; margin-bottom: 20px;
  }
  hr.divider { border: none; border-top: 1px solid rgba(201,168,76,.12); margin: 0 60px; }

  /* ══════════════════════════════
     CHAMPIONSHIPS
  ══════════════════════════════ */
  #championships {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  #championships::before {
    content: '';
    position: absolute; top: -200px; right: -200px;
    width: 800px; height: 800px;
    background: radial-gradient(circle, rgba(212,43,43,.06) 0%, transparent 65%);
    pointer-events: none;
  }
  .champ-layout { max-width: 1400px; margin: 0 auto; }
  .champ-header {
    display: grid; grid-template-columns: 1fr 1fr; gap: 80px;
    margin-bottom: 80px; align-items: end;
  }
  .champ-intro { font-size: 16px; line-height: 1.8; color: rgba(245,240,232,.6); font-weight: 300; }

  /* Trophy row */
  .trophy-row {
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 2px;
  }
  .trophy-card {
    background: rgba(255,255,255,.02);
    border: 1px solid rgba(255,255,255,.04);
    padding: 40px 28px;
    position: relative; overflow: hidden;
    transition: background .35s, border-color .35s, transform .35s;
    cursor: default;
  }
  .trophy-card:hover { background: rgba(255,255,255,.05); border-color: rgba(201,168,76,.2); transform: translateY(-6px); }
  .trophy-card::before {
    content:''; position:absolute; top:0; left:0; right:0; height:2px;
    background: linear-gradient(90deg, var(--red), transparent);
    transform: scaleX(0); transform-origin: left; transition: transform .4s;
  }
  .trophy-card:hover::before { transform: scaleX(1); }
  .tc-icon {
    font-size: 36px; margin-bottom: 20px;
    display: block; line-height: 1;
    filter: drop-shadow(0 0 16px rgba(212,43,43,.35));
  }
  .tc-count {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(56px, 6vw, 80px);
    line-height: 1; color: var(--white); letter-spacing: 2px;
    margin-bottom: 4px;
  }
  .tc-count em { font-style:normal; color: var(--gold); font-size: .45em; margin-left: 3px; }
  .tc-series {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 3px; text-transform: uppercase; color: var(--gray);
    margin-bottom: 12px;
  }
  .tc-desc { font-size: 12px; line-height: 1.7; color: rgba(245,240,232,.35); }

  /* Championships timeline */
  .champ-timeline { margin-top: 80px; }
  .ct-label {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--gold); margin-bottom: 32px;
  }
  .ct-track {
    position: relative; padding: 0 0 0 2px;
    border-left: 2px solid rgba(212,43,43,.25);
  }
  .ct-item {
    display: flex; gap: 40px; padding: 28px 0 28px 48px;
    position: relative;
    border-bottom: 1px solid rgba(245,240,232,.04);
    transition: border-color .3s;
  }
  .ct-item:hover { border-bottom-color: rgba(201,168,76,.15); }
  .ct-item::before {
    content:'';
    position: absolute; left: -7px; top: 36px;
    width: 12px; height: 12px; border-radius: 50%;
    background: var(--dark-2);
    border: 2px solid rgba(212,43,43,.5);
    transition: border-color .3s, box-shadow .3s;
  }
  .ct-item:hover::before { border-color: var(--red); box-shadow: 0 0 14px rgba(212,43,43,.5); }
  .ct-year {
    font-family: 'Bebas Neue'; font-size: 28px; letter-spacing: 2px;
    color: var(--red); line-height: 1; flex-shrink: 0; width: 70px;
  }
  .ct-body {}
  .ct-title {
    font-family: 'Barlow Condensed'; font-size: 14px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--white); margin-bottom: 4px;
  }
  .ct-detail { font-size: 13px; color: rgba(245,240,232,.45); line-height: 1.6; }
  .ct-badge {
    margin-left: auto; align-self: center; flex-shrink: 0;
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 2px;
    text-transform: uppercase; padding: 4px 12px;
    background: rgba(212,43,43,.12); border: 1px solid rgba(212,43,43,.3);
    color: var(--red);
    clip-path: polygon(6px 0%, 100% 0%, calc(100% - 6px) 100%, 0% 100%);
  }
  .ct-badge.gold-badge {
    background: rgba(201,168,76,.10); border-color: rgba(201,168,76,.3); color: var(--gold);
  }

  /* ══════════════════════════════
     RACE CARS
  ══════════════════════════════ */
  #race-cars {
    position: relative; overflow: hidden;
  }
  #race-cars::after {
    content: 'GT';
    position: absolute; right: -40px; top: 50%; transform: translateY(-50%);
    font-family: 'Bebas Neue'; font-size: 400px;
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,.02);
    pointer-events:none; letter-spacing: -10px;
  }
  .rcars-layout { max-width: 1400px; margin: 0 auto; }
  .rcars-grid {
    display: grid; grid-template-columns: 1fr 1fr; gap: 2px;
    margin-top: 64px;
  }
  .rcar-card {
    position: relative; overflow: hidden;
    background: rgba(255,255,255,.015);
    border: 1px solid rgba(255,255,255,.05);
    padding: 0;
    transition: border-color .4s;
  }
  .rcar-card:hover { border-color: rgba(201,168,76,.2); }
  .rcar-img-area {
    position: relative; aspect-ratio: 16/9;
    background: radial-gradient(ellipse 80% 60% at 50% 60%, rgba(212,43,43,.08) 0%, transparent 70%),
                var(--dark-3);
    display: flex; align-items: center; justify-content: center;
    overflow: hidden;
  }
  .rcar-svg-wrap {
    width: 85%; opacity: .9;
    filter: drop-shadow(0 0 40px rgba(212,43,43,.25));
    transition: transform .5s cubic-bezier(.16,1,.3,1), filter .5s;
  }
  .rcar-card:hover .rcar-svg-wrap {
    transform: scale(1.04) translateX(6px);
    filter: drop-shadow(0 0 60px rgba(212,43,43,.4));
  }
  .rcar-class-tag {
    position: absolute; top: 20px; left: 20px;
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 3px;
    text-transform: uppercase; padding: 5px 14px;
    background: var(--red); color: var(--white);
    clip-path: polygon(6px 0%, 100% 0%, calc(100% - 6px) 100%, 0% 100%);
  }
  .rcar-num-tag {
    position: absolute; bottom: 20px; right: 20px;
    font-family: 'Bebas Neue'; font-size: 80px; letter-spacing: -2px;
    color: rgba(245,240,232,.06); line-height: 1;
    pointer-events: none; user-select: none;
  }
  .rcar-info { padding: 36px 36px 40px; }
  .rcar-eyebrow {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--red); margin-bottom: 10px;
  }
  .rcar-name {
    font-family: 'Bebas Neue'; font-size: clamp(32px, 4vw, 48px);
    letter-spacing: 2px; color: var(--white); margin-bottom: 12px; line-height: 1;
  }
  .rcar-desc { font-size: 13px; line-height: 1.75; color: rgba(245,240,232,.5); margin-bottom: 24px; }
  .rcar-specs {
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px;
    border-top: 1px solid rgba(245,240,232,.05); padding-top: 24px;
  }
  .rsp-item {}
  .rsp-val {
    font-family: 'Bebas Neue'; font-size: 28px; letter-spacing: 1px;
    color: var(--white); line-height: 1;
  }
  .rsp-val em { font-style:normal; color: var(--gold); font-size: .55em; margin-left: 2px; }
  .rsp-key {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--gray); margin-top: 2px;
  }

  /* ══════════════════════════════
     DRIVER LINEUP
  ══════════════════════════════ */
  #drivers {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  #drivers::before {
    content:'';
    position: absolute; bottom: -200px; left: -100px;
    width: 700px; height: 700px;
    background: radial-gradient(circle, rgba(201,168,76,.04) 0%, transparent 65%);
    pointer-events: none;
  }
  .drivers-layout { max-width: 1400px; margin: 0 auto; }
  .drivers-header {
    display: grid; grid-template-columns: 1fr 1fr; gap: 80px;
    margin-bottom: 72px; align-items: end;
  }
  .drivers-grid {
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 2px;
  }
  .driver-card {
    position: relative; overflow: hidden;
    background: rgba(255,255,255,.02);
    border: 1px solid rgba(255,255,255,.04);
    transition: background .35s, border-color .35s, transform .35s;
    cursor: default;
  }
  .driver-card:hover { background: rgba(255,255,255,.05); border-color: rgba(201,168,76,.2); transform: translateY(-6px); }
  .driver-card::after {
    content:'';
    position: absolute; top:0; left:0; right:0; height: 3px;
    background: linear-gradient(90deg, var(--red), var(--gold));
    transform: scaleX(0); transform-origin: left; transition: transform .4s;
  }
  .driver-card:hover::after { transform: scaleX(1); }
  .driver-num-bg {
    position: absolute; bottom: -10px; right: -10px;
    font-family: 'Bebas Neue'; font-size: 100px;
    color: rgba(245,240,232,.035); line-height:1;
    pointer-events:none; user-select:none; letter-spacing:-4px;
  }
  .driver-avatar {
    width: 80px; height: 80px; border-radius: 50%;
    margin: 40px auto 0;
    background: rgba(212,43,43,.08);
    border: 2px solid rgba(201,168,76,.2);
    display: flex; align-items: center; justify-content: center;
    font-family: 'Bebas Neue'; font-size: 28px; color: var(--gold);
    position: relative; z-index:1;
  }
  .driver-info { padding: 20px 24px 36px; text-align: center; position: relative; z-index:1; }
  .driver-flag { font-size: 18px; margin-bottom: 6px; display: block; }
  .driver-name {
    font-family: 'Bebas Neue'; font-size: 24px; letter-spacing: 2px;
    color: var(--white); line-height: 1; margin-bottom: 6px;
  }
  .driver-role {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--red); margin-bottom: 14px;
  }
  .driver-bio { font-size: 12px; line-height: 1.7; color: rgba(245,240,232,.4); margin-bottom: 20px; }
  .driver-stats {
    display: grid; grid-template-columns: 1fr 1fr; gap: 1px;
    background: rgba(245,240,232,.04);
  }
  .ds-item {
    background: var(--dark-2); padding: 10px 8px; text-align:center;
  }
  .ds-val {
    font-family: 'Bebas Neue'; font-size: 22px; letter-spacing: 1px;
    color: var(--white); line-height: 1;
  }
  .ds-val em { font-style:normal; color: var(--gold); font-size: .6em; }
  .ds-key {
    font-family: 'Barlow Condensed'; font-size: 9px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--gray);
  }

  /* ══════════════════════════════
     SEASON CALENDAR
  ══════════════════════════════ */
  #calendar {
    position: relative; overflow: hidden;
  }
  .cal-layout { max-width: 1400px; margin: 0 auto; }
  .cal-header {
    display: grid; grid-template-columns: 1fr 1fr; gap: 80px;
    margin-bottom: 64px; align-items: end;
  }

  /* ── Calendar table scroll wrapper ── */
  .cal-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }

  .cal-table { width: 100%; border-collapse: collapse; }
  .cal-table thead tr {
    border-bottom: 1px solid rgba(201,168,76,.2);
  }
  .cal-table thead th {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--gold);
    padding: 0 0 16px; text-align: left; font-weight: 400;
  }
  .cal-table thead th:last-child { text-align: right; }
  .cal-row {
    border-bottom: 1px solid rgba(245,240,232,.04);
    transition: background .25s, border-color .25s;
  }
  .cal-row:hover { background: rgba(255,255,255,.025); border-bottom-color: rgba(201,168,76,.15); }
  .cal-row td { padding: 22px 0; vertical-align: middle; }
  .cal-round {
    font-family: 'Bebas Neue'; font-size: 20px; letter-spacing: 1px;
    color: rgba(245,240,232,.25); width: 40px;
  }
  .cal-date {
    font-family: 'Barlow Condensed'; font-size: 12px; letter-spacing: 2px;
    color: var(--gray); text-transform: uppercase;
  }
  .cal-event { }
  .cal-race-name {
    font-family: 'Barlow Condensed'; font-size: 15px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--white); margin-bottom: 3px;
  }
  .cal-circuit {
    font-size: 12px; color: rgba(245,240,232,.35);
  }
  .cal-class {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--gray);
  }
  .cal-result { text-align: right; }
  .cal-result-val {
    font-family: 'Bebas Neue'; font-size: 20px; letter-spacing: 1px;
    line-height: 1;
  }
  .result-win { color: var(--gold); }
  .result-podium { color: rgba(245,240,232,.7); }
  .result-upcoming {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--red);
    padding: 4px 12px;
    border: 1px solid rgba(212,43,43,.4);
    clip-path: polygon(4px 0%, 100% 0%, calc(100% - 4px) 100%, 0% 100%);
    white-space: nowrap;
    display: inline-block;
  }
  .result-dns { color: rgba(245,240,232,.2); font-size: 14px; }

  /* ══════════════════════════════
     GT ACADEMY
  ══════════════════════════════ */
  #academy {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  #academy::before {
    content:'';
    position: absolute; top: -100px; right: -100px;
    width: 600px; height: 600px;
    background: radial-gradient(circle, rgba(201,168,76,.05) 0%, transparent 65%);
    pointer-events: none;
  }
  .academy-layout {
    max-width: 1400px; margin: 0 auto;
    display: grid; grid-template-columns: 1fr 1fr; gap: 100px;
    align-items: center;
  }
  .academy-visual {
    position: relative;
  }
  .track-frame {
    position: relative;
    border: 1px solid rgba(201,168,76,.08);
    padding: 40px;
    background: rgba(255,255,255,.01);
    clip-path: polygon(0 0, calc(100% - 24px) 0, 100% 24px, 100% 100%, 24px 100%, 0 calc(100% - 24px));
  }
  .track-frame svg { width: 100%; height: auto; }
  .academy-badge {
    position: absolute; bottom: -20px; right: -20px;
    width: 100px; height: 100px;
    border: 1px solid rgba(201,168,76,.25);
    border-radius: 50%;
    background: var(--dark-2);
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 2px;
  }
  .ab-num {
    font-family: 'Bebas Neue'; font-size: 32px; color: var(--gold); line-height: 1;
  }
  .ab-text {
    font-family: 'Barlow Condensed'; font-size: 9px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--gray);
  }

  .academy-text {}
  .academy-tiers {
    list-style: none; margin-top: 40px;
  }
  .at-item {
    display: flex; gap: 24px; padding: 24px 0;
    border-bottom: 1px solid rgba(245,240,232,.05);
    transition: border-color .3s;
  }
  .at-item:hover { border-bottom-color: rgba(201,168,76,.2); }
  .at-icon {
    width: 44px; height: 44px; flex-shrink: 0;
    border: 1px solid rgba(201,168,76,.2);
    display: flex; align-items: center; justify-content: center;
    transform: rotate(45deg); position: relative;
    transition: border-color .3s, background .3s;
  }
  .at-item:hover .at-icon { border-color: var(--gold); background: rgba(201,168,76,.06); }
  .at-icon-inner { transform: rotate(-45deg); font-size: 18px; }
  .at-body {}
  .at-title {
    font-family: 'Barlow Condensed'; font-size: 14px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--white); margin-bottom: 4px;
  }
  .at-desc { font-size: 13px; line-height: 1.7; color: rgba(245,240,232,.45); }
  .at-price {
    margin-top: 8px;
    font-family: 'Bebas Neue'; font-size: 20px; color: var(--gold); letter-spacing: 1px;
  }

  /* ══════════════════════════════
     TELEMETRY / LIVE DATA TEASER
  ══════════════════════════════ */
  #telemetry {
    position: relative; overflow: hidden;
  }
  #telemetry::before {
    content:'';
    position: absolute; inset: 0;
    background: radial-gradient(ellipse 80% 60% at 50% 50%, rgba(212,43,43,.05) 0%, transparent 65%);
    pointer-events: none;
  }
  .telem-layout { max-width: 1400px; margin: 0 auto; }
  .telem-header { text-align: center; margin-bottom: 72px; }
  .telem-header .section-eyebrow { justify-content: center; }
  .telem-header .section-eyebrow::after { display: none; }
  .telem-header .section-eyebrow::before { content:''; height:1px; width:40px; background:var(--gold); opacity:.5; }
  .telem-header .section-title { font-size: clamp(48px, 6vw, 80px); }
  .telem-header .body-text { margin: 0 auto 0; max-width: 600px; text-align: center; }

  .telem-dashboard {
    display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 2px;
    margin-bottom: 2px;
  }
  .telem-panel {
    background: rgba(255,255,255,.02);
    border: 1px solid rgba(255,255,255,.04);
    padding: 36px 32px;
    position: relative; overflow: hidden;
    transition: border-color .3s;
  }
  .telem-panel:hover { border-color: rgba(212,43,43,.2); }
  .telem-panel::before {
    content: attr(data-label);
    position: absolute; top: 16px; right: 16px;
    font-family: 'Barlow Condensed'; font-size: 9px; letter-spacing: 3px;
    text-transform: uppercase; color: rgba(245,240,232,.2);
  }
  .tp-value {
    font-family: 'Bebas Neue'; font-size: clamp(52px, 5vw, 72px);
    line-height: 1; color: var(--white); letter-spacing: 2px;
    margin-bottom: 4px;
  }
  .tp-value em { font-style:normal; color: var(--red); font-size: .45em; margin-left: 3px; }
  .tp-label {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--gray); margin-bottom: 20px;
  }
  .tp-spark {
    display: flex; align-items: flex-end; gap: 3px; height: 36px;
  }
  .ts-bar {
    flex: 1; background: rgba(212,43,43,.25); border-radius: 1px;
    transition: background .3s;
    animation: barPulse 2s ease-in-out infinite;
  }
  .tp-spark .ts-bar:nth-child(1) { height: 30%; animation-delay: 0s; }
  .tp-spark .ts-bar:nth-child(2) { height: 55%; animation-delay: .1s; }
  .tp-spark .ts-bar:nth-child(3) { height: 80%; animation-delay: .2s; }
  .tp-spark .ts-bar:nth-child(4) { height: 45%; animation-delay: .3s; }
  .tp-spark .ts-bar:nth-child(5) { height: 90%; animation-delay: .4s; }
  .tp-spark .ts-bar:nth-child(6) { height: 65%; animation-delay: .5s; }
  .tp-spark .ts-bar:nth-child(7) { height: 100%; background: var(--red); animation-delay: .6s; }
  .tp-spark .ts-bar:nth-child(8) { height: 70%; animation-delay: .7s; }
  .tp-spark .ts-bar:nth-child(9) { height: 50%; animation-delay: .8s; }
  .tp-spark .ts-bar:nth-child(10) { height: 85%; animation-delay: .9s; }
  @keyframes barPulse {
    0%,100% { opacity: .6; }
    50% { opacity: 1; }
  }
  .telem-wide {
    display: grid; grid-template-columns: 2fr 1fr; gap: 2px;
  }
  .lap-bars { display: flex; flex-direction: column; gap: 10px; margin-top: 20px; }
  .lb-row { display: flex; align-items: center; gap: 14px; }
  .lb-label {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--gray); width: 60px; flex-shrink:0;
  }
  .lb-track { flex:1; height: 4px; background: rgba(245,240,232,.04); position: relative; }
  .lb-fill {
    height: 100%; transition: width 1.8s cubic-bezier(.16,1,.3,1);
    width: 0;
  }
  .lb-fill.go { width: var(--w); }
  .lb-fill.best { background: var(--gold); }
  .lb-fill.avg  { background: rgba(201,168,76,.4); }
  .lb-fill.rival { background: rgba(245,240,232,.2); }
  .lb-time {
    font-family: 'Bebas Neue'; font-size: 18px; letter-spacing: 1px;
    color: var(--white); flex-shrink:0;
  }
  .sector-grid { display: flex; flex-direction: column; gap: 2px; margin-top: 8px; }
  .sector-row {
    display: flex; align-items: center; justify-content: space-between;
    padding: 12px 0; border-bottom: 1px solid rgba(245,240,232,.04);
  }
  .sec-name {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 2px;
    text-transform: uppercase; color: var(--gray);
  }
  .sec-time {
    font-family: 'Bebas Neue'; font-size: 20px; letter-spacing: 1px; color: var(--white);
  }
  .sec-delta {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 1px;
    color: var(--gold);
  }
  .sec-delta.neg { color: #5eb87a; }

  /* ══════════════════════════════
     CTA
  ══════════════════════════════ */
  #cta-racing {
    text-align: center; padding: 160px 60px;
    position: relative; overflow: hidden;
    background: var(--dark-2);
  }
  #cta-racing::before {
    content:'';
    position: absolute; inset:0;
    background: radial-gradient(ellipse 100% 80% at 50% 50%, rgba(212,43,43,.08) 0%, transparent 60%);
    pointer-events:none;
  }
  .cta-checker-bg {
    position: absolute; bottom: 0; left: 0; right: 0; height: 6px;
    background: repeating-linear-gradient(
      90deg,
      var(--red) 0px, var(--red) 20px,
      transparent 20px, transparent 40px
    );
    opacity: .4;
  }
  .cta-tagline-r {
    font-family: 'Barlow Condensed'; font-size: 12px; letter-spacing: 8px;
    text-transform: uppercase; color: var(--red); margin-bottom: 24px;
  }
  .cta-title-r {
    font-family: 'Bebas Neue'; font-size: clamp(64px, 9vw, 120px);
    line-height: .88; letter-spacing: 4px; margin-bottom: 48px;
    position: relative;
  }
  .cta-title-r span {
    color: transparent; -webkit-text-stroke: 2px var(--gold);
    display: block; text-shadow: 0 0 80px rgba(201,168,76,.3);
  }
  .cta-actions-r { display: flex; gap: 20px; justify-content: center; flex-wrap: wrap; }
  .btn-primary {
    font-family: 'Barlow Condensed'; font-size: 13px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--dark); background: var(--gold);
    padding: 18px 44px; text-decoration: none;
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: background .3s;
  }
  .btn-primary:hover { background: var(--gold-light); }
  .btn-ghost {
    font-family: 'Barlow Condensed'; font-size: 13px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--white);
    padding: 17px 44px; text-decoration: none;
    border: 1px solid rgba(245,240,232,.2);
    clip-path: polygon(12px 0%, 100% 0%, calc(100% - 12px) 100%, 0% 100%);
    transition: border-color .3s, background .3s;
  }
  .btn-ghost:hover { border-color: var(--gold); background: rgba(201,168,76,.06); }

  /* ── FOOTER ── */
  footer { background: var(--dark); border-top: 1px solid rgba(201,168,76,.1); padding: 60px 60px 30px; }
  .footer-top {
    display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 60px; margin-bottom: 48px;
  }
  .footer-logo {
    font-family: 'Bebas Neue'; font-size: 28px; letter-spacing: 8px;
    color: var(--white); display: block; margin-bottom: 16px;
  }
  .footer-brand p { font-size: 13px; line-height: 1.8; color: rgba(245,240,232,.4); max-width: 260px; }
  .footer-col h4 {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--gold); margin-bottom: 20px;
  }
  .footer-col ul { list-style:none; }
  .footer-col ul li { margin-bottom: 10px; }
  .footer-col ul li a {
    font-size: 13px; color: rgba(245,240,232,.4); text-decoration: none; transition: color .25s;
  }
  .footer-col ul li a:hover { color: var(--white); }
  .footer-bottom {
    display: flex; justify-content: space-between; align-items: center;
    border-top: 1px solid rgba(245,240,232,.06); padding-top: 24px;
  }
  .footer-copy { font-size: 11px; letter-spacing: 1px; color: rgba(245,240,232,.25); }
  .footer-social { display: flex; gap: 24px; }
  .social-link {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 3px;
    text-transform: uppercase; color: rgba(245,240,232,.35); text-decoration: none;
    transition: color .25s;
  }
  .social-link:hover { color: var(--gold); }

  /* ══════════════════════════════
     RESPONSIVE — TABLET (≤1024px)
  ══════════════════════════════ */
  @media (max-width: 1024px) {
    nav { padding: 0 30px; }
    .nav-links, .nav-cta { display: none; }
    .nav-hamburger { display: flex; }
    .mobile-menu { display: flex; }

    section { padding: 80px 30px; }
    hr.divider { margin: 0 30px; }
    footer { padding: 40px 30px 20px; }

    .champ-header, .drivers-header, .cal-header, .academy-layout,
    .telem-wide { grid-template-columns: 1fr; gap: 40px; }

    .trophy-row { grid-template-columns: 1fr 1fr; }
    .drivers-grid { grid-template-columns: 1fr 1fr; }
    .rcars-grid { grid-template-columns: 1fr; }
    .telem-dashboard { grid-template-columns: 1fr; }
    .hero-stats-strip { grid-template-columns: 1fr 1fr; }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 40px; }
    .hss-item { padding: 20px 24px; }

    /* Ensure hero content clears 2-row stats strip */
    .hero-content-r { margin-bottom: 320px; }

    /* Academy visual: give badge room */
    .academy-visual { margin-bottom: 30px; }

    /* Telemetry wide: stack cleanly */
    .telem-wide { grid-template-columns: 1fr; }
  }

  /* ══════════════════════════════
     RESPONSIVE — MOBILE (≤640px)
  ══════════════════════════════ */
  @media (max-width: 640px) {
    /* ── Base spacing ── */
    section { padding: 60px 20px; }
    hr.divider { margin: 0 20px; }
    footer { padding: 48px 20px 24px; }

    /* ── Nav ── */
    nav { padding: 0 20px; height: 68px; }
    .nav-logo { font-size: 24px; letter-spacing: 4px; }
    .logo-emblem { width: 26px; height: 26px; }
    .logo-emblem::after { font-size: 13px; }

    /* ── Hero ── */
    .hero-content-r { margin-bottom: 260px; padding: 0 16px; }
    .hero-eyebrow-r {
      font-size: 10px; letter-spacing: 4px; gap: 10px;
      flex-wrap: wrap; justify-content: center;
    }
    .hero-eyebrow-r::before, .hero-eyebrow-r::after { width: 28px; }
    .hero-sub-r { font-size: 12px; letter-spacing: 2px; }

    /* ── Hero stats strip: 2-col, compact ── */
    .hero-stats-strip { grid-template-columns: 1fr 1fr; }
    .hss-item {
      padding: 16px 14px;
      border-right: 1px solid rgba(201,168,76,.07);
    }
    /* Remove right border on every 2nd item */
    .hss-item:nth-child(2n) { border-right: none; }
    /* Add bottom border between rows */
    .hss-item:nth-child(1),
    .hss-item:nth-child(2) { border-bottom: 1px solid rgba(201,168,76,.07); }
    .hss-num { font-size: clamp(28px, 7vw, 40px); }
    .hss-label { font-size: 9px; letter-spacing: 2px; }
    .hss-desc { display: none; }

    /* ── Section titles ── */
    .section-title { font-size: clamp(44px, 12vw, 72px); margin-bottom: 24px; }
    .section-eyebrow { font-size: 10px; letter-spacing: 4px; margin-bottom: 14px; }
    .body-text { font-size: 14px; line-height: 1.75; }

    /* ── Championships ── */
    .champ-header { gap: 28px; margin-bottom: 40px; }
    .trophy-row { grid-template-columns: 1fr; gap: 2px; }
    .trophy-card { padding: 28px 20px; }
    .tc-count { font-size: clamp(44px, 12vw, 64px); }
    .champ-timeline { margin-top: 48px; }
    .ct-item { gap: 16px; padding: 20px 0 20px 32px; flex-wrap: wrap; }
    .ct-year { font-size: 22px; width: 54px; }
    .ct-badge { margin-left: 0; align-self: flex-start; }

    /* ── Race cars ── */
    .rcars-grid { grid-template-columns: 1fr; margin-top: 40px; }
    .rcar-info { padding: 24px 20px 28px; }
    .rcar-specs { grid-template-columns: repeat(3, 1fr); gap: 10px; }
    .rsp-val { font-size: 22px; }

    /* ── Drivers ── */
    .drivers-header { gap: 28px; margin-bottom: 40px; }
    .drivers-grid { grid-template-columns: 1fr 1fr; }
    .driver-avatar { width: 64px; height: 64px; margin-top: 28px; font-size: 22px; }
    .driver-info { padding: 14px 16px 24px; }
    .driver-name { font-size: 18px; }
    .driver-bio { font-size: 11px; }

    /* ── Calendar ── */
    .cal-header { gap: 28px; margin-bottom: 36px; }
    .cal-table-wrap { margin: 0 -20px; padding: 0 20px; }
    .cal-table { min-width: 480px; }
    .cal-row td { padding: 16px 0; }
    .cal-class { display: none; }
    .cal-date { font-size: 11px; white-space: nowrap; padding-right: 12px; }
    .cal-race-name { font-size: 13px; }

    /* ── Telemetry ── */
    .telem-header { margin-bottom: 40px; }
    .telem-dashboard { grid-template-columns: 1fr; gap: 2px; }
    .telem-panel { padding: 24px 20px; }
    .tp-value { font-size: clamp(40px, 10vw, 60px); }
    .telem-wide { grid-template-columns: 1fr; }

    /* ── Academy ── */
    .academy-layout { grid-template-columns: 1fr; gap: 40px; }
    .track-frame { padding: 20px; }
    .academy-badge {
      width: 80px; height: 80px;
      bottom: -16px; right: -10px;
    }
    .ab-num { font-size: 24px; }
    .at-item { gap: 16px; padding: 18px 0; }
    .at-icon { width: 38px; height: 38px; }
    .at-icon-inner { font-size: 15px; }

    /* ── CTA ── */
    #cta-racing { padding: 100px 20px; }
    .cta-actions-r { flex-direction: column; align-items: center; }
    .btn-primary, .btn-ghost { padding: 16px 36px; width: 100%; max-width: 280px; text-align: center; }

    /* ── Footer ── */
    .footer-top { grid-template-columns: 1fr; gap: 32px; }
    .footer-bottom { flex-direction: column; gap: 16px; text-align: center; }
    .footer-logo { font-size: 22px; }
    .footer-brand p { max-width: 100%; }

    /* ── Mobile menu font scale ── */
    .mobile-menu a { font-size: 34px; letter-spacing: 4px; }
  }

  /* ── Extra small (≤380px) ── */
  @media (max-width: 380px) {
    .nav-logo { font-size: 20px; letter-spacing: 3px; gap: 8px; }
    .drivers-grid { grid-template-columns: 1fr; }
    .hero-content-r { margin-bottom: 280px; }
    .hero-stats-strip { grid-template-columns: 1fr 1fr; }
    .rcar-specs { grid-template-columns: 1fr 1fr; }
    .rsp-val { font-size: 20px; }
    .ct-item { flex-direction: column; gap: 8px; padding-left: 28px; }
    .ct-badge { align-self: flex-start; }
  }
</style>
</head>
<body>

<!-- CURSOR -->
<div class="cursor" id="cursor"></div>
<div class="cursor-ring" id="cursorRing"></div>

<!-- MOBILE MENU -->
<div class="mobile-menu" id="mobileMenu">
  <a href="index.php">Home</a>
  <a href="velossa-models.php">Models</a>
  <a href="velossa-performance.php">Performance</a>
  <a href="velossa-racing.php" style="color:var(--gold)">Racing</a>
  <a href="velossa-heritage.php">Heritage</a>
  <a href="velossa-buy.php?id=1" class="mobile-cta">Buy</a>
</div>

<!-- NAV -->
<nav id="navbar">
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    VELOSSA
  </a>
  <ul class="nav-links">
    <li><a href="velossa-models.php">Models</a></li>
    <li><a href="velossa-performance.php">Performance</a></li>
    <li><a href="velossa-racing.php" class="active">Racing</a></li>
    <li><a href="velossa-heritage.php">Heritage</a></li>
  </ul>
  <a href="velossa-buy.php?id=1" class="nav-cta">Buy</a>
  <button class="nav-hamburger" id="hamburger" aria-label="Menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- ══ HERO ══ -->
<section id="hero-racing">
  <div class="hero-bg-race"></div>
  <div class="hero-scanlines"></div>
  <div class="hero-grid-r"></div>
  <div class="hero-rays"></div>
  <div class="hero-checker-stripe"></div>
  <div class="hero-ghost-text">RACING</div>

  <div class="hero-content-r">
    <br><br>
    <div class="hero-eyebrow-r">Velossa Motorsport — Since 1967</div>
    <h1 class="hero-title-r">
      BORN TO RACE
    </h1>
    <div class="hero-sub-r">Endurance · GT · Hypercar · Factory Programme</div>
  </div>

  <div class="hero-stats-strip">
    <?php foreach ($heroStats as $stat): ?>
    <div class="hss-item">
      <div class="hss-num"><span class="stat-num" data-final="<?php echo htmlspecialchars($stat['stat_value']); ?>">0</span></div>
      <div class="hss-label"><?php echo htmlspecialchars($stat['stat_label']); ?></div>
      <div class="hss-desc"><?php echo $stat['stat_label'] == 'World Championships' ? 'FIA WEC & GT Series combined' : ($stat['stat_label'] == 'Race Victories' ? 'Across all categories since 1967' : ($stat['stat_label'] == 'Le Mans Victories' ? '24 Heures du Mans overall wins' : 'Top-3 in factory programmes')); ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<hr class="divider">

<!-- ══ CHAMPIONSHIPS ══ -->
<section id="championships">
  <div class="champ-layout">
    <div class="champ-header">
      <div class="reveal-left">
        <div class="section-eyebrow">Trophy Cabinet</div>
        <h2 class="section-title">A LEGACY<br>OF <span style="color:var(--red)">VICTORY</span></h2>
      </div>
      <div class="reveal-right">
        <p class="champ-intro">From our first GT race in 1967 to the FIA World Endurance Championship, Velossa Motorsport has built one of the most decorated factory programmes in the history of motorsport. Every championship is a testament to obsessive engineering and unflinching ambition.</p>
      </div>
    </div>

    <div class="trophy-row">
      <?php foreach ($trophies as $trophy): ?>
      <div class="trophy-card reveal">
        <span class="tc-icon"><?php echo htmlspecialchars($trophy['icon_emoji']); ?></span>
        <div class="tc-count"><?php echo htmlspecialchars($trophy['count']); ?><em>×</em></div>
        <div class="tc-series"><?php echo htmlspecialchars($trophy['series']); ?></div>
        <div class="tc-desc"><?php echo htmlspecialchars($trophy['description']); ?></div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Timeline -->
    <div class="champ-timeline reveal">
      <div class="ct-label">Racing History Milestones</div>
      <div class="ct-track">
        <?php foreach ($timeline as $milestone): ?>
        <div class="ct-item">
          <div class="ct-year"><?php echo htmlspecialchars($milestone['year']); ?></div>
          <div class="ct-body">
            <div class="ct-title"><?php echo htmlspecialchars($milestone['title']); ?></div>
            <div class="ct-detail"><?php echo htmlspecialchars($milestone['detail']); ?></div>
          </div>
          <div class="ct-badge <?php echo $milestone['badge_style'] == 'gold' ? 'gold-badge' : ''; ?>"><?php echo htmlspecialchars($milestone['badge_text']); ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══ RACE CARS ══ -->
<section id="race-cars">
  <div class="rcars-layout">
    <div class="reveal">
      <div class="section-eyebrow">Factory Programme</div>
      <h2 class="section-title">THE <span style="color:var(--red)">MACHINES</span></h2>
    </div>

    <div class="rcars-grid">
      <?php foreach ($raceCars as $car): 
          $specs = $carSpecs[$car['id']] ?? [];
      ?>
      <div class="rcar-card reveal-<?php echo $car['id'] == 1 ? 'left' : 'right'; ?>">
        <div class="rcar-img-area">
          <div class="rcar-class-tag"><?php echo htmlspecialchars($car['class_tag']); ?></div>
          <div class="rcar-num-tag"><?php echo htmlspecialchars($car['race_number']); ?></div>
          <div class="rcar-svg-wrap">
            <?php if ($car['car_code'] == 'VR-26'): ?>
            <svg viewBox="0 0 600 200" xmlns="http://www.w3.org/2000/svg">
              <ellipse cx="300" cy="140" rx="240" ry="18" fill="rgba(212,43,43,.08)"/>
              <path d="M60 140 Q80 90 140 80 L200 68 Q260 55 300 52 Q340 55 400 68 L460 80 Q520 90 540 140 Z" fill="#1a0a0a" stroke="rgba(212,43,43,.5)" stroke-width="1.5"/>
              <path d="M210 80 Q240 44 300 40 Q360 44 390 80 Z" fill="#0d0d0d" stroke="rgba(201,168,76,.3)" stroke-width="1"/>
              <path d="M60 140 L80 132 L100 134" fill="none" stroke="var(--red)" stroke-width="2"/>
              <path d="M500 134 L520 132 L540 140" fill="none" stroke="var(--red)" stroke-width="2"/>
              <path d="M40 138 L80 130 L80 135 L40 143 Z" fill="#1a0a0a" stroke="rgba(212,43,43,.4)" stroke-width="1"/>
              <path d="M480 90 L560 90 L560 95 L480 95 Z" fill="#1a0a0a" stroke="rgba(212,43,43,.5)" stroke-width="1.5"/>
              <line x1="490" y1="95" x2="490" y2="130" stroke="rgba(212,43,43,.4)" stroke-width="1.5"/>
              <line x1="550" y1="95" x2="550" y2="130" stroke="rgba(212,43,43,.4)" stroke-width="1.5"/>
              <circle cx="150" cy="148" r="24" fill="none" stroke="rgba(201,168,76,.5)" stroke-width="3"/>
              <circle cx="150" cy="148" r="14" fill="#111" stroke="rgba(201,168,76,.2)" stroke-width="1"/>
              <circle cx="150" cy="148" r="4" fill="var(--gold)"/>
              <circle cx="450" cy="148" r="24" fill="none" stroke="rgba(201,168,76,.5)" stroke-width="3"/>
              <circle cx="450" cy="148" r="14" fill="#111" stroke="rgba(201,168,76,.2)" stroke-width="1"/>
              <circle cx="450" cy="148" r="4" fill="var(--gold)"/>
              <path d="M160 80 L440 68" stroke="var(--gold)" stroke-width="1.5" opacity=".6"/>
              <path d="M80 120 L160 105 L440 93 L520 108" stroke="var(--red)" stroke-width="1" opacity=".7"/>
              <text x="270" y="122" font-family="Bebas Neue,sans-serif" font-size="14" fill="rgba(245,240,232,.15)" letter-spacing="4">VELOSSA</text>
            </svg>
            <?php else: ?>
            <svg viewBox="0 0 600 200" xmlns="http://www.w3.org/2000/svg">
              <ellipse cx="300" cy="160" rx="220" ry="14" fill="rgba(212,43,43,.06)"/>
              <path d="M80 155 Q90 110 150 95 L200 82 Q255 68 300 66 Q345 68 400 82 L450 95 Q510 110 520 155 Z" fill="#1a0a0a" stroke="rgba(212,43,43,.45)" stroke-width="1.5"/>
              <path d="M200 95 Q230 58 300 54 Q370 58 400 95 Z" fill="#111" stroke="rgba(201,168,76,.25)" stroke-width="1"/>
              <path d="M70 154 L95 142 L110 148" fill="none" stroke="var(--red)" stroke-width="2"/>
              <path d="M50 155 L90 148 L90 153 L50 159 Z" fill="#1a0a0a" stroke="rgba(212,43,43,.4)" stroke-width="1"/>
              <path d="M510 148 L528 142 L545 154" fill="none" stroke="var(--red)" stroke-width="2"/>
              <path d="M420 92 L540 88 L540 94 L420 98 Z" fill="#1a0a0a" stroke="rgba(212,43,43,.5)" stroke-width="1.5"/>
              <line x1="440" y1="94" x2="440" y2="120" stroke="rgba(212,43,43,.35)" stroke-width="1.5"/>
              <line x1="520" y1="94" x2="520" y2="120" stroke="rgba(212,43,43,.35)" stroke-width="1.5"/>
              <circle cx="155" cy="163" r="28" fill="none" stroke="rgba(201,168,76,.5)" stroke-width="3"/>
              <circle cx="155" cy="163" r="16" fill="#0d0d0d" stroke="rgba(201,168,76,.2)" stroke-width="1"/>
              <circle cx="155" cy="163" r="5" fill="var(--gold)"/>
              <line x1="155" y1="147" x2="155" y2="163" stroke="rgba(201,168,76,.3)" stroke-width="1.5"/>
              <line x1="171" y1="163" x2="155" y2="163" stroke="rgba(201,168,76,.3)" stroke-width="1.5"/>
              <line x1="145" y1="151" x2="155" y2="163" stroke="rgba(201,168,76,.3)" stroke-width="1.5"/>
              <circle cx="445" cy="163" r="28" fill="none" stroke="rgba(201,168,76,.5)" stroke-width="3"/>
              <circle cx="445" cy="163" r="16" fill="#0d0d0d" stroke="rgba(201,168,76,.2)" stroke-width="1"/>
              <circle cx="445" cy="163" r="5" fill="var(--gold)"/>
              <line x1="445" y1="147" x2="445" y2="163" stroke="rgba(201,168,76,.3)" stroke-width="1.5"/>
              <line x1="461" y1="163" x2="445" y2="163" stroke="rgba(201,168,76,.3)" stroke-width="1.5"/>
              <line x1="435" y1="151" x2="445" y2="163" stroke="rgba(201,168,76,.3)" stroke-width="1.5"/>
              <path d="M155 95 L445 82" stroke="var(--gold)" stroke-width="1.5" opacity=".5"/>
              <rect x="248" y="88" width="36" height="26" fill="rgba(212,43,43,.12)" rx="2"/>
              <text x="266" y="106" font-family="Bebas Neue,sans-serif" font-size="18" fill="var(--red)" letter-spacing="1" text-anchor="middle"><?php echo $car['race_number']; ?></text>
              <text x="270" y="130" font-family="Bebas Neue,sans-serif" font-size="12" fill="rgba(245,240,232,.12)" letter-spacing="4">VELOSSA</text>
            </svg>
            <?php endif; ?>
          </div>
        </div>
        <div class="rcar-info">
          <div class="rcar-eyebrow"><?php echo htmlspecialchars($car['eyebrow']); ?></div>
          <div class="rcar-name"><?php echo htmlspecialchars($car['car_name']); ?></div>
          <p class="rcar-desc"><?php echo htmlspecialchars($car['description']); ?></p>
          <div class="rcar-specs">
            <?php foreach ($specs as $spec): ?>
            <div class="rsp-item">
              <div class="rsp-val"><?php echo htmlspecialchars($spec['spec_value']); ?><em><?php echo htmlspecialchars($spec['unit'] ?: ''); ?></em></div>
              <div class="rsp-key"><?php echo htmlspecialchars($spec['spec_key']); ?></div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══ DRIVER LINEUP ══ -->
<section id="drivers">
  <div class="drivers-layout">
    <div class="drivers-header">
      <div class="reveal-left">
        <div class="section-eyebrow">2026 Factory Line-up</div>
        <h2 class="section-title">OUR <span style="color:var(--red)">DRIVERS</span></h2>
      </div>
      <div class="reveal-right">
        <p class="body-text">Velossa fields a four-driver factory programme across the FIA WEC and GT World Challenge seasons, supported by an extended customer roster in GT3 competition worldwide.</p>
      </div>
    </div>

    <div class="drivers-grid">
      <?php foreach ($drivers as $driver): 
          $stats = $driverStats[$driver['id']] ?? [];
      ?>
      <div class="driver-card reveal">
        <div class="driver-num-bg"><?php echo str_pad($driver['car_number'], 2, '0', STR_PAD_LEFT); ?></div>
        <div class="driver-avatar"><?php echo htmlspecialchars($driver['initials']); ?></div>
        <div class="driver-info">
          <span class="driver-flag"><?php echo htmlspecialchars($driver['flag_emoji']); ?></span>
          <div class="driver-name"><?php echo strtoupper(htmlspecialchars($driver['first_name'])); ?><br><?php echo strtoupper(htmlspecialchars($driver['last_name'])); ?></div>
          <div class="driver-role"><?php echo htmlspecialchars($driver['role']); ?></div>
          <p class="driver-bio"><?php echo htmlspecialchars($driver['biography']); ?></p>
          <div class="driver-stats">
            <?php foreach ($stats as $stat): ?>
            <div class="ds-item">
              <div class="ds-val"><?php echo htmlspecialchars($stat['stat_value']); ?></div>
              <div class="ds-key"><?php echo htmlspecialchars($stat['stat_label']); ?></div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══ 2026 SEASON CALENDAR ══ -->
<section id="calendar">
  <div class="cal-layout">
    <div class="cal-header">
      <div class="reveal-left">
        <div class="section-eyebrow">2026 Season</div>
        <h2 class="section-title">RACE<br><span style="color:var(--red)">CALENDAR</span></h2>
      </div>
      <div class="reveal-right">
        <p class="body-text">Velossa competes across six continents in 2026. Follow the Hypercar and GT3 factory entries through the full FIA WEC season and international GT rounds.</p>
        <div style="display:flex;gap:20px;margin-top:20px;flex-wrap:wrap;">
          <div style="display:flex;align-items:center;gap:8px;font-family:'Barlow Condensed';font-size:11px;letter-spacing:2px;text-transform:uppercase;color:var(--gray)">
            <span style="width:8px;height:8px;background:var(--gold);border-radius:50%;display:inline-block;"></span>Victory
          </div>
          <div style="display:flex;align-items:center;gap:8px;font-family:'Barlow Condensed';font-size:11px;letter-spacing:2px;text-transform:uppercase;color:var(--gray)">
            <span style="width:8px;height:8px;background:rgba(245,240,232,.4);border-radius:50%;display:inline-block;"></span>Podium
          </div>
          <div style="display:flex;align-items:center;gap:8px;font-family:'Barlow Condensed';font-size:11px;letter-spacing:2px;text-transform:uppercase;color:var(--gray)">
            <span style="width:8px;height:8px;background:var(--red);border-radius:50%;display:inline-block;"></span>Upcoming
          </div>
        </div>
      </div>
    </div>

    <!-- Scroll wrapper added for horizontal overflow on mobile -->
    <div class="cal-table-wrap">
      <table class="cal-table reveal">
        <thead>
          <tr>
            <th>Rd</th>
            <th>Date</th>
            <th>Event</th>
            <th>Class</th>
            <th style="text-align:right">Result</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($calendar as $race): ?>
          <tr class="cal-row">
            <td class="cal-round"><?php echo str_pad($race['round'], 2, '0', STR_PAD_LEFT); ?></td>
            <td class="cal-date"><?php echo htmlspecialchars($race['race_date']); ?></td>
            <td class="cal-event">
              <div class="cal-race-name"><?php echo htmlspecialchars($race['race_name']); ?></div>
              <div class="cal-circuit"><?php echo htmlspecialchars($race['circuit']); ?></div>
            </td>
            <td class="cal-class"><?php echo htmlspecialchars($race['series_class']); ?></td>
            <td class="cal-result">
              <?php if ($race['result_type'] == 'win'): ?>
              <div class="cal-result-val result-win"><?php echo $race['position']; ?>st</div>
              <?php elseif ($race['result_type'] == 'podium'): ?>
              <div class="cal-result-val result-podium"><?php echo $race['position']; ?>nd</div>
              <?php elseif ($race['result_type'] == 'upcoming'): ?>
              <span class="result-upcoming">Upcoming</span>
              <?php else: ?>
              <div class="result-dns">DNS</div>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══ TELEMETRY ══ -->
<section id="telemetry">
  <div class="telem-layout">
    <div class="telem-header reveal">
      <div class="section-eyebrow">Live Race Intelligence</div>
      <h2 class="section-title">REAL-TIME<br><span style="color:var(--red)">TELEMETRY</span></h2>
      <p class="body-text">During every factory race, Velossa transmits over 2,000 data channels from car to pit wall per second. Here's a snapshot of what our engineers see in the heat of battle.</p>
    </div>

    <div class="telem-dashboard">
      <div class="telem-panel reveal" data-label="Live">
        <div class="tp-value"><span id="rpmVal"><?php echo number_format($telemetry['rpm'] ?? 11400); ?></span><em>,400 rpm</em></div>
        <div class="tp-label">Engine Speed</div>
        <div class="tp-spark">
          <div class="ts-bar"></div><div class="ts-bar"></div><div class="ts-bar"></div>
          <div class="ts-bar"></div><div class="ts-bar"></div><div class="ts-bar"></div>
          <div class="ts-bar"></div><div class="ts-bar"></div><div class="ts-bar"></div>
          <div class="ts-bar"></div>
        </div>
      </div>
      <div class="telem-panel reveal" data-label="Live">
        <div class="tp-value"><span id="speedVal"><?php echo $telemetry['speed_kmh'] ?? 312; ?></span><em>km/h</em></div>
        <div class="tp-label">Current Speed — Sector 2</div>
        <div class="tp-spark">
          <div class="ts-bar" style="height:60%"></div><div class="ts-bar" style="height:90%"></div>
          <div class="ts-bar" style="height:75%"></div><div class="ts-bar" style="height:100%"></div>
          <div class="ts-bar" style="height:88%"></div><div class="ts-bar" style="height:70%"></div>
          <div class="ts-bar" style="height:95%"></div><div class="ts-bar" style="height:85%"></div>
          <div class="ts-bar" style="height:92%"></div><div class="ts-bar" style="height:78%"></div>
        </div>
      </div>
      <div class="telem-panel reveal" data-label="Hybrid">
        <div class="tp-value"><span id="hybridVal"><?php echo $telemetry['hybrid_kw'] ?? 168; ?></span><em>kW</em></div>
        <div class="tp-label">Hybrid Deployment</div>
        <div class="tp-spark">
          <div class="ts-bar" style="background:rgba(201,168,76,.3);height:40%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.3);height:70%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.4);height:85%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.5);height:100%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.4);height:90%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.3);height:60%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.25);height:30%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.3);height:50%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.4);height:80%"></div>
          <div class="ts-bar" style="background:rgba(201,168,76,.5);height:95%"></div>
        </div>
      </div>
    </div>

    <div class="telem-wide">
      <div class="telem-panel reveal" data-label="Lap Times">
        <div class="tp-value" style="font-size:clamp(32px,4vw,48px)"><?php echo htmlspecialchars($telemetry['best_lap_time'] ?? '3:17.843'); ?></div>
        <div class="tp-label">Best Lap — Le Mans 2024</div>
        <div class="lap-bars" id="lapBars">
          <?php foreach ($lapComparisons as $cmp): ?>
          <div class="lb-row">
            <div class="lb-label"><?php echo htmlspecialchars($cmp['entry_label']); ?></div>
            <div class="lb-track"><div class="lb-fill <?php echo $cmp['entry_type']; ?>" style="--w:<?php echo $cmp['bar_width_pct']; ?>%"></div></div>
            <div class="lb-time"><?php echo htmlspecialchars($cmp['lap_time']); ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="telem-panel reveal" data-label="Sectors">
        <div class="tp-label">Sector Delta vs P2 — Le Mans</div>
        <div class="sector-grid">
          <?php foreach ($sectors as $sector): ?>
          <div class="sector-row">
            <span class="sec-name"><?php echo htmlspecialchars($sector['sector_name']); ?></span>
            <span class="sec-time"><?php echo htmlspecialchars($sector['sector_time']); ?></span>
            <span class="sec-delta <?php echo $sector['is_faster'] ? 'neg' : ''; ?>"><?php echo htmlspecialchars($sector['delta_vs_p2']); ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══ GT ACADEMY ══ -->
<section id="academy">
  <div class="academy-layout">
    <div class="academy-visual reveal-left">
      <div class="track-frame">
        <svg viewBox="0 0 400 300" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <filter id="glow">
              <feGaussianBlur stdDeviation="3" result="blur"/>
              <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
            </filter>
          </defs>
          <path d="M50 240 Q50 60 120 60 L280 60 Q350 60 350 120 L350 200 Q350 240 300 240 L100 240 Q50 240 50 240 Z"
            fill="none" stroke="rgba(245,240,232,.06)" stroke-width="28"/>
          <path d="M50 240 Q50 60 120 60 L280 60 Q350 60 350 120 L350 200 Q350 240 300 240 L100 240 Q50 240 50 240 Z"
            fill="none" stroke="rgba(245,240,232,.04)" stroke-width="26"/>
          <path d="M50 240 Q50 60 120 60 L280 60 Q350 60 350 120 L350 200 Q350 240 300 240 L100 240 Q50 240 50 240 Z"
            fill="none" stroke="rgba(201,168,76,.35)" stroke-width="1.5" stroke-dasharray="8 6" filter="url(#glow)"/>
          <path d="M100 220 L300 220 L300 240 L100 240 Z" fill="rgba(201,168,76,.04)" stroke="rgba(201,168,76,.15)" stroke-width="1"/>
          <circle cx="120" cy="72" r="4" fill="var(--red)" opacity=".8"/>
          <circle cx="280" cy="72" r="4" fill="var(--red)" opacity=".8"/>
          <circle cx="338" cy="120" r="4" fill="var(--gold)" opacity=".9"/>
          <circle cx="338" cy="200" r="4" fill="var(--red)" opacity=".8"/>
          <rect x="45" y="230" width="20" height="6" fill="var(--white)" opacity=".15"/>
          <text x="30" y="258" font-family="Barlow Condensed,sans-serif" font-size="10" fill="rgba(245,240,232,.3)" letter-spacing="2">START</text>
          <text x="100" y="50" font-family="Bebas Neue,sans-serif" font-size="11" fill="rgba(201,168,76,.5)" letter-spacing="1">T1</text>
          <text x="275" y="50" font-family="Bebas Neue,sans-serif" font-size="11" fill="rgba(201,168,76,.5)" letter-spacing="1">T2</text>
          <text x="354" y="118" font-family="Bebas Neue,sans-serif" font-size="11" fill="rgba(201,168,76,.5)" letter-spacing="1">T3</text>
          <line x1="60" y1="160" x2="60" y2="180" stroke="rgba(120,200,120,.4)" stroke-width="2"/>
          <line x1="60" y1="160" x2="56" y2="160" stroke="rgba(120,200,120,.4)" stroke-width="2"/>
          <text x="16" y="175" font-family="Barlow Condensed,sans-serif" font-size="9" fill="rgba(120,200,120,.5)" letter-spacing="2">DRS</text>
          <circle r="5" fill="var(--red)" filter="url(#glow)">
            <animateMotion dur="5s" repeatCount="indefinite"
              path="M50 240 Q50 60 120 60 L280 60 Q350 60 350 120 L350 200 Q350 240 300 240 L100 240 Q50 240 50 240 Z"/>
          </circle>
          <text x="170" y="160" font-family="Bebas Neue,sans-serif" font-size="22" fill="rgba(245,240,232,.07)" letter-spacing="4" text-anchor="middle">VELOSSA</text>
          <text x="170" y="182" font-family="Bebas Neue,sans-serif" font-size="14" fill="rgba(245,240,232,.05)" letter-spacing="6" text-anchor="middle">CIRCUIT</text>
        </svg>
      </div>
      <div class="academy-badge">
        <div class="ab-num">12</div>
        <div class="ab-text">Track</div>
        <div class="ab-text">Venues</div>
      </div>
    </div>

    <div class="academy-text reveal-right">
      <div class="section-eyebrow">Driver Development</div>
      <h2 class="section-title">VELOSSA<br><span style="color:var(--red)">ACADEMY</span></h2>
      <p class="body-text">The Velossa GT Academy is our pathway from road to race. Founded in 2010, the programme has graduated 14 professional drivers — including current factory driver Felipe Cortez — to international competition.</p>
      <p class="body-text">From single-day track experiences in the SR-900 GT3, to the full three-year Academy programme, every tier is overseen by Velossa factory engineers and former racing drivers.</p>

      <ul class="academy-tiers">
        <?php foreach ($academyTiers as $tier): ?>
        <li class="at-item">
          <div class="at-icon"><div class="at-icon-inner"><?php echo htmlspecialchars($tier['tier_icon']); ?></div></div>
          <div class="at-body">
            <div class="at-title"><?php echo htmlspecialchars($tier['title']); ?></div>
            <div class="at-desc"><?php echo htmlspecialchars($tier['description']); ?></div>
            <div class="at-price"><?php echo htmlspecialchars($tier['price_label']); ?></div>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>

<!-- ══ CTA ══ -->
<section id="cta-racing">
  <div class="cta-checker-bg"></div>
  <div class="cta-tagline-r">The Race Never Ends</div>
  <h2 class="cta-title-r reveal">
    JOIN THE<br>
    <span>LEGEND</span><br>
    ON TRACK
  </h2>
  <div class="cta-actions-r reveal">
    <a href="velossa-models.php" class="btn-primary">See Our Models</a>
    <a href="velossa-heritage.php" class="btn-ghost">View our brand history</a>
  </div>
</section>

<!-- FOOTER -->
<footer>
  <div class="footer-top">
    <div class="footer-brand">
      <span class="footer-logo">VELOSSA</span>
      <p>Crafting extraordinary automobiles in Modena since 1963. Where passion meets precision, and speed becomes art.</p>
    </div>
    <div class="footer-col">
      <h4>Models</h4>
      <ul>
        <li><a href="velossa-buy.php?id=1">SR-900 Tempesta</a></li>
        <li><a href="velossa-buy.php?id=2">VX-750 Aquila</a></li>
        <li><a href="velossa-buy.php?id=3">EV-X Fulmine</a></li>
        <li><a href="velossa-buy.php?id=4">GT-500 Veltro</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Experience</h4>
      <ul>
        <li><a href="car.html">Test Drive</a></li>
        <li><a href="https://www.caranddriver.com/shopping-advice/g26100588/car-types/">Car Body Styles</a></li>
        <li><a href="https://www.espn.ph/racing/">Race Coverage</a></li>
        <li><a href="https://www.carlogos.org/popular-car-brands/">Top Car Brands</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Company</h4>
      <ul>
        <li><a href="velossa-heritage.php">Heritage</a></li>
        <li><a href="velossa-performance.php">Performance</a></li>
        <li><a href="velossa-racing.php">Racing</a></li>
        <li><a href="velossa-models.php">Models</a></li>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="footer-copy">© 2026 Velossa S.p.A. — All Rights Reserved</div>
    <div class="footer-social">
      <a href="instagram.com" class="social-link">Instagram</a>
      <a href="youtube.com" class="social-link">YouTube</a>
      <a href="linkedin.com" class="social-link">LinkedIn</a>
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
    document.querySelectorAll('a,button,.trophy-card,.driver-card,.rcar-card,.ct-item,.at-item,.telem-panel,.cal-row').forEach(el=>{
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
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      mobileMenu.classList.remove('open');
      hamburger.classList.remove('open');
      document.body.style.overflow = '';
    }
  });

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

  /* ── Hero counters ── */
  function animateCounter(el, target, duration, delay=0) {
    setTimeout(() => {
      let start = null;
      const step = (ts) => {
        if (!start) start = ts;
        const progress = Math.min((ts - start) / duration, 1);
        const ease = 1 - Math.pow(1 - progress, 3);
        el.textContent = Math.floor(ease * target);
        if (progress < 1) requestAnimationFrame(step);
        else el.textContent = target;
      };
      requestAnimationFrame(step);
    }, delay);
  }

  const heroObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        const statSpans = document.querySelectorAll('.stat-num');
        statSpans.forEach((span, idx) => {
          const target = parseInt(span.getAttribute('data-final'), 10);
          if (!isNaN(target)) {
            animateCounter(span, target, 2000, 300 * idx);
          }
        });
        heroObs.disconnect();
      }
    });
  }, { threshold: 0.3 });
  heroObs.observe(document.querySelector('.hero-stats-strip'));

  /* ── Telemetry live flicker ── */
  function randomInRange(min, max) {
    return Math.floor(Math.random() * (max - min + 1)) + min;
  }
  function flicker(elId, min, max, interval) {
    const el = document.getElementById(elId);
    if (!el) return;
    setInterval(() => {
      el.textContent = randomInRange(min, max).toLocaleString();
    }, interval);
  }
  flicker('rpmVal', 10800, 11800, 280);
  flicker('speedVal', 298, 328, 350);
  flicker('hybridVal', 142, 200, 420);

  /* ── Lap time bars ── */
  const lapObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.querySelectorAll('.lb-fill').forEach((bar, i) => {
          setTimeout(() => bar.classList.add('go'), i * 200);
        });
        lapObs.unobserve(entry.target);
      }
    });
  }, { threshold: 0.4 });
  const lapSection = document.getElementById('lapBars');
  if (lapSection) lapObs.observe(lapSection);
</script>
</body>
</html>