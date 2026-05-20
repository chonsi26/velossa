<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — model-form.php
//  Add or edit a car model (main info + specs + engine)
// ══════════════════════════════════════════════════════════
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

// ── Load model if editing ──────────────────────────────────
$code  = $_GET['id'] ?? null;
$model = $spec = $engine = null;
$features = [];
$editing  = false;
$errors   = [];
$postData = [];   // populated on validation failure so the form re-fills

if ($code) {
    $stmt = $pdo->prepare("SELECT * FROM car_models WHERE model_code = ?");
    $stmt->execute([$code]);
    $model = $stmt->fetch();

    if ($model) {
        $editing = true;
        $mid = $model['id'];
        $stmt = $pdo->prepare("SELECT * FROM model_specs WHERE model_id = ?");
        $stmt->execute([$mid]);
        $spec = $stmt->fetch();

        $stmt = $pdo->prepare("SELECT * FROM engine_specs WHERE model_id = ?");
        $stmt->execute([$mid]);
        $engine = $stmt->fetch();

        $stmt = $pdo->prepare("SELECT id, feature, sort_order FROM model_features WHERE model_id = ? ORDER BY sort_order");
        $stmt->execute([$mid]);
        $features = $stmt->fetchAll();
    }
}

// ── Categories ─────────────────────────────────────────────
$categories = $pdo->query("SELECT id, label FROM car_categories ORDER BY id")->fetchAll();

