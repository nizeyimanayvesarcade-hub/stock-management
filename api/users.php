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
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $full_name = trim($_POST['full_name']);
    $role = $_POST['role'];
    $station_id = ($role === 'user') ? $_POST['station_id'] : null;
    $stmt = $pdo->prepare("INSERT INTO users (username, password, role, station_id, full_name) VALUES (?,?,?,?,?)");
    $stmt->execute([$username, $password, $role, $station_id, $full_name]);
    redirect('users.php');
}

// UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit'])) {
    $id = $_POST['edit_id'];
    $full_name = trim($_POST['full_name']);
    $role = $_POST['role'];
    $station_id = ($role === 'user') ? $_POST['station_id'] : null;
    // update password only if new one provided
    if (!empty($_POST['password'])) {
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET full_name=?, role=?, station_id=?, password=? WHERE id=?");
        $stmt->execute([$full_name, $role, $station_id, $password, $id]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET full_name=?, role=?, station_id=? WHERE id=?");
        $stmt->execute([$full_name, $role, $station_id, $id]);
    }
    redirect('users.php');
}

// DELETE
if (isset($_GET['delete']) && isAdmin()) {
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    redirect('users.php');
}

$users = $pdo->query("SELECT u.*, s.name as station_name FROM users u LEFT JOIN stations s ON u.station_id = s.id ORDER BY u.id")->fetchAll();
$stations = $pdo->query("SELECT id, name FROM stations")->fetchAll();
?>
<h2>User Management</h2>
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#addModal">Add User</button>
<table class="table table-bordered">
<thead><tr><th>Username</th><th>Full Name</th><th>Role</th><th>Station</th><th>Action</th></tr></thead>
<tbody>
<?php foreach($users as $u): ?>
<tr>
    <td><?= htmlspecialchars($u['username']) ?></td>
    <td><?= htmlspecialchars($u['full_name']) ?></td>
    <td><?= $u['role'] ?></td>
    <td><?= $u['station_name'] ?? '-' ?></td>
    <td>
        <!-- Edit button triggers modal with user data -->
        <button class="btn btn-sm btn-warning editUserBtn" 
                data-id="<?= $u['id'] ?>" 
                data-fullname="<?= htmlspecialchars($u['full_name']) ?>" 
                data-role="<?= $u['role'] ?>" 
                data-station="<?= $u['station_id'] ?? '' ?>">Edit</button>
        <a href="?delete=<?= $u['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete?')">Delete</a>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Add User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3"><input name="username" class="form-control" placeholder="Username" required></div>
        <div class="mb-3"><input type="password" name="password" class="form-control" placeholder="Password" required></div>
        <div class="mb-3"><input name="full_name" class="form-control" placeholder="Full Name"></div>
        <div class="mb-3"><select name="role" class="form-select" id="roleSelectAdd">
            <option value="user">User</option><option value="admin">Admin</option>
        </select></div>
        <div class="mb-3" id="stationDivAdd"><select name="station_id" class="form-select">
            <option value="">-- Select Station --</option>
            <?php foreach($stations as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
      </div>
      <div class="modal-footer"><button type="submit" name="add" class="btn btn-primary">Save</button></div>
    </form>
  </div>
</div>
<input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Edit User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" name="edit_id" id="editUserId">
        <div class="mb-3"><label>Full Name</label><input name="full_name" id="editFullName" class="form-control" required></div>
        <div class="mb-3"><label>Password (leave blank to keep current)</label><input type="password" name="password" class="form-control"></div>
        <div class="mb-3"><label>Role</label><select name="role" id="editRole" class="form-select">
            <option value="user">User</option><option value="admin">Admin</option>
        </select></div>
        <div class="mb-3" id="stationDivEdit"><label>Station</label><select name="station_id" id="editStation" class="form-select">
            <option value="">-- None --</option>
            <?php foreach($stations as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
      </div>
      <div class="modal-footer"><button type="submit" name="edit" class="btn btn-warning">Update</button></div>
    </form>
  </div>
</div>

<script>
// Toggle station select based on role (for add modal)
document.getElementById('roleSelectAdd').addEventListener('change', function() {
    document.getElementById('stationDivAdd').style.display = this.value === 'user' ? 'block' : 'none';
});
// Toggle for edit modal
document.getElementById('editRole').addEventListener('change', function() {
    document.getElementById('stationDivEdit').style.display = this.value === 'user' ? 'block' : 'none';
});

// Populate edit modal when an edit button is clicked
document.querySelectorAll('.editUserBtn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('editUserId').value = this.dataset.id;
        document.getElementById('editFullName').value = this.dataset.fullname;
        const role = this.dataset.role;
        document.getElementById('editRole').value = role;
        document.getElementById('editStation').value = this.dataset.station;
        document.getElementById('stationDivEdit').style.display = role === 'user' ? 'block' : 'none';
        new bootstrap.Modal(document.getElementById('editModal')).show();
    });
});
</script>
<?php include 'footer.php'; ?>