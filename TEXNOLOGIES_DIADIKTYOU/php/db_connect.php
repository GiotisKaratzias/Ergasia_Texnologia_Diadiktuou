<?php
// php/db_connect.php

// Προσπαθούμε να διαβάσουμε από τα πιο συνηθισμένα envs (docker-compose):
$DB_HOST = getenv('DB_HOST') ?: getenv('MYSQL_HOST') ?: 'db';
$DB_NAME = getenv('DB_NAME') ?: getenv('MYSQL_DATABASE') ?: 'demo_site';
$DB_USER = getenv('DB_USER') ?: getenv('MYSQL_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: getenv('MYSQL_PASSWORD') ?: getenv('MYSQL_ROOT_PASSWORD') ?: '';

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

// --- PDO σύνδεση 
try {
  $dsn = "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4";
  $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (Throwable $e) {
  
}
