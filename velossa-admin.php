<?php
// ══════════════════════════════════════════════════════════════════
//  VELOSSA S.p.A. — Admin Inventory & Management Panel
//  velossa-admin.php
// ══════════════════════════════════════════════════════════════════

ob_start();
session_start();

// ─── Database Configuration ───────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'velossa_db');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ─── Admin Credentials (change in production) ─────────────────────
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'velossa2026'); // plain for demo — hash in production

// ─── PDO Connection ───────────────────────────────────────────────
$pdo = null;
try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatEur(float $n): string {
    return '€' . number_format($n, 0, '.', ',');
}

// ══════════════════════════════════════════════════════════════════
//  AJAX HANDLERS
// ══════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    ini_set('display_errors', '0');
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');

    $jsonResponse = function(bool $ok, string $msg, array $extra = []) {
        ob_clean();
        echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    };

    // Admin login
    if ($_POST['ajax_action'] === 'admin_login') {
        $user = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';
        if ($user === ADMIN_USER && $pass === ADMIN_PASS) {
            $_SESSION['velossa_admin'] = true;
            $jsonResponse(true, 'Welcome back.');
        }
        $jsonResponse(false, 'Invalid credentials.');
    }

    if ($_POST['ajax_action'] === 'admin_logout') {
        session_destroy();
        $jsonResponse(true, 'Logged out.');
    }

    if (!isset($_SESSION['velossa_admin'])) {
        $jsonResponse(false, 'Unauthorised.');
    }

    if (!$pdo) $jsonResponse(false, 'Database unavailable.');

    // ── IMAGE UPLOAD ──────────────────────────────────────────────
    if ($_POST['ajax_action'] === 'upload_model_image') {
        if (empty($_FILES['image_file']['tmp_name'])) {
            $jsonResponse(false, 'No file received.');
        }
        $file    = $_FILES['image_file'];
        $allowed = ['image/jpeg','image/png','image/webp'];
        $mime    = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) {
            $jsonResponse(false, 'Only JPEG, PNG, or WebP images are accepted.');
        }
        if ($file['size'] > 8 * 1024 * 1024) {
            $jsonResponse(false, 'File exceeds the 8 MB limit.');
        }
        $ext    = $mime === 'image/jpeg' ? 'jpg' : ($mime === 'image/webp' ? 'webp' : 'png');
        $dir    = __DIR__ . '/uploads/models/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $fname  = 'model_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest   = $dir . $fname;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $jsonResponse(false, 'Failed to save file.');
        }
        // Get image dimensions
        $size   = getimagesize($dest);
        $w      = $size ? $size[0] : null;
        $h      = $size ? $size[1] : null;
        $altText = trim($_POST['alt_text'] ?? '') ?: 'Car model image';
        $isLazy  = (int)($_POST['is_lazy'] ?? 1);
        $relPath = 'uploads/models/' . $fname;
        $stmt   = $pdo->prepare(
            "INSERT INTO images (file_path, alt_text, width_px, height_px, mime_type, is_lazy)
             VALUES (:file_path, :alt_text, :width_px, :height_px, :mime_type, :is_lazy)"
        );
        $stmt->execute([
            'file_path' => $relPath,
            'alt_text'  => $altText,
            'width_px'  => $w,
            'height_px' => $h,
            'mime_type' => $mime,
            'is_lazy'   => $isLazy,
        ]);
        $imageId = (int)$pdo->lastInsertId();
        $jsonResponse(true, 'Image uploaded.', [
            'image_id'  => $imageId,
            'file_path' => $relPath,
            'url'       => $relPath,
        ]);
    }

    // ── CUSTOMER AVATAR UPLOAD ────────────────────────────────────
    if ($_POST['ajax_action'] === 'upload_customer_avatar') {
        if (empty($_FILES['avatar_file']['tmp_name'])) {
            $jsonResponse(false, 'No file received.');
        }
        $file    = $_FILES['avatar_file'];
        $allowed = ['image/jpeg','image/png','image/webp'];
        $mime    = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) {
            $jsonResponse(false, 'Only JPEG, PNG, or WebP images are accepted.');
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            $jsonResponse(false, 'File exceeds the 5 MB limit.');
        }
        $ext   = $mime === 'image/jpeg' ? 'jpg' : ($mime === 'image/webp' ? 'webp' : 'png');
        $dir   = __DIR__ . '/uploads/customers/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $fname = 'avatar_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest  = $dir . $fname;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $jsonResponse(false, 'Failed to save file.');
        }
        $relPath = 'uploads/customers/' . $fname;
        $custId  = (int)($_POST['customer_id'] ?? 0);
        if ($custId > 0) {
            $pdo->prepare("UPDATE customers SET profile_picture=? WHERE id=?")->execute([$relPath, $custId]);
        }
        $jsonResponse(true, 'Avatar uploaded.', ['file_path' => $relPath]);
    }

    // ── STAFF AVATAR UPLOAD ───────────────────────────────────────
    if ($_POST['ajax_action'] === 'upload_staff_avatar') {
        if (empty($_FILES['avatar_file']['tmp_name'])) {
            $jsonResponse(false, 'No file received.');
        }
        $file    = $_FILES['avatar_file'];
        $allowed = ['image/jpeg','image/png','image/webp'];
        $mime    = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) {
            $jsonResponse(false, 'Only JPEG, PNG, or WebP images are accepted.');
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            $jsonResponse(false, 'File exceeds the 5 MB limit.');
        }
        $ext   = $mime === 'image/jpeg' ? 'jpg' : ($mime === 'image/webp' ? 'webp' : 'png');
        $dir   = __DIR__ . '/uploads/staff/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $fname = 'staff_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest  = $dir . $fname;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $jsonResponse(false, 'Failed to save file.');
        }
        $relPath = 'uploads/staff/' . $fname;
        $staffId = (int)($_POST['staff_id'] ?? 0);
        if ($staffId > 0) {
            $pdo->prepare("UPDATE staff SET profile_picture=? WHERE id=?")->execute([$relPath, $staffId]);
        }
        $jsonResponse(true, 'Avatar uploaded.', ['file_path' => $relPath]);
    }

    try {
        $action = $_POST['ajax_action'];

        // ── DASHBOARD STATS ───────────────────────────────────────
        if ($action === 'get_stats') {
            $stats = [];
            $stats['models']    = $pdo->query("SELECT COUNT(*) FROM car_models")->fetchColumn();
            $stats['customers'] = $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
            $stats['purchases'] = $pdo->query("SELECT COUNT(*) FROM purchases")->fetchColumn();
            $stats['staff']     = $pdo->query("SELECT COUNT(*) FROM staff WHERE is_active=1")->fetchColumn();
            $stats['revenue']   = $pdo->query("SELECT COALESCE(SUM(purchase_price_eur),0) FROM purchases WHERE status NOT IN ('cancelled')")->fetchColumn();
            $stats['pending']   = $pdo->query("SELECT COUNT(*) FROM purchases WHERE status='pending'")->fetchColumn();
            $stats['delivered'] = $pdo->query("SELECT COUNT(*) FROM purchases WHERE status='delivered'")->fetchColumn();
            $jsonResponse(true, '', ['stats' => $stats]);
        }

        // ── DASHBOARD CHART DATA ──────────────────────────────────
        if ($action === 'get_chart_data') {
            // Monthly revenue — last 6 months
            $monthly = $pdo->query("
                SELECT DATE_FORMAT(purchased_at,'%b %Y') AS month_label,
                       DATE_FORMAT(purchased_at,'%Y-%m')  AS month_key,
                       COALESCE(SUM(purchase_price_eur),0) AS revenue,
                       COUNT(*) AS orders
                FROM purchases
                WHERE status NOT IN ('cancelled')
                  AND purchased_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY month_key, month_label
                ORDER BY month_key ASC
            ")->fetchAll();

            // Revenue by model (top 6)
            $byModel = $pdo->query("
                SELECT m.model_code, m.model_name,
                       COALESCE(SUM(p.purchase_price_eur),0) AS revenue,
                       COUNT(p.id) AS orders
                FROM car_models m
                LEFT JOIN purchases p ON p.model_id = m.id AND p.status NOT IN ('cancelled')
                GROUP BY m.id, m.model_code, m.model_name
                ORDER BY revenue DESC
                LIMIT 6
            ")->fetchAll();

            // Status breakdown
            $byStatus = $pdo->query("
                SELECT status, COUNT(*) AS cnt
                FROM purchases
                GROUP BY status
                ORDER BY FIELD(status,'pending','confirmed','production','delivered','cancelled')
            ")->fetchAll();

            // Conversions: pending→confirmed→production→delivered funnel
            $funnel = $pdo->query("
                SELECT
                  SUM(CASE WHEN status IN ('pending','confirmed','production','delivered') THEN 1 ELSE 0 END) AS enquiries,
                  SUM(CASE WHEN status IN ('confirmed','production','delivered') THEN 1 ELSE 0 END) AS confirmed,
                  SUM(CASE WHEN status IN ('production','delivered') THEN 1 ELSE 0 END) AS production,
                  SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered
                FROM purchases
            ")->fetch();

            $jsonResponse(true, '', [
                'monthly'   => $monthly,
                'byModel'   => $byModel,
                'byStatus'  => $byStatus,
                'funnel'    => $funnel,
            ]);
        }

        // ══════════════════════════════════════════════════════════
        //  CAR MODELS
        // ══════════════════════════════════════════════════════════
        if ($action === 'list_models') {
            $rows = $pdo->query("
                SELECT m.id, m.model_code, m.model_name, m.model_year,
                       m.base_price_eur, m.is_featured, m.is_new, m.is_sold_out,
                       m.limited_units, c.label AS category_label,
                       s.power_hp, s.top_speed_kmh, s.accel_0_100_s
                FROM car_models m
                JOIN car_categories c ON c.id = m.category_id
                LEFT JOIN model_specs s ON s.model_id = m.id
                ORDER BY m.sort_order"
            )->fetchAll();
            $jsonResponse(true, '', ['models' => $rows]);
        }

        if ($action === 'get_model') {
            $id   = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT m.*, c.slug AS cat_slug,
                       ci.file_path AS card_image_path,
                       bi.file_path AS bg_image_path
                FROM car_models m
                JOIN car_categories c ON c.id = m.category_id
                LEFT JOIN images ci ON ci.id = m.card_image_id
                LEFT JOIN images bi ON bi.id = m.bg_image_id
                WHERE m.id = ?");
            $stmt->execute([$id]);
            $model = $stmt->fetch();
            $specs = $pdo->prepare("SELECT * FROM model_specs WHERE model_id=?");
            $specs->execute([$id]);
            $jsonResponse(true, '', ['model' => $model, 'specs' => $specs->fetch()]);
        }

        if ($action === 'save_model') {
            $id         = (int)($_POST['id'] ?? 0);
            $catSlug    = trim($_POST['category_slug'] ?? 'supersport');
            $catRow     = $pdo->prepare("SELECT id FROM car_categories WHERE slug=?");
            $catRow->execute([$catSlug]);
            $catId      = $catRow->fetchColumn() ?: 1;

            $cardImgId = $_POST['card_image_id'] !== '' ? (int)$_POST['card_image_id'] : null;
            $bgImgId   = $_POST['bg_image_id']   !== '' ? (int)$_POST['bg_image_id']   : null;

            $fields = [
                'model_code'       => strtoupper(trim($_POST['model_code'] ?? '')),
                'model_name'       => trim($_POST['model_name'] ?? ''),
                'subtitle'         => strtoupper(trim($_POST['subtitle'] ?? '')),
                'category_id'      => $catId,
                'model_year'       => (int)($_POST['model_year'] ?? 2026),
                'model_type_label' => trim($_POST['model_type_label'] ?? ''),
                'tagline'          => trim($_POST['tagline'] ?? ''),
                'cta_label'        => trim($_POST['cta_label'] ?? 'Buy'),
                'base_price_eur'   => (float)str_replace(',', '', $_POST['base_price_eur'] ?? 0),
                'is_featured'      => !empty($_POST['is_featured']) ? 1 : 0,
                'is_new'           => !empty($_POST['is_new']) ? 1 : 0,
                'is_sold_out'      => !empty($_POST['is_sold_out']) ? 1 : 0,
                'limited_units'    => $_POST['limited_units'] !== '' ? (int)$_POST['limited_units'] : null,
                'card_image_id'    => $cardImgId,
                'bg_image_id'      => $bgImgId,
                'sort_order'       => (int)($_POST['sort_order'] ?? 99),
            ];

            if ($id > 0) {
                $set = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($fields)));
                $stmt = $pdo->prepare("UPDATE car_models SET $set WHERE id=:id");
                $fields['id'] = $id;
                $stmt->execute($fields);
                $modelId = $id;
            } else {
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $stmt = $pdo->prepare("INSERT INTO car_models ($cols) VALUES ($vals)");
                $stmt->execute($fields);
                $modelId = (int)$pdo->lastInsertId();
            }

            // Upsert specs
            $specFields = [
                'power_hp'      => (int)($_POST['power_hp'] ?? 0),
                'accel_0_100_s' => (float)($_POST['accel_0_100_s'] ?? 0),
                'top_speed_kmh' => (int)($_POST['top_speed_kmh'] ?? 0),
                'max_rpm'       => $_POST['max_rpm'] !== '' ? (int)$_POST['max_rpm'] : null,
                'dry_weight_kg' => $_POST['dry_weight_kg'] !== '' ? (int)$_POST['dry_weight_kg'] : null,
            ];
            $existSpec = $pdo->prepare("SELECT id FROM model_specs WHERE model_id=?");
            $existSpec->execute([$modelId]);
            if ($existSpec->fetchColumn()) {
                $setS = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($specFields)));
                $specFields['model_id'] = $modelId;
                $pdo->prepare("UPDATE model_specs SET $setS WHERE model_id=:model_id")->execute($specFields);
            } else {
                $specFields['model_id'] = $modelId;
                $cols2 = 'model_id, ' . implode(', ', array_map(fn($k) => "`$k`", array_keys(array_diff_key($specFields, ['model_id' => 0]))));
                $pdo->prepare("INSERT INTO model_specs (model_id, power_hp, accel_0_100_s, top_speed_kmh, max_rpm, dry_weight_kg)
                               VALUES (:model_id, :power_hp, :accel_0_100_s, :top_speed_kmh, :max_rpm, :dry_weight_kg)")
                    ->execute($specFields);
            }
            $jsonResponse(true, $id > 0 ? 'Model updated.' : 'Model added.');
        }

        if ($action === 'delete_model') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM car_models WHERE id=?")->execute([$id]);
            $jsonResponse(true, 'Model deleted.');
        }

        // ══════════════════════════════════════════════════════════
        //  CUSTOMERS
        // ══════════════════════════════════════════════════════════
        if ($action === 'list_customers') {
            $search = '%' . trim($_POST['search'] ?? '') . '%';
            $rows = $pdo->prepare("
                SELECT c.id, c.first_name, c.last_name, c.email, c.phone,
                       c.country, c.city, c.created_at, c.profile_picture,
                       COUNT(p.id) AS purchase_count
                FROM customers c
                LEFT JOIN purchases p ON p.customer_id = c.id
                WHERE CONCAT(c.first_name,' ',c.last_name,' ',c.email) LIKE ?
                GROUP BY c.id ORDER BY c.created_at DESC");
            $rows->execute([$search]);
            $jsonResponse(true, '', ['customers' => $rows->fetchAll()]);
        }

        if ($action === 'get_customer') {
            $id   = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM customers WHERE id=?");
            $stmt->execute([$id]);
            $jsonResponse(true, '', ['customer' => $stmt->fetch()]);
        }

        if ($action === 'save_customer') {
            $id     = (int)($_POST['id'] ?? 0);
            $fields = [
                'first_name' => trim($_POST['first_name'] ?? ''),
                'last_name'  => trim($_POST['last_name'] ?? ''),
                'email'      => strtolower(trim($_POST['email'] ?? '')),
                'phone'      => trim($_POST['phone'] ?? '') ?: null,
                'country'    => trim($_POST['country'] ?? '') ?: null,
                'city'       => trim($_POST['city'] ?? '') ?: null,
                'address'    => trim($_POST['address'] ?? '') ?: null,
            ];
            if (!$fields['first_name'] || !$fields['email'])
                $jsonResponse(false, 'First name and email are required.');

            // ── Handle avatar file uploaded together with save ──────────
            $avatarPath = null;
            if (!empty($_FILES['avatar_file']['tmp_name'])) {
                $file    = $_FILES['avatar_file'];
                $allowed = ['image/jpeg','image/png','image/webp'];
                $mime    = mime_content_type($file['tmp_name']);
                if (in_array($mime, $allowed) && $file['size'] <= 5 * 1024 * 1024) {
                    $ext   = $mime === 'image/jpeg' ? 'jpg' : ($mime === 'image/webp' ? 'webp' : 'png');
                    $dir   = __DIR__ . '/uploads/customers/';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $fname = 'avatar_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (move_uploaded_file($file['tmp_name'], $dir . $fname)) {
                        $avatarPath = 'uploads/customers/' . $fname;
                    }
                }
            }

            if ($id > 0) {
                // Include profile_picture update if a new file was uploaded or a path was explicitly passed
                if ($avatarPath !== null) {
                    $fields['profile_picture'] = $avatarPath;
                } elseif (isset($_POST['profile_picture']) && $_POST['profile_picture'] !== '') {
                    $fields['profile_picture'] = trim($_POST['profile_picture']);
                }
                $set = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($fields)));
                $stmt = $pdo->prepare("UPDATE customers SET $set WHERE id=:id");
                $fields['id'] = $id;
                $stmt->execute($fields);
            } else {
                if ($avatarPath !== null) {
                    $fields['profile_picture'] = $avatarPath;
                } elseif (isset($_POST['profile_picture']) && $_POST['profile_picture'] !== '') {
                    $fields['profile_picture'] = trim($_POST['profile_picture']);
                }
                if (!empty($_POST['password'])) {
                    $fields['password_hash'] = password_hash($_POST['password'], PASSWORD_BCRYPT);
                } else {
                    $fields['password_hash'] = '';
                }
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $pdo->prepare("INSERT INTO customers ($cols) VALUES ($vals)")->execute($fields);
                $id = (int)$pdo->lastInsertId();
            }
            $jsonResponse(true, $id > 0 ? 'Customer updated.' : 'Customer added.', ['customer_id' => $id]);
        }

        if ($action === 'delete_customer') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM customers WHERE id=?")->execute([$id]);
            $jsonResponse(true, 'Customer deleted.');
        }

        // ══════════════════════════════════════════════════════════
        //  PURCHASES
        // ══════════════════════════════════════════════════════════
        if ($action === 'list_purchases') {
            $status = trim($_POST['status_filter'] ?? '');
            $where  = $status ? "WHERE p.status = '$status'" : '';
            $rows   = $pdo->query("
                SELECT p.id,
                       CONCAT('VLS-', YEAR(p.purchased_at), '-', LPAD(p.id,5,'0')) AS ref,
                       CONCAT(c.first_name,' ',c.last_name) AS customer_name,
                       c.email, m.model_name, m.model_code,
                       p.purchase_price_eur, p.status, p.purchased_at, p.notes
                FROM purchases p
                JOIN customers c ON c.id = p.customer_id
                JOIN car_models m ON m.id = p.model_id
                $where ORDER BY p.purchased_at DESC")->fetchAll();
            $jsonResponse(true, '', ['purchases' => $rows]);
        }

        if ($action === 'get_purchase') {
            $id   = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT p.*, CONCAT(c.first_name,' ',c.last_name) AS customer_name,
                       c.email, m.model_name,
                       CONCAT('VLS-', YEAR(p.purchased_at), '-', LPAD(p.id,5,'0')) AS ref
                FROM purchases p
                JOIN customers c ON c.id=p.customer_id
                JOIN car_models m ON m.id=p.model_id
                WHERE p.id=?");
            $stmt->execute([$id]);
            $customers = $pdo->query("SELECT id, CONCAT(first_name,' ',last_name,' (',email,')') AS label FROM customers ORDER BY first_name")->fetchAll();
            $models    = $pdo->query("SELECT id, model_name FROM car_models ORDER BY sort_order")->fetchAll();
            $jsonResponse(true, '', ['purchase' => $stmt->fetch(), 'customers' => $customers, 'models' => $models]);
        }

        if ($action === 'save_purchase') {
            $id     = (int)($_POST['id'] ?? 0);
            $fields = [
                'customer_id'        => (int)($_POST['customer_id'] ?? 0),
                'model_id'           => (int)($_POST['model_id'] ?? 0),
                'purchase_price_eur' => (float)str_replace(',', '', $_POST['purchase_price_eur'] ?? 0),
                'status'             => $_POST['status'] ?? 'pending',
                'notes'              => trim($_POST['notes'] ?? '') ?: null,
            ];
            if ($id > 0) {
                $set = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($fields)));
                $stmt = $pdo->prepare("UPDATE purchases SET $set WHERE id=:id");
                $fields['id'] = $id;
                $stmt->execute($fields);
            } else {
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $pdo->prepare("INSERT INTO purchases ($cols) VALUES ($vals)")->execute($fields);
            }
            $jsonResponse(true, $id > 0 ? 'Purchase updated.' : 'Purchase added.');
        }

        if ($action === 'delete_purchase') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM purchases WHERE id=?")->execute([$id]);
            $jsonResponse(true, 'Purchase deleted.');
        }

        if ($action === 'update_purchase_status') {
            $id     = (int)($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'pending';
            $allowed = ['pending','confirmed','production','delivered','cancelled'];
            if (!in_array($status, $allowed)) $jsonResponse(false, 'Invalid status.');
            $pdo->prepare("UPDATE purchases SET status=? WHERE id=?")->execute([$status, $id]);
            $jsonResponse(true, 'Status updated.');
        }

        // ══════════════════════════════════════════════════════════
        //  STAFF
        // ══════════════════════════════════════════════════════════
        if ($action === 'list_staff') {
            $rows = $pdo->query("
                SELECT id, first_name, last_name, email, phone, role,
                       department, hire_date, salary_eur, is_active, profile_picture
                FROM staff ORDER BY is_active DESC, first_name")->fetchAll();
            $jsonResponse(true, '', ['staff' => $rows]);
        }

        if ($action === 'get_staff') {
            $id   = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM staff WHERE id=?");
            $stmt->execute([$id]);
            $jsonResponse(true, '', ['staff' => $stmt->fetch()]);
        }

        if ($action === 'save_staff') {
            $id     = (int)($_POST['id'] ?? 0);
            $fields = [
                'first_name'  => trim($_POST['first_name'] ?? ''),
                'last_name'   => trim($_POST['last_name'] ?? ''),
                'email'       => strtolower(trim($_POST['email'] ?? '')),
                'phone'       => trim($_POST['phone'] ?? '') ?: null,
                'role'        => trim($_POST['role'] ?? ''),
                'department'  => $_POST['department'] ?? 'operations',
                'hire_date'   => $_POST['hire_date'] ?? date('Y-m-d'),
                'salary_eur'  => $_POST['salary_eur'] !== '' ? (float)$_POST['salary_eur'] : null,
                'is_active'   => isset($_POST['is_active']) ? 1 : 0,
            ];
            if (!$fields['first_name'] || !$fields['email'])
                $jsonResponse(false, 'First name and email are required.');

            // ── Handle avatar file uploaded together with save ──────────
            $avatarPath = null;
            if (!empty($_FILES['avatar_file']['tmp_name'])) {
                $file    = $_FILES['avatar_file'];
                $allowed = ['image/jpeg','image/png','image/webp'];
                $mime    = mime_content_type($file['tmp_name']);
                if (in_array($mime, $allowed) && $file['size'] <= 5 * 1024 * 1024) {
                    $ext   = $mime === 'image/jpeg' ? 'jpg' : ($mime === 'image/webp' ? 'webp' : 'png');
                    $dir   = __DIR__ . '/uploads/staff/';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $fname = 'staff_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (move_uploaded_file($file['tmp_name'], $dir . $fname)) {
                        $avatarPath = 'uploads/staff/' . $fname;
                    }
                }
            }

            if ($id > 0) {
                // Include profile_picture: prefer newly uploaded file, then explicit POST path
                if ($avatarPath !== null) {
                    $fields['profile_picture'] = $avatarPath;
                } elseif (isset($_POST['profile_picture']) && $_POST['profile_picture'] !== '') {
                    $fields['profile_picture'] = trim($_POST['profile_picture']);
                }
                $set = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($fields)));
                $stmt = $pdo->prepare("UPDATE staff SET $set WHERE id=:id");
                $fields['id'] = $id;
                $stmt->execute($fields);
            } else {
                if ($avatarPath !== null) {
                    $fields['profile_picture'] = $avatarPath;
                } elseif (isset($_POST['profile_picture']) && $_POST['profile_picture'] !== '') {
                    $fields['profile_picture'] = trim($_POST['profile_picture']);
                }
                $fields['password_hash'] = !empty($_POST['password'])
                    ? password_hash($_POST['password'], PASSWORD_BCRYPT) : '';
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $pdo->prepare("INSERT INTO staff ($cols) VALUES ($vals)")->execute($fields);
                $id = (int)$pdo->lastInsertId();
            }
            $jsonResponse(true, $id > 0 ? 'Staff updated.' : 'Staff added.', ['staff_id' => $id]);
        }

        if ($action === 'delete_staff') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM staff WHERE id=?")->execute([$id]);
            $jsonResponse(true, 'Staff deleted.');
        }

        if ($action === 'toggle_staff_status') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("UPDATE staff SET is_active = 1 - is_active WHERE id=?")->execute([$id]);
            $jsonResponse(true, 'Status toggled.');
        }

    } catch (PDOException $e) {
        $jsonResponse(false, 'Database error: ' . $e->getMessage());
    }
}

