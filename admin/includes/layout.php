<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — includes/layout.php
//  Header, sidebar, and page-close helpers
// ══════════════════════════════════════════════════════════

function admin_head(string $title = 'Admin'): void {
    $flash = flash_get();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA Admin — <?= h($title) ?></title>
<style>
:root {
  --gold: #C9A84C;
  --red:  #D42B2B;
  --bg:   #0d0d0d;
  --bg2:  #141414;
  --bg3:  #1c1c1c;
  --border: #2a2a2a;
  --text: #e8e0d0;
  --muted: #777;
  --success: #2ecc71;
  --danger:  #e74c3c;
  --info:    #3498db;
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html{font-size:14px}
body{font-family:system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex}

/* ── Sidebar ── */
.sidebar{
  width:220px;min-height:100vh;background:var(--bg2);
  border-right:1px solid var(--border);
  display:flex;flex-direction:column;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto;
}
.sidebar-brand{
  padding:20px 18px 16px;
  border-bottom:1px solid var(--border);
  display:flex;align-items:center;gap:10px;
}
.sidebar-brand .logo{
  font-weight:800;font-size:15px;letter-spacing:3px;color:var(--gold);
}
.sidebar-brand .badge{
  font-size:9px;background:var(--gold);color:#000;padding:2px 5px;border-radius:2px;letter-spacing:1px;
}
nav.sidenav{flex:1;padding:10px 0}
nav.sidenav a{
  display:flex;align-items:center;gap:8px;
  padding:9px 18px;
  color:var(--muted);font-size:12.5px;text-decoration:none;
  border-left:2px solid transparent;
  transition:color .15s,border-color .15s,background .15s;
}
nav.sidenav a:hover{color:var(--text);background:rgba(255,255,255,.03)}
nav.sidenav a.active{color:var(--gold);border-left-color:var(--gold);background:rgba(201,168,76,.06)}
nav.sidenav .nav-section{
  padding:18px 18px 6px;
  font-size:9px;letter-spacing:2px;color:#444;text-transform:uppercase;
}
.sidebar-footer{padding:14px 18px;border-top:1px solid var(--border);font-size:11px;color:var(--muted)}
.sidebar-footer a{color:var(--muted);text-decoration:none}
.sidebar-footer a:hover{color:var(--text)}

/* ── Main ── */
.main{flex:1;display:flex;flex-direction:column;min-width:0}
.topbar{
  background:var(--bg2);border-bottom:1px solid var(--border);
  padding:14px 28px;display:flex;align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:100;
}
.topbar-title{font-size:16px;font-weight:600;letter-spacing:.5px}
.topbar-actions{display:flex;gap:10px;align-items:center}
.content{padding:28px;flex:1}

/* ── Flash ── */
.flash{
  padding:12px 18px;border-radius:4px;margin-bottom:22px;
  font-size:13px;display:flex;align-items:center;gap:8px;
}
.flash.success{background:rgba(46,204,113,.12);border:1px solid rgba(46,204,113,.3);color:var(--success)}
.flash.error  {background:rgba(231,76,60,.12); border:1px solid rgba(231,76,60,.3); color:var(--danger)}
.flash.info   {background:rgba(52,152,219,.12);border:1px solid rgba(52,152,219,.3);color:var(--info)}

/* ── Cards ── */
.card{background:var(--bg2);border:1px solid var(--border);border-radius:6px;margin-bottom:22px}
.card-header{padding:16px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.card-title{font-size:13px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;color:var(--gold)}
.card-body{padding:20px}

/* ── Tables ── */
.data-table{width:100%;border-collapse:collapse;font-size:12.5px}
.data-table th{text-align:left;padding:9px 12px;border-bottom:2px solid var(--border);color:var(--muted);font-weight:600;font-size:11px;text-transform:uppercase;letter-spacing:.8px}
.data-table td{padding:9px 12px;border-bottom:1px solid var(--border);vertical-align:middle}
.data-table tr:last-child td{border-bottom:0}
.data-table tr:hover td{background:rgba(255,255,255,.02)}
.data-table .actions{display:flex;gap:6px;flex-wrap:wrap}

/* ── Badges ── */
.badge{display:inline-flex;align-items:center;padding:2px 7px;border-radius:3px;font-size:10px;font-weight:600;letter-spacing:.5px}
.badge-gold{background:rgba(201,168,76,.18);color:var(--gold)}
.badge-red {background:rgba(212,43,43,.18);color:#e55}
.badge-green{background:rgba(46,204,113,.15);color:var(--success)}
.badge-gray {background:rgba(255,255,255,.07);color:var(--muted)}

/* ── Buttons ── */
.btn{
  display:inline-flex;align-items:center;gap:5px;
  padding:7px 14px;border-radius:4px;border:1px solid transparent;
  font-size:12px;font-weight:600;letter-spacing:.3px;cursor:pointer;
  text-decoration:none;transition:opacity .15s,background .15s;white-space:nowrap;
}
.btn:hover{opacity:.85}
.btn-primary{background:var(--gold);color:#000;border-color:var(--gold)}
.btn-danger {background:var(--danger);color:#fff;border-color:var(--danger)}
.btn-ghost  {background:transparent;color:var(--text);border-color:var(--border)}
.btn-ghost:hover{border-color:var(--gold);color:var(--gold)}
.btn-sm     {padding:4px 10px;font-size:11px}

/* ── Forms ── */
.form-grid{display:grid;gap:16px}
.form-grid.cols-2{grid-template-columns:1fr 1fr}
.form-grid.cols-3{grid-template-columns:1fr 1fr 1fr}
.form-group{display:flex;flex-direction:column;gap:5px}
.form-group.span-2{grid-column:span 2}
.form-group.span-3{grid-column:span 3}
label{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.7px;color:var(--muted)}
input[type=text],input[type=number],input[type=email],input[type=password],
select,textarea{
  background:var(--bg3);border:1px solid var(--border);color:var(--text);
  padding:9px 12px;border-radius:4px;font-size:13px;width:100%;
  transition:border-color .15s;
}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--gold)}
textarea{resize:vertical;min-height:80px}
select option{background:var(--bg3)}
.form-check{display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px}
.form-check input[type=checkbox]{width:15px;height:15px;accent-color:var(--gold);cursor:pointer}
.form-actions{margin-top:24px;display:flex;gap:10px;align-items:center}
.form-hint{font-size:11px;color:var(--muted);margin-top:2px}

/* ── Stats grid ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:22px}
.stat-card{
  background:var(--bg2);border:1px solid var(--border);border-radius:6px;
  padding:16px 18px;
}
.stat-card .stat-val{font-size:26px;font-weight:700;color:var(--gold);line-height:1}
.stat-card .stat-lbl{font-size:11px;color:var(--muted);margin-top:5px;text-transform:uppercase;letter-spacing:.7px}

/* ── Sub-tabs ── */
.tabs{display:flex;gap:0;border-bottom:1px solid var(--border);margin-bottom:22px}
.tab{
  padding:9px 18px;font-size:12px;font-weight:600;cursor:pointer;
  border-bottom:2px solid transparent;text-decoration:none;color:var(--muted);
  margin-bottom:-1px;
}
.tab.active,.tab:hover{color:var(--gold);border-bottom-color:var(--gold)}

/* ── Inline edit ── */
.inline-form{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.inline-form input,
.inline-form select{width:auto;flex:1;min-width:0}

/* ── Responsive ── */
@media(max-width:768px){
  body{flex-direction:column}
  .sidebar{width:100%;min-height:auto;height:auto;position:relative}
  .form-grid.cols-2,.form-grid.cols-3{grid-template-columns:1fr}
  .form-group.span-2,.form-group.span-3{grid-column:span 1}
}
</style>
</head>
<body>

<!-- ══ SIDEBAR ══════════════════════════════════════════ -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <span class="logo">VELOSSA</span>
    <span class="badge">ADMIN</span>
  </div>
  <nav class="sidenav">
    <div class="nav-section">Content</div>
    <?php
    $cur = basename($_SERVER['PHP_SELF']);
    $links = [
      'index.php'    => ['🏠', 'Dashboard'],
      'company.php'  => ['🏢', 'Company Info'],
      'models.php'   => ['🚗', 'Car Models'],
      'heritage.php' => ['📜', 'Heritage'],
      'nav.php'      => ['🔗', 'Navigation'],
      'footer.php'   => ['🦶', 'Footer'],
    ];
    foreach ($links as $file => [$icon, $label]):
      $active = ($cur === $file) ? ' active' : '';
    ?>
      <a href="<?= h(admin_url($file)) ?>" class="<?= $active ?>"><?= $icon ?> <?= $label ?></a>
    <?php endforeach; ?>
    <div class="nav-section">Racing</div>
    <?php
    $rlinks = [
      'drivers.php' => ['🏎️', 'Drivers'],
      'racing.php'  => ['🏁', 'Race Calendar'],
    ];
    foreach ($rlinks as $file => [$icon, $label]):
      $active = ($cur === $file) ? ' active' : '';
    ?>
      <a href="<?= h(admin_url($file)) ?>" class="<?= $active ?>"><?= $icon ?> <?= $label ?></a>
    <?php endforeach; ?>
    <div class="nav-section">Assets</div>
    <a href="<?= h(admin_url('images.php')) ?>" class="<?= ($cur === 'images.php') ? 'active' : '' ?>">🖼️ Images</a>
  </nav>
  <div class="sidebar-footer">
    <a href="../index.php" target="_blank">↗ View Site</a> &nbsp;·&nbsp;
    <a href="<?= h(admin_url('logout.php')) ?>">Logout</a>
  </div>
</aside>

<!-- ══ MAIN ════════════════════════════════════════════ -->
<div class="main">
  <div class="topbar">
    <div class="topbar-title"><?= h($title) ?></div>
    <div class="topbar-actions">
      <span style="color:var(--muted);font-size:11px"><?= h($_SESSION['admin_user'] ?? 'admin') ?></span>
    </div>
  </div>
  <div class="content">
    <?php if ($flash): ?>
    <div class="flash <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div>
    <?php endif; ?>
<?php
}

function admin_foot(): void {
    ?>
  </div><!-- /content -->
</div><!-- /main -->
</body>
</html>
<?php
}