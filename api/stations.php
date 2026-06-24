<?php
require_once 'config.php';
if (!isAdmin()) redirect('dashboard.php');
include 'header.php';

if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}

// ADD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    $name = trim($_POST['name']);
    $location = trim($_POST['location']);
    $type = $_POST['type'] ?? 'cws';
    $stmt = $pdo->prepare("INSERT INTO stations (name, location, type) VALUES (?, ?, ?)");
    $stmt->execute([$name, $location, $type]);
    redirect('stations.php');
}

// DELETE
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM stations WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    redirect('stations.php');
}

$stations = $pdo->query("SELECT * FROM stations ORDER BY id")->fetchAll();
?>
<h2>CWS Stations &amp; Main Stock</h2>
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#addStation">Add Station</button>
<table class="table table-bordered">
<thead><tr><th>Name</th><th>Location</th><th>Type</th><th>Action</th></tr></thead>
<tbody>
<?php foreach ($stations as $s): ?>
<tr>
    <td><?= htmlspecialchars($s['name']) ?></td>
    <td><?= htmlspecialchars($s['location']) ?></td>
    <td><?= $s['type'] == 'main_stock' ? 'Main Stock' : 'CWS' ?></td>
    <td>
        <a href="?delete=<?= $s['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this station?')">Delete</a>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
<!-- Add Modal -->
<div class="modal fade" id="addStation" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Add Station</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3"><input name="name" class="form-control" placeholder="Station Name" required></div>
        <div class="mb-3"><input name="location" class="form-control" placeholder="Location"></div>
        <div class="mb-3"><select name="type" class="form-select">
            <option value="cws">CWS</option>
            <option value="main_stock">Main Stock</option>
        </select></div>
      </div>
      <div class="modal-footer"><button type="submit" name="add" class="btn btn-primary">Save</button></div>
    </form>
  </div>
</div>
<?php include 'footer.php'; ?>