<?php
$host = 'sql202.infinityfree.com';
$port = 3306;
$dbname = 'if0_43712521_hiuterbang';
$username = 'if0_43712521';
$password = 'fika0207';

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('Error: ' . $e->getMessage());
}
?>
