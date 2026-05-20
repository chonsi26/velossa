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
            $jsonResponse(true, '', ['stats' => $stats]);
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
            $stmt = $pdo->prepare("SELECT m.*, c.slug AS cat_slug FROM car_models m JOIN car_categories c ON c.id=m.category_id WHERE m.id=?");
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

            $fields = [
                'model_code'       => strtoupper(trim($_POST['model_code'] ?? '')),
                'model_name'       => trim($_POST['model_name'] ?? ''),
                'subtitle'         => strtoupper(trim($_POST['subtitle'] ?? '')),
                'category_id'      => $catId,
                'model_year'       => (int)($_POST['model_year'] ?? 2026),
                'model_type_label' => trim($_POST['model_type_label'] ?? ''),
                'tagline'          => trim($_POST['tagline'] ?? ''),
                'cta_label'        => trim($_POST['cta_label'] ?? 'Enquire'),
                'base_price_eur'   => (float)str_replace(',', '', $_POST['base_price_eur'] ?? 0),
                'is_featured'      => isset($_POST['is_featured']) ? 1 : 0,
                'is_new'           => isset($_POST['is_new']) ? 1 : 0,
                'is_sold_out'      => isset($_POST['is_sold_out']) ? 1 : 0,
                'limited_units'    => $_POST['limited_units'] !== '' ? (int)$_POST['limited_units'] : null,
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
                       c.country, c.city, c.created_at,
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

            if ($id > 0) {
                $set = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($fields)));
                $stmt = $pdo->prepare("UPDATE customers SET $set WHERE id=:id");
                $fields['id'] = $id;
                $stmt->execute($fields);
            } else {
                if (!empty($_POST['password'])) {
                    $fields['password_hash'] = password_hash($_POST['password'], PASSWORD_BCRYPT);
                } else {
                    $fields['password_hash'] = '';
                }
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $pdo->prepare("INSERT INTO customers ($cols) VALUES ($vals)")->execute($fields);
            }
            $jsonResponse(true, $id > 0 ? 'Customer updated.' : 'Customer added.');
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
            $where  = $status ? "WHERE p.status = '" . addslashes($status) . "'" : '';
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
                       department, hire_date, salary_eur, is_active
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

            if ($id > 0) {
                $set = implode(', ', array_map(fn($k) => "`$k`=:$k", array_keys($fields)));
                $stmt = $pdo->prepare("UPDATE staff SET $set WHERE id=:id");
                $fields['id'] = $id;
                $stmt->execute($fields);
            } else {
                $fields['password_hash'] = !empty($_POST['password'])
                    ? password_hash($_POST['password'], PASSWORD_BCRYPT) : '';
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
                $pdo->prepare("INSERT INTO staff ($cols) VALUES ($vals)")->execute($fields);
            }
            $jsonResponse(true, $id > 0 ? 'Staff updated.' : 'Staff added.');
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
<style>
/* ─────────────────────────────────────────────────────────────────
   PLAIN WHITE DESIGN — No visual frills, just functionality
   ───────────────────────────────────────────────────────────────── */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: white;
    color: black;
    font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
    font-size: 14px;
    line-height: 1.4;
}

/* Login screen */
#login-screen {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
}

.login-card {
    width: 380px;
    background: white;
    border: 1px solid #ccc;
    padding: 40px;
}

.login-logo {
    font-size: 24px;
    font-weight: 600;
    text-align: center;
    margin-bottom: 4px;
}

.login-sub {
    text-align: center;
    font-size: 11px;
    color: #555;
    margin-bottom: 30px;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 12px;
    margin-bottom: 4px;
    color: #333;
}

input, select, textarea {
    width: 100%;
    padding: 8px 10px;
    border: 1px solid #aaa;
    background: white;
    color: black;
    font-family: inherit;
    font-size: 14px;
}

input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: #666;
}

button {
    cursor: pointer;
}

.btn-login {
    width: 100%;
    background: #f0f0f0;
    border: 1px solid #aaa;
    padding: 10px;
    font-size: 14px;
    font-weight: 500;
    margin-top: 8px;
}

.btn-login:hover {
    background: #e0e0e0;
}

.login-err {
    color: #c00;
    font-size: 12px;
    text-align: center;
    margin-top: 12px;
    min-height: 16px;
}

/* App layout */
#app {
    display: flex;
    min-height: 100vh;
}

/* Sidebar */
.sidebar {
    width: 220px;
    background: #f8f8f8;
    border-right: 1px solid #ddd;
    display: flex;
    flex-direction: column;
}

.sidebar-logo {
    padding: 20px;
    font-size: 20px;
    font-weight: 600;
    border-bottom: 1px solid #ddd;
}

.sidebar-logo span {
    display: block;
    font-size: 10px;
    font-weight: normal;
    color: #555;
    margin-top: 4px;
}

.nav-section {
    padding: 16px 0 8px;
}

.nav-label {
    padding: 0 20px 6px;
    font-size: 10px;
    color: #777;
    text-transform: uppercase;
}

