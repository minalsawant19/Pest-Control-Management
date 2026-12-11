<?php
session_start();

if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header('Location: login.php');
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, 'utf8mb4');

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$client_id = (int)($_GET['client_id'] ?? 0);
$group_id  = (int)($_GET['group_id'] ?? 0);
$edit_mode = isset($_GET['edit']) && $_GET['edit'] == '1';

if ($client_id <= 0) {
    die('Client ID missing');
}

/* ================= FETCH SOLAR CLIENT ================= */

$stmt = mysqli_prepare($conn, "
    SELECT c.*, v.vendor_name, v.phone AS vendor_phone,
           v.email AS vendor_email, v.address AS vendor_address
    FROM tbl_solar_client c
    LEFT JOIN tbl_solar_vendor v ON c.vendor_id = v.id
    WHERE c.id = ?
    LIMIT 1
");

if (!$stmt) {
    die(mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, 'i', $client_id);
mysqli_stmt_execute($stmt);
$clientResult = mysqli_stmt_get_result($stmt);
$client = mysqli_fetch_assoc($clientResult);
mysqli_stmt_close($stmt);

if (!$client) {
    die('Solar client not found');
}

$is_trader = strtolower(trim($client['added_by'] ?? '')) === 'trader';

$inquiry_id = (int)($client['inquiry_id'] ?? 0);

/* ================= EDIT INVOICE DATA ================= */

$invoice_items = [];
$gst_invoice_no = '';
$created_at = '';

if ($edit_mode) {

    $stmt = mysqli_prepare($conn, "
        SELECT *
        FROM tbl_solar_invoice
        WHERE client_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");

    mysqli_stmt_bind_param($stmt, 'i', $client_id);
    mysqli_stmt_execute($stmt);
    $invoiceResult = mysqli_stmt_get_result($stmt);
    $invoiceFirst = mysqli_fetch_assoc($invoiceResult);
    mysqli_stmt_close($stmt);

    if ($invoiceFirst) {

        $gst_invoice_no = $invoiceFirst['gst_invoice_no'];
        $created_at = $invoiceFirst['created_at'];

        $stmt = mysqli_prepare($conn, "
            SELECT *
            FROM tbl_solar_invoice
            WHERE client_id = ? AND created_at = ?
            ORDER BY id ASC
        ");

        mysqli_stmt_bind_param($stmt, 'is', $client_id, $created_at);
        mysqli_stmt_execute($stmt);
        $itemsResult = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($itemsResult)) {
            $invoice_items[] = $row;
        }

        mysqli_stmt_close($stmt);
    }
}

/* ================= TRADER ITEMS ================= */

$form_items = [];

if (!empty($invoice_items)) {

    foreach ($invoice_items as $item) {
        $form_items[] = [
            'item_name'      => $item['item_name'] ?? '',
            'hsn'            => $item['hsn'] ?? '',
            'qty'            => $item['qty'] ?? 1,
            'item_total'     => $item['item_total'] ?? '',
            'service_charge' => $item['service_charge'] ?? '',
            'gst_mode'       => $item['gst_mode'] ?? 'inclusive',
            'rate'           => $item['cgst_per'] + $item['sgst_per']
        ];
    }
} elseif ($is_trader) {

    $stmt = mysqli_prepare($conn, "
        SELECT *
        FROM tbl_solar_trading_history
        WHERE client_id = ? AND group_id = ?
        ORDER BY id ASC
    ");

    mysqli_stmt_bind_param($stmt, 'ii', $client_id, $group_id);
    mysqli_stmt_execute($stmt);
    $tradingResult = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($tradingResult)) {

        $form_items[] = [
            'item_name'      => $row['item_name'] ?? '',
            'hsn'            => $row['hsn_code'] ?? '',
            'qty'            => $row['qty'] ?? 1,
            'item_total'     => $row['amount'] ?? '',
            'service_charge' => $row['amount'] ?? '',
            'gst_mode'       => $row['gst_type'] ?? 'inclusive',
            'rate'           => $row['gst_rate'] ?? 18
        ];
    }

    mysqli_stmt_close($stmt);
}

if (empty($form_items)) {
    $form_items[] = [
        'item_name' => '',
        'hsn' => '',
        'qty' => 1,
        'item_total' => '',
        'service_charge' => '',
        'gst_mode' => 'inclusive',
        'rate' => 18
    ];
}

/* ================= HEADER ================= */

include 'header.php';
?>

<section id="solar-main-content">
    <section class="outer-wrapper">

        <div class="solar-reg-w3">
            <div class="solar-form-card">

                <div class="form-header">
                    <div class="form-card-title">
                        <span class="form-header-icon">☀️</span>
                        <div>
                            <h2><?= $edit_mode ? 'Update' : 'Add' ?> Solar Invoice</h2>
                        </div>
                    </div>
                </div>

                <div style="padding:20px;">

                    <form action="solar-save-invoice.php" method="POST" target="_blank">

                        <input type="hidden" name="client_id" value="<?= $client_id ?>">
                        <input type="hidden" name="group_id" value="<?= $group_id ?>">
                        <input type="hidden" name="inquiry_id" value="<?= $inquiry_id ?>">
                        <input type="hidden" name="gst_invoice_no" value="<?= e($gst_invoice_no) ?>">
                        <input type="hidden" name="created_at" value="<?= e($created_at) ?>">
                        <input type="hidden" name="edit_mode" value="<?= $edit_mode ? 1 : 0 ?>">
                        <input type="hidden" name="is_trader" value="<?= $is_trader ? 1 : 0 ?>">

                        <!-- CLIENT DETAILS -->
                        <div class="text-heading">
                            <h3>Client Details</h3>
                        </div>
                        <div class="actual-form-row">

                            <div class="actual-form-group">
                                <label>Client Name</label>
                                <input type="text" value="<?= e($client['cust_name'] ?? '') ?>" readonly>
                            </div>

                            <div class="actual-form-group">
                                <label>Phone</label>
                                <input type="text" value="<?= e($client['cust_phone'] ?? '') ?>" readonly>
                            </div>



                        </div>

                        <div class="actual-form-row">

                            <div class="actual-form-group">
                                <label>Email</label>
                                <input type="text" value="<?= e($client['cust_email'] ?? '') ?>" readonly>
                            </div>

                            <div class="actual-form-group">
                                <label>Billing Address</label>
                                <textarea name="billing_address" rows="3"><?= e($client['billing_address'] ?? $client['cust_address'] ?? '') ?></textarea>
                            </div>

                        </div>


                        <div class="actual-form-group">
                            <label>Shipping Address</label>
                            <textarea name="shipping_address" rows="3"><?= e($client['shipping_address'] ?? $client['cust_address'] ?? '') ?></textarea>
                        </div>

                        <!-- VENDOR DETAILS -->

                        <?php if (!empty($client['vendor_name'])): ?>

                            <div class="text-heading">
                                <h3 class="solar-section-title">Vendor Details</h3>
                            </div>

                            <div class="actual-form-row">

                                <div class="actual-form-group">
                                    <label>Vendor Name</label>
                                    <input type="text" value="<?= e($client['vendor_name']) ?>" readonly>
                                </div>

                                <div class="actual-form-group">
                                    <label>Vendor Phone</label>
                                    <input type="text" value="<?= e($client['vendor_phone']) ?>" readonly>
                                </div>

                                <div class="actual-form-group">
                                    <label>Vendor Email</label>
                                    <input type="text" value="<?= e($client['vendor_email']) ?>" readonly>
                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- INVOICE DETAILS -->

                        <div class="text-heading">
                            <h3>Invoice Information</h3>
                        </div>

                        <div class="actual-form-row">

                            <div class="actual-form-group">
                                <label>Invoice Date</label>
                                <input type="date" name="invoice_date"
                                    value="<?= e($invoice_items[0]['invoice_date'] ?? date('Y-m-d')) ?>"
                                    required>
                            </div>

                            <div class="actual-form-group">
                                <label>Due Date</label>
                                <input type="date" name="due_date"
                                    value="<?= e($invoice_items[0]['due_date'] ?? date('Y-m-d')) ?>"
                                    required>
                            </div>

                            <div class="actual-form-group">
                                <label>GST Invoice Number</label>
                                <input type="text" value="<?= e($gst_invoice_no ?: 'Auto Generate') ?>" readonly>
                            </div>

                        </div>

                        <!-- ITEM DETAILS -->

                        <div class="text-heading">
                            <h3>Invoice Items</h3>
                        </div>

                        <div id="invoiceItems">

                            <?php foreach ($form_items as $index => $item): ?>

                                <div class="invoice-item-row" style="border:1px solid #ddd;padding:15px;margin-bottom:15px;border-radius:8px;">

                                    <div class="actual-form-row">

                                        <div class="actual-form-group">
                                            <label>Item / Service Name</label>
                                            <input type="text" name="item_name[]" class="item-name"
                                                value="<?= e($item['item_name']) ?>" required>
                                        </div>

                                        <div class="actual-form-group">
                                            <label>HSN / SAC</label>
                                            <input type="text" name="hsn[]"
                                                value="<?= e($item['hsn']) ?>">
                                        </div>

                                    </div>
                                    <div class="actual-form-row">

                                        <div class="actual-form-group">
                                            <label>Quantity</label>
                                            <input type="number" name="qty[]" class="qty"
                                                value="<?= e($item['qty']) ?>" min="1" step="1"
                                                oninput="calculateInvoice(this)" required>
                                        </div>

                                        <?php if (!$is_trader): ?>

                                            <div class="actual-form-group">
                                                <label>Item Amount</label>
                                                <input type="text" name="item_total[]" class="item-total"
                                                    value="<?= e($item['item_total']) ?>"
                                                    min="0" step="0.01"
                                                    oninput="calculateInvoice(this)" required>
                                            </div>

                                        <?php endif; ?>

                                        <?php if ($is_trader): ?>

                                        <div class="actual-form-group">
                                                <label>Rate / Unit</label>
                                                <input type="number" name="service_charge[]" class="service-charge"
                                                    value="<?= e($item['service_charge']) ?>"
                                                    min="0" step="0.01"
                                                    oninput="calculateInvoice(this)" required>
                                            </div>

                                            <?php endif; ?>

                                    </div>

                                    <?php if ($is_trader): ?>

                                        <div class="actual-form-row">

                                            <div class="actual-form-group">
                                                <label>GST Rate</label>
                                                <select name="gst_rate[]" class="gst-rate"
                                                    onchange="calculateInvoice(this)">

                                                    <option value="5"
                                                        <?= (float)$item['rate'] == 5 ? 'selected' : '' ?>>
                                                        5%
                                                    </option>

                                                    <option value="18"
                                                        <?= (float)$item['rate'] == 18 ? 'selected' : '' ?>>
                                                        18%
                                                    </option>

                                                </select>
                                            </div>

                                            <div class="actual-form-group">
                                                <label>GST Mode</label>
                                                <select name="gst_mode[]" class="gst-mode"
                                                    onchange="calculateInvoice(this)">
                                                    <option value="inclusive" <?= $item['gst_mode'] == 'inclusive' ? 'selected' : '' ?>>Inclusive</option>
                                                    <option value="exclusive" <?= $item['gst_mode'] == 'exclusive' ? 'selected' : '' ?>>Exclusive</option>
                                                </select>
                                            </div>

                                        </div>

                                    <?php else: ?>

                                        <div class="actual-form-row">

                                            <div class="actual-form-group">
                                                <label>GST Mode</label>
                                                <select name="gst_mode[]" class="gst-mode"
                                                    onchange="calculateInvoice(this)">
                                                    <option value="inclusive" <?= $item['gst_mode'] == 'inclusive' ? 'selected' : '' ?>>Inclusive</option>
                                                    <option value="exclusive" <?= $item['gst_mode'] == 'exclusive' ? 'selected' : '' ?>>Exclusive</option>
                                                </select>
                                            </div>

                                            <div class="actual-form-group">
                                                <label>GST Rate</label>
                                                <select name="gst_rate[]" class="gst-rate"
                                                    onchange="calculateInvoice(this)">
                                                    <option value="5" <?= (float)$item['rate'] == 5 ? 'selected' : '' ?>>5%</option>
                                                    <option value="18" <?= (float)$item['rate'] == 18 ? 'selected' : '' ?>>18%</option>
                                                </select>
                                            </div>

                                        </div>

                                    <?php endif; ?>

                                    <div class="actual-form-row">
                                        <div class="actual-form-group">
                                            <label>Taxable Amount</label>
                                            <input type="text" class="taxable-amount" readonly>
                                        </div>

                                        <div class="actual-form-group">
                                            <label>GST Amount</label>
                                            <input type="text" class="gst-amount" readonly>
                                        </div>

                                    </div>

                                    <div class="actual-form-group">
                                        <label>Total Amount</label>
                                        <input type="text" class="final-amount" readonly>
                                    </div>

                                    <button type="button" class="remove-item fabrication-quotaion-remove-row-btn"
                                        onclick="removeItem(this)">
                                        Remove Item
                                    </button>

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <button type="button" onclick="addItem()"
                            class="add-iten-button">
                            + Add More Item
                        </button>


                        <div class="actual-form-group">
                            <label>Grand Total</label>
                            <input type="text" id="grandTotal" value="0.00" readonly>
                        </div>


                        <div class="actual-form-row" style="display:flex; gap:15px; margin-top:20px;">
                            <button type="submit"
                                name="save_invoice"
                                class="from-submit-btn">
                                <?= $edit_mode ? 'Update Invoice' : 'Generate Invoice' ?>
                            </button>

                            <a href="solar-view-client-detail.php?client_id=<?= $client_id ?>"
                                class="form-cancel-btn">
                                Cancel
                            </a>
                        </div>

                    </form>
                </div>
            </div>
        </div>

    </section>
</section>

<style>

</style>

<script>
    function calculateInvoice(element) {

        const row = element.closest('.invoice-item-row');
        if (!row) return;

        const qty = parseFloat(row.querySelector('.qty')?.value) || 0;
        const gstRate = parseFloat(row.querySelector('.gst-rate')?.value) || 0;
        const mode = row.querySelector('.gst-mode')?.value || 'inclusive';

        let enteredAmount = 0;

        // Trader: quantity × service charge per unit
        const serviceInput = row.querySelector('.service-charge');

        if (serviceInput) {
            enteredAmount = qty * (parseFloat(serviceInput.value) || 0);
        } else {
            // Normal client: entered item amount
            enteredAmount = parseFloat(
                row.querySelector('.item-total')?.value
            ) || 0;
        }

        let taxable = enteredAmount;

        if (mode === 'inclusive') {
            taxable = enteredAmount / (1 + gstRate / 100);
        }

        const gst = taxable * gstRate / 100;
        const total = taxable + gst;

        row.querySelector('.taxable-amount').value = taxable.toFixed(2);
        row.querySelector('.gst-amount').value = gst.toFixed(2);
        row.querySelector('.final-amount').value = total.toFixed(2);

        calculateGrandTotal();
    }

    function calculateGrandTotal() {

        let total = 0;

        document.querySelectorAll('.final-amount').forEach(input => {
            total += parseFloat(input.value) || 0;
        });

        document.getElementById('grandTotal').value = total.toFixed(2);
    }

    function addItem() {

        const container = document.getElementById('invoiceItems');
        const firstRow = container.querySelector('.invoice-item-row');

        if (!firstRow) return;

        const newRow = firstRow.cloneNode(true);

        newRow.querySelectorAll('input').forEach(input => {

            if (input.classList.contains('qty')) {
                input.value = 1;
            } else {
                input.value = '';
            }
        });

        newRow.querySelectorAll('select').forEach(select => {

            if (select.classList.contains('gst-mode')) {
                select.value = 'inclusive';
            }

            if (select.classList.contains('gst-rate')) {
                select.value = '18';
            }
        });

        container.appendChild(newRow);

        calculateInvoice(newRow.querySelector('.qty'));
    }

    function removeItem(button) {

        const rows = document.querySelectorAll('.invoice-item-row');

        if (rows.length <= 1) {
            alert('At least one item is required');
            return;
        }

        button.closest('.invoice-item-row').remove();

        calculateGrandTotal();
    }

    document.querySelectorAll('.invoice-item-row').forEach(row => {
        calculateInvoice(row.querySelector('.qty'));
    });
</script>
</body>

</html>