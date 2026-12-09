<?php

session_start();

// =========================================================
// LOGIN CHECK
// =========================================================

if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {

    $_SESSION['msg'] = "You must log in first";

    header('Location: login.php');
    exit();
}

// =========================================================
// LOGOUT
// =========================================================

if (isset($_GET['logout'])) {

    session_destroy();

    header('Location: login.php');
    exit();
}

// =========================================================
// DATABASE
// =========================================================

require_once 'db_connect.php';

mysqli_set_charset($conn, "utf8mb4");

require __DIR__ . '/vendor/autoload.php';

use setasign\Fpdi\Fpdi;

// =========================================================
// ESCAPE FUNCTION
// =========================================================

function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// =========================================================
// FILTER VALUES
// =========================================================

$start_date = trim($_GET['start_date'] ?? '');
$end_date   = trim($_GET['end_date'] ?? '');
$cust_name  = trim($_GET['cust_name'] ?? '');

$filter_applied = (
    $start_date !== '' ||
    $end_date !== '' ||
    $cust_name !== ''
);

// =========================================================
// INVOICE QUERY FUNCTION
// NORMAL + SOLAR
// =========================================================

function getInvoiceQuery($conn, $start_date, $end_date, $cust_name)
{
    $sql = "

        SELECT *

        FROM (

            /* =====================================
               NORMAL INVOICE
            ===================================== */

            SELECT
                i.gst_invoice_no,
                i.client_id,
                i.cust_name,
                i.cust_phone,
                i.invoice_date,
                i.pdf_file,
                i.created_at,
                c.added_by,
                'normal' AS record_type

            FROM tbl_solar_invoice i

            LEFT JOIN tbl_solar_client c
                ON c.id = i.client_id
        

        ) AS invoices

        WHERE 1=1

    ";

    $params = [];
    $types = '';

    // START DATE

    if ($start_date !== '') {

        $sql .= " AND invoice_date >= ? ";

        $params[] = $start_date;
        $types .= 's';
    }

    // END DATE

    if ($end_date !== '') {

        $sql .= " AND invoice_date <= ? ";

        $params[] = $end_date;
        $types .= 's';
    }

    // CUSTOMER SEARCH

    if ($cust_name !== '') {

        $sql .= " AND cust_name LIKE ? ";

        $params[] = '%' . $cust_name . '%';
        $types .= 's';
    }

    $sql .= "
        ORDER BY CAST(gst_invoice_no AS UNSIGNED) DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        die("Invoice Query Prepare Failed: " . mysqli_error($conn));
    }

    if (!empty($params)) {

        mysqli_stmt_bind_param(
            $stmt,
            $types,
            ...$params
        );
    }

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    return $result;
}

// =========================================================
// PRINT / DOWNLOAD ALL INVOICES
// =========================================================

if (isset($_GET['action'])) {

    $action = $_GET['action'];

    if (!in_array($action, ['print', 'download'], true)) {
        die("Invalid Action");
    }

    $query_run = getInvoiceQuery(
        $conn,
        $start_date,
        $end_date,
        $cust_name
    );

    if ($query_run && mysqli_num_rows($query_run) > 0) {

        $pdf = new Fpdi();

        $pdf_added = false;

        while ($row = mysqli_fetch_assoc($query_run)) {

            $file = trim($row['pdf_file'] ?? '');

            if ($file !== '' && file_exists($file)) {

                $pageCount = $pdf->setSourceFile($file);

                for ($i = 1; $i <= $pageCount; $i++) {

                    $tplId = $pdf->importPage($i);

                    $size = $pdf->getTemplateSize($tplId);

                    $pdf->AddPage(
                        $size['orientation'],
                        [$size['width'], $size['height']]
                    );

                    $pdf->useTemplate($tplId);

                    $pdf_added = true;
                }
            }
        }

        if ($pdf_added) {

            $filename = 'all_invoices_' . date('Ymd_His') . '.pdf';

            if ($action === 'print') {

                $pdf->Output('I', $filename);

            } else {

                $pdf->Output('D', $filename);
            }

            exit();

        } else {

            die("No invoice PDF files available.");
        }

    } else {

        die("No Invoices Found");
    }
}

// =========================================================
// HEADER
// =========================================================

include 'header.php';


// =========================================================
// FETCH INVOICES
// =========================================================

$result = getInvoiceQuery(
    $conn,
    $start_date,
    $end_date,
    $cust_name
);

$total_records = $result ? mysqli_num_rows($result) : 0;

?>


<style>
.print-record-btn {
    display: inline-block;
    padding: 8px 15px;
    background-color: #d71111c4;
    color: #fff;
    text-decoration: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
}

