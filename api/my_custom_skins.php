<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

$userId = require_login($pdo);

$rows = [];
// Try skin_json schema
try {
  $stmt = $pdo->prepare("SELECT id, name, skin_json, created_at FROM custom_skins WHERE user_id = ? ORDER BY id DESC");
  $stmt->execute([$userId]);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $col = 'skin_json';
} catch (Throwable $e) {
  // Fallback data_json schema
  $stmt = $pdo->prepare("SELECT id, name, data_json, created_at FROM custom_skins WHERE user_id = ? ORDER BY id DESC");
  $stmt->execute([$userId]);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $col = 'data_json';
}

$skins = [];
foreach ($rows as $r) {
  $skins[] = [
    "id" => (int)$r["id"],
    "name" => (string)$r["name"],
    "skin" => json_decode((string)$r[$col], true) ?: null,
    "created_at" => (string)($r["created_at"] ?? ""),
  ];
}

echo json_encode(["skins"=>$skins]);
