<?php
require_once 'config.php';
if (!isLoggedIn()) redirect('index.php');

$pageTitle = 'Expected Parchment';
$activeMenu = 'expected_report';

$userId = $_SESSION['user_id'];
$stationId = $_SESSION['station_id'] ?? null;
$role = $_SESSION['role'];

// Fetch all parchment types for the calculator (with conversion factors)
$gradeStmt = $pdo->query("SELECT id, name, conversion_factor FROM parchment_types ORDER BY name");
$grades = $gradeStmt->fetchAll();

// Fetch stations for admin filter
$stations = [];
if ($role === 'admin') {
    $stations = $pdo->query("SELECT id, name FROM stations ORDER BY name")->fetchAll();
}

// ----- Main Data Query (existing) -----
$where = "WHERE 1=1";
$params = [];
if ($role === 'user') {
    $where .= " AND c.station_id = ?";
    $params[] = $stationId;
} elseif (!empty($_GET['station_id'])) {
    $where .= " AND c.station_id = ?";
    $params[] = $_GET['station_id'];
}
if (!empty($_GET['date_from'])) {
    $where .= " AND c.date >= ?";
    $params[] = $_GET['date_from'];
}
if (!empty($_GET['date_to'])) {
    $where .= " AND c.date <= ?";
    $params[] = $_GET['date_to'];
}

$query = "SELECT c.id, c.date, s.name as station_name, pt.name as grade_name, 
          c.cherry_weight_kg, c.conversion_factor, c.expected_parchment_kg,
          COALESCE(SUM(p.quantity_kg),0) as actual_produced
          FROM cherries_received c
          LEFT JOIN production p ON p.cherries_received_id = c.id
          JOIN stations s ON c.station_id = s.id
          JOIN parchment_types pt ON c.parchment_type_id = pt.id
          $where
          GROUP BY c.id
          ORDER BY c.date DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Totals for stat cards
$totCherry = array_sum(array_column($rows, 'cherry_weight_kg'));
$totExpected = array_sum(array_column($rows, 'expected_parchment_kg'));
$totActual = array_sum(array_column($rows, 'actual_produced'));
$efficiency = $totExpected > 0 ? round(($totActual / $totExpected) * 100, 1) : 0;

include 'header.php';
?>

<!-- Calculator Card -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">🍒 Parchment Yield Calculator</h5>
    </div>
    <div class="card-body">
        <form id="calcForm" class="row g-3 align-items-end" onsubmit="return false;">
            <div class="col-md-4">
                <label class="form-label">Parchment Grade</label>
                <select class="form-select" id="calcGrade">
                    <option value="">-- Select Grade --</option>
                    <?php foreach ($grades as $g): ?>
                        <option value="<?= $g['id'] ?>" data-conv="<?= $g['conversion_factor'] ?>">
                            <?= htmlspecialchars($g['name']) ?> (factor: <?= $g['conversion_factor'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Cherry Weight (kg)</label>
                <input type="number" step="0.01" id="calcCherry" class="form-control" placeholder="Enter cherry kg">
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-light rounded">
                    <small class="text-muted">Expected Dry Parchment</small>
                    <h4 id="calcResult" class="mb-0 text-primary">0.00 kg</h4>
                </div>
            </div>
            <div class="col-12">
                <small class="text-muted">Type the cherry weight and select a grade – the expected parchment is calculated instantly.</small>
            </div>
        </form>
    </div>
</div>

<!-- Stat Cards (optional summary) -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card text-bg-warning"><div class="card-body text-center"><h5>🍒 Total Cherry</h5><h2><?= number_format($totCherry, 2) ?> kg</h2></div></div>
    </div>
    <div class="col-md-3">
        <div class="card text-bg-info"><div class="card-body text-center"><h5>📊 Expected Parchment</h5><h2><?= number_format($totExpected, 2) ?> kg</h2></div></div>
    </div>
    <div class="col-md-3">
        <div class="card text-bg-success"><div class="card-body text-center"><h5>✅ Actual Production</h5><h2><?= number_format($totActual, 2) ?> kg</h2></div></div>
    </div>
    <div class="col-md-3">
        <div class="card text-bg-<?= $efficiency >= 90 ? 'success' : ($efficiency >= 70 ? 'warning' : 'danger') ?>"><div class="card-body text-center"><h5>⚡ Efficiency</h5><h2><?= $efficiency ?>%</h2></div></div>
    </div>
</div>

<!-- Filters -->
<form method="get" class="row g-3 mb-4">
    <?php if ($role === 'admin'): ?>
    <div class="col-md-3">
        <select name="station_id" class="form-select">
            <option value="">All Stations</option>
            <?php foreach ($stations as $st): ?>
                <option value="<?= $st['id'] ?>" <?= ($_GET['station_id'] ?? '') == $st['id'] ? 'selected' : '' ?>><?= htmlspecialchars($st['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="col-md-3"><input type="date" name="date_from" class="form-control" value="<?= $_GET['date_from'] ?? '' ?>"></div>
    <div class="col-md-3"><input type="date" name="date_to" class="form-control" value="<?= $_GET['date_to'] ?? '' ?>"></div>
    <div class="col-md-3"><button type="submit" class="btn btn-secondary w-100">Filter</button></div>
</form>

<!-- Records Table -->
<div class="card">
    <div class="card-header">
        <h5 class="mb-0">📋 Expected vs Actual Parchment Records</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-hover mb-0">
            <thead>
                <tr>
                    <th>Date</th><th>Station</th><th>Grade</th><th>Cherry (kg)</th>
                    <th>Expected (kg)</th><th>Actual (kg)</th><th>Difference (kg)</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="7" class="text-center text-muted">No records found</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): 
                    $diff = $r['actual_produced'] - $r['expected_parchment_kg'];
                ?>
                <tr>
                    <td><?= $r['date'] ?></td>
                    <td><?= htmlspecialchars($r['station_name']) ?></td>
                    <td><?= htmlspecialchars($r['grade_name']) ?></td>
                    <td><?= number_format($r['cherry_weight_kg'], 2) ?></td>
                    <td><?= number_format($r['expected_parchment_kg'], 2) ?></td>
                    <td><?= number_format($r['actual_produced'], 2) ?></td>
                    <td class="<?= $diff >= 0 ? 'text-success' : 'text-danger' ?>">
                        <?= $diff >= 0 ? '+' : '' ?><?= number_format($diff, 2) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Live calculator
document.getElementById('calcCherry').addEventListener('input', calculate);
document.getElementById('calcGrade').addEventListener('change', calculate);

function calculate() {
    const cherry = parseFloat(document.getElementById('calcCherry').value) || 0;
    const gradeSelect = document.getElementById('calcGrade');
    const selectedOption = gradeSelect.options[gradeSelect.selectedIndex];
    const factor = parseFloat(selectedOption?.getAttribute('data-conv')) || 0;
    const result = cherry * factor;
    document.getElementById('calcResult').textContent = result.toFixed(2) + ' kg';
}
</script>

<?php include 'footer.php'; ?>