.print-record-btn:hover {
    opacity: 0.85;
}

.download-record-btn{
    display: inline-block;
    padding: 8px 15px;
    background-color: #0c2db0;
    color: #fff;
    text-decoration: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
}

.download-record-btn:hover {
    opacity: 0.85;
}
</style>
<!-- =====================================================
     MAIN CONTENT
===================================================== -->

<section id="solar-main-content">

    <section class="outer-wrapper">

        <div class="solar-view-table-page">

            <!-- PAGE HEADER -->

            <div class="solar-table-header">

                <h1>📄 All Generated Invoices</h1>

                <p>
                    Showing all generated Normal and Solar invoices

                    <span class="record-count">
                        <?= $total_records; ?> Records
                    </span>
                </p>

            </div>


            <!-- MAIN CARD -->

            <div class="solar-table-card">

                <!-- TOP SECTION -->

                <div class="solar-table-top-section">

                    <!-- SEARCH AND FILTER -->

                    <form method="GET" class="table-search-wrapper">

                        <span class="table-search-icon">
                            🔍
                        </span>

                        <input
                            type="text"
                            name="cust_name"
                            id="txt_searchall"
                            class="table-record-search"
                            placeholder="Search customer name..."
                            value="<?= e($cust_name); ?>"
                            autocomplete="off"
                        >

                        <input
                            type="date"
                            name="start_date"
                            id="start_date"
                            value="<?= e($start_date); ?>"
                            class="date-filter-input"
                            title="Start Date"
                        >

                        <input
                            type="date"
                            name="end_date"
                            id="end_date"
                            value="<?= e($end_date); ?>"
                            class="date-filter-input"
                            title="End Date"
                        >

                        <button type="submit" class="record-action-btn primary1">
                            Search
                        </button>

                        <button
                            type="button"
                            class="record-action-btn"
                            onclick="resetDateFilters()">
                            Reset
                        </button>

                    </form>


                    <!-- PRINT / DOWNLOAD -->

                    <?php if ($filter_applied) { ?>

                        <div class="invoice-export-buttons">

                            <a
                                href="?<?= e(http_build_query(array_merge($_GET, ['action' => 'print']))); ?>"
                                class="print-record-btn primary1"
                                target="_blank"
                            >
                                🖨️ Print All
                            </a>

                            <a
                                href="?<?= e(http_build_query(array_merge($_GET, ['action' => 'download']))); ?>"
                                class="download-record-btn primary2"
                            >
                                ⬇️ Download All PDFs
                            </a>

                        </div>

                    <?php } ?>

                </div>


                <!-- TABLE -->

                <div
                    class="actual-table-wrapper"
                    id="scrollable-content"
                >

                    <table
                        class="solar-actual-table"
                        id="payments-table"
                    >

                        <thead>

                            <tr>

                                <th>SR. NO.</th>

                                <th>INVOICE NO.</th>

                                <th>CLIENT NAME</th>

                                <th>PHONE</th>

                                <th>INVOICE DATE</th>

                                <th>TYPE</th>

                                <th>ACTION</th>

                            </tr>

                        </thead>


                        <tbody>

                        <?php

                        $sr_no = 1;

                        if ($result && mysqli_num_rows($result) > 0) {

                            while ($row = mysqli_fetch_assoc($result)) {

                                $isSolar = (
                                    ($row['record_type'] ?? '') === 'solar'
                                );

                                $isTrader = (
                                    strtolower(trim($row['added_by'] ?? '')) === 'trader'
                                );

                                $client_id = (int)$row['client_id'];

                                $invoice_no = $row['gst_invoice_no'] ?? '';

                                $pdf_file = trim($row['pdf_file'] ?? '');

                                $invoice_date = '';

                                if (!empty($row['invoice_date'])) {

                                    $timestamp = strtotime($row['invoice_date']);

                                    if ($timestamp !== false) {

                                        $invoice_date = date(
                                            'd-m-Y',
                                            $timestamp
                                        );
                                    }
                                }

                                // =================================
                                // NORMAL / SOLAR PDF PAGE
                                // =================================

                                if ($isSolar) {

                                    $pdfPage = $isTrader
                                        ? 'solar-generate-trader-invoice.php'
                                        : 'solar-generate-invoice.php';

                                    $editPage = 'solar-add-invoice.php';

                                } else {

                                    $pdfPage = $isTrader
                                        ? 'solar-generate-trader-invoice.php'
                                        : 'solar-generate-invoice.php';

                                    $editPage = 'solar-add-invoice.php';
                                }

                                $pdfUrl = $pdfPage
                                    . '?client_id=' . $client_id
                                    . '&created_at=' . urlencode($row['created_at'] ?? '');

                                $pdfExists = (
                                    $pdf_file !== '' &&
                                    file_exists($pdf_file)
                                );

                        ?>

                            <tr class="data-row">

                                <td class="inquiry-sr">
                                    <?= $sr_no++; ?>
                                </td>


                                <td class="table-name-column">
                                    <?= e($invoice_no); ?>
                                </td>


                                <td class="table-name-column">
                                    <?= e($row['cust_name']); ?>
                                </td>


                                <td class="inquiry-phone">
                                    <?= e($row['cust_phone']); ?>
                                </td>


                                <td class="table-date-column">
                                    <?= e($invoice_date); ?>
                                </td>


                                <!-- INVOICE TYPE -->

                                <td>

                                    <?php if ($isSolar) { ?>

                                        <span class="invoice-type solar-type">
                                            Solar
                                        </span>

                                    <?php } elseif ($isTrader) { ?>

                                        <span class="invoice-type trader-type">
                                            Trader
                                        </span>

                                    <?php } else { ?>

                                        <span class="invoice-type normal-type">
                                            Normal
                                        </span>

                                    <?php } ?>

                                </td>


                                <!-- ACTION -->

                                <td class="table-action-cell">

                                    <button
                                        type="button"
                                        class="record-action-btn"
                                        onclick="toggleActions(this)"
                                    >
                                        Action
                                    </button>


                                    <div
                                        class="action-sub-buttons"
                                        style="display:none;"
                                    >

                                        <!-- VIEW PDF -->

                                        <?php if ($isSolar) { ?>

                                            <?php if ($pdfExists) { ?>

                                                <a
                                                    class="action-item primary2"
                                                    href="<?= e($pdf_file); ?>"
                                                    target="_blank"
                                                >
                                                    View PDF
                                                </a>

                                            <?php } else { ?>

                                                <a
                                                    class="action-item primary2"
                                                    href="<?= e($pdfUrl); ?>"
                                                    target="_blank"
                                                >
                                                    View PDF
                                                </a>

                                            <?php } ?>

                                        <?php } else { ?>

                                            <a
                                                class="action-item primary2"
                                                href="<?= e($pdfUrl); ?>"
                                                target="_blank"
                                            >
                                                View PDF
                                            </a>

                                        <?php } ?>


                                        <!-- EDIT INVOICE -->

                                        <a
                                            class="action-item primary1"
                                            href="<?= e($editPage); ?>?client_id=<?= $client_id; ?>&edit=1"
                                        >
                                            Edit Invoice
                                        </a>


                                        <?php if (!$isSolar) { ?>

                                            <!-- SEND NORMAL INVOICE -->

                                            <a
                                                class="action-item primary2"
                                                href="send-invoice-email.php?client_id=<?= $client_id; ?>&created_at=<?= urlencode($row['created_at'] ?? ''); ?>"
                                                onclick="return confirm('Send invoice to client email?');"
                                            >
                                                Send Invoice
                                            </a>


                                            <!-- DELETE NORMAL INVOICE -->

                                            <form
                                                method="POST"
                                                action="solar-save-invoice.php"
                                                onsubmit="return confirm('Are you sure you want to delete this invoice?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="client_id"
                                                    value="<?= $client_id; ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="created_at"
                                                    value="<?= e($row['created_at'] ?? ''); ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="action-item primary3"
                                                >
                                                    Delete
                                                </button>

                                            </form>

                                        <?php } ?>

                                    </div>

                                </td>

                            </tr>

                        <?php

                            }

                        } else {

                        ?>

                            <tr class="no-data-row">

                                <td colspan="7" class="no-inquiry">
                                    No Invoices Found.
                                </td>

                            </tr>

                        <?php } ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </section>

