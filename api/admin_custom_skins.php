<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

require_admin();
$userId = (int)($_GET["user_id"] ?? 0);

$stmt = $pdo->prepare("SELECT id, name FROM custom_skins WHERE user_id = ? ORDER BY id DESC");
$stmt->execute([$userId]);
echo json_encode(["skins"=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
