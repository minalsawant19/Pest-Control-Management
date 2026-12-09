<?php
use setasign\Fpdi\Fpdi;

session_start();

if (!isset($_SESSION['email'], $_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
require_once __DIR__ . '/vendor/autoload.php';

mysqli_set_charset($conn, "utf8mb4");

function pdfText($value) {
    $value = (string)($value ?? '');
    $value = iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $value);
    return $value === false ? '' : $value;
}

function money($value) {
    return number_format((float)$value, 2, '.', ',');
}

/* =====================================
   VALIDATE QUOTATION
===================================== */
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    die("Invalid quotation ID");
}

/* =====================================
   FETCH QUOTATION
===================================== */
$stmt = mysqli_prepare(
    $conn,
    "SELECT * FROM tbl_solar_quotation WHERE id = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$q = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$q) {
    die("Quotation not found");
}

/* =====================================
   FETCH ITEMS
===================================== */
$itemStmt = mysqli_prepare(
    $conn,
    "SELECT * FROM tbl_solar_quotation_items
     WHERE quotation_id = ?
     ORDER BY id ASC"
);

mysqli_stmt_bind_param($itemStmt, "i", $id);
mysqli_stmt_execute($itemStmt);

$itemResult = mysqli_stmt_get_result($itemStmt);

$items = [];
$taxSummary = [];

$subtotal = 0;
$totalGst = 0;
$grandTotal = 0;

while ($item = mysqli_fetch_assoc($itemResult)) {

    $items[] = $item;

    $taxable = (float)$item['taxable_amount'];
    $gst = (float)$item['gst_amount'];
    $total = (float)$item['total_amount'];

    $subtotal += $taxable;
    $totalGst += $gst;
    $grandTotal += $total;

    $rate = (string)$item['gst_rate'];

    if (!isset($taxSummary[$rate])) {
        $taxSummary[$rate] = [
            'taxable' => 0,
            'gst' => 0
        ];
    }

    $taxSummary[$rate]['taxable'] += $taxable;
    $taxSummary[$rate]['gst'] += $gst;
}

mysqli_stmt_close($itemStmt);

if (count($items) === 0) {
    die("No quotation items found.");
}

$subtotal = round($subtotal, 2);
$totalGst = round($totalGst, 2);
$grandTotal = round($grandTotal, 2);

$cgstTotal = round($totalGst / 2, 2);
$sgstTotal = round($totalGst - $cgstTotal, 2);

/* =====================================
   AMOUNT IN WORDS
===================================== */
function numberWords($number) {

    $ones = [
        '', 'One', 'Two', 'Three', 'Four', 'Five',
        'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen',
        'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen',
        'Nineteen'
    ];

    $tens = [
        '', '', 'Twenty', 'Thirty', 'Forty',
        'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'
    ];

    $convert = function($n) use (&$convert, $ones, $tens) {

        if ($n < 20) {
            return $ones[$n];
        }

        if ($n < 100) {
            return trim(
                $tens[(int)($n / 10)] . ' ' .
                $ones[$n % 10]
            );
        }

        if ($n < 1000) {
            return trim(
                $ones[(int)($n / 100)] . ' Hundred ' .
                $convert($n % 100)
            );
        }

        return '';
    };

    $number = (int)$number;

    if ($number === 0) {
        return 'Zero';
    }

    $parts = [];

    $crore = (int)($number / 10000000);
    $number %= 10000000;

    $lakh = (int)($number / 100000);
    $number %= 100000;

    $thousand = (int)($number / 1000);
    $number %= 1000;

    if ($crore) {
        $parts[] = $convert($crore) . ' Crore';
    }

    if ($lakh) {
        $parts[] = $convert($lakh) . ' Lakh';
    }

    if ($thousand) {
        $parts[] = $convert($thousand) . ' Thousand';
    }

    if ($number) {
        $parts[] = $convert($number);
    }

    return implode(' ', $parts);
}

$rupees = (int)floor($grandTotal);
$paise = (int)round(($grandTotal - $rupees) * 100);

