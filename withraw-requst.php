<?php
session_start();

// TODO: Add admin authentication check here
// if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) { header('Location: login.php'); exit; }

$conn = new mysqli("localhost", "root", "", "ecom");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Handle approval POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_id'], $_POST['transaction_id'])) {
    $approve_id = intval($_POST['approve_id']);
    $transaction_id = trim($_POST['transaction_id']);

    // Fetch withdrawal request
    $stmt = $conn->prepare("SELECT user_id, amount, status FROM withdraw_requests WHERE id = ?");
    $stmt->bind_param("i", $approve_id);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();

    if (!$request) {
        echo json_encode(['success' => false, 'message' => 'Withdrawal request not found']);
        exit;
    }
    if ($request['status'] !== 'pending') {
        echo json_encode(['success' => false, 'message' => 'Request is not pending']);
        exit;
    }

    $user_id = $request['user_id'];
    $amount = $request['amount'];

    // Start transaction
    $conn->begin_transaction();

    try {
        // Update withdraw_requests status and save transaction_id
        $stmtUpdate = $conn->prepare("UPDATE withdraw_requests SET status = 'approved', transaction_id = ? WHERE id = ?");
        $stmtUpdate->bind_param("si", $transaction_id, $approve_id);
        $stmtUpdate->execute();

        // Deduct amount from user balance (with row lock)
        $stmtBal = $conn->prepare("SELECT balance FROM users WHERE id = ? FOR UPDATE");
        $stmtBal->bind_param("i", $user_id);
        $stmtBal->execute();
        $userData = $stmtBal->get_result()->fetch_assoc();

        if (!$userData) throw new Exception("User not found");
        if ($userData['balance'] < $amount) throw new Exception("User balance insufficient");

        $newBalance = $userData['balance'] - $amount;
        $stmtUpdateBal = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
        $stmtUpdateBal->bind_param("di", $newBalance, $user_id);
        $stmtUpdateBal->execute();

        // Insert transaction record in wallet_transactions with type 'withdraw'
        $type = 'withdraw';
        $stmtInsertTrans = $conn->prepare("INSERT INTO wallet_transactions (user_id, type, amount, transaction_id, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmtInsertTrans->bind_param("isds", $user_id, $type, $amount, $transaction_id);
        $stmtInsertTrans->execute();

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Transaction successfully approved']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit;
}

// Fetch pending withdrawal requests
$sql = "SELECT wr.id, wr.user_id, wr.amount, wr.created_at, u.full_name, u.email 
        FROM withdraw_requests wr 
        JOIN users u ON wr.user_id = u.id 
        WHERE wr.status = 'pending' ORDER BY wr.created_at ASC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Admin Withdrawal Approvals</title>
<style>
body { font-family: Arial, sans-serif; background:#111; color: #eee; margin: 0; padding: 20px; }
table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
th, td { border: 1px solid #555; padding: 12px 10px; text-align: left; }
th { background: #222; }
tr:nth-child(even) { background: #1a1a1a; }
button.approve-btn {
    background: linear-gradient(90deg, #fcbf37, #b45309);
    border: none;
    padding: 8px 14px;
    font-weight: bold;
    cursor: pointer;
    border-radius: 6px;
    color: #000;
    transition: background 0.3s, color 0.3s;
}
button.approve-btn:hover {
    background: #b45309;
    color: #fff;
}
/* Popup styles */
#approvePopup {
    display: none; /* HIDDEN by default */
    position: fixed;
    z-index: 9999;
    inset: 0;
    background: rgba(0,0,0,0.85);
    align-items: center;
    justify-content: center;
}
#approvePopup.active {
    display: flex; /* Show popup when active */
}
#approvePopup .modal-content {
    background: #000;
    padding: 25px;
    border-radius: 12px;
    max-width: 400px;
    width: 90%;
    box-shadow: 0 0 20px #fcbf37;
    color: #fcbf37;
    position: relative;
}
#approvePopup h2 {
    margin-top: 0;
    margin-bottom: 15px;
}
#approvePopup label {
    display: block;
    margin-bottom: 8px;
}
#approvePopup input[type=text] {
    width: 100%;
    padding: 10px;
    border: 2px solid #fcbf37;
    border-radius: 6px;
    background: #111;
    color: #fcbf37;
    font-size: 1rem;
}
#approvePopup button.submit-btn {
    margin-top: 15px;
    background: linear-gradient(90deg, #fcbf37, #b45309);
    border: none;
    padding: 12px;
    font-weight: 700;
    font-size: 1.1rem;
    border-radius: 6px;
    cursor: pointer;
    width: 100%;
    color: #000;
    transition: background 0.3s, color 0.3s;
}
#approvePopup button.submit-btn:hover {
    background: #b45309;
    color: #fff;
}
#approvePopup .close-btn {
    position: absolute;
    top: 10px;
    right: 12px;
    background: transparent;
    border: none;
    font-size: 1.8rem;
    color: #fcbf37;
    cursor: pointer;
}
#adminAlert {
    position: fixed;
    top: 20px;
    left: 50%;
    transform: translateX(-50%);
    background: linear-gradient(90deg, #4CAF50, #2E7D32);
    color: #fff;
    padding: 15px 30px;
    border-radius: 12px;
    font-weight: 700;
    font-size: 1.1rem;
    z-index: 10000;
    display: none;
    box-shadow: 0 0 15px #2E7D32;
}
</style>
</head>
<body>