// ── Auth gate ─────────────────────────────────────────────────────
$isLoggedIn = isset($_SESSION['velossa_admin']);
$categories = [];
if ($pdo && $isLoggedIn) {
    $categories = $pdo->query("SELECT slug, label FROM car_categories ORDER BY id")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VELOSSA — Admin Panel</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,600;1,400&family=DM+Mono:wght@300;400;500&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<style>
:root {
    --bg:        #0a0a0b;
    --surface:   #111114;
    --panel:     #16161a;
    --border:    #222228;
    --border2:   #2d2d38;
    --gold:      #c9a84c;
    --gold-dim:  #7a6630;
    --red:       #c0392b;
    --red-dim:   #6b1e17;
    --text:      #e8e6e0;
    --muted:     #7a7870;
    --accent:    #c9a84c;
    --green:     #2ecc71;
    --orange:    #e67e22;
    --blue:      #3498db;
    --status-pending:    #e67e22;
    --status-confirmed:  #3498db;
    --status-production: #9b59b6;
    --status-delivered:  #2ecc71;
    --status-cancelled:  #e74c3c;
}

* { margin:0; padding:0; box-sizing:border-box; }
html, body { height:100%; background:var(--bg); color:var(--text); font-family:'Outfit',sans-serif; font-size:14px; }

/* ── LOGIN ── */
#login-screen {
    position:fixed; inset:0; background:var(--bg);
    display:flex; align-items:center; justify-content:center; z-index:1000;
}
.login-card {
    width:380px; background:var(--surface); border:1px solid var(--border2);
    padding:48px 40px 40px;
}
.login-logo {
    font-family:'Cormorant Garamond',serif; font-size:28px; font-weight:600;
    letter-spacing:0.18em; color:var(--gold); text-align:center; margin-bottom:6px;
}
.login-sub {
    text-align:center; color:var(--muted); font-size:11px; letter-spacing:0.12em;
    text-transform:uppercase; margin-bottom:36px; font-family:'DM Mono',monospace;
}
.login-card .form-group { margin-bottom:18px; }
.login-card label { display:block; font-size:11px; color:var(--muted); letter-spacing:0.1em; text-transform:uppercase; margin-bottom:6px; font-family:'DM Mono',monospace; }
.login-card input { width:100%; background:var(--panel); border:1px solid var(--border2); color:var(--text); padding:11px 14px; font-family:'Outfit',sans-serif; font-size:14px; outline:none; transition:border .2s; }
.login-card input:focus { border-color:var(--gold); }
.btn-login { width:100%; background:var(--gold); color:#0a0a0b; padding:12px; font-family:'Outfit',sans-serif; font-weight:600; font-size:13px; letter-spacing:0.1em; text-transform:uppercase; border:none; cursor:pointer; margin-top:8px; transition:opacity .2s; }
.btn-login:hover { opacity:.85; }
.login-err { color:var(--red); font-size:12px; text-align:center; margin-top:12px; min-height:16px; }

/* ── LAYOUT ── */
#app { display:flex; height:100vh; overflow:hidden; }

/* ── SIDEBAR ── */
.sidebar {
    width:220px; min-width:220px; background:var(--surface);
    border-right:1px solid var(--border); display:flex; flex-direction:column;
    overflow-y:auto;
}
.sidebar-logo {
    padding:28px 24px 20px;
    font-family:'Cormorant Garamond',serif; font-size:22px; letter-spacing:0.15em;
    color:var(--gold); font-weight:600; border-bottom:1px solid var(--border);
}
.sidebar-logo span { display:block; font-family:'DM Mono',monospace; font-size:9px; color:var(--muted); letter-spacing:0.12em; font-weight:400; margin-top:4px; text-transform:uppercase; }
.nav-section { padding:20px 0 8px; }
.nav-label { padding:0 20px 8px; font-size:9px; color:var(--gold-dim); letter-spacing:0.14em; text-transform:uppercase; font-family:'DM Mono',monospace; }
.nav-item {
    display:flex; align-items:center; gap:10px; padding:9px 20px;
    color:var(--muted); cursor:pointer; transition:all .15s; font-size:13px;
    border-left:2px solid transparent; user-select:none;
}
.nav-item:hover { color:var(--text); background:var(--panel); }
.nav-item.active { color:var(--gold); border-left-color:var(--gold); background:rgba(201,168,76,.06); }
.nav-item svg { width:15px; height:15px; opacity:.7; flex-shrink:0; }
.nav-item.active svg { opacity:1; }
.sidebar-footer { margin-top:auto; padding:16px 20px; border-top:1px solid var(--border); }
.btn-logout { width:100%; background:none; border:1px solid var(--border2); color:var(--muted); padding:8px; font-size:12px; cursor:pointer; font-family:'Outfit',sans-serif; letter-spacing:0.06em; transition:all .2s; }
.btn-logout:hover { border-color:var(--red); color:var(--red); }

/* ── MAIN CONTENT ── */
.main { flex:1; overflow-y:auto; background:var(--bg); }
.page { display:none; padding:32px 36px; }
.page.active { display:block; }

/* ── PAGE HEADER ── */
.page-header { display:flex; align-items:flex-start; justify-content:space-between; margin-bottom:28px; }
.page-title { font-family:'Cormorant Garamond',serif; font-size:26px; color:var(--text); font-weight:600; }
.page-sub { font-size:12px; color:var(--muted); margin-top:3px; font-family:'DM Mono',monospace; letter-spacing:0.06em; }

/* ── STAT CARDS ── */
.stats-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:28px; }
.stat-card { background:var(--surface); border:1px solid var(--border); padding:20px 22px; }
.stat-label { font-size:10px; color:var(--muted); letter-spacing:0.12em; text-transform:uppercase; font-family:'DM Mono',monospace; margin-bottom:10px; }
.stat-val { font-size:26px; font-family:'Cormorant Garamond',serif; color:var(--text); font-weight:600; }
.stat-sub { font-size:11px; color:var(--muted); margin-top:4px; }
.stat-card.gold { border-color:var(--gold-dim); }
.stat-card.gold .stat-val { color:var(--gold); }
.stat-card .stat-trend { display:flex; align-items:center; gap:5px; margin-top:8px; font-size:11px; font-family:'DM Mono',monospace; }
.stat-card .stat-trend.up   { color:#2ecc71; }
.stat-card .stat-trend.down { color:#e74c3c; }
.stat-card .stat-trend.neutral { color:var(--muted); }
.stat-icon { width:36px; height:36px; display:flex; align-items:center; justify-content:center; background:rgba(201,168,76,.08); border:1px solid var(--border); flex-shrink:0; }
.stat-row { display:flex; align-items:flex-start; justify-content:space-between; }

/* Chart dashboard grid */
.dash-charts { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:16px; }
.dash-charts-wide { display:grid; grid-template-columns:2fr 1fr; gap:16px; margin-top:16px; }
.chart-panel {
    background:var(--surface); border:1px solid var(--border); padding:20px 22px;
    display:flex; flex-direction:column;
}
.chart-panel.full { grid-column:1/-1; }
.chart-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; }
.chart-title { font-size:10px; color:var(--muted); letter-spacing:.12em; text-transform:uppercase; font-family:'DM Mono',monospace; }
.chart-kicker { font-size:10px; color:var(--gold-dim); font-family:'DM Mono',monospace; letter-spacing:.06em; }
.chart-canvas-wrap { position:relative; flex:1; min-height:0; }
canvas.dash-chart { width:100% !important; }

/* Funnel bars */
.funnel-bar-row { display:flex; align-items:center; gap:10px; margin-bottom:10px; }
.funnel-label { font-size:11px; font-family:'DM Mono',monospace; color:var(--muted); width:90px; flex-shrink:0; text-transform:uppercase; letter-spacing:.06em; }
.funnel-track { flex:1; background:var(--panel); height:8px; position:relative; }
.funnel-fill { height:8px; transition:width .8s cubic-bezier(.4,0,.2,1); }
.funnel-count { font-size:11px; font-family:'DM Mono',monospace; color:var(--muted); width:28px; text-align:right; flex-shrink:0; }

/* Recent purchases list */
.rp-row { display:flex; justify-content:space-between; align-items:center; padding:9px 0; border-bottom:1px solid var(--border); gap:12px; }
.rp-row:last-child { border-bottom:none; }
.rp-name { font-size:13px; color:var(--text); font-weight:500; }
.rp-ref  { font-size:10px; color:var(--muted); font-family:'DM Mono',monospace; margin-top:2px; }
.rp-price { font-size:12px; font-family:'DM Mono',monospace; color:var(--gold); }
.rp-meta { text-align:right; }

/* Stats sparkline strip */
.stat-strip { margin-top:10px; display:flex; align-items:flex-end; gap:2px; height:28px; }
.stat-strip-bar { flex:1; background:rgba(201,168,76,.18); border-radius:1px; transition:height .5s; min-height:3px; }
.stat-strip-bar.hi { background:var(--gold); }

/* ── BUTTONS ── */
.btn { display:inline-flex; align-items:center; gap:6px; padding:8px 18px; font-family:'Outfit',sans-serif; font-size:12px; font-weight:500; letter-spacing:0.06em; cursor:pointer; transition:all .2s; border:none; text-transform:uppercase; }
.btn-primary { background:var(--gold); color:#0a0a0b; }
.btn-primary:hover { opacity:.85; }
.btn-secondary { background:var(--panel); color:var(--text); border:1px solid var(--border2); }
.btn-secondary:hover { border-color:var(--gold); color:var(--gold); }
.btn-danger { background:rgba(192,57,43,.15); color:var(--red); border:1px solid var(--red-dim); }
.btn-danger:hover { background:var(--red); color:#fff; }
.btn-sm { padding:5px 12px; font-size:11px; }
.btn-icon { padding:5px 8px; background:none; color:var(--muted); border:1px solid var(--border); cursor:pointer; transition:all .15s; display:inline-flex; align-items:center; justify-content:center; }
.btn-icon:hover { color:var(--gold); border-color:var(--gold); }
.btn-icon.danger:hover { color:var(--red); border-color:var(--red-dim); }

/* ── TOOLBAR ── */
.toolbar { display:flex; align-items:center; gap:12px; margin-bottom:18px; }
.search-input { background:var(--surface); border:1px solid var(--border); color:var(--text); padding:8px 14px; font-family:'Outfit',sans-serif; font-size:13px; outline:none; width:240px; transition:border .2s; }
.search-input:focus { border-color:var(--gold); }
.filter-select { background:var(--surface); border:1px solid var(--border); color:var(--text); padding:8px 12px; font-family:'Outfit',sans-serif; font-size:13px; outline:none; cursor:pointer; }
.filter-select:focus { border-color:var(--gold); }

/* ── TABLE ── */
.tbl-wrap { background:var(--surface); border:1px solid var(--border); overflow:hidden; }
table { width:100%; border-collapse:collapse; }
thead tr { background:var(--panel); border-bottom:1px solid var(--border2); }
thead th { padding:10px 16px; text-align:left; font-size:10px; color:var(--muted); letter-spacing:0.1em; text-transform:uppercase; font-family:'DM Mono',monospace; font-weight:400; white-space:nowrap; }
tbody tr { border-bottom:1px solid var(--border); transition:background .15s; }
tbody tr:last-child { border-bottom:none; }
tbody tr:hover { background:var(--panel); }
tbody td { padding:11px 16px; font-size:13px; vertical-align:middle; }
.td-mono { font-family:'DM Mono',monospace; font-size:12px; }
.td-muted { color:var(--muted); }

/* ── BADGES ── */
.badge { display:inline-block; padding:2px 9px; font-size:10px; font-family:'DM Mono',monospace; letter-spacing:0.08em; border-radius:0; font-weight:500; text-transform:uppercase; }
.badge-gold   { background:rgba(201,168,76,.12); color:var(--gold); border:1px solid var(--gold-dim); }
.badge-red    { background:rgba(192,57,43,.12); color:#e74c3c; border:1px solid var(--red-dim); }
.badge-green  { background:rgba(46,204,113,.1); color:var(--green); border:1px solid rgba(46,204,113,.3); }
.badge-blue   { background:rgba(52,152,219,.1); color:var(--blue); border:1px solid rgba(52,152,219,.3); }
.badge-purple { background:rgba(155,89,182,.1); color:#9b59b6; border:1px solid rgba(155,89,182,.3); }
.badge-orange { background:rgba(230,126,34,.1); color:var(--orange); border:1px solid rgba(230,126,34,.3); }
.badge-muted  { background:rgba(122,120,112,.1); color:var(--muted); border:1px solid var(--border2); }

/* ── MODAL ── */
.modal-overlay {
    position:fixed; inset:0; background:rgba(0,0,0,.8); z-index:500;
    display:none; align-items:center; justify-content:center;
}
.modal-overlay.open { display:flex; }
.modal {
    background:var(--surface); border:1px solid var(--border2);
    width:600px; max-width:95vw; max-height:90vh; overflow-y:auto;
    position:relative;
}
.modal-lg { width:760px; }
.modal-header {
    display:flex; align-items:center; justify-content:space-between;
    padding:20px 24px; border-bottom:1px solid var(--border);
    position:sticky; top:0; background:var(--surface); z-index:1;
}
.modal-title { font-family:'Cormorant Garamond',serif; font-size:20px; color:var(--gold); }
.modal-close { background:none; border:none; color:var(--muted); font-size:20px; cursor:pointer; line-height:1; padding:2px 6px; }
.modal-close:hover { color:var(--text); }
.modal-body { padding:24px; }
.modal-footer { padding:16px 24px; border-top:1px solid var(--border); display:flex; justify-content:flex-end; gap:10px; background:var(--surface); position:sticky; bottom:0; }

/* ── FORMS ── */
.form-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.form-grid.cols3 { grid-template-columns:1fr 1fr 1fr; }
.form-full { grid-column:1/-1; }
.form-group { display:flex; flex-direction:column; gap:6px; }
.form-group label { font-size:10px; color:var(--muted); letter-spacing:0.1em; text-transform:uppercase; font-family:'DM Mono',monospace; }
.form-group input,
.form-group select,
.form-group textarea {
    background:var(--panel); border:1px solid var(--border2); color:var(--text);
    padding:9px 12px; font-family:'Outfit',sans-serif; font-size:13px; outline:none;
    transition:border .2s; width:100%;
}
.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus { border-color:var(--gold); }
.form-group textarea { resize:vertical; min-height:80px; }
.form-group select { cursor:pointer; }
.form-section-title {
    font-family:'DM Mono',monospace; font-size:10px; color:var(--gold-dim);
    letter-spacing:0.12em; text-transform:uppercase; padding:14px 0 8px;
    border-top:1px solid var(--border); margin-top:8px; grid-column:1/-1;
}
.checkbox-row { display:flex; align-items:center; gap:8px; padding:4px 0; }
.checkbox-row input[type=checkbox] { width:16px; height:16px; accent-color:var(--gold); cursor:pointer; }
.checkbox-row label { font-size:13px; color:var(--text); cursor:pointer; font-family:'Outfit',sans-serif; text-transform:none; letter-spacing:normal; }

/* ── TOAST ── */
#toast {
    position:fixed; bottom:28px; right:28px; z-index:2000;
    background:var(--surface); border:1px solid var(--border2);
    padding:14px 20px; max-width:320px; transform:translateY(20px);
    opacity:0; transition:all .3s; pointer-events:none;
}
#toast.show { opacity:1; transform:translateY(0); }
#toast.success { border-left:3px solid var(--green); }
#toast.error   { border-left:3px solid var(--red); }
.toast-msg { font-size:13px; color:var(--text); }

/* ── SKELETON LOADER ── */
.skeleton { background:linear-gradient(90deg,var(--panel) 25%,var(--border) 50%,var(--panel) 75%); background-size:200%; animation:shimmer 1.4s infinite; height:16px; border-radius:1px; }
@keyframes shimmer { 0%{background-position:200%} 100%{background-position:-200%} }

/* ── EMPTY STATE ── */
.empty-state { text-align:center; padding:60px 20px; color:var(--muted); }
.empty-state svg { width:40px; height:40px; margin-bottom:12px; opacity:.3; }
.empty-state p { font-size:13px; }

/* ── STATUS SELECT inline ── */
.status-pill {
    display:inline-block; padding:3px 10px; font-size:10px; font-family:'DM Mono',monospace;
    letter-spacing:0.08em; text-transform:uppercase; cursor:pointer; border:none;
    font-weight:500;
}

/* ── QUICK ACTIONS ── */
.actions-cell { display:flex; align-items:center; gap:6px; }

/* ── CUSTOMER AVATAR ── */
.cust-avatar {
    width:36px; height:36px; border-radius:50%; object-fit:cover;
    border:1px solid var(--border2); background:var(--panel);
    display:inline-block; vertical-align:middle; flex-shrink:0;
}
.cust-avatar-placeholder {
    width:36px; height:36px; border-radius:50%;
    background:var(--panel); border:1px solid var(--border2);
    display:inline-flex; align-items:center; justify-content:center;
    font-family:'Cormorant Garamond',serif; font-size:14px;
    color:var(--gold-dim); flex-shrink:0;
}
.avatar-upload-zone {
    width:90px; height:90px; border-radius:50%; overflow:hidden;
    border:2px dashed var(--border2); cursor:pointer;
    display:flex; align-items:center; justify-content:center;
    transition:border-color .2s; position:relative; background:var(--panel);
}
.avatar-upload-zone:hover { border-color:var(--gold); }
.avatar-upload-zone img { width:100%; height:100%; object-fit:cover; position:absolute; inset:0; }
.avatar-upload-zone .avatar-overlay {
    position:absolute; inset:0; background:rgba(0,0,0,.55);
    display:flex; align-items:center; justify-content:center;
    opacity:0; transition:opacity .2s; border-radius:50%;
    flex-direction:column; gap:4px;
}
.avatar-upload-zone:hover .avatar-overlay { opacity:1; }
.avatar-overlay span { font-size:10px; color:#fff; font-family:'DM Mono',monospace; letter-spacing:.06em; }

/* ── SCROLLBAR ── */
::-webkit-scrollbar { width:6px; height:6px; }
::-webkit-scrollbar-track { background:var(--bg); }
::-webkit-scrollbar-thumb { background:var(--border2); }
::-webkit-scrollbar-thumb:hover { background:var(--gold-dim); }

/* ══════════════════════════════════════════════════════════════════
   MOBILE-RESPONSIVE ADDITIONS
   ══════════════════════════════════════════════════════════════════ */

/* ── Mobile top bar ── */
#mobile-topbar {
    display:none;
    position:fixed; top:0; left:0; right:0; z-index:400;
    height:54px; background:var(--surface);
    border-bottom:1px solid var(--border);
    align-items:center; justify-content:space-between;
    padding:0 16px;
}
#mobile-topbar .m-logo {
    font-family:'Cormorant Garamond',serif; font-size:20px;
    letter-spacing:0.15em; color:var(--gold); font-weight:600;
}
#hamburger {
    background:none; border:1px solid var(--border2); color:var(--text);
    width:38px; height:38px; display:flex; flex-direction:column;
    align-items:center; justify-content:center; gap:5px; cursor:pointer;
    transition:border-color .2s; padding:0; flex-shrink:0;
}
#hamburger:hover { border-color:var(--gold); }
#hamburger span {
    display:block; width:18px; height:1.5px;
    background:currentColor; transition:all .25s;
}
#hamburger.open span:nth-child(1) { transform:translateY(6.5px) rotate(45deg); }
#hamburger.open span:nth-child(2) { opacity:0; transform:scaleX(0); }
#hamburger.open span:nth-child(3) { transform:translateY(-6.5px) rotate(-45deg); }

/* ── Sidebar overlay ── */
#sidebar-overlay {
    display:none; position:fixed; inset:0; z-index:299;
    background:rgba(0,0,0,.6); backdrop-filter:blur(2px);
}
#sidebar-overlay.visible { display:block; }

