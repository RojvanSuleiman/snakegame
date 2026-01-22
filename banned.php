<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/api/db.php';
require __DIR__ . '/api/auth.php';

$userId = (int)($_SESSION['pending_ban_user_id'] ?? 0);
$ban = null;
if ($userId > 0) {
  $ban = ban_status($pdo, $userId);
}
// clear
unset($_SESSION['pending_ban_user_id']);

function fmt_remaining(string $until): string {
  $t = strtotime($until);
  $diff = $t - time();
  if ($diff <= 0) return '0m';
  $h = intdiv($diff, 3600); $diff %= 3600;
  $m = intdiv($diff, 60);
  if ($h > 0) return $h . 'h ' . $m . 'm';
  return $m . 'm';
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Banned</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page bg-home">
  <div class="card">
    <h2>You are banned</h2>
    <?php if (!$ban): ?>
      <p class="err">Ban not found (it may have expired).</p>
      <a href="login.php">Back to login</a>
    <?php else: ?>
      <?php if (!empty($ban['is_permanent'])): ?>
        <p class="err">You are permanently banned.</p>
      <?php else: ?>
        <p class="err">Temporary ban. Time left: <b><?= htmlspecialchars(fmt_remaining((string)$ban['banned_until'])) ?></b></p>
      <?php endif; ?>
      <?php if (!empty($ban['reason'])): ?>
        <p style="opacity:0.9;">Reason: <?= htmlspecialchars((string)$ban['reason']) ?></p>
      <?php endif; ?>
      <a href="login.php">Back to login</a>
    <?php endif; ?>
  </div>
</body>
</html>
