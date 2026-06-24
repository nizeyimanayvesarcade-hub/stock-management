<?php
require_once 'config.php';
if (!isLoggedIn()) redirect('index.php');
include 'header.php';

$role = $_SESSION['role'];
$userId = $_SESSION['user_id'];
$userStationId = $_SESSION['station_id'];

if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}

// ADMIN: Create transfer
if ($role === 'admin' && $_POST && isset($_POST['create'])) {
    $from = $_POST['from_station_id'];
    $to = $_POST['to_station_id'];
    $grade = $_POST['parchment_type_id'];
    $qty = floatval($_POST['quantity_kg']);
    $plate = trim($_POST['plate_number']);
    $driver = trim($_POST['driver_name']);
    $phone = trim($_POST['driver_phone']);
    $date = $_POST['transfer_date'];
    $stmt = $pdo->prepare("INSERT INTO transfers (from_station_id, to_station_id, parchment_type_id, quantity_kg, plate_number, driver_name, driver_phone, transfer_date, status, created_by) VALUES (?,?,?,?,?,?,?,?,'pending',?)");
    $stmt->execute([$from, $to, $grade, $qty, $plate, $driver, $phone, $date, $userId]);
    redirect('transfer.php');
}

// USER: Confirm dispatch (station user)
if ($role === 'user' && isset($_GET['confirm'])) {
    $transferId = $_GET['confirm'];
    $transfer = $pdo->prepare("SELECT * FROM transfers WHERE id = ? AND from_station_id = ? AND status = 'pending'");
    $transfer->execute([$transferId, $userStationId]);
    $t = $transfer->fetch();
    if ($t) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE transfers SET status = 'in_transit', confirmed_by = ? WHERE id = ?")->execute([$userId, $transferId]);
            // Stock out from source
            $pdo->prepare("INSERT INTO stock_transactions (station_id, parchment_type_id, quantity_kg, transaction_type, reference_id, date, user_id, notes) VALUES (?,?,?,'transfer_out',?,?,?,?)")->execute([$t['from_station_id'], $t['parchment_type_id'], -$t['quantity_kg'], $transferId, $t['transfer_date'], $userId, "Transfer out #$transferId"]);
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
        }
    }
    redirect('transfer.php');
}

// ADMIN: Receive at destination
if ($role === 'admin' && isset($_GET['receive'])) {
    $transferId = $_GET['receive'];
    $transfer = $pdo->prepare("SELECT * FROM transfers WHERE id = ? AND status = 'in_transit'");
    $transfer->execute([$transferId]);
    $t = $transfer->fetch();
    if ($t) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE transfers SET status = 'completed' WHERE id = ?")->execute([$transferId]);
            // Stock in to destination
            $pdo->prepare("INSERT INTO stock_transactions (station_id, parchment_type_id, quantity_kg, transaction_type, reference_id, date, user_id, notes) VALUES (?,?,?,'transfer_in',?,?,?,?)")->execute([$t['to_station_id'], $t['parchment_type_id'], $t['quantity_kg'], $transferId, $t['transfer_date'], $userId, "Transfer in #$transferId"]);
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
        }
    }
    redirect('transfer.php');
}

// List transfers
$query = "SELECT t.*, fs.name as from_name, ts.name as to_name, pt.name as grade,
          creator.full_name as created_by_name, conf.full_name as confirmed_by_name
          FROM transfers t
          JOIN stations fs ON t.from_station_id = fs.id
          JOIN stations ts ON t.to_station_id = ts.id
          JOIN parchment_types pt ON t.parchment_type_id = pt.id
          LEFT JOIN users creator ON t.created_by = creator.id
          LEFT JOIN users conf ON t.confirmed_by = conf.id";
if ($role === 'user') {
    $query .= " WHERE t.from_station_id = ? OR t.to_station_id = ?";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$userStationId, $userStationId]);
} else {
    $stmt = $pdo->query($query);
}
$transfers = $stmt->fetchAll();

$stations = $pdo->query("SELECT id, name, type FROM stations")->fetchAll();
$grades = $pdo->query("SELECT id, name FROM parchment_types")->fetchAll();
?>
<h2>Transfers</h2>
<?php if ($role === 'admin'): ?>
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#transferModal">New Transfer</button>
<?php endif; ?>
<table class="table table-bordered">
<tr>
    <th>From</th>
    <th>To</th>
    <th>Grade</th>
    <th>Qty Kg</th>
    <th>Plate</th>
    <th>Driver</th>
    <th>Date</th>
    <th>Status</th>
    <th>Action</th>
</tr>
<?php foreach ($transfers as $t): ?>
<tr>
  <td><?= htmlspecialchars($t['from_name']) ?></td>
  <td><?= htmlspecialchars($t['to_name']) ?></td>
  <td><?= htmlspecialchars($t['grade']) ?></td>
  <td><?= number_format($t['quantity_kg'], 2) ?></td>
  <td><?= htmlspecialchars($t['plate_number']) ?></td>
  <td><?= htmlspecialchars($t['driver_name']) ?></td>
  <td><?= $t['transfer_date'] ?></td>
  <td>
    <span class="badge bg-<?= $t['status']=='completed'?'success':($t['status']=='in_transit'?'warning':'secondary') ?>">
      <?= $t['status'] ?>
    </span>
  </td>
  <td>
    <?php if ($role === 'user' && $t['status'] == 'pending' && $t['from_station_id'] == $userStationId): ?>
      <a href="?confirm=<?= $t['id'] ?>" class="btn btn-sm btn-success">Confirm Dispatch</a>
    <?php endif; ?>
    <?php if ($role === 'admin' && $t['status'] == 'in_transit'): ?>
      <a href="?receive=<?= $t['id'] ?>" class="btn btn-sm btn-primary">Receive at Destination</a>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?>
</table>

<!-- Admin Transfer Modal -->
<div class="modal fade" id="transferModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Create Transfer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3"><select name="from_station_id" class="form-select" required>
            <option value="">From Station</option>
            <?php foreach ($stations as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?> (<?= $s['type'] ?>)</option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><select name="to_station_id" class="form-select" required>
            <option value="">To Station</option>
            <?php foreach ($stations as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?> (<?= $s['type'] ?>)</option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><select name="parchment_type_id" class="form-select" required>
            <option value="">Parchment Type</option>
            <?php foreach ($grades as $g): ?>
                <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><input type="number" step="0.01" name="quantity_kg" class="form-control" placeholder="Quantity (Kg)" required></div>
        <div class="mb-3"><input type="text" name="plate_number" class="form-control" placeholder="Plate Number" required></div>
        <div class="mb-3"><input type="text" name="driver_name" class="form-control" placeholder="Driver Name" required></div>
        <div class="mb-3"><input type="text" name="driver_phone" class="form-control" placeholder="Driver Phone"></div>
        <div class="mb-3"><input type="date" name="transfer_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
      </div>
      <div class="modal-footer"><button type="submit" name="create" class="btn btn-primary">Create Transfer</button></div>
    </form>
  </div>
  <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
</div>
<?php include 'footer.php'; ?>