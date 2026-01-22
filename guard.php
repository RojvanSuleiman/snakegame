<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
require __DIR__ . '/api/db.php';
require __DIR__ . '/api/auth.php';
$ban = ban_status($pdo, (int)$_SESSION['user_id']);
if ($ban) {
  $_SESSION['pending_ban_user_id'] = (int)$_SESSION['user_id'];
  unset($_SESSION['user_id']);
  header('Location: banned.php');
  exit;
}
ensure_session_admin($pdo, (int)$_SESSION['user_id']);
