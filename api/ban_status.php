<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

$userId = require_login();
$ban = get_ban_status($pdo, $userId);

echo json_encode(["ban"=>$ban]);
