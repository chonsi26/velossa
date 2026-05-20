<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — drivers.php
//  Manage factory drivers + driver stats
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

// ── POST handler ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? '';

    if ($action === 'delete_driver') {
        $pdo->prepare("DELETE FROM drivers WHERE id=?")->execute([(int)$_POST['id']]);
        flash_set('success', 'Driver deleted.');
        header('Location: ' . admin_url('drivers.php')); exit;
    }

    if ($action === 'add_stat') {
        $pdo->prepare("INSERT INTO driver_stats (driver_id,stat_key,stat_value,stat_label,sort_order) VALUES (?,?,?,?,?)")
            ->execute([(int)$_POST['driver_id'], trim($_POST['stat_key']??''), trim($_POST['stat_value']??''), trim($_POST['stat_label']??''), (int)($_POST['sort_order']??0)]);
        flash_set('success', 'Stat added.');
        header('Location: ' . admin_url('drivers.php?edit=' . (int)$_POST['driver_id'])); exit;
    }

    if ($action === 'delete_stat') {
        $pdo->prepare("DELETE FROM driver_stats WHERE id=?")->execute([(int)$_POST['stat_id']]);
        flash_set('success', 'Stat removed.');
        header('Location: ' . admin_url('drivers.php?edit=' . (int)$_POST['driver_id'])); exit;
    }

    // Save / update driver
    $p = [
        'first_name'  => trim($_POST['first_name'] ?? ''),
        'last_name'   => trim($_POST['last_name'] ?? ''),
        'nationality' => trim($_POST['nationality'] ?? ''),
        'flag_emoji'  => trim($_POST['flag_emoji'] ?? ''),
        'car_number'  => (int)($_POST['car_number'] ?? 0),
        'initials'    => strtoupper(substr(trim($_POST['initials'] ?? ''), 0, 3)),
        'role'        => trim($_POST['role'] ?? ''),
        'biography'   => trim($_POST['biography'] ?? ''),
        'is_factory'  => isset($_POST['is_factory']) ? 1 : 0,
        'season_year' => (int)($_POST['season_year'] ?? date('Y')),
    ];
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $pdo->prepare("UPDATE drivers SET first_name=?,last_name=?,nationality=?,flag_emoji=?,car_number=?,initials=?,role=?,biography=?,is_factory=?,season_year=? WHERE id=?")
            ->execute([...array_values($p), $id]);
        flash_set('success', 'Driver updated.');
        header('Location: ' . admin_url('drivers.php?edit=' . $id)); exit;
    } else {
        $pdo->prepare("INSERT INTO drivers (first_name,last_name,nationality,flag_emoji,car_number,initials,role,biography,is_factory,season_year) VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute(array_values($p));
        $newId = (int)$pdo->lastInsertId();
        flash_set('success', 'Driver created.');
        header('Location: ' . admin_url('drivers.php?edit=' . $newId)); exit;
    }
}

// ── Data ───────────────────────────────────────────────────
$drivers = $pdo->query("SELECT * FROM drivers ORDER BY car_number")->fetchAll();

$editId  = (int)($_GET['edit'] ?? 0);
$editing = null;
$editStats = [];
if ($editId) {
    foreach ($drivers as $d) { if ((int)$d['id'] === $editId) { $editing = $d; break; } }
    if ($editing) {
        $s = $pdo->prepare("SELECT * FROM driver_stats WHERE driver_id=? ORDER BY sort_order");
        $s->execute([$editId]);
        $editStats = $s->fetchAll();
    }
}

admin_head('Drivers');
?>

