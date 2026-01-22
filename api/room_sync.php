<?php
declare(strict_types=1);
header('Content-Type: application/json');

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$userId = require_login($pdo);
$roomId = (int)($_SESSION['room_id'] ?? 0);
if ($roomId <= 0) {
  http_response_code(400);
  echo json_encode(['error' => 'Not in a room']);
  exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$state = $input['state'] ?? null;
if (!is_array($state)) $state = null;

// Optional: pellets to drop (e.g. when a snake dies)
// Expected: drops = [ {x:float, y:float, value:int}, ... ]
$drops = $input['drops'] ?? null;
if (!is_array($drops)) $drops = [];

// ---------------------------
// Keep room alive (best-effort)
// ---------------------------
try {
  $pdo->prepare('UPDATE rooms SET last_active_at = NOW() WHERE id = ?')->execute([$roomId]);
} catch (Throwable $e) {
  try { $pdo->prepare('UPDATE rooms SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$roomId]); } catch (Throwable $e2) {}
}

// ---------------------------
// Upsert player state
// ---------------------------
$json = json_encode($state ?: ['alive' => true]);

$upserted = false;
try {
  $pdo->prepare(
    'INSERT INTO room_players (room_id, user_id, state_json, last_seen) VALUES (?,?,?,CURRENT_TIMESTAMP)
     ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), last_seen = CURRENT_TIMESTAMP'
  )->execute([$roomId, $userId, $json]);
  $upserted = true;
} catch (Throwable $e) {}

if (!$upserted) {
  try {
    $pdo->prepare(
      'INSERT INTO room_players (room_id, user_id, state_json) VALUES (?,?,?)
       ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP'
    )->execute([$roomId, $userId, $json]);
    $upserted = true;
  } catch (Throwable $e) {}
}

if (!$upserted) {
  try { $pdo->prepare('INSERT IGNORE INTO room_players (room_id, user_id, state_json) VALUES (?,?,?)')->execute([$roomId, $userId, $json]); } catch (Throwable $e) {}
}

// ---------------------------
// Insert pellet drops (best-effort)
// ---------------------------
if (!empty($drops)) {
  try {
    $ins = $pdo->prepare('INSERT INTO room_pellets (room_id, x, y, value) VALUES (?,?,?,?)');
    foreach ($drops as $p) {
      if (!is_array($p)) continue;
      $x = (float)($p['x'] ?? 0);
      $y = (float)($p['y'] ?? 0);
      $v = (int)($p['value'] ?? 1);
      if ($v < 1) $v = 1;
      // ignore obviously bad coords
      if ($x <= 0 || $y <= 0) continue;
      $ins->execute([$roomId, $x, $y, $v]);
    }
  } catch (Throwable $e) {
    // ignore if table missing
  }
}

// cleanup inactive players (best-effort)
try {
  $pdo->prepare("DELETE FROM room_players WHERE room_id = ? AND last_seen < (NOW() - INTERVAL 6 SECOND)")->execute([$roomId]);
} catch (Throwable $e) {
  try {
    $pdo->prepare("DELETE FROM room_players WHERE room_id = ? AND updated_at < (NOW() - INTERVAL 6 SECOND)")->execute([$roomId]);
  } catch (Throwable $e2) {}
}


// ---------------------------
// Auto-delete room if empty (real users only; NPCs are not stored in DB)
// Also handle room deleted elsewhere.
// ---------------------------
try {
  // If room row is gone, clear session and stop.
  $exists = false;
  try {
    $st = $pdo->prepare('SELECT 1 FROM rooms WHERE id = ? LIMIT 1');
    $st->execute([$roomId]);
    $exists = ($st->fetchColumn() !== false);
  } catch (Throwable $e) {}

  if (!$exists) {
    unset($_SESSION['room_id'], $_SESSION['room_allow_ai'], $_SESSION['room_owner_id']);
    http_response_code(410);
    echo json_encode(['error' => 'Room closed']);
    exit;
  }

  $stmt = $pdo->prepare('SELECT COUNT(*) FROM room_players WHERE room_id = ?');
  $stmt->execute([$roomId]);
  $realUsersLeft = (int)$stmt->fetchColumn();

  if ($realUsersLeft <= 0) {
    try { $pdo->prepare('DELETE FROM room_pellets WHERE room_id = ?')->execute([$roomId]); } catch (Throwable $e) {}
    try { $pdo->prepare('DELETE FROM room_players WHERE room_id = ?')->execute([$roomId]); } catch (Throwable $e) {}
    try { $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$roomId]); } catch (Throwable $e) {}

    unset($_SESSION['room_id'], $_SESSION['room_allow_ai'], $_SESSION['room_owner_id']);
    http_response_code(410);
    echo json_encode(['error' => 'Room closed']);
    exit;
  }
} catch (Throwable $e) {
  // ignore
}

// ---------------------------
// Fetch room AI setting (support multiple schemas)
// ---------------------------
$allowAI = 1;
$foundAllow = false;

try {
  $st = $pdo->prepare('SELECT allow_ai FROM rooms WHERE id = ? LIMIT 1');
  $st->execute([$roomId]);
  $val = $st->fetchColumn();
  if ($val !== false) { $foundAllow = true; $allowAI = (int)$val; }
} catch (Throwable $e) {}

if (!$foundAllow) {
  try {
    $st = $pdo->prepare('SELECT ai_enabled FROM rooms WHERE id = ? LIMIT 1');
    $st->execute([$roomId]);
    $val = $st->fetchColumn();
    if ($val !== false) { $foundAllow = true; $allowAI = (int)$val; }
  } catch (Throwable $e) {}
}

$_SESSION['room_allow_ai'] = ($allowAI === 1) ? 1 : 0;

// ---------------------------
// Fetch other players
// ---------------------------
$players = [];
try {
  $stmt = $pdo->prepare('SELECT rp.user_id, u.username, rp.state_json FROM room_players rp JOIN users u ON u.id = rp.user_id WHERE rp.room_id = ?');
  $stmt->execute([$roomId]);
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $uid = (int)($row['user_id'] ?? 0);
    if ($uid === $userId) continue;
    $players[] = [
      'user_id' => $uid,
      'username' => (string)($row['username'] ?? ''),
      'state' => json_decode((string)($row['state_json'] ?? '{}'), true)
    ];
  }
} catch (Throwable $e) {}

// ---------------------------
// Fetch pellets (shared food)
// ---------------------------
$pellets = [];
try {
  $st = $pdo->prepare('SELECT id, x, y, value FROM room_pellets WHERE room_id = ? ORDER BY id ASC LIMIT 800');
  $st->execute([$roomId]);
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $pellets[] = [
      'id' => (int)$r['id'],
      'x' => (float)$r['x'],
      'y' => (float)$r['y'],
      'value' => (int)$r['value'],
    ];
  }
} catch (Throwable $e) {}

echo json_encode([
  'ok' => true,
  'allow_ai' => ($allowAI === 1),
  'players' => $players,
  'pellets' => $pellets
]);