.nav-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 20px;
    color: black;
    cursor: pointer;
    border-left: 2px solid transparent;
}

.nav-item:hover {
    background: #eee;
}

.nav-item.active {
    background: #e0e0e0;
    border-left-color: #000;
    font-weight: 500;
}

.nav-item svg {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}

.sidebar-footer {
    margin-top: auto;
    padding: 16px 20px;
    border-top: 1px solid #ddd;
}

.btn-logout {
    width: 100%;
    background: white;
    border: 1px solid #aaa;
    padding: 8px;
    font-size: 12px;
}

.btn-logout:hover {
    background: #eee;
}

/* Main content */
.main {
    flex: 1;
    background: white;
    overflow-y: auto;
    padding: 24px 28px;
}

.page {
    display: none;
}

.page.active {
    display: block;
}

/* Page header */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 24px;
}

.page-title {
    font-size: 24px;
    font-weight: 600;
}

.page-sub {
    font-size: 12px;
    color: #555;
    margin-top: 4px;
}

/* Stats cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    border: 1px solid #ccc;
    padding: 16px 20px;
}

.stat-label {
    font-size: 11px;
    color: #555;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.stat-val {
    font-size: 28px;
    font-weight: 500;
}

.stat-sub {
    font-size: 11px;
    color: #777;
    margin-top: 4px;
}

/* Buttons */
.btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    font-size: 12px;
    font-weight: 500;
    border: 1px solid #aaa;
    background: #f0f0f0;
    cursor: pointer;
}

.btn-primary {
    background: #000;
    border-color: #000;
    color: white;
}

.btn-primary:hover {
    background: #333;
}

.btn-secondary {
    background: #f0f0f0;
    border-color: #aaa;
    color: black;
}

.btn-secondary:hover {
    background: #e0e0e0;
}

.btn-danger {
    background: #fff0f0;
    border-color: #c00;
    color: #c00;
}

.btn-danger:hover {
    background: #fcc;
}

.btn-sm {
    padding: 3px 10px;
    font-size: 11px;
}

.btn-icon {
    background: white;
    border: 1px solid #aaa;
    padding: 4px 6px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.btn-icon:hover {
    background: #f0f0f0;
}

.btn-icon.danger:hover {
    background: #ffe0e0;
    border-color: #c00;
}

/* Toolbar */
.toolbar {
    display: flex;
    gap: 12px;
    margin-bottom: 16px;
}

.search-input {
    border: 1px solid #aaa;
    padding: 6px 12px;
    width: 240px;
}

.filter-select {
    border: 1px solid #aaa;
    padding: 6px 10px;
    background: white;
}

/* Table */
.tbl-wrap {
    border: 1px solid #ccc;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

thead tr {
    background: #f5f5f5;
    border-bottom: 1px solid #ccc;
}

th {
    padding: 10px 12px;
    text-align: left;
    font-size: 12px;
    font-weight: 600;
    color: #333;
}

td {
    padding: 10px 12px;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

tr:last-child td {
    border-bottom: none;
}

tbody tr:hover {
    background: #f9f9f9;
}

.td-mono {
    font-family: monospace;
    font-size: 12px;
}

.td-muted {
    color: #555;
}

/* Badges - simple plain style */
.badge {
    display: inline-block;
    padding: 2px 8px;
    font-size: 11px;
    border: 1px solid #aaa;
    background: #f5f5f5;
    color: black;
}
.badge-gold, .badge-blue, .badge-green, .badge-red, .badge-purple, .badge-orange, .badge-muted {
    background: #f0f0f0;
    border-color: #aaa;
    color: black;
}

/* Modals */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 500;
    display: none;
    align-items: center;
    justify-content: center;
}

.modal-overlay.open {
    display: flex;
}

.modal {
    background: white;
    border: 1px solid #aaa;
    width: 600px;
    max-width: 95vw;
    max-height: 90vh;
    overflow-y: auto;
}

.modal-lg {
    width: 760px;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid #ddd;
    background: white;
    position: sticky;
    top: 0;
}

.modal-title {
    font-size: 18px;
    font-weight: 600;
}

.modal-close {
    background: none;
    border: none;
    font-size: 22px;
    cursor: pointer;
    padding: 0 6px;
}

.modal-close:hover {
    color: #c00;
}

.modal-body {
    padding: 20px;
}

.modal-footer {
    padding: 16px 20px;
    border-top: 1px solid #ddd;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    background: white;
    position: sticky;
    bottom: 0;
}

/* Forms */
.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.form-grid.cols3 {
    grid-template-columns: 1fr 1fr 1fr;
}

.form-full {
    grid-column: 1 / -1;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.form-group label {
    font-size: 11px;
    color: #444;
    text-transform: uppercase;
}

.form-section-title {
    font-size: 11px;
    font-weight: 600;
    color: #333;
    padding: 12px 0 6px;
    border-top: 1px solid #ddd;
    margin-top: 8px;
    grid-column: 1/-1;
}

.checkbox-row {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 4px 0;
}

.checkbox-row input[type=checkbox] {
    width: 16px;
    height: 16px;
    margin: 0;
}

.checkbox-row label {
    font-size: 13px;
    text-transform: none;
    margin: 0;
}

/* Toast */
#toast {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: white;
    border: 1px solid #aaa;
    padding: 12px 20px;
    max-width: 320px;
    transform: translateY(20px);
    opacity: 0;
    transition: all 0.2s;
    pointer-events: none;
    z-index: 2000;
}

#toast.show {
    opacity: 1;
    transform: translateY(0);
}

#toast.success {
    border-left: 4px solid #0a0;
}
#toast.error {
    border-left: 4px solid #c00;
}