// ── Handle POST ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['_action'] ?? 'save';

    // ── Delete a feature row ──────────────────────────────
    if ($action === 'delete_feature') {
        $fid = (int)$_POST['feature_id'];
        $pdo->prepare("DELETE FROM model_features WHERE id = ?")->execute([$fid]);
        flash_set('success', 'Feature removed.');
        header('Location: ' . admin_url('model-form.php?id=' . urlencode($code ?? '')));
        exit;
    }

    // ── Add a feature ─────────────────────────────────────
    if ($action === 'add_feature') {
        $feat = trim($_POST['new_feature'] ?? '');
        $mid2 = (int)$_POST['model_id'];
        if ($feat && $mid2) {
            $stmt2 = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM model_features WHERE model_id = ?");
            $stmt2->execute([$mid2]);
            $nextOrder = (int)$stmt2->fetchColumn();
            $pdo->prepare("INSERT INTO model_features (model_id, feature, sort_order) VALUES (?,?,?)")
                ->execute([$mid2, $feat, $nextOrder]);
            flash_set('success', 'Feature added.');
        }
        header('Location: ' . admin_url('model-form.php?id=' . urlencode($code ?? '')));
        exit;
    }

    // ── Save main model ───────────────────────────────────
    $postData = $_POST;   // keep for form re-population on error

    $p = [
        'model_code'        => strtoupper(trim($_POST['model_code'] ?? '')),
        'model_name'        => trim($_POST['model_name'] ?? ''),
        'subtitle'          => trim($_POST['subtitle'] ?? ''),
        'category_id'       => (int)($_POST['category_id'] ?? 1),
        'model_year'        => (int)($_POST['model_year'] ?? date('Y')),
        'model_type_label'  => trim($_POST['model_type_label'] ?? ''),
        'tagline'           => trim($_POST['tagline'] ?? ''),
        'cta_label'         => trim($_POST['cta_label'] ?? 'Buy'),
        'base_price_eur'    => (float)str_replace(',', '', $_POST['base_price_eur'] ?? 0),
        'is_featured'       => isset($_POST['is_featured']) ? 1 : 0,
        'is_new'            => isset($_POST['is_new']) ? 1 : 0,
        'is_sold_out'       => isset($_POST['is_sold_out']) ? 1 : 0,
        'limited_units'     => ($_POST['limited_units'] ?? '') !== '' ? (int)$_POST['limited_units'] : null,
        'sort_order'        => (int)($_POST['sort_order'] ?? 0),
        'card_image_id'     => ($_POST['card_image_id'] ?? '') !== '' ? (int)$_POST['card_image_id'] : null,
        'bg_image_id'       => ($_POST['bg_image_id'] ?? '') !== '' ? (int)$_POST['bg_image_id'] : null,
    ];

    // Specs
    $sp = [
        'power_hp'       => (int)($_POST['power_hp'] ?? 0),
        'accel_0_100_s'  => (float)($_POST['accel_0_100_s'] ?? 0),
        'top_speed_kmh'  => (int)($_POST['top_speed_kmh'] ?? 0),
        'max_rpm'        => ($_POST['max_rpm'] ?? '') !== '' ? (int)$_POST['max_rpm'] : null,
        'dry_weight_kg'  => ($_POST['dry_weight_kg'] ?? '') !== '' ? (int)$_POST['dry_weight_kg'] : null,
    ];

    // Engine
    $ep = [
        'configuration'       => trim($_POST['configuration'] ?? ''),
        'displacement_litres' => (float)($_POST['displacement_litres'] ?? 0),
        'induction_type'      => trim($_POST['induction_type'] ?? ''),
        'max_power_bhp'       => (int)($_POST['max_power_bhp'] ?? 0),
        'peak_torque_nm'      => (int)($_POST['peak_torque_nm'] ?? 0),
        'redline_rpm'         => ($_POST['redline_rpm'] ?? '') !== '' ? (int)$_POST['redline_rpm'] : null,
        'transmission'        => trim($_POST['transmission'] ?? ''),
        'drive_layout'        => trim($_POST['drive_layout'] ?? 'RWD'),
    ];

    // Fix hybrid_voltage_v – clamp between 0 and 255 (TINYINT UNSIGNED)
    $hvRaw = $_POST['hybrid_voltage_v'] ?? '';
    if ($hvRaw !== '') {
        $hv = (int)$hvRaw;
        if ($hv < 0 || $hv > 255) {
            $errors[] = 'Hybrid Voltage must be between 0 and 255 V.';
        }
        $ep['hybrid_voltage_v'] = max(0, min(255, $hv));
    } else {
        $ep['hybrid_voltage_v'] = null;
    }

    // ── Server-side validation ────────────────────────────
    if (empty($p['model_code'])) {
        $errors[] = 'Model Code is required.';
    } elseif (!preg_match('/^[A-Z0-9\-]{1,20}$/', $p['model_code'])) {
        $errors[] = 'Model Code may only contain uppercase letters, digits, and hyphens (max 20 characters).';
    }

    if (empty($p['model_name'])) {
        $errors[] = 'Model Name is required.';
    } elseif (mb_strlen($p['model_name']) > 60) {
        $errors[] = 'Model Name must be 60 characters or fewer.';
    }

    if ($p['base_price_eur'] <= 0) {
        $errors[] = 'Base Price (€) must be greater than zero.';
    }

    if ($p['model_year'] < 1960 || $p['model_year'] > 2100) {
        $errors[] = 'Model Year must be between 1960 and 2100.';
    }

    if ($sp['power_hp'] < 0) {
        $errors[] = 'Power (hp) cannot be negative.';
    }

    if ($sp['accel_0_100_s'] < 0) {
        $errors[] = '0–100 km/h time cannot be negative.';
    }

    if ($sp['top_speed_kmh'] < 0) {
        $errors[] = 'Top Speed cannot be negative.';
    }

    if ($sp['max_rpm'] !== null && $sp['max_rpm'] < 0) {
        $errors[] = 'Max RPM cannot be negative.';
    }

    if ($sp['dry_weight_kg'] !== null && $sp['dry_weight_kg'] < 0) {
        $errors[] = 'Dry Weight cannot be negative.';
    }

    if ($ep['displacement_litres'] < 0) {
        $errors[] = 'Displacement cannot be negative.';
    }

    if ($ep['max_power_bhp'] < 0) {
        $errors[] = 'Max Power (bhp) cannot be negative.';
    }

    if ($ep['peak_torque_nm'] < 0) {
        $errors[] = 'Peak Torque cannot be negative.';
    }

    if ($ep['redline_rpm'] !== null && $ep['redline_rpm'] < 0) {
        $errors[] = 'Redline RPM cannot be negative.';
    }

    if ($p['limited_units'] !== null && $p['limited_units'] < 1) {
        $errors[] = 'Limited Units must be at least 1 (or leave blank for unlimited).';
    }

    // Stop here if there are validation errors – no DB work yet
    if (!empty($errors)) {
        goto render_form;
    }

    // ── Database operations (wrapped in try-catch) ────────
    try {

    if ($editing && $model) {
        $mid = $model['id'];
        // Update car_models
        $pdo->prepare(
            "UPDATE car_models SET
              model_code=?,model_name=?,subtitle=?,category_id=?,model_year=?,
              model_type_label=?,tagline=?,cta_label=?,base_price_eur=?,
              is_featured=?,is_new=?,is_sold_out=?,limited_units=?,
              card_image_id=?,bg_image_id=?,sort_order=?
             WHERE id=?"
        )->execute([
            $p['model_code'],$p['model_name'],$p['subtitle'],$p['category_id'],
            $p['model_year'],$p['model_type_label'],$p['tagline'],$p['cta_label'],
            $p['base_price_eur'],$p['is_featured'],$p['is_new'],$p['is_sold_out'],
            $p['limited_units'],$p['card_image_id'],$p['bg_image_id'],$p['sort_order'],
            $mid,
        ]);
        // Update or insert specs — use $spec/$engine fetched at page load to decide,
        // NOT rowCount(), which returns 0 when values are unchanged (causing false inserts).
        if ($spec) {
            $pdo->prepare(
                "UPDATE model_specs SET
                   power_hp=?,accel_0_100_s=?,top_speed_kmh=?,max_rpm=?,dry_weight_kg=?
                 WHERE model_id=?"
            )->execute([$sp['power_hp'],$sp['accel_0_100_s'],$sp['top_speed_kmh'],$sp['max_rpm'],$sp['dry_weight_kg'],$mid]);
        } else {
            $pdo->prepare(
                "INSERT INTO model_specs (model_id,power_hp,accel_0_100_s,top_speed_kmh,max_rpm,dry_weight_kg)
                 VALUES (?,?,?,?,?,?)"
            )->execute([$mid,$sp['power_hp'],$sp['accel_0_100_s'],$sp['top_speed_kmh'],$sp['max_rpm'],$sp['dry_weight_kg']]);
        }
        // Update or insert engine specs
        if ($engine) {
            $pdo->prepare(
                "UPDATE engine_specs SET
                   configuration=?,displacement_litres=?,induction_type=?,
                   max_power_bhp=?,peak_torque_nm=?,redline_rpm=?,
                   hybrid_voltage_v=?,transmission=?,drive_layout=?
                 WHERE model_id=?"
            )->execute([$ep['configuration'],$ep['displacement_litres'],$ep['induction_type'],
                        $ep['max_power_bhp'],$ep['peak_torque_nm'],$ep['redline_rpm'],
                        $ep['hybrid_voltage_v'],$ep['transmission'],$ep['drive_layout'],$mid]);
        } else {
            $pdo->prepare(
                "INSERT INTO engine_specs (model_id,configuration,displacement_litres,induction_type,
                 max_power_bhp,peak_torque_nm,redline_rpm,hybrid_voltage_v,transmission,drive_layout)
                 VALUES (?,?,?,?,?,?,?,?,?,?)"
            )->execute([$mid,$ep['configuration'],$ep['displacement_litres'],$ep['induction_type'],
                        $ep['max_power_bhp'],$ep['peak_torque_nm'],$ep['redline_rpm'],
                        $ep['hybrid_voltage_v'],$ep['transmission'],$ep['drive_layout']]);
        }

        flash_set('success', 'Model "' . $p['model_name'] . '" updated.');
        header('Location: ' . admin_url('model-form.php?id=' . urlencode($p['model_code'])));
        exit;
    } else {
        // INSERT
        $pdo->prepare(
            "INSERT INTO car_models
              (model_code,model_name,subtitle,category_id,model_year,model_type_label,
               tagline,cta_label,base_price_eur,is_featured,is_new,is_sold_out,
               limited_units,card_image_id,bg_image_id,sort_order)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            $p['model_code'],$p['model_name'],$p['subtitle'],$p['category_id'],
            $p['model_year'],$p['model_type_label'],$p['tagline'],$p['cta_label'],
            $p['base_price_eur'],$p['is_featured'],$p['is_new'],$p['is_sold_out'],
            $p['limited_units'],$p['card_image_id'],$p['bg_image_id'],$p['sort_order'],
        ]);
        $newMid = (int)$pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO model_specs (model_id,power_hp,accel_0_100_s,top_speed_kmh,max_rpm,dry_weight_kg)
             VALUES (?,?,?,?,?,?)"
        )->execute([$newMid,$sp['power_hp'],$sp['accel_0_100_s'],$sp['top_speed_kmh'],$sp['max_rpm'],$sp['dry_weight_kg']]);
        $pdo->prepare(
            "INSERT INTO engine_specs (model_id,configuration,displacement_litres,induction_type,
             max_power_bhp,peak_torque_nm,redline_rpm,hybrid_voltage_v,transmission,drive_layout)
             VALUES (?,?,?,?,?,?,?,?,?,?)"
        )->execute([$newMid,$ep['configuration'],$ep['displacement_litres'],$ep['induction_type'],
                    $ep['max_power_bhp'],$ep['peak_torque_nm'],$ep['redline_rpm'],
                    $ep['hybrid_voltage_v'],$ep['transmission'],$ep['drive_layout']]);
        flash_set('success', 'Model "' . $p['model_name'] . '" created.');
        header('Location: ' . admin_url('model-form.php?id=' . urlencode($p['model_code'])));
        exit;
    }

    } catch (\PDOException $e) {
        $sqlState = (string)$e->getCode();
        if ($sqlState === '23000') {
            // Integrity constraint: most likely a duplicate model_code
            if (str_contains($e->getMessage(), 'model_code')) {
                $errors[] = 'Model Code "' . h($p['model_code']) . '" is already in use. Please choose a different code.';
            } elseif (str_contains($e->getMessage(), 'card_image_id') || str_contains($e->getMessage(), 'bg_image_id')) {
                $errors[] = 'The selected image does not exist. Please choose a valid image.';
            } elseif (str_contains($e->getMessage(), 'category_id')) {
                $errors[] = 'The selected category is invalid. Please choose a valid category.';
            } else {
                $errors[] = 'A database constraint was violated: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'A database error occurred (' . $sqlState . '): ' . $e->getMessage();
        }
    }

    render_form:;
} // end if ($_SERVER['REQUEST_METHOD'] === 'POST')