/* ── Tablet: 1024px ── */
@media (max-width:1024px) {
    .stats-grid { grid-template-columns:repeat(2,1fr); }
    #page-dashboard > div:last-child { grid-template-columns:1fr !important; }
}

/* ── Mobile: 768px ── */
@media (max-width:768px) {

    /* Show mobile topbar, hide sidebar by default */
    #mobile-topbar { display:flex; }
    #app { padding-top:54px; height:100%; overflow:visible; }

    .sidebar {
        position:fixed; top:54px; left:0; bottom:0; z-index:300;
        transform:translateX(-100%); transition:transform .28s cubic-bezier(.4,0,.2,1);
        width:260px; min-width:260px; box-shadow:4px 0 24px rgba(0,0,0,.5);
    }
    .sidebar.open { transform:translateX(0); }

    .main { overflow-y:auto; height:calc(100vh - 54px); width:100%; }

    /* Pages */
    .page { padding:20px 16px; }
    .page-header { flex-wrap:wrap; gap:12px; margin-bottom:20px; }
    .page-header .btn { width:100%; justify-content:center; }

    /* Stats */
    .stats-grid { grid-template-columns:1fr 1fr; gap:10px; margin-bottom:20px; }
    .stat-card { padding:14px 14px; }
    .stat-val  { font-size:22px; }
    #page-dashboard > div:last-child { grid-template-columns:1fr !important; gap:14px !important; margin-top:0 !important; }

    /* Tables — horizontal scroll */
    .tbl-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
    table { min-width:560px; }

    /* Toolbar */
    .toolbar { flex-wrap:wrap; }
    .search-input { width:100%; }
    .filter-select { width:100%; }

    /* Modals — full width, taller */
    .modal-overlay { align-items:flex-end; padding:0; }
    .modal, .modal-lg {
        width:100%; max-width:100%;
        max-height:92vh; border-left:none; border-right:none; border-bottom:none;
        border-top:2px solid var(--gold-dim);
    }
    .modal-body { padding:16px; }
    .modal-header { padding:16px; }
    .modal-footer { padding:12px 16px; }

    /* Forms — single column on mobile */
    .form-grid { grid-template-columns:1fr; }
    .form-grid.cols3 { grid-template-columns:1fr; }
    .form-full { grid-column:1; }
    .form-section-title { grid-column:1; }

    /* Model image upload — stack on mobile */
    #modal-model .modal-body > div > div[style*="grid-template-columns:1fr 1fr"] {
        grid-template-columns:1fr !important;
    }

    /* Toast bottom left on mobile */
    #toast { left:16px; right:16px; bottom:16px; max-width:none; }

    /* Checkbox row wrap */
    div[style*="display:flex;gap:20px;flex-wrap:wrap"] { gap:12px !important; }
}

