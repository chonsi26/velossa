<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — images.php
//  View and manage the central image registry
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? '';

    if ($action === 'add') {
        $pdo->prepare(
            "INSERT INTO images (file_path,alt_text,mime_type,is_lazy,width_px,height_px) VALUES (?,?,?,?,?,?)"
        )->execute([
            trim($_POST['file_path'] ?? ''),
            trim($_POST['alt_text']  ?? ''),
            trim($_POST['mime_type'] ?? 'image/png'),
            isset($_POST['is_lazy']) ? 1 : 0,
            ($_POST['width_px']  ?? '') !== '' ? (int)$_POST['width_px']  : null,
            ($_POST['height_px'] ?? '') !== '' ? (int)$_POST['height_px'] : null,
        ]);
        flash_set('success', 'Image entry added.');
        header('Location: ' . admin_url('images.php')); exit;
    }

    if ($action === 'update') {
        $pdo->prepare(
            "UPDATE images SET file_path=?,alt_text=?,mime_type=?,is_lazy=?,width_px=?,height_px=? WHERE id=?"
        )->execute([
            trim($_POST['file_path'] ?? ''),
            trim($_POST['alt_text']  ?? ''),
            trim($_POST['mime_type'] ?? 'image/png'),
            isset($_POST['is_lazy']) ? 1 : 0,
            ($_POST['width_px']  ?? '') !== '' ? (int)$_POST['width_px']  : null,
            ($_POST['height_px'] ?? '') !== '' ? (int)$_POST['height_px'] : null,
            (int)$_POST['id'],
        ]);
        flash_set('success', 'Image updated.');
        header('Location: ' . admin_url('images.php')); exit;
    }

    if ($action === 'delete') {
        try {
            $pdo->prepare("DELETE FROM images WHERE id=?")->execute([(int)$_POST['id']]);
            flash_set('success', 'Image entry deleted.');
        } catch (\PDOException $e) {
            flash_set('error', 'Cannot delete — image is referenced by other records.');
        }
        header('Location: ' . admin_url('images.php')); exit;
    }
}

$images = $pdo->query("SELECT * FROM images ORDER BY id")->fetchAll();

$editId  = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($images as $img) { if ((int)$img['id'] === $editId) { $editing = $img; break; } }

admin_head('Images');
?>

<div style="display:grid;grid-template-columns:1fr 360px;gap:22px;align-items:start">

  <!-- ── Image List ── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Image Registry (<?= count($images) ?>)</span>
    </div>
    <table class="data-table">
      <thead><tr><th>ID</th><th>File Path</th><th>Alt Text</th><th>Type</th><th>Lazy</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($images as $img): ?>
      <tr style="<?= ($editId === (int)$img['id']) ? 'background:rgba(201,168,76,.06)' : '' ?>">
        <td style="color:var(--gold);font-weight:600">#<?= (int)$img['id'] ?></td>
        <td>
          <code style="font-size:10px;color:var(--text)"><?= h($img['file_path']) ?></code>
        </td>
        <td style="font-size:11px;color:var(--muted)"><?= h(mb_strimwidth($img['alt_text'], 0, 40, '…')) ?></td>
        <td style="font-size:10px;color:var(--muted)"><?= h($img['mime_type']) ?></td>
        <td><?= $img['is_lazy'] ? '<span class="badge badge-gray">Lazy</span>' : '<span class="badge badge-green">Eager</span>' ?></td>
        <td>
          <div class="actions">
            <a href="<?= h(admin_url('images.php?edit=' . (int)$img['id'])) ?>" class="btn btn-ghost btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete image registry entry #<?= (int)$img['id'] ?>?')">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$img['id'] ?>">
              <button class="btn btn-danger btn-sm">Del</button>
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
      <span class="card-title"><?= $editing ? 'Edit Image #' . (int)$editing['id'] : 'Register Image' ?></span>
      <?php if ($editing): ?><a href="<?= h(admin_url('images.php')) ?>" class="btn btn-ghost btn-sm">✕</a><?php endif; ?>
    </div>
    <div class="card-body">
      <?php if ($editing && file_exists('../' . $editing['file_path'])): ?>
      <img src="../<?= h($editing['file_path']) ?>" alt="" style="max-width:100%;max-height:120px;object-fit:contain;margin-bottom:12px;border:1px solid var(--border);border-radius:4px;padding:6px;background:var(--bg3)">
      <?php elseif ($editing): ?>
      <div style="background:var(--bg3);border:1px dashed var(--border);border-radius:4px;padding:16px;text-align:center;font-size:11px;color:var(--muted);margin-bottom:12px">
        <?= h($editing['file_path']) ?>
      </div>
      <?php endif; ?>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="<?= $editing ? 'update' : 'add' ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label>File Path <span class="form-hint" style="display:inline">(relative)</span></label>
            <input type="text" name="file_path" value="<?= h($editing['file_path'] ?? '') ?>" placeholder="images/hero-car.png" required>
          </div>
          <div class="form-group">
            <label>Alt Text</label>
            <input type="text" name="alt_text" value="<?= h($editing['alt_text'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>MIME Type</label>
            <select name="mime_type">
              <?php foreach (['image/png','image/jpeg','image/webp','image/gif','image/svg+xml'] as $mt): ?>
              <option value="<?= $mt ?>" <?= (($editing['mime_type'] ?? 'image/png') === $mt) ? 'selected' : '' ?>><?= h($mt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-check" style="text-transform:none;letter-spacing:0">
              <input type="checkbox" name="is_lazy" <?= !isset($editing) || !empty($editing['is_lazy']) ? 'checked' : '' ?>>
              Lazy load
            </label>
          </div>
          <div class="form-group">
            <label>Width (px) <span class="form-hint" style="display:inline">optional</span></label>
            <input type="number" name="width_px" value="<?= h((string)($editing['width_px'] ?? '')) ?>" min="1">
          </div>
          <div class="form-group">
            <label>Height (px) <span class="form-hint" style="display:inline">optional</span></label>
            <input type="number" name="height_px" value="<?= h((string)($editing['height_px'] ?? '')) ?>" min="1">
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editing ? 'Update' : 'Register Image' ?></button>
        </div>
      </form>
    </div>
  </div>

</div>

<div class="card">
  <div class="card-header"><span class="card-title">Note</span></div>
  <div class="card-body" style="font-size:12px;color:var(--muted);line-height:1.7">
    This registry tracks image <em>metadata</em> — file paths used in the website templates.
    Deleting a row here does not delete the actual file from disk.
    Rows referenced by car_models, heritage_milestones, etc. cannot be deleted (FK constraint).
    Upload actual image files via FTP/cPanel into the <code>images/</code> directory at the project root,
    then register them here.
  </div>
</div>

<?php admin_foot(); ?>