<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

/**
 * Shared auth helpers for API + pages.
 * IMPORTANT: api/db.php must be included before calling these functions.
 */

if (!function_exists('is_admin_username')) {
  function is_admin_username(string $username): bool {
    // Admin requested by user
    return $username === 'Rojvan Suleiman';
  }
}

if (!function_exists('ensure_session_admin')) {
  function ensure_session_admin(PDO $pdo, int $userId): void {
    if (isset($_SESSION['is_admin'])) return;

    try {
      $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
      $stmt->execute([$userId]);
      $u = $stmt->fetch(PDO::FETCH_ASSOC);
      $_SESSION['is_admin'] = $u ? is_admin_username((string)$u['username']) : false;
    } catch (Throwable $e) {
      $_SESSION['is_admin'] = false;
    }
  }
}

/**
 * Returns null if not banned; else array with:
 *   is_permanent (bool), banned_until (string|null), reason (string)
 *
 * Defensive: works even if user_bans table/columns do not exist.
 */
if (!function_exists('ban_status')) {
  function ban_status(PDO $pdo, int $userId): ?array {
    try {
      $stmt = $pdo->prepare('SELECT banned_until, reason FROM user_bans WHERE user_id = ? LIMIT 1');
      $stmt->execute([$userId]);
      $b = $stmt->fetch(PDO::FETCH_ASSOC);
      if (!$b) return null;

      // Permanent ban = banned_until IS NULL
      if (!array_key_exists('banned_until', $b) || $b['banned_until'] === null) {
        return [
          'is_permanent' => true,
          'banned_until' => null,
          'reason' => (string)($b['reason'] ?? '')
        ];
      }

      $untilTs = strtotime((string)$b['banned_until']);
      if ($untilTs !== false && $untilTs > time()) {
        return [
          'is_permanent' => false,
          'banned_until' => (string)$b['banned_until'],
          'reason' => (string)($b['reason'] ?? '')
        ];
      }

      // expired -> remove (best effort)
      try {
        $pdo->prepare('DELETE FROM user_bans WHERE user_id = ?')->execute([$userId]);
      } catch (Throwable $e) {}
      return null;
    } catch (Throwable $e) {
      // Schema mismatch -> treat as not banned
      return null;
    }
  }
}

if (!function_exists('require_login')) {
  function require_login(PDO $pdo): int {
    if (!isset($_SESSION['user_id'])) {
      http_response_code(401);
      echo json_encode(['error' => 'Not logged in']);
      exit;
    }

    $userId = (int)$_SESSION['user_id'];

    $ban = ban_status($pdo, $userId);
    if ($ban) {
      $_SESSION = [];
      if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
      }
      session_destroy();

      http_response_code(403);
      echo json_encode(['error' => 'BANNED', 'ban' => $ban]);
      exit;
    }

    ensure_session_admin($pdo, $userId);
    return $userId;
  }
}

if (!function_exists('require_admin')) {
  function require_admin(PDO $pdo): int {
    $userId = require_login($pdo);
    if (empty($_SESSION['is_admin'])) {
      http_response_code(403);
      echo json_encode(['error' => 'Admin only']);
      exit;
    }
    return $userId;
  }
}
