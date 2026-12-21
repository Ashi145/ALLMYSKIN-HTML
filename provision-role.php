<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$usage = "Usage: php provision-role.php <email> <role> <operator-reference>\n";
if ($argc !== 4) {
    fwrite(STDERR, $usage);
    exit(2);
}

$email = strtolower(trim($argv[1]));
$role = trim($argv[2]);
$operatorReference = trim($argv[3]);
$allowedRoles = ['buyer', 'seller', 'admin', 'super_admin', 'moderator', 'support_staff'];
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, $allowedRoles, true) ||
    $operatorReference === '' || strlen($operatorReference) > 120) {
    fwrite(STDERR, "Invalid email, role, or operator reference.\n" . $usage);
    exit(2);
}

$dataDirectory = getenv('ALLMYSKIN_DATA_DIR') ?: sys_get_temp_dir() . '/allmyskin-' . hash('sha256', __DIR__);
if (!is_dir($dataDirectory) && !mkdir($dataDirectory, 0700, true) && !is_dir($dataDirectory)) {
    fwrite(STDERR, "Private data storage could not be created.\n");
    exit(1);
}
$resolvedDataDirectory = realpath($dataDirectory);
$resolvedApplicationDirectory = realpath(__DIR__);
if ($resolvedDataDirectory === false || $resolvedApplicationDirectory === false ||
    $resolvedDataDirectory === $resolvedApplicationDirectory ||
    str_starts_with($resolvedDataDirectory, $resolvedApplicationDirectory . DIRECTORY_SEPARATOR)) {
    fwrite(STDERR, "Private data storage must be outside the application directory.\n");
    exit(1);
}

$lock = fopen($resolvedDataDirectory . '/.role-provision.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) {
    fwrite(STDERR, "Could not lock role-provisioning records.\n");
    exit(1);
}

$usersPath = $resolvedDataDirectory . '/users.json';
$usersContents = is_file($usersPath) ? file_get_contents($usersPath) : '[]';
$users = $usersContents === false ? null : json_decode($usersContents, true);
if (!is_array($users)) {
    flock($lock, LOCK_UN);
    fclose($lock);
    fwrite(STDERR, "User records are unavailable or invalid.\n");
    exit(1);
}

$targetIndex = null;
foreach ($users as $index => $user) {
    if (strtolower((string) ($user['email'] ?? '')) === $email) {
        $targetIndex = $index;
        break;
    }
}
if ($targetIndex === null) {
    flock($lock, LOCK_UN);
    fclose($lock);
    fwrite(STDERR, "No account matches that email.\n");
    exit(1);
}
if (($users[$targetIndex]['role'] ?? '') === $role) {
    flock($lock, LOCK_UN);
    fclose($lock);
    fwrite(STDOUT, "No change: the account already has role '$role'.\n");
    exit(0);
}

$originalUsers = $users;
$previousRole = (string) ($users[$targetIndex]['role'] ?? '');
$users[$targetIndex]['role'] = $role;
$temporaryPath = tempnam($resolvedDataDirectory, 'role_');
$encodedUsers = json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
if ($temporaryPath === false || $encodedUsers === false ||
    file_put_contents($temporaryPath, $encodedUsers, LOCK_EX) === false) {
    if (is_string($temporaryPath) && is_file($temporaryPath)) unlink($temporaryPath);
    flock($lock, LOCK_UN);
    fclose($lock);
    fwrite(STDERR, "Could not prepare the role update.\n");
    exit(1);
}
chmod($temporaryPath, 0600);
if (!rename($temporaryPath, $usersPath)) {
    unlink($temporaryPath);
    flock($lock, LOCK_UN);
    fclose($lock);
    fwrite(STDERR, "Could not save the role update.\n");
    exit(1);
}
chmod($usersPath, 0600);

$systemActor = 'unknown';
if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
    $systemAccount = posix_getpwuid(posix_geteuid());
    if (is_array($systemAccount) && !empty($systemAccount['name'])) $systemActor = (string) $systemAccount['name'];
}
$event = [
    'event' => 'staff_role_provisioned',
    'operatorSystemUser' => $systemActor,
    'operatorReference' => $operatorReference,
    'targetUserId' => (string) ($users[$targetIndex]['id'] ?? ''),
    'targetEmail' => $email,
    'previousRole' => $previousRole,
    'newRole' => $role,
    'timestamp' => gmdate('c'),
];
$encodedEvent = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
$auditPath = $resolvedDataDirectory . '/security_events.jsonl';
$audit = $encodedEvent === false ? false : fopen($auditPath, 'ab');
$auditSaved = $audit !== false &&
    flock($audit, LOCK_EX) &&
    fwrite($audit, $encodedEvent . PHP_EOL) !== false &&
    fflush($audit);
if ($audit !== false) {
    if ($auditSaved) chmod($auditPath, 0600);
    flock($audit, LOCK_UN);
    fclose($audit);
}
if (!$auditSaved) {
    $restorePath = tempnam($resolvedDataDirectory, 'restore_');
    $encodedOriginalUsers = json_encode($originalUsers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $restored = $restorePath !== false && $encodedOriginalUsers !== false &&
        file_put_contents($restorePath, $encodedOriginalUsers, LOCK_EX) !== false;
    if ($restored) {
        chmod($restorePath, 0600);
        $restored = rename($restorePath, $usersPath);
        if ($restored) chmod($usersPath, 0600);
    }
    if (!$restored && is_string($restorePath) && is_file($restorePath)) unlink($restorePath);
    flock($lock, LOCK_UN);
    fclose($lock);
    fwrite(STDERR, $restored
        ? "Role update rolled back because audit logging failed.\n"
        : "Role update and audit logging failed; operator recovery is required.\n");
    exit(1);
}

flock($lock, LOCK_UN);
fclose($lock);
fwrite(STDOUT, "Updated $email: $previousRole -> $role. Active sessions are invalidated on their next request.\n");
