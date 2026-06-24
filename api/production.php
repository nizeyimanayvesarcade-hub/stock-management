<?php
require_once 'config.php';
if (!isLoggedIn()) redirect('index.php');
include 'header.php';

if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}

$userId = $_SESSION['user_id'];
$stationId = $_SESSION['station_id'];
$role = $_SESSION['role'];

// ADD
if ($_POST && isset($_POST['add'])) {
    $parchmentTypeId = $_POST['parchment_type_id'];
    $quantity = floatval($_POST['quantity_kg']);
    $date = $_POST['date'];
    $notes = $_POST['notes'] ?? '';
    $cherriesId = $_POST['cherries_received_id'] ?? null;
    if (empty($cherriesId)) $cherriesId = null;
    $stationToUse = ($role === 'user') ? $stationId : $_POST['station_id'];

    $pdo->beginTransaction();
    try {
        // Insert production
        $stmt = $pdo->prepare("INSERT INTO production (station_id, user_id, parchment_type_id, quantity_kg, date, cherries_received_id, notes) VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$stationToUse, $userId, $parchmentTypeId, $quantity, $date, $cherriesId, $notes]);
        $prodId = $pdo->lastInsertId();
        // Add stock transaction (positive)
        $stmt2 = $pdo->prepare("INSERT INTO stock_transactions (station_id, parchment_type_id, quantity_kg, transaction_type, reference_id, date, user_id, notes) VALUES (?,?,?,'production',?,?,?,?)");
        $stmt2->execute([$stationToUse, $parchmentTypeId, $quantity, $prodId, $date, $userId, $notes]);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Error: " . $e->getMessage();
    }
    redirect('production.php');
}

// UPDATE (owner/admin)
if ($_POST && isset($_POST['update'])) {
    $id = $_POST['id'];
    $record = $pdo->prepare("SELECT * FROM production WHERE id = ?");
    $record->execute([$id]);
    $prod = $record->fetch();
    if ($prod && ($role === 'admin' || $prod['user_id'] == $userId)) {
        $newQty = floatval($_POST['quantity_kg']);
        $date = $_POST['date'];
        $notes = $_POST['notes'] ?? '';
        $parchmentTypeId = $_POST['parchment_type_id'];
        $stationToUse = ($role === 'user') ? $stationId : $_POST['station_id'];

        $pdo->beginTransaction();
        try {
            // Update production record
            $upd = $pdo->prepare("UPDATE production SET station_id=?, parchment_type_id=?, quantity_kg=?, date=?, notes=? WHERE id=?");
            $upd->execute([$stationToUse, $parchmentTypeId, $newQty, $date, $notes, $id]);
            // Update corresponding stock transaction
            $updStock = $pdo->prepare("UPDATE stock_transactions SET quantity_kg=?, date=?, notes=? WHERE transaction_type='production' AND reference_id=?");
            $updStock->execute([$newQty, $date, $notes, $id]);
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
        }
    }
    redirect('production.php');
}

// DELETE (admin only)
if (isset($_GET['delete']) && isAdmin()) {
    $id = $_GET['delete'];
    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM production WHERE id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM stock_transactions WHERE transaction_type='production' AND reference_id=?")->execute([$id]);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
    }
    redirect('production.php');
}

// List
$where = "";
$params = [];
if ($role === 'user') {
    $where = "WHERE p.station_id = ?";
    $params[] = $stationId;
}
$query = "SELECT p.*, s.name as station_name, pt.name as grade_name 
          FROM production p 
          JOIN stations s ON p.station_id = s.id 
          JOIN parchment_types pt ON p.parchment_type_id = pt.id 
          $where ORDER BY p.date DESC, p.id DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$productions = $stmt->fetchAll();