/* Actions cell */
.actions-cell {
    display: flex;
    gap: 6px;
}

/* Empty state */
.empty-state {
    text-align: center;
    padding: 50px;
    color: #777;
}

/* Status pill select */
.status-pill {
    padding: 2px 8px;
    font-size: 11px;
    border: 1px solid #aaa;
    background: #f5f5f5;
}

/* Chart bars simple */
#dash-status-chart > div {
    margin-bottom: 10px;
}
#dash-status-chart > div > div:first-child {
    display: flex;
    justify-content: space-between;
    margin-bottom: 4px;
}
#dash-status-chart > div > div:last-child {
    background: #ddd;
    height: 6px;
}
#dash-status-chart > div > div:last-child > div {
    background: #333;
    height: 6px;
}

/* Skeleton loader - simple placeholder */
.skeleton {
    background: #e0e0e0;
    height: 16px;
    border-radius: 0;
}
</style>
</head>
<body>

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
  <aside class="sidebar">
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
      </div>
      <div class="stats-grid" id="dash-stats">
        <div class="stat-card"><div class="stat-label">Car Models</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Customers</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Total Purchases</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Pipeline Revenue</div><div class="stat-val skeleton" style="width:120px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Pending Orders</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
        <div class="stat-card"><div class="stat-label">Active Staff</div><div class="stat-val skeleton" style="width:60px;height:36px"></div></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:8px;">
        <div style="background:white;border:1px solid #ccc;padding:20px;">
          <div style="font-size:11px;color:#555;text-transform:uppercase;margin-bottom:14px;">Recent Purchases</div>
          <div id="dash-recent-purchases"><div class="skeleton" style="height:14px;margin-bottom:10px"></div><div class="skeleton" style="height:14px;margin-bottom:10px;width:80%"></div><div class="skeleton" style="height:14px;width:60%"></div></div>
        </div>
        <div style="background:white;border:1px solid #ccc;padding:20px;">
          <div style="font-size:11px;color:#555;text-transform:uppercase;margin-bottom:14px;">Order Status Distribution</div>
          <div id="dash-status-chart"></div>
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
        <button class="btn btn-primary" onclick="openModelModal()">+ Add Model</button>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead>
            <tr><th>Code</th><th>Model Name</th><th>Category</th><th>Year</th><th>Power</th><th>Top Speed</th><th>Base Price</th><th>Flags</th><th>Actions</th></tr>
          </thead>
          <tbody id="models-tbody"><tr><td colspan="9" style="text-align:center;padding:40px;">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <!-- ── CUSTOMERS ── -->
    <div class="page" id="page-customers">
      <div class="page-header">
        <div><div class="page-title">Customers</div><div class="page-sub">Registered buyers & enquiry contacts</div></div>
        <button class="btn btn-primary" onclick="openCustomerModal()">+ Add Customer</button>
      </div>
      <div class="toolbar">
        <input class="search-input" type="text" id="customer-search" placeholder="Search name or email…" oninput="loadCustomers()">
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Location</th><th>Orders</th><th>Registered</th><th>Actions</th></tr></thead>
          <tbody id="customers-tbody"><tr><td colspan="7" style="text-align:center;padding:40px;">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <!-- ── PURCHASES ── -->
    <div class="page" id="page-purchases">
      <div class="page-header">
        <div><div class="page-title">Purchases</div><div class="page-sub">Order management & status tracking</div></div>
        <button class="btn btn-primary" onclick="openPurchaseModal()">+ New Order</button>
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
          <thead><tr><th>Reference</th><th>Customer</th><th>Model</th><th>Price</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
          <tbody id="purchases-tbody"><tr><td colspan="7" style="text-align:center;padding:40px;">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <!-- ── STAFF ── -->
    <div class="page" id="page-staff">
      <div class="page-header">
        <div><div class="page-title">Staff</div><div class="page-sub">Internal team registry — Velossa S.p.A.</div></div>
        <button class="btn btn-primary" onclick="openStaffModal()">+ Add Staff</button>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Department</th><th>Hired</th><th>Salary (€)</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody id="staff-tbody"><tr><td colspan="8" style="text-align:center;padding:40px;">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

  </main>
</div>

<!-- ══ MODALS ════════════════════════════════════════════════════ -->

