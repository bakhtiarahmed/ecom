<?php

$conn = new mysqli("localhost", "root", "", "ecom");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle plan creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $plan_name = $_POST['plan_name'] ?? '';
    $amount = (float)$_POST['amount'];
    $daily_profit = (float)$_POST['daily_profit'];
    $details = $_POST['details'] ?? null;
    $payment_link = $_POST['payment_link'] ?? null;
    $qr_image = null;

    if (isset($_FILES['qr_image']) && $_FILES['qr_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $tmp_name = $_FILES['qr_image']['tmp_name'];
        $filename = basename($_FILES['qr_image']['name']);
        $filename = time() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        $target_file = $upload_dir . $filename;
        if (move_uploaded_file($tmp_name, $target_file)) {
            $qr_image = $target_file;
        }
    }

    $stmt = $conn->prepare("INSERT INTO plans (plan_name, amount, daily_profit, details, payment_link, qr_image) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sdssss", $plan_name, $amount, $daily_profit, $details, $payment_link, $qr_image);
    $stmt->execute();
    $stmt->close();

    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Handle plan deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && isset($_POST['id'])) {
    $id = (int)$_POST['id'];

    $result = $conn->query("SELECT qr_image FROM plans WHERE id = $id");
    if ($result && $row = $result->fetch_assoc()) {
        if (!empty($row['qr_image']) && file_exists($row['qr_image'])) {
            unlink($row['qr_image']);
        }
    }

    $stmt = $conn->prepare("DELETE FROM plans WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Fetch plans
$result = $conn->query("SELECT * FROM plans ORDER BY created_at DESC");
$plans = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $plans[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Plan Management</title>
<link rel="stylesheet" href="./assets/style/style.css" />
<style>
  svg.lucide { width: auto !important; height: auto !important; }
  #createPlanForm { display: none; }
</style>
</head>
<body>
<div id="root">
    <section aria-label="Notifications alt+T" tabindex="-1" aria-live="polite" aria-relevant="additions text" aria-atomic="false"></section>
    <div class="min-h-screen bg-background">
        <header class="bg-surface border-b border-border sticky top-0 z-50">
            <div class="container mx-auto px-4 py-4 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    
                    <img src="./assets/images/logo.jpg" alt="Logo" class="w-10 h-10 rounded-full" />
                    <h1 class="text-xl font-bold text-foreground">Plan Management</h1>
                </div>
                <button id="showCreatePlanBtn" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm ring-offset-background transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0 gradient-gold text-primary-foreground font-bold hover:scale-105 glow-gold h-10 px-4 py-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-plus h-4 w-4 mr-2"><path d="M5 12h14"></path><path d="M12 5v14"></path></svg>
                    Create Plan
                </button>
            </div>
        </header>

        <main class="container mx-auto px-4 py-8">

            <!-- Create New Plan Form -->
            <div id="createPlanForm" class="bg-surface border border-border rounded-xl p-6 mb-8 animate-fade-up">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-bold text-foreground">Create New Plan</h2>
                    <button id="closeCreatePlanBtn" aria-label="Close create plan form" class="inline-flex items-center justify-center gap-2 rounded-md text-sm ring-offset-background transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 hover:bg-secondary h-10 w-10">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-x h-4 w-4"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>
                <form method="POST" enctype="multipart/form-data" class="space-y-6">
                    <input type="hidden" name="action" value="create" />

                    <!-- Plan Name -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-muted-foreground mb-2">Plan Name *</label>
                        <input name="plan_name" type="text" required class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3 text-base text-foreground ring-offset-background transition-all duration-200 placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2" placeholder="e.g., Silver Plan, Gold Plan" />
                    </div>

                    <!-- Plan Amount -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-muted-foreground mb-2">Plan Amount ($) *</label>
                        <input name="amount" type="number" step="0.01" required class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3 text-base text-foreground ring-offset-background transition-all duration-200 placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2" placeholder="e.g., 9.99, 49.99, 149.99" />
                    </div>

                    <!-- Daily Profit -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-muted-foreground mb-2 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-percent h-4 w-4 text-primary"><line x1="19" x2="5" y1="5" y2="19"></line><circle cx="6.5" cy="6.5" r="2.5"></circle><circle cx="17.5" cy="17.5" r="2.5"></circle></svg>
                            Daily Profit (%) *
                        </label>
                        <input name="daily_profit" type="number" step="0.01" required class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3 text-base text-foreground ring-offset-background transition-all duration-200 placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2" placeholder="e.g., 0.5, 1.0, 1.5" />
                    </div>

                    <!-- Plan Details -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-muted-foreground mb-2 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-file-text h-4 w-4 text-primary"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><path d="M10 9H8"></path><path d="M16 13H8"></path><path d="M16 17H8"></path></svg>
                            Plan Details
                        </label>
                        <textarea name="details" class="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 min-h-[150px]" placeholder="Enter plan details, terms, features, duration, and any other information..."></textarea>
                    </div>

                    <!-- Payment Link -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-muted-foreground mb-2 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-link h-4 w-4 text-primary"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                            Payment Link
                        </label>
                        <input name="payment_link" type="url" class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3 text-base text-foreground ring-offset-background transition-all duration-200 placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2" placeholder="https://payment-link.com/..." />
                    </div>

                    <!-- QR Code -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-muted-foreground mb-2 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-qr-code h-4 w-4 text-primary"><rect width="5" height="5" x="3" y="3" rx="1"></rect><rect width="5" height="5" x="16" y="3" rx="1"></rect><rect width="5" height="5" x="3" y="16" rx="1"></rect><path d="M21 16h-3a2 2 0 0 0-2 2v3"></path><path d="M21 21v.01"></path><path d="M12 7v3a2 2 0 0 1-2 2H7"></path><path d="M3 12h.01"></path><path d="M12 3h.01"></path><path d="M12 16v.01"></path><path d="M16 12h1"></path><path d="M21 12v.01"></path><path d="M12 21v-1"></path></svg>
                            QR Code Image
                        </label>
                        <div class="flex items-start gap-4">
                            <label class="flex-1 border-2 border-dashed border-border rounded-lg p-4 cursor-pointer hover:border-primary/50 transition-colors">
                                <input type="file" name="qr_image" accept="image/*" class="hidden" />
                                <div class="flex flex-col items-center justify-center gap-2 text-muted-foreground">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-upload h-8 w-8"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" x2="12" y1="3" y2="15"></line></svg>
                                    <span class="text-sm">Click to upload QR code</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm ring-offset-background transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 gradient-gold text-primary-foreground font-bold hover:scale-105 glow-gold h-10 px-4 py-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-save h-4 w-4 mr-2"><path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"></path><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"></path><path d="M7 3v4a1 1 0 0 0 1 1h7"></path></svg>
                            Create Plan
                        </button>
                    </div>
                </form>
            </div>

            <!-- Display all plans -->
            <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-3 gap-6">
                <?php foreach ($plans as $plan): ?>
                    <div class="bg-surface border border-border rounded-xl p-6 hover:border-primary/50 transition-colors">
                        <div class="flex items-start justify-between mb-4">
                            <div>
                                <p class="text-lg font-semibold text-foreground mb-2"><?php echo htmlspecialchars($plan['plan_name']); ?></p>
                                <p class="text-3xl font-bold text-foreground mb-2">$<?php echo number_format($plan['amount'], 2); ?></p>
                                <p class="text-primary font-semibold flex items-center gap-1 mt-1">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-percent h-4 w-4">
                                        <line x1="19" x2="5" y1="5" y2="19"></line>
                                        <circle cx="6.5" cy="6.5" r="2.5"></circle>
                                        <circle cx="17.5" cy="17.5" r="2.5"></circle>
                                    </svg>
                                    <?php echo htmlspecialchars($plan['daily_profit']); ?>%
                                </p>
                            </div>

                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this plan?');">
                                <input type="hidden" name="action" value="delete" />
                                <input type="hidden" name="id" value="<?php echo $plan['id']; ?>" />
                                <button type="submit" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-semibold ring-offset-background transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0 hover:bg-secondary hover:text-foreground h-10 w-10">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-trash h-5 w-5"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M5 6V4a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v2"></path></svg>
                                </button>
                            </form>
                        </div>

                        <p class="text-muted-foreground text-sm whitespace-pre-line mb-4"><?php echo nl2br(htmlspecialchars($plan['details'])); ?></p>
                        <p class="text-primary font-semibold flex items-center gap-1 mt-1"><?php echo nl2br(htmlspecialchars($plan['payment_link'])); ?></p>

                        <?php if (!empty($plan['qr_image']) && file_exists($plan['qr_image'])): ?>
                            <img src="<?php echo htmlspecialchars($plan['qr_image']); ?>" alt="QR Code" class="mt-4 w-20 h-20 object-contain rounded-lg border border-border" />
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

        </main>
    </div>
</div>

<script>
    document.getElementById('showCreatePlanBtn').addEventListener('click', () => {
        document.getElementById('createPlanForm').style.display = 'block';
    });
    document.getElementById('closeCreatePlanBtn').addEventListener('click', () => {
        document.getElementById('createPlanForm').style.display = 'none';
    });
</script>
</body>
</html>
