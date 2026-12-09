<?php
session_start();

if (!isset($_SESSION['email'], $_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$inquiry_id = (int)($_GET['inquiry_id'] ?? 0);
if ($inquiry_id <= 0) die("Invalid Inquiry ID");

$stmt = mysqli_prepare($conn, "SELECT * FROM tbl_solar_inquiry WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $inquiry_id);
mysqli_stmt_execute($stmt);
$inq = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$inq) die("Solar Inquiry Not Found");

$last = mysqli_query($conn, "SELECT MAX(id) AS last_id FROM tbl_solar_quotation");
$lastRow = mysqli_fetch_assoc($last);
$ref_no = "ME-QTY-" . ((int)($lastRow['last_id'] ?? 0) + 29);

include 'header.php';
?>

<style>
.quotation-form-wrap{max-width:1150px;margin:25px auto;padding:20px}
.quotation-card{background:#fff;padding:25px;border:1px solid #ddd;border-radius:8px}
.quotation-card h2{margin:0 0 20px}
.q-row{display:grid;grid-template-columns:repeat(2,1fr);gap:15px;margin-bottom:15px}
.q-group label{display:block;font-weight:600;margin-bottom:6px}
.q-group input,.q-group textarea,.q-group select{width:100%;padding:10px;border:1px solid #ccc;border-radius:4px}
.q-table{width:100%;border-collapse:collapse;margin-top:12px}
.q-table th,.q-table td{border:1px solid #ccc;padding:8px;text-align:left}
.q-table input{width:100%;min-width:65px;padding:7px;border:1px solid #ddd}
.q-btn{padding:10px 18px;border:0;border-radius:4px;cursor:pointer}
.q-add{background:#333;color:#fff}
.q-save{background:#176b36;color:#fff;margin-top:20px}
.q-remove{background:#a92323;color:#fff}
.q-total{text-align:right;font-weight:bold;margin-top:15px}
@media(max-width:700px){.q-row{grid-template-columns:1fr}.q-table-wrap{overflow-x:auto}}
</style>

<div class="quotation-form-wrap">
<div class="quotation-card">
<h2>Add Solar Quotation</h2>

<form action="solar-save-quotation.php" method="POST" id="quotationForm">
<input type="hidden" name="inquiry_id" value="<?= $inquiry_id ?>">

<div class="q-row">
    <div class="q-group">
        <label>Quotation Number</label>
        <input name="ref_no" value="<?= e($ref_no) ?>" readonly>
    </div>
    <div class="q-group">
        <label>Quotation Date</label>
        <input type="date" name="quotation_date" value="<?= date('Y-m-d') ?>" required>
    </div>
</div>

<div class="q-row">
    <div class="q-group">
        <label>Customer Name</label>
        <input name="client_name" value="<?= e($inq['name'] ?? '') ?>" required>
    </div>
    <div class="q-group">
        <label>Contact Number</label>
        <input name="client_phone" value="<?= e($inq['phone'] ?? '') ?>">
    </div>
</div>

<div class="q-row">
    <div class="q-group">
        <label>Customer Address</label>
        <textarea name="client_address" rows="3"><?= e($inq['address'] ?? '') ?></textarea>
    </div>
    <div class="q-group">
        <label>Email</label>
        <input type="email" name="client_email" value="<?= e($inq['email'] ?? '') ?>">
        <label style="margin-top:10px">Customer GSTIN</label>
        <input name="customer_gstin" maxlength="20">
    </div>
</div>

<hr>
<h3>Product / Item Details</h3>

<div class="q-table-wrap">
<table class="q-table" id="itemsTable">
<thead>
<tr>
    <th>Item Name</th>
    <th>HSN/SAC</th>
    <th>Qty</th>
    <th>Unit</th>
    <th>Price / Unit</th>
    <th>GST %</th>
    <th>Taxable Amount</th>
    <th>Action</th>
</tr>
</thead>
<tbody id="itemRows">
<tr>
    <td><input name="item_name[]" required placeholder="Solar panel"></td>
    <td><input name="hsn_sac[]" placeholder="HSN"></td>
    <td><input type="number" name="quantity[]" value="1" min="0.01" step="0.01" required oninput="calculateTotal()"></td>
    <td><input name="unit[]" placeholder="Nos / Kw"></td>
    <td><input type="number" name="price_per_unit[]" value="0" min="0" step="0.01" required oninput="calculateTotal()"></td>
    <td>
        <select name="gst_rate[]" onchange="calculateTotal()">
            <option value="0">0%</option>
            <option value="5" selected>5%</option>
            <option value="12">12%</option>
            <option value="18">18%</option>
            <option value="28">28%</option>
        </select>
    </td>
    <td class="line-total">0.00</td>
    <td><button type="button" class="q-btn q-remove" onclick="removeRow(this)">X</button></td>
</tr>
</tbody>
</table>
</div>

<button type="button" class="q-btn q-add" onclick="addRow()">+ Add Item</button>

<div class="q-total">
    <p>Taxable Subtotal: ₹ <span id="subtotal">0.00</span></p>
    <p>CGST: ₹ <span id="cgst">0.00</span></p>
    <p>SGST: ₹ <span id="sgst">0.00</span></p>
    <h3>Grand Total: ₹ <span id="grandTotal">0.00</span></h3>
</div>

<button type="submit" class="q-btn q-save">Save & Generate Quotation</button>
</form>
</div>
</div>

<script>
function addRow() {
    const row = document.querySelector('#itemRows tr').cloneNode(true);
    row.querySelectorAll('input').forEach(input => {
        if (input.name === 'quantity[]') input.value = '1';
        else input.value = '';
    });
    row.querySelector('select').value = '5';
    row.querySelector('.line-total').textContent = '0.00';
    document.getElementById('itemRows').appendChild(row);
    calculateTotal();
}

function removeRow(btn) {
    const rows = document.querySelectorAll('#itemRows tr');
    if (rows.length === 1) {
        alert('At least one item is required.');
        return;
    }
    btn.closest('tr').remove();
    calculateTotal();
}

function calculateTotal() {
    let subtotal = 0, totalGst = 0;

    document.querySelectorAll('#itemRows tr').forEach(row => {
        const qty = parseFloat(row.querySelector('[name="quantity[]"]').value) || 0;
        const price = parseFloat(row.querySelector('[name="price_per_unit[]"]').value) || 0;
        const rate = parseFloat(row.querySelector('[name="gst_rate[]"]').value) || 0;

        const taxable = qty * price;
        const gst = taxable * rate / 100;

        subtotal += taxable;
        totalGst += gst;
        row.querySelector('.line-total').textContent = taxable.toFixed(2);
    });

    document.getElementById('subtotal').textContent = subtotal.toFixed(2);
    document.getElementById('cgst').textContent = (totalGst / 2).toFixed(2);
    document.getElementById('sgst').textContent = (totalGst / 2).toFixed(2);
    document.getElementById('grandTotal').textContent = (subtotal + totalGst).toFixed(2);
}

document.getElementById('quotationForm').addEventListener('submit', function(e) {
    if (!document.querySelector('[name="item_name[]"]').value.trim()) {
        e.preventDefault();
        alert('Please enter item name.');
    }
});

calculateTotal();
</script>
