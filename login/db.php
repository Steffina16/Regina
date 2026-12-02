<?php
// Kept for compatibility: gives older code a $pdo connection (now utf8mb4 so emojis work).
require_once __DIR__ . '/../includes/bootstrap.php';
$pdo = db();