$amountWords = numberWords($rupees) . ' Rupees';

if ($paise > 0) {
    $amountWords .= ' and ' . numberWords($paise) . ' Paise';
}

$amountWords .= ' Only';

/* =====================================
   LOAD YOUR SHUL LETTERHEAD PDF
===================================== */
$templatePath = __DIR__ .
    '/templates/ME-Blank-LetterHead.pdf';

if (!file_exists($templatePath)) {
    die("SHUL VENTURES letterhead PDF not found in templates folder.");
}

$pdf = new Fpdi('P', 'mm', 'A4');

$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(false);

$pageCount = $pdf->setSourceFile($templatePath);
$templateId = $pdf->importPage(1);
$templateSize = $pdf->getTemplateSize($templateId);

$pageWidth = $templateSize['width'];
$pageHeight = $templateSize['height'];

/* =====================================
   HELPER: ADD LETTERHEAD PAGE
===================================== */
function addLetterheadPage($pdf, $templateId, $width, $height) {

    $pdf->AddPage('P', [$width, $height]);

    // Existing logo/header/footer will remain visible.
    $pdf->useTemplate($templateId, 0, 0, $width, $height);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetDrawColor(0, 0, 0);
}

/* =====================================
   FIRST PAGE
===================================== */
addLetterheadPage(
    $pdf,
    $templateId,
    $pageWidth,
    $pageHeight
);

/*
   Letterhead already has company logo and details.
   Start quotation content below the top logo area.
*/

$left = 10;
$right = 200;
$y = 29;


/* =====================================
   QUOTATION TITLE
===================================== */

$pdf->SetXY(10, 29);
$pdf->SetFont('Arial', 'B', 13);
$pdf->Cell(190, 8, 'QUOTATION', 0, 1, 'C');

$pdf->Line(85, 37, 125, 37);

$y = 41;

/* =====================================
   ESTIMATE BOXES
===================================== */

$boxX = 10;
$boxY = $y;
$boxW = 190;
$boxH = 31;

// Outer border
$pdf->Rect($boxX, $boxY, $boxW, $boxH);

// Vertical dividing line
$pdf->Line(105, $boxY, 105, $boxY + $boxH);

// Heading separator
$pdf->Line(10, $boxY + 7, 200, $boxY + 7);

// Left heading
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetXY(11, $boxY + 1);
$pdf->Cell(93, 5, 'Estimate For:', 0, 0, 'L');

// Right heading
$pdf->SetXY(106, $boxY + 1);
$pdf->Cell(93, 5, 'Estimate Details:', 0, 0, 'L');

// Client details
$pdf->SetFont('Arial', 'B', 7);
$pdf->SetXY(12, $boxY + 9);
$pdf->Cell(90, 4, pdfText($q['client_name']), 0, 1);

$pdf->SetFont('Arial', '', 7);
$pdf->SetX(12);
$pdf->MultiCell(90, 3.5, pdfText($q['client_address'] ?? ''));

$pdf->SetX(12);
$pdf->Cell(90, 4, 'Contact No: ' . pdfText($q['client_phone'] ?? ''), 0, 1);

$pdf->SetX(12);
$pdf->Cell(90, 4, 'Email: ' . pdfText($q['client_email'] ?? ''), 0, 1);

if (!empty($q['customer_gstin'])) {
    $pdf->SetX(12);
    $pdf->Cell(90, 4, 'GSTIN: ' . pdfText($q['customer_gstin']), 0, 1);
}

// Estimate details
$pdf->SetFont('Arial', '', 7);

$pdf->SetXY(108, $boxY + 10);
$pdf->Cell(88, 5, 'No: ' . pdfText($q['ref_no']), 0, 1);

$pdf->SetX(108);
$pdf->Cell(88, 5, 'Date: ' . date('d-m-Y', strtotime($q['quotation_date'])), 0, 1);

$y = $boxY + $boxH + 3;
$pdf->SetY($y);



