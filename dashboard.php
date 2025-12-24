<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conn = new mysqli("localhost", "root", "", "ecom");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$user_id = $_SESSION['user_id'];

// Handle withdraw request form submission with JSON response for AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_amount'])) {
    header('Content-Type: application/json');
    $amount = floatval($_POST['withdraw_amount']);
    $response = ['success' => false, 'message' => '', 'balance' => null, 'transactions' => []];

    if ($amount <= 0) {
        $response['message'] = "Please enter a valid amount.";
    } else {
        // Check if user has enough balance
        $balanceCheckSql = "SELECT balance FROM users WHERE id = ?";
        $stmtBal = $conn->prepare($balanceCheckSql);
        $stmtBal->bind_param("i", $user_id);
        $stmtBal->execute();
        $resultBal = $stmtBal->get_result()->fetch_assoc();

        if (!$resultBal || $amount > $resultBal['balance']) {
            $response['message'] = "Insufficient balance for this withdrawal.";
        } else {
            // Insert withdraw request with status 'pending'
            $insertSql = "INSERT INTO withdraw_requests (user_id, amount, status, created_at) VALUES (?, ?, 'pending', NOW())";
            $stmtInsert = $conn->prepare($insertSql);
            $stmtInsert->bind_param("id", $user_id, $amount);
            if ($stmtInsert->execute()) {
                $response['success'] = true;
                $response['message'] = "Withdraw request sent successfully.";

                // Fetch updated balance
                $stmtBal = $conn->prepare("SELECT balance FROM users WHERE id = ?");
                $stmtBal->bind_param("i", $user_id);
                $stmtBal->execute();
                $updatedBal = $stmtBal->get_result()->fetch_assoc();
                $response['balance'] = $updatedBal['balance'] ?? 0;

                // Fetch recent transactions (limit 10)
                $stmtTx = $conn->prepare("SELECT type, amount, created_at FROM wallet_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
                $stmtTx->bind_param("i", $user_id);
                $stmtTx->execute();
                $txResult = $stmtTx->get_result();

                $transactions = [];
                while ($tx = $txResult->fetch_assoc()) {
                    $transactions[] = $tx;
                }
                $response['transactions'] = $transactions;
            } else {
                $response['message'] = "Failed to send withdraw request. Try again.";
            }
        }
    }

    echo json_encode($response);
    exit;
}