/* ── Small phones: 480px ── */
@media (max-width:480px) {
    .stats-grid { grid-template-columns:1fr; }
    .login-card { width:100%; margin:16px; padding:32px 24px 28px; }
    .page-title { font-size:22px; }
    table { min-width:480px; }
}
</style>
</head>
<body>

<!-- ══ MOBILE TOP BAR ════════════════════════════════════════════ -->
<div id="mobile-topbar">
    <button id="hamburger" onclick="toggleSidebar()" aria-label="Toggle menu">
        <span></span><span></span><span></span>
    </button>
    <div class="m-logo">VELOSSA</div>
    <div style="width:38px"></div><!-- spacer to centre logo -->
</div>

<!-- ── Sidebar backdrop overlay ── -->
<div id="sidebar-overlay" onclick="closeSidebar()"></div>

<!-- ══ LOGIN SCREEN ════════════════════════════════════════════════ -->
<div id="login-screen" <?= $isLoggedIn ? 'style="display:none"' : '' ?>>
  <div class="login-card">
    <div class="login-logo">VELOSSA</div>
    <div class="login-sub">Admin Portal · S.p.A. Modena</div>
    <div class="form-group">
      <label>Username</label>
      <input type="text" id="l-user" placeholder="admin" autocomplete="username">
    </div>
    <div class="form-group">
      <label>Password</label>
      <input type="password" id="l-pass" placeholder="••••••••" autocomplete="current-password">
    </div>
    <button class="btn-login" onclick="doLogin()">Enter</button>
    <div class="login-err" id="login-err"></div>
  </div>
</div>

<!-- ══ APP SHELL ═══════════════════════════════════════════════════ -->
<div id="app" <?= !$isLoggedIn ? 'style="display:none"' : '' ?>>

  <!-- SIDEBAR -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">VELOSSA<span>Administration</span></div>
    <nav>
      <div class="nav-section">
        <div class="nav-label">Overview</div>
        <div class="nav-item active" data-page="dashboard" onclick="switchPage(this)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
          Dashboard
        </div>
      </div>
      <div class="nav-section">
        <div class="nav-label">Inventory</div>
        <div class="nav-item" data-page="models" onclick="switchPage(this)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M5 17H3a2 2 0 01-2-2V5a2 2 0 012-2h11a2 2 0 012 2v3"/><rect x="9" y="11" width="14" height="10" rx="1"/><circle cx="12" cy="21" r="1"/><circle cx="20" cy="21" r="1"/></svg>
          Car Models
        </div>
      </div>
      <div class="nav-section">
        <div class="nav-label">Commerce</div>
        <div class="nav-item" data-page="purchases" onclick="switchPage(this)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
          Purchases
        </div>
        <div class="nav-item" data-page="customers" onclick="switchPage(this)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
          Customers
        </div>
      </div>
      <div class="nav-section">
        <div class="nav-label">People</div>
        <div class="nav-item" data-page="staff" onclick="switchPage(this)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          Staff
        </div>
      </div>
    </nav>
    <div class="sidebar-footer">
      <button class="btn-logout" onclick="doLogout()">Sign Out</button>
    </div>
  </aside>

  <!-- MAIN -->
  <main class="main">

    <!-- ── DASHBOARD ── -->
    <div class="page active" id="page-dashboard">
      <div class="page-header">
        <div>
          <div class="page-title">Dashboard</div>
          <div class="page-sub">Velossa S.p.A. · Modena Operations Overview</div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;font-size:10px;color:var(--muted);font-family:'DM Mono',monospace;letter-spacing:.08em;" id="dash-timestamp"></div>
      </div>

      <!-- Stat cards -->
      <div class="stats-grid" id="dash-stats">
        <div class="stat-card"><div class="stat-label">Car Models</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Customers</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Total Purchases</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card gold"><div class="stat-label">Pipeline Revenue</div><div class="stat-val skeleton" style="width:120px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Pending Orders</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Active Staff</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
      </div>

      <!-- Wide chart row: Revenue trend + Donut -->
      <div class="dash-charts-wide">
        <div class="chart-panel" style="min-height:280px;">
          <div class="chart-header">
            <span class="chart-title">Monthly Revenue Pipeline</span>
            <span class="chart-kicker" id="dash-revenue-kicker">— last 6 months</span>
          </div>
          <div class="chart-canvas-wrap" style="height:220px;">
            <canvas id="chart-revenue" class="dash-chart"></canvas>
          </div>
        </div>
        <div class="chart-panel" style="min-height:280px;">
          <div class="chart-header">
            <span class="chart-title">Order Status</span>
            <span class="chart-kicker" id="dash-status-kicker">all time</span>
          </div>
          <div class="chart-canvas-wrap" style="height:170px;">
            <canvas id="chart-status" class="dash-chart"></canvas>
          </div>
          <div id="dash-status-legend" style="margin-top:12px;display:flex;flex-direction:column;gap:5px;"></div>
        </div>
      </div>

      <!-- Second chart row: Model revenue bar + Recent purchases -->
      <div class="dash-charts">
        <div class="chart-panel" style="min-height:270px;">
          <div class="chart-header">
            <span class="chart-title">Revenue by Model</span>
            <span class="chart-kicker">excl. cancelled</span>
          </div>
          <div class="chart-canvas-wrap" style="height:210px;">
            <canvas id="chart-models" class="dash-chart"></canvas>
          </div>
        </div>
        <div class="chart-panel" style="min-height:270px;">
          <div class="chart-header">
            <span class="chart-title">Recent Purchases</span>
            <span class="chart-kicker">latest 5 orders</span>
          </div>
          <div id="dash-recent-purchases" style="flex:1;">
            <div class="skeleton" style="height:14px;margin-bottom:10px"></div>
            <div class="skeleton" style="height:14px;margin-bottom:10px;width:80%"></div>
            <div class="skeleton" style="height:14px;width:60%"></div>
          </div>
        </div>
      </div>

      <!-- Funnel row -->
      <div class="dash-charts" style="margin-top:0;">
        <div class="chart-panel" style="grid-column:1/-1;">
          <div class="chart-header">
            <span class="chart-title">Order Pipeline Funnel</span>
            <span class="chart-kicker">enquiry → delivery conversion</span>
          </div>
          <div id="dash-funnel" style="display:flex;flex-direction:column;gap:0;width:100%;max-width:680px;">
            <div class="skeleton" style="height:8px;margin-bottom:12px"></div>
            <div class="skeleton" style="height:8px;margin-bottom:12px;width:70%"></div>
          </div>
        </div>
      </div>
    </div>

    <!-- ── CAR MODELS ── -->
    <div class="page" id="page-models">
      <div class="page-header">
        <div>
          <div class="page-title">Car Models</div>
          <div class="page-sub">Manage the Velossa Collection</div>
        </div>
        <button class="btn btn-primary" onclick="openModelModal()">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add Model
        </button>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr>
            <th>Code</th><th>Model Name</th><th>Category</th><th>Year</th>
            <th>Power</th><th>Top Speed</th><th>Base Price</th>
            <th>Flags</th><th>Actions</th>
          </tr></thead>
          <tbody id="models-tbody">
            <tr><td colspan="9" style="text-align:center;padding:40px;color:var(--muted)">Loading…</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── CUSTOMERS ── -->
    <div class="page" id="page-customers">
      <div class="page-header">
        <div>
          <div class="page-title">Customers</div>
          <div class="page-sub">Registered buyers & enquiry contacts</div>
        </div>
        <button class="btn btn-primary" onclick="openCustomerModal()">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add Customer
        </button>
      </div>
      <div class="toolbar">
        <input class="search-input" type="text" id="customer-search" placeholder="Search name or email…" oninput="loadCustomers()">
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr>
            <th>Photo</th><th>Name</th><th>Email</th><th>Phone</th>
            <th>Location</th><th>Orders</th><th>Registered</th><th>Actions</th>
          </tr></thead>
          <tbody id="customers-tbody">
            <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--muted)">Loading…</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── PURCHASES ── -->
    <div class="page" id="page-purchases">
      <div class="page-header">
        <div>
          <div class="page-title">Purchases</div>
          <div class="page-sub">Order management & status tracking</div>
        </div>
        <button class="btn btn-primary" onclick="openPurchaseModal()">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          New Order
        </button>
      </div>
      <div class="toolbar">
        <select class="filter-select" id="status-filter" onchange="loadPurchases()">
          <option value="">All Statuses</option>
          <option value="pending">Pending</option>
          <option value="confirmed">Confirmed</option>
          <option value="production">In Production</option>
          <option value="delivered">Delivered</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr>
            <th>Reference</th><th>Customer</th><th>Model</th>
            <th>Price</th><th>Status</th><th>Date</th><th>Actions</th>
          </tr></thead>
          <tbody id="purchases-tbody">
            <tr><td colspan="7" style="text-align:center;padding:40px;color:var(--muted)">Loading…</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── STAFF ── -->
    <div class="page" id="page-staff">
      <div class="page-header">
        <div>
          <div class="page-title">Staff</div>
          <div class="page-sub">Internal team registry — Velossa S.p.A.</div>
        </div>
        <button class="btn btn-primary" onclick="openStaffModal()">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add Staff
        </button>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr>
            <th>Photo</th><th>Name</th><th>Email</th><th>Role</th>
            <th>Department</th><th>Hired</th><th>Salary (€)</th><th>Status</th><th>Actions</th>
          </tr></thead>
          <tbody id="staff-tbody">
            <tr><td colspan="9" style="text-align:center;padding:40px;color:var(--muted)">Loading…</td></tr>
          </tbody>
        </table>
      </div>
    </div>

  </main>
</div>

<!-- ══ MODALS ════════════════════════════════════════════════════ -->

