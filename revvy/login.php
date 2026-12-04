<?php
require_once "db.php";

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Please enter email and password.";
    } else {
        $stmt = $conn->prepare(
            "SELECT user_id, full_name, password_hash, role FROM users WHERE email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user["password_hash"])) {
            session_regenerate_id(true);
            $_SESSION["user_id"]   = $user["user_id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["role"]      = $user["role"];

            header("Location: index.php");   // index.php sends logged-in users to home.php
            exit;
        } else {
            $error = "Wrong email or password.";
        }
    }
}

$page_title = "Log in - REVVY.IN";
include "header.php";
?>

<section class="auth-wrap">
    <div class="auth-side">
        <span class="eyebrow">WELCOME BACK</span>
        <h2>BACK TO THE <em>GARAGE.</em></h2>
        <p>Log in to order from the store, list cars for sale, post your wish list and manage your collection.</p>
        <div class="auth-stamp">REV<span>VY</span></div>
    </div>

    <div class="auth-form-area">
        <div class="auth-card">
            <h1>LOG IN</h1>

            <?php if (isset($_GET["registered"])): ?>
                <div class="alert alert-success"><p>Account created! Please log in.</p></div>
            <?php endif; ?>

            <?php if (isset($_GET["loggedout"])): ?>
                <div class="alert alert-success"><p>You have been logged out.</p></div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><p><?php echo htmlspecialchars($error); ?></p></div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>

                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>

                <button type="submit" class="btn btn-primary">Log in</button>
            </form>

            <p class="auth-note">New here? <a href="register.php">Create an account</a></p>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>
