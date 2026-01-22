<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

require_admin();

$stmt = $pdo->query("
  SELECT u.id, u.username, COALESCE(s.credits,0) credits
  FROM users u
  LEFT JOIN user_stats s ON s.user_id = u.id
  ORDER BY u.username ASC
");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode(["users"=>$users]);
