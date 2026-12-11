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

$pdf->SetXY(10, 25);
$pdf->SetFont('Arial', 'B', 15);
$pdf->SetTextColor(48, 57, 135);
$pdf->Cell(190, 9, 'QUOTATION', 0, 1, 'C');
$pdf->SetDrawColor(48, 57, 135);
$pdf->Line(82, 34, 128, 34);

// Company details are placed under the title, matching the sample layout.
$companyY = 37;
$pdf->SetDrawColor(125, 137, 171);
$pdf->SetFillColor(255, 255, 255);
$pdf->Rect(10, $companyY, 190, 26, 'DF');
$pdf->SetTextColor(48, 57, 135);
$pdf->SetFont('Arial', 'B', 10.5);
$pdf->SetXY(12, $companyY + 1.5);
$pdf->Cell(186, 5, 'M E MULTIPLE SYSTEM', 0, 1, 'L');
$pdf->SetTextColor(35, 39, 55);
$pdf->SetFont('Arial', '', 8.6);
$pdf->SetXY(12, $companyY + 7);
$pdf->MultiCell(122, 4, 'Address: Shree Ganesh Apartment, Ring Road, Plot No. 32, above Rajat Wines, Khamla, Nagpur, Maharashtra 440015', 0, 'L');
$pdf->SetXY(12, $companyY + 17);
$pdf->Cell(120, 4, 'Contact: +91 7972291849', 0, 0, 'L');
$pdf->SetXY(12, $companyY + 21);
$pdf->Cell(120, 4, 'GSTIN: 27BEJPM5990K1ZR', 0, 0, 'L');
$pdf->SetXY(137, $companyY + 9);
$pdf->Cell(61, 4, 'Email: shulventures@gmail.com', 0, 0, 'L');
$pdf->SetXY(137, $companyY + 15);
$pdf->Cell(61, 4, 'State: Maharashtra', 0, 0, 'L');

$y = 66;

/* =====================================
   ESTIMATE BOXES
===================================== */

$boxX = 10;
$boxY = $y;
$boxW = 190;
$boxH = 30;

// Outer border
$pdf->Rect($boxX, $boxY, $boxW, $boxH);
$pdf->SetFillColor(232, 238, 250);
$pdf->Rect($boxX, $boxY, $boxW, 7, 'F');

// Vertical dividing line
$pdf->Line(105, $boxY, 105, $boxY + $boxH);

// Heading separator
$pdf->Line(10, $boxY + 7, 200, $boxY + 7);

// Left heading
$pdf->SetTextColor(48, 57, 135);
$pdf->SetFont('Arial', 'B', 9.2);
$pdf->SetXY(11, $boxY + 1);
$pdf->Cell(93, 5, 'Estimate For:', 0, 0, 'L');

// Right heading
$pdf->SetXY(106, $boxY + 1);
$pdf->Cell(93, 5, 'Estimate Details:', 0, 0, 'L');

// Client details
$pdf->SetTextColor(35, 39, 55);
$pdf->SetFont('Arial', 'B', 8.7);
$pdf->SetXY(12, $boxY + 9);
$pdf->Cell(90, 4, pdfText($q['client_name']), 0, 1);

$pdf->SetFont('Arial', '', 8.3);
$pdf->SetX(12);
$pdf->MultiCell(90, 4, pdfText($q['client_address'] ?? ''));

$pdf->SetX(12);
$pdf->Cell(90, 4, 'Contact No: ' . pdfText($q['client_phone'] ?? ''), 0, 1);

$pdf->SetX(12);
$pdf->Cell(90, 4, 'Email: ' . pdfText($q['client_email'] ?? ''), 0, 1);

if (!empty($q['customer_gstin'])) {
    $pdf->SetX(12);
    $pdf->Cell(90, 4, 'GSTIN: ' . pdfText($q['customer_gstin']), 0, 1);
}

// Estimate details
$pdf->SetFont('Arial', '', 8.5);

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
    'GST(%)',
    'Amount'
];

// Total width = 190 mm
$columns = [8, 58, 22, 17, 15, 23, 24, 23];

$tableX = 10;
$tableStartY = $pdf->GetY();

$pdf->SetFont('Arial', 'B', 8.3);
$pdf->SetFillColor(48, 57, 135);
$pdf->SetTextColor(255, 255, 255);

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

