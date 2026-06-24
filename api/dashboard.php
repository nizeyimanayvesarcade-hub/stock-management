<?php
require_once 'config.php';
if (!isLoggedIn()) redirect('index.php');



// ----- YEAR FILTER -----
$selectedYear = $_GET['year'] ?? date('Y');
$yearStart = $selectedYear . '-01-01';
$yearEnd   = $selectedYear . '-12-31';

$stationId = $_SESSION['station_id'] ?? null;
$role = $_SESSION['role'];
$userId = $_SESSION['user_id'];

// ----- STATISTICS -----
$stats = [];

if ($_POST && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid security token.');
    redirect('samepage.php');
}

// Station count / name
if ($role === 'admin') {
    $stats['stations'] = $pdo->query("SELECT COUNT(*) FROM stations")->fetchColumn();
    $stats['users'] = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
} else {
    $stmt = $pdo->prepare("SELECT name FROM stations WHERE id = ?");
    $stmt->execute([$stationId]);
    $stats['station_name'] = $stmt->fetchColumn();
}

// ----- IDENTIFY MAIN STOCK (warehouse) AND CWS STATIONS -----
$warehouseIds = $pdo->query("SELECT id FROM stations WHERE type = 'main_stock'")->fetchAll(PDO::FETCH_COLUMN);
$whCount = count($warehouseIds);

// Helper: generate named placeholders for warehouse IDs (e.g., :wh0, :wh1, ...)
$whNamed = [];
$whParams = [];
foreach ($warehouseIds as $i => $id) {
    $key = "wh{$i}";
    $whNamed[] = ":{$key}";
    $whParams[$key] = $id;
}

// NOT IN clause for CWS queries (exclude warehouses)
$notInClause = $whCount ? " AND station_id NOT IN (" . implode(',', $whNamed) . ")" : "";
// IN clause for warehouse-only queries
$inClause = $whCount ? " AND station_id IN (" . implode(',', $whNamed) . ")" : " AND 1=0"; // if no warehouse, return empty

// ----- CWS STOCK IN/OUT (excludes warehouse) -----
$cwsInQuery = "SELECT COALESCE(SUM(quantity_kg),0) FROM stock_transactions
               WHERE transaction_type IN ('production','transfer_in')
                 AND date BETWEEN :start AND :end
                 $notInClause";
$cwsParamsIn = array_merge(['start' => $yearStart, 'end' => $yearEnd], $whParams);
if ($role === 'user') {
    $cwsInQuery .= " AND station_id = :station";
    $cwsParamsIn['station'] = $stationId;
}
$stmt = $pdo->prepare($cwsInQuery);
$stmt->execute($cwsParamsIn);
$stats['cws_stock_in_kg'] = $stmt->fetchColumn();

$cwsOutQuery = "SELECT COALESCE(SUM(ABS(quantity_kg)),0) FROM stock_transactions
                WHERE transaction_type IN ('sale','transfer_out')
                  AND date BETWEEN :start AND :end
                  $notInClause";
$cwsParamsOut = array_merge(['start' => $yearStart, 'end' => $yearEnd], $whParams);
if ($role === 'user') {
    $cwsOutQuery .= " AND station_id = :station";
    $cwsParamsOut['station'] = $stationId;
}
$stmt = $pdo->prepare($cwsOutQuery);
$stmt->execute($cwsParamsOut);
$stats['cws_stock_out_kg'] = $stmt->fetchColumn();
$stats['cws_balance_kg'] = $stats['cws_stock_in_kg'] - $stats['cws_stock_out_kg'];

// ----- WAREHOUSE STOCK IN/OUT (admin only) -----
if ($role === 'admin') {
    $whInQuery = "SELECT COALESCE(SUM(quantity_kg),0) FROM stock_transactions
                  WHERE transaction_type IN ('production','transfer_in')
                    AND date BETWEEN :start AND :end
                    $inClause";
    $stmt = $pdo->prepare($whInQuery);
    $stmt->execute(array_merge(['start' => $yearStart, 'end' => $yearEnd], $whParams));
    $stats['warehouse_stock_in_kg'] = $stmt->fetchColumn();

    $whOutQuery = "SELECT COALESCE(SUM(ABS(quantity_kg)),0) FROM stock_transactions
                   WHERE transaction_type IN ('sale','transfer_out')
                     AND date BETWEEN :start AND :end
                     $inClause";
    $stmt = $pdo->prepare($whOutQuery);
    $stmt->execute(array_merge(['start' => $yearStart, 'end' => $yearEnd], $whParams));
    $stats['warehouse_stock_out_kg'] = $stmt->fetchColumn();
    $stats['warehouse_balance_kg'] = $stats['warehouse_stock_in_kg'] - $stats['warehouse_stock_out_kg'];
} else {
    $stats['warehouse_stock_in_kg'] = $stats['warehouse_stock_out_kg'] = $stats['warehouse_balance_kg'] = 0;
}