$stations = $pdo->query("SELECT id, name FROM stations")->fetchAll();
$grades = $pdo->query("SELECT id, name FROM parchment_types")->fetchAll();
// Cherries received for linking
$cherriesOptions = $pdo->query("SELECT c.id, c.date, pt.name as grade FROM cherries_received c JOIN parchment_types pt ON c.parchment_type_id=pt.id ORDER BY c.date DESC")->fetchAll();
?>
<h2>Parchment Production</h2>
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#addProd">Record Production</button>
<table class="table table-bordered">
<tr><th>Date</th><th>Station</th><th>Grade</th><th>Quantity Kg</th><th>Linked Cherries</th><th>Notes</th><th>Action</th></tr>
<?php foreach ($productions as $p): ?>
<tr>
    <td><?= $p['date'] ?></td><td><?= $p['station_name'] ?></td><td><?= $p['grade_name'] ?></td>
    <td><?= number_format($p['quantity_kg'], 2) ?></td><td><?= $p['cherries_received_id'] ?? '-' ?></td>
    <td><?= htmlspecialchars($p['notes']) ?></td>
    <td>
        <?php if ($role === 'admin' || $p['user_id'] == $userId): ?>
        <button class="btn btn-sm btn-warning editProd" data-id="<?= $p['id'] ?>" data-station="<?= $p['station_id'] ?>" data-grade="<?= $p['parchment_type_id'] ?>" data-qty="<?= $p['quantity_kg'] ?>" data-date="<?= $p['date'] ?>" data-notes="<?= htmlspecialchars($p['notes']) ?>" data-cherries="<?= $p['cherries_received_id'] ?>">Edit</button>
        <?php endif; ?>
        <?php if ($role === 'admin'): ?>
        <a href="?delete=<?= $p['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete?')">Delete</a>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</table>
<input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
<!-- Add Modal -->
<div class="modal fade" id="addProd" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Record Production</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <?php if($role === 'admin'): ?>
        <div class="mb-3"><select name="station_id" class="form-select" required>
            <option value="">Select Station</option>
            <?php foreach($stations as $st): ?>
                <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <?php endif; ?>
        <div class="mb-3"><select name="parchment_type_id" class="form-select" required>
            <option value="">Parchment Type</option>
            <?php foreach($grades as $g): ?>
                <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><input type="number" step="0.01" name="quantity_kg" class="form-control" placeholder="Quantity (Kg)" required></div>
        <div class="mb-3"><input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="mb-3"><select name="cherries_received_id" class="form-select">
            <option value="">-- Link to Cherries (optional) --</option>
            <?php foreach($cherriesOptions as $ch): ?>
                <option value="<?= $ch['id'] ?>">ID <?= $ch['id'] ?> - <?= $ch['date'] ?> (<?= $ch['grade'] ?>)</option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><textarea name="notes" class="form-control" placeholder="Notes"></textarea></div>
      </div>
      <div class="modal-footer"><button type="submit" name="add" class="btn btn-primary">Save</button></div>
    </form>
  </div>
</div>

<!-- Edit Modal (similar to cherries edit) -->
<div class="modal fade" id="editProdModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content" id="editProdForm">
      <div class="modal-header"><h5 class="modal-title">Edit Production</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" name="id" id="editIdProd">
        <?php if($role === 'admin'): ?>
        <div class="mb-3"><select name="station_id" id="editStationProd" class="form-select" required>
            <?php foreach($stations as $st): ?>
                <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <?php endif; ?>
        <div class="mb-3"><select name="parchment_type_id" id="editGradeProd" class="form-select" required>
            <?php foreach($grades as $g): ?>
                <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><input type="number" step="0.01" name="quantity_kg" id="editQtyProd" class="form-control" required></div>
        <div class="mb-3"><input type="date" name="date" id="editDateProd" class="form-control" required></div>
        <div class="mb-3"><select name="cherries_received_id" id="editCherriesProd" class="form-select">
            <option value="">None</option>
            <?php foreach($cherriesOptions as $ch): ?>
                <option value="<?= $ch['id'] ?>">ID <?= $ch['id'] ?> - <?= $ch['date'] ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="mb-3"><textarea name="notes" id="editNotesProd" class="form-control"></textarea></div>
      </div>
      <div class="modal-footer"><button type="submit" name="update" class="btn btn-warning">Update</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.editProd').forEach(btn => {
    btn.addEventListener('click', function(){
        document.getElementById('editIdProd').value = this.dataset.id;
        document.getElementById('editStationProd').value = this.dataset.station || '';
        document.getElementById('editGradeProd').value = this.dataset.grade;
        document.getElementById('editQtyProd').value = this.dataset.qty;
        document.getElementById('editDateProd').value = this.dataset.date;
        document.getElementById('editNotesProd').value = this.dataset.notes;
        document.getElementById('editCherriesProd').value = this.dataset.cherries || '';
        new bootstrap.Modal(document.getElementById('editProdModal')).show();
    });
});
</script>
<?php include 'footer.php'; ?>