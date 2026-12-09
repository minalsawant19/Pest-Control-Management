<?php
session_start();

/* =========================
   LOGIN CHECK
========================= */
if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================
   GET CLIENT AND GROUP ID
========================= */
$client_id = (int)($_GET['client_id'] ?? 0);
$group_id  = (int)($_GET['group_id'] ?? 0);

if ($client_id <= 0) {
    die("Invalid Client ID");
}

/* =========================
   CLIENT DETAILS
========================= */
$stmt = mysqli_prepare($conn, "
    SELECT id, cust_name
    FROM tbl_solar_client
    WHERE id = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $client_id);
mysqli_stmt_execute($stmt);

$client = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$client) {
    die("Client Not Found");
}

$is_edit = $group_id > 0;

$items = [];
$trading_date = date('Y-m-d');

/* =========================
   EDIT COMPLETE GROUP
========================= */
if ($is_edit) {

    $groupStmt = mysqli_prepare($conn, "
        SELECT id, trading_date
        FROM tbl_solar_trading_groups
        WHERE id = ? AND client_id = ?
        LIMIT 1
    ");

    mysqli_stmt_bind_param($groupStmt, "ii", $group_id, $client_id);
    mysqli_stmt_execute($groupStmt);

    $group = mysqli_fetch_assoc(mysqli_stmt_get_result($groupStmt));

    if (!$group) {
        die("Trading Group Not Found");
    }

    $trading_date = $group['trading_date'];

    $itemStmt = mysqli_prepare($conn, "
        SELECT *
        FROM tbl_solar_trading_history
        WHERE group_id = ? AND client_id = ?
        ORDER BY id ASC
    ");

    mysqli_stmt_bind_param($itemStmt, "ii", $group_id, $client_id);
    mysqli_stmt_execute($itemStmt);

    $result = mysqli_stmt_get_result($itemStmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }

    if (!$items) {
        die("No Items Found In This Group");
    }
} else {

    /* =========================
       NEW TRADING
    ========================= */
    $items[] = [
        'item_name' => '',
        'qty' => '',
        'hsn_code' => '',
        'amount' => '',
        'gst_rate' => 5,
        'gst_type' => 'exclusive',
        'description' => ''
    ];
}

include('header.php');
?>

<style>
    .stx-page {
        min-height: calc(100vh - 62px);
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 30px 18px 48px;
        background: #f0f8f2;
    }

    .stx-card {
        width: min(900px, 72%);
        overflow: hidden;
        border: 1px solid #dfeae2;
        border-radius: 18px;
        background: #d0e3d6;
        box-shadow: 0 14px 38px rgba(29, 57, 38, 0.09);
    }

    .stx-header {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 16px;
        min-height: 104px;
        padding: 22px 28px;
        background: linear-gradient(115deg, #177f3b, #229b4e);
        color: #fff;
    }

    .stx-header-icon {
        display: inline-flex;
        flex: 0 0 48px;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        border: 1px solid rgba(255, 255, 255, 0.32);
        border-radius: 13px;
        background: rgba(255, 255, 255, 0.14);
        font-size: 22px;
    }

    .stx-header-copy {
        min-width: 0;
    }

    .stx-title {
        margin: 0;
        color: #ffffff;
        font-size: clamp(21px, 2.6vw, 27px);
        font-weight: 750;
        line-height: 1.25;
        text-align: center;
    }

    .stx-subtitle {
        margin: 6px 0 0;
        color: rgba(255, 255, 255, 0.86);
        font-size: 13px;
        line-height: 1.45;
    }

    .stx-content {
        padding: clamp(15px, 2vw, 25px);
        background: #ffffff;
    }

    .stx-content .stx-meta-grid,
    .stx-content .stx-group-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
        margin: 0 0 8px;
    }

    .stx-content .stx-group-row {
        grid-template-columns: minmax(0, 1fr);
        max-width: calc(50% - 6px);
    }

    .stx-field {
        min-width: 0;
        margin: 0 0 10px;
        padding: 8px 10px;
        border: 1px solid #e3ebe5;
        border-radius: 10px;
        background: #f8fff8;
    }

    .stx-field label {
        display: block;
        margin: 0 0 7px;
        color: #4f6355;
        font-size: 12px;
        font-weight: 700;
    }

    .stx-field .stx-control {
        display: block;
        width: 100%;
        height: 41px;
        padding: 8px 11px;
        border: 1px solid #d5e0d8;
        border-radius: 8px;
        background: #fff;
        color: #26372b;
        font-size: 14px;
        box-shadow: none;
    }

    .stx-field textarea.stx-control {
        height: auto;
        min-height: 76px;
        resize: vertical;
        line-height: 1.45;
    }

    .stx-field .stx-control:focus {
        border-color: #278d49;
        outline: 0;
        box-shadow: 0 0 0 3px rgba(39, 141, 73, 0.12);
    }

    .stx-section-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        margin: 24px 0 13px;
        padding: 0 2px;
        border: 0;
        background: transparent !important;
        color: #1b6033;
        text-align: left;
    }

    .stx-section-heading h3 {
        margin: 0;
        color: #1b6033;
        font-size: 18px;
        font-weight: 750;
    }

    .stx-section-heading p {
        margin: 0;
        color: #758279;
        font-size: 12px;
        font-weight: 400;
    }

    .stx-item-card {
        width: 100%;
        margin: 0 0 14px;
        padding: 18px;
        border: 1px solid #dfe8e2;
        border-radius: 13px;
        background: #fff;
        box-shadow: 0 3px 12px rgba(34, 57, 41, 0.045);
    }

    .stx-item-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 2px 12px;
    }

    .stx-item-grid .stx-item-name,
    .stx-item-grid .stx-description {
        grid-column: 1 / -1;
    }

    .stx-item-totals {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-top: 3px;
    }

    .stx-item-total {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        min-width: 0;
        padding: 11px 13px;
        border: 1px solid #e4ebe5;
        border-radius: 9px;
        background: #f8faf8;
    }

    .stx-item-total>span {
        color: #66746a;
        font-size: 11px;
        font-weight: 650;
    }

    .stx-item-total strong {
        color: #304a37;
        font-size: 14px;
        white-space: nowrap;
    }

    .stx-item-grand-total {
        border-color: #d5e8d9;
        background: #f1f8f2;
    }

    .stx-item-grand-total strong {
        color: #1d7139;
    }

    .stx-item-footer {
        display: flex;
        justify-content: flex-end;
        margin-top: 12px;
    }

    .stx-remove {
        padding: 8px 12px !important;
        border: 1px solid #f0d5d5 !important;
        border-radius: 8px !important;
        background: #fff8f8 !important;
        color: #a33a3a !important;
        font-size: 12px !important;
        font-weight: 650;
        cursor: pointer;
    }

    .stx-remove:hover {
        background: #fceeee !important;
    }

    .stx-add-item {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: auto !important;
        height: 40px !important;
        margin: 0 !important;
        padding: 0 15px !important;
        border: 1px solid #cfe4d3 !important;
        border-radius: 8px !important;
        background: linear-gradient(135deg, #15803d, #16a34a) !important;
        color: #f7fffa !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        box-shadow: none !important;
    }

    .stx-add-item:hover {
        background: linear-gradient(135deg, #166534, #15803d) !important;
        cursor: pointer;
    }

    .stx-summary-card {
        width: 100%;
        margin: 0;
        padding: 16px;
        border: 1px solid #dfe8e2;
        border-radius: 13px;
        background: #fff;
        box-shadow: 0 4px 14px rgba(34, 57, 41, 0.05);
    }

    .stx-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .stx-summary-tile {
        display: flex;
        flex-direction: column;
        justify-content: center;
        min-height: 94px;
        margin: 0;
        padding: 14px 16px;
        border: 1px solid #e2eae4;
        border-radius: 10px;
        background: #f8faf8;
    }

    .stx-summary-tile label {
        margin: 0 0 8px;
        color: #69766d;
        font-size: 11px;
        font-weight: 650;
    }

    .stx-summary-tile h4 {
        margin: 0;
        color: #304a37;
        font-size: 22px;
        font-weight: 750;
    }

    .stx-summary-tile h4 .total-summary-values {
        font-size: inherit;
    }

    .stx-control[readonly] {
        background: #f1f4f2;
        color: #647168;
        cursor:not-allowed;
    }

    .stx-summary-grand-total {
        border-color: #267c40;
        background: #267c40;
    }

    .stx-summary-grand-total label,
    .stx-summary-grand-total h4 {
        color: #fff;
    }

    .stx-actions {
        display: flex;
        align-items: center;
        /* justify-content: flex-end; */
        gap: 18px;
        margin: 20px 0 0 !important;
    }

    .stx-actions .stx-save,
    .stx-actions .stx-cancel {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 48% !important;
        min-width: 165px;
        height: 42px !important;
        margin: 0 !important;
        padding: 0 16px !important;
        border-radius: 8px !important;
        font-size: 13px !important;
        text-decoration: none;
    }

    .stx-actions .stx-save {
        border: 0 !important;
        background: #218342 !important;
        color: #fff !important;
        font-weight: 700 !important;
        cursor: pointer;
        box-shadow: none !important;
    }

    .stx-actions .stx-save:hover {
        background: #196c35 !important;
    }

    .stx-actions .stx-cancel {
        border: 1px solid #d9e1db !important;
        background: #fff !important;
        color: #506056 !important;
    }

    .stx-actions .stx-cancel:hover {
        background: #f5f7f5 !important;
    }

    @media (max-width: 760px) {
        .stx-page {
            padding: 18px 10px 30px;
        }

        .stx-header {
            min-height: 88px;
            padding: 18px;
        }

        .stx-content {
            padding: 17px 14px;
        }

        .stx-item-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .stx-item-grid .stx-item-name,
        .stx-item-grid .stx-description {
            grid-column: 1 / -1;
        }

        .stx-content .stx-group-row {
            max-width: 100%;
        }
    }

    @media (max-width: 520px) {
        .stx-card {
            border-radius: 12px;
        }

        .stx-header {
            gap: 12px;
            padding: 16px 14px;
        }

        .stx-header-icon {
            width: 40px;
            height: 40px;
            flex-basis: 40px;
            font-size: 18px;
        }

        .stx-content {
            padding: 14px 11px;
        }

        .stx-content .stx-meta-grid,
        .stx-content .stx-group-row,
        .stx-item-grid,
        .stx-item-totals,
        .stx-summary-grid {
            grid-template-columns: 1fr;
        }

        .stx-section-heading {
            align-items: flex-start;
            flex-direction: column;
            gap: 4px;
        }

        .stx-item-card {
            padding: 13px 11px;
        }

        .stx-summary-card {
            padding: 11px;
        }

        .stx-summary-tile {
            min-height: 78px;
        }

        .stx-actions {
            align-items: stretch;
            flex-direction: column;
        }

        .stx-actions .stx-save,
        .stx-actions .stx-cancel {
            width: 100% !important;
        }
    }

    /* Responsive refinements: keep the existing desktop appearance */
    @media (min-width: 761px) and (max-width: 1100px) {
        .stx-page {
            padding: 24px 14px 36px;
        }

        .stx-card {
            width: min(900px, 96%);
        }

        .stx-content {
            padding: 22px;
        }

        .stx-item-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .stx-item-grid .stx-field:first-child,
        .stx-item-grid .stx-description {
            grid-column: 1 / -1;
        }

        .stx-actions {
            gap: 12px;
        }

        .stx-actions .stx-save,
        .stx-actions .stx-cancel {
            flex: 1 1 0;
            width: auto !important;
            min-width: 0;
        }
    }

    @media (max-width: 760px) {
        .stx-page {
            min-height: auto;
            align-items: flex-start;
            padding: 18px 10px 28px;
        }

        .stx-card {
            width: 100%;
        }

        .stx-content {
            padding: 18px 15px;
        }

        .stx-section-heading {
            align-items: flex-start;
            flex-direction: column;
            gap: 5px;
            margin-top: 20px;
        }

        .stx-item-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 10px;
        }

        .stx-item-grid .stx-field:first-child,
        .stx-item-grid .stx-description {
            grid-column: 1 / -1;
        }

        .stx-item-total {
            padding: 10px;
        }

        .stx-actions {
            justify-content: stretch;
            gap: 12px;
        }

        .stx-actions .stx-save,
        .stx-actions .stx-cancel {
            flex: 1 1 0;
            width: auto !important;
            min-width: 0;
        }
    }

    @media (max-width: 520px) {
        .stx-page {
            padding: 12px 8px 22px;
        }

        .stx-card {
            width: 100%;
            border-radius: 12px;
        }

        .stx-header {
            justify-content: flex-start;
            min-height: 76px;
            padding: 16px;
            text-align: left;
        }

        .stx-header-copy {
            width: 100%;
        }

        .stx-title {
            font-size: 20px;
            text-align: left;
            overflow-wrap: anywhere;
        }

        .stx-subtitle {
            font-size: 12px;
        }

        .stx-content {
            padding: 15px 12px;
        }

        .stx-content .stx-meta-grid,
        .stx-content .stx-group-row,
        .stx-item-grid,
        .stx-item-totals,
        .stx-summary-grid {
            grid-template-columns: minmax(0, 1fr);
            max-width: none;
            gap: 0;
        }

        .stx-item-grid .stx-field:first-child,
        .stx-item-grid .stx-description {
            grid-column: auto;
        }

        .stx-field {
            margin-bottom: 9px;
            padding: 10px;
        }

        .stx-field .stx-control {
            height: 43px;
            font-size: 16px;
        }

        .stx-field textarea.stx-control {
            min-height: 88px;
        }

        .stx-item-card {
            padding: 12px 10px;
        }

        .stx-item-totals {
            gap: 7px;
        }

        .stx-item-total {
            flex-direction: row;
            align-items: center;
            padding: 10px 12px;
        }

        .stx-summary-card {
            padding: 10px;
        }

        .stx-summary-grid {
            gap: 9px;
        }

        .stx-summary-tile {
            min-height: 76px;
            padding: 12px 14px;
        }

        .stx-actions {
            align-items: stretch;
            flex-direction: column;
            gap: 9px;
        }

        .stx-actions .stx-save,
        .stx-actions .stx-cancel {
            width: 100% !important;
            min-width: 0;
            min-height: 44px;
        }
    }
</style>

<section id="solar-main-content">
    <section class="outer-wrapper">
        <div class="stx-page">
            

           
<div class="stx-card">

    <!-- HEADER -->
    <div class="stx-header">
        <div class="stx-header-copy">
            <h2 class="stx-title">
                <?= $is_edit ? 'Edit Complete Trading Group' : 'Add Trading Details'; ?>
            </h2>
            <p class="stx-subtitle">
                Record each trading item and review the amount summary.
            </p>
        </div>
    </div>

    <div class="stx-content">

        <!-- FORM START -->
        <form action="solar-add-trading-code.php"
              method="POST"
              class="stx-editor-form">

            <!-- HIDDEN FIELDS -->
            <input type="hidden" name="client_id" value="<?= (int)$client_id; ?>">

            <?php if ($is_edit): ?>
                <input type="hidden" name="group_id" value="<?= (int)$group_id; ?>">
                <input type="hidden" name="update_trading_group" value="1">
            <?php else: ?>
                <input type="hidden" name="add_trading" value="1">
            <?php endif; ?>

            <!-- TRADING INFORMATION -->
            <div class="stx-section-heading stx-info-heading">
                <h3>Trading Information</h3>
                <p>Client and transaction details</p>
            </div>

            <div class="stx-meta-grid">

                <div class="stx-field">
                    <label>Client Name</label>
                    <input type="text"
                           class="stx-control"
                           value="<?= e($client['cust_name'] ?? ''); ?>"
                           readonly>
                </div>

                <div class="stx-field">
                    <label>
                        Trading Date <span class="text-danger">*</span>
                    </label>
                    <input type="date"
                           name="trading_date"
                           class="stx-control"
                           value="<?= e($trading_date ?? date('Y-m-d')); ?>"
                           required>
                </div>

            </div>

            <?php if ($is_edit): ?>
                <div class="stx-group-row">
                    <div class="stx-field">
                        <label>Trading Group ID</label>
                        <input type="text"
                               class="stx-control"
                               value="<?= (int)$group_id; ?>"
                               readonly>
                    </div>
                </div>
            <?php endif; ?>

            <!-- TRADING ITEMS -->
            <div class="stx-section-heading">
                <h3>Trading Items</h3>
                <p>Add each product or service as a separate line item.</p>
            </div>

            <div id="items-container">

                <?php foreach ($items as $item): ?>

                    <div class="item-row stx-item-card">

                        <div class="stx-item-grid">

                            <div class="stx-field">
                                <label>
                                    Item Name <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       name="item_name[]"
                                       class="stx-control"
                                       value="<?= e($item['item_name'] ?? ''); ?>"
                                       required>
                            </div>

                            <div class="stx-field">
                                <label>
                                    Quantity <span class="text-danger">*</span>
                                </label>
                                <input type="number"
                                       name="qty[]"
                                       class="stx-control qty"
                                       step="0.01"
                                       min="0.01"
                                       value="<?= e($item['qty'] ?? '1'); ?>"
                                       required>
                            </div>

                            <div class="stx-field">
                                <label>HSN Code</label>
                                <input type="text"
                                       name="hsn_code[]"
                                       class="stx-control"
                                       value="<?= e($item['hsn_code'] ?? ''); ?>">
                            </div>

                            <div class="stx-field">
                                <label>
                                    Amount Per Item <span class="text-danger">*</span>
                                </label>
                                <input type="number"
                                       name="amount[]"
                                       class="stx-control amount"
                                       step="0.01"
                                       min="0"
                                       value="<?= e($item['amount'] ?? ''); ?>"
                                       required>
                            </div>

                            <div class="stx-field">
                                <label>GST</label>
                                <select name="gst_rate[]"
                                        class="stx-control gst-rate">

                                    <option value="5"
                                        <?= (float)($item['gst_rate'] ?? 18) == 5 ? 'selected' : ''; ?>>
                                        5%
                                    </option>

                                    <option value="18"
                                        <?= (float)($item['gst_rate'] ?? 18) == 18 ? 'selected' : ''; ?>>
                                        18%
                                    </option>

                                </select>
                            </div>

                            <div class="stx-field">
                                <label>GST Type</label>
                                <select name="gst_type[]"
                                        class="stx-control gst-type">

                                    <option value="exclusive"
                                        <?= ($item['gst_type'] ?? 'exclusive') == 'exclusive' ? 'selected' : ''; ?>>
                                        Exclusive
                                    </option>

                                    <option value="inclusive"
                                        <?= ($item['gst_type'] ?? 'exclusive') == 'inclusive' ? 'selected' : ''; ?>>
                                        Inclusive
                                    </option>

                                </select>
                            </div>

                            <div class="stx-field stx-description">
                                <label>Description</label>
                                <textarea name="description[]"
                                          class="stx-control"
                                          rows="2"><?= e($item['description'] ?? ''); ?></textarea>
                            </div>

                        </div>

                        <!-- ITEM CALCULATION -->
                        <div class="stx-item-totals">

                            <div class="stx-item-total">
                                <span>Base Amount</span>
                                <strong>₹<span class="item-base">0.00</span></strong>
                            </div>

                            <div class="stx-item-total">
                                <span>GST Amount</span>
                                <strong>₹<span class="item-gst">0.00</span></strong>
                            </div>

                            <div class="stx-item-total stx-item-grand-total">
                                <span>Item Total</span>
                                <strong>₹<span class="item-total">0.00</span></strong>
                            </div>

                        </div>

                        <div class="stx-item-footer">
                            <button type="button"
                                    class="remove-item stx-remove">
                                <i class="bi bi-trash"></i>
                                Remove Item
                            </button>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- ADD ITEM -->
            <button type="button"
                    id="add-item"
                    class="stx-add-item">
                <i class="bi bi-plus-circle"></i>
                Add More Item
            </button>

            <!-- AMOUNT SUMMARY -->
            <div class="stx-section-heading">
                <h3>Amount Summary</h3>
                <p>Live totals across all trading items.</p>
            </div>

            <div class="stx-summary-card">

                <div class="stx-summary-grid">

                    <div class="stx-summary-tile">
                        <label>Base Amount</label>
                        <h4>
                            ₹<span id="base" class="total-summary-values">0.00</span>
                        </h4>
                    </div>

                    <div class="stx-summary-tile">
                        <label>GST Amount</label>
                        <h4>
                            ₹<span id="gst" class="total-summary-values">0.00</span>
                        </h4>
                    </div>

                    <div class="stx-summary-tile stx-summary-grand-total">
                        <label>Grand Total</label>
                        <h4>
                            ₹<span id="total" class="total-summary-values">0.00</span>
                        </h4>
                    </div>

                </div>

            </div>

            <!-- ACTION BUTTONS -->
            <div class="stx-actions">

                <button type="submit" class="stx-save">
                    <i class="bi bi-save"></i>
                    <?= $is_edit ? 'Update Complete Group' : 'Save Trading'; ?>
                </button>

                <a href="solar-view-trader-details.php?client_id=<?= (int)$client_id; ?>"
                   class="stx-cancel">
                    Cancel
                </a>

            </div>

        </form>
        <!-- FORM END -->



                </div>

            </div>

        </div>
    </section>
</section>

<script>
    const container = document.getElementById('items-container');
    const addButton = document.getElementById('add-item');

    /* =========================
       ADD MORE ITEM
    ========================= */
    addButton.addEventListener('click', function() {

        const first = container.querySelector('.item-row');
        const clone = first.cloneNode(true);

        clone.querySelectorAll('input, textarea').forEach(el => {
            el.value = '';
        });

        clone.querySelectorAll('select').forEach(el => {
            el.selectedIndex = 0;
        });

        clone.querySelector('.item-base').innerText = '0.00';
        clone.querySelector('.item-gst').innerText = '0.00';
        clone.querySelector('.item-total').innerText = '0.00';

        container.appendChild(clone);

        calculateTotal();

    });

    /* =========================
       REMOVE ITEM
    ========================= */
    container.addEventListener('click', function(e) {

        const button = e.target.closest('.remove-item');

        if (!button) return;

        const rows = container.querySelectorAll('.item-row');

        if (rows.length > 1) {

            button.closest('.item-row').remove();

            calculateTotal();

        } else {

            alert('At least one item is required.');

        }

    });

    /* =========================
       CALCULATE TOTAL
    ========================= */
    container.addEventListener('input', calculateTotal);
    container.addEventListener('change', calculateTotal);

    function calculateTotal() {

        let totalBase = 0;
        let totalGST = 0;
        let grandTotal = 0;

        container.querySelectorAll('.item-row').forEach(row => {

            let qty = parseFloat(row.querySelector('.qty').value) || 0;

            let amount = parseFloat(row.querySelector('.amount').value) || 0;

            let rate = parseFloat(row.querySelector('.gst-rate').value) || 0;

            let type = row.querySelector('.gst-type').value;

            let inputAmount = qty * amount;

            let base = 0;
            let gst = 0;
            let total = 0;

            if (type === 'inclusive') {

                total = inputAmount;

                base = total / (1 + rate / 100);

                gst = total - base;

            } else {

                base = inputAmount;

                gst = base * rate / 100;

                total = base + gst;

            }

            base = Math.round(base * 100) / 100;

            gst = Math.round(gst * 100) / 100;

            total = Math.round(total * 100) / 100;

            row.querySelector('.item-base').innerText = base.toFixed(2);

            row.querySelector('.item-gst').innerText = gst.toFixed(2);

            row.querySelector('.item-total').innerText = total.toFixed(2);

            totalBase += base;

            totalGST += gst;

            grandTotal += total;

        });

        document.getElementById('base').innerText = totalBase.toFixed(2);

        document.getElementById('gst').innerText = totalGST.toFixed(2);

        document.getElementById('total').innerText = grandTotal.toFixed(2);

    }

    calculateTotal();
</script>

<!-- FOOTER SCRIPTS -->
<script src="js/bootstrap.js"></script>
<script src="js/jquery.dcjqaccordion.2.7.js"></script>
<script src="js/scripts.js"></script>
<script src="js/jquery.slimscroll.js"></script>
<script src="js/jquery.nicescroll.js"></script>
<script src="js/jquery.scrollTo.js"></script>
<script src="js/search.js"></script>

</body>

</html>