$pdf->SetFont('Arial', '', 8.8);
$pdf->SetTextColor(35, 39, 55);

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

    $rowHeight = max(10, $lines * 4.8);

    $rowY = $pdf->GetY();

    // Prevent row from going beyond page
    if ($rowY + $rowHeight > 245) {

        $pdf->AddPage('P', [$pageWidth, $pageHeight]);

        $pdf->useTemplate($templateId, 0, 0, $pageWidth, $pageHeight);

        $pdf->SetDrawColor(92, 105, 143);
        $pdf->SetFillColor(48, 57, 135);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8.3);
        $pdf->SetXY($tableX, 35);
        foreach ($headers as $i => $heading) {
            $pdf->Cell($columns[$i], 8, pdfText($heading), 1, 0, 'C', true);
        }
        $pdf->SetTextColor(35, 39, 55);
        $pdf->SetFont('Arial', '', 8.8);
        $pdf->SetY(43);
        $rowY = $pdf->GetY();
    }

    $x = $tableX;

    // Sr
    $pdf->SetFillColor($sr % 2 ? 244 : 255, $sr % 2 ? 247 : 255, $sr % 2 ? 252 : 255);
    $pdf->Rect($x, $rowY, $columns[0], $rowHeight, 'DF');
    $pdf->SetXY($x, $rowY);
    $pdf->Cell($columns[0], $rowHeight, $sr++, 0, 0, 'C');
    $x += $columns[0];

    // Item Name
    $pdf->Rect($x, $rowY, $columns[1], $rowHeight, 'DF');
    $pdf->SetXY($x + 1, $rowY + 1);
    $pdf->MultiCell($nameWidth, 4.8, $name, 0, 'C');
    $x += $columns[1];

    // HSN/SAC
    $pdf->Rect($x, $rowY, $columns[2], $rowHeight, 'DF');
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
    $pdf->Rect($x, $rowY, $columns[3], $rowHeight, 'DF');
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
    $pdf->Rect($x, $rowY, $columns[4], $rowHeight, 'DF');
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
    $pdf->Rect($x, $rowY, $columns[5], $rowHeight, 'DF');
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[5],
        $rowHeight,
        money($price),
        0,
        0,
        'C'
    );
    $x += $columns[5];

    // Show the full GST rate saved from the quotation form.
    $pdf->Rect($x, $rowY, $columns[6], $rowHeight, 'DF');
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[6],
        $rowHeight,
        rtrim(rtrim(number_format($gstRate, 2, '.', ''), '0'), '.') . '%',
        0,
        0,
        'C'
    );
    $x += $columns[6];

    // Amount
    $pdf->Rect($x, $rowY, $columns[7], $rowHeight, 'DF');
    $pdf->SetXY($x, $rowY);
    $pdf->Cell(
        $columns[7],
        $rowHeight,
        money($lineTotal),
        0,
        0,
        'C'
    );

    $pdf->SetY($rowY + $rowHeight);

    $actualRowsHeight += $rowHeight;
}

// Preserve table space for seven item rows while leaving unused rows unbordered.
$minimumItemRows = 7;
$minimumTableBottom = $tableStartY + 8 + ($minimumItemRows * 10);
$currentTableY = $pdf->GetY();
if ($currentTableY < $minimumTableBottom) {
    $pdf->SetDrawColor(92, 105, 143);
    $columnEdgeX = $tableX;
    $pdf->Line($columnEdgeX, $currentTableY, $columnEdgeX, $minimumTableBottom);
    foreach ($columns as $width) {
        $columnEdgeX += $width;
        $pdf->Line($columnEdgeX, $currentTableY, $columnEdgeX, $minimumTableBottom);
    }
    $pdf->Line($tableX, $minimumTableBottom, $tableX + array_sum($columns), $minimumTableBottom);
    $pdf->SetY($minimumTableBottom);
}

/* =====================================
   PRODUCT TABLE TOTAL AND AMOUNT-IN-WORDS ROW
===================================== */

$totalRowY = $pdf->GetY();
$totalRowHeight = 14;
$wordsValue = pdfText($amountWords);
$wordsValueSize = 8;
$pdf->SetFont('Arial', '', $wordsValueSize);
while ($pdf->GetStringWidth($wordsValue) > 162 && $wordsValueSize > 7.2) {
    $wordsValueSize -= 0.2;
    $pdf->SetFont('Arial', '', $wordsValueSize);
}

$pdf->SetFillColor(232, 238, 250);
$pdf->SetDrawColor(92, 105, 143);
$pdf->SetTextColor(35, 39, 55);
$pdf->Rect($tableX, $totalRowY, 167, $totalRowHeight, 'DF');
$pdf->Rect($tableX + 167, $totalRowY, 23, $totalRowHeight, 'DF');
$pdf->SetTextColor(48, 57, 135);
$pdf->SetFont('Arial', 'B', 8.2);
$pdf->SetXY($tableX + 2, $totalRowY + 1);
$pdf->Cell(163, 5, 'Estimate Amount In Words:', 0, 0, 'L');
$pdf->SetTextColor(35, 39, 55);
$pdf->SetFont('Arial', '', $wordsValueSize);
$pdf->SetXY($tableX + 2, $totalRowY + 6.5);
$pdf->MultiCell(163, 3.6, $wordsValue, 0, 'L');
$pdf->SetFont('Arial', 'B', 8.2);
$pdf->SetXY($tableX + 167, $totalRowY + 1);
$pdf->Cell(23, 5, 'Total', 0, 0, 'C');
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetXY($tableX + 167, $totalRowY + 8);
$pdf->Cell(23, 5, money($grandTotal), 0, 0, 'C');
$pdf->SetY($totalRowY + $totalRowHeight);

