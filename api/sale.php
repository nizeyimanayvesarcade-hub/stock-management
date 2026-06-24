<?php
require_once 'config.php';
if (!isAdmin()) redirect('dashboard.php');

if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}

$pageTitle = 'Sales Dashboard';
$activeMenu = 'sale';

$error = '';

// Handle new sale (same logic as before)
if ($_POST && isset($_POST['add_sale'])) {
    $station_id = $_POST['station_id'];
    $parchment_type_id = $_POST['parchment_type_id'];
    $quantity = floatval($_POST['quantity_kg']);
    $unit_price = floatval($_POST['unit_selling_price']);
    $buyer = trim($_POST['buyer_name']);
    $date = $_POST['date'];
    $notes = $_POST['notes'] ?? '';

    $cost = $pdo->prepare("SELECT cost_per_kg FROM parchment_types WHERE id = ?");
    $cost->execute([$parchment_type_id]);
    $cost_per_kg = $cost->fetchColumn() ?: 0;

    $total_selling = $quantity * $unit_price;
    $total_cost = $quantity * $cost_per_kg;
    $profit = $total_selling - $total_cost;

    $stock = $pdo->prepare("SELECT COALESCE(SUM(quantity_kg),0) FROM stock_transactions WHERE station_id=? AND parchment_type_id=?");
    $stock->execute([$station_id, $parchment_type_id]);
    $available = $stock->fetchColumn();

    if ($available < $quantity) {
        $error = "Not enough stock! Available: " . number_format($available, 2) . " kg";
    } else {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO sales (date, buyer_name, parchment_type_id, quantity_kg, unit_selling_price, total_selling_value, cost_per_kg, total_cost, profit_loss, user_id, station_id, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$date, $buyer, $parchment_type_id, $quantity, $unit_price, $total_selling, $cost_per_kg, $total_cost, $profit, $_SESSION['user_id'], $station_id, $notes]);
            $saleId = $pdo->lastInsertId();

            $stmt2 = $pdo->prepare("INSERT INTO stock_transactions (station_id, parchment_type_id, quantity_kg, transaction_type, reference_id, unit_price, total_value, date, user_id, notes) VALUES (?,?,?,'sale',?,?,?,?,?,?)");
            $stmt2->execute([$station_id, $parchment_type_id, -$quantity, $saleId, $unit_price, -$total_selling, $date, $_SESSION['user_id'], $notes]);
            $pdo->commit();
            redirect('sale.php');
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error: " . $e->getMessage();
        }
    }
}

// ----- Filters -----
$filterStation = $_GET['station_id'] ?? '';
$filterGrade   = $_GET['parchment_type_id'] ?? '';
$filterFrom    = $_GET['date_from'] ?? date('Y-m-01');  // first day of current month
$filterTo      = $_GET['date_to']   ?? date('Y-m-d');

// Build WHERE for stats and list
$where = "WHERE s.date BETWEEN :from AND :to";
$params = ['from' => $filterFrom, 'to' => $filterTo];

if ($filterStation !== '') {
    $where .= " AND s.station_id = :station";
    $params['station'] = $filterStation;
}
if ($filterGrade !== '') {
    $where .= " AND s.parchment_type_id = :grade";
    $params['grade'] = $filterGrade;
}

