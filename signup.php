<?php
session_start();

// ================= DATABASE CONNECTION =================
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ecom";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$error = "";

// ================= SIGNUP LOGIC =================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $pass      = $_POST['password'] ?? '';
    $cpass     = $_POST['confirm_password'] ?? '';

    if (empty($full_name) || empty($email) || empty($pass) || empty($cpass)) {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } elseif ($pass !== $cpass) {
        $error = "Passwords do not match.";
    } else {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = "Email already registered.";
        }
        $stmt->close();
    }

    // ================= INSERT USER =================
    if (!$error) {
        $password_hash = password_hash($pass, PASSWORD_DEFAULT);
        $confirm_hash  = password_hash($cpass, PASSWORD_DEFAULT);
        $role = "user";

        $stmt = $conn->prepare(
            "INSERT INTO users (full_name, email, password_hash, confirm_password_hash, role)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("sssss", $full_name, $email, $password_hash, $confirm_hash, $role);

        if ($stmt->execute()) {
            header("Location: main.php");
            exit;
        } else {
            $error = "Something went wrong. Please try again.";
        }
        $stmt->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Create Account</title>
    <link rel="stylesheet" href="./assets/style/style.css" />
</head>

<body>
<div id="root">
    <div class="min-h-screen bg-background flex items-center justify-center p-4">
        <div class="relative w-full max-w-md animate-fade-up">
            <div class="bg-card border border-border rounded-2xl p-8 card-glow">

                <div class="flex justify-center mb-8">
                    <img src="./assets/images/logo.jpg" alt="Ecom Logo" class="h-20 w-auto object-contain" />
                </div>

                <h1 class="text-2xl font-bold text-center mb-2">Create Account</h1>
                <p class="text-muted-foreground text-center mb-8">
                    Join us and start earning today
                </p>

                <?php if ($error): ?>
                    <div style="color:red; text-align:center; margin-bottom:15px;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="signup.php" class="space-y-5">

                    <div>
                        <label class="block text-sm font-medium mb-2">Full Name</label>
                        <input
                            type="text"
                            name="full_name"
                            required
                            value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                            placeholder="Enter your name"
                            class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Email Address</label>
                        <input
                            type="email"
                            name="email"
                            required
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            placeholder="Enter your email"
                            class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Password</label>
                        <input
                            type="password"
                            name="password"
                            required
                            placeholder="Enter your password"
                            class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Confirm Password</label>
                        <input
                            type="password"
                            name="confirm_password"
                            required
                            placeholder="Confirm your password"
                            class="flex h-12 w-full rounded-lg border border-border bg-secondary px-4 py-3"
                        />
                    </div>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center w-full h-12 rounded-lg gradient-gold font-bold hover:scale-105 transition"
                    >
                        Create Account
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <p class="text-muted-foreground">
                        Already have an account?
                        <a href="login.php" class="text-primary font-semibold ml-2 hover:underline">
                            Sign In
                        </a>
                    </p>
                </div>

            </div>
        </div>
    </div>
</div>
</body>
</html>
