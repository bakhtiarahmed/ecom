<?php
session_start();

// DB connection settings
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ecom";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch logged-in user full name
$stmtUser = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
$stmtUser->bind_param("i", $user_id);
$stmtUser->execute();
$userResult = $stmtUser->get_result();
$user = $userResult->fetch_assoc();

// Total Users
$totalUsersResult = $conn->query("SELECT COUNT(*) as total FROM users");
$totalUsers = $totalUsersResult->fetch_assoc()['total'] ?? 0;

// Active Users
$activeUsersResult = $conn->query("
    SELECT COUNT(*) as active_count FROM (
        SELECT p1.user_id, p1.status
        FROM payments p1
        INNER JOIN (
            SELECT user_id, MAX(created_at) AS max_date
            FROM payments
            GROUP BY user_id
        ) p2 ON p1.user_id = p2.user_id AND p1.created_at = p2.max_date
        WHERE LOWER(p1.status) = 'approved'
    ) approved_users
");
$activeUsers = $activeUsersResult->fetch_assoc()['active_count'] ?? 0;

// Total Platform Balance
$totalBalanceResult = $conn->query("SELECT SUM(balance) as total_balance FROM users");
$totalBalance = $totalBalanceResult->fetch_assoc()['total_balance'] ?? 0;

// Handle AJAX requests for deposit/withdraw
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['user_id'], $_POST['amount'], $_POST['transaction_id'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $userId = intval($_POST['user_id']);
    $amount = floatval($_POST['amount']);
    $transactionId = trim($_POST['transaction_id']);

    if ($amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid amount']);
        exit;
    }

    // --- NEW CHECK: TRANSACTION ID UNIQUENESS ---
    $checkStmt = $conn->prepare("SELECT id FROM wallet_transactions WHERE transaction_id = ? LIMIT 1");
    $checkStmt->bind_param("s", $transactionId);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Error: Transaction ID already used!']);
        exit;
    }
    // --------------------------------------------

    $stmt = $conn->prepare("SELECT balance FROM users WHERE id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    $row = $res->fetch_assoc();
    $balance = floatval($row['balance']);
    $newBalance = ($action === 'withdraw') ? ($balance - $amount) : ($balance + $amount);

    if ($action === 'withdraw' && $amount > $balance) {
        echo json_encode(['success' => false, 'message' => 'Insufficient balance']);
        exit;
    }

    $conn->begin_transaction();
    $stmt2 = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
    $stmt2->bind_param('di', $newBalance, $userId);
    
    $stmt3 = $conn->prepare("INSERT INTO wallet_transactions (user_id, amount, type, transaction_id, created_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt3->bind_param('idss', $userId, $amount, $action, $transactionId);

    if ($stmt2->execute() && $stmt3->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'new_balance' => $newBalance]);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
    exit;
}

$sql = "
SELECT u.id, u.full_name, u.email, u.balance, DATE(u.created_at) as join_date, p.plan_name, p.plan_price, p.status
FROM users u
LEFT JOIN (
    SELECT p1.* FROM payments p1
    INNER JOIN (SELECT user_id, MAX(created_at) AS max_date FROM payments GROUP BY user_id) p2 
    ON p1.user_id = p2.user_id AND p1.created_at = p2.max_date
) p ON u.id = p.user_id
ORDER BY u.created_at DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="./assets/style/style.css" />
    <style>
        nav .tabs { display: flex; gap: 1.5rem; }
        nav .tabs a { text-decoration: none; padding: 0.4rem 0.8rem; font-weight: 600; border-radius: 8px; transition: all 0.3s ease; color: #f59e0b; }
        nav .tabs a.active, nav .tabs a:hover { background: #f59e0b; color: #1a1a1a; }
        
        /* GOLD POPUP DESIGN */
        #user-popup {
            display: none;
            position: fixed;
            z-index: 9999;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: rgba(0,0,0,0.85);
            padding: 40px 20px;
            align-items: center;
            justify-content: center;
        }
        #user-popup.active { display: flex; }
        #user-popup .modal-content {
            background: #000;
            padding: 30px;
            border-radius: 12px;
            width: 100%;
            max-width: 450px;
            box-shadow: 0 0 20px #FCBF37;
            position: relative;
            color: #FCBF37;
            border: 1px solid #FCBF37;
        }
        #user-popup h2 { font-size: 1.5rem; margin-bottom: 10px; font-weight: bold; }
        #user-popup label { display: block; margin-bottom: 8px; font-weight: 600; color: #fff; }
        #user-popup input {
            width: 100%; padding: 12px; font-size: 1rem; margin-bottom: 20px;
            border: 2px solid #FCBF37; border-radius: 6px; background: #000; color: #FCBF37;
        }
        #user-popup .close-btn {
            position: absolute; top: 12px; right: 12px;
            background: transparent; border: none; font-size: 1.8rem; color: #FCBF37; cursor: pointer;
        }
        .btn-group { display: flex; gap: 10px; }
        .submit-btn {
            background: linear-gradient(90deg, #facc15, #b45309);
            color: #000; border: none; padding: 12px; font-weight: 700; border-radius: 6px; cursor: pointer; flex: 1;
            transition: transform 0.2s;
        }
        .submit-btn:hover { transform: scale(1.02); opacity: 0.9; }
        .submit-btn.withdraw-red { background: #dc2626; color: #fff; }
    </style>
</head>
<body>
    <div id="root">
        <div class="min-h-screen bg-background">
            <nav class="fixed top-0 left-0 right-0 z-50 bg-background/80 backdrop-blur-lg border-b border-border px-4 sm:px-6 lg:px-8">
                <div class="max-w-7xl mx-auto flex items-center justify-between h-16">
                    <img src="./assets/images/logo.jpg" alt="Logo" class="h-10 w-auto" />
                    <div class="flex items-center gap-8">
                        <div class="tabs">
                            <a href="aprovel.php">Deposit Request</a>
                            <a href="withraw-requst.php">Withdraw Request</a>
                            <a href="plan.php">Create Plan</a>

                        </div>
                        <span class="text-sm text-muted-foreground">Welcome, <span class="text-primary font-semibold"><?= htmlspecialchars($user['full_name']) ?></span></span>
                        <form method="post" action="logout.php" class="ml-6"><button type="submit" class="h-10 w-10 hover:bg-secondary rounded-md">Logout</button></form>
                    </div>
                </div>
            </nav>

            <main class="pt-24 pb-12 px-4 sm:px-6 lg:px-8">
                <div class="max-w-7xl mx-auto">
                    <div class="mb-8">
                        <h1 class="text-3xl font-bold mb-2">Admin Dashboard</h1>
                        <p class="text-muted-foreground">Manage users and monitor platform activity</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                        <div class="bg-card border border-border rounded-2xl p-6">
                            <div class="text-3xl font-bold mb-1"><?= number_format($totalUsers) ?></div>
                            <p class="text-muted-foreground">Total Users</p>
                        </div>
                        <div class="bg-card border border-border rounded-2xl p-6">
                            <div class="text-3xl font-bold mb-1"><?= number_format($activeUsers) ?></div>
                            <p class="text-muted-foreground">Active Users</p>
                        </div>
                        <div class="bg-card border border-border rounded-2xl p-6">
                            <div id="stat-total-balance" class="text-3xl font-bold text-primary mb-1">$ <?= number_format($totalBalance, 2) ?></div>
                            <p class="text-muted-foreground">Total Platform Balance</p>
                        </div>
                    </div>

                    <div class="bg-card border border-border rounded-2xl p-6">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                            <h2 class="text-xl font-bold">User Management</h2>
                            <input id="search-input" type="search" placeholder="Search users..." class="max-w-xs w-full rounded-lg border border-border bg-secondary px-4 py-3" />
                        </div>
                        <div class="overflow-x-auto">
                            <table id="users-table" class="w-full">
                                <thead>
                                    <tr class="border-b border-border">
                                        <th class="text-left py-4 px-4 text-muted-foreground">User</th>
                                        <th class="text-left py-4 px-4 text-muted-foreground">Plan</th>
                                        <th class="text-left py-4 px-4 text-muted-foreground">Balance</th>
                                        <th class="text-left py-4 px-4 text-muted-foreground">Status</th>
                                        <th class="text-left py-4 px-4 text-muted-foreground">Join Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($row = $result->fetch_assoc()): 
                                        $planName = $row['plan_name'] ?? 'No Plan';
                                        $status = strtolower($row['status'] ?? 'pending');
                                    ?>
                                    <tr class="border-b border-border/50 hover:bg-secondary/50 transition-colors cursor-pointer user-row" 
                                        data-id="<?= $row['id'] ?>" 
                                        data-full_name="<?= htmlspecialchars($row['full_name']) ?>" 
                                        data-email="<?= htmlspecialchars($row['email']) ?>" 
                                        data-balance="<?= $row['balance'] ?>">
                                        <td class="py-4 px-4">
                                            <p class="font-medium"><?= htmlspecialchars($row['full_name']) ?></p>
                                            <p class="text-sm text-muted-foreground"><?= htmlspecialchars($row['email']) ?></p>
                                        </td>
                                        <td class="py-4 px-4"><span class="px-3 py-1 rounded-full text-xs font-medium"><?= $planName ?></span></td>
                                        <td class="py-4 px-4 balance-display"><span class="font-medium">$<?= number_format($row['balance'], 2) ?></span></td>
                                        <td class="py-4 px-4"><span class="px-3 py-1 rounded-full text-xs font-medium"><?= ucfirst($status) ?></span></td>
                                        <td class="py-4 px-4 text-muted-foreground"><?= $row['join_date'] ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>

            <div id="user-popup">
                <div class="modal-content">
                    <button id="close-popup" class="close-btn">&times;</button>
                    <h2>User Management</h2>
                    <div style="margin-bottom: 20px; border-bottom: 1px solid #FCBF37; padding-bottom: 10px;">
                        <p><span style="color: #fff;">Name:</span> <span id="popup-full-name"></span></p>
                        <p><span style="color: #fff;">Balance:</span> <span id="popup-balance" style="font-weight:bold;"></span></p>
                    </div>

                    <form id="wallet-form">
                        <input type="hidden" id="form-user-id" />
                        
                        <label>Transaction Amount ($)</label>
                        <input type="number" step="0.01" id="amount" placeholder="$ 0.00" required />
                        
                        <label>Transaction ID / Note</label>
                        <input type="text" id="transaction_id" placeholder="Enter Reference" required />
                        
                        <div class="btn-group">
                            <button type="button" id="deposit-btn" class="submit-btn">Deposit</button>
                            <button type="button" id="withdraw-btn" class="submit-btn withdraw-red">Withdraw</button>
                        </div>
                        <div id="wallet-message" style="text-align:center; margin-top:15px; font-weight:bold;"></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        const popup = document.getElementById("user-popup");
        const walletForm = document.getElementById("wallet-form");
        const walletMessage = document.getElementById("wallet-message");

        // Open Popup
        document.querySelectorAll(".user-row").forEach(row => {
            row.addEventListener("click", () => {
                popup.classList.add("active");
                document.getElementById("popup-full-name").textContent = row.dataset.full_name;
                document.getElementById("popup-balance").textContent = "$" + parseFloat(row.dataset.balance).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById("form-user-id").value = row.dataset.id;
                walletMessage.textContent = '';
                walletForm.reset();
            });
        });

        // Close Popup
        document.getElementById("close-popup").addEventListener("click", () => popup.classList.remove("active"));

        // Transactions
        document.getElementById("deposit-btn").addEventListener("click", () => handleWalletTransaction("deposit"));
        document.getElementById("withdraw-btn").addEventListener("click", () => handleWalletTransaction("withdraw"));

        function handleWalletTransaction(action) {
            const userId = document.getElementById("form-user-id").value;
            const amount = document.getElementById("amount").value;
            const transactionId = document.getElementById("transaction_id").value;

            if (!amount || amount <= 0 || !transactionId.trim()) {
                walletMessage.textContent = "Please fill all fields correctly.";
                walletMessage.style.color = "#dc2626";
                return;
            }

            walletMessage.textContent = "Processing...";
            walletMessage.style.color = "#FCBF37";

            fetch(window.location.href, {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: new URLSearchParams({ action, user_id: userId, amount, transaction_id: transactionId })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    walletMessage.textContent = "Success!";
                    walletMessage.style.color = "#22c55e";

                    // Update UI
                    const userRow = document.querySelector(`.user-row[data-id='${userId}']`);
                    if (userRow) {
                        const newBal = parseFloat(data.new_balance).toFixed(2);
                        userRow.dataset.balance = newBal;
                        userRow.querySelector(".balance-display span").textContent = "$" + parseFloat(newBal).toLocaleString(undefined, {minimumFractionDigits: 2});
                    }
                    updateGlobalStats();

                    setTimeout(() => {
                        popup.classList.remove("active");
                    }, 800);
                } else {
                    // This will show "Transaction ID already used" error
                    walletMessage.textContent = data.message;
                    walletMessage.style.color = "#dc2626";
                }
            });
        }

        function updateGlobalStats() {
            let total = 0;
            document.querySelectorAll('.user-row').forEach(row => {
                total += parseFloat(row.dataset.balance || 0);
            });
            document.getElementById('stat-total-balance').textContent = "$ " + total.toLocaleString(undefined, {minimumFractionDigits: 2});
        }

        // Search Filter
        document.getElementById('search-input').addEventListener('input', function() {
            const filter = this.value.toLowerCase();
            document.querySelectorAll('.user-row').forEach(row => {
                const text = row.innerText.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        });
    </script>
</body>
</html>