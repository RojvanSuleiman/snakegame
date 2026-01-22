<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/api/db.php";
require __DIR__ . "/api/auth.php";

$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $username = trim((string)($_POST["username"] ?? ""));
  $password = (string)($_POST["password"] ?? "");

  $stmt = $pdo->prepare("SELECT id, password_hash FROM users WHERE username = ?");
  $stmt->execute([$username]);
  $u = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$u || !password_verify($password, $u["password_hash"])) {
    $error = "Wrong username or password.";
  } else {
    $_SESSION["user_id"] = (int)$u["id"];

    // Bans (force logout + show banned screen)
    $ban = ban_status($pdo, (int)$u['id']);
    if ($ban) {
      // don't keep them logged in
      $_SESSION['pending_ban_user_id'] = (int)$u['id'];
      unset($_SESSION['user_id']);
      header('Location: banned.php');
      exit;
    }

    ensure_session_admin($pdo, (int)$u['id']);
    header("Location: home.php");
    exit;
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Login</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page">
  <div class="card">
    <h2>Login</h2>
    <?php if($error): ?><p class="err"><?=htmlspecialchars($error)?></p><?php endif; ?>
    <form method="post">
      <input name="username" placeholder="Username" required>
      <input name="password" type="password" placeholder="Password" required>
      <button type="submit">Login</button>
    </form>
    <a href="register.php">Create account</a>
  </div>
</body>
</html>
