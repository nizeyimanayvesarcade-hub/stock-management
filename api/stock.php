<?php require_once 'config.php';
if(!isLoggedIn()) redirect('index.php');
include 'header.php';
$stationId = $_SESSION['station_id'];
$role = $_SESSION['role'];

// Current stock balances
$query = "SELECT s.name as station_name, pt.name as grade_name, 
          COALESCE(SUM(st.quantity_kg),0) as balance
          FROM stock_transactions st
          JOIN stations s ON st.station_id = s.id
          JOIN parchment_types pt ON st.parchment_type_id = pt.id";
$params = [];
if($role === 'user') {
    $query .= " WHERE st.station_id = ?";
    $params[] = $stationId;
}
$query .= " GROUP BY st.station_id, st.parchment_type_id, s.name, pt.name";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$balances = $stmt->fetchAll();

// Transaction history (filterable)
$transactions = []; // fetch with joins, filter by date/station/type
?>
<h2>Stock Balances</h2>
<table class="table table-bordered">
<tr><th>Station</th><th>Parchment Grade</th><th>Available Kg</th></tr>
<?php foreach($balances as $b): ?>
<tr><td><?= $b['station_name'] ?></td><td><?= $b['grade_name'] ?></td><td><?= $b['balance'] ?></td></tr>
<?php endforeach; ?>
</table>

<h3>Transaction History</h3>
<!-- show table with date, station, grade, qty, type, user, notes -->
<?php include 'footer.php'; ?>