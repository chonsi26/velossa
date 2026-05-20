<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — racing.php
//  Manage race_calendar + race_results
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? '';

    if ($action === 'delete_race') {
        $pdo->prepare("DELETE FROM race_calendar WHERE id=?")->execute([(int)$_POST['id']]);
        flash_set('success', 'Race deleted.');
        header('Location: ' . admin_url('racing.php')); exit;
    }

    if ($action === 'update_result') {
        $calId  = (int)$_POST['calendar_id'];
        $type   = in_array($_POST['result_type'], ['win','podium','upcoming','dnf']) ? $_POST['result_type'] : 'upcoming';
        $pos    = ($_POST['position'] ?? '') !== '' ? (int)$_POST['position'] : null;
        // Upsert result
        $pdo->prepare("INSERT INTO race_results (calendar_id,result_type,position) VALUES (?,?,?) ON DUPLICATE KEY UPDATE result_type=VALUES(result_type),position=VALUES(position)")
            ->execute([$calId,$type,$pos]);
        flash_set('success', 'Result updated.');
        header('Location: ' . admin_url('racing.php')); exit;
    }

    // Save / update race
    $p = [
        'round'        => (int)($_POST['round'] ?? 0),
        'race_date'    => trim($_POST['race_date'] ?? ''),
        'race_name'    => trim($_POST['race_name'] ?? ''),
        'circuit'      => trim($_POST['circuit'] ?? ''),
        'series_class' => trim($_POST['series_class'] ?? ''),
        'season_year'  => (int)($_POST['season_year'] ?? date('Y')),
        'sort_order'   => (int)($_POST['sort_order'] ?? 0),
    ];
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $pdo->prepare("UPDATE race_calendar SET round=?,race_date=?,race_name=?,circuit=?,series_class=?,season_year=?,sort_order=? WHERE id=?")
            ->execute([...array_values($p), $id]);
        // Result
        $type = in_array($_POST['result_type']??'', ['win','podium','upcoming','dnf']) ? $_POST['result_type'] : 'upcoming';
        $pos  = ($_POST['position'] ?? '') !== '' ? (int)$_POST['position'] : null;
        $pdo->prepare("INSERT INTO race_results (calendar_id,result_type,position) VALUES (?,?,?) ON DUPLICATE KEY UPDATE result_type=VALUES(result_type),position=VALUES(position)")
            ->execute([$id,$type,$pos]);
        flash_set('success', 'Race updated.');
    } else {
        $pdo->prepare("INSERT INTO race_calendar (round,race_date,race_name,circuit,series_class,season_year,sort_order) VALUES (?,?,?,?,?,?,?)")
            ->execute(array_values($p));
        $newId = (int)$pdo->lastInsertId();
        $type = in_array($_POST['result_type']??'', ['win','podium','upcoming','dnf']) ? $_POST['result_type'] : 'upcoming';
        $pos  = ($_POST['position'] ?? '') !== '' ? (int)$_POST['position'] : null;
        $pdo->prepare("INSERT INTO race_results (calendar_id,result_type,position) VALUES (?,?,?)")->execute([$newId,$type,$pos]);
        flash_set('success', 'Race added.');
    }
    header('Location: ' . admin_url('racing.php')); exit;
}

// ── Fetch ──────────────────────────────────────────────────
$races = $pdo->query(
    "SELECT rc.*, rr.result_type, rr.position
     FROM race_calendar rc
     LEFT JOIN race_results rr ON rr.calendar_id = rc.id
     ORDER BY rc.sort_order"
)->fetchAll();

$editId  = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($races as $r) { if ((int)$r['id'] === $editId) { $editing = $r; break; } }

// Summary stats
$wins     = count(array_filter($races, fn($r) => $r['result_type'] === 'win'));
$podiums  = count(array_filter($races, fn($r) => $r['result_type'] === 'podium'));
$upcoming = count(array_filter($races, fn($r) => $r['result_type'] === 'upcoming'));

admin_head('Race Calendar');
?>