</section>


<!-- =====================================================
     PAGE CSS
===================================================== -->

<style>

.invoice-export-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 0px;
}

.invoice-type {
    display: inline-block;
    padding: 6px 13px;
    border-radius: 5px;
    font-size: 12px;
    font-weight: 600;
}

.solar-type {
    background: #fff3cd;
    color: #856404;
}

.trader-type {
    background: #d1ecf1;
    color: #0c5460;
}

.normal-type {
    background: #dbeafe;
    color: #1e40af;
}

.action-sub-buttons {
    flex-direction: column;
    gap: 7px;
    background: #fff;
    padding: 12px;
    border-radius: 8px;
    box-shadow: 0 4px 18px rgba(0,0,0,0.18);
    min-width: 155px;
    z-index: 99999;
    overflow-y: auto;
}

.action-sub-buttons form {
    margin: 0;
}

.action-item {
    display: block;
    width: 100%;
    text-align: center;
    padding: 9px 12px;
    border: none;
    border-radius: 5px;
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    box-sizing: border-box;
}

.action-item:hover {
    opacity: 0.85;
}

@media(max-width: 768px) {

    .invoice-export-buttons {
        margin-bottom: 15px;
    }

}

</style>


<!-- =====================================================
     ACTION MENU JAVASCRIPT
