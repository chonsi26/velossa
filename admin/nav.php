<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — nav.php
//  Manage nav_links and social_links tables
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? '';
    $table  = in_array($_POST['_table'] ?? '', ['nav_links','social_links']) ? $_POST['_table'] : '';

    if (!$table) { flash_set('error', 'Invalid table.'); header('Location: ' . admin_url('nav.php')); exit; }

    if ($action === 'delete') {
        $pdo->prepare("DELETE FROM `$table` WHERE id = ?")->execute([(int)$_POST['id']]);
        flash_set('success', 'Entry deleted.');
    } elseif ($action === 'save_nav') {
        $id = (int)($_POST['id'] ?? 0);
        $label = trim($_POST['label'] ?? '');
        $href  = trim($_POST['href'] ?? '#');
        $order = (int)($_POST['sort_order'] ?? 0);
        $cta   = isset($_POST['is_cta']) ? 1 : 0;
        if ($id) {
            $pdo->prepare("UPDATE nav_links SET label=?,href=?,sort_order=?,is_cta=? WHERE id=?")
                ->execute([$label,$href,$order,$cta,$id]);
        } else {
            $pdo->prepare("INSERT INTO nav_links (label,href,sort_order,is_cta) VALUES (?,?,?,?)")
                ->execute([$label,$href,$order,$cta]);
        }
        flash_set('success', 'Nav link saved.');
    } elseif ($action === 'save_social') {
        $id       = (int)($_POST['id'] ?? 0);
        $platform = trim($_POST['platform'] ?? '');
        $url      = trim($_POST['url'] ?? '#');
        $order    = (int)($_POST['sort_order'] ?? 0);
        if ($id) {
            $pdo->prepare("UPDATE social_links SET platform=?,url=?,sort_order=? WHERE id=?")
                ->execute([$platform,$url,$order,$id]);
        } else {
            $pdo->prepare("INSERT INTO social_links (platform,url,sort_order) VALUES (?,?,?)")
                ->execute([$platform,$url,$order]);
        }
        flash_set('success', 'Social link saved.');
    }

    header('Location: ' . admin_url('nav.php')); exit;
}

$navLinks    = $pdo->query("SELECT * FROM nav_links ORDER BY sort_order")->fetchAll();
$socialLinks = $pdo->query("SELECT * FROM social_links ORDER BY sort_order")->fetchAll();

// Are we editing?
$editNavId    = (int)($_GET['nav'] ?? 0);
$editSocId    = (int)($_GET['soc'] ?? 0);
$editNav      = null; $editSoc = null;
foreach ($navLinks    as $n) { if ((int)$n['id'] === $editNavId) { $editNav = $n; break; } }
foreach ($socialLinks as $s) { if ((int)$s['id'] === $editSocId) { $editSoc = $s; break; } }

admin_head('Navigation');
?>

<div class="tabs">
  <a class="tab active" href="#nav-section" onclick="switchTab('nav-section',this)">Navigation Links</a>
  <a class="tab"        href="#soc-section" onclick="switchTab('soc-section',this)">Social Links</a>
</div>