<h1>Withdrawal Requests Approval</h1>

<?php if ($result->num_rows === 0): ?>
<p>No pending withdrawal requests.</p>
<?php else: ?>
<table>
    <thead>
    <tr>
        <th>ID</th>
        <th>User Name</th>
        <th>Email</th>
        <th>Amount (₹)</th>
        <th>Requested At</th>
        <th>Action</th>
    </tr>
    </thead>
    <tbody>
    <?php while ($row = $result->fetch_assoc()): ?>
    <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['full_name']) ?></td>
        <td><?= htmlspecialchars($row['email']) ?></td>
        <td><?= number_format($row['amount'], 2) ?></td>
        <td><?= date("d M Y H:i", strtotime($row['created_at'])) ?></td>
        <td>
        <button class="approve-btn" data-id="<?= $row['id'] ?>" data-amount="<?= $row['amount'] ?>" data-user="<?= htmlspecialchars($row['full_name']) ?>">
            Approve
        </button>
        </td>
    </tr>
    <?php endwhile; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- Approval Popup -->
<div id="approvePopup" role="dialog" aria-modal="true" aria-labelledby="approveTitle" tabindex="-1">
<div class="modal-content">
    <button class="close-btn" aria-label="Close popup" id="closeApprove">&times;</button>
    <h2 id="approveTitle">Approve Withdrawal</h2>
    <p id="approveInfo"></p>
    <form id="approveForm">
    <label for="transaction_id">Transaction ID</label>
    <input type="text" id="transaction_id" name="transaction_id" required placeholder="Enter Transaction ID" autocomplete="off" />
    <input type="hidden" id="approve_id" name="approve_id" />
    <button type="submit" class="submit-btn">Approve</button>
    </form>
</div>
</div>

<!-- Alert -->
<div id="adminAlert" role="alert" aria-live="assertive"></div>

<script>
const approveButtons = document.querySelectorAll('.approve-btn');
const popup = document.getElementById('approvePopup');
const closeBtn = document.getElementById('closeApprove');
const approveForm = document.getElementById('approveForm');
const alertBox = document.getElementById('adminAlert');
const approveInfo = document.getElementById('approveInfo');
const approveIdInput = document.getElementById('approve_id');
const transactionIdInput = document.getElementById('transaction_id');

approveButtons.forEach(btn => {
    btn.addEventListener('click', () => {
    const id = btn.dataset.id;
    const amount = btn.dataset.amount;
    const user = btn.dataset.user;

    approveIdInput.value = id;
    transactionIdInput.value = '';
    approveInfo.textContent = `User "${user}" requested ₹${parseFloat(amount).toFixed(2)} withdrawal.`;
    popup.classList.add('active');
    transactionIdInput.focus();
    });
});

function closePopup() {
    popup.classList.remove('active');
    transactionIdInput.value = '';
}

closeBtn.addEventListener('click', closePopup);
popup.addEventListener('click', (e) => {
    if (e.target === popup) {
    closePopup();
    }
});

approveForm.addEventListener('submit', function(e) {
    e.preventDefault();
    const approve_id = approveIdInput.value;
    const transaction_id = transactionIdInput.value.trim();

    if (!transaction_id) {
    showAlert("Transaction ID is required");
    transactionIdInput.focus();
    return;
    }

    const submitBtn = approveForm.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    submitBtn.textContent = "Approving...";

    fetch('', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ approve_id, transaction_id })
    })
    .then(res => res.json())
    .then(data => {
    if (data.success) {
        closePopup();
        showAlert(data.message, true);
        setTimeout(() => location.reload(), 1500);
    } else {
        showAlert(data.message);
    }
    })
    .catch(() => showAlert('Server error. Try again.'))
    .finally(() => {
    submitBtn.disabled = false;
    submitBtn.textContent = "Approve";
    });
});

function showAlert(msg, isSuccess = false) {
    alertBox.textContent = msg;
    alertBox.style.display = 'block';
    alertBox.style.background = isSuccess
    ? 'linear-gradient(90deg, #4CAF50, #2E7D32)'
    : 'linear-gradient(90deg, #fcbf37, #b45309)';
    setTimeout(() => {
    alertBox.style.display = 'none';
    }, 3500);
}
</script>

</body>
</html>