<!-- Car Model Modal -->
<div class="modal-overlay" id="modal-model">
  <div class="modal modal-lg">
    <div class="modal-header">
      <div class="modal-title" id="model-modal-title">Add Car Model</div>
      <button class="modal-close" onclick="closeModal('modal-model')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="m-id">
      <div class="form-grid">
        <div class="form-group">
          <label>Model Code *</label>
          <input type="text" id="m-code" placeholder="SR-900">
        </div>
        <div class="form-group">
          <label>Model Name *</label>
          <input type="text" id="m-name" placeholder="SR-900 TEMPESTA">
        </div>
        <div class="form-group">
          <label>Subtitle</label>
          <input type="text" id="m-subtitle" placeholder="TEMPESTA">
        </div>
        <div class="form-group">
          <label>Category</label>
          <select id="m-category">
            <?php foreach($categories as $c): ?>
            <option value="<?= h($c['slug']) ?>"><?= h($c['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Model Year</label>
          <input type="number" id="m-year" value="2026" min="1963" max="2099">
        </div>
        <div class="form-group">
          <label>Type Label</label>
          <input type="text" id="m-type-label" placeholder="Super Sport · V12 Hybrid">
        </div>
        <div class="form-group form-full">
          <label>Tagline</label>
          <input type="text" id="m-tagline" placeholder="The most powerful road-legal Velossa ever built.">
        </div>
        <div class="form-group">
          <label>Base Price (EUR) *</label>
          <input type="number" id="m-price" placeholder="380000" min="0">
        </div>
        <div class="form-group">
          <label>CTA Label</label>
          <select id="m-cta">
            <option value="Buy">Buy</option>
            <option value="Configure">Configure</option>
          </select>
        </div>
        <div class="form-group">
          <label>Limited Units (blank = unlimited)</label>
          <input type="number" id="m-limited" placeholder="33" min="1">
        </div>
        <div class="form-group">
          <label>Sort Order</label>
          <input type="number" id="m-sort" value="99" min="1">
        </div>
        <div style="grid-column:1/-1;display:flex;gap:20px;flex-wrap:wrap;padding:8px 0;">
          <label class="checkbox-row"><input type="checkbox" id="m-featured"> <span>Featured</span></label>
          <label class="checkbox-row"><input type="checkbox" id="m-new"> <span>New Model</span></label>
          <label class="checkbox-row"><input type="checkbox" id="m-soldout"> <span>Sold Out</span></label>
        </div>

        <div class="form-section-title">Model Images</div>
        <div class="form-group" style="grid-column:1/-1">
          <input type="hidden" id="m-card-image-id">
          <input type="hidden" id="m-bg-image-id">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">

            <!-- Card Image (transparent PNG render) -->
            <div style="background:var(--panel);border:1px solid var(--border2);padding:14px;">
              <div style="font-size:10px;color:var(--muted);letter-spacing:.1em;text-transform:uppercase;font-family:'DM Mono',monospace;margin-bottom:10px;">
                Card Image <span style="color:var(--gold-dim)">(transparent PNG render)</span>
              </div>
              <div id="card-img-preview" style="width:100%;height:100px;background:var(--bg);border:1px dashed var(--border2);display:flex;align-items:center;justify-content:center;margin-bottom:10px;overflow:hidden;">
                <span style="font-size:11px;color:var(--muted)" id="card-img-placeholder">No image selected</span>
                <img id="card-img-thumb" src="" alt="" style="max-height:96px;max-width:100%;display:none;object-fit:contain;">
              </div>
              <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="file" id="card-img-file" accept="image/png,image/jpeg,image/webp" style="display:none" onchange="handleImageSelect(this,'card')">
                <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('card-img-file').click()">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                  Choose File
                </button>
                <span id="card-img-upload-btn" style="display:none">
                  <button type="button" class="btn btn-primary btn-sm" onclick="uploadModelImage('card')">Upload</button>
                </span>
              </label>
              <div id="card-img-status" style="font-size:11px;color:var(--muted);margin-top:6px;font-family:'DM Mono',monospace;"></div>
            </div>

            <!-- Background Image (JPEG) -->
            <div style="background:var(--panel);border:1px solid var(--border2);padding:14px;">
              <div style="font-size:10px;color:var(--muted);letter-spacing:.1em;text-transform:uppercase;font-family:'DM Mono',monospace;margin-bottom:10px;">
                Background Image <span style="color:var(--gold-dim)">(card background JPEG)</span>
              </div>
              <div id="bg-img-preview" style="width:100%;height:100px;background:var(--bg);border:1px dashed var(--border2);display:flex;align-items:center;justify-content:center;margin-bottom:10px;overflow:hidden;">
                <span style="font-size:11px;color:var(--muted)" id="bg-img-placeholder">No image selected</span>
                <img id="bg-img-thumb" src="" alt="" style="max-height:96px;max-width:100%;display:none;object-fit:cover;">
              </div>
              <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="file" id="bg-img-file" accept="image/png,image/jpeg,image/webp" style="display:none" onchange="handleImageSelect(this,'bg')">
                <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('bg-img-file').click()">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                  Choose File
                </button>
                <span id="bg-img-upload-btn" style="display:none">
                  <button type="button" class="btn btn-primary btn-sm" onclick="uploadModelImage('bg')">Upload</button>
                </span>
              </label>
              <div id="bg-img-status" style="font-size:11px;color:var(--muted);margin-top:6px;font-family:'DM Mono',monospace;"></div>
            </div>

          </div>
        </div>

        <div class="form-section-title">Performance Specs</div>
        <div class="form-group">
          <label>Power (HP)</label>
          <input type="number" id="m-hp" placeholder="900">
        </div>
        <div class="form-group">
          <label>0–100 km/h (s)</label>
          <input type="number" id="m-accel" placeholder="2.6" step="0.1">
        </div>
        <div class="form-group">
          <label>Top Speed (km/h)</label>
          <input type="number" id="m-topspeed" placeholder="348">
        </div>
        <div class="form-group">
          <label>Max RPM (optional)</label>
          <input type="number" id="m-rpm" placeholder="9200">
        </div>
        <div class="form-group">
          <label>Dry Weight (kg, optional)</label>
          <input type="number" id="m-weight" placeholder="1280">
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" onclick="closeModal('modal-model')">Cancel</button>
      <button class="btn btn-primary" onclick="saveModel()">Save Model</button>
    </div>
  </div>
</div>

<!-- Customer Modal -->
<div class="modal-overlay" id="modal-customer">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title" id="cust-modal-title">Add Customer</div>
      <button class="modal-close" onclick="closeModal('modal-customer')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="c-id">

      <!-- Profile Picture -->
      <div style="display:flex;align-items:center;gap:20px;margin-bottom:20px;padding-bottom:18px;border-bottom:1px solid var(--border);">
        <div>
          <div class="avatar-upload-zone" id="c-avatar-zone" onclick="document.getElementById('c-avatar-file').click()" title="Click to change photo">
            <img id="c-avatar-thumb" src="" alt="" style="display:none">
            <div id="c-avatar-placeholder" style="display:flex;flex-direction:column;align-items:center;gap:6px;">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
            </div>
            <div class="avatar-overlay">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              <span>Change</span>
            </div>
          </div>
          <input type="file" id="c-avatar-file" accept="image/jpeg,image/png,image/webp" style="display:none" onchange="handleCustomerAvatarSelect(this)">
          <input type="hidden" id="c-avatar-path" value="">
        </div>
        <div style="flex:1;">
          <div style="font-size:12px;color:var(--text);font-weight:500;margin-bottom:4px;">Profile Picture</div>
          <div style="font-size:11px;color:var(--muted);font-family:'DM Mono',monospace;line-height:1.7;">
            JPEG, PNG or WebP · Max 5 MB<br>
            Click the circle to select a photo
          </div>
          <div id="c-avatar-status" style="font-size:11px;color:var(--muted);margin-top:6px;font-family:'DM Mono',monospace;"></div>
          <span id="c-avatar-upload-btn" style="display:none;margin-top:8px;">
            <button type="button" class="btn btn-primary btn-sm" onclick="uploadCustomerAvatar()">Upload Photo</button>
          </span>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label>First Name *</label>
          <input type="text" id="c-firstname" placeholder="Luca">
        </div>
        <div class="form-group">
          <label>Last Name *</label>
          <input type="text" id="c-lastname" placeholder="Ferretti">
        </div>
        <div class="form-group">
          <label>Email *</label>
          <input type="email" id="c-email" placeholder="luca@example.com">
        </div>
        <div class="form-group">
          <label>Phone</label>
          <input type="text" id="c-phone" placeholder="+39 02 1234 5678">
        </div>
        <div class="form-group">
          <label>Country</label>
          <input type="text" id="c-country" placeholder="Italy">
        </div>
        <div class="form-group">
          <label>City</label>
          <input type="text" id="c-city" placeholder="Milan">
        </div>
        <div class="form-group form-full">
          <label>Address</label>
          <input type="text" id="c-address" placeholder="Via della Repubblica 12">
        </div>
        <div class="form-group form-full" id="c-pass-group">
          <label>Password (leave blank to keep existing)</label>
          <input type="password" id="c-password" placeholder="Min. 8 characters">
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" onclick="closeModal('modal-customer')">Cancel</button>
      <button class="btn btn-primary" onclick="saveCustomer()">Save Customer</button>
    </div>
  </div>
</div>

<!-- Purchase Modal -->
<div class="modal-overlay" id="modal-purchase">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title" id="purch-modal-title">New Purchase Order</div>
      <button class="modal-close" onclick="closeModal('modal-purchase')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="p-id">
      <div class="form-grid">
        <div class="form-group form-full">
          <label>Customer *</label>
          <select id="p-customer"><option value="">— Select Customer —</option></select>
        </div>
        <div class="form-group form-full">
          <label>Car Model *</label>
          <select id="p-model"><option value="">— Select Model —</option></select>
        </div>
        <div class="form-group">
          <label>Purchase Price (EUR) *</label>
          <input type="number" id="p-price" placeholder="380000" min="0">
        </div>
        <div class="form-group">
          <label>Status</label>
          <select id="p-status">
            <option value="pending">Pending</option>
            <option value="confirmed">Confirmed</option>
            <option value="production">In Production</option>
            <option value="delivered">Delivered</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
        <div class="form-group form-full">
          <label>Notes / Configuration Summary</label>
          <textarea id="p-notes" placeholder="Rosso Inferno · Carbon Pack · 21&quot; Carbon Wheels…"></textarea>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" onclick="closeModal('modal-purchase')">Cancel</button>
      <button class="btn btn-primary" onclick="savePurchase()">Save Order</button>
    </div>
  </div>
</div>

<!-- Staff Modal -->
<div class="modal-overlay" id="modal-staff">
  <div class="modal modal-lg">
    <div class="modal-header">
      <div class="modal-title" id="staff-modal-title">Add Staff Member</div>
      <button class="modal-close" onclick="closeModal('modal-staff')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="s-id">

      <!-- Profile Picture -->
      <div style="display:flex;align-items:center;gap:20px;margin-bottom:20px;padding-bottom:18px;border-bottom:1px solid var(--border);">
        <div>
          <div class="avatar-upload-zone" id="s-avatar-zone" onclick="document.getElementById('s-avatar-file').click()" title="Click to change photo">
            <img id="s-avatar-thumb" src="" alt="" style="display:none">
            <div id="s-avatar-placeholder" style="display:flex;flex-direction:column;align-items:center;gap:6px;">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
            </div>
            <div class="avatar-overlay">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              <span>Change</span>
            </div>
          </div>
          <input type="file" id="s-avatar-file" accept="image/jpeg,image/png,image/webp" style="display:none" onchange="handleStaffAvatarSelect(this)">
          <input type="hidden" id="s-avatar-path" value="">
        </div>
        <div style="flex:1;">
          <div style="font-size:12px;color:var(--text);font-weight:500;margin-bottom:4px;">Profile Picture</div>
          <div style="font-size:11px;color:var(--muted);font-family:'DM Mono',monospace;line-height:1.7;">
            JPEG, PNG or WebP · Max 5 MB<br>
            Click the circle to select a photo
          </div>
          <div id="s-avatar-status" style="font-size:11px;color:var(--muted);margin-top:6px;font-family:'DM Mono',monospace;"></div>
          <span id="s-avatar-upload-btn" style="display:none;margin-top:8px;">
            <button type="button" class="btn btn-primary btn-sm" onclick="uploadStaffAvatar()">Upload Photo</button>
          </span>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label>First Name *</label>
          <input type="text" id="s-firstname" placeholder="Marco">
        </div>
        <div class="form-group">
          <label>Last Name *</label>
          <input type="text" id="s-lastname" placeholder="Velossa">
        </div>
        <div class="form-group">
          <label>Email *</label>
          <input type="email" id="s-email" placeholder="marco@velossa.com">
        </div>
        <div class="form-group">
          <label>Phone</label>
          <input type="text" id="s-phone" placeholder="+39 059 1234 567">
        </div>
        <div class="form-group">
          <label>Job Title / Role</label>
          <input type="text" id="s-role" placeholder="Atelier Engineer">
        </div>
        <div class="form-group">
          <label>Department</label>
          <select id="s-dept">
            <option value="engineering">Engineering</option>
            <option value="design">Design</option>
            <option value="sales">Sales</option>
            <option value="racing">Racing</option>
            <option value="marketing">Marketing</option>
            <option value="operations">Operations</option>
            <option value="executive">Executive</option>
          </select>
        </div>
        <div class="form-group">
          <label>Hire Date</label>
          <input type="date" id="s-hiredate">
        </div>
        <div class="form-group">
          <label>Annual Salary (EUR)</label>
          <input type="number" id="s-salary" placeholder="65000">
        </div>
        <div class="form-group form-full" id="s-pass-group">
          <label>Password (leave blank to keep existing)</label>
          <input type="password" id="s-password" placeholder="Min. 8 characters">
        </div>
        <div style="grid-column:1/-1">
          <label class="checkbox-row"><input type="checkbox" id="s-active" checked> <span>Active Employee</span></label>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" onclick="closeModal('modal-staff')">Cancel</button>
      <button class="btn btn-primary" onclick="saveStaff()">Save Staff</button>
    </div>
  </div>
</div>

<!-- Confirm Modal -->
<div class="modal-overlay" id="modal-confirm">
  <div class="modal" style="width:400px">
    <div class="modal-header">
      <div class="modal-title" style="color:var(--red)">Confirm Delete</div>
      <button class="modal-close" onclick="closeModal('modal-confirm')">×</button>
    </div>
    <div class="modal-body">
      <p id="confirm-msg" style="font-size:14px;color:var(--text);line-height:1.6"></p>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" onclick="closeModal('modal-confirm')">Cancel</button>
      <button class="btn btn-danger" id="confirm-ok-btn">Delete</button>
    </div>
  </div>
</div>

<!-- Toast -->
<div id="toast"><div class="toast-msg" id="toast-msg"></div></div>

<script>
// ══════════════════════════════════════════════════════════════════
//  VELOSSA ADMIN — JavaScript
// ══════════════════════════════════════════════════════════════════

const SELF = window.location.pathname.split('/').pop() || 'velossa-admin.php';

async function api(data) {
    const fd = new FormData();
    for (const [k,v] of Object.entries(data)) {
        if (v === null || v === undefined) fd.append(k, '');
        else fd.append(k, v);
    }
    const res = await fetch(SELF, { method:'POST', body:fd });
    return res.json();
}

function toast(msg, type='success') {
    const el = document.getElementById('toast');
    document.getElementById('toast-msg').textContent = msg;
    el.className = `show ${type}`;
    setTimeout(() => { el.className = ''; }, 3400);
}

// ── LOGIN / LOGOUT ────────────────────────────────────────────────
async function doLogin() {
    const user = document.getElementById('l-user').value.trim();
    const pass = document.getElementById('l-pass').value;
    const r = await api({ ajax_action:'admin_login', username:user, password:pass });
    if (r.success) {
        document.getElementById('login-screen').style.display = 'none';
        document.getElementById('app').style.display = 'flex';
        initApp();
    } else {
        document.getElementById('login-err').textContent = r.message;
    }
}
document.getElementById('l-pass')?.addEventListener('keydown', e => { if(e.key==='Enter') doLogin(); });

async function doLogout() {
    await api({ ajax_action:'admin_logout' });
    location.reload();
}

// ── PAGE NAVIGATION ───────────────────────────────────────────────
function switchPage(el) {
    document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
    document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
    el.classList.add('active');
    const page = el.dataset.page;
    document.getElementById('page-' + page).classList.add('active');
    if (page === 'dashboard') loadDashboard();
    if (page === 'models')    loadModels();
    if (page === 'customers') loadCustomers();
    if (page === 'purchases') loadPurchases();
    if (page === 'staff')     loadStaff();
    // Close sidebar on mobile after navigation
    closeSidebar();
}

function initApp() {
    loadDashboard();
    loadModels();
}

// ── MODAL HELPERS ─────────────────────────────────────────────────
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if(e.target === m) m.classList.remove('open'); });
});