===================================================== -->

<script>

let activeActionMenu = null;


// =========================================
// TOGGLE ACTION MENU
// =========================================

function toggleActions(button) {

    const menu = button.parentElement.querySelector(
        '.action-sub-buttons'
    );

    if (activeActionMenu) {

        const sameMenu = (activeActionMenu === menu);

        closeActionMenu();

        if (sameMenu) {
            return;
        }
    }

    menu._originalParent = menu.parentElement;

    document.body.appendChild(menu);

    menu.style.display = 'flex';
    menu.style.visibility = 'hidden';
    menu.style.position = 'fixed';

    activeActionMenu = menu;

    const rect = button.getBoundingClientRect();

    const menuWidth = menu.offsetWidth;
    const menuHeight = menu.offsetHeight;

    const viewportWidth = window.innerWidth;
    const viewportHeight = window.innerHeight;

    // HORIZONTAL POSITION

    let left = rect.right - menuWidth;

    if (left < 10) {
        left = 10;
    }

    if (left + menuWidth > viewportWidth - 10) {
        left = viewportWidth - menuWidth - 10;
    }

    // VERTICAL POSITION

    const availableHeight = viewportHeight - rect.bottom - 15;

    menu.style.maxHeight = Math.max(100, availableHeight) + 'px';

    let top = rect.bottom + 7;

    if (top + Math.min(menuHeight, availableHeight) > viewportHeight) {

        top = Math.max(
            10,
            viewportHeight - Math.min(menuHeight, availableHeight) - 10
        );
    }

    menu.style.left = left + 'px';
    menu.style.top = top + 'px';

    menu.style.visibility = 'visible';
}


// =========================================
// CLOSE ACTION MENU
// =========================================

function closeActionMenu() {

    if (!activeActionMenu) {
        return;
    }

    const menu = activeActionMenu;

    if (menu._originalParent) {
        menu._originalParent.appendChild(menu);
    }

    menu.style.display = 'none';
    menu.style.visibility = '';
    menu.style.position = '';
    menu.style.left = '';
    menu.style.top = '';
    menu.style.maxHeight = '';

    activeActionMenu = null;
}


// =========================================
// OUTSIDE CLICK
// =========================================

document.addEventListener('click', function(event) {

    if (!activeActionMenu) {
        return;
    }

    if (
        !activeActionMenu.contains(event.target) &&
        !event.target.closest('.record-action-btn')
    ) {
        closeActionMenu();
    }

});


// =========================================
// ESC KEY
// =========================================

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {
        closeActionMenu();
    }

});


// =========================================
// CLOSE ON SCROLL
// =========================================
   
// window.addEventListener('scroll', function() {

//     closeActionMenu();

// }, true);


// =========================================
// CLOSE ON RESIZE
// =========================================

window.addEventListener('resize', function() {

    closeActionMenu();

});


// Reset date filters
    function resetDateFilters() {
  
        document.getElementById('start_date').value = '';
        document.getElementById('end_date').value = '';

        // Submit the form with cleared date filters
        document.querySelector('.table-search-wrapper').requestSubmit();

    }

// =========================================
    // CLOSE DROPDOWN  (Implemented Later)
    // =========================================

    function closeActionMenu() {

        if (!activeActionMenu) return;

        const menu = activeActionMenu;

        // Restore dropdown to original table cell
        menu._originalParent.appendChild(menu);

        menu.style.display = 'none';
        menu.style.visibility = '';

        menu.style.left = '';
        menu.style.top = '';

        activeActionMenu = null;
    }


    // =========================================
    // CLOSE ON OUTSIDE CLICK
    // =========================================

    document.addEventListener('click', function(event) {

        if (!activeActionMenu) return;

        if (
            !activeActionMenu.contains(event.target) &&
            !event.target.closest('.record-action-btn')
        ) {
            closeActionMenu();
        }

    });

    // =========================================
    // CLOSE DROPDOWN WHEN PAGE/TABLE SCROLLS
    // BUT ALLOW INTERNAL DROPDOWN SCROLLING
    // =========================================

    window.addEventListener('scroll', function(event) {

        if (!activeActionMenu) return;

        // Don't close when scrolling inside dropdown
        if (activeActionMenu.contains(event.target)) {
            return;
        }

        // Close when scrolling the page or table
        closeActionMenu();

    }, true);

    window.addEventListener('resize', closeActionMenu);

</script>


</body>
</html>
