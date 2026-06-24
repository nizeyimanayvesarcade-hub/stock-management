<?php
require_once 'config.php';
if (!isAdmin()) redirect('dashboard.php');

$pageTitle = 'Stock Adjustments';
$activeMenu = 'adjustments';
$msg = '';

// Add adjustment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stationId = $_POST['station_id'];
    $gradeId = $_POST['parchment_type_id'];
    $qty = floatval($_POST['quantity_kg']);
    $type = $_POST['adjustment_type'];
    $reason = trim($_POST['reason'] ?? '');
    $date = $_POST['date'];
    $userId = $_SESSION['user_id'];

    if ($qty > 0) {
        $pdo->beginTransaction();
        try {
            // Insert adjustment record
            $stmt = $pdo->prepare("INSERT INTO stock_adjustments (station_id, parchment_type_id, quantity_kg, adjustment_type, reason, date, user_id) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$stationId, $gradeId, $qty, $type, $reason, $date, $userId]);
            $adjId = $pdo->lastInsertId();

            // Create stock transaction (sign depends on type)
            $sign = ($type === 'in') ? $qty : -$qty;
            $stmt2 = $pdo->prepare("INSERT INTO stock_transactions (station_id, parchment_type_id, quantity_kg, transaction_type, reference_id, date, user_id, notes) VALUES (?,?,?,?,?,?,?,?)");
            $stmt2->execute([$stationId, $gradeId, $sign, 'adjustment_' . $type, $adjId, $date, $userId, $reason]);

            // Log activity
            logActivity('ADD_ADJUSTMENT', 'stock_adjustments', $adjId, "Station $stationId, Type $type, Qty $qty");

            $pdo->commit();
            $msg = 'success:Adjustment recorded.';
        } catch (Exception $e) {
            $pdo->rollBack();
            $msg = 'danger:Error: ' . $e->getMessage();
        }
    } else {
        $msg = 'danger:Quantity must be positive.';
    }
}

// Fetch adjustments (last 50 for display)
$adjustments = $pdo->query("
    SELECT a.*, s.name as station_name, pt.name as grade_name, u.full_name as user_name
    FROM stock_adjustments a
    JOIN stations s ON a.station_id = s.id
    JOIN parchment_types pt ON a.parchment_type_id = pt.id
    JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 50
")->fetchAll();

$stations = $pdo->query("SELECT id, name FROM stations ORDER BY name")->fetchAll();
$grades = $pdo->query("SELECT id, name FROM parchment_types ORDER BY name")->fetchAll();

include 'header.php';
?>

<?php if ($msg):
    [$msgType, $msgText] = explode(':', $msg, 2);
?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msgText) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h5 class="card-title">Stock Adjustments</h5>
    </div>
    <form method="POST" class="filters-bar">
        <div class="form-group">
            <label class="form-label">Station</label>
            <select name="station_id" class="form-control" required>
                <option value="">-- Select --</option>
                <?php foreach ($stations as $st): ?>
                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Grade</label>
            <select name="parchment_type_id" class="form-control" required>
                <option value="">-- Select --</option>
                <?php foreach ($grades as $g): ?>
                    <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Type</label>
            <select name="adjustment_type" class="form-control" required>
                <option value="in">Stock In (+)</option>
                <option value="out">Stock Out (-)</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Quantity (kg)</label>
            <input type="number" step="0.01" name="quantity_kg" class="form-control" required>
        </div>
        <div class="form-group">
            <label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group full">
            <label class="form-label">Reason</label>
            <input type="text" name="reason" class="form-control" placeholder="e.g., moisture loss, recount">
        </div>
        <div class="form-group" style="align-self:flex-end">
            <button type="submit" class="btn btn-primary">Record Adjustment</button>
        </div>
    </form>
</div>

<div class="card" style="margin-top:20px">
    <div class="card-header"><h5 class="card-title">Recent Adjustments</h5></div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Date</th><th>Station</th><th>Grade</th><th>Qty</th><th>Type</th><th>Reason</th><th>Recorded By</th></tr>
            </thead>
            <tbody>
                <?php foreach ($adjustments as $a): ?>
                <tr>
                    <td><?= $a['date'] ?></td>
                    <td><?= htmlspecialchars($a['station_name']) ?></td>
                    <td><?= htmlspecialchars($a['grade_name']) ?></td>
                    <td><?= number_format($a['quantity_kg'], 2) ?></td>
                    <td><span class="badge <?= $a['adjustment_type'] == 'in' ? 'badge-green' : 'badge-red' ?>"><?= $a['adjustment_type'] ?></span></td>
                    <td><?= htmlspecialchars($a['reason'] ?? '') ?></td>
                    <td><?= htmlspecialchars($a['user_name']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($adjustments)): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:30px">No adjustments recorded.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>