<?php
declare(strict_types=1);
header('Content-Type: application/json');

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$userId = require_login($pdo);

$input = json_decode(file_get_contents('php://input'), true);
$roomId = (int)($input['room_id'] ?? 0);

if ($roomId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid room']);
    exit;
}

try {
    /* =====================================
       VERIFY ROOM + READ AI SETTING
       (support multiple schemas)
       ===================================== */

    $allowAI = 1;
    $ownerId = 0;
    $found   = false;

    // schema: owner_id + allow_ai
    try {
        $stmt = $pdo->prepare(
            'SELECT owner_id, allow_ai FROM rooms WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$roomId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $found   = true;
            $ownerId = (int)($row['owner_id'] ?? 0);
            $allowAI = (int)($row['allow_ai'] ?? 1);
        }
    } catch (Throwable $e) {}

    // schema: owner_user_id + ai_enabled
    if (!$found) {
        try {
            $stmt = $pdo->prepare(
                'SELECT owner_user_id, ai_enabled FROM rooms WHERE id = ? LIMIT 1'
            );
            $stmt->execute([$roomId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $found   = true;
                $ownerId = (int)($row['owner_user_id'] ?? 0);
                $allowAI = (int)($row['ai_enabled'] ?? 1);
            }
        } catch (Throwable $e) {}
    }

    // schema: owner_id only
    if (!$found) {
        try {
            $stmt = $pdo->prepare(
                'SELECT owner_id FROM rooms WHERE id = ? LIMIT 1'
            );
            $stmt->execute([$roomId]);
            $val = $stmt->fetchColumn();
            if ($val !== false) {
                $found   = true;
                $ownerId = (int)$val;
                $allowAI = 1;
            }
        } catch (Throwable $e) {}
    }

    if (!$found) {
        http_response_code(404);
        echo json_encode(['error' => 'Room not found']);
        exit;
    }

    /* =====================================
       JOIN USER INTO ROOM (REAL FIX)
       ===================================== */

    $stmt = $pdo->prepare("
        INSERT INTO room_players (room_id, user_id, state_json, updated_at)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            state_json = VALUES(state_json),
            updated_at = NOW()
    ");

    $stmt->execute([
        $roomId,
        $userId,
        json_encode(['alive' => true])
    ]);

    /* =====================================
       SESSION STATE
       ===================================== */

    $_SESSION['room_id']        = $roomId;
    $_SESSION['room_allow_ai']  = $allowAI;
    $_SESSION['room_owner_id']  = $ownerId;

    echo json_encode([
        'ok'        => true,
        'room_id'  => $roomId,
        'allow_ai' => $allowAI
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB error']);
}
