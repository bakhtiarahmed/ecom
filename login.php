<?php
session_start();

// ================= DB CONFIG =================
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ecom";

// ================= CONNECT DB =================
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// ================= ALREADY LOGGED IN =================
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: admin.php");
    } else {
        header("Location: main.php");
    }
    exit;
}

$error = "";

// ================= LOGIN PROCESS =================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if (empty($email) || empty($pass)) {
        $error = "Please enter both email and password.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } else {

        // 👇 FETCH USER WITH ROLE
        $stmt = $conn->prepare(
            "SELECT id, full_name, password_hash, role 
             FROM users 
             WHERE email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows === 1) {

            $stmt->bind_result($id, $full_name, $password_hash, $role);
            $stmt->fetch();

            if (password_verify($pass, $password_hash)) {

                // ✅ LOGIN SUCCESS
                $_SESSION['user_id']   = $id;
                $_SESSION['user_name'] = $full_name;
                $_SESSION['role']      = $role;

                // 🔁 ROLE BASED REDIRECT
                if ($role === 'admin') {
                    header("Location: admin.php");
                } else {
                    header("Location: main.php");
                }
                exit;

            } else {
                $error = "Incorrect password.";
            }

        } else {
            $error = "Email not registered.";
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
    <title>Login</title>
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

                <h1 class="text-2xl font-bold text-center mb-2">Welcome Back</h1>
                <p class="text-muted-foreground text-center mb-8">
                    Sign in to access your dashboard
                </p>

                <?php if ($error): ?>
                    <div style="color:red; text-align:center; margin-bottom:15px;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="space-y-5">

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

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center w-full h-12 rounded-lg gradient-gold font-bold hover:scale-105 transition"
                    >
                        Sign In
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <p class="text-muted-foreground">
                        Don't have an account?
                        <a href="signup.php" class="text-primary font-semibold ml-2 hover:underline">
                            Sign Up
                        </a>
                    </p>
                </div>

            </div>
        </div>
    </div>
</div>
</body>
</html>
