<?php
declare(strict_types=1);
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

require_login($pdo);
$input = json_decode(file_get_contents('php://input'), true);
$pass = preg_replace('/\D+/', '', (string)($input['password'] ?? ''));

if (!preg_match('/^[0-9]{6,}$/', $pass)) {
  http_response_code(400);
  echo json_encode(['error' => 'Password must be minimum 6 digits']);
  exit;
}

$rooms = [];

try {
  // Try fingerprint schema first
  try {
    $fingerprint = hash('sha256', $pass);

    // Try different activity columns
    $queries = [
      'SELECT r.id, r.allow_ai, u.username AS owner
       FROM rooms r JOIN users u ON u.id = r.owner_id
       WHERE r.password_fingerprint = ?
       AND r.updated_at >= (NOW() - INTERVAL 10 MINUTE)
       ORDER BY r.updated_at DESC',
      'SELECT r.id, r.allow_ai, u.username AS owner
       FROM rooms r JOIN users u ON u.id = r.owner_id
       WHERE r.password_fingerprint = ?
       AND r.last_active_at >= (NOW() - INTERVAL 10 MINUTE)
       ORDER BY r.last_active_at DESC',
      'SELECT r.id, r.allow_ai, u.username AS owner
       FROM rooms r JOIN users u ON u.id = r.owner_id
       WHERE r.password_fingerprint = ?
       ORDER BY r.id DESC'
    ];

    $rows = null;
    foreach ($queries as $q) {
      try {
        $stmt = $pdo->prepare($q);
        $stmt->execute([$fingerprint]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
      } catch (Throwable $e) {}
    }

    if (is_array($rows)) {
      foreach ($rows as $row) {
        $rooms[] = [
          'id' => (int)$row['id'],
          'owner' => (string)$row['owner'],
          'allow_ai' => (int)($row['allow_ai'] ?? 0) === 1
        ];
      }
      echo json_encode(['ok'=>true, 'rooms'=>$rooms]);
      exit;
    }
  } catch (Throwable $e1) {}

  // Fallback: plain password schema (owner_user_id/password/ai_enabled)
  try {
    $stmt = $pdo->prepare('
      SELECT r.id, r.ai_enabled, u.username AS owner
      FROM rooms r JOIN users u ON u.id = r.owner_user_id
      WHERE r.password = ?
      ORDER BY r.id DESC
    ');
    $stmt->execute([$pass]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $rooms[] = [
        'id' => (int)$row['id'],
        'owner' => (string)$row['owner'],
        'allow_ai' => (int)($row['ai_enabled'] ?? 0) === 1
      ];
    }
    echo json_encode(['ok'=>true, 'rooms'=>$rooms]);
    exit;
  } catch (Throwable $e2) {}

  // Last fallback: plain password schema (owner_id/password/allow_ai)
  $stmt = $pdo->prepare('
    SELECT r.id, r.allow_ai, u.username AS owner
    FROM rooms r JOIN users u ON u.id = r.owner_id
    WHERE r.password = ?
    ORDER BY r.id DESC
  ');
  $stmt->execute([$pass]);
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $rooms[] = [
      'id' => (int)$row['id'],
      'owner' => (string)$row['owner'],
      'allow_ai' => (int)($row['allow_ai'] ?? 0) === 1
    ];
  }

  echo json_encode(['ok'=>true, 'rooms'=>$rooms]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error'=>'DB error']);
}
