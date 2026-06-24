<?php
require_once 'config.php';
if (!isLoggedIn()) redirect('index.php');
include 'header.php';

$userId = $_SESSION['user_id'];
$stationId = $_SESSION['station_id'] ?? null;
$role = $_SESSION['role'];

if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}

// ----- FILTER & PAGINATION -----
$filterDateFrom = $_GET['date_from'] ?? '';
$filterDateTo   = $_GET['date_to'] ?? '';
$filterGrade    = $_GET['grade'] ?? '';
$filterStation  = ($role === 'user') ? $stationId : ($_GET['station'] ?? ''); // user locked to own station
$page           = max(1, intval($_GET['page'] ?? 1));
$perPage        = 15;
$offset         = ($page - 1) * $perPage;

// Build WHERE
$where = "WHERE 1=1";
$params = [];
if ($filterDateFrom !== '') {
    $where .= " AND c.date >= :date_from";
    $params['date_from'] = $filterDateFrom;
}
if ($filterDateTo !== '') {
    $where .= " AND c.date <= :date_to";
    $params['date_to'] = $filterDateTo;
}
if ($filterGrade !== '') {
    $where .= " AND c.parchment_type_id = :grade";
    $params['grade'] = $filterGrade;
}
if ($filterStation !== '') {
    $where .= " AND c.station_id = :station";
    $params['station'] = $filterStation;
}

// Count total for pagination
$countQuery = "SELECT COUNT(*) FROM cherries_received c
               JOIN stations s ON c.station_id = s.id
               JOIN parchment_types pt ON c.parchment_type_id = pt.id
               $where";
$stmt = $pdo->prepare($countQuery);
$stmt->execute($params);
$total = $stmt->fetchColumn();
$totalPages = ceil($total / $perPage);

// Fetch page data
$query = "SELECT c.*, s.name as station_name, pt.name as grade_name
          FROM cherries_received c
          JOIN stations s ON c.station_id = s.id
          JOIN parchment_types pt ON c.parchment_type_id = pt.id
          $where
          ORDER BY c.date DESC, c.id DESC
          LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$cherries = $stmt->fetchAll();

// Dropdowns for filters/modals
$stations = $pdo->query("SELECT id, name FROM stations ORDER BY name")->fetchAll();
$grades = $pdo->query("SELECT id, name, conversion_factor FROM parchment_types ORDER BY name")->fetchAll();

// ----- ADD / UPDATE / DELETE (unchanged logic) -----
if ($_POST && isset($_POST['add'])) {
    $parchmentTypeId = $_POST['parchment_type_id'];
    $weight = floatval($_POST['cherry_weight_kg']);
    $date = $_POST['date'];
    $notes = $_POST['notes'] ?? '';

    $stmt = $pdo->prepare("SELECT conversion_factor FROM parchment_types WHERE id = ?");
    $stmt->execute([$parchmentTypeId]);
    $conv = $stmt->fetchColumn();
    if (!$conv) $conv = 0.200;

    $stationToUse = ($role === 'user') ? $stationId : $_POST['station_id'];
    $stmt = $pdo->prepare("INSERT INTO cherries_received (station_id, user_id, parchment_type_id, cherry_weight_kg, conversion_factor, date, notes) VALUES (?,?,?,?,?,?,?)");
    $stmt->execute([$stationToUse, $userId, $parchmentTypeId, $weight, $conv, $date, $notes]);
    redirect('cherries.php?' . http_build_query($_GET)); // keep filters after redirect
}

