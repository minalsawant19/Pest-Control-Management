
<?php
session_start();

if (!isset($_SESSION['email'], $_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

function fail($msg) {
    die(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail("Invalid Request");
}

$inquiry_id = (int)($_POST['inquiry_id'] ?? 0);
$ref_no = trim($_POST['ref_no'] ?? '');
$date = trim($_POST['quotation_date'] ?? '');
$name = trim($_POST['client_name'] ?? '');
$phone = trim($_POST['client_phone'] ?? '');
$address = trim($_POST['client_address'] ?? '');
$email = trim($_POST['client_email'] ?? '');
$gstin = trim($_POST['customer_gstin'] ?? '');

if ($inquiry_id <= 0 || $ref_no === '' || $date === '' || $name === '') {
    fail("Required quotation details are missing.");
}

$itemNames = $_POST['item_name'] ?? [];
$hsn = $_POST['hsn_sac'] ?? [];
$qtys = $_POST['quantity'] ?? [];
$units = $_POST['unit'] ?? [];
$prices = $_POST['price_per_unit'] ?? [];
$rates = $_POST['gst_rate'] ?? [];

if (!is_array($itemNames) || count($itemNames) === 0) {
    fail("Please add at least one item.");
}

$items = [];
$subtotal = 0;
$totalGst = 0;
$grandTotal = 0;

foreach ($itemNames as $i => $itemName) {
    $itemName = trim($itemName);

    $qty = (float)($qtys[$i] ?? 0);
    $price = (float)($prices[$i] ?? 0);
    $rate = (float)($rates[$i] ?? 0);

    if ($itemName === '' || $qty <= 0 || $price < 0) {
        fail("Invalid item details in row " . ($i + 1));
    }

    if (!in_array($rate, [0, 5, 12, 18, 28], true) &&
        !in_array((string)$rate, ['0','5','12','18','28'], true)) {
        fail("Invalid GST rate in row " . ($i + 1));
    }

    $taxable = round($qty * $price, 2);
    $gst = round($taxable * $rate / 100, 2);
    $lineTotal = round($taxable + $gst, 2);

    $items[] = [
        'name' => $itemName,
        'hsn' => trim($hsn[$i] ?? ''),
        'qty' => $qty,
        'unit' => trim($units[$i] ?? ''),
        'price' => $price,
        'rate' => $rate,
        'taxable' => $taxable,
        'gst' => $gst,
        'total' => $lineTotal
    ];

    $subtotal += $taxable;
    $totalGst += $gst;
    $grandTotal += $lineTotal;
}

$subtotal = round($subtotal, 2);
$totalGst = round($totalGst, 2);
$grandTotal = round($grandTotal, 2);
$cgst = round($totalGst / 2, 2);
$sgst = round($totalGst - $cgst, 2);

mysqli_begin_transaction($conn);

try {
    $quotationType = 'quotation';
    $gstRate = 18;

    $stmt = mysqli_prepare($conn, "
        INSERT INTO tbl_solar_quotation
        (
            inquiry_id, ref_no, quotation_date,
            client_name, client_address, client_phone, client_email,
            customer_gstin, quotation_type,
            subtotal, total_amount,
            cgst_rate, sgst_rate, cgst_amount, sgst_amount
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt) throw new Exception(mysqli_error($conn));

    mysqli_stmt_bind_param(
        $stmt,
        "issssssssdddddd",
        $inquiry_id,
        $ref_no,
        $date,
        $name,
        $address,
        $phone,
        $email,
        $gstin,
        $quotationType,
        $subtotal,
        $grandTotal,
        $gstRate,
        $gstRate,
        $cgst,
        $sgst
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception(mysqli_stmt_error($stmt));
    }

    $quotation_id = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    $itemStmt = mysqli_prepare($conn, "
        INSERT INTO tbl_solar_quotation_items
        (
            quotation_id, item_name, hsn_sac,
            quantity, unit, price_per_unit,
            gst_rate, taxable_amount, gst_amount, total_amount
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$itemStmt) throw new Exception(mysqli_error($conn));

    foreach ($items as $item) {
        mysqli_stmt_bind_param(
            $itemStmt,
            "issdsddddd",
            $quotation_id,
            $item['name'],
            $item['hsn'],
            $item['qty'],
            $item['unit'],
            $item['price'],
            $item['rate'],
            $item['taxable'],
            $item['gst'],
            $item['total']
        );

        if (!mysqli_stmt_execute($itemStmt)) {
            throw new Exception(mysqli_stmt_error($itemStmt));
        }
    }

    mysqli_stmt_close($itemStmt);
    mysqli_commit($conn);

    header("Location: solar-generate-quotation.php?id=" . $quotation_id);
    exit();

} catch (Throwable $e) {
    mysqli_rollback($conn);
    fail("Quotation Save Error: " . $e->getMessage());
}