$pageTitle = $editing ? 'Edit: ' . ($model['model_name'] ?? '') : 'Add New Model';
admin_head($pageTitle);

// Image list for selects
$images = $pdo->query("SELECT id, file_path FROM images ORDER BY file_path")->fetchAll();

// Helper: prefer re-posted value on error, then saved DB value, then default
$fv = function(string $key, $dbVal = '', $default = '') use ($postData, $errors): string {
    if (!empty($errors) && array_key_exists($key, $postData)) {
        return (string)$postData[$key];
    }
    return $dbVal !== null && $dbVal !== '' ? (string)$dbVal : (string)$default;
};
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:20px">
  <a href="<?= h(admin_url('models.php')) ?>" class="btn btn-ghost btn-sm">← Back to Models</a>
  <h2 style="font-size:16px;font-weight:600"><?= h($pageTitle) ?></h2>
</div>

<?php if (!empty($errors)): ?>
<div style="
  background:rgba(220,38,38,.08);
  border:1px solid rgba(220,38,38,.35);
  border-radius:8px;
  padding:14px 18px;
  margin-bottom:20px;
  display:flex;
  gap:12px;
  align-items:flex-start;
">
  <span style="font-size:18px;line-height:1;flex-shrink:0">⚠️</span>
  <div>
    <p style="font-weight:600;color:#dc2626;margin:0 0 6px">Please fix the following before saving:</p>
    <ul style="margin:0;padding-left:18px;color:#b91c1c;font-size:13px;line-height:1.7">
      <?php foreach ($errors as $err): ?>
      <li><?= h($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php endif; ?>

<form method="POST">
  <?= csrf_field() ?>

  <!-- ── Basic Info ── -->
  <div class="card">
    <div class="card-header"><span class="card-title">Basic Information</span></div>
    <div class="card-body">
      <div class="form-grid cols-3">

        <div class="form-group">
          <label>Model Code <span class="form-hint" style="display:inline">(e.g. SR-900)</span></label>
          <input type="text" name="model_code" value="<?= h($fv('model_code', $model['model_code'] ?? '')) ?>" required <?= $editing ? 'readonly style="opacity:.6"' : '' ?>>
        </div>
        <div class="form-group">
          <label>Model Name <span class="form-hint" style="display:inline">(e.g. SR-900 TEMPESTA)</span></label>
          <input type="text" name="model_name" value="<?= h($fv('model_name', $model['model_name'] ?? '')) ?>" required>
        </div>
        <div class="form-group">
          <label>Subtitle <span class="form-hint" style="display:inline">(e.g. TEMPESTA)</span></label>
          <input type="text" name="subtitle" value="<?= h($fv('subtitle', $model['subtitle'] ?? '')) ?>">
        </div>

        <div class="form-group">
          <label>Category</label>
          <select name="category_id" required>
            <?php
            $selCat = !empty($errors) && isset($postData['category_id'])
                ? (int)$postData['category_id']
                : (int)($model['category_id'] ?? 0);
            foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= ($selCat === (int)$cat['id']) ? 'selected' : '' ?>>
              <?= h($cat['label']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Model Year</label>
          <input type="number" name="model_year" value="<?= h($fv('model_year', $model['model_year'] ?? date('Y'), date('Y'))) ?>" min="1960" max="2100">
        </div>
        <div class="form-group">
          <label>Sort Order</label>
          <input type="number" name="sort_order" value="<?= h($fv('sort_order', $model['sort_order'] ?? 0, 0)) ?>" min="0">
        </div>

        <div class="form-group span-2">
          <label>Type Label <span class="form-hint" style="display:inline">(e.g. Super Sport · V12 Hybrid)</span></label>
          <input type="text" name="model_type_label" value="<?= h($fv('model_type_label', $model['model_type_label'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label>CTA Label</label>
          <?php
          $selCta = !empty($errors) && isset($postData['cta_label'])
              ? $postData['cta_label']
              : ($model['cta_label'] ?? 'Buy');
          ?>
          <select name="cta_label">
            <option value="Buy"    <?= ($selCta === 'Buy')    ? 'selected' : '' ?>>Buy</option>
            <option value="Enquire" <?= ($selCta === 'Enquire') ? 'selected' : '' ?>>Enquire</option>
          </select>
        </div>

        <div class="form-group span-3">
          <label>Tagline</label>
          <textarea name="tagline" rows="2"><?= h($fv('tagline', $model['tagline'] ?? '')) ?></textarea>
        </div>

        <div class="form-group">
          <label>Base Price (€)</label>
          <input type="number" name="base_price_eur" value="<?= h($fv('base_price_eur', $model['base_price_eur'] ?? 0, 0)) ?>" min="0" step="0.01" required>
        </div>
        <div class="form-group">
          <label>Limited Units <span class="form-hint" style="display:inline">(blank = unlimited)</span></label>
          <input type="number" name="limited_units" value="<?= h($fv('limited_units', $model['limited_units'] ?? '')) ?>" min="1">
        </div>
        <div class="form-group" style="justify-content:flex-end;padding-top:24px">
          <div style="display:flex;flex-direction:column;gap:8px">
            <?php
            $chkFeatured = !empty($errors) ? isset($postData['is_featured']) : !empty($model['is_featured']);
            $chkNew      = !empty($errors) ? isset($postData['is_new'])      : !empty($model['is_new']);
            $chkSoldOut  = !empty($errors) ? isset($postData['is_sold_out']) : !empty($model['is_sold_out']);
            ?>
            <label class="form-check"><input type="checkbox" name="is_featured" <?= $chkFeatured ? 'checked' : '' ?>> Featured model</label>
            <label class="form-check"><input type="checkbox" name="is_new"      <?= $chkNew      ? 'checked' : '' ?>> Mark as NEW</label>
            <label class="form-check"><input type="checkbox" name="is_sold_out" <?= $chkSoldOut  ? 'checked' : '' ?>> Sold Out</label>
          </div>
        </div>

        <div class="form-group">
          <label>Card Image ID <span class="form-hint" style="display:inline">(transparent PNG)</span></label>
          <?php $selCard = !empty($errors) && isset($postData['card_image_id']) ? $postData['card_image_id'] : ($model['card_image_id'] ?? ''); ?>
          <select name="card_image_id">
            <option value="">— None —</option>
            <?php foreach ($images as $img): ?>
            <option value="<?= (int)$img['id'] ?>" <?= ((string)$selCard === (string)$img['id']) ? 'selected' : '' ?>>
              #<?= (int)$img['id'] ?> — <?= h($img['file_path']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Background Image ID <span class="form-hint" style="display:inline">(card BG JPEG)</span></label>
          <?php $selBg = !empty($errors) && isset($postData['bg_image_id']) ? $postData['bg_image_id'] : ($model['bg_image_id'] ?? ''); ?>
          <select name="bg_image_id">
            <option value="">— None —</option>
            <?php foreach ($images as $img): ?>
            <option value="<?= (int)$img['id'] ?>" <?= ((string)$selBg === (string)$img['id']) ? 'selected' : '' ?>>
              #<?= (int)$img['id'] ?> — <?= h($img['file_path']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

      </div>
    </div>
  </div>

  <!-- ── Performance Specs ── -->
  <div class="card">
    <div class="card-header"><span class="card-title">Performance Specs</span></div>
    <div class="card-body">
      <div class="form-grid cols-3">
        <div class="form-group">
          <label>Power (hp)</label>
          <input type="number" name="power_hp" value="<?= h($fv('power_hp', $spec['power_hp'] ?? '')) ?>" min="0">
        </div>
        <div class="form-group">
          <label>0–100 km/h (s)</label>
          <input type="number" name="accel_0_100_s" value="<?= h($fv('accel_0_100_s', $spec['accel_0_100_s'] ?? '')) ?>" min="0" step="0.1">
        </div>
        <div class="form-group">
          <label>Top Speed (km/h)</label>
          <input type="number" name="top_speed_kmh" value="<?= h($fv('top_speed_kmh', $spec['top_speed_kmh'] ?? '')) ?>" min="0">
        </div>
        <div class="form-group">
          <label>Max RPM <span class="form-hint" style="display:inline">(blank if N/A)</span></label>
          <input type="number" name="max_rpm" value="<?= h($fv('max_rpm', $spec['max_rpm'] ?? '')) ?>" min="0">
        </div>
        <div class="form-group">
          <label>Dry Weight (kg)</label>
          <input type="number" name="dry_weight_kg" value="<?= h($fv('dry_weight_kg', $spec['dry_weight_kg'] ?? '')) ?>" min="0">
        </div>
      </div>
    </div>
  </div>

  <!-- ── Engine Specs ── -->
  <div class="card">
    <div class="card-header"><span class="card-title">Engine / Drivetrain</span></div>
    <div class="card-body">
      <div class="form-grid cols-3">
        <div class="form-group">
          <label>Configuration <span class="form-hint" style="display:inline">(e.g. V12 — 65°)</span></label>
          <input type="text" name="configuration" value="<?= h($fv('configuration', $engine['configuration'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label>Displacement (litres)</label>
          <input type="number" name="displacement_litres" value="<?= h($fv('displacement_litres', $engine['displacement_litres'] ?? '')) ?>" step="0.01">
        </div>
        <div class="form-group">
          <label>Induction Type</label>
          <?php $selIt = !empty($errors) && isset($postData['induction_type']) ? $postData['induction_type'] : ($engine['induction_type'] ?? ''); ?>
          <select name="induction_type">
            <?php foreach (['Naturally Aspirated','Twin Turbocharged','Single Turbocharged','Full Electric','Hybrid'] as $it): ?>
            <option value="<?= h($it) ?>" <?= ($selIt === $it) ? 'selected' : '' ?>><?= h($it) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Max Power (bhp)</label>
          <input type="number" name="max_power_bhp" value="<?= h($fv('max_power_bhp', $engine['max_power_bhp'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label>Peak Torque (Nm)</label>
          <input type="number" name="peak_torque_nm" value="<?= h($fv('peak_torque_nm', $engine['peak_torque_nm'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label>Redline RPM</label>
          <input type="number" name="redline_rpm" value="<?= h($fv('redline_rpm', $engine['redline_rpm'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label>Hybrid Voltage (V) <span class="form-hint" style="display:inline">(0–255, blank if none)</span></label>
          <input type="number" name="hybrid_voltage_v" value="<?= h($fv('hybrid_voltage_v', $engine['hybrid_voltage_v'] ?? '')) ?>" min="0" max="255">
        </div>
        <div class="form-group">
          <label>Transmission <span class="form-hint" style="display:inline">(e.g. 7-speed DCT)</span></label>
          <input type="text" name="transmission" value="<?= h($fv('transmission', $engine['transmission'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label>Drive Layout</label>
          <?php $selDl = !empty($errors) && isset($postData['drive_layout']) ? $postData['drive_layout'] : ($engine['drive_layout'] ?? 'RWD'); ?>
          <select name="drive_layout">
            <?php foreach (['AWD','RWD','FWD'] as $dl): ?>
            <option value="<?= $dl ?>" <?= ($selDl === $dl) ? 'selected' : '' ?>><?= $dl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
  </div>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= $editing ? 'Update Model' : 'Create Model' ?></button>
    <a href="<?= h(admin_url('models.php')) ?>" class="btn btn-ghost">Cancel</a>
  </div>

</form>

<!-- ── Features (only when editing) ── -->
<?php if ($editing && $model): ?>
<div class="card" style="margin-top:22px">
  <div class="card-header"><span class="card-title">Feature List</span></div>
  <div class="card-body">
    <?php if ($features): ?>
    <table class="data-table" style="margin-bottom:16px">
      <thead><tr><th>#</th><th>Feature</th><th></th></tr>
      </thead>
      <tbody>
      <?php foreach ($features as $f): ?>
      <tr>
        <td style="color:var(--muted)"><?= (int)$f['sort_order'] ?></td>
        <td><?= h($f['feature']) ?></td>
        <td>
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="delete_feature">
            <input type="hidden" name="feature_id" value="<?= (int)$f['id'] ?>">
            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Remove?')">Remove</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?>
    <p style="color:var(--muted);font-size:13px;margin-bottom:16px">No features yet.</p>
    <?php endif; ?>
    <!-- Add feature -->
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="add_feature">
      <input type="hidden" name="model_id" value="<?= (int)$model['id'] ?>">
      <div class="inline-form">
        <input type="text" name="new_feature" placeholder="e.g. Carbon Fibre Monocoque Chassis" required style="flex:1">
        <button type="submit" class="btn btn-primary">Add Feature</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php admin_foot(); ?>