if ($_POST && isset($_POST['update'])) {
    $id = $_POST['id'];
    $existing = $pdo->prepare("SELECT * FROM cherries_received WHERE id = ?");
    $existing->execute([$id]);
    $record = $existing->fetch();

    if ($record && ($role === 'admin' || $record['user_id'] == $userId)) {
        $weight = floatval($_POST['cherry_weight_kg']);
        $date = $_POST['date'];
        $notes = $_POST['notes'] ?? '';
        $parchmentTypeId = $_POST['parchment_type_id'];

        $stmt = $pdo->prepare("SELECT conversion_factor FROM parchment_types WHERE id = ?");
        $stmt->execute([$parchmentTypeId]);
        $conv = $stmt->fetchColumn() ?: 0.200;

        $stmt = $pdo->prepare("UPDATE cherries_received SET parchment_type_id=?, cherry_weight_kg=?, conversion_factor=?, date=?, notes=? WHERE id=?");
        $stmt->execute([$parchmentTypeId, $weight, $conv, $date, $notes, $id]);
    }
    redirect('cherries.php?' . http_build_query($_GET));
}

if (isset($_GET['delete']) && isAdmin()) {
    $stmt = $pdo->prepare("DELETE FROM cherries_received WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    redirect('cherries.php?' . http_build_query(array_diff_key($_GET, ['delete' => '']))); // keep filters but remove delete
}
?>

<h2>Cherries Received</h2>

<input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

<!-- Filter Bar -->
<form method="GET" class="filters-bar" style="margin-bottom:16px">
    <div class="form-group">
        <label class="form-label">From</label>
        <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($filterDateFrom) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">To</label>
        <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($filterDateTo) ?>">
    </div>
    <div class="form-group">
        <label class="form-label">Grade</label>
        <select name="grade" class="form-control">
            <option value="">All Grades</option>
            <?php foreach ($grades as $g): ?>
                <option value="<?= $g['id'] ?>" <?= $filterGrade == $g['id'] ? 'selected' : '' ?>><?= htmlspecialchars($g['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($role === 'admin'): ?>
    <div class="form-group">
        <label class="form-label">Station</label>
        <select name="station" class="form-control">
            <option value="">All Stations</option>
            <?php foreach ($stations as $st): ?>
                <option value="<?= $st['id'] ?>" <?= $filterStation == $st['id'] ? 'selected' : '' ?>><?= htmlspecialchars($st['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="form-group" style="align-self:flex-end">
        <button type="submit" class="btn btn-secondary">Filter</button>
        <a href="cherries.php" class="btn btn-secondary" style="margin-left:4px">Reset</a>
    </div>
</form>

<!-- Add Button + Record Info -->
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCherry">+ Record Cherries</button>
    <span style="color:var(--muted)"><?= $total ?> record(s) found</span>
</div>

<!-- Table -->
<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Date</th><th>Station</th><th>Grade</th><th>Cherry Kg</th><th>Expected Parch. (kg)</th><th>Notes</th><th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($cherries as $c): ?>
        <tr>
            <td><?= $c['date'] ?></td>
            <td><?= htmlspecialchars($c['station_name']) ?></td>
            <td><?= $c['grade_name'] ?></td>
            <td><?= number_format($c['cherry_weight_kg'], 2) ?></td>
            <td><?= number_format($c['expected_parchment_kg'], 2) ?></td>
            <td><?= htmlspecialchars($c['notes']) ?></td>
            <td>
                <?php if ($role === 'admin' || $c['user_id'] == $userId): ?>
                <button class="btn btn-sm btn-warning editCherry"
                        data-id="<?= $c['id'] ?>"
                        data-station="<?= $c['station_id'] ?>"
                        data-grade="<?= $c['parchment_type_id'] ?>"
                        data-weight="<?= $c['cherry_weight_kg'] ?>"
                        data-date="<?= $c['date'] ?>"
                        data-notes="<?= htmlspecialchars($c['notes']) ?>">Edit</button>
                <?php endif; ?>
                <?php if ($role === 'admin'): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['delete' => $c['id']])) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete?')">Delete</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($cherries)): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:30px">No cherries recorded.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-link">← Previous</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" class="page-link <?= $i == $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-link">Next →</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ===== Add/Edit Modals (unchanged, except keep live expected parchment logic) ===== -->
<!-- (Include the modals with the live calculation JS as before) -->
<!-- For brevity, I'll reference you keep the same modal HTML; they don't need to change) -->
<?php include 'footer.php'; ?>