// ----- Stat cards -----
$statsStmt = $pdo->prepare("
    SELECT COUNT(*) AS total_sales,
           COALESCE(SUM(total_selling_value),0) AS total_revenue,
           COALESCE(SUM(profit_loss),0) AS total_profit,
           COALESCE(SUM(quantity_kg),0) AS total_quantity,
           CASE WHEN COUNT(*) > 0 THEN COALESCE(SUM(profit_loss)/COUNT(*),0) ELSE 0 END AS avg_profit
    FROM sales s
    $where
");
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

// ----- Sales list -----
$listStmt = $pdo->prepare("
    SELECT s.*, st.name as station_name, pt.name as grade
    FROM sales s
    JOIN stations st ON s.station_id = st.id
    JOIN parchment_types pt ON s.parchment_type_id = pt.id
    $where
    ORDER BY s.date DESC, s.id DESC
");
$listStmt->execute($params);
$sales = $listStmt->fetchAll();

// For filters we need stations and grades
$stations = $pdo->query("SELECT id, name FROM stations")->fetchAll();
$grades = $pdo->query("SELECT id, name FROM parchment_types")->fetchAll();

include 'header.php';
?>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Stat Cards -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">💰</div>
        <div class="stat-value"><?= number_format($stats['total_revenue'], 0) ?> RWF</div>
        <div class="stat-label">Total Revenue</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">📈</div>
        <div class="stat-value <?= $stats['total_profit'] >= 0 ? '' : 'text-danger' ?>">
            <?= number_format($stats['total_profit'], 0) ?> RWF
        </div>
        <div class="stat-label">Total Profit</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">⚖️</div>
        <div class="stat-value"><?= number_format($stats['total_quantity'], 2) ?> kg</div>
        <div class="stat-label">Total Quantity Sold</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">📊</div>
        <div class="stat-value"><?= number_format($stats['avg_profit'], 0) ?> RWF</div>
        <div class="stat-label">Avg. Profit / Sale</div>
    </div>
</div>
<input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
<!-- Filters -->
<form method="GET" class="filters-bar">
    <div class="form-group">
        <label class="form-label">From</label>
        <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($filterFrom) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">To</label>
        <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($filterTo) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Station</label>
        <select name="station_id" class="form-control">
            <option value="">All Stations</option>
            <?php foreach ($stations as $st): ?>
                <option value="<?= $st['id'] ?>" <?= $filterStation == $st['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($st['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label">Parchment Grade</label>
        <select name="parchment_type_id" class="form-control">
            <option value="">All Grades</option>
            <?php foreach ($grades as $g): ?>
                <option value="<?= $g['id'] ?>" <?= $filterGrade == $g['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($g['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" style="align-self:flex-end">
        <button type="submit" class="btn btn-secondary">Apply Filters</button>
        <a href="sale.php" class="btn btn-secondary" style="margin-left:5px">Reset</a>
    </div>
</form>

<!-- Sales Table -->
<div class="card">
    <div class="card-header">
        <h5 class="card-title">📋 Sales Transactions</h5>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#saleModal">+ Record New Sale</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Buyer</th>
                    <th>Station</th>
                    <th>Grade</th>
                    <th>Qty (kg)</th>
                    <th>Unit Sell (RWF)</th>
                    <th>Total (RWF)</th>
                    <th>Cost/kg</th>
                    <th>Total Cost</th>
                    <th>Profit/Loss</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sales)): ?>
                <tr>
                    <td colspan="10" class="text-center" style="color:var(--muted);padding:30px">
                        No sales found for this period.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($sales as $s): ?>
                <tr>
                    <td><?= $s['date'] ?></td>
                    <td><?= htmlspecialchars($s['buyer_name']) ?></td>
                    <td><?= htmlspecialchars($s['station_name']) ?></td>
                    <td><?= htmlspecialchars($s['grade']) ?></td>
                    <td><?= number_format($s['quantity_kg'], 2) ?></td>
                    <td><?= number_format($s['unit_selling_price'], 2) ?></td>
                    <td><?= number_format($s['total_selling_value'], 2) ?></td>
                    <td><?= number_format($s['cost_per_kg'], 2) ?></td>
                    <td><?= number_format($s['total_cost'], 2) ?></td>
                    <td>
                        <span class="badge <?= $s['profit_loss'] >= 0 ? 'badge-green' : 'badge-red' ?>">
                            <?= number_format($s['profit_loss'], 2) ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sale Modal (unchanged from original but with form-control classes) -->
<div class="modal fade" id="saleModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Record Sale</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="form-group mb-3">
            <label class="form-label">Station</label>
            <select name="station_id" class="form-control" required>
                <option value="">Select Station</option>
                <?php foreach ($stations as $st): ?>
                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Parchment Type</label>
            <select name="parchment_type_id" class="form-control" required>
                <option value="">Select Grade</option>
                <?php foreach ($grades as $g): ?>
                    <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Buyer Name</label>
            <input type="text" name="buyer_name" class="form-control" placeholder="Buyer Name" required>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Quantity (Kg)</label>
            <input type="number" step="0.01" name="quantity_kg" class="form-control" placeholder="0.00" required>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Unit Selling Price (RWF)</label>
            <input type="number" step="0.01" name="unit_selling_price" class="form-control" placeholder="0.00" required>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" placeholder="Optional notes"></textarea>
        </div>
      </div>
      <div class="modal-footer">
          <button type="submit" name="add_sale" class="btn btn-primary">Save Sale</button>
      </div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>