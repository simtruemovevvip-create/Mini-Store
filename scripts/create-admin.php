<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$email = strtolower(trim((string)($argv[1] ?? '')));
$password = (string)($argv[2] ?? '');
$name = trim((string)($argv[3] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || $name === '') {
    fwrite(STDERR, 'Usage: php scripts/create-admin.php admin@example.com "PasswordAtLeast12" "Admin Name"' . PHP_EOL);
    exit(1);
}
$db = app_store();
MarketplaceSchema::ensure($db);
if ($db->find('Users', 'email', $email)) { fwrite(STDERR, 'Email already exists.' . PHP_EOL); exit(1); }
$db->append('Users', [
    'user_id' => bin2hex(random_bytes(10)),
    'email' => $email,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    'name' => $name,
    'role' => 'admin',
    'status' => 'active',
    'created_at' => date(DATE_ATOM),
    'updated_at' => date(DATE_ATOM)
]);
echo 'Admin created: ' . $email . PHP_EOL;
