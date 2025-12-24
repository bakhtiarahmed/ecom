<?php
// Show all PHP errors for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Database connection
$mysqli = new mysqli('localhost', 'root', '', 'ecom');
if ($mysqli->connect_errno) {
    die("Failed to connect to MySQL: " . $mysqli->connect_error);
}

// Fetch current user's full name from database
$user_id = $_SESSION['user_id'];

$stmt = $mysqli->prepare("SELECT full_name FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($full_name_from_db);
$stmt->fetch();
$stmt->close();

$full_name = htmlspecialchars($full_name_from_db ?? 'User');

// Handle AJAX POST request for payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_payment') {
    header('Content-Type: application/json');

    $plan = trim($_POST['plan'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $transaction_id = trim($_POST['transaction_id'] ?? '');

    if (empty($plan) || empty($price) || empty($transaction_id)) {
        echo json_encode(['success' => false, 'message' => 'Please fill all fields.']);
        exit;
    }

    if (!preg_match('/^[a-zA-Z0-9]{6,}$/', $transaction_id)) {
        echo json_encode(['success' => false, 'message' => 'Invalid Transaction ID format.']);
        exit;
    }

    $stmt = $mysqli->prepare("SELECT id FROM payments WHERE transaction_id = ?");
    $stmt->bind_param('s', $transaction_id);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Transaction ID already used']);
        exit;
    }
    $stmt->close();

    $stmt = $mysqli->prepare("INSERT INTO payments (user_id, plan_name, plan_price, transaction_id, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())");
    $stmt->bind_param('isss', $user_id, $plan, $price, $transaction_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Payment submitted successfully. Awaiting approval.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to submit payment. Please try again.']);
    }

    $stmt->close();
    $mysqli->close();
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Investment Plans - Ecom</title>
<link rel="stylesheet" href="./assets/style/style.css" />
<style>
    /* Header tabs styling */
        nav .tabs {
            display: flex;
            gap: 1.5rem;
        }
        nav .tabs a {
            text-decoration: none;
            padding: 0.4rem 0.8rem;
            font-weight: 600;
            border-radius: 8px;
            transition: background-color 0.3s ease, color 0.3s ease;
            color: #f59e0b; /* gold */
        }
        nav .tabs a.active,
        nav .tabs a:hover {
            background: #f59e0b;
            color: #1a1a1a; /* dark text */
        }
.plan-image { display: block; margin: auto; width: 96px; height: 96px; object-fit: contain; margin-bottom: 1rem; }
.btn-primary { background-color: #f59e0b; color: white; border: none; padding: 0.85rem 1.6rem; border-radius: 14px; font-size: 1.15rem; cursor: pointer; width: 100%; font-weight: 700; transition: background-color 0.3s ease; text-align: center; display: inline-block; text-decoration: none; }
.btn-primary:hover { background-color: #d97706; }
.popup { display: none; position: fixed; inset: 0; background: rgba(30,30,30,0.9); backdrop-filter: blur(7px); align-items: center; justify-content: center; z-index: 10000; }
.popup-content { background: #222; color: #eee; padding: 2.5rem 3rem; border-radius: 16px; max-width: 440px; width: 90%; box-shadow: 0 10px 40px rgba(0,0,0,0.7); position: relative; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; transform: scale(1); transition: transform 0.3s ease; }
.popup-close-button { position: absolute; top: 14px; right: 18px; font-size: 1.9rem; color: #f59e0b; background: transparent; border: none; cursor: pointer; font-weight: 700; transition: color 0.3s ease; }
.popup-close-button:hover { color: #d97706; }
.popup-content input[type="text"] { background: #333; border: 1px solid #555; color: #eee; padding: 0.65rem 1rem; border-radius: 8px; width: 100%; font-size: 1.1rem; transition: border-color 0.3s ease; }
.popup-content input[type="text"]:focus { outline: none; border-color: #f59e0b; box-shadow: 0 0 7px #f59e0b; }
.popup-content label { color: #ddd; font-weight: 600; margin-bottom: 0.5rem; display: block; }
#formMessage { margin-top: 1rem; font-weight: 600; min-height: 24px; text-align: center; }
</style>
</head>
<body>
<div id="root">
    <!-- Header -->
   <nav class="fixed top-0 left-0 right-0 z-50 backdrop-blur-lg border-b border-border px-4 sm:px-6 lg:px-8">
            <div class="max-w-7xl mx-auto flex items-center justify-between h-16">
                <img src="./assets/images/logo.jpg" alt="Ecom Logo" class="h-10 w-auto">
                <div class="flex items-center gap-8">
                    <div class="tabs">
                        <a href="main.php" class="active">Plan</a>
                        <a href="dashboard.php" class="">Dashboard</a>
                    </div>
<span class="text-sm text-muted-foreground whitespace-nowrap">
    Welcome, <span class="text-primary font-semibold"><?= $full_name ?></span>
</span>
                    <form method="post" action="logout.php" class="ml-6">
                        <button type="submit" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-semibold ring-offset-background transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 h-10 w-10 hover:bg-secondary hover:text-foreground">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-log-out h-5 w-5">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                <polyline points="16 17 21 12 16 7"></polyline>
                                <line x1="21" x2="9" y1="12" y2="12"></line>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </nav>
    <!-- Hero Section -->
    <section class="relative min-h-screen overflow-hidden banner-bg">
    <div class="absolute inset-0">
        <video autoplay muted loop playsinline class="w-full h-full object-cover">
            <source src="assets/images/bg_video.mp4" type="video/mp4" />
        </video>

        <div class="absolute inset-0 bg-gradient-to-b from-background/50 via-background/80 to-background"></div>
    </div>

    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 
                min-h-screen flex flex-col justify-center text-center">
        <h1 class="text-4xl md:text-6xl font-bold mb-6 animate-fade-up">
            Start Earning with <span class="text-gradient-gold">Ecom</span>
        </h1>

        <p class="text-lg md:text-xl text-muted-foreground max-w-2xl mx-auto mb-8 animate-fade-up"
           style="animation-delay: 0.1s;">
            Choose your investment plan and start generating daily income. Join thousands of successful members today!
        </p>
    </div>
</section>

<section class="py-16 bg-card">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center mb-12">
                    <h2 class="text-3xl md:text-4xl font-bold mb-4">Why Choose <span class="text-primary">Ecom</span>?</h2>
                    <p class="text-muted-foreground max-w-2xl mx-auto">We provide a secure and reliable platform for your investments with guaranteed daily returns.</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <div class="p-6 bg-secondary rounded-xl border border-border hover:border-primary/50 transition-all duration-300">
                        <div class="w-12 h-12 gradient-gold rounded-lg flex items-center justify-center mb-4"><span class="text-2xl font-bold text-primary-foreground">1</span></div>
                        <h3 class="text-xl font-semibold mb-2">Secure Platform</h3>
                        <p class="text-muted-foreground">Your investments are protected with bank-grade security</p>
                    </div>
                    <div class="p-6 bg-secondary rounded-xl border border-border hover:border-primary/50 transition-all duration-300">
                        <div class="w-12 h-12 gradient-gold rounded-lg flex items-center justify-center mb-4"><span class="text-2xl font-bold text-primary-foreground">2</span></div>
                        <h3 class="text-xl font-semibold mb-2">Daily Earnings</h3>
                        <p class="text-muted-foreground">Get consistent daily returns on your investment</p>
                    </div>
                    <div class="p-6 bg-secondary rounded-xl border border-border hover:border-primary/50 transition-all duration-300">
                        <div class="w-12 h-12 gradient-gold rounded-lg flex items-center justify-center mb-4"><span class="text-2xl font-bold text-primary-foreground">3</span></div>
                        <h3 class="text-xl font-semibold mb-2">Instant Withdrawal</h3>
                        <p class="text-muted-foreground">Withdraw your earnings anytime, anywhere</p>
                    </div>
                </div>
            </div>
        </section>
    <!-- Plans Section -->
    <section class="py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">Choose Your <span class="text-primary">Plan</span></h2>
                <p class="text-muted-foreground">Select a plan that suits your investment goals</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <?php
                $plansQuery = $mysqli->query("SELECT * FROM plans ORDER BY id ASC");
                $delay = 0;
                while ($plan = $plansQuery->fetch_assoc()):
                    $planName = htmlspecialchars($plan['plan_name'] ?? 'Unnamed Plan');
                    $amount = number_format($plan['amount'] ?? 0);
                    $dailyProfit = htmlspecialchars($plan['daily_profit'] ?? 0);
                    $details = htmlspecialchars($plan['details'] ?? '');
                    $qrImage = htmlspecialchars($plan['qr_image'] ?? './assets/images/paymentqrcode.png');
                ?>
                <div class="relative p-8 rounded-2xl border transition-all duration-300 hover:scale-105 bg-card border-border hover:border-primary/50" style="animation-delay: <?= $delay ?>s;">
                    <img src="<?= $qrImage ?>" alt="<?= $planName ?> QR" class="plan-image" />
                    <h3 class="text-2xl font-bold mb-2"><?= $planName ?></h3>
                    <div class="text-3xl font-bold text-primary mb-2">$<?= $amount ?></div>
                    <div class="text-sm text-muted-foreground mb-4">Daily Profit: <?= $dailyProfit ?>%</div>
                    <p class="text-muted-foreground mb-4"><?= $details ?></p>
                    <button
                        class="selectPlanBtn btn-primary"
                        data-plan="<?= $planName ?>"
                        data-price="<?= $amount ?>"
                    >
                        Select Plan
                    </button>
                </div>
                <?php
                    $delay += 0.1;
                endwhile;
                ?>
            </div>
        </div>
    </section>

    <!-- Payment Popup -->
    <div id="paymentPopup" class="popup flex">
        <div class="popup-content">
            <button id="closePopup" class="popup-close-button">&times;</button>
            <h2 id="popupTitle" class="text-2xl font-bold mb-4 text-primary">Submit Payment Details</h2>
            <form id="paymentForm">
                <input type="hidden" name="plan" id="planInput" />
                <input type="hidden" name="price" id="priceInput" />
                <div class="mb-4">
                    <label for="transactionId">Transaction ID</label>
                    <input type="text" id="transactionId" name="transaction_id" placeholder="Enter your transaction ID" required minlength="6" maxlength="50" />
                </div>
                <button type="submit" class="btn-primary">Submit Payment</button>
                <div id="formMessage" role="alert" aria-live="polite"></div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const popup = document.getElementById('paymentPopup');
    const closePopupBtn = document.getElementById('closePopup');
    const planInput = document.getElementById('planInput');
    const priceInput = document.getElementById('priceInput');
    const formMessage = document.getElementById('formMessage');
    const paymentForm = document.getElementById('paymentForm');
    const popupTitle = document.getElementById('popupTitle');

    document.querySelectorAll('.selectPlanBtn').forEach(button => {
        button.addEventListener('click', () => {
            const planName = button.dataset.plan;
            const price = button.dataset.price;
            planInput.value = planName;
            priceInput.value = price;
            formMessage.textContent = '';
            paymentForm.reset();
            popupTitle.textContent = `Submit Payment for ${planName}`;
            popup.style.display = 'flex';
            document.getElementById('transactionId').focus();
        });
    });

    closePopupBtn.addEventListener('click', () => popup.style.display = 'none');
    popup.addEventListener('click', e => { if (e.target === popup) popup.style.display = 'none'; });

    paymentForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        formMessage.textContent = '';
        const formData = new FormData(paymentForm);
        formData.append('action', 'submit_payment');

        try {
            const response = await fetch('', { method: 'POST', body: formData, headers: { 'Accept': 'application/json' } });
            const result = await response.json();
            if (result.success) {
                formMessage.style.color = 'lightgreen';
                formMessage.textContent = result.message;
                setTimeout(() => popup.style.display = 'none', 2000);
            } else {
                formMessage.style.color = '#f59e0b';
                formMessage.textContent = result.message;
            }
        } catch (error) {
            formMessage.style.color = '#f59e0b';
            formMessage.textContent = 'An error occurred. Please try again.';
        }
    });
});
</script>
</body>
</html>