<div style="display:grid;grid-template-columns:1fr <?= $editing ? '380px' : '360px' ?>;gap:22px;align-items:start">

  <!-- ── Driver List ── -->
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Factory Drivers (<?= count($drivers) ?>)</span>
        <a href="<?= h(admin_url('drivers.php')) ?>" class="btn btn-primary btn-sm">+ Add Driver</a>
      </div>
      <table class="data-table">
        <thead><tr><th>#</th><th>Driver</th><th>Nationality</th><th>Role</th><th>Factory</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($drivers as $d): ?>
        <tr style="<?= ($editId === (int)$d['id']) ? 'background:rgba(201,168,76,.06)' : '' ?>">
          <td style="font-size:20px;font-weight:700;color:var(--gold)"><?= (int)$d['car_number'] ?></td>
          <td>
            <div style="font-weight:600"><?= h($d['first_name'] . ' ' . $d['last_name']) ?></div>
            <div style="font-size:10px;color:var(--muted);font-family:monospace"><?= h($d['initials']) ?></div>
          </td>
          <td><?= h($d['flag_emoji']) ?> <?= h($d['nationality']) ?></td>
          <td style="font-size:11px"><?= h($d['role']) ?></td>
          <td><?= $d['is_factory'] ? '<span class="badge badge-gold">Factory</span>' : '<span class="badge badge-gray">Customer</span>' ?></td>
          <td>
            <div class="actions">
              <a href="<?= h(admin_url('drivers.php?edit=' . (int)$d['id'])) ?>" class="btn btn-ghost btn-sm">Edit</a>
              <form method="POST" onsubmit="return confirm('Delete driver?')">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="delete_driver">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <button class="btn btn-danger btn-sm">Del</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Stats panel (only when editing) -->
    <?php if ($editing): ?>
    <div class="card">
      <div class="card-header"><span class="card-title">Driver Stats — <?= h($editing['first_name'] . ' ' . $editing['last_name']) ?></span></div>
      <div class="card-body">
        <?php if ($editStats): ?>
        <table class="data-table" style="margin-bottom:16px">
          <thead><tr><th>Key</th><th>Value</th><th>Label</th><th>Order</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($editStats as $st): ?>
          <tr>
            <td style="font-size:11px;color:var(--muted);font-family:monospace"><?= h($st['stat_key']) ?></td>
            <td style="font-weight:700;color:var(--gold)"><?= h($st['stat_value']) ?></td>
            <td><?= h($st['stat_label']) ?></td>
            <td><?= (int)$st['sort_order'] ?></td>
            <td>
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="delete_stat">
                <input type="hidden" name="stat_id" value="<?= (int)$st['id'] ?>">
                <input type="hidden" name="driver_id" value="<?= (int)$editing['id'] ?>">
                <button class="btn btn-danger btn-sm">Del</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="_action" value="add_stat">
          <input type="hidden" name="driver_id" value="<?= (int)$editing['id'] ?>">
          <div class="inline-form">
            <input type="text" name="stat_key"   placeholder="Key (e.g. race_wins)" required>
            <input type="text" name="stat_value" placeholder="Value (e.g. 47)"      required>
            <input type="text" name="stat_label" placeholder="Label (e.g. Race Wins)"required>
            <input type="number" name="sort_order" placeholder="Order" value="<?= count($editStats)+1 ?>" style="width:60px">
            <button type="submit" class="btn btn-primary btn-sm">Add</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── Driver Form ── -->
  <div class="card" style="position:sticky;top:80px">
    <div class="card-header">
      <span class="card-title"><?= $editing ? 'Edit Driver' : 'Add Driver' ?></span>
      <?php if ($editing): ?><a href="<?= h(admin_url('drivers.php')) ?>" class="btn btn-ghost btn-sm">✕</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="POST">
        <?= csrf_field() ?>
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label>First Name</label>
            <input type="text" name="first_name" value="<?= h($editing['first_name'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>Last Name</label>
            <input type="text" name="last_name" value="<?= h($editing['last_name'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>Car Number</label>
            <input type="number" name="car_number" value="<?= h((string)($editing['car_number'] ?? '')) ?>" min="1" max="99">
          </div>
          <div class="form-group">
            <label>Initials (3 chars)</label>
            <input type="text" name="initials" value="<?= h($editing['initials'] ?? '') ?>" maxlength="3">
          </div>
          <div class="form-group">
            <label>Nationality</label>
            <input type="text" name="nationality" value="<?= h($editing['nationality'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Flag Emoji</label>
            <input type="text" name="flag_emoji" value="<?= h($editing['flag_emoji'] ?? '') ?>" placeholder="🇮🇹">
          </div>
          <div class="form-group">
            <label>Role</label>
            <input type="text" name="role" value="<?= h($editing['role'] ?? '') ?>" placeholder="Lead Hypercar Driver">
          </div>
          <div class="form-group">
            <label>Season Year</label>
            <input type="number" name="season_year" value="<?= h((string)($editing['season_year'] ?? date('Y'))) ?>">
          </div>
          <div class="form-group">
            <label>Biography</label>
            <textarea name="biography" rows="4"><?= h($editing['biography'] ?? '') ?></textarea>
          </div>
          <div class="form-group">
            <label class="form-check" style="text-transform:none;letter-spacing:0">
              <input type="checkbox" name="is_factory" <?= !empty($editing['is_factory']) || !$editing ? 'checked' : '' ?>>
              Factory driver
            </label>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editing ? 'Update Driver' : 'Add Driver' ?></button>
        </div>
      </form>
    </div>
  </div>

</div>

<?php admin_foot(); ?>