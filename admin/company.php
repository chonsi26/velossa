<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — company.php
//  Edit company name, tagline, description, etc.
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

// ── Handle POST ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fields = ['name','legal_name','founded_year','founder','headquarters','tagline','description'];
    $sets   = [];
    $params = [];
    foreach ($fields as $f) {
        $sets[]    = "`$f` = ?";
        $params[]  = trim($_POST[$f] ?? '');
    }
    $pdo->prepare("UPDATE company SET " . implode(', ', $sets) . " WHERE id = 1")
        ->execute($params);
    flash_set('success', 'Company information updated successfully.');
    header('Location: ' . admin_url('company.php'));
    exit;
}

// ── Fetch ─────────────────────────────────────────────────
$company = $pdo->query("SELECT * FROM company LIMIT 1")->fetch();

admin_head('Company Info');
?>

<div class="card">
  <div class="card-header"><span class="card-title">Company Information</span></div>
  <div class="card-body">
    <form method="POST">
      <?= csrf_field() ?>
      <div class="form-grid cols-2">

        <div class="form-group">
          <label>Brand Name</label>
          <input type="text" name="name" value="<?= h($company['name'] ?? '') ?>" required>
        </div>

        <div class="form-group">
          <label>Legal Name</label>
          <input type="text" name="legal_name" value="<?= h($company['legal_name'] ?? '') ?>" required>
        </div>

        <div class="form-group">
          <label>Founded Year</label>
          <input type="number" name="founded_year" value="<?= h((string)($company['founded_year'] ?? 1963)) ?>" min="1800" max="2100" required>
        </div>

        <div class="form-group">
          <label>Founder</label>
          <input type="text" name="founder" value="<?= h($company['founder'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label>Headquarters</label>
          <input type="text" name="headquarters" value="<?= h($company['headquarters'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label>Tagline</label>
          <input type="text" name="tagline" value="<?= h($company['tagline'] ?? '') ?>" required>
        </div>

        <div class="form-group span-2">
          <label>Description <span class="form-hint" style="display:inline">(shown in footer)</span></label>
          <textarea name="description" rows="3"><?= h($company['description'] ?? '') ?></textarea>
        </div>

      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="<?= h(admin_url('index.php')) ?>" class="btn btn-ghost">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php admin_foot(); ?>