// Cherry today (always today, no year filter)
$cherryQuery = "SELECT COALESCE(SUM(cherry_weight_kg),0) FROM cherries_received WHERE date = CURDATE()";
$paramsCherry = [];
if ($role === 'user') {
    $cherryQuery .= " AND station_id = ?";
    $paramsCherry[] = $stationId;
}
$stmt = $pdo->prepare($cherryQuery);
$stmt->execute($paramsCherry);
$stats['cherry_today'] = $stmt->fetchColumn();

// Total cherry (year‑filtered, CWS only)
$cherryAllQuery = "SELECT COALESCE(SUM(cherry_weight_kg),0) FROM cherries_received
                   WHERE date BETWEEN :start AND :end
                   $notInClause";
$paramsCherryAll = array_merge(['start' => $yearStart, 'end' => $yearEnd], $whParams);
if ($role === 'user') {
    $cherryAllQuery .= " AND station_id = :station";
    $paramsCherryAll['station'] = $stationId;
}
$stmt = $pdo->prepare($cherryAllQuery);
$stmt->execute($paramsCherryAll);
$stats['cherry_all'] = $stmt->fetchColumn();

// Expected parchment (CWS only, year‑filtered)
$expectedParchQuery = "SELECT COALESCE(SUM(expected_parchment_kg),0) FROM cherries_received
                       WHERE date BETWEEN :start AND :end
                       $notInClause";
$paramsExp = array_merge(['start' => $yearStart, 'end' => $yearEnd], $whParams);
if ($role === 'user') {
    $expectedParchQuery .= " AND station_id = :station";
    $paramsExp['station'] = $stationId;
}
$stmt = $pdo->prepare($expectedParchQuery);
$stmt->execute($paramsExp);
$stats['expected_parchment'] = $stmt->fetchColumn();

// Sales (admin only, year‑filtered)
if ($role === 'admin') {
    $salesQuery = "SELECT COALESCE(SUM(total_selling_value),0) FROM sales WHERE date BETWEEN :start AND :end";
    $stmt = $pdo->prepare($salesQuery);
    $stmt->execute(['start' => $yearStart, 'end' => $yearEnd]);
    $stats['total_sales'] = $stmt->fetchColumn();
}

// Pending transfers (current)
$pendingQuery = "SELECT COUNT(*) FROM transfers WHERE status = 'pending'";
$paramsPending = [];
if ($role === 'user') {
    $pendingQuery .= " AND from_station_id = ?";
    $paramsPending[] = $stationId;
}
$stmt = $pdo->prepare($pendingQuery);
$stmt->execute($paramsPending);
$stats['pending_confirm'] = $stmt->fetchColumn();

