<?php
declare(strict_types=1);

function log_dashboard_access_denial(array $allowedRoles): void
{
    $applicationDirectory = realpath(__DIR__);
    $dataDirectory = getenv('ALLMYSKIN_DATA_DIR') ?: sys_get_temp_dir() . '/allmyskin-' . hash('sha256', __DIR__);

    if (!is_dir($dataDirectory) && !mkdir($dataDirectory, 0700, true) && !is_dir($dataDirectory)) {
        error_log('AllMySkin could not create private storage for a dashboard access-denial event.');
        return;
    }

    $resolvedDataDirectory = realpath($dataDirectory);
    if ($applicationDirectory === false || $resolvedDataDirectory === false ||
        $resolvedDataDirectory === $applicationDirectory ||
        str_starts_with($resolvedDataDirectory, $applicationDirectory . DIRECTORY_SEPARATOR)) {
        error_log('AllMySkin refused to write a dashboard access-denial event to unsafe storage.');
        return;
    }

    $event = [
        'event' => 'restricted_dashboard_access_denied',
        'actorId' => $_SESSION['user']['id'] ?? null,
        'actorRole' => $_SESSION['user']['role'] ?? null,
        'requiredRoles' => $allowedRoles,
        'resource' => basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'unknown')),
        'ipHash' => hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')),
        'timestamp' => gmdate('c'),
    ];
    $encoded = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $path = $resolvedDataDirectory . '/security_events.jsonl';
    $handle = $encoded === false ? false : fopen($path, 'ab');
    if ($handle === false) {
        error_log('AllMySkin could not open the private dashboard access-denial log.');
        return;
    }
    if (!flock($handle, LOCK_EX) || fwrite($handle, $encoded . PHP_EOL) === false || !fflush($handle)) {
        error_log('AllMySkin could not persist a dashboard access-denial event.');
    } else {
        chmod($path, 0600);
    }
    flock($handle, LOCK_UN);
    fclose($handle);
}

function require_dashboard_access(array $allowedRoles): void
{
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', '1800');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);

    $now = time();
    if (isset($_SESSION['last_activity']) && $now - (int) $_SESSION['last_activity'] > 1800) {
        $_SESSION = [];
        session_destroy();
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    }
    $_SESSION['last_activity'] = $now;

    $role = $_SESSION['user']['role'] ?? null;
    if (is_string($role) && !empty($_SESSION['user']['id'])) {
        $dataDirectory = getenv('ALLMYSKIN_DATA_DIR') ?: sys_get_temp_dir() . '/allmyskin-' . hash('sha256', __DIR__);
        $usersContents = @file_get_contents($dataDirectory . '/users.json');
        $users = $usersContents === false ? [] : json_decode($usersContents, true);
        if (!is_array($users)) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Account authorization data is unavailable.');
        }
        $accountRole = null;
        foreach ($users as $account) {
            if (($account['id'] ?? '') === $_SESSION['user']['id']) {
                $accountRole = $account['role'] ?? null;
                break;
            }
        }
        if ($accountRole !== $role) {
            log_dashboard_access_denial($allowedRoles);
            $_SESSION = [];
            session_destroy();
            http_response_code(401);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Account permissions changed. Sign in again.');
        }
    }

    if (!is_string($role) || !in_array($role, $allowedRoles, true)) {
        log_dashboard_access_denial($allowedRoles);
        http_response_code($role === null ? 401 : 403);
        header('Content-Type: text/html; charset=utf-8');
        $message = $role === null
            ? 'Sign in with an authorized account to open this dashboard.'
            : 'Your account is not authorized to open this dashboard.';
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Access denied — AllMySkin</title><body><main><h1>Access denied</h1><p>' .
            htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
            '</p><a href="auth.html">Return to sign in</a></main></body></html>';
        exit;
    }
}