/* =====================================
   PRODUCT TABLE - REFERENCE IMAGE DESIGN
===================================== */

// Table columns
$headers = [
    'Sr',
    'Item Name',
    'HSN/SAC',
    'Quantity',
    'Unit',
    'Price/Unit',
    'CGST(%)',
    'Amount'
];

// Total width = 190 mm
$columns = [8, 58, 22, 17, 15, 23, 24, 23];

$tableX = 10;
$tableStartY = $pdf->GetY();

$pdf->SetFont('Arial', 'B', 7);
$pdf->SetFillColor(255, 255, 255);

// Draw table header
$pdf->SetX($tableX);

foreach ($headers as $i => $heading) {

    $pdf->Cell(
        $columns[$i],
        8,
        pdfText($heading),
        1,
        0,
        'C',
        true
    );
}

$pdf->Ln();

$pdf->SetFont('Arial', '', 7);

$sr = 1;
$actualRowsHeight = 0;

// Product rows
foreach ($items as $item) {

    $name = pdfText($item['item_name']);

    $qty = (float)$item['quantity'];
    $price = (float)$item['price_per_unit'];
    $gstRate = (float)$item['gst_rate'];
    $gstAmount = (float)$item['gst_amount'];
    $lineTotal = (float)$item['total_amount'];

    // Calculate item name height
    $nameWidth = $columns[1] - 2;

    $words = explode(' ', $name);
    $lines = 1;
    $currentLine = '';

    foreach ($words as $word) {

        $testLine = trim($currentLine . ' ' . $word);

        if ($pdf->GetStringWidth($testLine) > $nameWidth) {
            $lines++;
            $currentLine = $word;
        } else {
            $currentLine = $testLine;
        }
    }

    $rowHeight = max(9, $lines * 4);

    $rowY = $pdf->GetY();

    // Prevent row from going beyond page
    if ($rowY + $rowHeight > 195) {

        $pdf->AddPage('P', [$pageWidth, $pageHeight]);

        $pdf->useTemplate($templateId, 0, 0, $pageWidth, $pageHeight);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);

        $pdf->SetY(35);

        $rowY = $pdf->GetY();
    }

    $x = $tableX;

    // Sr
    $pdf->Rect($x, $rowY, $columns[0], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell($columns[0], $rowHeight, $sr++, 0, 0, 'C');
    $x += $columns[0];

    // Item Name
    $pdf->Rect($x, $rowY, $columns[1], $rowHeight);
    $pdf->SetXY($x + 1, $rowY + 1);
    $pdf->MultiCell($nameWidth, 4, $name, 0, 'L');
    $x += $columns[1];

    // HSN/SAC
    $pdf->Rect($x, $rowY, $columns[2], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[2],
        $rowHeight,
        pdfText($item['hsn_sac']),
        0,
        0,
        'C'
    );
    $x += $columns[2];

    // Quantity
    $pdf->Rect($x, $rowY, $columns[3], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[3],
        $rowHeight,
        money($qty),
        0,
        0,
        'C'
    );
    $x += $columns[3];

    // Unit
    $pdf->Rect($x, $rowY, $columns[4], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[4],
        $rowHeight,
        pdfText($item['unit']),
        0,
        0,
        'C'
    );
    $x += $columns[4];

    // Price per unit
    $pdf->Rect($x, $rowY, $columns[5], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[5],
        $rowHeight,
        money($price),
        0,
        0,
        'R'
    );
    $x += $columns[5];

    // CGST percentage
    $pdf->Rect($x, $rowY, $columns[6], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[6],
        $rowHeight,
        number_format($gstRate / 2, 2) . '%',
        0,
        0,
        'C'
    );
    $x += $columns[6];

    // Amount
    $pdf->Rect($x, $rowY, $columns[7], $rowHeight);
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[7],
        $rowHeight,
        money($lineTotal),
        0,
        0,
        'R'
    );

    $pdf->SetY($rowY + $rowHeight);

    $actualRowsHeight += $rowHeight;
}