// Fetch user info
$stmt = $conn->prepare("SELECT full_name, balance FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Fetch active plan with daily profit
$stmtPlan = $conn->prepare("
    SELECT p.plan_name, p.plan_price, pl.daily_profit
    FROM payments p
    JOIN plans pl ON p.plan_name = pl.plan_name
    WHERE p.user_id = ? AND p.status IN ('approved', 'success', 'completed', 'paid')
    ORDER BY p.created_at DESC
    LIMIT 1
");
$stmtPlan->bind_param("i", $user_id);
$stmtPlan->execute();
$planResult = $stmtPlan->get_result()->fetch_assoc();

$activePlan = $planResult['plan_name'] ?? 'Free';
$planPrice = floatval($planResult['plan_price'] ?? 0);
$dailyProfit = floatval($planResult['daily_profit'] ?? 0);

// Calculate today's earning
$dailyEarning = ($planPrice * $dailyProfit) / 100;

// Fetch recent transactions (limit 10)
$stmtTx = $conn->prepare("SELECT type, amount, created_at FROM wallet_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmtTx->bind_param("i", $user_id);
$stmtTx->execute();
$transactions = $stmtTx->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Dashboard</title>
<link rel="stylesheet" href="./assets/style/style.css" />
<style>
/* --- Styles from your design --- */
nav .tabs { display: flex; gap: 1.5rem; }
nav .tabs a { text-decoration: none; padding: 0.4rem 0.8rem; font-weight: 600; border-radius: 8px; transition: background-color 0.3s ease, color 0.3s ease; color: #f59e0b; }
nav .tabs a.active, nav .tabs a:hover { background: #f59e0b; color: #1a1a1a; }
#withdrawPopup { display: none; position: fixed; z-index: 9999; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0,0,0,0.85); color: #FCBF37; padding: 40px 20px; overflow-y: auto; align-items: center; justify-content: center; }
#withdrawPopup.active { display: flex; }
#withdrawPopup .modal-content { background: #000; padding: 30px; border-radius: 12px; width: 100%; max-width: 400px; box-shadow: 0 0 20px #FCBF37; position: relative; color: #FCBF37; }
#withdrawPopup h2 { font-size: 1.5rem; margin-bottom: 20px; }
#withdrawPopup label { display: block; margin-bottom: 8px; font-weight: 600; }
#withdrawPopup input[type=number] { width: 100%; padding: 12px; font-size: 1.1rem; margin-bottom: 20px; border: 2px solid #FCBF37; border-radius: 6px; background: #000; color: #FCBF37; }
#withdrawPopup input[type=number]::placeholder { color: #FCBF37a; }
#withdrawPopup button.submit-btn { background: linear-gradient(90deg, #facc15, #b45309); color: #000; border: none; padding: 12px 25px; font-weight: 700; font-size: 1.1rem; border-radius: 6px; cursor: pointer; width: 100%; transition: background-color 0.3s ease; }
#withdrawPopup button.submit-btn:hover { background: #b45309; color: #fff; }
#withdrawPopup .close-btn { position: absolute; top: 12px; right: 12px; background: transparent; border: none; font-size: 1.8rem; color: #FCBF37; cursor: pointer; }
#alertMsg { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); background: linear-gradient(90deg, #facc15, #b45309); color: #000; padding: 15px 30px; border-radius: 12px; font-weight: 700; font-size: 1.1rem; z-index: 10000; display: none; box-shadow: 0 0 15px #b45309; }
</style>
</head>
<body>

<div class="min-h-screen bg-background">
<nav class="fixed top-0 left-0 right-0 z-50 bg-background/80 backdrop-blur-lg border-b border-border px-4 sm:px-6 lg:px-8">
  <div class="max-w-7xl mx-auto flex items-center justify-between h-16">
    <img src="./assets/images/logo.jpg" alt="Ecom Logo" class="h-10 w-auto" />
    <div class="flex items-center gap-8">
      <div class="tabs">
        <a href="main.php" class="<?= basename($_SERVER['PHP_SELF']) === 'main.php' ? 'active' : '' ?>">Plan</a>
        <a href="dashboard.php" class="<?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">Dashboard</a>
      </div>
      <span class="text-sm text-muted-foreground whitespace-nowrap">Welcome, <span class="text-primary font-semibold"><?= htmlspecialchars($user['full_name']) ?></span></span>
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

<main class="pt-24 pb-12 px-4">
<div class="max-w-7xl mx-auto">

<!-- HEADER -->
<div class="mb-8">
    <h1 class="text-3xl font-bold mb-2">Dashboard</h1>
    <p class="text-muted-foreground">Manage your earnings and withdrawals</p>
</div>

<!-- STATS -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">

<!-- BALANCE -->
<div class="bg-card border border-border rounded-2xl p-6 card-glow">
    <div class="flex items-center justify-between mb-4">
        <div class="w-12 h-12 gradient-gold rounded-lg flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-wallet h-6 w-6 text-primary-foreground">
                <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"></path>
                <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"></path>
            </svg>
        </div>
        <span class="text-xs text-muted-foreground uppercase tracking-wider">Current Balance</span>
    </div>
    <div class="text-4xl font-bold text-primary mb-1">$<?= number_format($user['balance']) ?></div>
    <p class="text-sm text-muted-foreground">Available to withdraw</p>
</div>

<!-- PLAN -->
<div class="bg-card border border-border rounded-2xl p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="w-12 h-12 bg-secondary rounded-lg flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-credit-card h-6 w-6 text-primary">
                <rect width="20" height="14" x="2" y="5" rx="2"></rect>
                <line x1="2" x2="22" y1="10" y2="10"></line>
            </svg>
        </div>
        <span class="text-xs text-muted-foreground uppercase tracking-wider">Active Plan</span>
    </div>
    <div class="text-2xl font-bold mb-1"><?= htmlspecialchars($activePlan) ?></div>
    <div class="inline-block px-3 py-1 rounded-full text-xs font-medium gradient-gold text-primary-foreground">Active</div>
</div>

<!-- DAILY EARNING -->
<div class="bg-card border border-border rounded-2xl p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="w-12 h-12 bg-secondary rounded-lg flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-trending-up h-6 w-6 text-primary">
                <polyline points="22 7 13.5 15.5 8.5 10.5 2 17"></polyline>
                <polyline points="16 7 22 7 22 13"></polyline>
            </svg>
        </div>
        <span class="text-xs text-muted-foreground uppercase tracking-wider">Daily Earning</span>
    </div>
    <div class="text-4xl font-bold text-green-500 mb-1">$<?= number_format($dailyEarning, 2) ?></div>
    <p class="text-sm text-muted-foreground">Today's earning</p>
</div>

</div>

<!-- BUTTONS -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-8">
    <button id="openWithdraw" class="inline-flex items-center justify-center gap-2 whitespace-nowrap ring-offset-background transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 gradient-gold text-primary-foreground font-bold hover:scale-105 glow-gold h-14 rounded-lg px-10 text-lg w-full">
        Withdraw Funds
    </button>
   <a href="main.php"
   class="inline-flex items-center justify-center gap-2 whitespace-nowrap font-semibold ring-offset-background transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 border-2 border-primary bg-transparent text-primary hover:bg-primary hover:text-primary-foreground h-14 rounded-lg px-10 text-lg w-full">
    Upgrade Plan
</a>
</div>

<!-- RECENT TRANSACTIONS -->
<div class="bg-card border border-border rounded-2xl p-6">
    <h2 class="text-xl font-bold mb-6">Recent Transactions</h2>
    <?php if ($transactions->num_rows == 0): ?>
        <p class="text-muted-foreground">No transactions found</p>
    <?php else: ?>
    <div class="space-y-4">
        <?php while ($row = $transactions->fetch_assoc()):
            $isWithdraw = strtolower($row['type']) === 'withdraw';
            $amountSign = $isWithdraw ? '-' : '+';
            $amountColor = $isWithdraw ? 'text-red-500' : 'text-yellow-500';
            $iconBg = $isWithdraw ? 'bg-red-500/20' : 'bg-yellow-500/20';
            $iconColor = $isWithdraw ? 'text-red-500' : 'text-yellow-500';
        ?>
        <div class="flex items-center justify-between p-4 bg-secondary rounded-lg hover:bg-surface-hover transition-colors">
            <div class="flex items-center gap-4">
                <div class="w-10 h-10 rounded-full flex items-center justify-center <?= $iconBg ?>">
                    <?php if ($isWithdraw): ?>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" class="lucide lucide-arrow-up-right h-5 w-5 <?= $iconColor ?>">
                        <path d="M7 7h10v10"></path>
                        <path d="M7 17 17 7"></path>
                    </svg>
                    <?php else: ?>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" class="lucide lucide-arrow-down-right h-5 w-5 <?= $iconColor ?>">
                        <path d="m7 7 10 10"></path>
                        <path d="M17 7v10H7"></path>
                    </svg>
                    <?php endif; ?>
                </div>
                <div>
                    <p class="font-medium"><?= ucfirst(htmlspecialchars($row['type'])) ?></p>
                    <p class="text-sm text-muted-foreground"><?= date("d M Y", strtotime($row['created_at'])) ?></p>
                </div>
            </div>
            <span class="font-bold <?= $amountColor ?>"><?= $amountSign ?>$<?= number_format($row['amount']) ?></span>
        </div>
        <?php endwhile; ?>
    </div>
    <?php endif; ?>
</div>

</main>
</div>

<!-- WITHDRAW POPUP -->
<div id="withdrawPopup">
  <div class="modal-content">
    <button class="close-btn" aria-label="Close popup">&times;</button>
    <h2>Withdraw Funds</h2>
    <form id="withdrawForm">
      <label for="withdrawAmount">Enter Amount</label>
      <input
        type="number"
        id="withdrawAmount"
        name="withdraw_amount"
        placeholder="$ Enter Amount"
        min="1"
        required
      />
      <button type="submit" class="submit-btn">Send Request</button>
    </form>
  </div>
</div>

<!-- ALERT MESSAGE -->
<div id="alertMsg"></div>

<script>
// --- JS code remains same as your original code ---
const openWithdrawBtn = document.getElementById('openWithdraw');
const withdrawPopup = document.getElementById('withdrawPopup');
const closeBtn = withdrawPopup.querySelector('.close-btn');
const withdrawForm = document.getElementById('withdrawForm');
const alertMsg = document.getElementById('alertMsg');

openWithdrawBtn.addEventListener('click', () => {
  withdrawPopup.classList.add('active');
  document.getElementById('withdrawAmount').value = '';
  document.getElementById('withdrawAmount').focus();
});

closeBtn.addEventListener('click', () => {
  withdrawPopup.classList.remove('active');
});

function showAlert(message) {
  alertMsg.textContent = message;
  alertMsg.style.display = 'block';
  setTimeout(() => {
    alertMsg.style.display = 'none';
  }, 3500);
}

withdrawForm.addEventListener('submit', e => {
  e.preventDefault();
  const submitBtn = withdrawForm.querySelector('.submit-btn');
  submitBtn.disabled = true;
  submitBtn.textContent = 'Sending...';

  const formData = new FormData(withdrawForm);

  fetch('', { method: 'POST', body: formData })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      withdrawPopup.classList.remove('active');
      showAlert(data.message);
      const balanceElement = document.querySelector('.text-4xl.font-bold.text-primary.mb-1');
      if (balanceElement && data.balance !== null) balanceElement.textContent = `$${Number(data.balance).toLocaleString()}`;
      const transactionsContainer = document.querySelector('.bg-card.border.border-border.rounded-2xl.p-6 > .space-y-4');
      if (transactionsContainer) {
        if (data.transactions.length === 0) {
          transactionsContainer.innerHTML = '<p class="text-muted-foreground">No transactions found</p>';
        } else {
          transactionsContainer.innerHTML = '';
          data.transactions.forEach(tx => {
            const isWithdraw = tx.type.toLowerCase() === 'withdraw';
            const amountSign = isWithdraw ? '-' : '+';
            const amountColor = isWithdraw ? 'text-red-500' : 'text-yellow-500';
            const iconBg = isWithdraw ? 'bg-red-500/20' : 'bg-yellow-500/20';
            const iconColor = isWithdraw ? 'text-red-500' : 'text-yellow-500';
            const txHtml = `
            <div class="flex items-center justify-between p-4 bg-secondary rounded-lg hover:bg-surface-hover transition-colors">
              <div class="flex items-center gap-4">
                <div class="w-10 h-10 rounded-full flex items-center justify-center ${iconBg}">
                  ${
                    isWithdraw
                      ? `<svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" class="lucide lucide-arrow-up-right h-5 w-5 ${iconColor}">
                          <path d="M7 7h10v10"></path><path d="M7 17 17 7"></path>
                        </svg>`
                      : `<svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" class="lucide lucide-arrow-down-right h-5 w-5 ${iconColor}">
                          <path d="m7 7 10 10"></path><path d="M17 7v10H7"></path>
                        </svg>`
                  }
                </div>
                <div>
                  <p class="font-medium">${tx.type.charAt(0).toUpperCase() + tx.type.slice(1)}</p>
                  <p class="text-sm text-muted-foreground">${new Date(tx.created_at).toLocaleDateString('en-GB', { day:'2-digit', month:'short', year:'numeric' })}</p>
                </div>
              </div>
              <span class="font-bold ${amountColor}">${amountSign}$${Number(tx.amount).toLocaleString()}</span>
            </div>`;
            transactionsContainer.insertAdjacentHTML('beforeend', txHtml);
          });
        }
      }
    } else {
      showAlert(data.message);
    }
    submitBtn.disabled = false;
    submitBtn.textContent = 'Send Request';
  })
  .catch(() => {
    showAlert('Network error. Please try again.');
    submitBtn.disabled = false;
    submitBtn.textContent = 'Send Request';
  });
});
</script>

</body>
</html>
