<?php
session_start();

if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header('Location: login.php');
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, 'utf8mb4');

function solarExpenseEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$search = trim($_GET['search'] ?? '');
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');
$filters = [];
$params = [];
$types = '';

if ($search !== '') {
    $filters[] = '(expenses LIKE ? OR services LIKE ? OR payment_gateway LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}

$isValidDate = static function ($value) {
    if ($value === '') {
        return true;
    }
    $parsed = DateTime::createFromFormat('Y-m-d', $value);
    return $parsed && $parsed->format('Y-m-d') === $value;
};

if (!$isValidDate($startDate)) {
    $startDate = '';
}
if (!$isValidDate($endDate)) {
    $endDate = '';
}
if ($startDate !== '' && $endDate !== '') {
    $filters[] = '`date` BETWEEN ? AND ?';
    array_push($params, $startDate, $endDate);
    $types .= 'ss';
} elseif ($startDate !== '') {
    $filters[] = '`date` >= ?';
    $params[] = $startDate;
    $types .= 's';
} elseif ($endDate !== '') {
    $filters[] = '`date` <= ?';
    $params[] = $endDate;
    $types .= 's';
}

$sql = 'SELECT Id, expenses, services, amount, `date`, payment_gateway FROM tbl_solar_expenses';
if ($filters) {
    $sql .= ' WHERE ' . implode(' AND ', $filters);
}
$sql .= ' ORDER BY `date` DESC, Id DESC';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    die('Unable to load solar expenses.');
}
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$expenses = [];
$totalAmount = 0.0;
while ($row = $result->fetch_assoc()) {
    $expenses[] = $row;
    $totalAmount += (float)$row['amount'];
}
$stmt->close();

$status = $_SESSION['status'] ?? '';
unset($_SESSION['status']);
include 'header.php';
?>

<section id="solar-main-content">
    <section class="outer-wrapper">
        <div class="solar-view-table-page">
            <div class="solar-table-header">
                <h1>Solar Expenses</h1>
                <p>View recorded Solar Management expenses
                    <span class="record-count"><?= count($expenses); ?> Records</span>
                    <span class="record-count">Total: ₹<?= number_format($totalAmount, 2); ?></span>
                </p>
            </div>

            <?php if ($status !== ''): ?>
                <div class="alert alert-success" role="status"><?= solarExpenseEscape($status); ?></div>
            <?php endif; ?>

            <div class="solar-table-card">
                <div class="solar-table-top-section">
                    <form method="GET" class="table-search-wrapper">
                        <span class="table-search-icon" aria-hidden="true">🔍</span>
                        <input type="search" name="search" class="table-record-search" placeholder="Search expense, service or gateway" value="<?= solarExpenseEscape($search); ?>">
                        <input type="date" name="start_date" class="form-control date-filter-input" aria-label="Start date" value="<?= solarExpenseEscape($startDate); ?>">
                        <input type="date" name="end_date" class="form-control date-filter-input" aria-label="End date" value="<?= solarExpenseEscape($endDate); ?>">
                        <button type="submit" class="record-action-btn primary1">Search</button>
                        <a href="solar-view-expenses.php" class="record-action-btn">Reset</a>
                    </form>
                    <a href="solar-add-expenses.php" class="record-action-btn primary1">Add Expense</a>
                </div>

                <div class="actual-table-wrapper">
                    <table class="solar-actual-table">
                        <thead>
                            <tr>
                                <th>Sr. No.</th>
                                <th>Expense</th>
                                <th>Service</th>
                                <th>Date</th>
                                <th>Payment Gateway</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$expenses): ?>
                                <tr><td colspan="6">No Solar expenses found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($expenses as $index => $expense): ?>
                                    <tr>
                                        <td><?= $index + 1; ?></td>
                                        <td class="table-name-column"><?= solarExpenseEscape($expense['expenses']); ?></td>
                                        <td><?= solarExpenseEscape($expense['services']); ?></td>
                                        <td><?= solarExpenseEscape(date('d-m-Y', strtotime($expense['date']))); ?></td>
                                        <td><?= solarExpenseEscape($expense['payment_gateway']); ?></td>
                                        <td>₹ <?= number_format((float)$expense['amount'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</section>

</body>
</html>
<?php $conn->close(); ?>