<!-- Car Model Modal -->
<div class="modal-overlay" id="modal-model">
  <div class="modal modal-lg">
    <div class="modal-header"><div class="modal-title" id="model-modal-title">Add Car Model</div><button class="modal-close" onclick="closeModal('modal-model')">×</button></div>
    <div class="modal-body">
      <input type="hidden" id="m-id">
      <div class="form-grid">
        <div class="form-group"><label>Model Code *</label><input type="text" id="m-code" placeholder="SR-900"></div>
        <div class="form-group"><label>Model Name *</label><input type="text" id="m-name" placeholder="SR-900 TEMPESTA"></div>
        <div class="form-group"><label>Subtitle</label><input type="text" id="m-subtitle" placeholder="TEMPESTA"></div>
        <div class="form-group"><label>Category</label><select id="m-category"><?php foreach($categories as $c): ?><option value="<?= h($c['slug']) ?>"><?= h($c['label']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Model Year</label><input type="number" id="m-year" value="2026"></div>
        <div class="form-group"><label>Type Label</label><input type="text" id="m-type-label" placeholder="Super Sport · V12 Hybrid"></div>
        <div class="form-group form-full"><label>Tagline</label><input type="text" id="m-tagline" placeholder="The most powerful road-legal Velossa ever built."></div>
        <div class="form-group"><label>Base Price (EUR) *</label><input type="number" id="m-price" placeholder="380000"></div>
        <div class="form-group"><label>CTA Label</label><select id="m-cta"><option value="Enquire">Enquire</option><option value="Configure">Configure</option></select></div>
        <div class="form-group"><label>Limited Units (blank = unlimited)</label><input type="number" id="m-limited" placeholder="33"></div>
        <div class="form-group"><label>Sort Order</label><input type="number" id="m-sort" value="99"></div>
        <div style="grid-column:1/-1;display:flex;gap:20px;flex-wrap:wrap;padding:8px 0;">
          <label class="checkbox-row"><input type="checkbox" id="m-featured"> <span>Featured</span></label>
          <label class="checkbox-row"><input type="checkbox" id="m-new"> <span>New Model</span></label>
          <label class="checkbox-row"><input type="checkbox" id="m-soldout"> <span>Sold Out</span></label>
        </div>
        <div class="form-section-title">Performance Specs</div>
        <div class="form-group"><label>Power (HP)</label><input type="number" id="m-hp" placeholder="900"></div>
        <div class="form-group"><label>0–100 km/h (s)</label><input type="number" id="m-accel" placeholder="2.6" step="0.1"></div>
        <div class="form-group"><label>Top Speed (km/h)</label><input type="number" id="m-topspeed" placeholder="348"></div>
        <div class="form-group"><label>Max RPM (optional)</label><input type="number" id="m-rpm" placeholder="9200"></div>
        <div class="form-group"><label>Dry Weight (kg, optional)</label><input type="number" id="m-weight" placeholder="1280"></div>
      </div>
    </div>
    <div class="modal-footer"><button class="btn btn-secondary" onclick="closeModal('modal-model')">Cancel</button><button class="btn btn-primary" onclick="saveModel()">Save Model</button></div>
  </div>
</div>

<!-- Customer Modal -->
<div class="modal-overlay" id="modal-customer">
  <div class="modal">
    <div class="modal-header"><div class="modal-title" id="cust-modal-title">Add Customer</div><button class="modal-close" onclick="closeModal('modal-customer')">×</button></div>
    <div class="modal-body">
      <input type="hidden" id="c-id">
      <div class="form-grid">
        <div class="form-group"><label>First Name *</label><input type="text" id="c-firstname" placeholder="Luca"></div>
        <div class="form-group"><label>Last Name *</label><input type="text" id="c-lastname" placeholder="Ferretti"></div>
        <div class="form-group"><label>Email *</label><input type="email" id="c-email" placeholder="luca@example.com"></div>
        <div class="form-group"><label>Phone</label><input type="text" id="c-phone" placeholder="+39 02 1234 5678"></div>
        <div class="form-group"><label>Country</label><input type="text" id="c-country" placeholder="Italy"></div>
        <div class="form-group"><label>City</label><input type="text" id="c-city" placeholder="Milan"></div>
        <div class="form-group form-full"><label>Address</label><input type="text" id="c-address" placeholder="Via della Repubblica 12"></div>
        <div class="form-group form-full" id="c-pass-group"><label>Password (leave blank to keep existing)</label><input type="password" id="c-password" placeholder="Min. 8 characters"></div>
      </div>
    </div>
    <div class="modal-footer"><button class="btn btn-secondary" onclick="closeModal('modal-customer')">Cancel</button><button class="btn btn-primary" onclick="saveCustomer()">Save Customer</button></div>
  </div>
</div>

<!-- Purchase Modal -->
<div class="modal-overlay" id="modal-purchase">
  <div class="modal">
    <div class="modal-header"><div class="modal-title" id="purch-modal-title">New Purchase Order</div><button class="modal-close" onclick="closeModal('modal-purchase')">×</button></div>
    <div class="modal-body">
      <input type="hidden" id="p-id">
      <div class="form-grid">
        <div class="form-group form-full"><label>Customer *</label><select id="p-customer"><option value="">— Select Customer —</option></select></div>
        <div class="form-group form-full"><label>Car Model *</label><select id="p-model"><option value="">— Select Model —</option></select></div>
        <div class="form-group"><label>Purchase Price (EUR) *</label><input type="number" id="p-price" placeholder="380000"></div>
        <div class="form-group"><label>Status</label><select id="p-status"><option value="pending">Pending</option><option value="confirmed">Confirmed</option><option value="production">In Production</option><option value="delivered">Delivered</option><option value="cancelled">Cancelled</option></select></div>
        <div class="form-group form-full"><label>Notes / Configuration Summary</label><textarea id="p-notes" placeholder="Rosso Inferno · Carbon Pack · 21&quot; Carbon Wheels…"></textarea></div>
      </div>
    </div>
    <div class="modal-footer"><button class="btn btn-secondary" onclick="closeModal('modal-purchase')">Cancel</button><button class="btn btn-primary" onclick="savePurchase()">Save Order</button></div>
  </div>
</div>

<!-- Staff Modal -->
<div class="modal-overlay" id="modal-staff">
  <div class="modal modal-lg">
    <div class="modal-header"><div class="modal-title" id="staff-modal-title">Add Staff Member</div><button class="modal-close" onclick="closeModal('modal-staff')">×</button></div>
    <div class="modal-body">
      <input type="hidden" id="s-id">
      <div class="form-grid">
        <div class="form-group"><label>First Name *</label><input type="text" id="s-firstname" placeholder="Marco"></div>
        <div class="form-group"><label>Last Name *</label><input type="text" id="s-lastname" placeholder="Velossa"></div>
        <div class="form-group"><label>Email *</label><input type="email" id="s-email" placeholder="marco@velossa.com"></div>
        <div class="form-group"><label>Phone</label><input type="text" id="s-phone" placeholder="+39 059 1234 567"></div>
        <div class="form-group"><label>Job Title / Role</label><input type="text" id="s-role" placeholder="Atelier Engineer"></div>
        <div class="form-group"><label>Department</label><select id="s-dept"><option value="engineering">Engineering</option><option value="design">Design</option><option value="sales">Sales</option><option value="racing">Racing</option><option value="marketing">Marketing</option><option value="operations">Operations</option><option value="executive">Executive</option></select></div>
        <div class="form-group"><label>Hire Date</label><input type="date" id="s-hiredate"></div>
        <div class="form-group"><label>Annual Salary (EUR)</label><input type="number" id="s-salary" placeholder="65000"></div>
        <div class="form-group form-full" id="s-pass-group"><label>Password (leave blank to keep existing)</label><input type="password" id="s-password" placeholder="Min. 8 characters"></div>
        <div style="grid-column:1/-1"><label class="checkbox-row"><input type="checkbox" id="s-active" checked> <span>Active Employee</span></label></div>
      </div>
    </div>
    <div class="modal-footer"><button class="btn btn-secondary" onclick="closeModal('modal-staff')">Cancel</button><button class="btn btn-primary" onclick="saveStaff()">Save Staff</button></div>
  </div>
</div>

<!-- Confirm Modal -->
<div class="modal-overlay" id="modal-confirm">
  <div class="modal" style="width:400px">
    <div class="modal-header"><div class="modal-title">Confirm Delete</div><button class="modal-close" onclick="closeModal('modal-confirm')">×</button></div>
    <div class="modal-body"><p id="confirm-msg" style="font-size:14px;"></p></div>
    <div class="modal-footer"><button class="btn btn-secondary" onclick="closeModal('modal-confirm')">Cancel</button><button class="btn btn-danger" id="confirm-ok-btn">Delete</button></div>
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
    return `<span class="badge">${s}</span>`;
}