/* =====================================
   EXTEND TABLE HEIGHT LIKE REFERENCE
===================================== */

// Keep blank space below products
$minimumTableBottom = 200;

$currentY = $pdf->GetY();

if ($currentY < $minimumTableBottom) {

    $blankHeight = $minimumTableBottom - $currentY;

    $x = $tableX;

    foreach ($columns as $width) {

        $pdf->Rect(
            $x,
            $currentY,
            $width,
            $blankHeight
        );

        $x += $width;
    }

    $pdf->SetY($minimumTableBottom);
}

/* =====================================
   PRODUCT TABLE TOTAL ROW
===================================== */

$pdf->SetFont('Arial', 'B', 7);

$pdf->Cell(
    167,
    7,
    'Total',
    1,
    0,
    'R'
);

$pdf->Cell(
    23,
    7,
    money($grandTotal),
    1,
    1,
    'R'
);


/* =====================================
   TAX SUMMARY + TOTALS SIDE BY SIDE
===================================== */

$pdf->Ln(2);

$summaryY = $pdf->GetY();

$taxX = 10;
$taxW = 120;

$totalX = 130;
$totalW = 70;

// Tax Summary heading
$pdf->SetFont('Arial', 'B', 8);

$pdf->SetXY($taxX, $summaryY);

$pdf->Cell(
    $taxW,
    6,
    'Tax Summary:',
    0,
    1,
    'L'
);

// Tax table headers
$taxHeaders = [
    'HSN/SAC',
    'Taxable',
    'CGST%',
    'CGST Amt',
    'SGST%',
    'SGST Amt',
    'Total Tax'
];

$taxWidths = [17, 22, 13, 18, 13, 18, 19];

$pdf->SetFont('Arial', 'B', 6);

$pdf->SetX($taxX);

foreach ($taxHeaders as $i => $heading) {

    $pdf->Cell(
        $taxWidths[$i],
        8,
        pdfText($heading),
        1,
        0,
        'C'
    );
}

$pdf->Ln();

$pdf->SetFont('Arial', '', 6);

/* =====================================
   GROUP TAX BY HSN AND GST RATE
===================================== */

$hsnSummary = [];

foreach ($items as $item) {

    $key = trim((string)$item['hsn_sac']) . '|' .
           (string)$item['gst_rate'];

    if (!isset($hsnSummary[$key])) {

        $hsnSummary[$key] = [
            'hsn' => $item['hsn_sac'],
            'rate' => (float)$item['gst_rate'],
            'taxable' => 0,
            'gst' => 0
        ];
    }

    $hsnSummary[$key]['taxable'] +=
        (float)$item['taxable_amount'];

    $hsnSummary[$key]['gst'] +=
        (float)$item['gst_amount'];
}

// Tax summary rows
foreach ($hsnSummary as $tax) {

    $half = round($tax['gst'] / 2, 2);

    $otherHalf = round(
        $tax['gst'] - $half,
        2
    );

    $halfRate = $tax['rate'] / 2;

    $values = [
        pdfText($tax['hsn']),
        money($tax['taxable']),
        $halfRate . '%',
        money($half),
        $halfRate . '%',
        money($otherHalf),
        money($tax['gst'])
    ];

    $pdf->SetX($taxX);

    foreach ($values as $i => $value) {

        $pdf->Cell(
            $taxWidths[$i],
            7,
            $value,
            1,
            0,
            $i == 0 || $i == 2 || $i == 4 ? 'C' : 'R'
        );
    }

    $pdf->Ln();
}

/* =====================================
   TOTAL AMOUNT BOX - RIGHT SIDE
===================================== */

$totalY = $summaryY;

$pdf->SetFont('Arial', '', 7);

$pdf->SetXY($totalX, $totalY);

$pdf->Cell(
    42,
    7,
    'Sub Total',
    1,
    0,
    'L'
);

$pdf->Cell(
    28,
    7,
    money($subtotal),
    1,
    1,
    'R'
);