// ----- PER‑STATION BALANCE (admin only, year‑filtered) -----
if ($role === 'admin') {
    $stmt = $pdo->prepare("
        SELECT s.name as station_name,
               COALESCE(SUM(CASE WHEN st.transaction_type IN ('production','transfer_in') THEN st.quantity_kg ELSE 0 END),0) as total_in,
               COALESCE(SUM(CASE WHEN st.transaction_type IN ('sale','transfer_out') THEN ABS(st.quantity_kg) ELSE 0 END),0) as total_out
        FROM stations s
        LEFT JOIN stock_transactions st ON s.id = st.station_id AND st.date BETWEEN :start AND :end
        GROUP BY s.id, s.name
        ORDER BY s.name
    ");
    $stmt->execute(['start' => $yearStart, 'end' => $yearEnd]);
    $stationBalance = $stmt->fetchAll();
} else {
    $stationBalance = [];
}

// ----- RECENT STOCK IN (production, year‑filtered) -----
$inRecentQuery = "SELECT p.id, p.quantity_kg, p.date, pt.name as grade, s.name as station_name
    FROM production p
    JOIN parchment_types pt ON p.parchment_type_id = pt.id
    JOIN stations s ON p.station_id = s.id
    WHERE p.date BETWEEN :start AND :end";
$paramsInRecent = ['start' => $yearStart, 'end' => $yearEnd];
if ($role === 'user') {
    $inRecentQuery .= " AND p.station_id = :station";
    $paramsInRecent['station'] = $stationId;
}
$stmt = $pdo->prepare($inRecentQuery . " ORDER BY p.created_at DESC LIMIT 8");
$stmt->execute($paramsInRecent);
$recentStockIn = $stmt->fetchAll();

// ----- RECENT TRANSFERS (year‑filtered) -----
$outRecentQuery = "SELECT t.transfer_date, t.quantity_kg, t.status, t.plate_number, t.driver_name,
                          pt.name as grade, fs.name as from_station, ts.name as to_station
                   FROM transfers t
                   JOIN parchment_types pt ON t.parchment_type_id = pt.id
                   JOIN stations fs ON t.from_station_id = fs.id
                   JOIN stations ts ON t.to_station_id = ts.id
                   WHERE t.transfer_date BETWEEN :start AND :end";
$paramsOutRecent = ['start' => $yearStart, 'end' => $yearEnd];
if ($role === 'user') {
    $outRecentQuery .= " AND (t.from_station_id = :station1 OR t.to_station_id = :station2)";
    $paramsOutRecent['station1'] = $stationId;
    $paramsOutRecent['station2'] = $stationId;
}
$stmt = $pdo->prepare($outRecentQuery . " ORDER BY t.created_at DESC LIMIT 6");
$stmt->execute($paramsOutRecent);
$recentDispatches = $stmt->fetchAll();

// ----- RECENT CHERRIES RECEIVED (year‑filtered) -----
$cherryRecentQuery = "SELECT c.id, c.date, c.cherry_weight_kg, c.expected_parchment_kg, 
                             pt.name as grade, s.name as station_name
                      FROM cherries_received c
                      JOIN parchment_types pt ON c.parchment_type_id = pt.id
                      JOIN stations s ON c.station_id = s.id
                      WHERE c.date BETWEEN :start AND :end";
$paramsCherryRecent = ['start' => $yearStart, 'end' => $yearEnd];
if ($role === 'user') {
    $cherryRecentQuery .= " AND c.station_id = :station";
    $paramsCherryRecent['station'] = $stationId;
}
$stmt = $pdo->prepare($cherryRecentQuery . " ORDER BY c.date DESC, c.id DESC LIMIT 8");
$stmt->execute($paramsCherryRecent);
$recentCherries = $stmt->fetchAll();



include 'header.php';
?>

<!-- Year Selector -->
<div class="card" style="margin-bottom:20px">
    <form method="GET" class="filters-bar" style="align-items:center">
        <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="white-space:nowrap;margin-right:8px">📅 Season</label>
            <select name="year" class="form-control" onchange="this.form.submit()">
                <?php for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y == $selectedYear ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <small style="color:var(--muted)">All data below is for the selected year. Cherry Today &amp; Pending are always current.</small>
    </form>
</div>

<!-- ===== ADMIN STATION CARDS ===== -->
<?php if ($role === 'admin'): ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">🏭</div>
            <div class="stat-value"><?= $stats['stations'] ?></div>
            <div class="stat-label">Total Stations</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">👥</div>
            <div class="stat-value"><?= $stats['users'] ?></div>
            <div class="stat-label">Active operators</div>
        </div>
        <?php foreach ($stationBalance as $sb): ?>
            <div class="stat-card">
                <div class="stat-icon">🏢</div>
                <div class="stat-value" style="font-size:1rem; font-family: 'Sora', sans-serif;"><?= htmlspecialchars($sb['station_name']) ?></div>
                <div style="display:flex; justify-content:space-between; margin-top:10px">
                    <div style="text-align:center">
                        <div style="color:var(--accent); font-weight:600"><?= number_format($sb['total_in'], 1) ?></div>
                        <div style="font-size:0.65rem;color:var(--muted)">IN kg</div>
                    </div>
                    <div style="text-align:center">
                        <div style="color:var(--warn); font-weight:600"><?= number_format($sb['total_out'], 1) ?></div>
                        <div style="font-size:0.65rem;color:var(--muted)">OUT kg</div>
                    </div>
                    <div style="text-align:center">
                        <?php $bal = $sb['total_in'] - $sb['total_out']; ?>
                        <div class="badge <?= $bal >= 0 ? 'badge-green' : 'badge-red' ?>" style="font-size:0.8rem">
                            <?= number_format($bal, 1) ?>
                        </div>
                        <div style="font-size:0.65rem;color:var(--muted)">BAL</div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">🏭</div>
            <div class="stat-value"><?= htmlspecialchars($stats['station_name']) ?></div>
            <div class="stat-label">Your CWS</div>
        </div>
    </div>
<?php endif; ?>

<!-- ===== CWS SUMMARY CARDS (excludes warehouse) ===== -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">📥</div>
        <div class="stat-value"><?= number_format($stats['cws_stock_in_kg'], 1) ?> kg</div>
        <div class="stat-label">CWS Stock In</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">📤</div>
        <div class="stat-value"><?= number_format($stats['cws_stock_out_kg'], 1) ?> kg</div>
        <div class="stat-label">CWS Stock Out</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">⚖️</div>
        <div class="stat-value"><?= number_format($stats['cws_balance_kg'], 1) ?> kg</div>
        <div class="stat-label">CWS Balance</div>
    </div>

    <!-- Warehouse cards (admin only, always visible) -->
    <?php if ($role === 'admin'): ?>
        <div class="stat-card">
            <div class="stat-icon">🏢</div>
            <div class="stat-value"><?= number_format($stats['warehouse_stock_in_kg'], 1) ?> kg</div>
            <div class="stat-label">Warehouse In</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">📤</div>
            <div class="stat-value"><?= number_format($stats['warehouse_stock_out_kg'], 1) ?> kg</div>
            <div class="stat-label">Warehouse Out</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">⚖️</div>
            <div class="stat-value"><?= number_format($stats['warehouse_balance_kg'], 1) ?> kg</div>
            <div class="stat-label">Warehouse Balance</div>
        </div>
    <?php endif; ?>
</div>

<!-- ===== OTHER GLOBAL CARDS ===== -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">🍒</div>
        <div class="stat-value"><?= number_format($stats['cherry_today'], 1) ?> kg</div>
        <div class="stat-label">Cherry Today</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">📦</div>
        <div class="stat-value"><?= number_format($stats['cherry_all'], 1) ?> kg</div>
        <div class="stat-label">Total Cherry (<?= $selectedYear ?>)</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">📈</div>
        <div class="stat-value"><?= number_format($stats['expected_parchment'], 1) ?> kg</div>
        <div class="stat-label">Expected Parchment (<?= $selectedYear ?>)</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">⏳</div>
        <div class="stat-value"><?= $stats['pending_confirm'] ?></div>
        <div class="stat-label">Pending Confirms</div>
    </div>
    <?php if ($role === 'admin'): ?>
        <div class="stat-card">
            <div class="stat-icon">💰</div>
            <div class="stat-value"><?= number_format($stats['total_sales'], 0) ?> RWF</div>
            <div class="stat-label">Total Sales (<?= $selectedYear ?>)</div>
        </div>
    <?php endif; ?>
</div>

<!-- ===== Recent Transfers & Production ===== -->
<div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px">
    <div class="card">
        <div class="card-header">
            <h5 class="card-title">🚛 Recent Transfers (<?= $selectedYear ?>)</h5>
            <a href="transfer.php" class="btn btn-secondary btn-sm">View All</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Date</th><th>Type</th><th>Qty</th><th>Plate</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recentDispatches as $d): ?>
                    <tr>
                        <td><?= $d['transfer_date'] ?></td>
                        <td><?= htmlspecialchars($d['grade']) ?></td>
                        <td><?= number_format($d['quantity_kg'], 2) ?> kg</td>
                        <td><code><?= htmlspecialchars($d['plate_number'] ?? '—') ?></code></td>
                        <td>
                            <?php
                            $statusClass = 'badge-gray';
                            if ($d['status'] == 'completed') $statusClass = 'badge-green';
                            elseif ($d['status'] == 'in_transit') $statusClass = 'badge-info';
                            elseif ($d['status'] == 'pending') $statusClass = 'badge-warn';
                            ?>
                            <span class="badge <?= $statusClass ?>"><?= ucfirst(str_replace('_', ' ', $d['status'])) ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recentDispatches)): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:30px">No transfers in <?= $selectedYear ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

    <div class="card">
        <div class="card-header">
            <h5 class="card-title">📥 Recent Production (<?= $selectedYear ?>)</h5>
            <a href="production.php" class="btn btn-secondary btn-sm">View All</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Station</th><th>Grade</th><th>Quantity</th><th>Date</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recentStockIn as $r): ?>
                    <tr>
                        <td><?= htmlspecialchars($r['station_name']) ?></td>
                        <td><?= htmlspecialchars($r['grade']) ?></td>
                        <td><?= number_format($r['quantity_kg'], 2) ?> kg</td>
                        <td><?= $r['date'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recentStockIn)): ?>
                    <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:30px">No production in <?= $selectedYear ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Recent Cherries Received -->
<div class="card">
    <div class="card-header">
        <h5 class="card-title">🍒 Recent Cherries Received (<?= $selectedYear ?>)</h5>
        <a href="cherries.php" class="btn btn-secondary btn-sm">View All</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Date</th><th>Station</th><th>Grade</th><th>Cherry Kg</th><th>Expected Parch. (kg)</th></tr>
            </thead>
            <tbody>
                <?php foreach ($recentCherries as $cr): ?>
                <tr>
                    <td><?= $cr['date'] ?></td>
                    <td><?= htmlspecialchars($cr['station_name']) ?></td>
                    <td><?= htmlspecialchars($cr['grade']) ?></td>
                    <td><?= number_format($cr['cherry_weight_kg'], 2) ?></td>
                    <td><?= number_format($cr['expected_parchment_kg'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($recentCherries)): ?>
                <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:30px">No cherry records in <?= $selectedYear ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<?php include 'footer.php'; ?>