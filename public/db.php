<?php
// ============================================================
// LOAD COMPOSER AND ENVIRONMENT VARIABLES
// ============================================================
require_once __DIR__ . '/vendor/autoload.php'; // <-- UNCOMMENTED

use Dotenv\Dotenv;

// Loads .env only if it exists (silently skipped on Railway)
$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->safeLoad();

// Reads a variable from $_ENV, $_SERVER, or getenv() — whichever exists
function env(string $key, $default = null) {
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return ($val === false || $val === null || $val === '') ? $default : $val;
}

// ============================================================
// DATABASE CONFIGURATION
// ============================================================
$db_host = env('DB_HOST', env('MYSQLHOST', 'localhost'));
$db_port = (int) env('DB_PORT', env('MYSQLPORT', 3306));
$db_user = env('DB_USER', env('MYSQLUSER', 'root'));
$db_pass = env('DB_PASS', env('MYSQLPASSWORD', ''));
$db_name = env('DB_NAME', env('MYSQLDATABASE', 'thunderbolt_db'));

// We use try-catch so if it fails, it prints the error instead of a 500 page
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
} catch (Exception $e) {
    die("DATABASE ERROR: " . $e->getMessage());
}

$conn->set_charset("utf8mb4");

// ============================================================
// EMAIL CONFIGURATION
// ============================================================
define('MAIL_HOST',       env('MAIL_HOST', 'smtp.gmail.com'));
define('MAIL_PORT', (int) env('MAIL_PORT', 587));
define('MAIL_USERNAME',   env('MAIL_USERNAME', ''));
define('MAIL_PASSWORD',   env('MAIL_PASSWORD', ''));
define('MAIL_ENCRYPTION', env('MAIL_ENCRYPTION', 'tls'));

// ============================================================
// ADMIN LOGIN CREDENTIALS
// ============================================================
define('ADMIN_EMAIL',    env('ADMIN_EMAIL', ''));
define('ADMIN_PASSWORD', env('ADMIN_PASSWORD', ''));
?>
