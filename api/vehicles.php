<?php
require_once 'config.php';
if (!isAdmin()) redirect('dashboard.php');

$pageTitle = 'Vehicles & Drivers';
$activeMenu = 'vehicles';
$msg = '';

// Handle form submission (add / edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id'] ?? 0);
    $plate = strtoupper(trim($_POST['plate_number'] ?? ''));
    $driver = trim($_POST['driver_name'] ?? '');
    $phone = trim($_POST['driver_phone'] ?? '');
    $type = trim($_POST['vehicle_type'] ?? '');
    $capacity = floatval($_POST['capacity_kg'] ?? 0);

    if ($id) {
        $stmt = $pdo->prepare("UPDATE vehicles SET plate_number=?, driver_name=?, driver_phone=?, vehicle_type=?, capacity_kg=? WHERE id=?");
        $stmt->execute([$plate, $driver, $phone, $type, $capacity, $id]);
        $msg = 'success:Vehicle updated.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO vehicles (plate_number, driver_name, driver_phone, vehicle_type, capacity_kg, added_by) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$plate, $driver, $phone, $type, $capacity, $_SESSION['user_id']]);
        $msg = 'success:Vehicle added.';
    }
}

// Soft delete (deactivate)
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $pdo->prepare("UPDATE vehicles SET is_active=0 WHERE id=?")->execute([$id]);
    $msg = 'success:Vehicle deactivated.';
}

// Fetch vehicles
$vehicles = $pdo->query("
    SELECT v.*, u.full_name as added_by_name
    FROM vehicles v
    JOIN users u ON v.added_by = u.id
    ORDER BY v.created_at DESC
")->fetchAll();

include 'header.php';
?>

<?php if ($msg):
    [$msgType, $msgText] = explode(':', $msg, 2);
?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msgText) ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <div class="card-title">Registered Vehicles (<?= count($vehicles) ?>)</div>
    <button class="btn btn-primary" onclick="resetVehicleForm(); openModal('vehicleModal')">+ Add Vehicle</button>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th><th>Plate Number</th><th>Driver</th><th>Type</th>
          <th>Capacity (kg)</th><th>Status</th><th>Added By</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($vehicles as $i => $v): ?>
      <tr>
        <td><?= $i+1 ?></td>
        <td style="font-family:'JetBrains Mono',monospace;font-weight:700;color:var(--accent);font-size:1rem">
            <?= htmlspecialchars($v['plate_number']) ?>
        </td>
        <td><?= htmlspecialchars($v['driver_name'] ?? '—') ?></td>
        <td><?= htmlspecialchars($v['vehicle_type'] ?? '—') ?></td>
        <td><?= number_format($v['capacity_kg'], 2) ?></td>
        <td>
            <span class="badge <?= $v['is_active'] ? 'badge-green' : 'badge-red' ?>">
                <?= $v['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
        </td>
        <td><?= htmlspecialchars($v['added_by_name']) ?></td>
        <td style="display:flex;gap:6px">
          <button class="btn btn-secondary btn-sm" onclick='openEditVehicle(<?= htmlspecialchars(json_encode($v), ENT_QUOTES, 'UTF-8') ?>)'>✏️</button>
          <a href="vehicles.php?delete=<?= $v['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Deactivate?')">🗑</a>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (empty($vehicles)): ?>
        <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:30px">No vehicles registered</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Vehicle Modal -->
<div class="modal-overlay" id="vehicleModal">
  <div class="modal" style="max-width:500px">
    <div class="modal-header">
      <div class="modal-title" id="vModalTitle">Add Vehicle</div>
      <button class="modal-close" onclick="closeModal('vehicleModal')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="id" id="v_id" value="0">
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Plate Number *</label>
          <input type="text" name="plate_number" id="v_plate" class="form-control" style="text-transform:uppercase" required>
        </div>
        <div class="form-group">
          <label class="form-label">Driver Name</label>
          <input type="text" name="driver_name" id="v_driver" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Driver Phone</label>
          <input type="text" name="driver_phone" id="v_phone" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Vehicle Type</label>
          <input type="text" name="vehicle_type" id="v_type" class="form-control" placeholder="e.g. Truck, Pickup">
        </div>
        <div class="form-group">
          <label class="form-label">Capacity (kg)</label>
          <input type="number" name="capacity_kg" id="v_cap" class="form-control" step="0.01" min="0">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('vehicleModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Vehicle</button>
      </div>
    </form>
  </div>
</div>

<script>
function resetVehicleForm() {
  document.getElementById('vModalTitle').textContent = 'Add Vehicle';
  document.getElementById('v_id').value = '0';
  ['v_plate','v_driver','v_phone','v_type','v_cap'].forEach(id => document.getElementById(id).value = '');
}
function openEditVehicle(v) {
  document.getElementById('vModalTitle').textContent = 'Edit Vehicle';
  document.getElementById('v_id').value = v.id;
  document.getElementById('v_plate').value = v.plate_number;
  document.getElementById('v_driver').value = v.driver_name || '';
  document.getElementById('v_phone').value = v.driver_phone || '';
  document.getElementById('v_type').value = v.vehicle_type || '';
  document.getElementById('v_cap').value = v.capacity_kg;
  openModal('vehicleModal');
}
</script>

<?php include 'footer.php'; ?>