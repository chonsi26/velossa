<?php
// ============================================================
// velossa-performance.php
// Dynamic performance page for VELOSSA SR-900 Tempesta
// Database connection includes and data fetching
// ============================================================

// Database configuration
$db_host = 'localhost';
$db_name = 'velossa_db';
$db_user = 'root';
$db_pass = '';

// Set the model ID for SR-900 Tempesta (from car_models table)
$model_id = 1;

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// 1. Car model and basic specs (from car_models + model_specs)
$stmt = $pdo->prepare("
    SELECT 
        m.id, m.model_code, m.model_name, m.subtitle, m.model_type_label, m.tagline,
        ms.power_hp, ms.accel_0_100_s, ms.top_speed_kmh, ms.dry_weight_kg, ms.max_rpm
    FROM car_models m
    JOIN model_specs ms ON m.id = ms.model_id
    WHERE m.id = ?
");
$stmt->execute([$model_id]);
$car = $stmt->fetch(PDO::FETCH_ASSOC);

// 2. Engine specifications
$stmt = $pdo->prepare("SELECT * FROM engine_specs WHERE model_id = ?");
$stmt->execute([$model_id]);
$engine = $stmt->fetch(PDO::FETCH_ASSOC);

// 3. Acceleration milestones (speed timeline)
$stmt = $pdo->prepare("SELECT speed_kmh, time_s, sort_order FROM acceleration_milestones WHERE model_id = ? ORDER BY sort_order");
$stmt->execute([$model_id]);
$milestones = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Aerodynamics: components + stats
$stmt = $pdo->prepare("SELECT * FROM aero_components WHERE model_id = ? ORDER BY component_num");
$stmt->execute([$model_id]);
$aero_components = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM aero_stats WHERE model_id = ?");
$stmt->execute([$model_id]);
$aero_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// 5. Chassis: specs & materials
$stmt = $pdo->prepare("SELECT * FROM chassis_specs WHERE model_id = ?");
$stmt->execute([$model_id]);
$chassis_spec = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT material, weight_percent FROM chassis_materials WHERE model_id = ? ORDER BY sort_order");
$stmt->execute([$model_id]);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 6. Suspension components
$stmt = $pdo->prepare("SELECT * FROM suspension_components WHERE model_id = ? ORDER BY id");
$stmt->execute([$model_id]);
$suspension_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 7. Drive modes with their bars
$stmt = $pdo->prepare("
    SELECT 
        dm.id, dm.mode_badge, dm.mode_name, dm.description, dm.is_featured,
        GROUP_CONCAT(CONCAT(dmb.label, '|', dmb.value_pct) ORDER BY dmb.sort_order SEPARATOR ';') AS bars
    FROM drive_modes dm
    LEFT JOIN drive_mode_bars dmb ON dm.id = dmb.mode_id
    WHERE dm.model_id = ?
    GROUP BY dm.id
    ORDER BY dm.sort_order
");
$stmt->execute([$model_id]);
$drive_modes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 8. Braking system
$stmt = $pdo->prepare("SELECT * FROM braking_specs WHERE model_id = ?");
$stmt->execute([$model_id]);
$braking_specs = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM braking_components WHERE model_id = ? ORDER BY sort_order");
$stmt->execute([$model_id]);
$braking_components = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 9. Tyre specs
$stmt = $pdo->prepare("SELECT * FROM tyre_specs WHERE model_id = ?");
$stmt->execute([$model_id]);
$tyres = $stmt->fetch(PDO::FETCH_ASSOC);

// 10. Lap records
$stmt = $pdo->prepare("SELECT circuit, circuit_nickname, lap_time, record_type, is_record FROM lap_records WHERE model_id = ? ORDER BY sort_order");
$stmt->execute([$model_id]);
$lap_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper: safely get value or default
function safe_val($arr, $key, $default = '—') {
    return isset($arr[$key]) && $arr[$key] !== '' ? $arr[$key] : $default;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA — Performance | <?php echo htmlspecialchars($car['model_name']); ?></title>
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
  @keyframes fadeIn {
    from { opacity:0; } to { opacity:1; }
  }
  @keyframes scaleIn {
    from { transform: scaleX(0); } to { transform: scaleX(1); }
  }

  /* ══════════════════════════════
     HERO
  ══════════════════════════════ */
  #hero-performance {
    height: 100vh; min-height: 640px;
    position: relative; display: flex; align-items: center; justify-content: center;
    overflow: hidden; text-align: center; flex-direction: column;
  }
  .hero-bg-perf {
    position: absolute; inset: 0;
    background:
      radial-gradient(ellipse 120% 80% at 50% 60%, rgba(212,43,43,.10) 0%, transparent 55%),
      radial-gradient(ellipse 60% 40% at 50% 100%, rgba(201,168,76,.07) 0%, transparent 50%),
      linear-gradient(170deg, #060606 0%, #0b0808 50%, #080808 100%);
  }
  .hero-scanlines {
    position: absolute; inset:0; pointer-events:none;
    background: repeating-linear-gradient(
      0deg,
      transparent,
      transparent 3px,
      rgba(0,0,0,.12) 3px,
      rgba(0,0,0,.12) 4px
    );
    opacity: .4;
  }
  .hero-grid-p {
    position: absolute; inset:0; opacity:.03;
    background-image:
      linear-gradient(rgba(245,240,232,1) 1px, transparent 1px),
      linear-gradient(90deg, rgba(245,240,232,1) 1px, transparent 1px);
    background-size: 80px 80px;
    transform: perspective(800px) rotateX(60deg) translateY(30%);
    transform-origin: bottom;
  }
  .hero-speed-lines {
    position: absolute; inset:0; pointer-events: none;
    background: 
      repeating-conic-gradient(from 0deg at 50% 110%,
        transparent 0deg,
        transparent 8deg,
        rgba(212,43,43,.025) 8deg,
        rgba(212,43,43,.025) 9deg
      );
    opacity: .7;
  }
  .hero-ghost-text {
    position: absolute;
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(140px, 28vw, 420px);
    color: transparent;
    -webkit-text-stroke: 1px rgba(201,168,76,.035);
    letter-spacing: -8px;
    top: 50%; left: 50%; transform: translate(-50%, -50%);
    pointer-events: none; white-space: nowrap; user-select: none;
    animation: driftIn 2s .1s cubic-bezier(.16,1,.3,1) both;
  }
  @keyframes driftIn {
    from { opacity:0; transform: translate(-50%,-46%) scale(.94); }
    to   { opacity:1; transform: translate(-50%,-50%) scale(1); }
  }
  .hero-content-p {
    position: relative; z-index:10;
    display: flex; flex-direction: column; align-items: center; margin-bottom: 280px;
  }
  .hero-eyebrow-p {
    font-family: 'Barlow Condensed', sans-serif; font-size: 12px;
    letter-spacing: 8px; text-transform: uppercase; color: var(--gold);
    display: flex; align-items: center; gap: 16px; margin-bottom: 28px;
    animation: fadeUp .9s .3s both;
  }
  .hero-eyebrow-p::before, .hero-eyebrow-p::after {
    content:''; height:1px; width: 50px; background: var(--gold);
  }
  .hero-title-p {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(80px, 18vw, 220px);
    line-height: .9;
    letter-spacing: 4px;
    color: var(--white);
    animation: fadeUp .9s .5s both;
  }
  .hero-title-p em {
    font-style: normal;
    color: transparent;
    -webkit-text-stroke: 2px var(--red);
    display: block;
    text-shadow: 0 0 80px rgba(212,43,43,.4);
  }
  .hero-sub-p {
    margin-top: 24px;
    font-family: 'Barlow Condensed', sans-serif; font-size: 16px;
    letter-spacing: 4px; text-transform: uppercase;
    color: rgba(245,240,232,.5);
    animation: fadeUp .9s .7s both;
  }

  /* Hero speed stats strip */
  .hero-stats-strip {
    position: absolute; bottom: 0; left: 0; right: 0;
    display: grid; grid-template-columns: repeat(4, 1fr);
    border-top: 1px solid rgba(201,168,76,.12);
    animation: fadeIn 1.2s 1s both;
  }
  .hss-item {
    padding: 28px 40px;
    border-right: 1px solid rgba(201,168,76,.08);
    display: flex; flex-direction: column; gap: 4px;
    background: rgba(8,8,8,.6);
    backdrop-filter: blur(10px);
    position: relative; overflow: hidden;
    transition: background .3s;
  }
  .hss-item:last-child { border-right: none; }
  .hss-item::before {
    content:''; position:absolute; inset:0; left:0; top:0;
    width: 3px; height: 0;
    background: var(--red);
    transition: height .4s ease;
  }
  .hss-item:hover::before { height: 100%; }
  .hss-item:hover { background: rgba(15,8,8,.85); }
  .hss-num {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(36px, 4vw, 52px);
    line-height: 1; color: var(--white);
    letter-spacing: 2px;
  }
  .hss-num span { font-size: .55em; color: var(--gold); margin-left: 2px; }
  .hss-label {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 11px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gray);
  }
  .hss-desc {
    font-family: 'Barlow', sans-serif;
    font-size: 12px; color: rgba(245,240,232,.35); margin-top: 2px;
  }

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
    color: rgba(245,240,232,.65); max-width: 520px;
    margin-bottom: 20px;
  }
  hr.divider {
    border: none; border-top: 1px solid rgba(201,168,76,.12);
    margin: 0 60px;
  }

  /* ══════════════════════════════
     ENGINE SECTION
  ══════════════════════════════ */
  #engine {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  #engine::before {
    content:'';
    position: absolute; bottom: -200px; right: -200px;
    width: 700px; height: 700px;
    background: radial-gradient(circle, rgba(212,43,43,.07) 0%, transparent 65%);
    pointer-events:none;
  }
  .engine-layout {
    max-width: 1400px; margin: 0 auto;
    display: grid; grid-template-columns: 1fr 1fr; gap: 100px;
    align-items: center;
  }
  .engine-visual {
    position: relative;
  }
  .engine-diagram-wrap {
    position: relative; width: 100%; aspect-ratio: 1;
    max-width: 500px;
  }
  .engine-svg-bg {
    position: absolute; inset:0;
    border: 1px solid rgba(201,168,76,.08);
    clip-path: polygon(30px 0%, 100% 0%, calc(100% - 30px) 100%, 0% 100%);
    background: radial-gradient(ellipse at center, rgba(212,43,43,.04) 0%, transparent 70%);
  }
  .engine-diagram-wrap svg { width: 100%; height: 100%; }
  .engine-pulse-ring {
    position: absolute; top:50%; left:50%;
    width: 60%; height: 60%;
    transform: translate(-50%,-50%);
    border-radius: 50%;
    border: 1px solid rgba(201,168,76,.15);
    animation: pulseRing 2.5s ease-in-out infinite;
  }
  .engine-pulse-ring:nth-child(2) { animation-delay: .8s; width:75%; height:75%; }
  .engine-pulse-ring:nth-child(3) { animation-delay: 1.6s; width:90%; height:90%; }
  @keyframes pulseRing {
    0%,100% { opacity:.6; transform: translate(-50%,-50%) scale(1); }
    50% { opacity:.15; transform: translate(-50%,-50%) scale(1.05); }
  }

  .engine-spec-table {
    list-style: none; margin-top: 36px;
  }
  .est-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: 14px 0;
    border-bottom: 1px solid rgba(245,240,232,.05);
    transition: border-color .3s;
  }
  .est-row:hover { border-bottom-color: rgba(201,168,76,.2); }
  .est-key {
    font-family: 'Barlow Condensed', sans-serif;
    font-size: 12px; letter-spacing: 3px; text-transform: uppercase;
    color: var(--gray);
  }
  .est-val {
    font-family: 'Bebas Neue', sans-serif;
    font-size: 22px; letter-spacing: 2px; color: var(--white);
  }
  .est-val em { font-style:normal; font-size:.65em; color: var(--gold); margin-left:2px; }

  .engine-text .section-title span { color: var(--red); }

  /* ══════════════════════════════
     ACCELERATION — TIMELINE
  ══════════════════════════════ */
  #acceleration {
    position: relative; overflow: hidden;
    padding: 120px 60px;
  }
  #acceleration::after {
    content: '0→300';
    position: absolute; right: -40px; top: 50%; transform: translateY(-50%);
    font-family: 'Bebas Neue'; font-size: 300px;
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,.03);
    pointer-events:none; letter-spacing: -10px;
  }
  .accel-layout {
    max-width: 1400px; margin: 0 auto;
  }
  .accel-header {
    display: grid; grid-template-columns: 1fr 1fr; gap: 80px;
    margin-bottom: 80px;
  }
  .accel-big-num {
    font-family: 'Bebas Neue', sans-serif;
    font-size: clamp(80px, 12vw, 160px);
    line-height: .85; letter-spacing: -2px; color: var(--white);
  }
  .accel-big-num em {
    font-style:normal; color: var(--red);
    display: block; text-shadow: 0 0 60px rgba(212,43,43,.35);
  }
  .accel-big-num span { font-size: .4em; color: var(--gold); letter-spacing: 2px; }
  .accel-blurb {
    font-size: 16px; line-height: 1.8; color: rgba(245,240,232,.6);
    font-weight: 300; max-width: 440px;
    align-self: end; padding-bottom: 16px;
  }

  .speed-timeline {
    position: relative; padding: 40px 0;
  }
  .speed-track {
    position: absolute; top: 50%; left: 0; right: 0; height: 1px;
    background: rgba(245,240,232,.06); transform: translateY(-50%);
  }
  .speed-track-fill {
    position: absolute; top: 50%; left: 0; height: 2px;
    background: linear-gradient(90deg, var(--red) 0%, var(--gold) 100%);
    transform: translateY(-50%); width: 0;
    transition: width 2s cubic-bezier(.16,1,.3,1);
    box-shadow: 0 0 12px rgba(201,168,76,.4);
  }
  .speed-track-fill.go { width: 100%; }
  .speed-nodes {
    display: flex; justify-content: space-between; position: relative; z-index:2;
  }
  .sn-item {
    display: flex; flex-direction: column; align-items: center; gap: 12px;
    cursor: default;
  }
  .sn-dot {
    width: 14px; height: 14px; border-radius: 50%;
    border: 2px solid rgba(201,168,76,.3);
    background: var(--dark);
    transition: border-color .4s, box-shadow .4s, background .4s;
    position: relative;
  }
  .sn-item.lit .sn-dot {
    border-color: var(--gold);
    background: var(--gold);
    box-shadow: 0 0 20px var(--gold-glow);
  }
  .sn-speed {
    font-family: 'Bebas Neue', sans-serif; font-size: 28px;
    letter-spacing: 1px; color: rgba(245,240,232,.3);
    transition: color .4s;
  }
  .sn-item.lit .sn-speed { color: var(--white); }
  .sn-speed em { font-style:normal; font-size: .55em; color: var(--gold); }
  .sn-time {
    font-family: 'Barlow Condensed', sans-serif; font-size: 11px;
    letter-spacing: 2px; color: rgba(245,240,232,.25);
    transition: color .4s;
  }
  .sn-item.lit .sn-time { color: var(--gray); }

  /* ══════════════════════════════
     AERODYNAMICS
  ══════════════════════════════ */
  #aero {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  #aero::before {
    content:'';
    position: absolute; top:-100px; left:-100px;
    width: 600px; height: 600px;
    background: radial-gradient(circle, rgba(201,168,76,.04) 0%, transparent 65%);
    pointer-events:none;
  }
  .aero-layout {
    max-width: 1400px; margin: 0 auto;
    display: grid; grid-template-columns: 1fr 1fr; gap: 100px;
    align-items: center;
  }
  .aero-text-col { order: 1; }
  .aero-visual-col { order: 2; }

  .aero-diagram {
    position: relative; width: 100%;
    background: rgba(255,255,255,.015);
    border: 1px solid rgba(201,168,76,.07);
    padding: 40px;
    clip-path: polygon(0 0, calc(100% - 20px) 0, 100% 20px, 100% 100%, 20px 100%, 0 calc(100% - 20px));
  }
  .aero-diagram svg { width: 100%; }

  .aero-callouts {
    list-style: none; margin-top: 40px;
  }
  .ac-item {
    display: flex; gap: 20px; padding: 20px 0;
    border-bottom: 1px solid rgba(245,240,232,.05);
    transition: border-color .3s;
  }
  .ac-item:hover { border-bottom-color: rgba(201,168,76,.15); }
  .ac-num {
    font-family: 'Bebas Neue'; font-size: 36px;
    color: rgba(201,168,76,.25); line-height:1;
    flex-shrink:0; width: 36px; text-align:right;
  }
  .ac-body {}
  .ac-title {
    font-family: 'Barlow Condensed', sans-serif; font-size: 14px;
    letter-spacing: 3px; text-transform: uppercase; color: var(--white);
    margin-bottom: 4px;
  }
  .ac-desc {
    font-size: 13px; line-height: 1.7; color: rgba(245,240,232,.5);
  }

  .df-gauge {
    display: flex; align-items: center; gap: 20px;
    margin-top: 32px; padding: 20px 24px;
    background: rgba(212,43,43,.06); border-left: 3px solid var(--red);
  }
  .df-gauge-num {
    font-family: 'Bebas Neue'; font-size: 52px; color: var(--white); line-height:1;
    flex-shrink:0;
  }
  .df-gauge-num em { font-style:normal; font-size:.45em; color:var(--red); margin-left:2px; }
  .df-gauge-text {}
  .df-gauge-label {
    font-family: 'Barlow Condensed'; font-size:11px; letter-spacing:3px;
    text-transform:uppercase; color: var(--gray); margin-bottom: 4px;
  }
  .df-gauge-desc { font-size: 13px; color: rgba(245,240,232,.45); line-height:1.6; }

  /* ══════════════════════════════
     CHASSIS & SUSPENSION
  ══════════════════════════════ */
  #chassis {
    position: relative; overflow: hidden;
  }
  .chassis-layout {
    max-width: 1400px; margin: 0 auto;
  }
  .chassis-header {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 80px; margin-bottom: 80px; align-items: end;
  }
  .weight-breakdown {
    margin-top: 12px;
  }
  .wb-label {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--gray); margin-bottom: 24px;
  }
  .wb-bars { display: flex; flex-direction: column; gap: 12px; }
  .wb-bar-row {
    display: flex; align-items: center; gap: 16px;
  }
  .wb-bar-name {
    font-family: 'Barlow Condensed'; font-size: 12px; letter-spacing: 2px;
    text-transform: uppercase; color: rgba(245,240,232,.5);
    width: 120px; flex-shrink:0; text-align: right;
  }
  .wb-bar-track {
    flex: 1; height: 6px; background: rgba(245,240,232,.05);
    position: relative; overflow: visible;
  }
  .wb-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--gold) 0%, var(--gold-light) 100%);
    width: 0; transition: width 1.5s cubic-bezier(.16,1,.3,1);
    position: relative;
  }
  .wb-bar-fill::after {
    content: attr(data-pct);
    position: absolute; right: -2px; top: -20px;
    font-family: 'Barlow Condensed'; font-size: 11px;
    color: var(--gold); letter-spacing:1px;
  }
  .wb-bar-fill.go { width: var(--w); }

  .suspension-grid {
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 2px;
  }
  .susp-card {
    background: var(--dark-2); padding: 36px 28px;
    position: relative; overflow: hidden;
    transition: background .3s;
  }
  .susp-card:hover { background: var(--dark-3); }
  .susp-card::before {
    content:''; position:absolute; top:0; left:0; right:0; height:2px;
    background: linear-gradient(90deg, var(--red), transparent);
    transform: scaleX(0); transform-origin: left;
    transition: transform .4s;
  }
  .susp-card:hover::before { transform: scaleX(1); }
  .sc-icon {
    width: 36px; height: 36px; margin-bottom: 20px;
    border: 1px solid rgba(201,168,76,.2);
    display: flex; align-items:center; justify-content:center;
    transform: rotate(45deg); position:relative;
  }
  .sc-icon svg { transform: rotate(-45deg); }
  .sc-title {
    font-family: 'Barlow Condensed'; font-size: 14px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--white); margin-bottom: 8px;
  }
  .sc-desc { font-size: 13px; line-height: 1.7; color: rgba(245,240,232,.45); }
  .sc-stat {
    margin-top: 16px;
    font-family: 'Bebas Neue'; font-size: 28px; color: var(--gold);
    letter-spacing: 1px; line-height: 1;
  }
  .sc-stat em { font-style:normal; font-size:.55em; color: var(--gray); margin-left: 2px; }

  /* ══════════════════════════════
     DRIVE MODES
  ══════════════════════════════ */
  #modes {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  .modes-layout { max-width: 1400px; margin: 0 auto; }
  .modes-header {
    display: grid; grid-template-columns: 1fr 1fr; gap: 80px;
    margin-bottom: 64px;
  }
  .modes-grid {
    display: grid; grid-template-columns: repeat(5, 1fr); gap: 2px;
  }
  .mode-card {
    padding: 36px 24px 30px; position: relative; overflow: hidden;
    background: rgba(255,255,255,.02);
    border: 1px solid rgba(255,255,255,.04);
    transition: background .35s, border-color .35s, transform .35s;
    cursor: default;
  }
  .mode-card:hover { background: rgba(255,255,255,.05); border-color: rgba(201,168,76,.2); transform: translateY(-4px); }
  .mode-card.featured {
    background: rgba(212,43,43,.07);
    border-color: rgba(212,43,43,.25);
  }
  .mode-card.featured:hover { background: rgba(212,43,43,.12); }
  .mode-badge {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--gold);
    margin-bottom: 24px; display: block;
  }
  .mode-card.featured .mode-badge { color: var(--red); }
  .mode-name {
    font-family: 'Bebas Neue'; font-size: 32px; letter-spacing: 2px;
    color: var(--white); margin-bottom: 12px; line-height: 1;
  }
  .mode-desc {
    font-size: 12px; line-height: 1.7; color: rgba(245,240,232,.45); margin-bottom: 20px;
  }
  .mode-bars { display: flex; flex-direction: column; gap: 8px; }
  .mb-row { display: flex; align-items: center; gap: 10px; }
  .mb-label {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 2px;
    text-transform: uppercase; color: rgba(245,240,232,.3);
    width: 60px; flex-shrink:0;
  }
  .mb-track { flex:1; height: 3px; background: rgba(255,255,255,.05); }
  .mb-fill { height: 100%; transition: width 1.2s cubic-bezier(.16,1,.3,1); width: 0; }
  .mb-fill.go { width: var(--w); }
  .mode-card:nth-child(1) .mb-fill { background: #4a9eff; }
  .mode-card:nth-child(2) .mb-fill { background: #6fcf97; }
  .mode-card:nth-child(3) .mb-fill { background: var(--gold); }
  .mode-card:nth-child(4) .mb-fill { background: #ff9c4a; }
  .mode-card.featured .mb-fill { background: var(--red); }

  /* ══════════════════════════════
     BRAKING
  ══════════════════════════════ */
  #braking {
    position: relative; overflow: hidden;
  }
  #braking::before {
    content:'';
    position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%);
    width: 900px; height: 900px;
    background: radial-gradient(circle, rgba(212,43,43,.04) 0%, transparent 65%);
    pointer-events:none;
  }
  .braking-layout {
    max-width: 1400px; margin: 0 auto;
    display: grid; grid-template-columns: 1fr 1fr; gap: 100px; align-items: center;
  }
  .brake-distance-visual {
    position: relative;
  }
  .bdv-track {
    position: relative; height: 160px;
    display: flex; align-items: center;
    margin-bottom: 40px;
  }
  .bdv-road {
    position: absolute; bottom: 20px; left: 0; right: 0; height: 2px;
    background: rgba(245,240,232,.08);
  }
  .bdv-car-icon {
    position: absolute; left: 0; bottom: 24px;
    font-size: 40px;
    filter: drop-shadow(0 0 20px rgba(212,43,43,.5));
    animation: carIdle 3s ease-in-out infinite;
  }
  @keyframes carIdle {
    0%,100% { transform: translateY(0); }
    50% { transform: translateY(-2px); }
  }
  .bdv-skid-marks {
    position: absolute; bottom: 26px; left: 10%;
    width: 60%; height: 6px;
    background: linear-gradient(90deg, var(--red) 0%, rgba(212,43,43,.2) 50%, transparent 100%);
    border-radius: 2px;
    opacity: .4;
  }
  .bdv-marker {
    position: absolute; bottom: 28px;
    width: 2px; height: 20px;
    background: var(--gold);
  }
  .bdv-marker.start { left: 8%; }
  .bdv-marker.end { left: 70%; }
  .bdv-dist-label {
    position: absolute; top: 60px; left: 8%;
    right: 30%;
    text-align: center;
    font-family: 'Bebas Neue'; font-size: clamp(48px,6vw,80px);
    color: var(--white); line-height: 1;
  }
  .bdv-dist-label em { font-style:normal; color: var(--gold); font-size: .55em; margin-left: 4px; }
  .bdv-dist-sub {
    font-family: 'Barlow Condensed'; font-size: 11px;
    letter-spacing: 3px; text-transform: uppercase; color: var(--gray); margin-top: 4px;
  }

  .brake-specs { list-style: none; }
  .bsp-row {
    display: flex; gap: 20px; padding: 20px 0;
    border-bottom: 1px solid rgba(245,240,232,.05);
  }
  .bsp-icon {
    width: 6px; height: 6px; background: var(--red);
    border-radius: 50%; flex-shrink:0; margin-top: 6px;
  }
  .bsp-body {}
  .bsp-title {
    font-family: 'Barlow Condensed'; font-size: 13px; letter-spacing: 3px;
    text-transform: uppercase; color: var(--white); margin-bottom: 4px;
  }
  .bsp-desc { font-size: 13px; line-height: 1.6; color: rgba(245,240,232,.45); }

  /* ══════════════════════════════
     COMPARE GRID (lap records)
  ══════════════════════════════ */
  #records {
    background: var(--dark-2);
    position: relative; overflow: hidden;
  }
  .records-layout { max-width: 1400px; margin: 0 auto; }
  .track-records {
    margin-top: 60px;
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 2px;
  }
  .tr-card {
    padding: 40px 32px; background: rgba(0,0,0,.3);
    border: 1px solid rgba(245,240,232,.04);
    position: relative; overflow: hidden;
    transition: border-color .3s, background .3s;
  }
  .tr-card:hover { border-color: rgba(201,168,76,.15); background: rgba(15,12,8,.5); }
  .tr-card::after {
    content:''; position:absolute; bottom:0; left:0; right:0; height:2px;
    background: linear-gradient(90deg, transparent, var(--gold), transparent);
    transform: scaleX(0); transform-origin: center;
    transition: transform .4s;
  }
  .tr-card:hover::after { transform: scaleX(1); }
  .tr-track {
    font-family: 'Barlow Condensed'; font-size: 10px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--gold); margin-bottom: 16px;
  }
  .tr-name {
    font-family: 'Bebas Neue'; font-size: 28px; letter-spacing: 2px;
    color: var(--white); margin-bottom: 8px;
  }
  .tr-time {
    font-family: 'Bebas Neue'; font-size: clamp(48px,6vw,72px);
    color: var(--white); letter-spacing: -1px; line-height:1;
  }
  .tr-time em { font-style:normal; color: var(--red); }
  .tr-model {
    font-family: 'Barlow Condensed'; font-size: 12px; letter-spacing: 2px;
    text-transform: uppercase; color: rgba(245,240,232,.35); margin-top: 12px;
  }
  .tr-badge {
    position: absolute; top: 20px; right: 20px;
    background: var(--red); color: var(--white);
    font-family: 'Barlow Condensed'; font-size: 9px; letter-spacing: 3px;
    text-transform: uppercase; padding: 4px 10px;
  }

  /* ══════════════════════════════
     CTA
  ══════════════════════════════ */
  #cta-p {
    text-align: center; padding: 140px 60px;
    position: relative; overflow: hidden;
    background:
      radial-gradient(ellipse 80% 60% at 50% 50%, rgba(212,43,43,.08) 0%, transparent 70%),
      var(--dark);
  }
  #cta-p::before {
    content:'VELOCITY';
    position: absolute;
    font-family: 'Bebas Neue'; font-size: clamp(120px,22vw,320px);
    color: transparent; -webkit-text-stroke: 1px rgba(201,168,76,.03);
    left:50%; top:50%; transform: translate(-50%,-50%);
    letter-spacing: -5px; pointer-events:none; white-space:nowrap;
  }
  .cta-tagline-p {
    font-family: 'Barlow Condensed'; font-size: 12px; letter-spacing: 6px;
    text-transform: uppercase; color: var(--gold); margin-bottom: 24px;
  }
  .cta-title-p {
    font-family: 'Bebas Neue';
    font-size: clamp(60px, 10vw, 130px);
    line-height: .9; letter-spacing: 3px;
    color: var(--white); margin-bottom: 48px;
  }
  .cta-title-p span { color: var(--red); text-shadow: 0 0 60px rgba(212,43,43,.4); }
  .cta-actions-p { display: flex; gap: 20px; justify-content: center; flex-wrap: wrap; }
  .btn-primary {
    font-family: 'Barlow Condensed'; font-size: 13px; letter-spacing: 4px;
    text-transform: uppercase; text-decoration: none;
    background: var(--gold); color: var(--dark); padding: 18px 48px;
    clip-path: polygon(14px 0%, 100% 0%, calc(100% - 14px) 100%, 0% 100%);
    transition: background .3s, transform .2s;
    display: inline-block;
  }
  .btn-primary:hover { background: var(--gold-light); transform: translateY(-2px); }
  .btn-ghost {
    font-family: 'Barlow Condensed'; font-size: 13px; letter-spacing: 4px;
    text-transform: uppercase; text-decoration: none;
    border: 1px solid rgba(245,240,232,.25); color: var(--white); padding: 17px 48px;
    clip-path: polygon(14px 0%, 100% 0%, calc(100% - 14px) 100%, 0% 100%);
    transition: border-color .3s, background .3s, transform .2s;
    display: inline-block;
  }
  .btn-ghost:hover { border-color: var(--gold); background: rgba(201,168,76,.06); transform: translateY(-2px); }

  /* ── FOOTER ── */
  footer { background: #050505; padding: 80px 60px 40px; }
  .footer-top {
    display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 60px;
    padding-bottom: 60px; border-bottom: 1px solid rgba(245,240,232,.06);
  }
  .footer-logo {
    font-family: 'Bebas Neue'; font-size: 28px; letter-spacing: 8px; color: var(--white);
    display: block; margin-bottom: 16px;
  }
  .footer-brand p { font-size: 13px; line-height: 1.8; color: rgba(245,240,232,.35); }
  .footer-col h4 {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 4px;
    text-transform: uppercase; color: var(--gold); margin-bottom: 20px;
  }
  .footer-col ul { list-style: none; display: flex; flex-direction: column; gap: 10px; }
  .footer-col a {
    font-size: 13px; color: rgba(245,240,232,.4); text-decoration: none;
    transition: color .3s;
  }
  .footer-col a:hover { color: var(--white); }
  .footer-bottom {
    padding-top: 32px; display: flex; justify-content: space-between; align-items: center;
    flex-wrap: wrap; gap: 16px;
  }
  .footer-copy { font-size: 12px; color: rgba(245,240,232,.2); letter-spacing: 1px; }
  .footer-social { display: flex; gap: 24px; }
  .social-link {
    font-family: 'Barlow Condensed'; font-size: 11px; letter-spacing: 3px;
    text-transform: uppercase; color: rgba(245,240,232,.3); text-decoration: none;
    transition: color .3s;
  }
  .social-link:hover { color: var(--gold); }

  @media (max-width: 900px) {
    nav { padding: 0 24px; }
    .nav-links, .nav-cta { display: none; }
    .nav-hamburger { display: flex; }
    .mobile-menu { display: flex; }
    section { padding: 80px 24px; }
    hr.divider { margin: 0 24px; }
    .hero-stats-strip { grid-template-columns: repeat(2, 1fr); }
    .hss-item { padding: 20px 20px; }
    .hss-item:nth-child(2) { border-right: none; }
    .hss-item:nth-child(3) { border-right: 1px solid rgba(201,168,76,.08); }
    .engine-layout, .aero-layout, .braking-layout { grid-template-columns: 1fr; gap: 48px; }
    .aero-text-col { order: 2; }
    .aero-visual-col { order: 1; }
    .accel-header { grid-template-columns: 1fr; gap: 24px; }
    .chassis-header { grid-template-columns: 1fr; gap: 40px; }
    .modes-header { grid-template-columns: 1fr; gap: 24px; }
    .modes-grid { grid-template-columns: repeat(2, 1fr); gap: 8px; }
    .mode-card:last-child { grid-column: 1 / -1; }
    .suspension-grid { grid-template-columns: 1fr; gap: 2px; }
    .track-records { grid-template-columns: 1fr; gap: 8px; }
    .footer-top { grid-template-columns: 1fr 1fr; gap: 40px; }
    footer { padding: 60px 24px 32px; }
    #acceleration::after { display: none; }
    .wb-bar-name { width: 80px; font-size: 10px; }
  }
  @media (max-width: 500px) {
    .hero-stats-strip { grid-template-columns: 1fr 1fr; }
    .modes-grid { grid-template-columns: 1fr; }
    .mode-card:last-child { grid-column: auto; }
    .footer-top { grid-template-columns: 1fr; }
  }
  @keyframes crankSpin {
    from { transform: rotate(0deg); }
    to   { transform: rotate(360deg); }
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
  <a href="velossa-performance.php" style="color:var(--gold)">Performance</a>
  <a href="velossa-heritage.php">Heritage</a>
  <a href="velossa-racing.php">Racing</a>
  <a href="#" class="mobile-cta">Buy</a>
</div>

<!-- NAV -->
<nav id="navbar">
  <a href="index.php" class="nav-logo">
    <div class="logo-emblem"></div>
    VELOSSA
  </a>
  <ul class="nav-links">
    <li><a href="velossa-models.php">Models</a></li>
    <li><a href="velossa-performance.php" class="active">Performance</a></li>
    <li><a href="velossa-racing.php">Racing</a></li>
    <li><a href="velossa-heritage.php">Heritage</a></li>
    
  </ul>
  <a href="#" class="nav-cta">Buy</a>
  <button class="nav-hamburger" id="hamburger" aria-label="Menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- ══════════ HERO ══════════ -->
<section id="hero-performance">
  <div class="hero-bg-perf"></div>
  <div class="hero-scanlines"></div>
  <div class="hero-grid-p"></div>
  <div class="hero-speed-lines"></div>
  <div class="hero-ghost-text">VELOSSA</div>

  <div class="hero-content-p">
    <div class="hero-eyebrow-p">Engineering Excellence</div>
    <h1 class="hero-title-p" style="margin-top: 210px;">
      <em>BORN</em>
      DOMINATE
    </h1>
    <p class="hero-sub-p"><?php echo htmlspecialchars($car['model_code']); ?> — <?php echo htmlspecialchars($engine['configuration'] ?? 'V12'); ?> · <?php echo htmlspecialchars($engine['max_power_bhp'] ?? $car['power_hp']); ?> BHP · <?php echo htmlspecialchars($car['accel_0_100_s']); ?>s 0–100</p>
  </div>
  
  <div class="hero-stats-strip">
    <div class="hss-item">
      <div class="hss-num"><span id="cnt-bhp">0</span><span>BHP</span></div>
      <div class="hss-label">Power Output</div>
      <div class="hss-desc"><?php echo htmlspecialchars($engine['induction_type'] ?? 'Naturally aspirated'); ?> <?php echo htmlspecialchars($engine['configuration'] ?? 'V12'); ?></div>
    </div>
    <div class="hss-item">
      <div class="hss-num"><span id="cnt-zero">0.0</span><span>s</span></div>
      <div class="hss-label">0–100 km/h</div>
      <div class="hss-desc">Launch control equipped</div>
    </div>
    <div class="hss-item">
      <div class="hss-num"><span id="cnt-top">0</span><span>km/h</span></div>
      <div class="hss-label">Top Speed</div>
      <div class="hss-desc">Electronically governed</div>
    </div>
    <div class="hss-item">
      <div class="hss-num"><span id="cnt-mass">0</span><span>kg</span></div>
      <div class="hss-label">Dry Weight</div>
      <div class="hss-desc">Carbon fibre monocoque</div>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ ENGINE ══════════ -->
<section id="engine">
  <div class="engine-layout">
    <div class="engine-visual reveal-left">
      <div class="engine-diagram-wrap">
        <div class="engine-svg-bg"></div>
        <div class="engine-pulse-ring"></div>
        <div class="engine-pulse-ring"></div>
        <div class="engine-pulse-ring"></div>
        <svg viewBox="0 0 400 400" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <radialGradient id="engGrad" cx="50%" cy="50%" r="50%">
              <stop offset="0%" stop-color="rgba(212,43,43,0.15)"/>
              <stop offset="100%" stop-color="transparent"/>
            </radialGradient>
          </defs>
          <rect x="110" y="130" width="180" height="140" rx="4" fill="none" stroke="rgba(201,168,76,0.15)" stroke-width="1"/>
          <g stroke="rgba(201,168,76,0.5)" stroke-width="1.2" fill="none">
            <line x1="140" y1="130" x2="120" y2="80"/>
            <line x1="160" y1="130" x2="140" y2="80"/>
            <line x1="180" y1="130" x2="160" y2="80"/>
            <line x1="200" y1="130" x2="180" y2="80"/>
            <line x1="220" y1="130" x2="200" y2="80"/>
            <line x1="240" y1="130" x2="220" y2="80"/>
          </g>
          <g stroke="rgba(212,43,43,0.45)" stroke-width="1.2" fill="none">
            <line x1="160" y1="270" x2="140" y2="320"/>
            <line x1="180" y1="270" x2="160" y2="320"/>
            <line x1="200" y1="270" x2="180" y2="320"/>
            <line x1="220" y1="270" x2="200" y2="320"/>
            <line x1="240" y1="270" x2="220" y2="320"/>
            <line x1="260" y1="270" x2="240" y2="320"/>
          </g>
          <rect x="110" y="68" width="120" height="16" rx="2" fill="none" stroke="rgba(201,168,76,0.3)" stroke-width="1"/>
          <rect x="130" y="316" width="120" height="16" rx="2" fill="none" stroke="rgba(212,43,43,0.3)" stroke-width="1"/>
          <circle cx="200" cy="200" r="28" fill="none" stroke="rgba(201,168,76,0.5)" stroke-width="1.5" stroke-dasharray="6 4"/>
          <circle cx="200" cy="200" r="8" fill="rgba(201,168,76,0.4)"/>
          <g id="crankGroup" style="transform-origin:200px 200px; animation:crankSpin 1.8s linear infinite;">
            <line x1="200" y1="200" x2="200" y2="172" stroke="rgba(212,43,43,0.7)" stroke-width="2" stroke-linecap="round"/>
            <line x1="200" y1="200" x2="224" y2="210" stroke="rgba(212,43,43,0.4)" stroke-width="1.5" stroke-linecap="round"/>
          </g>
          <text x="200" y="410" text-anchor="middle" font-family="'Bebas Neue',sans-serif" font-size="13" fill="rgba(201,168,76,0.4)" letter-spacing="4">
            <?php echo htmlspecialchars($engine['displacement_litres'] ?? '6.5'); ?>L <?php echo htmlspecialchars($engine['configuration'] ?? 'V12'); ?> <?php echo htmlspecialchars($engine['induction_type'] ?? 'NATURALLY ASPIRATED'); ?>
          </text>
          <rect x="110" y="130" width="20" height="1" fill="rgba(201,168,76,0.4)"/>
          <rect x="110" y="130" width="1" height="20" fill="rgba(201,168,76,0.4)"/>
          <rect x="270" y="130" width="20" height="1" fill="rgba(201,168,76,0.4)"/>
          <rect x="289" y="130" width="1" height="20" fill="rgba(201,168,76,0.4)"/>
          <rect x="110" y="269" width="20" height="1" fill="rgba(201,168,76,0.4)"/>
          <rect x="110" y="250" width="1" height="20" fill="rgba(201,168,76,0.4)"/>
          <rect x="270" y="269" width="20" height="1" fill="rgba(201,168,76,0.4)"/>
          <rect x="289" y="250" width="1" height="20" fill="rgba(201,168,76,0.4)"/>
        </svg>
      </div>
    </div>

    <div class="engine-text reveal-right">
      <div class="section-eyebrow">The Heart</div>
      <h2 class="section-title">V12<br><span>SYMPHONY</span></h2>
      <p class="body-text">Twelve cylinders, <?php echo htmlspecialchars($engine['displacement_litres'] ?? '6.5'); ?> litres of pure displacement. No forced induction. No shortcuts. The <?php echo htmlspecialchars($car['model_code']); ?>'s engine is an argument against the idea that more technology equals more sensation.</p>
      <p class="body-text">Paired with a <?php echo htmlspecialchars($engine['hybrid_voltage_v'] ?? '48'); ?>V mild-hybrid recuperation system, it delivers instantaneous response at any revolution — from idle rumble to a <?php echo number_format($engine['redline_rpm'] ?? 9200); ?> RPM crescendo that the road-car world has never witnessed.</p>
      <ul class="engine-spec-table">
        <li class="est-row"><span class="est-key">Configuration</span><span class="est-val"><?php echo htmlspecialchars($engine['configuration'] ?? 'V12 — 65°'); ?></span></li>
        <li class="est-row"><span class="est-key">Displacement</span><span class="est-val"><?php echo htmlspecialchars($engine['displacement_litres'] ?? '6.5'); ?><em>L</em></span></li>
        <li class="est-row"><span class="est-key">Max Power</span><span class="est-val"><?php echo htmlspecialchars($engine['max_power_bhp'] ?? '980'); ?><em>BHP</em></span></li>
        <li class="est-row"><span class="est-key">Peak Torque</span><span class="est-val"><?php echo htmlspecialchars($engine['peak_torque_nm'] ?? '850'); ?><em>Nm</em></span></li>
        <li class="est-row"><span class="est-key">Redline</span><span class="est-val"><?php echo number_format($engine['redline_rpm'] ?? 9200); ?><em>RPM</em></span></li>
        <li class="est-row"><span class="est-key">Hybrid Assist</span><span class="est-val"><?php echo htmlspecialchars($engine['hybrid_voltage_v'] ?? '48'); ?><em>V</em></span></li>
        <li class="est-row"><span class="est-key">Transmission</span><span class="est-val"><?php echo htmlspecialchars($engine['transmission'] ?? '7-spd DCT'); ?></span></li>
        <li class="est-row"><span class="est-key">Drive</span><span class="est-val"><?php echo htmlspecialchars($engine['drive_layout'] ?? 'AWD'); ?></span></li>
      </ul>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ ACCELERATION ══════════ -->
<section id="acceleration">
  <div class="accel-layout">
    <div class="accel-header">
      <div class="reveal">
        <div class="section-eyebrow">0 to Everywhere</div>
        <div class="accel-big-num">
          <em><?php echo htmlspecialchars($car['accel_0_100_s']); ?></em>
          <span>seconds</span><br>
          0 – 100 km/h
        </div>
      </div>
      <p class="accel-blurb reveal">Launch control engages AWD torque vectoring, apportioning power to all four wheels within 12 milliseconds of launch signal. The result is mechanical violence, beautifully controlled.</p>
    </div>

    <div class="speed-timeline reveal" id="speedTimeline">
      <div class="speed-track"></div>
      <div class="speed-track-fill" id="speedFill"></div>
      <div class="speed-nodes">
        <?php $delay = 0; foreach ($milestones as $index => $ms): ?>
        <div class="sn-item" data-delay="<?php echo $delay; ?>">
          <div class="sn-dot"></div>
          <div class="sn-speed"><?php echo $ms['speed_kmh']; ?><em>km/h</em></div>
          <div class="sn-time"><?php echo htmlspecialchars($ms['time_s']); ?></div>
        </div>
        <?php $delay += 400; endforeach; ?>
      </div>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ AERODYNAMICS ══════════ -->
<section id="aero">
  <div class="aero-layout">
    <div class="aero-text-col reveal-left">
      <div class="section-eyebrow">Aerodynamics</div>
      <h2 class="section-title">AIR IS<br><span style="color:var(--gold)">WEAPONISED</span></h2>
      <p class="body-text">Every surface of the <?php echo htmlspecialchars($car['model_code']); ?>'s bodywork was developed in <?php echo number_format($aero_stats['cfd_hours'] ?? 2400); ?> hours of computational fluid dynamics simulation and <?php echo $aero_stats['wind_tunnel_hours'] ?? 180; ?> hours of wind tunnel testing. The air isn't just managed — it's put to work.</p>

      <div class="df-gauge">
        <div class="df-gauge-num"><?php echo htmlspecialchars($aero_stats['peak_downforce_kg'] ?? '840'); ?><em>kg</em></div>
        <div class="df-gauge-text">
          <div class="df-gauge-label">Peak Downforce</div>
          <div class="df-gauge-desc">Generated at <?php echo $aero_stats['measurement_speed_kmh'] ?? 300; ?> km/h with active aero deployed. More downforce than the car weighs.</div>
        </div>
      </div>

      <ul class="aero-callouts" style="margin-top:32px;">
        <?php foreach ($aero_components as $comp): ?>
        <li class="ac-item">
          <div class="ac-num">0<?php echo $comp['component_num']; ?></div>
          <div class="ac-body">
            <div class="ac-title"><?php echo htmlspecialchars($comp['title']); ?></div>
            <div class="ac-desc"><?php echo htmlspecialchars($comp['description']); ?></div>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="aero-visual-col reveal-right">
      <div class="aero-diagram">
        <svg viewBox="0 0 520 280" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <marker id="arrowGold" markerWidth="6" markerHeight="6" refX="3" refY="3" orient="auto">
              <polygon points="0,0 6,3 0,6" fill="rgba(201,168,76,0.7)"/>
            </marker>
            <marker id="arrowRed" markerWidth="6" markerHeight="6" refX="3" refY="3" orient="auto">
              <polygon points="0,0 6,3 0,6" fill="rgba(212,43,43,0.7)"/>
            </marker>
          </defs>
          <path d="M60,200 L80,200 Q85,200 90,195 L100,160 Q130,100 180,80 L300,72 Q340,70 370,90 L420,130 L450,150 L460,200 Z" fill="rgba(255,255,255,0.04)" stroke="rgba(201,168,76,0.3)" stroke-width="1.5"/>
          <circle cx="140" cy="200" r="28" fill="none" stroke="rgba(245,240,232,0.15)" stroke-width="2"/>
          <circle cx="140" cy="200" r="12" fill="rgba(245,240,232,0.05)" stroke="rgba(201,168,76,0.3)" stroke-width="1"/>
          <circle cx="390" cy="200" r="28" fill="none" stroke="rgba(245,240,232,0.15)" stroke-width="2"/>
          <circle cx="390" cy="200" r="12" fill="rgba(245,240,232,0.05)" stroke="rgba(201,168,76,0.3)" stroke-width="1"/>
          <rect x="430" y="90" width="60" height="6" rx="1" fill="rgba(201,168,76,0.25)" stroke="rgba(201,168,76,0.4)" stroke-width="1"/>
          <line x1="450" y1="96" x2="455" y2="130" stroke="rgba(201,168,76,0.3)" stroke-width="1"/>
          <line x1="475" y1="96" x2="470" y2="130" stroke="rgba(201,168,76,0.3)" stroke-width="1"/>
          <rect x="58" y="196" width="50" height="5" rx="1" fill="rgba(201,168,76,0.2)" stroke="rgba(201,168,76,0.35)" stroke-width="1"/>
          <line x1="200" y1="215" x2="200" y2="235" stroke="rgba(212,43,43,0.5)" stroke-width="1.5" marker-end="url(#arrowRed)"/>
          <line x1="250" y1="218" x2="250" y2="238" stroke="rgba(212,43,43,0.5)" stroke-width="1.5" marker-end="url(#arrowRed)"/>
          <line x1="300" y1="218" x2="300" y2="238" stroke="rgba(212,43,43,0.5)" stroke-width="1.5" marker-end="url(#arrowRed)"/>
          <text x="255" y="255" text-anchor="middle" font-family="'Barlow Condensed',sans-serif" font-size="9" fill="rgba(212,43,43,0.6)" letter-spacing="2">DOWNFORCE</text>
          <path d="M20,60 C80,55 120,65 160,72" fill="none" stroke="rgba(201,168,76,0.35)" stroke-width="1.2" marker-end="url(#arrowGold)"/>
          <path d="M20,50 C90,40 140,50 200,60" fill="none" stroke="rgba(201,168,76,0.25)" stroke-width="1" marker-end="url(#arrowGold)"/>
          <path d="M320,72 C360,75 400,95 440,88" fill="none" stroke="rgba(201,168,76,0.3)" stroke-width="1.2" marker-end="url(#arrowGold)"/>
          <path d="M330,62 C370,60 415,80 455,82" fill="none" stroke="rgba(201,168,76,0.2)" stroke-width="1" marker-end="url(#arrowGold)"/>
          <text x="260" y="44" text-anchor="middle" font-family="'Barlow Condensed',sans-serif" font-size="9" fill="rgba(201,168,76,0.4)" letter-spacing="2">HIGH-PRESSURE ZONE</text>
          <circle cx="80" cy="196" r="8" fill="none" stroke="rgba(201,168,76,0.5)" stroke-width="1"/>
          <text x="80" y="200" text-anchor="middle" font-family="'Bebas Neue',sans-serif" font-size="9" fill="rgba(201,168,76,0.8)">1</text>
          <circle cx="458" cy="90" r="8" fill="none" stroke="rgba(201,168,76,0.5)" stroke-width="1"/>
          <text x="458" y="94" text-anchor="middle" font-family="'Bebas Neue',sans-serif" font-size="9" fill="rgba(201,168,76,0.8)">2</text>
          <circle cx="250" cy="210" r="8" fill="none" stroke="rgba(212,43,43,0.6)" stroke-width="1"/>
          <text x="250" y="214" text-anchor="middle" font-family="'Bebas Neue',sans-serif" font-size="9" fill="rgba(212,43,43,0.9)">3</text>
        </svg>
      </div>

      <div style="margin-top:20px; display:flex; gap:2px;">
        <div style="flex:1; padding:20px; background:rgba(201,168,76,0.04); border:1px solid rgba(201,168,76,0.08); text-align:center;">
          <div style="font-family:'Bebas Neue';font-size:42px;color:var(--white);line-height:1;"><?php echo number_format($aero_stats['drag_coefficient'] ?? 0.31, 3); ?><span style="font-size:.5em;color:var(--gold);">Cd</span></div>
          <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:3px;text-transform:uppercase;color:var(--gray);margin-top:4px;">Drag Coefficient</div>
        </div>
        <div style="flex:1; padding:20px; background:rgba(212,43,43,0.04); border:1px solid rgba(212,43,43,0.1); text-align:center;">
          <div style="font-family:'Bebas Neue';font-size:42px;color:var(--white);line-height:1;"><?php echo number_format($aero_stats['lift_to_drag_ratio'] ?? 3.8, 1); ?><span style="font-size:.5em;color:var(--red);">:1</span></div>
          <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:3px;text-transform:uppercase;color:var(--gray);margin-top:4px;">Lift-to-Drag</div>
        </div>
      </div>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ CHASSIS & SUSPENSION ══════════ -->
<section id="chassis">
  <div class="chassis-layout">
    <div class="chassis-header">
      <div class="reveal">
        <div class="section-eyebrow">Structure</div>
        <h2 class="section-title">CARBON<br><span style="color:var(--gold)">BONES</span></h2>
        <p class="body-text">The <?php echo htmlspecialchars($car['model_code']); ?>'s carbon fibre monocoque chassis weighs just <?php echo number_format($chassis_spec['monocoque_weight_kg'] ?? 82, 1); ?> kg yet withstands <?php echo $chassis_spec['cornering_g'] ?? 5; ?>G cornering loads. Stiffness-to-weight ratio surpasses every Formula GT car currently racing.</p>
      </div>
      <div class="weight-breakdown reveal">
        <div class="wb-label">Material Composition by Weight</div>
        <div class="wb-bars" id="wbBars">
          <?php foreach ($materials as $material): ?>
          <div class="wb-bar-row">
            <div class="wb-bar-name"><?php echo htmlspecialchars($material['material']); ?></div>
            <div class="wb-bar-track"><div class="wb-bar-fill" style="--w:<?php echo $material['weight_percent']; ?>%" data-pct="<?php echo $material['weight_percent']; ?>%"></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="suspension-grid">
      <?php foreach ($suspension_items as $susp): ?>
      <div class="susp-card reveal">
        <div class="sc-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="rgba(201,168,76,0.7)" stroke-width="1.5">
            <circle cx="12" cy="12" r="9"/><line x1="12" y1="3" x2="12" y2="7"/><line x1="12" y1="17" x2="12" y2="21"/>
          </svg>
        </div>
        <div class="sc-title"><?php echo htmlspecialchars($susp['component_name']); ?></div>
        <div class="sc-desc"><?php echo htmlspecialchars($susp['description']); ?></div>
        <div class="sc-stat"><?php echo htmlspecialchars($susp['stat_value'] ?? '—'); ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ DRIVE MODES ══════════ -->
<section id="modes">
  <div class="modes-layout">
    <div class="modes-header">
      <div class="reveal">
        <div class="section-eyebrow">Velossa Drive</div>
        <h2 class="section-title">FIVE<br><span style="color:var(--gold)">CHARACTERS</span></h2>
      </div>
      <p class="body-text reveal" style="align-self:end; padding-bottom:12px;">The VELOSSA Drive Mode Selector reconfigures engine mapping, transmission shift speed, suspension stiffness, steering weight, aero position, and stability intervention simultaneously — transforming the car's entire personality.</p>
    </div>

    <div class="modes-grid" id="modesGrid">
      <?php foreach ($drive_modes as $mode): 
        $bars = [];
        if (!empty($mode['bars'])) {
            $segments = explode(';', $mode['bars']);
            foreach ($segments as $seg) {
                $parts = explode('|', $seg);
                if (count($parts) == 2) {
                    $bars[] = ['label' => $parts[0], 'value' => $parts[1]];
                }
            }
        }
        $featuredClass = $mode['is_featured'] ? 'featured' : '';
      ?>
      <div class="mode-card reveal <?php echo $featuredClass; ?>">
        <span class="mode-badge"><?php echo htmlspecialchars($mode['mode_badge']); ?></span>
        <div class="mode-name"><?php echo htmlspecialchars($mode['mode_name']); ?></div>
        <div class="mode-desc"><?php echo htmlspecialchars($mode['description']); ?></div>
        <div class="mode-bars">
          <?php foreach ($bars as $bar): ?>
          <div class="mb-row">
            <span class="mb-label"><?php echo htmlspecialchars($bar['label']); ?></span>
            <div class="mb-track"><div class="mb-fill" style="--w:<?php echo $bar['value']; ?>%"></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ BRAKING ══════════ -->
<section id="braking">
  <div class="braking-layout">
    <div class="reveal-left">
      <div class="section-eyebrow">Braking System</div>
      <h2 class="section-title">STOP<br><span style="color:var(--red)">FASTER</span></h2>
      <p class="body-text">The <?php echo htmlspecialchars($car['model_code']); ?>'s ceramic carbon brake system was co-developed with Velossa's factory racing programme. The same rotors that stop a prototype at Le Mans are now fitted to every road car.</p>

      <div class="brake-distance-visual">
        <div class="bdv-track">
          <div class="bdv-road"></div>
          <div class="bdv-skid-marks"></div>
          <div class="bdv-marker start"></div>
          <div class="bdv-marker end"></div>
          <div class="bdv-dist-label">
            <span><?php echo htmlspecialchars($braking_specs['stopping_distance_100_0_m'] ?? '28'); ?></span><em>m</em>
            <div class="bdv-dist-sub">100–0 km/h</div>
          </div>
          <div class="bdv-car-icon">🏎</div>
        </div>
      </div>

      <ul class="brake-specs">
        <?php foreach ($braking_components as $comp): ?>
        <li class="bsp-row">
          <div class="bsp-icon"></div>
          <div class="bsp-body">
            <div class="bsp-title"><?php echo htmlspecialchars($comp['title']); ?></div>
            <div class="bsp-desc"><?php echo htmlspecialchars($comp['description']); ?></div>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="reveal-right">
      <div style="position:relative; display:flex; flex-direction:column; gap:2px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:2px;">
          <div style="padding:32px 24px; background:var(--dark-2); text-align:center; position:relative; overflow:hidden;">
            <div style="position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--red),transparent);"></div>
            <div style="font-family:'Bebas Neue';font-size:clamp(44px,5vw,64px);color:var(--white);line-height:1;"><?php echo htmlspecialchars($braking_specs['front_rotor_mm'] ?? '430'); ?><span style="font-size:.45em;color:var(--gold);margin-left:2px;">mm</span></div>
            <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:3px;text-transform:uppercase;color:var(--gray);margin-top:6px;">Front Rotor Ø</div>
          </div>
          <div style="padding:32px 24px; background:var(--dark-2); text-align:center; position:relative; overflow:hidden;">
            <div style="position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--red),transparent);"></div>
            <div style="font-family:'Bebas Neue';font-size:clamp(44px,5vw,64px);color:var(--white);line-height:1;"><?php echo htmlspecialchars($braking_specs['front_piston_count'] ?? '10'); ?><span style="font-size:.45em;color:var(--gold);margin-left:2px;">piston</span></div>
            <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:3px;text-transform:uppercase;color:var(--gray);margin-top:6px;">Front Caliper</div>
          </div>
          <div style="padding:32px 24px; background:var(--dark-2); text-align:center;">
            <div style="font-family:'Bebas Neue';font-size:clamp(44px,5vw,64px);color:var(--white);line-height:1;"><?php echo htmlspecialchars($braking_specs['max_disc_temp_c'] ?? '1400'); ?><span style="font-size:.45em;color:var(--red);margin-left:2px;">°C</span></div>
            <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:3px;text-transform:uppercase;color:var(--gray);margin-top:6px;">Max Disc Temp</div>
          </div>
          <div style="padding:32px 24px; background:var(--dark-2); text-align:center;">
            <div style="font-family:'Bebas Neue';font-size:clamp(44px,5vw,64px);color:var(--white);line-height:1;"><?php echo htmlspecialchars($braking_specs['pedal_response_ms'] ?? '2'); ?><span style="font-size:.45em;color:var(--gold);margin-left:2px;">ms</span></div>
            <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:3px;text-transform:uppercase;color:var(--gray);margin-top:6px;">Pedal Response</div>
          </div>
        </div>
        <?php if ($tyres): ?>
        <div style="padding:28px 28px; background:rgba(201,168,76,0.04); border:1px solid rgba(201,168,76,0.08);">
          <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:4px;text-transform:uppercase;color:var(--gold);margin-bottom:12px;">Tyres — <?php echo htmlspecialchars($tyres['brand'] . ' ' . $tyres['compound']); ?></div>
          <div style="display:flex; gap:24px; flex-wrap:wrap;">
            <div>
              <div style="font-family:'Bebas Neue';font-size:28px;color:var(--white);line-height:1;"><?php echo htmlspecialchars($tyres['front_size']); ?></div>
              <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--gray);">Front</div>
            </div>
            <div>
              <div style="font-family:'Bebas Neue';font-size:28px;color:var(--white);line-height:1;"><?php echo htmlspecialchars($tyres['rear_size']); ?></div>
              <div style="font-family:'Barlow Condensed';font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--gray);">Rear</div>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<hr class="divider">

<!-- ══════════ LAP RECORDS ══════════ -->
<section id="records">
  <div class="records-layout">
    <div class="reveal">
      <div class="section-eyebrow">Circuit Performance</div>
      <h2 class="section-title">WHERE<br><span style="color:var(--gold)">LEGENDS</span><br>ARE TIMED</h2>
    </div>
    <div class="track-records">
      <?php foreach ($lap_records as $record): ?>
      <div class="tr-card reveal">
        <?php if ($record['is_record']): ?>
        <div class="tr-badge">Record</div>
        <?php endif; ?>
        <div class="tr-track"><?php echo htmlspecialchars($record['circuit']); ?></div>
        <div class="tr-name"><?php echo htmlspecialchars($record['circuit_nickname']); ?></div>
        <div class="tr-time"><?php echo htmlspecialchars($record['lap_time']); ?></div>
        <div class="tr-model"><?php echo htmlspecialchars($record['record_type']); ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ══════════ CTA ══════════ -->
<section id="cta-p">
  <div class="cta-tagline-p">Feel It For Yourself</div>
  <h2 class="cta-title-p reveal">
    EXPERIENCE<br>
    <span>PURE</span><br>
    VELOCITY
  </h2>
  <div class="cta-actions-p reveal">
    <a href="velossa-buy.php?id=1" class="btn-primary">Buy <?php echo htmlspecialchars($car['model_code']); ?></a>
    <a href="velossa-profile.php" class="btn-ghost">Open My Profile</a>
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
    document.querySelectorAll('a,button,.mode-card,.susp-card,.tr-card,.est-row,.sn-item').forEach(el=>{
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

  /* ── Hero stat counters (using DB values from PHP) ── */
  const targetPower = <?php echo $engine['max_power_bhp'] ?? $car['power_hp']; ?>;
  const targetZero = <?php echo $car['accel_0_100_s']; ?>;
  const targetTop = <?php echo $car['top_speed_kmh']; ?>;
  const targetMass = <?php echo $car['dry_weight_kg']; ?>;

  function animateCounter(el, target, duration, decimals=0, delay=0) {
    setTimeout(() => {
      let start = null;
      const step = (ts) => {
        if (!start) start = ts;
        const progress = Math.min((ts - start) / duration, 1);
        const ease = 1 - Math.pow(1 - progress, 3);
        const val = (ease * target).toFixed(decimals);
        el.textContent = decimals > 0 ? val : Math.floor(ease * target);
        if (progress < 1) requestAnimationFrame(step);
        else el.textContent = target.toFixed(decimals);
      };
      requestAnimationFrame(step);
    }, delay);
  }

  const heroObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        animateCounter(document.getElementById('cnt-bhp'), targetPower, 2200, 0, 300);
        animateCounter(document.getElementById('cnt-zero'), targetZero, 2000, 1, 600);
        animateCounter(document.getElementById('cnt-top'), targetTop, 2400, 0, 900);
        animateCounter(document.getElementById('cnt-mass'), targetMass, 2000, 0, 1200);
        heroObserver.disconnect();
      }
    });
  }, { threshold: 0.3 });
  heroObserver.observe(document.querySelector('.hero-stats-strip'));

  /* ── Speed timeline animation ── */
  const timelineEl = document.getElementById('speedTimeline');
  const fillEl = document.getElementById('speedFill');
  const nodes = document.querySelectorAll('.sn-item');

  const tlObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        setTimeout(() => { fillEl.classList.add('go'); }, 400);
        nodes.forEach(node => {
          const delay = parseInt(node.dataset.delay || 0);
          setTimeout(() => node.classList.add('lit'), 400 + delay);
        });
        tlObs.disconnect();
      }
    });
  }, { threshold: 0.4 });
  tlObs.observe(timelineEl);

  /* ── Weight bars ── */
  const wbObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.querySelectorAll('.wb-bar-fill').forEach((bar, i) => {
          setTimeout(() => bar.classList.add('go'), i * 180);
        });
        wbObs.unobserve(entry.target);
      }
    });
  }, { threshold: 0.4 });
  const wbSection = document.getElementById('wbBars');
  if (wbSection) wbObs.observe(wbSection.closest('.weight-breakdown'));

  /* ── Mode bars ── */
  const modeObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.querySelectorAll('.mb-fill').forEach((bar, i) => {
          setTimeout(() => bar.classList.add('go'), i * 100);
        });
        modeObs.unobserve(entry.target);
      }
    });
  }, { threshold: 0.2 });
  document.getElementById('modesGrid').querySelectorAll('.mode-card').forEach(card => {
    modeObs.observe(card);
  });
</script>
</body>
</html>