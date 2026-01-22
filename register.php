<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/api/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $username = trim((string)($_POST["username"] ?? ""));
  $password = (string)($_POST["password"] ?? "");

  if (strlen($username) < 3 || strlen($username) > 32) $error = "Username 3-32 chars.";
  else if (strlen($password) < 6) $error = "Password min 6 chars.";
  else {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    try {
      $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?,?)");
      $stmt->execute([$username, $hash]);
      $_SESSION["user_id"] = (int)$pdo->lastInsertId();
      header("Location: home.php");
      exit;
    } catch (Throwable $e) {
      $error = "Username already exists.";
    }
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Register</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page">
  <div class="card">
    <h2>Create account</h2>
    <?php if($error): ?><p class="err"><?=htmlspecialchars($error)?></p><?php endif; ?>
    <form method="post">
      <input name="username" placeholder="Username" required>
      <input name="password" type="password" placeholder="Password" required>
      <button type="submit">Register</button>
    </form>
    <a href="login.php">Already have an account?</a>
  </div>
</body>
</html>