<div class="stats-grid" style="grid-template-columns:repeat(4,1fr)">
  <div class="stat-card"><div class="stat-val"><?= count($races) ?></div><div class="stat-lbl">Total Rounds</div></div>
  <div class="stat-card"><div class="stat-val" style="color:#C9A84C"><?= $wins ?></div><div class="stat-lbl">Wins</div></div>
  <div class="stat-card"><div class="stat-val" style="color:var(--success)"><?= $podiums ?></div><div class="stat-lbl">Podiums</div></div>
  <div class="stat-card"><div class="stat-val" style="color:var(--muted)"><?= $upcoming ?></div><div class="stat-lbl">Upcoming</div></div>
</div>

<div style="display:grid;grid-template-columns:1fr 360px;gap:22px;align-items:start">

  <!-- ── Race List ── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">2026 Calendar</span>
      <a href="<?= h(admin_url('racing.php')) ?>" class="btn btn-primary btn-sm">+ Add Race</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Rd</th><th>Date</th><th>Race</th><th>Class</th><th>Result</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($races as $r):
        $badge = match($r['result_type'] ?? 'upcoming') {
          'win'     => ['badge-gold',  '1st Win'],
          'podium'  => ['badge-green', 'P' . ($r['position'] ?? '?')],
          'dnf'     => ['badge-red',   'DNF'],
          default   => ['badge-gray',  'Upcoming'],
        };
      ?>
      <tr style="<?= ($editId === (int)$r['id']) ? 'background:rgba(201,168,76,.06)' : '' ?>">
        <td style="font-weight:700;color:var(--gold)"><?= (int)$r['round'] ?></td>
        <td style="font-size:11px;color:var(--muted)"><?= h($r['race_date']) ?></td>
        <td>
          <div style="font-weight:600;font-size:12px"><?= h($r['race_name']) ?></div>
          <div style="font-size:10px;color:var(--muted)"><?= h($r['circuit']) ?></div>
        </td>
        <td><span class="badge badge-gray" style="font-size:10px"><?= h($r['series_class']) ?></span></td>
        <td><span class="badge <?= $badge[0] ?>"><?= h($badge[1]) ?></span></td>
        <td>
          <div class="actions">
            <a href="<?= h(admin_url('racing.php?edit=' . (int)$r['id'])) ?>" class="btn btn-ghost btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete race?')">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="delete_race">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-danger btn-sm">Del</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- ── Form ── -->
  <div class="card" style="position:sticky;top:80px">
    <div class="card-header">
      <span class="card-title"><?= $editing ? 'Edit Race' : 'Add Race' ?></span>
      <?php if ($editing): ?><a href="<?= h(admin_url('racing.php')) ?>" class="btn btn-ghost btn-sm">✕</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="POST">
        <?= csrf_field() ?>
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label>Round</label>
            <input type="number" name="round" value="<?= h((string)($editing['round'] ?? count($races)+1)) ?>" min="1">
          </div>
          <div class="form-group">
            <label>Sort Order</label>
            <input type="number" name="sort_order" value="<?= h((string)($editing['sort_order'] ?? count($races)+1)) ?>" min="0">
          </div>
          <div class="form-group">
            <label>Date <span class="form-hint" style="display:inline">(e.g. 14–15 Jun)</span></label>
            <input type="text" name="race_date" value="<?= h($editing['race_date'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>Season Year</label>
            <input type="number" name="season_year" value="<?= h((string)($editing['season_year'] ?? date('Y'))) ?>">
          </div>
          <div class="form-group">
            <label>Race Name</label>
            <input type="text" name="race_name" value="<?= h($editing['race_name'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>Circuit</label>
            <input type="text" name="circuit" value="<?= h($editing['circuit'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Series Class <span class="form-hint" style="display:inline">(e.g. WEC · Hypercar)</span></label>
            <input type="text" name="series_class" value="<?= h($editing['series_class'] ?? '') ?>">
          </div>

          <!-- Result -->
          <div class="form-group">
            <label>Result</label>
            <select name="result_type">
              <?php foreach (['upcoming','win','podium','dnf'] as $rt): ?>
              <option value="<?= $rt ?>" <?= (($editing['result_type'] ?? 'upcoming') === $rt) ? 'selected' : '' ?>><?= ucfirst($rt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Position <span class="form-hint" style="display:inline">(for podium)</span></label>
            <input type="number" name="position" value="<?= h((string)($editing['position'] ?? '')) ?>" min="1" max="3">
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editing ? 'Update Race' : 'Add Race' ?></button>
        </div>
      </form>
    </div>
  </div>

</div>

<?php admin_foot(); ?>