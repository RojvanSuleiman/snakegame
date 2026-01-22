<?php
declare(strict_types=1);
require __DIR__ . "/guard.php";

require __DIR__ . "/api/db.php";  // PDO connection (already included by guard, but safe)

function fmt_time(int $seconds): string {
  $s = max(0, $seconds);
  $d = intdiv($s, 86400); $s %= 86400;
  $h = intdiv($s, 3600);  $s %= 3600;
  $m = intdiv($s, 60);    $s %= 60;

  $parts = [];
  if ($d) $parts[] = $d . "d";
  if ($h || $d) $parts[] = $h . "h";
  if ($m || $h || $d) $parts[] = $m . "m";
  $parts[] = $s . "s";
  return implode(" ", $parts);
}

// Top 20 global leaderboard
// Score = (best_kills + (best_time_seconds/10)) / 2
$stmt = $pdo->query("
  SELECT
    u.username,
    COALESCE(s.best_kills,0) AS best_kills,
    COALESCE(s.best_time_seconds,0) AS best_time_seconds,
    COALESCE(s.best_length_ft,0) AS best_length_ft,
    ROUND((COALESCE(s.best_kills,0) + (COALESCE(s.best_time_seconds,0)/10)) / 2, 2) AS score
  FROM users u
  LEFT JOIN user_stats s ON s.user_id = u.id
  ORDER BY score DESC, best_kills DESC, best_time_seconds DESC
  LIMIT 20
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
  <title>Snake Arena - Home</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="home">

<div class="homeTop">
  <a class="homeBtn" href="logout.php">Logout</a>
</div>

<div class="homeCenter">
  <div class="homeCard">
    <h1>Snake Arena</h1>
    <p>Survive, trap snakes, collect food, grow bigger.</p>

    <a class="primaryBtn" href="game.php?mode=single">Single Player</a>
    <a class="secondaryBtn" href="online.php">Online Rooms</a>
    <a class="secondaryBtn" href="store.php">Open Store</a>

    <?php if (!empty($_SESSION['is_admin'])): ?>
      <a class="secondaryBtn" href="admin.php">Admin Panel</a>
    <?php endif; ?>
  </div>
</div>


<div class="leaderWrap">
  <div class="leaderCard">
    <h2>Global Leaderboard</h2>
    <p class="leaderHint">
      Score = average of (Best Kills) and (Best Time / 10s).
    </p>

    <div class="leaderTableWrap">
      <table class="leaderTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Player</th>
            <th>Score</th>
            <th>Best Kills</th>
            <th>Best Time</th>
            <th>Best Length</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6" style="text-align:center; opacity:0.8;">No scores yet</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $i => $r): ?>
              <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($r["username"]) ?></td>
                <td><?= htmlspecialchars((string)$r["score"]) ?></td>
                <td><?= (int)$r["best_kills"] ?></td>
                <td><?= htmlspecialchars(fmt_time((int)$r["best_time_seconds"])) ?></td>
                <td><?= (int)$r["best_length_ft"] ?> ft</td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

</body>
</html>
