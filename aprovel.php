<?php
session_start();

// OPTIONAL admin protection - uncomment if you have admin login system
// if (!isset($_SESSION['is_admin'])) {
//     die('Access denied');
// }

// Handle AJAX fetch payments request - only pending status
if (isset($_GET['action']) && $_GET['action'] === 'fetch_payments') {
    header('Content-Type: application/json');
    $conn = new mysqli("localhost", "root", "", "ecom");
    if ($conn->connect_error) {
        http_response_code(500);
        echo json_encode(['error' => 'DB connection failed']);
        exit;
    }

    $result = $conn->query("
        SELECT 
            p.*,
            u.full_name,
            u.email,
            IFNULL(u.balance, 0) AS balance
        FROM payments p
        LEFT JOIN users u ON u.id = p.user_id
        WHERE p.status = 'pending'
        ORDER BY p.created_at DESC
        LIMIT 100
    ");

    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'SQL error: ' . $conn->error]);
        exit;
    }

    $payments = [];
    while ($row = $result->fetch_assoc()) {
        $payments[] = $row;
    }

    echo json_encode($payments);
    exit;
}

// Main page POST handling (approve/reject)
$conn = new mysqli("localhost", "root", "", "ecom");
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['payment_id'])) {

    $payment_id = (int)$_POST['payment_id'];
    $action = $_POST['action'];

    // Fetch payment with pending status only
    $stmt = $conn->prepare("
        SELECT user_id, plan_price, transaction_id
        FROM payments
        WHERE id = ? AND status = 'pending'
    ");
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($payment) {
        $amount = (float) preg_replace('/[^0-9.]/', '', $payment['plan_price']);

        if ($action === 'approve') {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("UPDATE payments SET status='approved' WHERE id=?");
                $stmt->bind_param("i", $payment_id);
                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE id=?");
                $stmt->bind_param("di", $amount, $payment['user_id']);
                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare("
                    INSERT INTO wallet_transactions (user_id, type, amount, transaction_id)
                    VALUES (?, 'deposit', ?, ?)
                ");
                $stmt->bind_param("ids", $payment['user_id'], $amount, $payment['transaction_id']);
                $stmt->execute();
                $stmt->close();

                $conn->commit();

                $message = "Payment #$payment_id approved successfully and user balance updated.";
            } catch (Exception $e) {
                $conn->rollback();
                $message = "Error approving payment: " . $e->getMessage();
            }
        }

        if ($action === 'reject') {
            $stmt = $conn->prepare("UPDATE payments SET status='rejected' WHERE id=?");
            $stmt->bind_param("i", $payment_id);
            if ($stmt->execute()) {
                $message = "Payment #$payment_id rejected.";
            } else {
                $message = "Error rejecting payment.";
            }
            $stmt->close();
        }
    } else {
        $message = "Payment not found or not pending.";
    }
}

// Fetch initial payments - only pending status
$result = $conn->query("
    SELECT 
        p.*,
        u.full_name,
        u.email,
        IFNULL(u.balance, 0) AS balance
    FROM payments p
    LEFT JOIN users u ON u.id = p.user_id
    WHERE p.status = 'pending'
    ORDER BY p.created_at DESC
    LIMIT 100
");

if (!$result) {
    die("SQL Error: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Admin Payment Approval - Pending Only</title>
<style>
body {
    font-family: Arial, sans-serif;
    background: #f4f6f8;
    padding: 20px;
}
h2 {
    margin-bottom: 20px;
}
.message {
    padding: 10px 15px;
    background: #d1e7dd;
    color: #0f5132;
    border: 1px solid #badbcc;
    border-radius: 4px;
    margin-bottom: 20px;
    max-width: 600px;
}
table {
    width: 100%;
    background: #fff;
    border-collapse: collapse;
}
th, td {
    padding: 12px;
    border: 1px solid #ddd;
    text-align: center;
}
th {
    background: #222;
    color: #fff;
}
.approve {
    background: #28a745;
    color: #fff;
    padding: 6px 14px;
    border: none;
    cursor: pointer;
    margin-right: 5px;
}
.reject {
    background: #dc3545;
    color: #fff;
    padding: 6px 14px;
    border: none;
    cursor: pointer;
}
.pending {
    color: #ff9800;
    font-weight: bold;
}
.no-data {
    text-align: center;
    font-style: italic;
    color: #666;
}
</style>
</head>
<body>

<h2>Admin – Pending Payment Requests Only</h2>

<?php if ($message): ?>
    <div class="message"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<table>
<thead>
<tr>
    <th>User</th>
    <th>Email</th>
    <th>Plan</th>
    <th>Price</th>
    <th>Transaction ID</th>
    <th>Status</th>
    <th>User Balance</th>
    <th>Action</th>
</tr>
</thead>
<tbody id="payments-tbody">
<?php if ($result->num_rows === 0): ?>
<tr>
    <td colspan="8" class="no-data">No pending payment requests.</td>
</tr>
<?php else: ?>
    <?php while ($row = $result->fetch_assoc()): ?>
    <tr>
        <td><?= htmlspecialchars($row['full_name'] ?? 'Unknown User') ?></td>
        <td><?= htmlspecialchars($row['email'] ?? 'N/A') ?></td>
        <td><?= htmlspecialchars($row['plan_name']) ?></td>
        <td><?= htmlspecialchars($row['plan_price']) ?></td>
        <td><?= htmlspecialchars($row['transaction_id']) ?></td>
        <td class="pending"><?= strtoupper($row['status']) ?></td>
        <td>$<?= number_format($row['balance'], 2) ?></td>
        <td>
            <form method="post" style="display:inline;">
                <input type="hidden" name="payment_id" value="<?= $row['id'] ?>" />
                <button class="approve" name="action" value="approve" type="submit">Approve</button>
            </form>
            <form method="post" style="display:inline;">
                <input type="hidden" name="payment_id" value="<?= $row['id'] ?>" />
                <button class="reject" name="action" value="reject" type="submit">Reject</button>
            </form>
        </td>
    </tr>
    <?php endwhile; ?>
<?php endif; ?>
</tbody>
</table>

<script>
async function fetchPayments() {
    try {
        const response = await fetch('admin_payments.php?action=fetch_payments', { cache: 'no-store' });
        if (!response.ok) throw new Error('Network error');

        const payments = await response.json();
        const tbody = document.getElementById('payments-tbody');
        tbody.innerHTML = ''; // clear existing rows

        if (payments.length === 0) {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td colspan="8" class="no-data">No pending payment requests.</td>
            `;
            tbody.appendChild(tr);
            return;
        }

        payments.forEach(row => {
            function sanitize(text) {
                const div = document.createElement('div');
                div.textContent = text || '';
                return div.innerHTML;
            }

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${sanitize(row.full_name || 'Unknown User')}</td>
                <td>${sanitize(row.email || 'N/A')}</td>
                <td>${sanitize(row.plan_name)}</td>
                <td>${sanitize(row.plan_price)}</td>
                <td>${sanitize(row.transaction_id)}</td>
                <td class="pending">${sanitize(row.status.toUpperCase())}</td>
                <td>$${parseFloat(row.balance).toFixed(2)}</td>
                <td>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="payment_id" value="${row.id}" />
                        <button class="approve" name="action" value="approve" type="submit">Approve</button>
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="payment_id" value="${row.id}" />
                        <button class="reject" name="action" value="reject" type="submit">Reject</button>
                    </form>
                </td>
            `;
            tbody.appendChild(tr);
        });
    } catch (error) {
        console.error('Error fetching payments:', error);
    }
}

// Initial fetch on page load
fetchPayments();

// Refresh every 2 seconds to show new data automatically
setInterval(fetchPayments, 2000);
</script>

</body>
</html>
