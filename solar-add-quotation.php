<?php
session_start();

if (!isset($_SESSION['email'], $_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

function e($v)
{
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

<section id="solar-main-content">
    <section class="outer-wrapper">
        <div class="solar-reg-w3">
            <div class="solar-form-card">
                <div class="form-header">
                    <div class="form-card-title">
                        <span class="form-header-icon">☀️</span>
                        <div>
                            <h2>Add Solar Quotation</h2>
                        </div>
                    </div>
                </div>

                <div style="padding:20px;">
                    <form action="solar-save-quotation.php" method="POST" id="quotationForm">
                        <input type="hidden" name="inquiry_id" value="<?= $inquiry_id ?>">

                        <div class="text-heading">
                            <h3>Customer Details</h3>
                        </div>
                        <div class="actual-form-row">
                            <div class="actual-form-group">
                                <label>Customer Name</label>
                                <input type="text" name="client_name" value="<?= e($inq['name'] ?? '') ?>" required>
                            </div>
                            <div class="actual-form-group">
                                <label>Contact Number</label>
                                <input type="text" name="client_phone" value="<?= e($inq['phone'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="actual-form-row">
                            <div class="actual-form-group">
                                <label>Email</label>
                                <input type="email" name="client_email" value="<?= e($inq['email'] ?? '') ?>">
                            </div>
                            <div class="actual-form-group">
                                <label>Customer GSTIN</label>
                                <input type="text" name="customer_gstin" maxlength="20">
                            </div>
                        </div>
                        <div class="actual-form-group">
                            <label>Customer Address</label>
                            <textarea name="client_address" rows="3"><?= e($inq['address'] ?? '') ?></textarea>
                        </div>

                        <div class="text-heading">
                            <h3>Quotation Information</h3>
                        </div>
                        <div class="actual-form-row">
                            <div class="actual-form-group">
                                <label>Quotation Number</label>
                                <input type="text" name="ref_no" value="<?= e($ref_no) ?>" readonly>
                            </div>
                            <div class="actual-form-group">
                                <label>Quotation Date</label>
                                <input type="date" name="quotation_date" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div class="text-heading">
                            <h3>Quotation Items</h3>
                        </div>
                        <div id="quotationItems">
                            <div class="invoice-item-row" style="border:1px solid #ddd;padding:15px;margin-bottom:15px;border-radius:8px;">
                                <div class="actual-form-row">
                                    <div class="actual-form-group">
                                        <label>Item / Service Name</label>
                                        <input type="text" name="item_name[]" class="item-name" required placeholder="Solar panel">
                                    </div>
                                    <div class="actual-form-group">
                                        <label>HSN / SAC</label>
                                        <input type="text" name="hsn_sac[]" placeholder="HSN / SAC">
                                    </div>
                                </div>
                                <div class="actual-form-row">
                                    <div class="actual-form-group">
                                        <label>Quantity</label>
                                        <input type="number" name="quantity[]" class="qty" value="1" min="0.01" step="0.01" required oninput="calculateTotal()">
                                    </div>
                                    <div class="actual-form-group">
                                        <label>Unit</label>
                                        <input type="text" name="unit[]" placeholder="Nos / Kw">
                                    </div>

                                </div>
                                <div class="actual-form-row">
                                    <div class="actual-form-group">
                                        <label>Price / Unit</label>
                                        <input type="number" name="price_per_unit[]" value="0" min="0" step="0.01" required oninput="calculateTotal()">
                                    </div>
                                    <div class="actual-form-group">
                                        <label>GST Rate</label>
                                        <select name="gst_rate[]" onchange="calculateTotal()">
                                            <option value="0">Select GST Rate</option>
                                            <option value="5" selected>5%</option>
                                            <!-- <option value="12">12%</option> -->
                                            <option value="18">18%</option>
                                            <!-- <option value="28">28%</option> -->
                                        </select>
                                    </div>
                                </div>


                                <div class="actual-form-group">
                                    <label>Taxable Amount (₹)</label>
                                    <input type="text" class="taxable-amount line-total" value="0.00" readonly>
                                </div>

                                <button type="button" class="remove-item fabrication-quotaion-remove-row-btn" onclick="removeRow(this)">
                                    Remove Item
                                </button>
                            </div>
                        </div>

                        <button type="button" onclick="addRow()" class="add-iten-button">
                            + Add More Item
                        </button>

                        <div class="text-heading">
                            <h3>Quotation Summary</h3>
                        </div>
                        <div class="actual-form-row">
                            <div class="actual-form-group">
                                <label>Taxable Subtotal (₹)</label>
                                <input type="text" id="subtotal" value="0.00" readonly>
                            </div>
                            <div class="actual-form-group">
                                <label>CGST (₹)</label>
                                <input type="text" id="cgst" value="0.00" readonly>
                            </div>
                            <div class="actual-form-group">
                                <label>SGST (₹)</label>
                                <input type="text" id="sgst" value="0.00" readonly>
                            </div>
                            <div class="actual-form-group">
                                <label>Grand Total (₹)</label>
                                <input type="text" id="grandTotal" value="0.00" readonly>
                            </div>
                        </div>

                        <div class="actual-form-row" style="display:flex;gap:15px;margin-top:20px;">
                            <button type="submit" class="from-submit-btn">Save &amp; Generate Quotation</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
</section>

<script>
    function addRow() {
        const container = document.getElementById('quotationItems');
        const firstRow = container.querySelector('.invoice-item-row');
        if (!firstRow) return;

        const newRow = firstRow.cloneNode(true);
        newRow.querySelectorAll('input').forEach(input => {
            if (input.classList.contains('qty')) input.value = '1';
            else if (input.classList.contains('line-total')) input.value = '0.00';
            else input.value = '';
        });
        newRow.querySelector('select[name="gst_rate[]"]').value = '5';
        container.appendChild(newRow);
        calculateTotal();
    }

    function removeRow(button) {
        const rows = document.querySelectorAll('#quotationItems .invoice-item-row');
        if (rows.length <= 1) {
            alert('At least one item is required.');
            return;
        }
        button.closest('.invoice-item-row').remove();
        calculateTotal();
    }

    function calculateTotal() {
        let subtotal = 0;
        let totalGst = 0;

        document.querySelectorAll('#quotationItems .invoice-item-row').forEach(row => {
            const qty = parseFloat(row.querySelector('[name="quantity[]"]').value) || 0;
            const price = parseFloat(row.querySelector('[name="price_per_unit[]"]').value) || 0;
            const rate = parseFloat(row.querySelector('[name="gst_rate[]"]').value) || 0;
            const taxable = qty * price;
            const gst = taxable * rate / 100;

            subtotal += taxable;
            totalGst += gst;
            row.querySelector('.line-total').value = taxable.toFixed(2);
        });

        document.getElementById('subtotal').value = subtotal.toFixed(2);
        document.getElementById('cgst').value = (totalGst / 2).toFixed(2);
        document.getElementById('sgst').value = (totalGst / 2).toFixed(2);
        document.getElementById('grandTotal').value = (subtotal + totalGst).toFixed(2);
    }

    calculateTotal();
</script>