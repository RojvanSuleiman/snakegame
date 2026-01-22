<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json');

$userId = require_login($pdo);

// Ensure stats row exists
$pdo->prepare("INSERT IGNORE INTO user_stats (user_id) VALUES (?)")->execute([$userId]);

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
  http_response_code(400);
  echo json_encode(['error' => 'Invalid JSON']);
  exit;
}

$name = trim((string)($data['name'] ?? 'My Skin'));
$colors = $data['colors'] ?? null;
$sticker = $data['sticker'] ?? null;

if ($name === '') $name = 'My Skin';

if (!is_array($colors)) {
  http_response_code(400);
  echo json_encode(['error' => 'Missing colors']);
  exit;
}

$required = ['head','neck','mid','end','tail'];
foreach ($required as $k) {
  if (!isset($colors[$k]) || !is_string($colors[$k]) || $colors[$k] === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid color: ' . $k]);
    exit;
  }
}

if (!is_array($sticker)) {
  $sticker = ['type' => 'none', 'color_mode' => 'none', 'color' => '#ffd400'];
}

$skinDef = [
  'type' => 'custom',
  'colors' => [
    'head' => (string)$colors['head'],
    'neck' => (string)$colors['neck'],
    'mid'  => (string)$colors['mid'],
    'end'  => (string)$colors['end'],
    'tail' => (string)$colors['tail'],
  ],
  'sticker' => [
    'type' => (string)($sticker['type'] ?? 'none'),
    'color_mode' => (string)($sticker['color_mode'] ?? 'none'),
    'color' => (string)($sticker['color'] ?? '#ffd400')
  ]
];

$COST = 200;

try {
  $pdo->beginTransaction();

  $credits = $pdo->prepare('SELECT credits FROM user_stats WHERE user_id = ? FOR UPDATE');
  $credits->execute([$userId]);
  $cur = (int)$credits->fetchColumn();

  if ($cur < $COST) {
    $pdo->rollBack();
    http_response_code(403);
    echo json_encode(['error' => 'Not enough credits']);
    exit;
  }

  $json = json_encode($skinDef, JSON_UNESCAPED_SLASHES);

  // Insert: support both schemas (skin_json OR data_json)
  $id = 0;
  try {
    $stmt = $pdo->prepare('INSERT INTO custom_skins (user_id, name, skin_json, created_at) VALUES (?, ?, ?, NOW())');
    $stmt->execute([$userId, $name, $json]);
    $id = (int)$pdo->lastInsertId();
  } catch (Throwable $e) {
    // fallback schema
    try {
      $stmt = $pdo->prepare('INSERT INTO custom_skins (user_id, name, data_json, created_at) VALUES (?, ?, ?, NOW())');
      $stmt->execute([$userId, $name, $json]);
      $id = (int)$pdo->lastInsertId();
    } catch (Throwable $e2) {
      // fallback without created_at
      $stmt = $pdo->prepare('INSERT INTO custom_skins (user_id, name, skin_json) VALUES (?, ?, ?)');
      $stmt->execute([$userId, $name, $json]);
      $id = (int)$pdo->lastInsertId();
    }
  }

  if ($id <= 0) {
    // lastInsertId might fail on some configs: fetch latest by user
    try {
      $q = $pdo->prepare('SELECT id FROM custom_skins WHERE user_id = ? ORDER BY id DESC LIMIT 1');
      $q->execute([$userId]);
      $id = (int)$q->fetchColumn();
    } catch (Throwable $e) {}
  }

  $pdo->prepare('UPDATE user_stats SET credits = credits - ? WHERE user_id = ?')->execute([$COST, $userId]);

  $pdo->commit();

  echo json_encode(['success' => true, 'id' => $id]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  echo json_encode(['error' => 'DB error']);
}
