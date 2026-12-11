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

$message = '';
$paymentGateways = ['Cash', 'UPI', 'NEFT', 'Cheque', 'IMPS', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $service = trim($_POST['services'] ?? '');
    $expense = trim($_POST['expenses'] ?? '');
    $amount = trim($_POST['amount'] ?? '');
    $date = trim($_POST['date'] ?? '');
    $gatewayChoice = trim($_POST['payment_gateway_select'] ?? '');
    $gateway = $gatewayChoice === 'Other'
        ? trim($_POST['payment_gateway_other'] ?? '')
        : $gatewayChoice;

    $validDate = DateTime::createFromFormat('Y-m-d', $date);
    $validDate = $validDate && $validDate->format('Y-m-d') === $date;

    if ($service === '' || $expense === '' || $amount === '' || !is_numeric($amount) || (float)$amount < 0 || !$validDate || $gateway === '') {
        $message = 'Please enter valid values in all required fields.';
    } elseif ($gatewayChoice !== 'Other' && !in_array($gatewayChoice, $paymentGateways, true)) {
        $message = 'Please select a valid payment gateway.';
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO tbl_solar_expenses (expenses, services, amount, `date`, payment_gateway) VALUES (?, ?, ?, ?, ?)'
        );

        if ($stmt) {
            $stmt->bind_param('sssss', $expense, $service, $amount, $date, $gateway);
            if ($stmt->execute()) {
                $stmt->close();
                $_SESSION['status'] = 'Solar expense added successfully.';
                header('Location: solar-view-expenses.php');
                exit();
            }
            $stmt->close();
            $message = 'The expense could not be saved. Please try again.';
        } else {
            $message = 'The expense form is temporarily unavailable.';
        }
    }
}

include 'header.php';
?>

<section id="solar-main-content">
    <section class="outer-wrapper">
        <div class="solar-reg-w3">
            <div class="solar-form-card">
                <div class="form-header">
                    <h2 class="form-card-title">Add Solar Expense</h2>
                </div>

                <?php if ($message !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= solarExpenseEscape($message); ?></div>
                <?php endif; ?>

                <form method="POST" class="actual-form" action="">
                    <div class="actual-form-row">
                        <div class="actual-form-group">
                            <label for="services">Service <span>*</span></label>
                            <input type="text" id="services" name="services" maxlength="255" placeholder="Enter service" value="<?= solarExpenseEscape($_POST['services'] ?? ''); ?>" required>
                        </div>
                        <div class="actual-form-group">
                            <label for="expenses">Expense <span>*</span></label>
                            <input type="text" id="expenses" name="expenses" maxlength="255" placeholder="Enter expense" value="<?= solarExpenseEscape($_POST['expenses'] ?? ''); ?>" required>
                        </div>
                    </div>

                    <div class="actual-form-row">
                        <div class="actual-form-group">
                            <label for="amount">Amount (₹) <span>*</span></label>
                            <input type="number" id="amount" name="amount" min="0" step="0.01" placeholder="Enter amount" value="<?= solarExpenseEscape($_POST['amount'] ?? ''); ?>" required>
                        </div>
                        <div class="actual-form-group">
                            <label for="date">Date <span>*</span></label>
                            <input type="date" id="date" name="date" value="<?= solarExpenseEscape($_POST['date'] ?? date('Y-m-d')); ?>" required>
                        </div>
                    </div>

                    <div class="actual-form-group">
                        <label for="payment_gateway">Payment Gateway <span>*</span></label>
                        <select id="payment_gateway" name="payment_gateway_select" required>
                            <option value="">Select Payment Gateway</option>
                            <?php foreach ($paymentGateways as $gatewayOption): ?>
                                <option value="<?= solarExpenseEscape($gatewayOption); ?>" <?= (($_POST['payment_gateway_select'] ?? '') === $gatewayOption) ? 'selected' : ''; ?>><?= solarExpenseEscape($gatewayOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="actual-form-group" id="other-gateway-group" hidden>
                        <label for="payment_gateway_other">Specify Payment Gateway <span>*</span></label>
                        <input type="text" id="payment_gateway_other" name="payment_gateway_other" maxlength="255" placeholder="Enter payment gateway" value="<?= solarExpenseEscape($_POST['payment_gateway_other'] ?? ''); ?>">
                    </div>

                    <button type="submit" class="from-submit-btn">Save Solar Expense</button>
                </form>
            </div>
        </div>
    </section>
</section>

<script>
(() => {
    const gateway = document.getElementById('payment_gateway');
    const otherGroup = document.getElementById('other-gateway-group');
    const otherInput = document.getElementById('payment_gateway_other');
    const updateOtherGateway = () => {
        const show = gateway.value === 'Other';
        otherGroup.hidden = !show;
        otherInput.required = show;
    };
    gateway.addEventListener('change', updateOtherGateway);
    updateOtherGateway();
})();
</script>

</body>
</html>
<?php $conn->close(); ?>
