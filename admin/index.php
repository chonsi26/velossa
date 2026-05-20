<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — index.php (Dashboard)
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

// Gather quick stats
$stats = [
    'models'     => $pdo->query("SELECT COUNT(*) FROM car_models")->fetchColumn(),
    'drivers'    => $pdo->query("SELECT COUNT(*) FROM drivers")->fetchColumn(),
    'milestones' => $pdo->query("SELECT COUNT(*) FROM heritage_milestones")->fetchColumn(),
    'races'      => $pdo->query("SELECT COUNT(*) FROM race_calendar")->fetchColumn(),
    'images'     => $pdo->query("SELECT COUNT(*) FROM images")->fetchColumn(),
    'nav_links'  => $pdo->query("SELECT COUNT(*) FROM nav_links")->fetchColumn(),
];

// Recent models
$recentModels = $pdo->query(
    "SELECT model_code, model_name, base_price_eur, is_featured, is_new, is_sold_out
     FROM car_models ORDER BY id DESC LIMIT 6"
)->fetchAll();

// Upcoming races
$upcomingRaces = $pdo->query(
    "SELECT rc.race_name, rc.race_date, rc.circuit, rr.result_type
     FROM race_calendar rc
     LEFT JOIN race_results rr ON rr.calendar_id = rc.id
     ORDER BY rc.sort_order LIMIT 5"
)->fetchAll();

admin_head('Dashboard');
?>

<div class="stats-grid">
  <?php
  $statItems = [
    ['Car Models',         $stats['models'],     'models.php',    'badge-gold'],
    ['Drivers',            $stats['drivers'],    'drivers.php',   'badge-gold'],
    ['Heritage Milestones',$stats['milestones'], 'heritage.php',  'badge-gray'],
    ['Race Calendar',      $stats['races'],      'racing.php',    'badge-gray'],
    ['Images',             $stats['images'],     'images.php',    'badge-gray'],
    ['Nav Links',          $stats['nav_links'],  'nav.php',       'badge-gray'],
  ];
  foreach ($statItems as [$lbl, $val, $href, $cls]): ?>
  <a href="<?= h(admin_url($href)) ?>" style="text-decoration:none">
    <div class="stat-card">
      <div class="stat-val"><?= h((string)$val) ?></div>
      <div class="stat-lbl"><?= h($lbl) ?></div>
    </div>
  </a>
  <?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:22px">

  <!-- Models -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Car Models</span>
      <a href="<?= h(admin_url('model-form.php')) ?>" class="btn btn-primary btn-sm">+ Add</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Code</th><th>Name</th><th>Price</th><th>Flags</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($recentModels as $m): ?>
      <tr>
        <td><code style="color:var(--gold);font-size:11px"><?= h($m['model_code']) ?></code></td>
        <td style="font-size:12px"><?= h($m['model_name']) ?></td>
        <td style="font-size:12px">€<?= number_format((float)$m['base_price_eur'], 0, '.', ',') ?></td>
        <td>
          <?php if ($m['is_featured']): ?><span class="badge badge-gold">Featured</span><?php endif; ?>
          <?php if ($m['is_new']): ?><span class="badge badge-green">New</span><?php endif; ?>
          <?php if ($m['is_sold_out']): ?><span class="badge badge-red">Sold Out</span><?php endif; ?>
        </td>
        <td><a href="<?= h(admin_url('model-form.php?id=' . urlencode($m['model_code']))) ?>" class="btn btn-ghost btn-sm">Edit</a></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Race Calendar -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">2026 Race Calendar</span>
      <a href="<?= h(admin_url('racing.php')) ?>" class="btn btn-ghost btn-sm">Manage →</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Date</th><th>Race</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($upcomingRaces as $r):
        $badge = match($r['result_type'] ?? 'upcoming') {
          'win'      => ['badge-gold',  'Win'],
          'podium'   => ['badge-green', 'Podium'],
          'dnf'      => ['badge-red',   'DNF'],
          default    => ['badge-gray',  'Upcoming'],
        };
      ?>
      <tr>
        <td style="font-size:11px;color:var(--muted)"><?= h($r['race_date']) ?></td>
        <td style="font-size:12px"><?= h($r['race_name']) ?></td>
        <td><span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

</div>

<!-- Quick Links -->
<div class="card">
  <div class="card-header"><span class="card-title">Quick Actions</span></div>
  <div class="card-body" style="display:flex;gap:10px;flex-wrap:wrap">
    <a href="<?= h(admin_url('company.php')) ?>"  class="btn btn-ghost">Edit Company Info</a>
    <a href="<?= h(admin_url('model-form.php')) ?>" class="btn btn-primary">+ New Car Model</a>
    <a href="<?= h(admin_url('heritage.php')) ?>" class="btn btn-ghost">Manage Heritage</a>
    <a href="<?= h(admin_url('nav.php')) ?>"       class="btn btn-ghost">Nav &amp; Social Links</a>
    <a href="<?= h(admin_url('footer.php')) ?>"    class="btn btn-ghost">Footer Links</a>
    <a href="<?= h(admin_url('drivers.php')) ?>"   class="btn btn-ghost">Manage Drivers</a>
    <a href="<?= h(admin_url('racing.php')) ?>"    class="btn btn-ghost">Race Calendar</a>
    <a href="<?= h(admin_url('images.php')) ?>"    class="btn btn-ghost">Image Registry</a>
  </div>
</div>

<?php admin_foot(); ?>