$pdf->SetX($totalX);

$pdf->Cell(
    42,
    7,
    'CGST',
    1,
    0,
    'L'
);

$pdf->Cell(
    28,
    7,
    money($cgstTotal),
    1,
    1,
    'R'
);

$pdf->SetX($totalX);

$pdf->Cell(
    42,
    7,
    'SGST',
    1,
    0,
    'L'
);

$pdf->Cell(
    28,
    7,
    money($sgstTotal),
    1,
    1,
    'R'
);

// Grand total
$pdf->SetFont('Arial', 'B', 8);

$pdf->SetX($totalX);

$pdf->Cell(
    42,
    8,
    'Total',
    1,
    0,
    'L'
);

$pdf->Cell(
    28,
    8,
    money($grandTotal),
    1,
    1,
    'R'
);

/* =====================================
   AMOUNT IN WORDS
===================================== */

$wordsY = max(
    $pdf->GetY(),
    $pdf->GetY() > $summaryY ? $pdf->GetY() : $summaryY
);

$pdf->SetXY(10, $wordsY + 3);

$pdf->SetFont('Arial', 'B', 7);

$pdf->Cell(
    190,
    5,
    'Estimate Amount In Words:',
    0,
    1,
    'L'
);

$pdf->SetFont('Arial', '', 7);

$pdf->SetX(10);

$pdf->MultiCell(
    190,
    4,
    pdfText($amountWords),
    0,
    'L'
);


/* =====================================
   AUTHORIZED SIGNATORY BOX
===================================== */

$signY = max(
    $pdf->GetY() + 5,
    255
);

// New page if required
if ($signY + 30 > $pageHeight - 5) {

    $pdf->AddPage('P', [$pageWidth, $pageHeight]);

    $pdf->useTemplate(
        $templateId,
        0,
        0,
        $pageWidth,
        $pageHeight
    );

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetDrawColor(0, 0, 0);

    $signY = 245;
}

// Signature box
$signX = 120;
$signW = 80;
$signH = 28;

$pdf->Rect(
    $signX,
    $signY,
    $signW,
    $signH
);

$pdf->SetFont('Arial', 'B', 7);

$pdf->SetXY(
    $signX + 2,
    $signY + 2
);

$pdf->Cell(
    $signW - 4,
    5,
    'For SHUL VENTURES PVT. LTD.',
    0,
    1,
    'L'
);

$pdf->SetFont('Arial', '', 7);

$pdf->SetXY(
    $signX + 2,
    $signY + 20
);

$pdf->Cell(
    $signW - 4,
    5,
    'Authorized Signatory',
    0,
    0,
    'R'
);

/* =====================================
   SAVE PDF
===================================== */
$folder = __DIR__ . '/upload-solar-quotations/';

if (!is_dir($folder)) {
    mkdir($folder, 0755, true);
}

$fileName = 'Solar-Quotation-' . $id . '-' . time() . '.pdf';
$outPath = $folder . $fileName;
$fileUrl = 'upload-solar-quotations/' . $fileName;

$pdf->Output('F', $outPath);

if (!file_exists($outPath) || filesize($outPath) === 0) {
    die("PDF generation failed.");
}

/* =====================================
   UPDATE DATABASE
===================================== */
$update = mysqli_prepare($conn, "
    UPDATE tbl_solar_quotation
    SET pdf_file = ?,
        subtotal = ?,
        total_amount = ?,
        cgst_amount = ?,
        sgst_amount = ?,
        amount_in_words = ?
    WHERE id = ?
");

mysqli_stmt_bind_param(
    $update,
    "sddddsi",
    $fileUrl,
    $subtotal,
    $grandTotal,
    $cgstTotal,
    $sgstTotal,
    $amountWords,
    $id
);

if (!mysqli_stmt_execute($update)) {
    die("Database Update Error: " . mysqli_stmt_error($update));
}

mysqli_stmt_close($update);

header("Location: solar-view-quotations.php");
exit();