<!-- ── Nav Links ── -->
<div id="nav-section" class="tab-panel" style="display:grid;grid-template-columns:1fr 340px;gap:22px;align-items:start">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Navigation Links (<?= count($navLinks) ?>)</span>
      <a href="<?= h(admin_url('nav.php')) ?>" class="btn btn-primary btn-sm">+ Add</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Order</th><th>Label</th><th>Href</th><th>CTA</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($navLinks as $n): ?>
      <tr>
        <td><?= (int)$n['sort_order'] ?></td>
        <td><?= h($n['label']) ?></td>
        <td style="font-size:11px;color:var(--muted)"><?= h($n['href']) ?></td>
        <td><?= $n['is_cta'] ? '<span class="badge badge-gold">CTA</span>' : '' ?></td>
        <td>
          <div class="actions">
            <a href="<?= h(admin_url('nav.php?nav=' . (int)$n['id'])) ?>" class="btn btn-ghost btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete?')">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="delete">
              <input type="hidden" name="_table" value="nav_links">
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <button class="btn btn-danger btn-sm">Del</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card" style="position:sticky;top:80px">
    <div class="card-header">
      <span class="card-title"><?= $editNav ? 'Edit Link' : 'Add Link' ?></span>
      <?php if ($editNav): ?><a href="<?= h(admin_url('nav.php')) ?>" class="btn btn-ghost btn-sm">✕</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save_nav">
        <input type="hidden" name="_table"  value="nav_links">
        <?php if ($editNav): ?><input type="hidden" name="id" value="<?= (int)$editNav['id'] ?>"><?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label>Label</label>
            <input type="text" name="label" value="<?= h($editNav['label'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label>Href</label>
            <input type="text" name="href" value="<?= h($editNav['href'] ?? '#') ?>">
          </div>
          <div class="form-group">
            <label>Sort Order</label>
            <input type="number" name="sort_order" value="<?= h((string)($editNav['sort_order'] ?? count($navLinks)+1)) ?>" min="0">
          </div>
          <div class="form-group">
            <label class="form-check" style="text-transform:none;letter-spacing:0">
              <input type="checkbox" name="is_cta" <?= !empty($editNav['is_cta']) ? 'checked' : '' ?>>
              Style as CTA button
            </label>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editNav ? 'Update' : 'Add Link' ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── Social Links ── -->
<div id="soc-section" class="tab-panel" style="display:none;grid-template-columns:1fr 340px;gap:22px;align-items:start">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Social Links (<?= count($socialLinks) ?>)</span>
      <a href="<?= h(admin_url('nav.php?soc=0')) ?>" class="btn btn-primary btn-sm">+ Add</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Order</th><th>Platform</th><th>URL</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($socialLinks as $s): ?>
      <tr>
        <td><?= (int)$s['sort_order'] ?></td>
        <td><?= h($s['platform']) ?></td>
        <td style="font-size:11px;color:var(--muted)"><?= h($s['url']) ?></td>
        <td>
          <div class="actions">
            <a href="<?= h(admin_url('nav.php?soc=' . (int)$s['id'])) ?>" class="btn btn-ghost btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete?')">
              <?= csrf_field() ?>
              <input type="hidden" name="_action" value="delete">
              <input type="hidden" name="_table" value="social_links">
              <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
              <button class="btn btn-danger btn-sm">Del</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card" style="position:sticky;top:80px">
    <div class="card-header">
      <span class="card-title"><?= $editSoc ? 'Edit Social' : 'Add Social' ?></span>
      <?php if ($editSoc): ?><a href="<?= h(admin_url('nav.php')) ?>" class="btn btn-ghost btn-sm">✕</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save_social">
        <input type="hidden" name="_table"  value="social_links">
        <?php if ($editSoc): ?><input type="hidden" name="id" value="<?= (int)$editSoc['id'] ?>"><?php endif; ?>
        <div class="form-grid">
          <div class="form-group">
            <label>Platform</label>
            <input type="text" name="platform" value="<?= h($editSoc['platform'] ?? '') ?>" placeholder="e.g. Instagram" required>
          </div>
          <div class="form-group">
            <label>URL</label>
            <input type="text" name="url" value="<?= h($editSoc['url'] ?? '#') ?>">
          </div>
          <div class="form-group">
            <label>Sort Order</label>
            <input type="number" name="sort_order" value="<?= h((string)($editSoc['sort_order'] ?? count($socialLinks)+1)) ?>" min="0">
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editSoc ? 'Update' : 'Add' ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function switchTab(id, el) {
  document.querySelectorAll('.tab-panel').forEach(p => p.style.display = 'none');
  document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
  document.getElementById(id).style.display = 'grid';
  el.classList.add('active');
  return false;
}
<?php if ($editSocId): ?>
switchTab('soc-section', document.querySelectorAll('.tab')[1]);
<?php endif; ?>
</script>

<?php admin_foot(); ?>