/* =====================================
   TAX SUMMARY + TOTALS SIDE BY SIDE
===================================== */

$pdf->Ln(2);

$summaryY = $pdf->GetY();

$hsnSummary = [];
foreach ($items as $item) {
    $key = trim((string)$item['hsn_sac']) . '|' . (string)$item['gst_rate'];
    if (!isset($hsnSummary[$key])) {
        $hsnSummary[$key] = [
            'hsn' => $item['hsn_sac'],
            'rate' => (float)$item['gst_rate'],
            'taxable' => 0,
            'gst' => 0
        ];
    }
    $hsnSummary[$key]['taxable'] += (float)$item['taxable_amount'];
    $hsnSummary[$key]['gst'] += (float)$item['gst_amount'];
}

if ($summaryY + max(14 + count($hsnSummary) * 7.5, 30) > 235) {
    $pdf->AddPage('P', [$pageWidth, $pageHeight]);
    $pdf->useTemplate($templateId, 0, 0, $pageWidth, $pageHeight);
    $pdf->SetTextColor(35, 39, 55);
    $pdf->SetDrawColor(92, 105, 143);
    $summaryY = 38;
}

$taxX = 10;
$taxW = 130;

$totalX = 140;
$totalW = 60;

// Tax Summary heading
$pdf->SetTextColor(48, 57, 135);
$pdf->SetFont('Arial', 'B', 10);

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

$taxWidths = [18, 24, 14, 20, 14, 20, 20];

$pdf->SetFont('Arial', 'B', 7.5);
$pdf->SetFillColor(48, 57, 135);
$pdf->SetTextColor(255, 255, 255);

$pdf->SetX($taxX);

foreach ($taxHeaders as $i => $heading) {

    $pdf->Cell(
        $taxWidths[$i],
        8,
        pdfText($heading),
        1,
        0,
        'C',
        true
    );
}

$pdf->Ln();

$pdf->SetFont('Arial', '', 8.2);
$pdf->SetTextColor(35, 39, 55);

// Tax summary rows
$taxRowIndex = 0;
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

    $pdf->SetFillColor($taxRowIndex % 2 ? 244 : 255, $taxRowIndex % 2 ? 247 : 255, $taxRowIndex % 2 ? 252 : 255);
    $pdf->SetTextColor(35, 39, 55);
    $pdf->SetX($taxX);

    foreach ($values as $i => $value) {

        $pdf->Cell(
            $taxWidths[$i],
            7.5,
            $value,
            1,
            0,
            'C',
            true
        );
    }

    $pdf->Ln();
    $taxRowIndex++;
}

/* =====================================
   TOTAL AMOUNT BOX - RIGHT SIDE
===================================== */

$totalY = $summaryY;

$pdf->SetFont('Arial', '', 8.5);

$pdf->SetXY($totalX, $totalY);

$pdf->Cell(
    36,
    7.5,
    'Sub Total',
    1,
    0,
    'L'
);

$pdf->Cell(
    24,
    7.5,
    money($subtotal),
    1,
    1,
    'R'
);

$pdf->SetX($totalX);

$pdf->Cell(
    36,
    7.5,
    'CGST',
    1,
    0,
    'L'
);

$pdf->Cell(
    24,
    7.5,
    money($cgstTotal),
    1,
    1,
    'R'
);

$pdf->SetX($totalX);

$pdf->Cell(
    36,
    7.5,
    'SGST',
    1,
    0,
    'L'
);

$pdf->Cell(
    24,
    7.5,
    money($sgstTotal),
    1,
    1,
    'R'
);

// Grand total
$pdf->SetFont('Arial', 'B', 9.2);

$pdf->SetX($totalX);

$pdf->Cell(
    36,
    7.5,
    'Total',
    1,
    0,
    'L'
);

$pdf->Cell(
    24,
    7.5,
    money($grandTotal),
    1,
    1,
    'R'
);

// Leave open space for a stamp between the company name and signatory label.
$pdf->SetFont('Arial', 'B', 9.2);
$pdf->SetTextColor(35, 39, 55);
$pdf->SetXY(10, 239);
$pdf->Cell(190, 5, 'For SHUL VENTURES PVT. LTD.', 0, 0, 'R');
$pdf->SetFont('Arial', '', 8.8);
$pdf->SetXY(10, 269);
$pdf->Cell(190, 5, 'Authorized Signatory', 0, 0, 'R');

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