const DEPT_COLORS = {
    engineering:'badge-blue', design:'badge-purple', sales:'badge-gold',
    racing:'badge-red', marketing:'badge-orange', operations:'badge-muted', executive:'badge-gold'
};

// ══════════════════════════════════════════════════════════════════
//  DASHBOARD
// ══════════════════════════════════════════════════════════════════
async function loadDashboard() {
    const r = await api({ ajax_action:'get_stats' });
    if (!r.success) return;
    const s = r.stats;
    const grid = document.getElementById('dash-stats');
    grid.innerHTML = `
      <div class="stat-card"><div class="stat-label">Car Models</div><div class="stat-val">${s.models}</div><div class="stat-sub">in collection</div></div>
      <div class="stat-card"><div class="stat-label">Customers</div><div class="stat-val">${s.customers}</div><div class="stat-sub">registered</div></div>
      <div class="stat-card"><div class="stat-label">Total Purchases</div><div class="stat-val">${s.purchases}</div><div class="stat-sub">all time</div></div>
      <div class="stat-card"><div class="stat-label">Pipeline Revenue</div><div class="stat-val">€${Number(s.revenue).toLocaleString()}</div><div class="stat-sub">excl. cancelled</div></div>
      <div class="stat-card"><div class="stat-label">Pending Orders</div><div class="stat-val">${s.pending}</div><div class="stat-sub">awaiting action</div></div>
      <div class="stat-card"><div class="stat-label">Active Staff</div><div class="stat-val">${s.staff}</div><div class="stat-sub">employees</div></div>`;

    // Recent purchases
    const rp = await api({ ajax_action:'list_purchases' });
    const recent = (rp.purchases||[]).slice(0,5);
    const rpEl = document.getElementById('dash-recent-purchases');
    if (!recent.length) { rpEl.innerHTML = '<div style="color:#777;">No purchases yet.</div>'; return; }
    rpEl.innerHTML = recent.map(p => `
      <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid #eee;">
        <div><div style="font-size:13px;">${p.customer_name} · ${p.model_code}</div><div style="font-size:11px;color:#777;">${p.ref}</div></div>
        <div style="text-align:right">${statusBadge(p.status)}<div style="font-size:11px;color:#777;margin-top:4px">€${Number(p.purchase_price_eur).toLocaleString()}</div></div>
      </div>`).join('');

    // Status chart
    const counts = {};
    (rp.purchases||[]).forEach(p => counts[p.status] = (counts[p.status]||0)+1);
    const total  = Object.values(counts).reduce((a,b)=>a+b,0)||1;
    const chartEl = document.getElementById('dash-status-chart');
    chartEl.innerHTML = Object.entries(counts).map(([status, cnt]) => `
      <div><div><span style="font-size:12px;text-transform:capitalize">${status}</span><span style="font-size:12px;font-family:monospace;color:#777;"> ${cnt}</span></div>
      <div style="background:#ddd;height:6px;"><div style="background:#333;height:6px;width:${Math.round(cnt/total*100)}%;"></div></div></div>`).join('') || '<div style="color:#777;">No data yet.</div>';
}

