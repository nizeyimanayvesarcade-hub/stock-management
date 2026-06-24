<?php
require_once 'config.php';
if (!isAdmin()) redirect('dashboard.php');

$pageTitle = 'Settings & Users';
$activeMenu = 'settings';
$msg = '';
$msgType = 'success';

// ========== HANDLE SYSTEM SETTINGS FORM ==========
if ($_POST && isset($_POST['save_settings'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token.');
        redirect('settings.php');
    }
    $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'currency'")->execute([$_POST['currency'] ?? 'RWF']);
    $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'default_conversion_factor'")->execute([$_POST['default_conversion_factor'] ?? '0.200']);
    $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'season_start_month'")->execute([$_POST['season_start_month'] ?? '1']);
    setFlash('success', 'System settings saved.');
    redirect('settings.php');
}

// ========== SEND PASSWORD RESET ==========
if (isset($_GET['send_reset']) && isAdmin()) {
    $userId = intval($_GET['send_reset']);
    $stmt = $pdo->prepare("SELECT id, email, full_name FROM users WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if ($user && !empty($user['email'])) {
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        try {
            $pdo->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)")->execute([$userId, $token, $expires]);
        } catch (Exception $e) {}
        
        $resetLink = BASE_URL . '/reset_password.php?token=' . $token;
        $subject = "Password reset for your account";
        $body = "Hello " . ($user['full_name'] ?? 'User') . ",\n\nYour administrator requested a password reset. Use this link:\n" . $resetLink . "\n\nThis link expires in 1 hour.\n";
        
        if (sendResetEmail($user['email'], $subject, $body)) {
            setFlash('success', 'Reset link sent to ' . htmlspecialchars($user['email']));
        } else {
            setFlash('warning', 'Could not send email. Link: <a href="' . $resetLink . '">' . $resetLink . '</a>');
        }
        logActivity('ADMIN_SEND_RESET', 'users', $userId);
    } else {
        setFlash('warning', 'User has no email address.');
    }
    redirect('settings.php');
}

