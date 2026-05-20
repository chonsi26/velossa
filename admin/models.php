<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — models.php
//  List all car models with quick actions
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

// ── Delete ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'delete') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM car_models WHERE id = ?")->execute([$id]);
    flash_set('success', 'Model deleted.');
    header('Location: ' . admin_url('models.php'));
    exit;
}

// ── Toggle flag ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'toggle') {
    csrf_check();
    $id    = (int)$_POST['id'];
    $field = in_array($_POST['field'], ['is_featured','is_new','is_sold_out']) ? $_POST['field'] : null;
    if ($field) {
        $pdo->prepare("UPDATE car_models SET `$field` = 1 - `$field` WHERE id = ?")->execute([$id]);
    }
    flash_set('success', 'Flag toggled.');
    header('Location: ' . admin_url('models.php'));
    exit;
}

// ── Fetch ─────────────────────────────────────────────────
$models = $pdo->query(
    "SELECT m.id, m.model_code, m.model_name, m.category_id, c.label AS category,
            m.base_price_eur, m.is_featured, m.is_new, m.is_sold_out,
            m.limited_units, m.sort_order,
            ms.power_hp, ms.accel_0_100_s, ms.top_speed_kmh
     FROM car_models m
     JOIN car_categories c ON c.id = m.category_id
     JOIN model_specs ms ON ms.model_id = m.id
     ORDER BY m.sort_order"
)->fetchAll();

admin_head('Car Models');
?>

<div class="card">
  <div class="card-header">
    <span class="card-title">All Models (<?= count($models) ?>)</span>
    <a href="<?= h(admin_url('model-form.php')) ?>" class="btn btn-primary btn-sm">+ Add Model</a>
  </div>
  <table class="data-table">
    <thead>
      <tr>
        <th>#</th>
        <th>Code</th>
        <th>Name</th>
        <th>Category</th>
        <th>Price (€)</th>
        <th>Specs</th>
        <th>Flags</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($models as $m): ?>
    <tr>
      <td style="color:var(--muted)"><?= (int)$m['sort_order'] ?></td>
      <td><code style="color:var(--gold)"><?= h($m['model_code']) ?></code></td>
      <td>
        <div><?= h($m['model_name']) ?></div>
        <?php if ($m['limited_units']): ?>
          <div style="font-size:10px;color:var(--muted)">Limited: <?= (int)$m['limited_units'] ?> units</div>
        <?php endif; ?>
      </td>
      <td><span class="badge badge-gray"><?= h($m['category']) ?></span></td>
      <td><?= number_format((float)$m['base_price_eur'], 0, '.', ',') ?></td>
      <td style="font-size:11px;color:var(--muted)">
        <?= (int)$m['power_hp'] ?>hp &nbsp;·&nbsp;
        <?= h($m['accel_0_100_s']) ?>s &nbsp;·&nbsp;
        <?= (int)$m['top_speed_kmh'] ?> kmh
      </td>
      <td>
        <!-- Toggle buttons -->
        <form method="POST" style="display:inline">
          <?= csrf_field() ?>
          <input type="hidden" name="_action" value="toggle">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="field" value="is_featured">
          <button type="submit" class="badge <?= $m['is_featured'] ? 'badge-gold' : 'badge-gray' ?>" style="cursor:pointer;border:none;background:none" title="Toggle Featured">
            <?= $m['is_featured'] ? '★ Featured' : '☆ Featured' ?>
          </button>
        </form>
        <form method="POST" style="display:inline">
          <?= csrf_field() ?>
          <input type="hidden" name="_action" value="toggle">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="field" value="is_new">
          <button type="submit" class="badge <?= $m['is_new'] ? 'badge-green' : 'badge-gray' ?>" style="cursor:pointer;border:none;background:none" title="Toggle New">
            NEW
          </button>
        </form>
        <form method="POST" style="display:inline">
          <?= csrf_field() ?>
          <input type="hidden" name="_action" value="toggle">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="field" value="is_sold_out">
          <button type="submit" class="badge <?= $m['is_sold_out'] ? 'badge-red' : 'badge-gray' ?>" style="cursor:pointer;border:none;background:none" title="Toggle Sold Out">
            SOLD
          </button>
        </form>
      </td>
      <td>
        <div class="actions">
          <a href="<?= h(admin_url('model-form.php?id=' . urlencode($m['model_code']))) ?>" class="btn btn-ghost btn-sm">Edit</a>
          <form method="POST" onsubmit="return confirm('Delete <?= h(addslashes($m['model_name'])) ?>?')">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
          </form>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php admin_foot(); ?>