function confirmDelete(msg, onOk) {
    document.getElementById('confirm-msg').textContent = msg;
    const btn = document.getElementById('confirm-ok-btn');
    btn.onclick = () => { closeModal('modal-confirm'); onOk(); };
    openModal('modal-confirm');
}

// ── STATUS BADGE ──────────────────────────────────────────────────
const STATUS_COLORS = {
    pending:    'badge-orange',
    confirmed:  'badge-blue',
    production: 'badge-purple',
    delivered:  'badge-green',
    cancelled:  'badge-red',
};
function statusBadge(s) {
    return `<span class="badge ${STATUS_COLORS[s]||'badge-muted'}">${s}</span>`;
}

const DEPT_COLORS = {
    engineering:'badge-blue', design:'badge-purple', sales:'badge-gold',
    racing:'badge-red', marketing:'badge-orange', operations:'badge-muted', executive:'badge-gold'
};

// ══════════════════════════════════════════════════════════════════
//  MOBILE SIDEBAR TOGGLE
// ══════════════════════════════════════════════════════════════════
function toggleSidebar() {
    const sidebar  = document.getElementById('sidebar');
    const overlay  = document.getElementById('sidebar-overlay');
    const hamburger = document.getElementById('hamburger');
    const isOpen   = sidebar.classList.contains('open');
    if (isOpen) {
        sidebar.classList.remove('open');
        overlay.classList.remove('visible');
        hamburger.classList.remove('open');
    } else {
        sidebar.classList.add('open');
        overlay.classList.add('visible');
        hamburger.classList.add('open');
    }
}

function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebar-overlay').classList.remove('visible');
    document.getElementById('hamburger').classList.remove('open');
}

// ══════════════════════════════════════════════════════════════════
//  DASHBOARD
// ══════════════════════════════════════════════════════════════════
let _chartRevenue = null, _chartStatus = null, _chartModels = null;

function destroyChart(ref) { if (ref) { try { ref.destroy(); } catch(e){} } }

const CHART_DEFAULTS = {
    font: { family: "'DM Mono', monospace", size: 11 },
    color: '#7a7870',
};
Chart.defaults.font.family  = CHART_DEFAULTS.font.family;
Chart.defaults.font.size    = CHART_DEFAULTS.font.size;
Chart.defaults.color        = CHART_DEFAULTS.color;

const CHART_STATUS_COLORS = {
    pending:    '#e67e22',
    confirmed:  '#3498db',
    production: '#9b59b6',
    delivered:  '#2ecc71',
    cancelled:  '#e74c3c',
};

async function loadDashboard() {
    // Timestamp
    const ts = document.getElementById('dash-timestamp');
    if (ts) ts.textContent = 'Updated ' + new Date().toLocaleTimeString('en-GB', {hour:'2-digit',minute:'2-digit'});

    // ── Stats ──────────────────────────────────────────────────────
    const r = await api({ ajax_action:'get_stats' });
    if (!r.success) return;
    const s = r.stats;
    const grid = document.getElementById('dash-stats');
    grid.innerHTML = `
      <div class="stat-card">
        <div class="stat-row"><div><div class="stat-label">Car Models</div><div class="stat-val">${s.models}</div><div class="stat-sub">in collection</div></div>
        <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--gold)" stroke-width="1.5"><path d="M5 17H3a2 2 0 01-2-2V5a2 2 0 012-2h11a2 2 0 012 2v3"/><rect x="9" y="11" width="14" height="10" rx="1"/><circle cx="12" cy="21" r="1"/><circle cx="20" cy="21" r="1"/></svg></div></div>
      </div>
      <div class="stat-card">
        <div class="stat-row"><div><div class="stat-label">Customers</div><div class="stat-val">${s.customers}</div><div class="stat-sub">registered</div></div>
        <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="1.5"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg></div></div>
      </div>
      <div class="stat-card">
        <div class="stat-row"><div><div class="stat-label">Total Purchases</div><div class="stat-val">${s.purchases}</div><div class="stat-sub">all time</div></div>
        <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="1.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div></div>
      </div>
      <div class="stat-card gold">
        <div class="stat-row"><div><div class="stat-label">Pipeline Revenue</div><div class="stat-val">€${Number(s.revenue).toLocaleString()}</div><div class="stat-sub">excl. cancelled</div></div>
        <div class="stat-icon" style="background:rgba(201,168,76,.15);border-color:var(--gold-dim)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--gold)" stroke-width="1.5"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div></div>
      </div>
      <div class="stat-card">
        <div class="stat-row"><div><div class="stat-label">Pending Orders</div><div class="stat-val">${s.pending}</div><div class="stat-sub">awaiting action</div></div>
        <div class="stat-icon" style="${s.pending>0?'background:rgba(230,126,34,.08);border-color:rgba(230,126,34,.3)':''}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="${s.pending>0?'var(--orange)':'var(--muted)'}" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div></div>
      </div>
      <div class="stat-card">
        <div class="stat-row"><div><div class="stat-label">Active Staff</div><div class="stat-val">${s.staff}</div><div class="stat-sub">employees</div></div>
        <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="1.5"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></div></div>
      </div>`;

    // ── Chart data ─────────────────────────────────────────────────
    const cd = await api({ ajax_action:'get_chart_data' });
    if (!cd.success) return;

    // Recent purchases (also from list_purchases)
    const rp = await api({ ajax_action:'list_purchases' });
    const recent = (rp.purchases||[]).slice(0,5);
    const rpEl = document.getElementById('dash-recent-purchases');
    if (!recent.length) {
        rpEl.innerHTML = '<div style="color:var(--muted);font-size:13px;padding:20px 0;">No purchases yet.</div>';
    } else {
        rpEl.innerHTML = recent.map(p => `
          <div class="rp-row">
            <div>
              <div class="rp-name">${p.customer_name}</div>
              <div class="rp-ref">${p.ref} · ${p.model_code}</div>
            </div>
            <div class="rp-meta">
              ${statusBadge(p.status)}
              <div class="rp-price" style="margin-top:4px;">€${Number(p.purchase_price_eur).toLocaleString()}</div>
            </div>
          </div>`).join('');
    }

    // ── Chart 1: Monthly Revenue (line) ───────────────────────────
    destroyChart(_chartRevenue);
    const monthly = cd.monthly || [];
    const revKicker = document.getElementById('dash-revenue-kicker');
    if (revKicker && monthly.length) {
        const totalRev = monthly.reduce((a,m) => a + parseFloat(m.revenue), 0);
        revKicker.textContent = '€' + totalRev.toLocaleString() + ' over period';
    }
    const ctxRev = document.getElementById('chart-revenue');
    if (ctxRev) {
        _chartRevenue = new Chart(ctxRev, {
            type: 'line',
            data: {
                labels: monthly.length ? monthly.map(m => m.month_label) : ['No data'],
                datasets: [{
                    label: 'Revenue (€)',
                    data: monthly.length ? monthly.map(m => parseFloat(m.revenue)) : [0],
                    borderColor: '#c9a84c',
                    backgroundColor: 'rgba(201,168,76,0.08)',
                    borderWidth: 2,
                    pointBackgroundColor: '#c9a84c',
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    fill: true,
                    tension: 0.35,
                }, {
                    label: 'Orders',
                    data: monthly.length ? monthly.map(m => parseInt(m.orders)) : [0],
                    borderColor: 'rgba(52,152,219,0.7)',
                    backgroundColor: 'transparent',
                    borderWidth: 1.5,
                    borderDash: [4,3],
                    pointBackgroundColor: '#3498db',
                    pointRadius: 3,
                    fill: false,
                    tension: 0.35,
                    yAxisID: 'yOrders',
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode:'index', intersect:false },
                plugins: {
                    legend: { display:true, position:'top', align:'end',
                        labels: { boxWidth:10, boxHeight:2, padding:16, color:'#7a7870' }
                    },
                    tooltip: {
                        backgroundColor:'#111114',
                        borderColor:'#222228',
                        borderWidth:1,
                        titleColor:'#e8e6e0',
                        bodyColor:'#7a7870',
                        padding:10,
                        callbacks: {
                            label: ctx => ctx.datasetIndex===0
                                ? ' Revenue: €' + ctx.raw.toLocaleString()
                                : ' Orders: ' + ctx.raw
                        }
                    }
                },
                scales: {
                    x: { grid:{ color:'rgba(255,255,255,0.04)' }, ticks:{ color:'#7a7870' } },
                    y: {
                        grid:{ color:'rgba(255,255,255,0.04)' },
                        ticks:{ color:'#7a7870', callback: v => '€'+(v>=1000000?(v/1000000).toFixed(1)+'M':v>=1000?(v/1000).toFixed(0)+'k':v) }
                    },
                    yOrders: {
                        position:'right',
                        grid:{ drawOnChartArea:false },
                        ticks:{ color:'rgba(52,152,219,0.6)', stepSize:1 },
                        title:{ display:false }
                    }
                }
            }
        });
    }

    // ── Chart 2: Status Donut ─────────────────────────────────────
    destroyChart(_chartStatus);
    const byStatus = cd.byStatus || [];
    const statusKicker = document.getElementById('dash-status-kicker');
    const totalOrders = byStatus.reduce((a,b)=>a+parseInt(b.cnt),0);
    if (statusKicker) statusKicker.textContent = totalOrders + ' total';
    const ctxStatus = document.getElementById('chart-status');
    if (ctxStatus && byStatus.length) {
        _chartStatus = new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: byStatus.map(s => s.status.charAt(0).toUpperCase()+s.status.slice(1)),
                datasets: [{
                    data: byStatus.map(s => parseInt(s.cnt)),
                    backgroundColor: byStatus.map(s => CHART_STATUS_COLORS[s.status]||'#7a7870'),
                    borderColor: '#111114',
                    borderWidth: 2,
                    hoverOffset: 6,
                }]
            },
            options: {
                responsive:true, maintainAspectRatio:false,
                cutout: '68%',
                plugins: {
                    legend: { display:false },
                    tooltip: {
                        backgroundColor:'#111114', borderColor:'#222228', borderWidth:1,
                        titleColor:'#e8e6e0', bodyColor:'#7a7870', padding:10,
                        callbacks: { label: ctx => ` ${ctx.label}: ${ctx.raw} orders` }
                    }
                }
            }
        });
        // Custom legend
        const leg = document.getElementById('dash-status-legend');
        if (leg) {
            leg.innerHTML = byStatus.map(s => `
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                <div style="display:flex;align-items:center;gap:7px;">
                  <div style="width:8px;height:8px;background:${CHART_STATUS_COLORS[s.status]||'#7a7870'};flex-shrink:0;"></div>
                  <span style="font-size:11px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:capitalize;">${s.status}</span>
                </div>
                <span style="font-size:11px;font-family:'DM Mono',monospace;color:var(--text);">${s.cnt}</span>
              </div>`).join('');
        }
    } else if (ctxStatus) {
        ctxStatus.closest('.chart-panel').querySelector('#dash-status-legend').innerHTML =
            '<div style="color:var(--muted);font-size:12px;text-align:center;padding:20px 0;">No order data.</div>';
    }

    // ── Chart 3: Revenue by Model (horizontal bar) ────────────────
    destroyChart(_chartModels);
    const byModel = cd.byModel || [];
    const ctxModels = document.getElementById('chart-models');
    if (ctxModels && byModel.length) {
        const maxRev = Math.max(...byModel.map(m => parseFloat(m.revenue)));
        _chartModels = new Chart(ctxModels, {
            type: 'bar',
            data: {
                labels: byModel.map(m => m.model_code),
                datasets: [{
                    label: 'Revenue (€)',
                    data: byModel.map(m => parseFloat(m.revenue)),
                    backgroundColor: byModel.map((m,i) =>
                        parseFloat(m.revenue)===maxRev ? 'rgba(201,168,76,0.75)' : 'rgba(201,168,76,0.2)'
                    ),
                    borderColor: byModel.map((m,i) =>
                        parseFloat(m.revenue)===maxRev ? '#c9a84c' : 'rgba(201,168,76,0.35)'
                    ),
                    borderWidth: 1,
                    borderRadius: 1,
                }]
            },
            options: {
                responsive:true, maintainAspectRatio:false,
                indexAxis: 'x',
                plugins: {
                    legend:{ display:false },
                    tooltip:{
                        backgroundColor:'#111114', borderColor:'#222228', borderWidth:1,
                        titleColor:'#e8e6e0', bodyColor:'#7a7870', padding:10,
                        callbacks:{
                            label: ctx => ` €${ctx.raw.toLocaleString()} · ${byModel[ctx.dataIndex].orders} orders`
                        }
                    }
                },
                scales:{
                    x:{ grid:{ color:'rgba(255,255,255,0.04)' }, ticks:{ color:'#7a7870' } },
                    y:{ grid:{ color:'rgba(255,255,255,0.04)' },
                        ticks:{ color:'#7a7870', callback: v => v>=1000000?(v/1000000).toFixed(1)+'M':v>=1000?(v/1000).toFixed(0)+'k':v }
                    }
                }
            }
        });
    } else if (ctxModels) {
        ctxModels.parentElement.innerHTML = '<div style="color:var(--muted);font-size:13px;padding:30px 0;text-align:center;">No model revenue data.</div>';
    }

    // ── Funnel ────────────────────────────────────────────────────
    const funnel = cd.funnel || {};
    const funnelEl = document.getElementById('dash-funnel');
    const funnelMax = parseInt(funnel.enquiries)||1;
    const funnelSteps = [
        { label:'Enquiries', count:funnel.enquiries||0, color:'#3498db' },
        { label:'Confirmed', count:funnel.confirmed||0, color:'#9b59b6' },
        { label:'Production', count:funnel.production||0, color:'#e67e22' },
        { label:'Delivered', count:funnel.delivered||0, color:'#2ecc71' },
    ];
    if (funnelEl) {
        funnelEl.innerHTML = funnelSteps.map(f => {
            const pct = funnelMax > 0 ? Math.round((parseInt(f.count)||0)/funnelMax*100) : 0;
            return `
            <div class="funnel-bar-row">
              <div class="funnel-label">${f.label}</div>
              <div class="funnel-track">
                <div class="funnel-fill" style="width:${pct}%;background:${f.color};opacity:.75;"></div>
              </div>
              <div class="funnel-count">${f.count}</div>
              <div style="font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);width:36px;text-align:right;">${pct}%</div>
            </div>`;
        }).join('');
    }
}

// ══════════════════════════════════════════════════════════════════
//  IMAGE UPLOAD — MODEL IMAGES
// ══════════════════════════════════════════════════════════════════

