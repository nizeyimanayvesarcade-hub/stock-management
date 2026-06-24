<?php
// Start output buffer immediately – must be the very first line
ob_start();

require_once 'config.php';
if (!isLoggedIn()) redirect('index.php');

$pageTitle = 'Reports';
$activeMenu = 'reports';
$role = $_SESSION['role'];
$userId = $_SESSION['user_id'];
$stationId = $_SESSION['station_id'] ?? null;

$stations = $pdo->query("SELECT id, name FROM stations ORDER BY name")->fetchAll();

// ------------------------------------------------------------
//  EXPORT HANDLER – must run before any HTML is sent
// ------------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] !== '') {
    // Clean any output that may have accidentally occurred
    ob_end_clean();

    $type   = $_GET['export'];           // 'excel' or 'pdf'
    $report = $_GET['report'] ?? 'stock_in';
    $from   = $_GET['from'] ?? date('Y-m-01');
    $to     = $_GET['to'] ?? date('Y-m-d');

    // Users are forced to their own station
    $filterStation = ($role === 'user') ? $stationId : ($_GET['station'] ?? '');

    

    // ---- Build the query ----
    if ($report === 'stock_in') {
        $query = "SELECT p.id AS batch_number, s.name AS station_name, pt.name AS parchment_type,
                         p.quantity_kg, p.date AS production_date, p.notes, u.full_name AS recorded_by
                  FROM production p
                  JOIN stations s ON p.station_id = s.id
                  JOIN parchment_types pt ON p.parchment_type_id = pt.id
                  JOIN users u ON p.user_id = u.id
                  WHERE p.date BETWEEN :from AND :to";
        $params = ['from' => $from, 'to' => $to];
        if ($filterStation) {
            $query .= " AND p.station_id = :station";
            $params['station'] = $filterStation;
        }
        $query .= " ORDER BY p.date DESC";
        $headers = ['Batch#', 'Station', 'Parchment Type', 'Qty (kg)', 'Production Date', 'Notes', 'Recorded By'];
        $columns = ['batch_number', 'station_name', 'parchment_type', 'quantity_kg', 'production_date', 'notes', 'recorded_by'];
        // Remove ID column (Batch# is the identifier – keep it for now; user didn't ask to remove it from stock in)
        $title = 'Stock In Report';
        $qtyCol = 'quantity_kg';
    } elseif ($report === 'stock_out') {
        $query = "SELECT so.id, so.date AS dispatch_date, s.name AS station_name, pt.name AS type_name,
                         ABS(so.quantity_kg) AS quantity_kg,
                         CASE WHEN so.transaction_type = 'sale' THEN sa.buyer_name ELSE ts.name END AS destination,
                         so.transaction_type AS dispatch_reason,
                         CASE WHEN so.transaction_type = 'transfer_out' THEN t.plate_number ELSE NULL END AS plate_number,
                         CASE WHEN so.transaction_type = 'transfer_out' THEN t.status ELSE NULL END AS driver_confirmed,
                         CASE WHEN so.transaction_type = 'sale' THEN so.unit_price ELSE NULL END AS selling_price,
                         CASE WHEN so.transaction_type = 'sale' THEN so.total_value ELSE NULL END AS total_amount,
                         u.full_name AS recorded_by
                  FROM stock_transactions so
                  JOIN stations s ON so.station_id = s.id
                  JOIN parchment_types pt ON so.parchment_type_id = pt.id
                  JOIN users u ON so.user_id = u.id
                  LEFT JOIN sales sa ON so.reference_id = sa.id AND so.transaction_type = 'sale'
                  LEFT JOIN transfers t ON so.reference_id = t.id AND so.transaction_type = 'transfer_out'
                  LEFT JOIN stations ts ON t.to_station_id = ts.id AND so.transaction_type = 'transfer_out'
                  WHERE so.date BETWEEN :from AND :to
                    AND so.transaction_type IN ('sale', 'transfer_out')";
        $params = ['from' => $from, 'to' => $to];
        if ($filterStation) {
            $query .= " AND so.station_id = :station";
            $params['station'] = $filterStation;
        }
        $query .= " ORDER BY so.date DESC";
        $headers = ['ID', 'Date', 'Station', 'Type', 'Qty (kg)', 'Destination', 'Reason', 'Plate', 'Confirmed', 'Price/kg', 'Total', 'Recorded By'];
        $columns = ['id', 'dispatch_date', 'station_name', 'type_name', 'quantity_kg', 'destination', 'dispatch_reason', 'plate_number', 'driver_confirmed', 'selling_price', 'total_amount', 'recorded_by'];
        array_shift($headers); // remove ID
        array_shift($columns); // remove id
        $title = 'Stock Out Report';
        $qtyCol = 'quantity_kg';
    } else { // cherry
        $query = "SELECT c.id, c.date AS received_date, s.name AS station_name, pt.name AS grade_name,
                         c.cherry_weight_kg, c.expected_parchment_kg, c.notes, u.full_name AS recorded_by
                  FROM cherries_received c
                  JOIN stations s ON c.station_id = s.id
                  JOIN parchment_types pt ON c.parchment_type_id = pt.id
                  JOIN users u ON c.user_id = u.id
                  WHERE c.date BETWEEN :from AND :to";
        $params = ['from' => $from, 'to' => $to];
        if ($filterStation) {
            $query .= " AND c.station_id = :station";
            $params['station'] = $filterStation;
        }
        $query .= " ORDER BY c.date DESC";
        $headers = ['ID', 'Date', 'Station', 'Grade', 'Cherry (kg)', 'Expected Parchment (kg)', 'Notes', 'Recorded By'];
        $columns = ['id', 'received_date', 'station_name', 'grade_name', 'cherry_weight_kg', 'expected_parchment_kg', 'notes', 'recorded_by'];
        array_shift($headers); // remove ID
        array_shift($columns); // remove id
        $title = 'Cherry Received Report';
        $qtyCol = 'cherry_weight_kg';
    }

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    $totalQty = array_sum(array_column($data, $qtyCol));

    // ==================== EXCEL EXPORT ====================
   if ($type === 'excel') {
    require_once 'vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    // Headers
    $col = 'A';
    foreach ($headers as $h) {
        $sheet->setCellValue($col.'1', $h);
        $col++;
    }
    // Data
    $row = 2;
    foreach ($data as $rowData) {
        $col = 'A';
        foreach ($columns as $c) {
            $val = $rowData[$c] ?? '';
            if ($c === 'driver_confirmed') $val = ($val === 'completed') ? 'Yes' : 'No';
            $sheet->setCellValue($col.$row, $val);
            $col++;
        }
        $row++;
    }
    // Total row
    $sheet->setCellValue('A'.$row, 'TOTAL');
    $sheet->setCellValue('B'.$row, $totalQty);
    
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$report.'_'.date('Ymd').'.xlsx"');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}
        // TOTAL row
        echo '<tr style="background:#f0f0f0;font-weight:bold">';
        echo '<td>TOTAL</td>';
        echo '<td>' . number_format($totalQty, 2) . '</td>';
        for ($i = 0; $i < count($headers) - 2; $i++) {
            echo '<td></td>';
        }
        echo '</tr>';
        echo '</table></body></html>';
        exit;
    }

    // ==================== PDF EXPORT ====================
    if ($type === 'pdf') {
        $fpdfPath = __DIR__ . '/fpdf.php';
        if (file_exists($fpdfPath)) {
            require_once $fpdfPath;
            $pdf = new FPDF('L');
            $pdf->AddPage();
            $pdf->SetFont('Arial', 'B', 14);
            $pdf->Cell(0, 10, $title, 0, 1, 'C');
            $pdf->SetFont('Arial', '', 9);
            $pdf->Cell(0, 6, 'Period: ' . $from . ' to ' . $to . ' | Generated: ' . date('Y-m-d H:i') . ' | By: ' . $_SESSION['username'], 0, 1, 'C');
            $pdf->Ln(4);
            $pdf->SetFont('Arial', 'B', 8);
            $numCols = count($headers);
            $totalWidth = 277;
            $defaultWidth = $totalWidth / $numCols;
            $colWidths = [];
            foreach ($headers as $i => $header) {
                $colWidths[$i] = $defaultWidth;
                $pdf->Cell($colWidths[$i], 7, $header, 1, 0, 'C');
            }
            $pdf->Ln();
            $pdf->SetFont('Arial', '', 7);
            foreach ($data as $row) {
                foreach ($columns as $i => $col) {
                    $value = $row[$col] ?? '';
                    if ($col === 'driver_confirmed') $value = ($value === 'completed') ? 'Yes' : 'No';
                    $pdf->Cell($colWidths[$i], 6, $value, 1, 0, 'C');
                }
                $pdf->Ln();
            }
            // TOTAL row
            $pdf->SetFont('Arial', 'B', 8);
            for ($i = 0; $i < $numCols; $i++) {
                if ($i === 0) {
                    $val = 'TOTAL';
                } elseif ($i === array_search($qtyCol, $columns)) {
                    $val = number_format($totalQty, 2) . ' kg';
                } else {
                    $val = '';
                }
                $pdf->Cell($colWidths[$i], 7, $val, 1, 0, 'C');
            }
            $pdf->Ln();
            $pdf->Output('D', $report . '_' . date('Ymd') . '.pdf');
            exit;
        } else {
            // Fallback: printable HTML
            ?>
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title><?= htmlspecialchars($title) ?></title>
                <style>
                    body { font-family: Arial, sans-serif; font-size: 11px; margin: 20px; }
                    h2 { color: #1a4a1a; margin-bottom: 4px; }
                    .info { color: #666; margin-bottom: 12px; font-size: 10px; }
                    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                    th { background: #1a4a1a; color: white; padding: 6px 8px; text-align: left; font-size: 10px; }
                    td { padding: 5px 8px; border-bottom: 1px solid #ddd; font-size: 10px; }
                    tr:nth-child(even) { background: #f9f9f9; }
                    .total-row { background: #e8f5e8; font-weight: bold; }
                    .footer { margin-top: 20px; font-size: 9px; color: #999; text-align: right; }
                    @media print { body { margin: 10px; } button { display: none; } }
                </style>
            </head>
            <body>
                <div style="display:flex;justify-content:space-between;align-items:start">
                    <div>
                        <h2><?= htmlspecialchars($title) ?></h2>
                        <div class="info">
                            Period: <?= htmlspecialchars($from) ?> to <?= htmlspecialchars($to) ?> |
                            Generated: <?= date('Y-m-d H:i') ?> |
                            By: <?= htmlspecialchars($_SESSION['username']) ?>
                        </div>
                    </div>
                    <button onclick="window.print()" style="padding:8px 16px;background:#28a745;color:#000;border:none;cursor:pointer;border-radius:6px;font-weight:bold">
                        🖨️ Print / Save PDF
                    </button>
                </div>
                <table>
                    <thead><tr><?php foreach ($headers as $h) echo '<th>' . htmlspecialchars($h) . '</th>'; ?></tr></thead>
                    <tbody>
                    <?php foreach ($data as $row): ?>
                    <tr>
                        <?php foreach ($columns as $col): ?>
                        <td>
                            <?php
                            $val = $row[$col] ?? '';
                            if ($col === 'driver_confirmed') echo ($val === 'completed') ? 'Yes' : 'No';
                            else echo htmlspecialchars($val);
                            ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td>TOTAL</td>
                        <td><?= number_format($totalQty, 2) ?> kg</td>
                        <?php for ($i = 0; $i < count($headers) - 2; $i++): ?>
                            <td></td>
                        <?php endfor; ?>
                    </tr>
                    </tbody>
                </table>
                <div class="footer">Coffee Stock Management System – <?= date('Y') ?></div>
            </body>
            </html>
            <?php
            exit;
        }
    }


// ============================================================
//  PAGE DISPLAY (normal mode)
// ============================================================
include 'header.php';
?>

<div class="card">
    <div class="card-header">
        <h5 class="card-title">Generate Report</h5>
    </div>
    <form method="GET" action="reports.php" id="reportForm" class="filters-bar">
        <input type="hidden" name="export" id="export_type" value="">

        <div class="form-group">
            <label class="form-label">Report Type</label>
            <select name="report" class="form-control">
                <option value="stock_in">Stock In</option>
                <option value="stock_out">Stock Out</option>
                <option value="cherry">Cherry Received</option>
            </select>
        </div>
        <?php if ($role === 'admin'): ?>
        <div class="form-group">
            <label class="form-label">Station</label>
            <select name="station" class="form-control">
                <option value="">All Stations</option>
                <?php foreach ($stations as $st): ?>
                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label class="form-label">From Date</label>
            <input type="date" name="from" class="form-control" value="<?= date('Y-m-01') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">To Date</label>
            <input type="date" name="to" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group" style="display:flex;gap:8px;align-items:flex-end">
            <button type="submit" class="btn btn-primary"
                    onclick="document.getElementById('export_type').value='excel'; return true;">
                📊 Export Excel
            </button>
            <button type="submit" class="btn btn-secondary"
                    onclick="document.getElementById('export_type').value='pdf'; return true;"
                    formtarget="_blank">
                📄 Export PDF
            </button>
        </div>
    </form>
</div>

<!-- All-Time Summary Table (Sales column hidden for users) -->
<?php
$summaryWhere = '';
$summaryParams = [];
if ($role === 'user') {
    $summaryWhere = " WHERE s.id = ?";
    $summaryParams[] = $stationId;
}

// Admin sees Sales, user does not – we'll conditionally build the query and table
$salesSelect = ($role === 'admin') ? ", COALESCE(sales.total_sales, 0) AS sales_rwf" : "";

$summaryQuery = "
    SELECT s.name AS station_name,
        COALESCE(cherry.total_cherry, 0) AS cherry_kg,
        COALESCE(cherry.expected_kg, 0) AS expected_kg,
        COALESCE(stock_in.total_in, 0) AS stock_in_kg,
        COALESCE(stock_out.total_out, 0) AS stock_out_kg
        $salesSelect
    FROM stations s
    LEFT JOIN (
        SELECT station_id,
               SUM(cherry_weight_kg) AS total_cherry,
               SUM(expected_parchment_kg) AS expected_kg
        FROM cherries_received
        GROUP BY station_id
    ) cherry ON s.id = cherry.station_id
    LEFT JOIN (
        SELECT station_id,
               SUM(quantity_kg) AS total_in
        FROM stock_transactions
        WHERE transaction_type IN ('production','transfer_in')
        GROUP BY station_id
    ) stock_in ON s.id = stock_in.station_id
    LEFT JOIN (
        SELECT station_id,
               SUM(ABS(quantity_kg)) AS total_out
        FROM stock_transactions
        WHERE transaction_type IN ('sale','transfer_out')
        GROUP BY station_id
    ) stock_out ON s.id = stock_out.station_id
    LEFT JOIN (
        SELECT station_id,
               SUM(total_selling_value) AS total_sales
        FROM sales
        GROUP BY station_id
    ) sales ON s.id = sales.station_id
    $summaryWhere
    ORDER BY s.name
";
$summaryStmt = $pdo->prepare($summaryQuery);
$summaryStmt->execute($summaryParams);
$summary = $summaryStmt->fetchAll();
?>
<div class="card" style="margin-top:20px">
    <div class="card-header">
        <h5 class="card-title">📊 Summary<?= $role === 'user' ? ' for Your Station' : ' by Station (All Time)' ?></h5>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Station</th>
                    <th>Cherry (kg)</th>
                    <th>Expected Parch. (kg)</th>
                    <th>Stock In (kg)</th>
                    <th>Stock Out (kg)</th>
                    <th>Balance (kg)</th>
                    <?php if ($role === 'admin'): ?>
                    <th>Sales (RWF)</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($summary as $s):
                $balance = $s['stock_in_kg'] - $s['stock_out_kg'];
            ?>
            <tr>
                <td><?= htmlspecialchars($s['station_name']) ?></td>
                <td><?= number_format($s['cherry_kg'], 2) ?></td>
                <td style="color:var(--info)"><?= number_format($s['expected_kg'], 2) ?></td>
                <td style="color:var(--accent)"><?= number_format($s['stock_in_kg'], 2) ?></td>
                <td style="color:var(--warn)"><?= number_format($s['stock_out_kg'], 2) ?></td>
                <td><span class="badge <?= $balance >= 0 ? 'badge-green' : 'badge-red' ?>"><?= number_format($balance, 2) ?></span></td>
                <?php if ($role === 'admin'): ?>
                <td style="color:var(--accent)"><?= number_format($s['sales_rwf'], 0) ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($summary)): ?>
                <tr><td colspan="<?= ($role === 'admin') ? 7 : 6 ?>" class="text-center" style="color:var(--muted);padding:30px">No stations found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
// Flush the buffered HTML of the page
ob_end_flush();
include 'footer.php';
?>