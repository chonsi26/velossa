<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — footer.php
//  Manage footer_columns and footer_links
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? '';

    switch ($action) {
        case 'add_column':
            $pdo->prepare("INSERT INTO footer_columns (heading,sort_order) VALUES (?,?)")
                ->execute([trim($_POST['heading'] ?? 'New Column'), (int)($_POST['sort_order'] ?? 0)]);
            flash_set('success', 'Column added.');
            break;
        case 'update_column':
            $pdo->prepare("UPDATE footer_columns SET heading=?,sort_order=? WHERE id=?")
                ->execute([trim($_POST['heading'] ?? ''), (int)$_POST['sort_order'], (int)$_POST['id']]);
            flash_set('success', 'Column updated.');
            break;
        case 'delete_column':
            $pdo->prepare("DELETE FROM footer_columns WHERE id=?")->execute([(int)$_POST['id']]);
            flash_set('success', 'Column deleted (links removed too).');
            break;
        case 'add_link':
            $pdo->prepare("INSERT INTO footer_links (column_id,label,href,sort_order) VALUES (?,?,?,?)")
                ->execute([(int)$_POST['column_id'], trim($_POST['label'] ?? ''), trim($_POST['href'] ?? '#'), (int)($_POST['sort_order'] ?? 0)]);
            flash_set('success', 'Link added.');
            break;
        case 'update_link':
            $pdo->prepare("UPDATE footer_links SET column_id=?,label=?,href=?,sort_order=? WHERE id=?")
                ->execute([(int)$_POST['column_id'], trim($_POST['label'] ?? ''), trim($_POST['href'] ?? '#'), (int)$_POST['sort_order'], (int)$_POST['id']]);
            flash_set('success', 'Link updated.');
            break;
        case 'delete_link':
            $pdo->prepare("DELETE FROM footer_links WHERE id=?")->execute([(int)$_POST['id']]);
            flash_set('success', 'Link deleted.');
            break;
    }
    header('Location: ' . admin_url('footer.php')); exit;
}

$columns  = $pdo->query("SELECT * FROM footer_columns ORDER BY sort_order")->fetchAll();
$allLinks = $pdo->query("SELECT fl.*, fc.heading AS col_name FROM footer_links fl JOIN footer_columns fc ON fc.id = fl.column_id ORDER BY fl.column_id, fl.sort_order")->fetchAll();

// Group links by column
$byCol = [];
foreach ($allLinks as $l) { $byCol[$l['column_id']][] = $l; }

admin_head('Footer');
?>

<!-- ── Footer Columns ── -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Footer Columns</span>
  </div>
  <div class="card-body">
    <div style="display:flex;gap:22px;flex-wrap:wrap;align-items:flex-start">
      <?php foreach ($columns as $col): ?>
      <form method="POST" style="background:var(--bg3);border:1px solid var(--border);border-radius:5px;padding:14px;min-width:220px">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="update_column">
        <input type="hidden" name="id" value="<?= (int)$col['id'] ?>">
        <div class="form-group" style="margin-bottom:8px">
          <label>Heading</label>
          <input type="text" name="heading" value="<?= h($col['heading']) ?>">
        </div>
        <div class="form-group" style="margin-bottom:10px">
          <label>Order</label>
          <input type="number" name="sort_order" value="<?= (int)$col['sort_order'] ?>">
        </div>
        <div style="display:flex;gap:6px">
          <button type="submit" class="btn btn-ghost btn-sm">Save</button>
          <button type="submit" name="_action" value="delete_column" class="btn btn-danger btn-sm" onclick="return confirm('Delete column + all its links?')">Delete</button>
        </div>
      </form>
      <?php endforeach; ?>
      <!-- Add column -->
      <form method="POST" style="background:var(--bg3);border:1px dashed var(--border);border-radius:5px;padding:14px;min-width:220px">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="add_column">
        <div class="form-group" style="margin-bottom:8px">
          <label>New Heading</label>
          <input type="text" name="heading" placeholder="e.g. Support" required>
        </div>
        <div class="form-group" style="margin-bottom:10px">
          <label>Order</label>
          <input type="number" name="sort_order" value="<?= count($columns)+1 ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">+ Add Column</button>
      </form>
    </div>
  </div>
</div>

<!-- ── Links per column ── -->
<?php foreach ($columns as $col): ?>
<div class="card">
  <div class="card-header">
    <span class="card-title"><?= h($col['heading']) ?> Links</span>
  </div>
  <div class="card-body" style="display:grid;grid-template-columns:1fr 320px;gap:22px;align-items:start">

    <!-- Existing links -->
    <table class="data-table">
      <thead><tr><th>Order</th><th>Label</th><th>Href</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach (($byCol[$col['id']] ?? []) as $link): ?>
      <tr>
        <td><?= (int)$link['sort_order'] ?></td>
        <td><?= h($link['label']) ?></td>
        <td style="font-size:11px;color:var(--muted)"><?= h($link['href']) ?></td>
        <td>
          <div class="actions">
            <!-- Inline edit via small form -->
            <form method="POST" style="display:flex;gap:4px;align-items:center">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="update_link">
              <input type="hidden" name="id" value="<?= (int)$link['id'] ?>">
              <input type="hidden" name="column_id" value="<?= (int)$col['id'] ?>">
              <input type="text" name="label" value="<?= h($link['label']) ?>" style="width:90px;padding:4px 6px;font-size:11px">
              <input type="text" name="href"  value="<?= h($link['href']) ?>"  style="width:120px;padding:4px 6px;font-size:11px">
              <input type="number" name="sort_order" value="<?= (int)$link['sort_order'] ?>" style="width:44px;padding:4px 6px;font-size:11px">
              <button type="submit" class="btn btn-ghost btn-sm">Save</button>
            </form>
            <form method="POST" onsubmit="return confirm('Delete?')">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="delete_link">
              <input type="hidden" name="id" value="<?= (int)$link['id'] ?>">
              <button class="btn btn-danger btn-sm">Del</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <!-- Add link to this column -->
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="add_link">
      <input type="hidden" name="column_id" value="<?= (int)$col['id'] ?>">
      <div class="form-grid">
        <div class="form-group">
          <label>Label</label>
          <input type="text" name="label" required>
        </div>
        <div class="form-group">
          <label>Href</label>
          <input type="text" name="href" value="#">
        </div>
        <div class="form-group">
          <label>Sort Order</label>
          <input type="number" name="sort_order" value="<?= count($byCol[$col['id']] ?? [])+1 ?>">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm" style="margin-top:10px">+ Add Link</button>
    </form>

  </div>
</div>
<?php endforeach; ?>

<?php admin_foot(); ?>