// ══════════════════════════════════════════════════════════════════
//  CAR MODELS
// ══════════════════════════════════════════════════════════════════
async function loadModels() {
    const r = await api({ ajax_action:'list_models' });
    const tbody = document.getElementById('models-tbody');
    if (!r.success || !r.models.length) {
        tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:40px;">No models found.</td></tr>';
        return;
    }
    tbody.innerHTML = r.models.map(m => `
      <tr>
        <td style="font-family:monospace;">${m.model_code}</td>
        <td><strong>${m.model_name}</strong></td>
        <td><span class="badge">${m.category_label}</span></td>
        <td style="color:#555;">${m.model_year}</td>
        <td>${m.power_hp ? m.power_hp+'hp' : '—'}</td>
        <td>${m.top_speed_kmh ? m.top_speed_kmh+' km/h' : '—'}</td>
        <td>€${Number(m.base_price_eur).toLocaleString()}</td>
        <td>${m.is_featured ? '<span class="badge">★ Featured</span>' : ''} ${m.is_new ? '<span class="badge">New</span>' : ''} ${m.is_sold_out ? '<span class="badge">Sold Out</span>' : ''} ${m.limited_units ? '<span class="badge">Ltd '+m.limited_units+'</span>' : ''}</td>
        <td><div class="actions-cell"><button class="btn-icon" onclick="openModelModal(${m.id})">✏️</button><button class="btn-icon danger" onclick="deleteModel(${m.id},'${m.model_name.replace(/'/g,"\\'")}')">🗑️</button></div></td>
      </tr>`).join('');
}

function openModelModal(id=0) {
    ['m-id','m-code','m-name','m-subtitle','m-type-label','m-tagline','m-price','m-limited','m-hp','m-accel','m-topspeed','m-rpm','m-weight'].forEach(i => document.getElementById(i).value = '');
    document.getElementById('m-year').value = 2026;
    document.getElementById('m-sort').value = 99;
    document.getElementById('m-cta').value = 'Enquire';
    document.getElementById('m-category').selectedIndex = 0;
    document.getElementById('m-featured').checked = false;
    document.getElementById('m-new').checked = false;
    document.getElementById('m-soldout').checked = false;
    document.getElementById('model-modal-title').textContent = id ? 'Edit Car Model' : 'Add Car Model';
    if (id) {
        api({ ajax_action:'get_model', id }).then(r => {
            if (!r.success) return;
            const m = r.model, s = r.specs;
            document.getElementById('m-id').value = m.id;
            document.getElementById('m-code').value = m.model_code;
            document.getElementById('m-name').value = m.model_name;
            document.getElementById('m-subtitle').value = m.subtitle;
            document.getElementById('m-category').value = m.cat_slug;
            document.getElementById('m-year').value = m.model_year;
            document.getElementById('m-type-label').value = m.model_type_label;
            document.getElementById('m-tagline').value = m.tagline;
            document.getElementById('m-cta').value = m.cta_label;
            document.getElementById('m-price').value = m.base_price_eur;
            document.getElementById('m-featured').checked = !!+m.is_featured;
            document.getElementById('m-new').checked = !!+m.is_new;
            document.getElementById('m-soldout').checked = !!+m.is_sold_out;
            document.getElementById('m-limited').value = m.limited_units || '';
            document.getElementById('m-sort').value = m.sort_order;
            if (s) {
                document.getElementById('m-hp').value = s.power_hp;
                document.getElementById('m-accel').value = s.accel_0_100_s;
                document.getElementById('m-topspeed').value = s.top_speed_kmh;
                document.getElementById('m-rpm').value = s.max_rpm || '';
                document.getElementById('m-weight').value = s.dry_weight_kg || '';
            }
        });
    }
    openModal('modal-model');
}