function handleImageSelect(input, type) {
    const file = input.files[0];
    if (!file) return;
    const thumb    = document.getElementById(type + '-img-thumb');
    const placeholder = document.getElementById(type + '-img-placeholder');
    const uploadBtn   = document.getElementById(type + '-img-upload-btn');
    const status      = document.getElementById(type + '-img-status');

    // Show local preview immediately
    const reader = new FileReader();
    reader.onload = e => {
        thumb.src = e.target.result;
        thumb.style.display = 'block';
        placeholder.style.display = 'none';
    };
    reader.readAsDataURL(file);
    uploadBtn.style.display = 'inline';
    status.textContent = file.name + ' — ready to upload';
    status.style.color = 'var(--muted)';
}

async function uploadModelImage(type) {
    const fileInput = document.getElementById(type + '-img-file');
    const status    = document.getElementById(type + '-img-status');
    const uploadBtn = document.getElementById(type + '-img-upload-btn');
    const file = fileInput.files[0];
    if (!file) return;

    const modelName = document.getElementById('m-name').value || 'Car model';
    const altText   = modelName + (type === 'card' ? ' render' : ' background');
    const isLazy    = type === 'bg' ? '1' : '0';

    status.textContent = 'Uploading…';
    status.style.color = 'var(--gold)';

    const fd = new FormData();
    fd.append('ajax_action', 'upload_model_image');
    fd.append('image_file',  file);
    fd.append('alt_text',    altText);
    fd.append('is_lazy',     isLazy);

    try {
        const res  = await fetch(SELF, { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) {
            document.getElementById(type === 'card' ? 'm-card-image-id' : 'm-bg-image-id').value = data.image_id;
            status.textContent = '✓ Saved — image #' + data.image_id;
            status.style.color = 'var(--green)';
            uploadBtn.style.display = 'none';
        } else {
            status.textContent = '✗ ' + data.message;
            status.style.color = 'var(--red)';
        }
    } catch(e) {
        status.textContent = '✗ Upload failed.';
        status.style.color = 'var(--red)';
    }
}

function resetImageUploadUI(type) {
    document.getElementById(type + '-img-thumb').style.display    = 'none';
    document.getElementById(type + '-img-thumb').src              = '';
    document.getElementById(type + '-img-placeholder').style.display = '';
    document.getElementById(type + '-img-upload-btn').style.display  = 'none';
    document.getElementById(type + '-img-status').textContent     = '';
    document.getElementById(type + '-img-file').value             = '';
}

function setImagePreviewFromPath(type, filePath, imageId) {
    if (!filePath) return;
    const thumb       = document.getElementById(type + '-img-thumb');
    const placeholder = document.getElementById(type + '-img-placeholder');
    const status      = document.getElementById(type + '-img-status');
    thumb.src         = filePath;
    thumb.style.display = 'block';
    placeholder.style.display = 'none';
    status.textContent = 'Current image #' + imageId;
    status.style.color = 'var(--muted)';
    document.getElementById(type === 'card' ? 'm-card-image-id' : 'm-bg-image-id').value = imageId;
}

// ══════════════════════════════════════════════════════════════════
//  CAR MODELS
// ══════════════════════════════════════════════════════════════════
async function loadModels() {
    const r = await api({ ajax_action:'list_models' });
    const tbody = document.getElementById('models-tbody');
    if (!r.success || !r.models.length) {
        tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:40px;color:var(--muted)">No models found.</td></tr>';
        return;
    }
    tbody.innerHTML = r.models.map(m => `
      <tr>
        <td class="td-mono">${m.model_code}</td>
        <td><strong>${m.model_name}</strong></td>
        <td><span class="badge badge-muted">${m.category_label}</span></td>
        <td class="td-mono td-muted">${m.model_year}</td>
        <td class="td-mono">${m.power_hp ? m.power_hp+'hp' : '—'}</td>
        <td class="td-mono">${m.top_speed_kmh ? m.top_speed_kmh+' km/h' : '—'}</td>
        <td class="td-mono">€${Number(m.base_price_eur).toLocaleString()}</td>
        <td>
          ${m.is_featured ? '<span class="badge badge-gold" style="margin:1px">★</span>' : ''}
          ${m.is_new      ? '<span class="badge badge-blue" style="margin:1px">New</span>' : ''}
          ${m.is_sold_out ? '<span class="badge badge-red" style="margin:1px">Sold Out</span>' : ''}
          ${m.limited_units ? '<span class="badge badge-purple" style="margin:1px">Ltd '+m.limited_units+'</span>' : ''}
        </td>
        <td><div class="actions-cell">
          <button class="btn-icon" title="Edit" onclick="openModelModal(${m.id})">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
          <button class="btn-icon danger" title="Delete" onclick="deleteModel(${m.id},'${m.model_name.replace(/'/g,"\\'")}')">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
          </button>
        </div></td>
      </tr>`).join('');
}

function openModelModal(id=0) {
    ['m-id','m-code','m-name','m-subtitle','m-type-label','m-tagline','m-price','m-limited','m-hp','m-accel','m-topspeed','m-rpm','m-weight','m-card-image-id','m-bg-image-id'].forEach(i => document.getElementById(i).value = '');
    document.getElementById('m-year').value = 2026;
    document.getElementById('m-sort').value = 99;
    document.getElementById('m-cta').value = 'Buy';
    document.getElementById('m-category').selectedIndex = 0;
    document.getElementById('m-featured').checked = false;
    document.getElementById('m-new').checked      = false;
    document.getElementById('m-soldout').checked  = false;
    resetImageUploadUI('card');
    resetImageUploadUI('bg');

    document.getElementById('model-modal-title').textContent = id ? 'Edit Car Model' : 'Add Car Model';

    if (id) {
        api({ ajax_action:'get_model', id }).then(r => {
            if (!r.success) return;
            const m = r.model, s = r.specs;
            document.getElementById('m-id').value       = m.id;
            document.getElementById('m-code').value     = m.model_code;
            document.getElementById('m-name').value     = m.model_name;
            document.getElementById('m-subtitle').value = m.subtitle;
            document.getElementById('m-category').value = m.cat_slug;
            document.getElementById('m-year').value     = m.model_year;
            document.getElementById('m-type-label').value = m.model_type_label;
            document.getElementById('m-tagline').value  = m.tagline;
            document.getElementById('m-cta').value      = m.cta_label;
            document.getElementById('m-price').value    = m.base_price_eur;
            document.getElementById('m-featured').checked = !!+m.is_featured;
            document.getElementById('m-new').checked    = !!+m.is_new;
            document.getElementById('m-soldout').checked= !!+m.is_sold_out;
            document.getElementById('m-limited').value  = m.limited_units || '';
            document.getElementById('m-sort').value     = m.sort_order;
            // Populate image previews if set
            if (m.card_image_id && m.card_image_path) {
                setImagePreviewFromPath('card', m.card_image_path, m.card_image_id);
            }
            if (m.bg_image_id && m.bg_image_path) {
                setImagePreviewFromPath('bg', m.bg_image_path, m.bg_image_id);
            }
            if (s) {
                document.getElementById('m-hp').value      = s.power_hp;
                document.getElementById('m-accel').value   = s.accel_0_100_s;
                document.getElementById('m-topspeed').value= s.top_speed_kmh;
                document.getElementById('m-rpm').value     = s.max_rpm || '';
                document.getElementById('m-weight').value  = s.dry_weight_kg || '';
            }
        });
    }
    openModal('modal-model');
}

async function saveModel() {
    // Auto-upload any images that were selected but not yet uploaded
    for (const type of ['card', 'bg']) {
        const fileInput  = document.getElementById(type + '-img-file');
        const imageIdEl  = document.getElementById(type === 'card' ? 'm-card-image-id' : 'm-bg-image-id');
        const statusEl   = document.getElementById(type + '-img-status');
        if (fileInput.files.length > 0 && !imageIdEl.value) {
            statusEl.textContent = 'Uploading…';
            statusEl.style.color = 'var(--gold)';
            await uploadModelImage(type);
            // If the upload failed the image ID will still be empty
            if (!imageIdEl.value) {
                toast('Could not upload ' + type + ' image — please try again.', 'error');
                return;
            }
        }
    }

    const r = await api({
        ajax_action:      'save_model',
        id:               document.getElementById('m-id').value,
        model_code:       document.getElementById('m-code').value,
        model_name:       document.getElementById('m-name').value,
        subtitle:         document.getElementById('m-subtitle').value,
        category_slug:    document.getElementById('m-category').value,
        model_year:       document.getElementById('m-year').value,
        model_type_label: document.getElementById('m-type-label').value,
        tagline:          document.getElementById('m-tagline').value,
        cta_label:        document.getElementById('m-cta').value,
        base_price_eur:   document.getElementById('m-price').value,
        is_featured:      document.getElementById('m-featured').checked ? '1' : '',
        is_new:           document.getElementById('m-new').checked ? '1' : '',
        is_sold_out:      document.getElementById('m-soldout').checked ? '1' : '',
        limited_units:    document.getElementById('m-limited').value,
        sort_order:       document.getElementById('m-sort').value,
        card_image_id:    document.getElementById('m-card-image-id').value,
        bg_image_id:      document.getElementById('m-bg-image-id').value,
        power_hp:         document.getElementById('m-hp').value,
        accel_0_100_s:    document.getElementById('m-accel').value,
        top_speed_kmh:    document.getElementById('m-topspeed').value,
        max_rpm:          document.getElementById('m-rpm').value,
        dry_weight_kg:    document.getElementById('m-weight').value,
    });
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) { closeModal('modal-model'); loadModels(); }
}

function deleteModel(id, name) {
    confirmDelete(`Permanently delete "${name}"? This cannot be undone.`, async () => {
        const r = await api({ ajax_action:'delete_model', id });
        toast(r.message, r.success ? 'success' : 'error');
        if (r.success) loadModels();
    });
}

// ══════════════════════════════════════════════════════════════════
//  CUSTOMER AVATAR UPLOAD
// ══════════════════════════════════════════════════════════════════

function resetCustomerAvatarUI() {
    const thumb       = document.getElementById('c-avatar-thumb');
    const placeholder = document.getElementById('c-avatar-placeholder');
    const status      = document.getElementById('c-avatar-status');
    const uploadBtn   = document.getElementById('c-avatar-upload-btn');
    const fileInput   = document.getElementById('c-avatar-file');
    thumb.src = ''; thumb.style.display = 'none';
    placeholder.style.display = 'flex';
    status.textContent = ''; status.style.color = 'var(--muted)';
    uploadBtn.style.display = 'none';
    fileInput.value = '';
    document.getElementById('c-avatar-path').value = '';
}

function setCustomerAvatarPreview(filePath) {
    const thumb       = document.getElementById('c-avatar-thumb');
    const placeholder = document.getElementById('c-avatar-placeholder');
    const status      = document.getElementById('c-avatar-status');
    thumb.src = filePath; thumb.style.display = 'block';
    placeholder.style.display = 'none';
    status.textContent = 'Current photo on file';
    status.style.color = 'var(--muted)';
}

function handleCustomerAvatarSelect(input) {
    const file = input.files[0];
    if (!file) return;
    const thumb       = document.getElementById('c-avatar-thumb');
    const placeholder = document.getElementById('c-avatar-placeholder');
    const status      = document.getElementById('c-avatar-status');
    const uploadBtn   = document.getElementById('c-avatar-upload-btn');
    const reader = new FileReader();
    reader.onload = e => {
        thumb.src = e.target.result;
        thumb.style.display = 'block';
        placeholder.style.display = 'none';
    };
    reader.readAsDataURL(file);
    uploadBtn.style.display = 'inline';
    status.textContent = file.name + ' — ready to upload';
    status.style.color = 'var(--muted)';
}

async function uploadCustomerAvatar() {
    const fileInput = document.getElementById('c-avatar-file');
    const status    = document.getElementById('c-avatar-status');
    const uploadBtn = document.getElementById('c-avatar-upload-btn');
    const custId    = document.getElementById('c-id').value;
    const file      = fileInput.files[0];
    if (!file) return;

    status.textContent = 'Uploading…';
    status.style.color = 'var(--gold)';

    const fd = new FormData();
    fd.append('ajax_action', 'upload_customer_avatar');
    fd.append('avatar_file',  file);
    fd.append('customer_id',  custId);

    try {
        const res  = await fetch(SELF, { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) {
            status.textContent = '✓ Photo saved';
            status.style.color = 'var(--green)';
            uploadBtn.style.display = 'none';
            fileInput.value = '';
            document.getElementById('c-avatar-path').value = data.file_path;
            // Refresh table row if customer already exists
            if (custId) loadCustomers();
        } else {
            status.textContent = '✗ ' + data.message;
            status.style.color = 'var(--red)';
        }
    } catch(e) {
        status.textContent = '✗ Upload failed.';
        status.style.color = 'var(--red)';
    }
}

// ══════════════════════════════════════════════════════════════════
//  CUSTOMERS
// ══════════════════════════════════════════════════════════════════
async function loadCustomers() {
    const search = document.getElementById('customer-search')?.value || '';
    const r = await api({ ajax_action:'list_customers', search });
    const tbody = document.getElementById('customers-tbody');
    if (!r.success || !r.customers.length) {
        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:40px;color:var(--muted)">No customers found.</td></tr>';
        return;
    }
    tbody.innerHTML = r.customers.map(c => {
        const avatarCell = c.profile_picture
            ? `<img class="cust-avatar" src="${c.profile_picture}" alt="${c.first_name}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex'"><span class="cust-avatar-placeholder" style="display:none">${c.first_name.charAt(0)}${c.last_name.charAt(0)}</span>`
            : `<span class="cust-avatar-placeholder">${c.first_name.charAt(0)}${c.last_name.charAt(0)}</span>`;
        return `
      <tr>
        <td style="width:52px">${avatarCell}</td>
        <td><strong>${c.first_name} ${c.last_name}</strong></td>
        <td class="td-mono td-muted">${c.email}</td>
        <td class="td-mono td-muted">${c.phone||'—'}</td>
        <td>${[c.city,c.country].filter(Boolean).join(', ')||'—'}</td>
        <td><span class="badge ${c.purchase_count>0?'badge-gold':'badge-muted'}">${c.purchase_count} order${c.purchase_count!=1?'s':''}</span></td>
        <td class="td-mono td-muted">${c.created_at.slice(0,10)}</td>
        <td><div class="actions-cell">
          <button class="btn-icon" title="Edit" onclick="openCustomerModal(${c.id})">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
          <button class="btn-icon danger" title="Delete" onclick="deleteCustomer(${c.id},'${c.first_name} ${c.last_name}')">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
          </button>
        </div></td>
      </tr>`;
    }).join('');
}

function openCustomerModal(id=0) {
    ['c-id','c-firstname','c-lastname','c-email','c-phone','c-country','c-city','c-address','c-password'].forEach(i => document.getElementById(i).value = '');
    resetCustomerAvatarUI();
    document.getElementById('cust-modal-title').textContent = id ? 'Edit Customer' : 'Add Customer';
    if (id) {
        api({ ajax_action:'get_customer', id }).then(r => {
            if (!r.success) return;
            const c = r.customer;
            document.getElementById('c-id').value        = c.id;
            document.getElementById('c-firstname').value = c.first_name;
            document.getElementById('c-lastname').value  = c.last_name;
            document.getElementById('c-email').value     = c.email;
            document.getElementById('c-phone').value     = c.phone||'';
            document.getElementById('c-country').value   = c.country||'';
            document.getElementById('c-city').value      = c.city||'';
            document.getElementById('c-address').value   = c.address||'';
            // Load existing avatar
            if (c.profile_picture) {
                setCustomerAvatarPreview(c.profile_picture);
            }
        });
    }
    openModal('modal-customer');
}

async function saveCustomer() {
    // Build FormData manually so we can include the avatar file in the same request.
    const fileInput = document.getElementById('c-avatar-file');
    const fd = new FormData();
    fd.append('ajax_action', 'save_customer');
    fd.append('id',          document.getElementById('c-id').value);
    fd.append('first_name',  document.getElementById('c-firstname').value);
    fd.append('last_name',   document.getElementById('c-lastname').value);
    fd.append('email',       document.getElementById('c-email').value);
    fd.append('phone',       document.getElementById('c-phone').value);
    fd.append('country',     document.getElementById('c-country').value);
    fd.append('city',        document.getElementById('c-city').value);
    fd.append('address',     document.getElementById('c-address').value);
    fd.append('password',    document.getElementById('c-password').value);
    // Attach the avatar file if one was selected — PHP will handle it server-side.
    if (fileInput.files[0]) {
        fd.append('avatar_file', fileInput.files[0]);
    }
    // If avatar was pre-uploaded (file input cleared after upload), pass stored path
    const avatarPath = document.getElementById('c-avatar-path').value;
    if (avatarPath) {
        fd.append('profile_picture', avatarPath);
    }
    const res = await fetch(SELF, { method: 'POST', body: fd });
    const r   = await res.json();
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) {
        resetCustomerAvatarUI();
        closeModal('modal-customer');
        loadCustomers();
    }
}

