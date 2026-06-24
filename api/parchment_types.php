<?php
require_once 'config.php';
if (!isAdmin()) redirect('dashboard.php');
include 'header.php';
if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}
// ---- Helper: convert ratio <-> factor ----
function ratioToFactor($ratio) {
    $r = floatval($ratio);
    return ($r > 0) ? (1 / $r) : 0;
}
function factorToRatio($factor) {
    $f = floatval($factor);
    return ($f > 0) ? round(1 / $f, 2) : 0;
}

// ADD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    $name = trim($_POST['name']);
    $desc = trim($_POST['description']);
    $cost = floatval($_POST['cost_per_kg']);
    $ratio = floatval($_POST['ratio']);
    $conv = ratioToFactor($ratio);
    // Zero is now allowed – no error check
    $stmt = $pdo->prepare("INSERT INTO parchment_types (name, description, conversion_factor, cost_per_kg) VALUES (?, ?, ?, ?)");
    $stmt->execute([$name, $desc, $conv, $cost]);
    redirect('parchment_types.php');
}

// UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit'])) {
    $id = $_POST['edit_id'];
    $name = trim($_POST['name']);
    $desc = trim($_POST['description']);
    $cost = floatval($_POST['cost_per_kg']);
    $ratio = floatval($_POST['ratio']);
    $conv = ratioToFactor($ratio);
    // Zero is allowed
    $stmt = $pdo->prepare("UPDATE parchment_types SET name=?, description=?, conversion_factor=?, cost_per_kg=? WHERE id=?");
    $stmt->execute([$name, $desc, $conv, $cost, $id]);
    redirect('parchment_types.php');
}

// DELETE
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM parchment_types WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    redirect('parchment_types.php');
}

$types = $pdo->query("SELECT * FROM parchment_types ORDER BY id")->fetchAll();
?>
<h2>Parchment Types (Grades)</h2>
<?php if (isset($error)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#addModal">Add Grade</button>
<table class="table table-bordered">
<thead>
    <tr>
        <th>Name</th><th>Description</th><th>Ratio (Cherry:Parchment)</th><th>Conversion Factor</th><th>Cost/Kg</th><th>Action</th>
    </tr>
</thead>
<tbody>
<?php foreach ($types as $t):
    $ratio = factorToRatio($t['conversion_factor']);
?>
<tr>
    <td><?= htmlspecialchars($t['name']) ?></td>
    <td><?= htmlspecialchars($t['description']) ?></td>
    <td><?= $ratio ?> : 1</td>
    <td><?= $t['conversion_factor'] ?></td>
    <td><?= number_format($t['cost_per_kg'], 2) ?></td>
    <td>
        <button class="btn btn-sm btn-warning editTypeBtn"
                data-id="<?= $t['id'] ?>"
                data-name="<?= htmlspecialchars($t['name']) ?>"
                data-desc="<?= htmlspecialchars($t['description']) ?>"
                data-ratio="<?= $ratio ?>"
                data-factor="<?= $t['conversion_factor'] ?>"
                data-cost="<?= $t['cost_per_kg'] ?>">Edit</button>
        <a href="?delete=<?= $t['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete?')">Delete</a>
    </td>
</tr>
<?php endforeach; ?>
<?php if (empty($types)): ?>
    <tr><td colspan="6" class="text-center text-muted">No grades defined yet.</td></tr>
<?php endif; ?>
</tbody>
</table>
<input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content" id="addForm">
      <div class="modal-header"><h5 class="modal-title">Add Parchment Type</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3"><input name="name" class="form-control" placeholder="Grade Name (e.g., Grade A)" required></div>
        <div class="mb-3"><textarea name="description" class="form-control" placeholder="Description"></textarea></div>
        <div class="mb-3">
            <label>Ratio (Cherry : Parchment)</label>
            <div class="input-group">
                <input type="number" step="0.01" name="ratio" id="addRatio" class="form-control" placeholder="e.g., 5" required min="0">
                <span class="input-group-text">: 1</span>
            </div>
            <small class="text-muted">Example: 5 means 5 kg cherries = 1 kg parchment. 0 means no expected output.</small>
        </div>
        <div class="mb-3">
            <label>Conversion Factor (auto-calculated)</label>
            <input type="text" class="form-control" id="addFactorDisplay" value="0.000" readonly>
        </div>
        <div class="mb-3"><label>Cost per Kg</label>
            <input type="number" step="0.01" name="cost_per_kg" class="form-control" value="0.00" required></div>
      </div>
      <div class="modal-footer"><button type="submit" name="add" class="btn btn-primary">Save</button></div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content" id="editForm">
      <div class="modal-header"><h5 class="modal-title">Edit Parchment Type</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" name="edit_id" id="editId">
        <div class="mb-3"><input name="name" id="editName" class="form-control" required></div>
        <div class="mb-3"><textarea name="description" id="editDesc" class="form-control"></textarea></div>
        <div class="mb-3">
            <label>Ratio (Cherry : Parchment)</label>
            <div class="input-group">
                <input type="number" step="0.01" name="ratio" id="editRatio" class="form-control" required min="0">
                <span class="input-group-text">: 1</span>
            </div>
        </div>
        <div class="mb-3">
            <label>Conversion Factor (auto-calculated)</label>
            <input type="text" class="form-control" id="editFactorDisplay" value="0.000" readonly>
        </div>
        <div class="mb-3"><label>Cost per Kg</label>
            <input type="number" step="0.01" name="cost_per_kg" id="editCost" class="form-control" required></div>
      </div>
      <div class="modal-footer"><button type="submit" name="edit" class="btn btn-warning">Update</button></div>
    </form>
  </div>
</div>

<script>
// Live update conversion factor from ratio input
function updateFactor(ratioId, displayId) {
    const ratio = parseFloat(document.getElementById(ratioId).value) || 0;
    const factor = ratio > 0 ? (1 / ratio).toFixed(4) : '0.000';
    document.getElementById(displayId).value = factor;
}

// Add modal listeners
const addRatio = document.getElementById('addRatio');
if (addRatio) {
    addRatio.addEventListener('input', () => updateFactor('addRatio', 'addFactorDisplay'));
}

// Edit modal listeners
const editRatio = document.getElementById('editRatio');
if (editRatio) {
    editRatio.addEventListener('input', () => updateFactor('editRatio', 'editFactorDisplay'));
}

// Populate edit modal with existing data
document.querySelectorAll('.editTypeBtn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('editId').value = this.dataset.id;
        document.getElementById('editName').value = this.dataset.name;
        document.getElementById('editDesc').value = this.dataset.desc;
        document.getElementById('editRatio').value = this.dataset.ratio;
        document.getElementById('editCost').value = this.dataset.cost;
        // Update the factor display
        updateFactor('editRatio', 'editFactorDisplay');
        new bootstrap.Modal(document.getElementById('editModal')).show();
    });
});
</script>
<?php include 'footer.php'; ?>