async function saveModel() {
    const r = await api({
        ajax_action: 'save_model', id: document.getElementById('m-id').value,
        model_code: document.getElementById('m-code').value, model_name: document.getElementById('m-name').value,
        subtitle: document.getElementById('m-subtitle').value, category_slug: document.getElementById('m-category').value,
        model_year: document.getElementById('m-year').value, model_type_label: document.getElementById('m-type-label').value,
        tagline: document.getElementById('m-tagline').value, cta_label: document.getElementById('m-cta').value,
        base_price_eur: document.getElementById('m-price').value,
        is_featured: document.getElementById('m-featured').checked ? '1' : '',
        is_new: document.getElementById('m-new').checked ? '1' : '',
        is_sold_out: document.getElementById('m-soldout').checked ? '1' : '',
        limited_units: document.getElementById('m-limited').value,
        sort_order: document.getElementById('m-sort').value,
        power_hp: document.getElementById('m-hp').value,
        accel_0_100_s: document.getElementById('m-accel').value,
        top_speed_kmh: document.getElementById('m-topspeed').value,
        max_rpm: document.getElementById('m-rpm').value,
        dry_weight_kg: document.getElementById('m-weight').value,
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
//  CUSTOMERS
// ══════════════════════════════════════════════════════════════════
async function loadCustomers() {
    const search = document.getElementById('customer-search')?.value || '';
    const r = await api({ ajax_action:'list_customers', search });
    const tbody = document.getElementById('customers-tbody');
    if (!r.success || !r.customers.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;">No customers found.</td></tr>';
        return;
    }
    tbody.innerHTML = r.customers.map(c => `
      <tr>
        <td><strong>${c.first_name} ${c.last_name}</strong></td>
        <td style="color:#555;">${c.email}</td>
        <td style="color:#555;">${c.phone||'—'}</td>
        <td>${[c.city,c.country].filter(Boolean).join(', ')||'—'}</td>
        <td><span class="badge">${c.purchase_count} order${c.purchase_count!=1?'s':''}</span></td>
        <td style="color:#555;">${c.created_at.slice(0,10)}</td>
        <td><div class="actions-cell"><button class="btn-icon" onclick="openCustomerModal(${c.id})">✏️</button><button class="btn-icon danger" onclick="deleteCustomer(${c.id},'${c.first_name} ${c.last_name}')">🗑️</button></div></td>
      </tr>`).join('');
}

function openCustomerModal(id=0) {
    ['c-id','c-firstname','c-lastname','c-email','c-phone','c-country','c-city','c-address','c-password'].forEach(i => document.getElementById(i).value = '');
    document.getElementById('cust-modal-title').textContent = id ? 'Edit Customer' : 'Add Customer';
    if (id) {
        api({ ajax_action:'get_customer', id }).then(r => {
            if (!r.success) return;
            const c = r.customer;
            document.getElementById('c-id').value = c.id;
            document.getElementById('c-firstname').value = c.first_name;
            document.getElementById('c-lastname').value = c.last_name;
            document.getElementById('c-email').value = c.email;
            document.getElementById('c-phone').value = c.phone||'';
            document.getElementById('c-country').value = c.country||'';
            document.getElementById('c-city').value = c.city||'';
            document.getElementById('c-address').value = c.address||'';
        });
    }
    openModal('modal-customer');
}

async function saveCustomer() {
    const r = await api({
        ajax_action: 'save_customer', id: document.getElementById('c-id').value,
        first_name: document.getElementById('c-firstname').value, last_name: document.getElementById('c-lastname').value,
        email: document.getElementById('c-email').value, phone: document.getElementById('c-phone').value,
        country: document.getElementById('c-country').value, city: document.getElementById('c-city').value,
        address: document.getElementById('c-address').value, password: document.getElementById('c-password').value,
    });
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) { closeModal('modal-customer'); loadCustomers(); }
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
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;">No purchases found.</td></tr>';
        return;
    }
    const statuses = ['pending','confirmed','production','delivered','cancelled'];
    tbody.innerHTML = r.purchases.map(p => `
      <tr>
        <td style="font-family:monospace;">${p.ref}</td>
        <td><div>${p.customer_name}</div><div style="font-size:11px;color:#777;">${p.email}</div></td>
        <td><div>${p.model_name}</div><div style="font-size:11px;color:#777;">${p.model_code}</div></td>
        <td>€${Number(p.purchase_price_eur).toLocaleString()}</td>
        <td><select class="filter-select" style="padding:2px 6px;font-size:11px;" onchange="quickUpdateStatus(${p.id}, this.value, this)">${statuses.map(s=>`<option value="${s}" ${s===p.status?'selected':''}>${s}</option>`).join('')}</select></td>
        <td style="color:#555;">${p.purchased_at.slice(0,10)}</td>
        <td><div class="actions-cell"><button class="btn-icon" onclick="openPurchaseModal(${p.id})">✏️</button><button class="btn-icon danger" onclick="deletePurchase(${p.id},'${p.ref}')">🗑️</button></div></td>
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
        const custSel = document.getElementById('p-customer');
        const modelSel = document.getElementById('p-model');
        custSel.innerHTML = '<option value="">— Select Customer —</option>' + (r.customers||[]).map(c=>`<option value="${c.id}">${c.label}</option>`).join('');
        modelSel.innerHTML = '<option value="">— Select Model —</option>' + (r.models||[]).map(m=>`<option value="${m.id}">${m.model_name}</option>`).join('');
        if (id && r.purchase) {
            const p = r.purchase;
            document.getElementById('p-id').value = p.id;
            document.getElementById('p-customer').value = p.customer_id;
            document.getElementById('p-model').value = p.model_id;
            document.getElementById('p-price').value = p.purchase_price_eur;
            document.getElementById('p-status').value = p.status;
            document.getElementById('p-notes').value = p.notes||'';
        }
    }
    openModal('modal-purchase');
}

async function savePurchase() {
    const r = await api({
        ajax_action: 'save_purchase', id: document.getElementById('p-id').value,
        customer_id: document.getElementById('p-customer').value, model_id: document.getElementById('p-model').value,
        purchase_price_eur: document.getElementById('p-price').value, status: document.getElementById('p-status').value,
        notes: document.getElementById('p-notes').value,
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
        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:40px;">No staff records found.</td></tr>';
        return;
    }
    tbody.innerHTML = r.staff.map(s => `
      <tr>
        <td><strong>${s.first_name} ${s.last_name}</strong></td>
        <td style="color:#555;">${s.email}</td>
        <td>${s.role||'—'}</td>
        <td><span class="badge">${s.department}</span></td>
        <td style="color:#555;">${s.hire_date||'—'}</td>
        <td>${s.salary_eur ? '€'+Number(s.salary_eur).toLocaleString() : '—'}</td>
        <td><span class="badge" style="cursor:pointer" onclick="toggleStaff(${s.id})">${s.is_active ? 'Active' : 'Inactive'}</span></td>
        <td><div class="actions-cell"><button class="btn-icon" onclick="openStaffModal(${s.id})">✏️</button><button class="btn-icon danger" onclick="deleteStaff(${s.id},'${s.first_name} ${s.last_name}')">🗑️</button></div></td>
      </tr>`).join('');
}

function openStaffModal(id=0) {
    ['s-id','s-firstname','s-lastname','s-email','s-phone','s-role','s-salary','s-password','s-hiredate'].forEach(i => document.getElementById(i).value = '');
    document.getElementById('s-dept').value = 'operations';
    document.getElementById('s-active').checked = true;
    document.getElementById('staff-modal-title').textContent = id ? 'Edit Staff Member' : 'Add Staff Member';
    if (id) {
        api({ ajax_action:'get_staff', id }).then(r => {
            if (!r.success) return;
            const s = r.staff;
            document.getElementById('s-id').value = s.id;
            document.getElementById('s-firstname').value = s.first_name;
            document.getElementById('s-lastname').value = s.last_name;
            document.getElementById('s-email').value = s.email;
            document.getElementById('s-phone').value = s.phone||'';
            document.getElementById('s-role').value = s.role||'';
            document.getElementById('s-dept').value = s.department;
            document.getElementById('s-hiredate').value = s.hire_date||'';
            document.getElementById('s-salary').value = s.salary_eur||'';
            document.getElementById('s-active').checked = !!+s.is_active;
        });
    }
    openModal('modal-staff');
}

async function saveStaff() {
    const r = await api({
        ajax_action: 'save_staff', id: document.getElementById('s-id').value,
        first_name: document.getElementById('s-firstname').value, last_name: document.getElementById('s-lastname').value,
        email: document.getElementById('s-email').value, phone: document.getElementById('s-phone').value,
        role: document.getElementById('s-role').value, department: document.getElementById('s-dept').value,
        hire_date: document.getElementById('s-hiredate').value, salary_eur: document.getElementById('s-salary').value,
        is_active: document.getElementById('s-active').checked ? '1' : '', password: document.getElementById('s-password').value,
    });
    toast(r.message, r.success ? 'success' : 'error');
    if (r.success) { closeModal('modal-staff'); loadStaff(); }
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