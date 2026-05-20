<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — heritage.php
//  Manage heritage milestones (timeline)
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

// ── Handle POST ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? 'save';

    if ($action === 'delete') {
        $pdo->prepare("DELETE FROM heritage_milestones WHERE id = ?")->execute([(int)$_POST['id']]);
        flash_set('success', 'Milestone deleted.');
        header('Location: ' . admin_url('heritage.php')); exit;
    }

    $fields = [
        'year'         => (int)($_POST['year'] ?? 0),
        'title'        => trim($_POST['title'] ?? ''),
        'description'  => trim($_POST['description'] ?? ''),
        'is_full_width'=> isset($_POST['is_full_width']) ? 1 : 0,
        'image_id'     => ($_POST['image_id'] ?? '') !== '' ? (int)$_POST['image_id'] : null,
        'sort_order'   => (int)($_POST['sort_order'] ?? 0),
    ];

    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $pdo->prepare("UPDATE heritage_milestones SET year=?,title=?,description=?,is_full_width=?,image_id=?,sort_order=? WHERE id=?")
            ->execute(array_merge(array_values($fields), [$id]));
        flash_set('success', 'Milestone updated.');
    } else {
        $pdo->prepare("INSERT INTO heritage_milestones (year,title,description,is_full_width,image_id,sort_order) VALUES (?,?,?,?,?,?)")
            ->execute(array_values($fields));
        flash_set('success', 'Milestone added.');
    }
    header('Location: ' . admin_url('heritage.php')); exit;
}

// ── Fetch ──────────────────────────────────────────────────
$milestones = $pdo->query("SELECT hm.*, i.file_path AS img_path FROM heritage_milestones hm LEFT JOIN images i ON i.id = hm.image_id ORDER BY hm.sort_order")->fetchAll();
$images     = $pdo->query("SELECT id, file_path FROM images ORDER BY file_path")->fetchAll();

// Editing?
$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($milestones as $m) {
    if ((int)$m['id'] === $editId) { $editing = $m; break; }
}

admin_head('Heritage');
?>

<div style="display:grid;grid-template-columns:1fr 380px;gap:22px;align-items:start">

  <!-- ── Milestones List ── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Heritage Timeline (<?= count($milestones) ?>)</span>
      <a href="<?= h(admin_url('heritage.php')) ?>" class="btn btn-primary btn-sm">+ Add New</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Year</th><th>Title</th><th>Img</th><th>Full-Width</th><th>Order</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($milestones as $m): ?>
      <tr>
        <td style="font-size:18px;font-weight:700;color:var(--gold)"><?= (int)$m['year'] ?></td>
        <td>
          <div style="font-weight:600"><?= h($m['title']) ?></div>
          <div style="font-size:11px;color:var(--muted)"><?= mb_strimwidth(h($m['description']), 0, 60, '…') ?></div>
        </td>
        <td style="font-size:11px;color:var(--muted)"><?= $m['img_path'] ? '✓' : '—' ?></td>
        <td><?= $m['is_full_width'] ? '<span class="badge badge-gold">Full</span>' : '' ?></td>
        <td><?= (int)$m['sort_order'] ?></td>
        <td>
          <div class="actions">
            <a href="<?= h(admin_url('heritage.php?edit=' . (int)$m['id'])) ?>" class="btn btn-ghost btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete this milestone?')">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button class="btn btn-danger btn-sm">Delete</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- ── Add / Edit Form ── -->
  <div class="card" style="position:sticky;top:80px">
    <div class="card-header">
      <span class="card-title"><?= $editing ? 'Edit Milestone' : 'Add Milestone' ?></span>
      <?php if ($editing): ?><a href="<?= h(admin_url('heritage.php')) ?>" class="btn btn-ghost btn-sm">✕ Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="POST">
        <?= csrf_field() ?>
        <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
        <?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label>Year</label>
            <input type="number" name="year" value="<?= h((string)($editing['year'] ?? '')) ?>" required min="1900" max="2100">
          </div>
          <div class="form-group">
            <label>Sort Order</label>
            <input type="number" name="sort_order" value="<?= h((string)($editing['sort_order'] ?? count($milestones)+1)) ?>">
          </div>
          <div class="form-group">
            <label>Title</label>
            <input type="text" name="title" value="<?= h($editing['title'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>Description</label>
            <textarea name="description" rows="5"><?= h($editing['description'] ?? '') ?></textarea>
          </div>
          <div class="form-group">
            <label>Era Image</label>
            <select name="image_id">
              <option value="">— None —</option>
              <?php foreach ($images as $img): ?>
              <option value="<?= (int)$img['id'] ?>" <?= (($editing['image_id'] ?? '') == $img['id']) ? 'selected' : '' ?>>
                #<?= (int)$img['id'] ?> — <?= h($img['file_path']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-check" style="text-transform:none;letter-spacing:0">
              <input type="checkbox" name="is_full_width" <?= !empty($editing['is_full_width']) ? 'checked' : '' ?>>
              Full-width milestone
            </label>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editing ? 'Update' : 'Add Milestone' ?></button>
        </div>
      </form>
    </div>
  </div>

</div>

<?php admin_foot(); ?>