// ========== ADD USER ==========
if ($_POST && isset($_POST['add_user'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid token.');
        redirect('settings.php');
    }
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'];
    $station_id = ($role === 'user') ? ($_POST['station_id'] ?? null) : null;

    $stmt = $pdo->prepare("INSERT INTO users (username, password, role, station_id, full_name, email) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$username, $password, $role, $station_id, $full_name, $email]);
    logActivity('ADD_USER', 'users', $pdo->lastInsertId(), "Username: $username");
    setFlash('success', 'User created.');
    redirect('settings.php');
}

// ========== EDIT USER ==========
if ($_POST && isset($_POST['edit_user'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid token.');
        redirect('settings.php');
    }
    $id = intval($_POST['edit_id']);
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'];
    $station_id = ($role === 'user') ? ($_POST['station_id'] ?? null) : null;

    if (!empty($_POST['password'])) {
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET full_name=?, email=?, role=?, station_id=?, password=? WHERE id=?");
        $stmt->execute([$full_name, $email, $role, $station_id, $password, $id]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET full_name=?, email=?, role=?, station_id=? WHERE id=?");
        $stmt->execute([$full_name, $email, $role, $station_id, $id]);
    }
    logActivity('EDIT_USER', 'users', $id);
    setFlash('success', 'User updated.');
    redirect('settings.php');
}

// ========== SOFT DELETE / RESTORE ==========
if (isset($_GET['delete']) && isAdmin()) {
    $id = intval($_GET['delete']);
    try {
        $pdo->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?")->execute([$id]);
    } catch (Exception $e) {}
    logActivity('SOFT_DELETE_USER', 'users', $id);
    setFlash('warning', 'User deactivated.');
    redirect('settings.php');
}

if (isset($_GET['restore']) && isAdmin()) {
    $id = intval($_GET['restore']);
    try {
        $pdo->prepare("UPDATE users SET deleted_at = NULL WHERE id = ?")->execute([$id]);
    } catch (Exception $e) {}
    logActivity('RESTORE_USER', 'users', $id);
    setFlash('success', 'User restored.');
    redirect('settings.php');
}

// ========== BULK ACTIONS ==========
if ($_POST && isset($_POST['bulk_action']) && $_POST['bulk_action'] !== '') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid token.');
        redirect('settings.php');
    }
    $ids = array_map('intval', $_POST['user_ids'] ?? []);
    if ($ids) {
        $idList = implode(',', $ids);
        if ($_POST['bulk_action'] === 'deactivate') {
            try { $pdo->exec("UPDATE users SET deleted_at = NOW() WHERE id IN ($idList)"); } catch (Exception $e) {}
            logActivity('BULK_DEACTIVATE_USERS', 'users', null, $idList);
            setFlash('warning', count($ids) . ' users deactivated.');
        } elseif ($_POST['bulk_action'] === 'restore') {
            try { $pdo->exec("UPDATE users SET deleted_at = NULL WHERE id IN ($idList)"); } catch (Exception $e) {}
            logActivity('BULK_RESTORE_USERS', 'users', null, $idList);
            setFlash('success', count($ids) . ' users restored.');
        }
    }
    redirect('settings.php');
}

// ========== FETCH CURRENT SETTINGS ==========
$settings = [
    'currency' => 'RWF',
    'default_conversion_factor' => '0.200',
    'season_start_month' => '1',
    'backup_last' => ''
];
try {
    $result = $pdo->query("SELECT * FROM settings");
    if ($result) {
        foreach ($result as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }
} catch (Exception $e) {}

// ========== USER LIST WITH FILTER & PAGINATION ==========
$filterUsername = $_GET['username'] ?? '';
$filterRole     = $_GET['role'] ?? '';
$filterStation  = $_GET['station'] ?? '';
$filterStatus   = $_GET['status'] ?? 'active';
$page           = max(1, intval($_GET['page'] ?? 1));
$perPage        = 15;
$offset         = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($filterUsername !== '') {
    $where .= " AND u.username LIKE :username";
    $params['username'] = '%' . $filterUsername . '%';
}
if ($filterRole !== '') {
    $where .= " AND u.role = :role";
    $params['role'] = $filterRole;
}
if ($filterStation !== '') {
    $where .= " AND u.station_id = :station";
    $params['station'] = $filterStation;
}

$hasDeletedAt = true;
try {
    $pdo->query("SELECT deleted_at FROM users LIMIT 1");
} catch (Exception $e) {
    $hasDeletedAt = false;
}

if ($hasDeletedAt) {
    if ($filterStatus === 'active') {
        $where .= " AND u.deleted_at IS NULL";
    } elseif ($filterStatus === 'deleted') {
        $where .= " AND u.deleted_at IS NOT NULL";
    }
}

// Count total
try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u $where");
    $countStmt->execute($params);
    $total = $countStmt->fetchColumn();
} catch (Exception $e) {
    $total = 0;
}
$totalPages = ceil($total / $perPage);

// Fetch users
$query = "SELECT u.*, s.name as station_name 
          FROM users u 
          LEFT JOIN stations s ON u.station_id = s.id 
          $where 
          ORDER BY u.id ASC 
          LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Stations for dropdowns
try {
    $stations = $pdo->query("SELECT id, name FROM stations ORDER BY name")->fetchAll();
} catch (Exception $e) {
    $stations = [];
}

$csrfToken = generateCsrfToken();
include 'header.php';
?>

<?php $flash = getFlash(); ?>
<?php if ($flash): ?>
<div class="toast align-items-center text-bg-<?= $flash['type'] ?> border-0 position-fixed bottom-0 end-0 m-3" role="alert" id="liveToast">
  <div class="d-flex">
    <div class="toast-body"><?= $flash['message'] ?></div>
    <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
  </div>
</div>
<script>window.addEventListener('load', () => { const t = document.getElementById('liveToast'); if(t) new bootstrap.Toast(t).show(); });</script>
<?php endif; ?>

<!-- ========== SYSTEM SETTINGS SECTION ========== -->
<div class="card">
  <div class="card-header">
    <h5 class="card-title">⚙️ System Settings</h5>
  </div>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
    <div class="row">
      <div class="col-md-4 form-group">
        <label class="form-label">Currency</label>
        <input type="text" name="currency" class="form-control" value="<?= htmlspecialchars($settings['currency']) ?>">
      </div>
      <div class="col-md-4 form-group">
        <label class="form-label">Default Conversion Factor</label>
        <input type="number" step="0.001" name="default_conversion_factor" class="form-control" value="<?= htmlspecialchars($settings['default_conversion_factor']) ?>">
      </div>
      <div class="col-md-4 form-group">
        <label class="form-label">Season Start Month</label>
        <input type="number" min="1" max="12" name="season_start_month" class="form-control" value="<?= htmlspecialchars($settings['season_start_month']) ?>">
      </div>
    </div>
    <button type="submit" name="save_settings" class="btn btn-primary mt-3">Save Settings</button>
  </form>
</div>

<!-- ========== USER MANAGEMENT SECTION ========== -->
<h2 class="mt-4">👥 User Management</h2>

<!-- User Filters -->
<form method="GET" class="filters-bar" style="margin-bottom:16px">
  <div class="form-group">
    <label class="form-label">Username</label>
    <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($filterUsername) ?>" placeholder="Search...">
  </div>
  <div class="form-group">
    <label class="form-label">Role</label>
    <select name="role" class="form-control">
      <option value="">All</option>
      <option value="admin" <?= $filterRole==='admin'?'selected':'' ?>>Admin</option>
      <option value="user" <?= $filterRole==='user'?'selected':'' ?>>User</option>
    </select>
  </div>
  <div class="form-group">
    <label class="form-label">Station</label>
    <select name="station" class="form-control">
      <option value="">All Stations</option>
      <?php foreach ($stations as $st): ?>
        <option value="<?= $st['id'] ?>" <?= $filterStation==$st['id']?'selected':'' ?>><?= htmlspecialchars($st['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="form-group">
    <label class="form-label">Status</label>
    <select name="status" class="form-control">
      <option value="active" <?= $filterStatus==='active'?'selected':'' ?>>Active</option>
      <option value="deleted" <?= $filterStatus==='deleted'?'selected':'' ?>>Deactivated</option>
      <option value="all" <?= $filterStatus==='all'?'selected':'' ?>>All</option>
    </select>
  </div>
  <div class="form-group" style="align-self:flex-end">
    <button type="submit" class="btn btn-secondary">Filter</button>
    <a href="settings.php" class="btn btn-secondary" style="margin-left:4px">Reset</a>
  </div>
</form>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">+ Add User</button>
  <span style="color:var(--muted)"><?= $total ?> user(s) found</span>
</div>

<!-- Users Table with Bulk Actions -->
<form method="post" id="bulkForm" onsubmit="return confirm('Apply bulk action?');">
  <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><input type="checkbox" id="selectAll"></th>
          <th>Username</th><th>Full Name</th><th>Role</th><th>Station</th><th>Status</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($users as $u): 
          $isDeleted = !empty($u['deleted_at'] ?? null);
      ?>
      <tr>
        <td><input type="checkbox" name="user_ids[]" value="<?= $u['id'] ?>" class="user-checkbox"></td>
        <td><?= htmlspecialchars($u['username']) ?></td>
        <td><?= htmlspecialchars($u['full_name']) ?></td>
        <td><?= htmlspecialchars($u['role']) ?></td>
        <td><?= htmlspecialchars($u['station_name'] ?? '—') ?></td>
        <td>
          <span class="badge <?= $isDeleted ? 'badge-red' : 'badge-green' ?>">
            <?= $isDeleted ? 'Inactive' : 'Active' ?>
          </span>
        </td>
        <td style="display:flex;gap:6px;flex-wrap:wrap">
          <?php if (!$isDeleted): ?>
            <button type="button" class="btn btn-sm btn-warning editUserBtn" 
                    data-id="<?= $u['id'] ?>" 
                    data-fullname="<?= htmlspecialchars($u['full_name']) ?>" 
                    data-role="<?= $u['role'] ?>" 
                    data-station="<?= $u['station_id'] ?? '' ?>"
                    data-email="<?= htmlspecialchars($u['email'] ?? '') ?>">Edit</button>
            <a href="?send_reset=<?= $u['id'] ?>" class="btn btn-sm btn-info" onclick="return confirm('Send password reset link?')">🔑 Reset</a>
            <a href="?delete=<?= $u['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Deactivate this user?')">Deactivate</a>
          <?php else: ?>
            <a href="?restore=<?= $u['id'] ?>" class="btn btn-sm btn-success" onclick="return confirm('Restore this user?')">Restore</a>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (empty($users)): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:30px">No users found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div style="margin-top:8px; display:flex; gap:8px; align-items:center">
    <select name="bulk_action" class="form-control" style="width:auto">
      <option value="">-- Bulk action --</option>
      <option value="deactivate">Deactivate</option>
      <option value="restore">Restore</option>
    </select>
    <button type="submit" class="btn btn-warn">Apply</button>
  </div>
</form>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px">
  <?php for ($i=1; $i<=$totalPages; $i++): ?>
    <a href="?<?= http_build_query(array_merge($_GET, ['page'=>$i])) ?>" class="page-link <?= $i==$page?'active':'' ?>"><?= $i ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>

<!-- ========== ADD USER MODAL ========== -->
<div class="modal fade" id="addUserModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
      <div class="modal-header"><h5 class="modal-title">Add User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="form-group"><input name="username" class="form-control" placeholder="Username" required></div>
        <div class="form-group"><input type="password" name="password" class="form-control" placeholder="Password" required></div>
        <div class="form-group"><input name="full_name" class="form-control" placeholder="Full Name"></div>
        <div class="form-group"><input name="email" type="email" class="form-control" placeholder="Email"></div>
        <div class="form-group">
          <select name="role" class="form-select" id="addRole">
            <option value="user">User</option><option value="admin">Admin</option>
          </select>
        </div>
        <div class="form-group" id="addStationDiv">
          <select name="station_id" class="form-select">
            <option value="">-- Select Station --</option>
            <?php foreach($stations as $s): ?>
              <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button type="submit" name="add_user" class="btn btn-primary">Save</button></div>
    </form>
  </div>
</div>

<!-- ========== EDIT USER MODAL ========== -->
<div class="modal fade" id="editUserModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
      <input type="hidden" name="edit_id" id="editUserId">
      <div class="modal-header"><h5 class="modal-title">Edit User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="form-group"><label>Full Name</label><input name="full_name" id="editFullName" class="form-control" required></div>
        <div class="form-group"><label>Email</label><input name="email" type="email" id="editEmail" class="form-control"></div>
        <div class="form-group"><label>Password (leave blank to keep current)</label><input type="password" name="password" class="form-control"></div>
        <div class="form-group">
          <label>Role</label>
          <select name="role" id="editRole" class="form-select">
            <option value="user">User</option><option value="admin">Admin</option>
          </select>
        </div>
        <div class="form-group" id="editStationDiv">
          <label>Station</label>
          <select name="station_id" id="editStation" class="form-select">
            <option value="">-- None --</option>
            <?php foreach($stations as $s): ?>
              <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button type="submit" name="edit_user" class="btn btn-warning">Update</button></div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // Add user - toggle station based on role
    var addRole = document.getElementById('addRole');
    if (addRole) {
        addRole.addEventListener('change', function() {
            var div = document.getElementById('addStationDiv');
            div.style.display = this.value === 'user' ? 'block' : 'none';
        });
    }
    
    // Edit user - toggle station based on role
    var editRole = document.getElementById('editRole');
    if (editRole) {
        editRole.addEventListener('change', function() {
            var div = document.getElementById('editStationDiv');
            div.style.display = this.value === 'user' ? 'block' : 'none';
        });
    }
    
    // Edit user button click handlers
    document.querySelectorAll('.editUserBtn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            // Fill the edit form
            document.getElementById('editUserId').value = this.getAttribute('data-id');
            document.getElementById('editFullName').value = this.getAttribute('data-fullname');
            document.getElementById('editEmail').value = this.getAttribute('data-email') || '';
            document.getElementById('editRole').value = this.getAttribute('data-role');
            document.getElementById('editStation').value = this.getAttribute('data-station') || '';
            
            // Show/hide station dropdown
            var role = this.getAttribute('data-role');
            var stationDiv = document.getElementById('editStationDiv');
            stationDiv.style.display = role === 'user' ? 'block' : 'none';
            
            // Open the modal
            var modalEl = document.getElementById('editUserModal');
            var modal = new bootstrap.Modal(modalEl);
            modal.show();
        });
    });
    
    // Select all checkbox
    var selectAll = document.getElementById('selectAll');
    if (selectAll) {
        selectAll.addEventListener('change', function() {
            var checkboxes = document.querySelectorAll('.user-checkbox');
            for (var i = 0; i < checkboxes.length; i++) {
                checkboxes[i].checked = this.checked;
            }
        });
    }
    
});
</script>

<?php include 'footer.php'; ?>