function deleteCustomer(id, name) {
    confirmDelete(`Delete customer "${name}"? All their purchase records must be removed first.`, async () => {
        const r = await api({ ajax_action:'delete_customer', id });
        toast(r.message, r.success ? 'success' : 'error');
        if (r.success) loadCustomers();
    });
}

// ══════════════════════════════════════════════════════════════════
//  PURCHASES
// ══════════════════════════════════════════════════════════════════
async function loadPurchases() {
    const status = document.getElementById('status-filter')?.value || '';
    const r = await api({ ajax_action:'list_purchases', status_filter:status });
    const tbody = document.getElementById('purchases-tbody');
    if (!r.success || !r.purchases.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;color:var(--muted)">No purchases found.</td></tr>';
        return;
    }
    const statuses = ['pending','confirmed','production','delivered','cancelled'];
    tbody.innerHTML = r.purchases.map(p => `
      <tr>
        <td class="td-mono" style="color:var(--gold)">${p.ref}</td>
        <td>
          <div>${p.customer_name}</div>
          <div style="font-size:11px;color:var(--muted);font-family:'DM Mono',monospace">${p.email}</div>
        </td>
        <td>
          <div>${p.model_name}</div>
          <div style="font-size:11px;color:var(--muted);font-family:'DM Mono',monospace">${p.model_code}</div>
        </td>
        <td class="td-mono">€${Number(p.purchase_price_eur).toLocaleString()}</td>
        <td>
          <select class="filter-select" style="font-size:11px;padding:4px 8px;border-color:transparent"
            onchange="quickUpdateStatus(${p.id}, this.value, this)">
            ${statuses.map(s=>`<option value="${s}" ${s===p.status?'selected':''}>${s.charAt(0).toUpperCase()+s.slice(1)}</option>`).join('')}
          </select>
        </td>
        <td class="td-mono td-muted">${p.purchased_at.slice(0,10)}</td>
        <td><div class="actions-cell">
          <button class="btn-icon" title="Edit" onclick="openPurchaseModal(${p.id})">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
          <button class="btn-icon danger" title="Delete" onclick="deletePurchase(${p.id},'${p.ref}')">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
          </button>
        </div></td>
      </tr>`).join('');
}

async function quickUpdateStatus(id, status, el) {
    const r = await api({ ajax_action:'update_purchase_status', id, status });
    toast(r.message, r.success ? 'success' : 'error');
    if (!r.success) loadPurchases();
}

async function openPurchaseModal(id=0) {
    ['p-id','p-price','p-notes'].forEach(i => document.getElementById(i).value = '');
    document.getElementById('p-status').value = 'pending';
    document.getElementById('purch-modal-title').textContent = id ? 'Edit Purchase Order' : 'New Purchase Order';

    const r = await api({ ajax_action:'get_purchase', id:id||0 });
    if (r.success) {
        const custSel  = document.getElementById('p-customer');
        const modelSel = document.getElementById('p-model');
        custSel.innerHTML  = '<option value="">— Select Customer —</option>' +
            (r.customers||[]).map(c=>`<option value="${c.id}">${c.label}</option>`).join('');
        modelSel.innerHTML = '<option value="">— Select Model —</option>' +
            (r.models||[]).map(m=>`<option value="${m.id}">${m.model_name}</option>`).join('');

        if (id && r.purchase) {
            const p = r.purchase;
            document.getElementById('p-id').value       = p.id;
            document.getElementById('p-customer').value = p.customer_id;
            document.getElementById('p-model').value    = p.model_id;
            document.getElementById('p-price').value    = p.purchase_price_eur;
            document.getElementById('p-status').value   = p.status;
            document.getElementById('p-notes').value    = p.notes||'';
        }
    }
    openModal('modal-purchase');
}

async function savePurchase() {
    const r = await api({
        ajax_action:        'save_purchase',
        id:                 document.getElementById('p-id').value,
        customer_id:        document.getElementById('p-customer').value,
        model_id:           document.getElementById('p-model').value,
        purchase_price_eur: document.getElementById('p-price').value,
        status:             document.getElementById('p-status').value,
        notes:              document.getElementById('p-notes').value,
    });
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) { closeModal('modal-purchase'); loadPurchases(); }
}

function deletePurchase(id, ref) {
    confirmDelete(`Delete purchase order ${ref}? This action cannot be undone.`, async () => {
        const r = await api({ ajax_action:'delete_purchase', id });
        toast(r.message, r.success ? 'success' : 'error');
        if (r.success) loadPurchases();
    });
}

// ══════════════════════════════════════════════════════════════════
//  STAFF
// ══════════════════════════════════════════════════════════════════
async function loadStaff() {
    const r = await api({ ajax_action:'list_staff' });
    const tbody = document.getElementById('staff-tbody');
    if (!r.success || !r.staff.length) {
        tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:40px;color:var(--muted)">No staff records found.</td></tr>';
        return;
    }
    tbody.innerHTML = r.staff.map(s => {
        const avatarCell = s.profile_picture
            ? `<img class="cust-avatar" src="${s.profile_picture}" alt="${s.first_name}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex'"><span class="cust-avatar-placeholder" style="display:none">${s.first_name.charAt(0)}${s.last_name.charAt(0)}</span>`
            : `<span class="cust-avatar-placeholder">${s.first_name.charAt(0)}${s.last_name.charAt(0)}</span>`;
        return `
      <tr>
        <td style="width:52px">${avatarCell}</td>
        <td><strong>${s.first_name} ${s.last_name}</strong></td>
        <td class="td-mono td-muted">${s.email}</td>
        <td>${s.role||'—'}</td>
        <td><span class="badge ${DEPT_COLORS[s.department]||'badge-muted'}">${s.department}</span></td>
        <td class="td-mono td-muted">${s.hire_date||'—'}</td>
        <td class="td-mono">${s.salary_eur ? '€'+Number(s.salary_eur).toLocaleString() : '—'}</td>
        <td>
          <span class="badge ${s.is_active ? 'badge-green' : 'badge-red'}" style="cursor:pointer" onclick="toggleStaff(${s.id})">
            ${s.is_active ? 'Active' : 'Inactive'}
          </span>
        </td>
        <td><div class="actions-cell">
          <button class="btn-icon" title="Edit" onclick="openStaffModal(${s.id})">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
          <button class="btn-icon danger" title="Delete" onclick="deleteStaff(${s.id},'${s.first_name} ${s.last_name}')">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
          </button>
        </div></td>
      </tr>`;
    }).join('');
}

// ══════════════════════════════════════════════════════════════════
//  STAFF AVATAR UPLOAD
// ══════════════════════════════════════════════════════════════════

function resetStaffAvatarUI() {
    const thumb       = document.getElementById('s-avatar-thumb');
    const placeholder = document.getElementById('s-avatar-placeholder');
    const status      = document.getElementById('s-avatar-status');
    const uploadBtn   = document.getElementById('s-avatar-upload-btn');
    const fileInput   = document.getElementById('s-avatar-file');
    thumb.src = ''; thumb.style.display = 'none';
    placeholder.style.display = 'flex';
    status.textContent = ''; status.style.color = 'var(--muted)';
    uploadBtn.style.display = 'none';
    fileInput.value = '';
    document.getElementById('s-avatar-path').value = '';
}

function setStaffAvatarPreview(filePath) {
    const thumb       = document.getElementById('s-avatar-thumb');
    const placeholder = document.getElementById('s-avatar-placeholder');
    const status      = document.getElementById('s-avatar-status');
    thumb.src = filePath; thumb.style.display = 'block';
    placeholder.style.display = 'none';
    status.textContent = 'Current photo on file';
    status.style.color = 'var(--muted)';
}

function handleStaffAvatarSelect(input) {
    const file = input.files[0];
    if (!file) return;
    const thumb       = document.getElementById('s-avatar-thumb');
    const placeholder = document.getElementById('s-avatar-placeholder');
    const status      = document.getElementById('s-avatar-status');
    const uploadBtn   = document.getElementById('s-avatar-upload-btn');
    const reader = new FileReader();
    reader.onload = e => {
        thumb.src = e.target.result;
        thumb.style.display = 'block';
        placeholder.style.display = 'none';
    };
    reader.readAsDataURL(file);
    uploadBtn.style.display = 'inline';
    status.textContent = file.name + ' — ready to upload';
    status.style.color = 'var(--muted)';
}

async function uploadStaffAvatar() {
    const fileInput = document.getElementById('s-avatar-file');
    const status    = document.getElementById('s-avatar-status');
    const uploadBtn = document.getElementById('s-avatar-upload-btn');
    const staffId   = document.getElementById('s-id').value;
    const file      = fileInput.files[0];
    if (!file) return;

    status.textContent = 'Uploading…';
    status.style.color = 'var(--gold)';

    const fd = new FormData();
    fd.append('ajax_action', 'upload_staff_avatar');
    fd.append('avatar_file',  file);
    fd.append('staff_id',     staffId);

    try {
        const res  = await fetch(SELF, { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) {
            status.textContent = '✓ Photo saved';
            status.style.color = 'var(--green)';
            uploadBtn.style.display = 'none';
            fileInput.value = '';
            document.getElementById('s-avatar-path').value = data.file_path;
            if (staffId) loadStaff();
        } else {
            status.textContent = '✗ ' + data.message;
            status.style.color = 'var(--red)';
        }
    } catch(e) {
        status.textContent = '✗ Upload failed.';
        status.style.color = 'var(--red)';
    }
}

function openStaffModal(id=0) {
    ['s-id','s-firstname','s-lastname','s-email','s-phone','s-role','s-salary','s-password','s-hiredate'].forEach(i => document.getElementById(i).value = '');
    resetStaffAvatarUI();
    document.getElementById('s-dept').value = 'operations';
    document.getElementById('s-active').checked = true;
    document.getElementById('staff-modal-title').textContent = id ? 'Edit Staff Member' : 'Add Staff Member';

    if (id) {
        api({ ajax_action:'get_staff', id }).then(r => {
            if (!r.success) return;
            const s = r.staff;
            document.getElementById('s-id').value        = s.id;
            document.getElementById('s-firstname').value = s.first_name;
            document.getElementById('s-lastname').value  = s.last_name;
            document.getElementById('s-email').value     = s.email;
            document.getElementById('s-phone').value     = s.phone||'';
            document.getElementById('s-role').value      = s.role||'';
            document.getElementById('s-dept').value      = s.department;
            document.getElementById('s-hiredate').value  = s.hire_date||'';
            document.getElementById('s-salary').value    = s.salary_eur||'';
            document.getElementById('s-active').checked  = !!+s.is_active;
            // Load existing avatar
            if (s.profile_picture) {
                setStaffAvatarPreview(s.profile_picture);
            }
        });
    }
    openModal('modal-staff');
}

async function saveStaff() {
    const fileInput = document.getElementById('s-avatar-file');
    const fd = new FormData();
    fd.append('ajax_action', 'save_staff');
    fd.append('id',          document.getElementById('s-id').value);
    fd.append('first_name',  document.getElementById('s-firstname').value);
    fd.append('last_name',   document.getElementById('s-lastname').value);
    fd.append('email',       document.getElementById('s-email').value);
    fd.append('phone',       document.getElementById('s-phone').value);
    fd.append('role',        document.getElementById('s-role').value);
    fd.append('department',  document.getElementById('s-dept').value);
    fd.append('hire_date',   document.getElementById('s-hiredate').value);
    fd.append('salary_eur',  document.getElementById('s-salary').value);
    fd.append('is_active',   document.getElementById('s-active').checked ? '1' : '');
    fd.append('password',    document.getElementById('s-password').value);
    // Attach avatar file if one is selected
    if (fileInput.files[0]) {
        fd.append('avatar_file', fileInput.files[0]);
    }
    // If avatar was pre-uploaded (file input cleared after upload), pass stored path
    const avatarPath = document.getElementById('s-avatar-path').value;
    if (avatarPath) {
        fd.append('profile_picture', avatarPath);
    }
    const res = await fetch(SELF, { method: 'POST', body: fd });
    const r   = await res.json();
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) {
        resetStaffAvatarUI();
        closeModal('modal-staff');
        loadStaff();
    }
}

async function toggleStaff(id) {
    const r = await api({ ajax_action:'toggle_staff_status', id });
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) loadStaff();
}

function deleteStaff(id, name) {
    confirmDelete(`Remove staff member "${name}" from the system?`, async () => {
        const r = await api({ ajax_action:'delete_staff', id });
        toast(r.message, r.success ? 'success' : 'error');
        if (r.success) loadStaff();
    });
}

// ── INIT ──────────────────────────────────────────────────────────
<?php if ($isLoggedIn): ?>
document.addEventListener('DOMContentLoaded', () => {
    initApp();
    loadCustomers();
    loadPurchases();
    loadStaff();
});
<?php endif; ?>
</script>
</body>
</html>
<?php ob_end_flush(); ?>