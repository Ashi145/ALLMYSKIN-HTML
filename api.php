<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: no-store');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

function notify_roles(array $roles, string $category, string $title, string $message, ?string $entityReference = null): void
{
    foreach (json_store('users') as $user) {
        if (in_array($user['role'] ?? '', $roles, true) && !empty($user['id'])) {
            create_notification((string) $user['id'], $category, $title, $message, $entityReference);
        }
    }
}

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

$dataDirectory = getenv('ALLMYSKIN_DATA_DIR') ?: sys_get_temp_dir() . '/allmyskin-' . hash('sha256', __DIR__);
if (!is_dir($dataDirectory)) {
    if (!mkdir($dataDirectory, 0700, true) && !is_dir($dataDirectory)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Private data storage is unavailable.']);
        exit;
    }
}
$resolvedDataDirectory = realpath($dataDirectory);
$resolvedApplicationDirectory = realpath(__DIR__);
if ($resolvedDataDirectory === false || $resolvedApplicationDirectory === false ||
    $resolvedDataDirectory === $resolvedApplicationDirectory ||
    str_starts_with($resolvedDataDirectory, $resolvedApplicationDirectory . DIRECTORY_SEPARATOR)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Private data storage must be outside the public application directory.']);
    exit;
}
$dataDirectory = $resolvedDataDirectory;

function json_store(string $name, array $fallback = []): array
{
    global $dataDirectory;
    $path = $dataDirectory . '/' . $name . '.json';
    if (!is_file($path)) {
        $created = file_put_contents($path, json_encode($fallback, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
        if ($created === false) response(['success' => false, 'error' => 'Private data storage could not be initialized.'], 500);
        chmod($path, 0600);
    }
    $contents = file_get_contents($path);
    if ($contents === false) response(['success' => false, 'error' => 'Private data storage could not be read.'], 500);
    $value = json_decode($contents, true);
    if (!is_array($value)) response(['success' => false, 'error' => 'Private data storage contains invalid JSON.'], 500);
    return $value;
}

function save_store(string $name, array $value): bool
{
    global $dataDirectory;
    $path = $dataDirectory . '/' . $name . '.json';
    $temporary = tempnam($dataDirectory, 'tmp_');
    if ($temporary === false) return false;
    $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($encoded === false || file_put_contents($temporary, $encoded, LOCK_EX) === false) {
        unlink($temporary);
        return false;
    }
    chmod($temporary, 0600);
    $result = rename($temporary, $path);
    if ($result) chmod($path, 0600);
    if (!$result) unlink($temporary);
    return $result;
}

function acquire_marketplace_lock()
{
    global $dataDirectory;
    $lock = fopen($dataDirectory . '/.marketplace.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        response(['success' => false, 'error' => 'Marketplace records are temporarily busy. Please retry.'], 503);
    }
    return $lock;
}

function release_marketplace_lock($lock): void
{
    flock($lock, LOCK_UN);
    fclose($lock);
}

function require_csrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if ($provided === '' || $expected === '' || !hash_equals($expected, $provided)) {
        log_api_access_denial(['valid_csrf_token']);
        response(['success' => false, 'error' => 'Your session expired. Refresh and try again.'], 419);
    }
}

function require_role(string $role): void
{
    if (empty($_SESSION['user'])) {
        response(['success' => false, 'error' => 'Please sign in.'], 401);
    }
    if (($_SESSION['user']['role'] ?? '') !== $role) {
        log_api_access_denial([$role]);
        response(['success' => false, 'error' => 'You are not authorized to perform this action.'], 403);
    }
}

function require_any_role(array $roles): void
{
    $role = $_SESSION['user']['role'] ?? '';
    if (empty($_SESSION['user'])) {
        response(['success' => false, 'error' => 'Please sign in.'], 401);
    }
    if (!in_array($role, $roles, true)) {
        log_api_access_denial($roles);
        response(['success' => false, 'error' => 'You are not authorized to perform this action.'], 403);
    }
}

function audit_event(?string $actorId, string $action, string $entityType, string $entityId, array $context = []): void
{
    $events = json_store('audit');
    $events[] = [
        'actorId' => $actorId,
        'action' => $action,
        'entityType' => $entityType,
        'entityId' => $entityId,
        'context' => $context,
        'timestamp' => gmdate('c'),
    ];
    if (count($events) > 20000) $events = array_slice($events, -20000);
    if (!save_store('audit', $events)) {
        response(['success' => false, 'error' => 'Could not securely record this action.'], 500);
    }
}

function log_api_access_denial(array $requiredRoles): void
{
    global $dataDirectory;
    $event = [
        'event' => 'restricted_api_access_denied',
        'actorId' => $_SESSION['user']['id'] ?? null,
        'actorRole' => $_SESSION['user']['role'] ?? null,
        'requiredRoles' => $requiredRoles,
        'resource' => 'api:' . (string) ($_GET['action'] ?? 'unknown'),
        'ipHash' => hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')),
        'timestamp' => gmdate('c'),
    ];
    $encoded = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $handle = $encoded === false ? false : fopen($dataDirectory . '/security_events.jsonl', 'ab');
    if ($handle === false) {
        error_log('AllMySkin could not open the private API access-denial log.');
        return;
    }
    if (!flock($handle, LOCK_EX) || fwrite($handle, $encoded . PHP_EOL) === false || !fflush($handle)) {
        error_log('AllMySkin could not persist an API access-denial event.');
    } else {
        chmod($dataDirectory . '/security_events.jsonl', 0600);
    }
    flock($handle, LOCK_UN);
    fclose($handle);
}

function consume_rate_limit(string $scope, int $limit, int $windowSeconds): bool
{
    global $dataDirectory;
    $lock = fopen($dataDirectory . '/.rate-limits.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        response(['success' => false, 'error' => 'Security controls are temporarily unavailable.'], 503);
    }
    $now = time();
    $limits = json_store('rate_limits');
    $record = $limits[$scope] ?? ['count' => 0, 'startedAt' => $now];
    if (($now - (int) $record['startedAt']) >= $windowSeconds) $record = ['count' => 0, 'startedAt' => $now];
    if ((int) $record['count'] >= $limit) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return false;
    }
    $record['count']++;
    $limits[$scope] = $record;
    foreach ($limits as $key => $item) {
        if ($now - (int) ($item['startedAt'] ?? 0) > 86400) unset($limits[$key]);
    }
    $saved = save_store('rate_limits', $limits);
    flock($lock, LOCK_UN);
    fclose($lock);
    if (!$saved) response(['success' => false, 'error' => 'Security controls are temporarily unavailable.'], 503);
    return true;
}

function create_notification(string $userId, string $category, string $title, string $message, ?string $entityReference = null): void
{
    $notifications = json_store('notifications');
    $items = $notifications[$userId] ?? [];
    array_unshift($items, [
        'id' => bin2hex(random_bytes(12)),
        'category' => $category,
        'title' => $title,
        'message' => $message,
        'entityReference' => $entityReference,
        'read' => false,
        'createdAt' => gmdate('c'),
    ]);
    $notifications[$userId] = array_slice($items, 0, 500);
    if (!save_store('notifications', $notifications)) {
        response(['success' => false, 'error' => 'Could not save notification.'], 500);
    }
}

function attach_review_summaries(array $products): array
{
    $reviews = json_store('reviews');
    $byProduct = [];
    foreach ($reviews as $review) {
        if (($review['status'] ?? '') !== 'Published' || empty($review['verifiedPurchase'])) continue;
        $id = (string) ($review['productId'] ?? '');
        if ($id === '') continue;
        $byProduct[$id]['total'] = ($byProduct[$id]['total'] ?? 0) + (int) $review['rating'];
        $byProduct[$id]['count'] = ($byProduct[$id]['count'] ?? 0) + 1;
    }
    foreach ($products as &$product) {
        $summary = $byProduct[$product['id'] ?? ''] ?? ['total' => 0, 'count' => 0];
        $product['ratingAverage'] = $summary['count'] ? round($summary['total'] / $summary['count'], 2) : null;
        $product['reviewCount'] = $summary['count'];
    }
    unset($product);
    return $products;
}

function public_products(array $products): array
{
    $inventory = json_store('inventory');
    foreach ($products as &$product) {
        foreach ($inventory as $record) {
            if (($record['productId'] ?? '') === ($product['id'] ?? '')) {
                $product['stock'] = $record['quantity'] ?? 0;
                break;
            }
        }
    }
    unset($product);
    $products = attach_review_summaries($products);
    $fields = [
        'id', 'name', 'brand', 'category', 'subcategory', 'description',
        'ingredients', 'directions', 'warnings', 'size', 'origin', 'expiry',
        'price', 'discountPrice', 'stock', 'classifications', 'ratingAverage',
        'reviewCount',
    ];
    return array_map(fn($product) => array_intersect_key($product, array_flip($fields)), $products);
}

function response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function body(): array
{
    $json = json_decode((string) file_get_contents('php://input'), true);
    return is_array($json) ? $json : [];
}

function require_fields(array $data, array $fields): void
{
    foreach ($fields as $field) {
        if (!isset($data[$field]) || !is_scalar($data[$field]) || trim((string) $data[$field]) === '') {
            response(['success' => false, 'error' => 'Please complete all required fields.'], 422);
        }
    }
}

function verify_session_role(): void
{
    if (empty($_SESSION['user']['id'])) return;
    $userId = (string) $_SESSION['user']['id'];
    foreach (json_store('users') as $user) {
        if (($user['id'] ?? '') !== $userId) continue;
        if (($user['role'] ?? '') !== ($_SESSION['user']['role'] ?? null)) {
            $_SESSION = [];
            session_destroy();
            response(['success' => false, 'error' => 'Account permissions changed. Please sign in again.'], 401);
        }
        return;
    }
    $_SESSION = [];
    session_destroy();
    response(['success' => false, 'error' => 'Account not found. Please sign in again.'], 401);
}

verify_session_role();

$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 1048576) {
    response(['success' => false, 'error' => 'Request body exceeds the 1 MB limit.'], 413);
}
if (!in_array($requestMethod, ['GET', 'HEAD', 'POST'], true)) {
    response(['success' => false, 'error' => 'Method not allowed.'], 405);
}
$action = $_GET['action'] ?? '';
if ($requestMethod === 'POST' && $action !== 'csrf') {
    require_csrf();
}

if ($action === 'health') {
    response(['success' => true, 'data' => ['status' => 'ready']]);
}

if ($action === 'csrf') {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    response(['success' => true, 'data' => ['token' => $_SESSION['csrf_token']]]);
}

if ($action === 'catalog') {
    $products = json_store('products');
    $approved = array_values(array_filter($products, fn($product) =>
        ($product['status'] ?? '') === 'Approved'
    ));
    $approved = public_products($approved);
    response(['success' => true, 'data' => $approved]);
}

if ($action === 'search') {
    $query = trim((string) ($_GET['q'] ?? ''));
    $category = trim((string) ($_GET['category'] ?? ''));
    $concern = trim((string) ($_GET['concern'] ?? ''));
    $products = json_store('products');
    $approved = array_values(array_filter($products, fn($product) =>
        ($product['status'] ?? '') === 'Approved'
    ));
    $needle = strtolower($query);
    $results = array_values(array_filter($approved, function ($product) use ($needle, $category, $concern) {
        $searchText = strtolower(implode(' ', [
            $product['name'] ?? '',
            $product['brand'] ?? '',
            $product['category'] ?? '',
            $product['subcategory'] ?? '',
            $product['description'] ?? '',
            $product['ingredients'] ?? '',
            $product['sku'] ?? '',
        ]));
        if ($needle !== '' && !str_contains($searchText, $needle)) return false;
        if ($category !== '' && strtolower((string) ($product['category'] ?? '')) !== strtolower($category)) return false;
        if ($concern !== '' && !in_array($concern, $product['classifications'] ?? [], true)) return false;
        return true;
    }));
    $results = public_products($results);
    response(['success' => true, 'data' => $results, 'count' => count($results)]);
}

if ($action === 'register') {
    if ($requestMethod !== 'POST') response(['success' => false, 'error' => 'Method not allowed.'], 405);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if (!consume_rate_limit('register:' . hash('sha256', $ip), 5, 3600)) {
        response(['success' => false, 'error' => 'Too many registration attempts. Please try again later.'], 429);
    }
    $data = body();
    require_fields($data, ['fullName', 'email', 'phone', 'country', 'password']);
    $email = strtolower(trim((string) $data['email']));
    $phone = trim((string) $data['phone']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) response(['success' => false, 'error' => 'Enter a valid email address.'], 422);
    if (strlen((string) $data['password']) < 8) response(['success' => false, 'error' => 'Password must be at least 8 characters.'], 422);
    $users = json_store('users');
    foreach ($users as $user) {
        if (($user['email'] ?? '') === $email || ($user['phone'] ?? '') === $phone) {
            response(['success' => false, 'error' => 'Could not create an account with those details.'], 409);
        }
    }
    $id = 'buyer-' . bin2hex(random_bytes(8));
    $users[] = [
        'id' => $id,
        'fullName' => trim((string) $data['fullName']),
        'email' => $email,
        'phone' => $phone,
        'country' => trim((string) $data['country']),
        'passwordHash' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
        'role' => 'buyer',
        'createdAt' => gmdate('c'),
    ];
    if (!save_store('users', $users)) response(['success' => false, 'error' => 'Could not save the account.'], 500);
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = ['id' => $id, 'fullName' => trim((string) $data['fullName']), 'email' => $email, 'role' => 'buyer'];
    audit_event($id, 'account_registered', 'user', $id);
    response(['success' => true, 'data' => $_SESSION['user']]);
}

if ($action === 'login') {
    if ($requestMethod !== 'POST') response(['success' => false, 'error' => 'Method not allowed.'], 405);
    $data = body();
    require_fields($data, ['identity', 'password']);
    $identity = strtolower(trim((string) $data['identity']));
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rateScope = 'login:' . hash('sha256', $ip . '|' . $identity);
    if (!consume_rate_limit($rateScope, 10, 900)) {
        response(['success' => false, 'error' => 'Too many sign-in attempts. Please try again later.'], 429);
    }
    $users = json_store('users');
    $user = null;
    foreach ($users as $candidate) {
        if (($candidate['email'] ?? '') === $identity || ($candidate['phone'] ?? '') === $identity) {
            $user = $candidate;
            break;
        }
    }
    if (!$user || !password_verify((string) $data['password'], (string) ($user['passwordHash'] ?? ''))) {
        audit_event(null, 'login_failed', 'account', hash('sha256', $identity));
        response(['success' => false, 'error' => 'We could not sign you in with those details.'], 401);
    }
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = ['id' => $user['id'], 'fullName' => $user['fullName'], 'email' => $user['email'], 'role' => $user['role']];
    audit_event($user['id'], 'login_succeeded', 'user', $user['id']);
    response(['success' => true, 'data' => $_SESSION['user']]);
}

if ($action === 'session') {
    response(['success' => true, 'data' => $_SESSION['user'] ?? null]);
}

if ($action === 'logout') {
    if (!empty($_SESSION['user']['id'])) audit_event($_SESSION['user']['id'], 'logout', 'user', $_SESSION['user']['id']);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    response(['success' => true]);
}

if ($action === 'profile') {
    if (empty($_SESSION['user'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $users = json_store('users');
    $current = null;
    foreach ($users as $index => $user) {
        if (($user['id'] ?? '') === $_SESSION['user']['id']) {
            $current = $index;
            break;
        }
    }
    if ($current === null) response(['success' => false, 'error' => 'Account not found.'], 404);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $safe = $users[$current];
        unset($safe['passwordHash']);
        response(['success' => true, 'data' => $safe]);
    }
    $data = body();
    require_fields($data, ['fullName', 'email', 'phone', 'country']);
    $email = strtolower(trim((string) $data['email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) response(['success' => false, 'error' => 'Enter a valid email address.'], 422);
    foreach ($users as $index => $user) {
        if ($index !== $current && (($user['email'] ?? '') === $email || ($user['phone'] ?? '') === trim((string) $data['phone']))) {
            response(['success' => false, 'error' => 'That email or phone is already in use.'], 409);
        }
    }
    $users[$current]['fullName'] = trim((string) $data['fullName']);
    $users[$current]['email'] = $email;
    $users[$current]['phone'] = trim((string) $data['phone']);
    $users[$current]['country'] = trim((string) $data['country']);
    if (!save_store('users', $users)) response(['success' => false, 'error' => 'Could not save profile.'], 500);
    $safe = $users[$current];
    unset($safe['passwordHash']);
    $_SESSION['user']['fullName'] = $safe['fullName'];
    $_SESSION['user']['email'] = $safe['email'];
    response(['success' => true, 'data' => $safe]);
}

if ($action === 'change_password') {
    if ($requestMethod !== 'POST' || empty($_SESSION['user']['id'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $data = body();
    require_fields($data, ['currentPassword', 'newPassword']);
    if (strlen((string) $data['newPassword']) < 10) response(['success' => false, 'error' => 'Choose a password with at least 10 characters.'], 422);
    $users = json_store('users');
    foreach ($users as $index => $user) {
        if (($user['id'] ?? '') !== $_SESSION['user']['id']) continue;
        if (!password_verify((string) $data['currentPassword'], (string) ($user['passwordHash'] ?? ''))) {
            response(['success' => false, 'error' => 'Current password is incorrect.'], 401);
        }
        $users[$index]['passwordHash'] = password_hash((string) $data['newPassword'], PASSWORD_DEFAULT);
        if (!save_store('users', $users)) response(['success' => false, 'error' => 'Could not update password.'], 500);
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        audit_event($_SESSION['user']['id'], 'password_changed', 'user', $_SESSION['user']['id']);
        response(['success' => true]);
    }
    response(['success' => false, 'error' => 'Account not found.'], 404);
}

if ($action === 'addresses') {
    require_role('buyer');
    $addresses = json_store('addresses');
    $id = $_SESSION['user']['id'];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        response(['success' => true, 'data' => $addresses[$id] ?? []]);
    }
    $data = body();
    $items = $data['addresses'] ?? null;
    if (!is_array($items)) response(['success' => false, 'error' => 'Invalid address data.'], 422);
    foreach ($items as $address) {
        if (!is_array($address)) response(['success' => false, 'error' => 'Invalid address data.'], 422);
        require_fields($address, ['recipient', 'phone', 'country', 'region']);
    }
    $addresses[$id] = array_values($items);
    if (!save_store('addresses', $addresses)) response(['success' => false, 'error' => 'Could not save addresses.'], 500);
    response(['success' => true, 'data' => $addresses[$id]]);
}

if ($action === 'orders') {
    require_role('buyer');
    $orders = json_store('orders');
    $owned = array_values(array_filter($orders, fn($order) => ($order['buyerId'] ?? '') === $_SESSION['user']['id']));
    response(['success' => true, 'data' => $owned]);
}

if ($action === 'reviews') {
    $reviews = json_store('reviews');
    $productId = trim((string) ($_GET['productId'] ?? ''));
    if ($requestMethod === 'GET' && $productId !== '') {
        $published = array_values(array_filter($reviews, fn($review) =>
            ($review['productId'] ?? '') === $productId && ($review['status'] ?? '') === 'Published'
        ));
        $public = array_map(fn($review) => array_intersect_key($review, array_flip([
            'id', 'productId', 'rating', 'review', 'verifiedPurchase', 'sellerResponse', 'createdAt'
        ])), $published);
        response(['success' => true, 'data' => $public]);
    }
    require_role('buyer');
    if ($requestMethod === 'GET') {
        $owned = array_values(array_filter($reviews, fn($review) => ($review['buyerId'] ?? '') === $_SESSION['user']['id']));
        response(['success' => true, 'data' => $owned]);
    }
    $data = body();
    require_fields($data, ['productId', 'orderReference', 'review']);
    $rating = filter_var($data['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    if ($rating === false || strlen(trim((string) $data['review'])) > 3000) response(['success' => false, 'error' => 'Enter a rating from 1 to 5 and a review under 3,000 characters.'], 422);
    if (!consume_rate_limit('review:' . $_SESSION['user']['id'], 5, 3600)) response(['success' => false, 'error' => 'Too many review submissions. Please try again later.'], 429);
    $orders = json_store('orders');
    $eligibleItem = false;
    foreach ($orders as $order) {
        if (($order['reference'] ?? '') !== $data['orderReference'] ||
            ($order['buyerId'] ?? '') !== $_SESSION['user']['id'] ||
            ($order['paymentStatus'] ?? '') !== 'Paid' ||
            empty($order['verified']) ||
            !in_array(strtolower((string) ($order['status'] ?? '')), ['delivered', 'completed'], true)) continue;
        foreach (($order['items'] ?? []) as $item) {
            if (($item['id'] ?? '') === $data['productId']) $eligibleItem = true;
        }
    }
    if (!$eligibleItem) response(['success' => false, 'error' => 'A verified, completed purchase of this product is required before reviewing it.'], 403);
    foreach ($reviews as $review) {
        if (($review['orderReference'] ?? '') === $data['orderReference'] &&
            ($review['productId'] ?? '') === $data['productId'] &&
            ($review['buyerId'] ?? '') === $_SESSION['user']['id']) {
            response(['success' => false, 'error' => 'You have already reviewed this purchased product.'], 409);
        }
    }
    $products = json_store('products');
    $product = null;
    foreach ($products as $candidate) if (($candidate['id'] ?? '') === $data['productId']) $product = $candidate;
    if (!$product) response(['success' => false, 'error' => 'Product not found.'], 404);
    $review = [
        'id' => 'REV-' . bin2hex(random_bytes(10)),
        'productId' => (string) $data['productId'],
        'productName' => (string) ($product['name'] ?? ''),
        'sellerId' => (string) ($product['sellerId'] ?? ''),
        'buyerId' => $_SESSION['user']['id'],
        'buyerName' => $_SESSION['user']['fullName'],
        'orderReference' => (string) $data['orderReference'],
        'rating' => $rating,
        'review' => trim((string) $data['review']),
        'verifiedPurchase' => true,
        'status' => 'Pending',
        'sellerResponse' => null,
        'createdAt' => gmdate('c'),
    ];
    $reviews[] = $review;
    if (!save_store('reviews', $reviews)) response(['success' => false, 'error' => 'Could not save your review.'], 500);
    audit_event($_SESSION['user']['id'], 'review_submitted', 'review', $review['id']);
    if ($review['sellerId'] !== '') create_notification($review['sellerId'], 'review', 'Customer feedback submitted', 'A customer submitted feedback awaiting moderation.', $review['id']);
    response(['success' => true, 'data' => $review], 201);
}

if ($action === 'seller_reviews') {
    require_role('seller');
    $reviews = json_store('reviews');
    if ($requestMethod === 'GET') {
        $owned = array_values(array_filter($reviews, fn($review) => ($review['sellerId'] ?? '') === $_SESSION['user']['id']));
        $safe = array_map(fn($review) => array_intersect_key($review, array_flip([
            'id', 'productId', 'sellerId', 'orderReference', 'rating', 'review',
            'verifiedPurchase', 'status', 'sellerResponse', 'createdAt',
        ])), $owned);
        response(['success' => true, 'data' => $safe]);
    }
    $data = body();
    require_fields($data, ['reviewId', 'response']);
    if (strlen(trim((string) $data['response'])) > 1500) response(['success' => false, 'error' => 'Seller responses must be 1,500 characters or fewer.'], 422);
    foreach ($reviews as $index => $review) {
        if (($review['id'] ?? '') !== $data['reviewId'] || ($review['sellerId'] ?? '') !== $_SESSION['user']['id']) continue;
        if (($review['status'] ?? '') !== 'Published') response(['success' => false, 'error' => 'Only published reviews can receive a seller response.'], 409);
        if (!empty($review['sellerResponse'])) response(['success' => false, 'error' => 'Seller responses cannot be silently replaced.'], 409);
        $reviews[$index]['sellerResponse'] = [
            'sellerName' => $_SESSION['user']['fullName'],
            'message' => trim((string) $data['response']),
            'createdAt' => gmdate('c'),
        ];
        if (!save_store('reviews', $reviews)) response(['success' => false, 'error' => 'Could not save the response.'], 500);
        create_notification($review['buyerId'], 'review', 'Seller response', 'A seller responded to your review.', $review['id']);
        audit_event($_SESSION['user']['id'], 'review_response_added', 'review', $review['id']);
        $safe = array_intersect_key($reviews[$index], array_flip([
            'id', 'productId', 'sellerId', 'orderReference', 'rating', 'review',
            'verifiedPurchase', 'status', 'sellerResponse', 'createdAt',
        ]));
        response(['success' => true, 'data' => $safe]);
    }
    response(['success' => false, 'error' => 'Review not found.'], 404);
}

if ($action === 'review_update') {
    if ($requestMethod !== 'POST') response(['success' => false, 'error' => 'Method not allowed.'], 405);
    require_role('buyer');
    $data = body();
    require_fields($data, ['reviewId', 'review']);
    $rating = filter_var($data['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    if ($rating === false || strlen(trim((string) $data['review'])) > 3000) response(['success' => false, 'error' => 'Enter a rating from 1 to 5 and a review under 3,000 characters.'], 422);
    $reviews = json_store('reviews');
    foreach ($reviews as $index => $review) {
        if (($review['id'] ?? '') !== $data['reviewId'] || ($review['buyerId'] ?? '') !== $_SESSION['user']['id']) continue;
        $createdAt = strtotime((string) ($review['createdAt'] ?? ''));
        if ($createdAt === false || time() - $createdAt > 604800 || ($review['status'] ?? '') === 'Removed') {
            response(['success' => false, 'error' => 'This review is outside the editing period or has been removed.'], 409);
        }
        $reviews[$index]['revisionHistory'][] = [
            'rating' => $review['rating'],
            'review' => $review['review'],
            'editedAt' => gmdate('c'),
        ];
        $reviews[$index]['rating'] = $rating;
        $reviews[$index]['review'] = trim((string) $data['review']);
        $reviews[$index]['status'] = 'Pending';
        $reviews[$index]['sellerResponse'] = null;
        $reviews[$index]['updatedAt'] = gmdate('c');
        if (!save_store('reviews', $reviews)) response(['success' => false, 'error' => 'Could not update review.'], 500);
        audit_event($_SESSION['user']['id'], 'review_edited', 'review', $review['id']);
        notify_roles(['admin', 'super_admin', 'moderator'], 'review', 'Updated review awaiting moderation', 'A customer edited a review which needs moderation.', $review['id']);
        response(['success' => true, 'data' => $reviews[$index]]);
    }
    response(['success' => false, 'error' => 'Review not found.'], 404);
}

if ($action === 'tickets') {
    if (empty($_SESSION['user'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $tickets = json_store('support_tickets');
    if ($requestMethod === 'GET') {
        $owned = array_values(array_filter($tickets, fn($ticket) =>
            ($ticket['ownerId'] ?? '') === $_SESSION['user']['id'] &&
            ($ticket['ownerRole'] ?? '') === $_SESSION['user']['role']
        ));
        foreach ($owned as &$ticket) {
            $ticket['events'] = array_values(array_filter($ticket['events'] ?? [], fn($event) => ($event['type'] ?? '') !== 'internal_note'));
        }
        unset($ticket);
        response(['success' => true, 'data' => $owned]);
    }
    $data = body();
    require_fields($data, ['category', 'message']);
    if (strlen(trim((string) $data['message'])) > 5000) response(['success' => false, 'error' => 'Messages must be 5,000 characters or fewer.'], 422);
    if (!consume_rate_limit('ticket:' . $_SESSION['user']['id'], 10, 3600)) response(['success' => false, 'error' => 'Too many support requests. Please try again later.'], 429);
    $allowedCategories = [
        'Account problems', 'Payment problems', 'Order enquiries', 'Delivery delays',
        'Returns and refunds', 'Product complaints', 'Seller complaints',
        'Technical problems', 'Privacy requests', 'Other enquiries',
        'Seller verification', 'Product approval', 'Listing problems', 'Inventory',
        'Orders', 'Customer complaints', 'Earnings', 'Payouts', 'Account restrictions',
    ];
    if (!in_array($data['category'], $allowedCategories, true)) response(['success' => false, 'error' => 'Select a valid support category.'], 422);
    $orderReference = trim((string) ($data['orderReference'] ?? ''));
    if ($orderReference !== '' && ($_SESSION['user']['role'] ?? '') === 'buyer') {
        $ownedOrder = false;
        foreach (json_store('orders') as $order) {
            if (($order['reference'] ?? '') === $orderReference && ($order['buyerId'] ?? '') === $_SESSION['user']['id']) $ownedOrder = true;
        }
        if (!$ownedOrder) response(['success' => false, 'error' => 'The referenced order was not found on your account.'], 404);
    }
    $ticket = [
        'id' => bin2hex(random_bytes(12)),
        'reference' => 'AMS-SUP-' . gmdate('Y') . '-' . strtoupper(bin2hex(random_bytes(4))),
        'ownerId' => $_SESSION['user']['id'],
        'ownerRole' => $_SESSION['user']['role'],
        'category' => $data['category'],
        'priority' => 'Normal',
        'orderReference' => $orderReference,
        'status' => 'Open',
        'assignedTo' => null,
        'events' => [[
            'type' => 'message',
            'actorId' => $_SESSION['user']['id'],
            'actorRole' => $_SESSION['user']['role'],
            'message' => trim((string) $data['message']),
            'createdAt' => gmdate('c'),
        ]],
        'createdAt' => gmdate('c'),
        'updatedAt' => gmdate('c'),
    ];
    $tickets[] = $ticket;
    if (!save_store('support_tickets', $tickets)) response(['success' => false, 'error' => 'Could not save support ticket.'], 500);
    audit_event($_SESSION['user']['id'], 'support_ticket_created', 'ticket', $ticket['reference']);
    notify_roles(['admin', 'super_admin', 'support_staff'], 'support', 'New support ticket', 'A new support case requires review.', $ticket['reference']);
    response(['success' => true, 'data' => $ticket], 201);
}

if ($action === 'ticket_message' || $action === 'ticket_status') {
    if (empty($_SESSION['user'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $data = body();
    require_fields($data, ['reference']);
    $tickets = json_store('support_tickets');
    foreach ($tickets as $index => $ticket) {
        if (($ticket['reference'] ?? '') !== $data['reference'] ||
            ($ticket['ownerId'] ?? '') !== $_SESSION['user']['id'] ||
            ($ticket['ownerRole'] ?? '') !== $_SESSION['user']['role']) continue;
        if ($action === 'ticket_message') {
            require_fields($data, ['message']);
            if (strlen(trim((string) $data['message'])) > 5000) response(['success' => false, 'error' => 'Messages must be 5,000 characters or fewer.'], 422);
            if (($ticket['status'] ?? '') === 'Closed') response(['success' => false, 'error' => 'Reopen this ticket before replying.'], 409);
            if (!consume_rate_limit('ticket_message:' . $_SESSION['user']['id'], 20, 600)) {
                response(['success' => false, 'error' => 'Too many replies. Please wait before sending another message.'], 429);
            }
            $tickets[$index]['events'][] = [
                'type' => 'message', 'actorId' => $_SESSION['user']['id'],
                'actorRole' => $_SESSION['user']['role'], 'message' => trim((string) $data['message']),
                'createdAt' => gmdate('c'),
            ];
            if (($ticket['status'] ?? '') === 'Resolved') $tickets[$index]['status'] = 'Open';
        } elseif (($data['status'] ?? '') === 'Closed' && ($ticket['status'] ?? '') === 'Resolved') {
            $tickets[$index]['status'] = 'Closed';
        } elseif (($data['status'] ?? '') === 'Open' && in_array($ticket['status'] ?? '', ['Resolved', 'Closed'], true)) {
            $tickets[$index]['status'] = 'Open';
        } else {
            response(['success' => false, 'error' => 'This ticket status change is not permitted.'], 409);
        }
        $tickets[$index]['updatedAt'] = gmdate('c');
        if (!save_store('support_tickets', $tickets)) response(['success' => false, 'error' => 'Could not update support ticket.'], 500);
        audit_event($_SESSION['user']['id'], $action === 'ticket_message' ? 'ticket_message_added' : 'ticket_status_changed', 'ticket', $ticket['reference']);
        response(['success' => true, 'data' => $tickets[$index]]);
    }
    response(['success' => false, 'error' => 'Support ticket not found.'], 404);
}

if ($action === 'cart') {
    require_role('buyer');
    $carts = json_store('carts');
    $id = $_SESSION['user']['id'];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        response(['success' => true, 'data' => $carts[$id] ?? []]);
    }
    $data = body();
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $carts[$id] = array_values($items);
    if (!save_store('carts', $carts)) response(['success' => false, 'error' => 'Could not save cart.'], 500);
    response(['success' => true, 'data' => $carts[$id]]);
}

if ($action === 'wishlist') {
    require_role('buyer');
    $wishlists = json_store('wishlists');
    $id = $_SESSION['user']['id'];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        response(['success' => true, 'data' => $wishlists[$id] ?? []]);
    }
    $data = body();
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $wishlists[$id] = array_values($items);
    if (!save_store('wishlists', $wishlists)) response(['success' => false, 'error' => 'Could not save wishlist.'], 500);
    response(['success' => true, 'data' => $wishlists[$id]]);
}

if ($action === 'notifications') {
    if (empty($_SESSION['user']['id'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $notifications = json_store('notifications');
    $id = $_SESSION['user']['id'];
    $items = $notifications[$id] ?? [];
    if ($requestMethod === 'GET') response(['success' => true, 'data' => $items]);
    $data = body();
    if (!empty($data['all']) && $data['all'] === true) {
        foreach ($items as &$item) $item['read'] = true;
        unset($item);
    } elseif (!empty($data['id'])) {
        $found = false;
        foreach ($items as &$item) {
            if (($item['id'] ?? '') === $data['id']) {
                $item['read'] = true;
                $found = true;
            }
        }
        unset($item);
        if (!$found) response(['success' => false, 'error' => 'Notification not found.'], 404);
    } else {
        response(['success' => false, 'error' => 'Select a notification to mark as read.'], 422);
    }
    $notifications[$id] = $items;
    if (!save_store('notifications', $notifications)) response(['success' => false, 'error' => 'Could not update notifications.'], 500);
    response(['success' => true, 'data' => $items]);
}

if ($action === 'notification_preferences') {
    if (empty($_SESSION['user']['id'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $role = $_SESSION['user']['role'] ?? '';
    $allowed = $role === 'seller'
        ? ['newOrders', 'productModeration', 'lowStock', 'enquiries', 'support', 'payouts']
        : ['orders', 'payments', 'delivery', 'support', 'marketing'];
    $preferences = json_store('notification_preferences');
    $userId = $_SESSION['user']['id'];
    if ($requestMethod === 'GET') {
        response(['success' => true, 'data' => $preferences[$userId] ?? array_fill_keys($allowed, true)]);
    }
    $data = body();
    $saved = [];
    foreach ($allowed as $key) {
        $saved[$key] = filter_var($data[$key] ?? true, FILTER_VALIDATE_BOOLEAN);
    }
    $preferences[$userId] = $saved + ['updatedAt' => gmdate('c')];
    if (!save_store('notification_preferences', $preferences)) response(['success' => false, 'error' => 'Could not save notification preferences.'], 500);
    response(['success' => true, 'data' => $preferences[$userId]]);
}

if ($action === 'questions') {
    if (empty($_SESSION['user'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $questions = json_store('product_questions');
    if ($requestMethod === 'GET') {
        $role = $_SESSION['user']['role'] ?? '';
        $owned = array_values(array_filter($questions, fn($question) =>
            $role === 'seller'
                ? ($question['sellerId'] ?? '') === $_SESSION['user']['id']
                : ($question['buyerId'] ?? '') === $_SESSION['user']['id']
        ));
        if ($role === 'seller') {
            $owned = array_map(fn($question) => array_intersect_key($question, array_flip([
                'id', 'productId', 'sellerId', 'question', 'answer', 'status', 'createdAt',
            ])), $owned);
        }
        response(['success' => true, 'data' => $owned]);
    }
    $data = body();
    if (($_SESSION['user']['role'] ?? '') === 'buyer') {
        require_fields($data, ['productId', 'message']);
        if (strlen(trim((string) $data['message'])) > 2000) response(['success' => false, 'error' => 'Questions must be 2,000 characters or fewer.'], 422);
        if (!consume_rate_limit('question:' . $_SESSION['user']['id'], 10, 3600)) response(['success' => false, 'error' => 'Too many product questions. Please try again later.'], 429);
        $product = null;
        foreach (json_store('products') as $candidate) {
            if (($candidate['id'] ?? '') === $data['productId'] && ($candidate['status'] ?? '') === 'Approved') $product = $candidate;
        }
        if (!$product) response(['success' => false, 'error' => 'Approved product not found.'], 404);
        $question = [
            'id' => bin2hex(random_bytes(12)),
            'productId' => $product['id'],
            'sellerId' => $product['sellerId'] ?? '',
            'buyerId' => $_SESSION['user']['id'],
            'question' => trim((string) $data['message']),
            'answer' => null,
            'status' => 'Open',
            'createdAt' => gmdate('c'),
        ];
        $questions[] = $question;
        if (!save_store('product_questions', $questions)) response(['success' => false, 'error' => 'Could not save product question.'], 500);
        audit_event($_SESSION['user']['id'], 'product_question_created', 'question', $question['id']);
        if ($question['sellerId'] !== '') create_notification($question['sellerId'], 'question', 'New product enquiry', 'A customer sent a private product question.', $question['id']);
        response(['success' => true, 'data' => $question], 201);
    }
    require_role('seller');
    require_fields($data, ['questionId', 'answer']);
    if (strlen(trim((string) $data['answer'])) > 2000) response(['success' => false, 'error' => 'Seller answers must be 2,000 characters or fewer.'], 422);
    foreach ($questions as $index => $question) {
        if (($question['id'] ?? '') !== $data['questionId'] || ($question['sellerId'] ?? '') !== $_SESSION['user']['id']) continue;
        if (!empty($question['answer'])) response(['success' => false, 'error' => 'An answer has already been sent for this question.'], 409);
        $questions[$index]['answer'] = [
            'sellerName' => $_SESSION['user']['fullName'],
            'message' => trim((string) $data['answer']),
            'createdAt' => gmdate('c'),
        ];
        $questions[$index]['status'] = 'Answered';
        if (!save_store('product_questions', $questions)) response(['success' => false, 'error' => 'Could not save seller answer.'], 500);
        create_notification($question['buyerId'], 'question', 'Product question answered', 'A seller answered your product question.', $question['id']);
        audit_event($_SESSION['user']['id'], 'product_question_answered', 'question', $question['id']);
        $safe = array_intersect_key($questions[$index], array_flip([
            'id', 'productId', 'sellerId', 'question', 'answer', 'status', 'createdAt',
        ]));
        response(['success' => true, 'data' => $safe]);
    }
    response(['success' => false, 'error' => 'Product question not found.'], 404);
}

if ($action === 'reports') {
    if (empty($_SESSION['user'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    if ($requestMethod === 'GET') {
        $owned = array_values(array_filter(json_store('reports'), fn($report) => ($report['reporterId'] ?? '') === $_SESSION['user']['id']));
        $safe = array_map(fn($report) => array_intersect_key($report, array_flip(['reference', 'entityType', 'entityId', 'category', 'status', 'createdAt'])), $owned);
        response(['success' => true, 'data' => $safe]);
    }
    $data = body();
    require_fields($data, ['entityType', 'entityId', 'category', 'description']);
    $allowedTypes = ['product', 'seller', 'review', 'message', 'user'];
    $allowedCategories = ['Suspicious seller', 'Misleading listing', 'Counterfeit concern', 'Inappropriate content', 'Fake review', 'Abusive communication', 'Fraudulent behaviour', 'Privacy violation', 'Other'];
    if (!in_array($data['entityType'], $allowedTypes, true) || !in_array($data['category'], $allowedCategories, true) ||
        strlen(trim((string) $data['description'])) > 3000) {
        response(['success' => false, 'error' => 'Enter a valid report category and description under 3,000 characters.'], 422);
    }
    if (!consume_rate_limit('report:' . $_SESSION['user']['id'], 10, 3600)) response(['success' => false, 'error' => 'Too many reports. Please try again later.'], 429);
    $reports = json_store('reports');
    $report = [
        'id' => bin2hex(random_bytes(12)),
        'reference' => 'AMS-REP-' . strtoupper(bin2hex(random_bytes(5))),
        'reporterId' => $_SESSION['user']['id'],
        'entityType' => $data['entityType'],
        'entityId' => (string) $data['entityId'],
        'category' => $data['category'],
        'description' => trim((string) $data['description']),
        'status' => 'Submitted',
        'assignedTo' => null,
        'resolutionNotes' => null,
        'createdAt' => gmdate('c'),
    ];
    $reports[] = $report;
    if (!save_store('reports', $reports)) response(['success' => false, 'error' => 'Could not save report.'], 500);
    audit_event($_SESSION['user']['id'], 'marketplace_report_created', 'report', $report['reference']);
    notify_roles(['admin', 'super_admin', 'moderator'], 'report', 'Confidential marketplace report', 'A new marketplace report requires review.', $report['reference']);
    response(['success' => true, 'data' => ['reference' => $report['reference'], 'status' => $report['status']]], 201);
}

if ($action === 'help_articles') {
    $articles = json_store('help_articles');
    if ($requestMethod === 'GET') {
        $staffRoles = ['admin', 'super_admin'];
        $published = !empty($_SESSION['user']) && in_array($_SESSION['user']['role'] ?? '', $staffRoles, true)
            ? $articles
            : array_values(array_filter($articles, fn($article) => ($article['status'] ?? '') === 'Published'));
        $query = strtolower(trim((string) ($_GET['q'] ?? '')));
        if ($query !== '') {
            $published = array_values(array_filter($published, fn($article) =>
                str_contains(strtolower(($article['title'] ?? '') . ' ' . ($article['body'] ?? '') . ' ' . ($article['category'] ?? '')), $query)
            ));
        }
        response(['success' => true, 'data' => array_slice($published, 0, 100)]);
    }
    require_any_role(['admin', 'super_admin']);
    $data = body();
    require_fields($data, ['title', 'category', 'body', 'status']);
    if (!in_array($data['status'], ['Draft', 'Published'], true) || strlen((string) $data['body']) > 20000) {
        response(['success' => false, 'error' => 'Invalid help article status or content length.'], 422);
    }
    $articleId = !empty($data['id']) ? (string) $data['id'] : bin2hex(random_bytes(12));
    $found = false;
    $savedArticle = null;
    foreach ($articles as $index => $article) {
        if (($article['id'] ?? '') === $articleId) {
            $articles[$index] = array_merge($article, [
                'title' => trim((string) $data['title']), 'category' => trim((string) $data['category']),
                'body' => trim((string) $data['body']), 'status' => $data['status'],
                'updatedAt' => gmdate('c'),
            ]);
            $savedArticle = $articles[$index];
            $found = true;
            break;
        }
    }
    if (!$found) {
        $savedArticle = [
            'id' => $articleId, 'title' => trim((string) $data['title']),
            'category' => trim((string) $data['category']), 'body' => trim((string) $data['body']),
            'status' => $data['status'], 'updatedAt' => gmdate('c'),
        ];
        $articles[] = $savedArticle;
    }
    if (!save_store('help_articles', $articles)) response(['success' => false, 'error' => 'Could not save help article.'], 500);
    audit_event($_SESSION['user']['id'], 'help_article_saved', 'help_article', $articleId);
    response(['success' => true, 'data' => $savedArticle]);
}

if ($action === 'admin_tickets') {
    require_any_role(['admin', 'super_admin', 'support_staff']);
    $tickets = json_store('support_tickets');
    if ($requestMethod === 'GET') {
        if (($_SESSION['user']['role'] ?? '') === 'support_staff') {
            $tickets = array_values(array_filter($tickets, fn($ticket) => ($ticket['assignedTo'] ?? '') === $_SESSION['user']['id']));
        }
        response(['success' => true, 'data' => $tickets]);
    }
    $data = body();
    require_fields($data, ['reference', 'operation']);
    foreach ($tickets as $index => $ticket) {
        if (($ticket['reference'] ?? '') !== $data['reference']) continue;
        if (($_SESSION['user']['role'] ?? '') === 'support_staff' &&
            ($ticket['assignedTo'] ?? '') !== $_SESSION['user']['id']) {
            response(['success' => false, 'error' => 'This ticket is not assigned to your account.'], 403);
        }
        if ($data['operation'] === 'message' || $data['operation'] === 'internal_note') {
            require_fields($data, ['message']);
            if (strlen(trim((string) $data['message'])) > 5000) response(['success' => false, 'error' => 'Messages must be 5,000 characters or fewer.'], 422);
            $tickets[$index]['events'][] = [
                'type' => $data['operation'],
                'actorId' => $_SESSION['user']['id'],
                'actorRole' => $_SESSION['user']['role'],
                'message' => trim((string) $data['message']),
                'createdAt' => gmdate('c'),
            ];
            if ($data['operation'] === 'message') {
                create_notification($ticket['ownerId'], 'support', 'Support ticket update', 'There is a new update to your support ticket.', $ticket['reference']);
            }
        } elseif ($data['operation'] === 'status') {
            $allowedStatuses = ['Assigned', 'Under review', 'Awaiting customer response', 'Awaiting seller response', 'Resolved', 'Closed', 'Escalated'];
            if (!in_array($data['status'] ?? '', $allowedStatuses, true)) response(['success' => false, 'error' => 'Select a valid support status.'], 422);
            if (isset($data['priority'])) {
                if (!in_array($data['priority'], ['Low', 'Normal', 'High', 'Urgent'], true)) response(['success' => false, 'error' => 'Select a valid support priority.'], 422);
                $tickets[$index]['priority'] = $data['priority'];
            }
            if ($data['status'] === 'Assigned' && empty($data['assignee'])) response(['success' => false, 'error' => 'Assign the case to an authorized staff account.'], 422);
            $tickets[$index]['status'] = $data['status'];
            if (!empty($data['assignee'])) {
                if (($_SESSION['user']['role'] ?? '') === 'support_staff' &&
                    trim((string) $data['assignee']) !== $_SESSION['user']['id']) {
                    response(['success' => false, 'error' => 'Support staff may not reassign cases to another account.'], 403);
                }
                $assigneeValid = false;
                foreach (json_store('users') as $staffUser) {
                    if (($staffUser['id'] ?? '') === trim((string) $data['assignee']) &&
                        in_array($staffUser['role'] ?? '', ['admin', 'super_admin', 'support_staff'], true)) $assigneeValid = true;
                }
                if (!$assigneeValid) response(['success' => false, 'error' => 'Assignee must be an authorized support staff account.'], 422);
                $tickets[$index]['assignedTo'] = trim((string) $data['assignee']);
            }
            $tickets[$index]['events'][] = [
                'type' => 'status', 'actorId' => $_SESSION['user']['id'],
                'actorRole' => $_SESSION['user']['role'], 'status' => $data['status'],
                'createdAt' => gmdate('c'),
            ];
            create_notification($ticket['ownerId'], 'support', 'Support ticket updated', 'Your support ticket status has changed.', $ticket['reference']);
        } else {
            response(['success' => false, 'error' => 'Unsupported ticket operation.'], 422);
        }
        $tickets[$index]['updatedAt'] = gmdate('c');
        if (!save_store('support_tickets', $tickets)) response(['success' => false, 'error' => 'Could not update support ticket.'], 500);
        audit_event($_SESSION['user']['id'], 'admin_ticket_' . $data['operation'], 'ticket', $ticket['reference']);
        response(['success' => true, 'data' => $tickets[$index]]);
    }
    response(['success' => false, 'error' => 'Support ticket not found.'], 404);
}

if ($action === 'admin_reports') {
    require_any_role(['admin', 'super_admin', 'moderator']);
    $reports = json_store('reports');
    if ($requestMethod === 'GET') response(['success' => true, 'data' => $reports]);
    $data = body();
    require_fields($data, ['reference', 'status', 'resolutionNotes']);
    $allowedStatuses = ['Under review', 'Additional information required', 'Action taken', 'No violation found', 'Closed'];
    if (!in_array($data['status'], $allowedStatuses, true) || strlen((string) $data['resolutionNotes']) > 3000) {
        response(['success' => false, 'error' => 'Select a valid report status and concise resolution note.'], 422);
    }
    foreach ($reports as $index => $report) {
        if (($report['reference'] ?? '') !== $data['reference']) continue;
        $reports[$index]['status'] = $data['status'];
        $reports[$index]['resolutionNotes'] = trim((string) $data['resolutionNotes']);
        $reports[$index]['assignedTo'] = $_SESSION['user']['id'];
        $reports[$index]['reviewedAt'] = gmdate('c');
        if (!save_store('reports', $reports)) response(['success' => false, 'error' => 'Could not update report.'], 500);
        create_notification($report['reporterId'], 'report', 'Report status updated', 'Your confidential marketplace report has been reviewed.', $report['reference']);
        audit_event($_SESSION['user']['id'], 'marketplace_report_reviewed', 'report', $report['reference'], ['status' => $data['status']]);
        response(['success' => true, 'data' => [
            'reference' => $reports[$index]['reference'], 'status' => $reports[$index]['status'],
            'resolutionNotes' => $reports[$index]['resolutionNotes'],
        ]]);
    }
    response(['success' => false, 'error' => 'Report not found.'], 404);
}

if ($action === 'admin_reviews') {
    require_any_role(['admin', 'super_admin', 'moderator']);
    $reviews = json_store('reviews');
    if ($requestMethod === 'GET') response(['success' => true, 'data' => $reviews]);
    $data = body();
    require_fields($data, ['reviewId', 'status', 'reason']);
    if (!in_array($data['status'], ['Published', 'Hidden', 'Removed'], true) || strlen((string) $data['reason']) > 1000) {
        response(['success' => false, 'error' => 'Select a valid moderation action and provide a concise reason.'], 422);
    }
    foreach ($reviews as $index => $review) {
        if (($review['id'] ?? '') !== $data['reviewId']) continue;
        if ($data['status'] === 'Published' && empty($review['verifiedPurchase'])) {
            response(['success' => false, 'error' => 'Only verified-purchase reviews can be published.'], 409);
        }
        $reviews[$index]['moderationHistory'][] = [
            'moderatorId' => $_SESSION['user']['id'],
            'status' => $data['status'],
            'reason' => trim((string) $data['reason']),
            'createdAt' => gmdate('c'),
        ];
        $reviews[$index]['status'] = $data['status'];
        $reviews[$index]['moderation'] = [
            'moderatorId' => $_SESSION['user']['id'],
            'reason' => trim((string) $data['reason']),
            'createdAt' => gmdate('c'),
        ];
        if (!save_store('reviews', $reviews)) response(['success' => false, 'error' => 'Could not update review moderation.'], 500);
        create_notification($review['buyerId'], 'review', 'Review moderation update', 'Your review has received a moderation update.', $review['id']);
        audit_event($_SESSION['user']['id'], 'review_moderated', 'review', $review['id'], ['status' => $data['status']]);
        response(['success' => true, 'data' => $reviews[$index]]);
    }
    response(['success' => false, 'error' => 'Review not found.'], 404);
}

if ($action === 'admin_products') {
    require_any_role(['admin', 'super_admin', 'moderator']);
    if ($requestMethod === 'GET') {
        $products = json_store('products');
        $pending = array_values(array_filter($products, fn($product) => in_array($product['status'] ?? '', ['Submitted', 'Under review', 'Approved'], true)));
        response(['success' => true, 'data' => $pending]);
    }
    $data = body();
    require_fields($data, ['productId', 'status', 'reason']);
    if (!in_array($data['status'], ['Approved', 'Rejected', 'Under review'], true) || strlen((string) $data['reason']) > 1500) {
        response(['success' => false, 'error' => 'Select an approval decision and provide a concise reason.'], 422);
    }
    $marketplaceLock = acquire_marketplace_lock();
    $products = json_store('products');
    foreach ($products as $index => $product) {
        if (($product['id'] ?? '') !== $data['productId']) continue;
        if (!in_array($product['status'] ?? '', ['Submitted', 'Under review', 'Approved'], true)) response(['success' => false, 'error' => 'This product is not eligible for moderation.'], 409);
        $products[$index]['moderationHistory'][] = [
            'moderatorId' => $_SESSION['user']['id'],
            'status' => $data['status'],
            'reason' => trim((string) $data['reason']),
            'createdAt' => gmdate('c'),
        ];
        $products[$index]['status'] = $data['status'];
        $products[$index]['moderationReason'] = trim((string) $data['reason']);
        $products[$index]['moderatedAt'] = gmdate('c');
        if (!save_store('products', $products)) response(['success' => false, 'error' => 'Could not record product decision.'], 500);
        release_marketplace_lock($marketplaceLock);
        create_notification($product['sellerId'], 'product', 'Product moderation update', 'A product submission has received a moderation decision.', $product['id']);
        audit_event($_SESSION['user']['id'], 'product_moderated', 'product', $product['id'], ['status' => $data['status']]);
        response(['success' => true, 'data' => $products[$index]]);
    }
    response(['success' => false, 'error' => 'Product not found.'], 404);
}

if ($action === 'admin_stores') {
    require_any_role(['admin', 'super_admin', 'moderator']);
    $stores = json_store('seller_stores');
    if ($requestMethod === 'GET') {
        $pending = array_values(array_filter($stores, fn($store) => in_array($store['status'] ?? '', ['Submitted', 'Under review', 'Approved'], true)));
        response(['success' => true, 'data' => $pending]);
    }
    $data = body();
    require_fields($data, ['sellerId', 'status', 'reason']);
    if (!in_array($data['status'], ['Approved', 'Rejected', 'Under review'], true) || strlen((string) $data['reason']) > 1500) {
        response(['success' => false, 'error' => 'Select an approval decision and provide a concise reason.'], 422);
    }
    if (!isset($stores[$data['sellerId']]) || !in_array($stores[$data['sellerId']]['status'] ?? '', ['Submitted', 'Under review', 'Approved'], true)) {
        response(['success' => false, 'error' => 'Store not found or not eligible for moderation.'], 404);
    }
    $stores[$data['sellerId']]['moderationHistory'][] = [
        'moderatorId' => $_SESSION['user']['id'],
        'status' => $data['status'],
        'reason' => trim((string) $data['reason']),
        'createdAt' => gmdate('c'),
    ];
    $stores[$data['sellerId']]['status'] = $data['status'];
    $stores[$data['sellerId']]['moderationReason'] = trim((string) $data['reason']);
    $stores[$data['sellerId']]['moderatedAt'] = gmdate('c');
    if (!save_store('seller_stores', $stores)) response(['success' => false, 'error' => 'Could not record store decision.'], 500);
    create_notification($data['sellerId'], 'store', 'Store moderation update', 'Your store profile has received a moderation decision.', $stores[$data['sellerId']]['slug'] ?? null);
    audit_event($_SESSION['user']['id'], 'seller_store_moderated', 'seller_store', $data['sellerId'], ['status' => $data['status']]);
    response(['success' => true, 'data' => array_intersect_key($stores[$data['sellerId']], array_flip([
        'storeName', 'location', 'country', 'slug', 'description', 'deliveryCoverage', 'status', 'moderationReason',
    ]))]);
}

if ($action === 'admin_analytics') {
    require_any_role(['admin', 'super_admin', 'support_staff', 'moderator']);
    $reviews = json_store('reviews');
    $tickets = json_store('support_tickets');
    $reports = json_store('reports');
    $published = array_values(array_filter($reviews, fn($review) => ($review['status'] ?? '') === 'Published'));
    $ratings = array_column($published, 'rating');
    response(['success' => true, 'data' => [
        'totalReviews' => count($reviews),
        'publishedReviews' => count($published),
        'averagePublishedRating' => $ratings ? round(array_sum($ratings) / count($ratings), 2) : null,
        'reviewsAwaitingModeration' => count(array_filter($reviews, fn($review) => ($review['status'] ?? '') === 'Pending')),
        'reportedContent' => count($reports),
        'openSupportTickets' => count(array_filter($tickets, fn($ticket) => !in_array($ticket['status'] ?? '', ['Resolved', 'Closed'], true))),
        'resolvedSupportTickets' => count(array_filter($tickets, fn($ticket) => in_array($ticket['status'] ?? '', ['Resolved', 'Closed'], true))),
    ]]);
}

if ($action === 'audit_events') {
    require_any_role(['admin', 'super_admin']);
    $events = json_store('audit');
    response(['success' => true, 'data' => array_slice(array_reverse($events), 0, 500)]);
}

if ($action === 'privacy_export') {
    if (empty($_SESSION['user']['id'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $userId = $_SESSION['user']['id'];
    $profile = null;
    foreach (json_store('users') as $user) {
        if (($user['id'] ?? '') === $userId) {
            $profile = $user;
            unset($profile['passwordHash']);
            break;
        }
    }
    $orders = array_values(array_filter(json_store('orders'), fn($order) => ($order['buyerId'] ?? '') === $userId));
    $tickets = array_values(array_filter(json_store('support_tickets'), fn($ticket) => ($ticket['ownerId'] ?? '') === $userId));
    $reviews = array_values(array_filter(json_store('reviews'), fn($review) => ($review['buyerId'] ?? '') === $userId));
    response(['success' => true, 'data' => [
        'profile' => $profile,
        'addresses' => json_store('addresses')[$userId] ?? [],
        'cart' => json_store('carts')[$userId] ?? [],
        'wishlist' => json_store('wishlists')[$userId] ?? [],
        'privacyPreferences' => json_store('privacy_preferences')[$userId] ?? [],
        'orders' => $orders,
        'supportTickets' => $tickets,
        'reviews' => $reviews,
        'generatedAt' => gmdate('c'),
    ]]);
}

if ($action === 'privacy_requests') {
    if (empty($_SESSION['user']['id'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    if ($requestMethod === 'GET') {
        $own = array_values(array_filter(json_store('privacy_requests'), fn($item) => ($item['userId'] ?? '') === $_SESSION['user']['id']));
        response(['success' => true, 'data' => $own]);
    }
    $data = body();
    require_fields($data, ['type']);
    if (!in_array($data['type'], ['access', 'correction', 'deletion'], true)) response(['success' => false, 'error' => 'Select a valid privacy request.'], 422);
    $requests = json_store('privacy_requests');
    $request = [
        'reference' => 'AMS-PRV-' . strtoupper(bin2hex(random_bytes(5))),
        'userId' => $_SESSION['user']['id'],
        'type' => $data['type'],
        'status' => 'Submitted',
        'createdAt' => gmdate('c'),
    ];
    $requests[] = $request;
    if (!save_store('privacy_requests', $requests)) response(['success' => false, 'error' => 'Could not save privacy request.'], 500);
    audit_event($_SESSION['user']['id'], 'privacy_request_created', 'privacy_request', $request['reference']);
    response(['success' => true, 'data' => ['reference' => $request['reference'], 'status' => $request['status']]], 201);
}

if ($action === 'privacy_preferences') {
    if (empty($_SESSION['user']['id'])) response(['success' => false, 'error' => 'Please sign in.'], 401);
    $preferences = json_store('privacy_preferences');
    $userId = $_SESSION['user']['id'];
    if ($requestMethod === 'GET') {
        response(['success' => true, 'data' => $preferences[$userId] ?? ['marketing' => false, 'analytics' => false]]);
    }
    $data = body();
    $preferences[$userId] = [
        'marketing' => filter_var($data['marketing'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'analytics' => filter_var($data['analytics'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'productUpdates' => filter_var($data['productUpdates'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'educationUpdates' => filter_var($data['educationUpdates'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'updatedAt' => gmdate('c'),
    ];
    if (!save_store('privacy_preferences', $preferences)) response(['success' => false, 'error' => 'Could not save privacy preferences.'], 500);
    audit_event($userId, 'privacy_preferences_updated', 'user', $userId);
    response(['success' => true, 'data' => $preferences[$userId]]);
}

if ($action === 'seller_store') {
    require_role('seller');
    $stores = json_store('seller_stores');
    $id = $_SESSION['user']['id'];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        response(['success' => true, 'data' => $stores[$id] ?? null]);
    }
    $data = body();
    require_fields($data, ['storeName', 'location', 'description']);
    $requestApproval = !empty($data['requestApproval']);
    $status = $requestApproval ? 'Submitted' : 'Draft';
    $stores[$id] = array_merge($stores[$id] ?? [], $data, [
        'sellerId' => $id,
        'status' => $status,
        'updatedAt' => gmdate('c'),
    ]);
    if (!save_store('seller_stores', $stores)) response(['success' => false, 'error' => 'Could not save store.'], 500);
    if ($requestApproval) {
        audit_event($id, 'seller_store_submitted', 'seller_store', (string) ($stores[$id]['slug'] ?? $id));
        notify_roles(['admin', 'super_admin', 'moderator'], 'store', 'Store submitted for review', 'A seller submitted a store for moderation.', (string) ($stores[$id]['slug'] ?? $id));
    }
    response(['success' => true, 'data' => $stores[$id]]);
}

if ($action === 'seller_products') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $products = json_store('products');
        if (!empty($_SESSION['user']) && ($_SESSION['user']['role'] ?? '') === 'seller') {
            $sellerId = $_SESSION['user']['id'];
            $owned = array_values(array_filter($products, fn($item) => ($item['sellerId'] ?? '') === $sellerId));
            $inventory = json_store('inventory');
            foreach ($owned as &$product) {
                foreach ($inventory as $record) {
                    if (($record['productId'] ?? '') === ($product['id'] ?? '')) {
                        $product['stock'] = $record['quantity'] ?? 0;
                        break;
                    }
                }
            }
            unset($product);
            response(['success' => true, 'data' => $owned]);
        }
        $approved = array_values(array_filter($products, fn($item) => ($item['status'] ?? '') === 'Approved'));
        response(['success' => true, 'data' => $approved]);
    }
    require_role('seller');
    $data = body();
    $marketplaceLock = acquire_marketplace_lock();
    if (($data['operation'] ?? '') === 'archive') {
        require_fields($data, ['id']);
        $products = json_store('products');
        foreach ($products as $index => $product) {
            if (($product['id'] ?? '') !== $data['id'] || ($product['sellerId'] ?? '') !== $_SESSION['user']['id']) continue;
            $products[$index]['status'] = 'Archived';
            $products[$index]['updatedAt'] = gmdate('c');
            if (!save_store('products', $products)) response(['success' => false, 'error' => 'Could not archive product.'], 500);
            audit_event($_SESSION['user']['id'], 'seller_product_archived', 'product', $product['id']);
            release_marketplace_lock($marketplaceLock);
            response(['success' => true, 'data' => $products[$index]]);
        }
        response(['success' => false, 'error' => 'Product not found.'], 404);
    }
    require_fields($data, ['name', 'brand', 'category', 'sku', 'price', 'stock']);
    $validCategories = ['Facial cleansers', 'Moisturisers', 'Serums', 'Sunscreens', 'Body care', 'Treatments'];
    if (!in_array($data['category'], $validCategories, true)) response(['success' => false, 'error' => 'Select a supported product category.'], 422);
    $price = filter_var($data['price'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2000000000]]);
    $stock = filter_var($data['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    $discountPrice = ($data['discountPrice'] ?? '') === '' ? null : filter_var($data['discountPrice'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2000000000]]);
    if ($price === false || $stock === false || $discountPrice === false || ($discountPrice !== null && $discountPrice > $price)) {
        response(['success' => false, 'error' => 'Enter valid whole-number prices and stock; a discount cannot exceed the regular price.'], 422);
    }
    $allowedFields = [
        'name', 'brand', 'category', 'subcategory', 'sku', 'manufacturer',
        'price', 'discountPrice', 'size', 'origin', 'expiry', 'stock',
        'description', 'ingredients', 'directions', 'warnings', 'classifications',
    ];
    $cleanData = array_intersect_key($data, array_flip($allowedFields));
    foreach ($cleanData as $field => $value) {
        if ($field === 'classifications') continue;
        if (!is_scalar($value)) response(['success' => false, 'error' => 'Product fields must contain plain text or whole numbers.'], 422);
        $cleanData[$field] = trim((string) $value);
    }
    $lengthLimits = ['name' => 180, 'brand' => 120, 'sku' => 100, 'description' => 5000, 'ingredients' => 5000, 'directions' => 3000, 'warnings' => 3000];
    foreach ($lengthLimits as $field => $limit) {
        if (strlen((string) ($cleanData[$field] ?? '')) > $limit) response(['success' => false, 'error' => 'One or more product fields exceed the allowed length.'], 422);
    }
    $classificationOptions = ['Acne-prone skin', 'Dry skin', 'Sensitive skin', 'Oily skin', 'Combination skin', 'Eczema-prone skin', 'Hyperpigmentation', 'General skincare'];
    $classifications = $data['classifications'] ?? [];
    if (!is_array($classifications) || array_filter($classifications, fn($value) => !is_string($value)) || array_diff($classifications, $classificationOptions)) {
        response(['success' => false, 'error' => 'Product classifications contain unsupported values.'], 422);
    }
    $cleanData['classifications'] = array_values(array_unique($classifications));
    $cleanData['price'] = $price;
    $cleanData['stock'] = $stock;
    $cleanData['discountPrice'] = $discountPrice;
    $products = json_store('products');
    $originalProducts = $products;
    $sellerId = $_SESSION['user']['id'];
    $productIndex = null;
    if (!empty($data['id'])) {
        foreach ($products as $index => $existing) {
            if (($existing['id'] ?? '') === $data['id'] && ($existing['sellerId'] ?? '') === $sellerId) {
                $productIndex = $index;
                break;
            }
        }
        if ($productIndex === null) response(['success' => false, 'error' => 'Product not found.'], 404);
    }
    $id = $productIndex === null ? 'AMS-P-' . bin2hex(random_bytes(5)) : (string) $data['id'];
    foreach ($products as $index => $existing) {
        if ($index !== $productIndex && ($existing['sellerId'] ?? '') === $sellerId && strtolower((string) ($existing['sku'] ?? '')) === strtolower($cleanData['sku'])) {
            response(['success' => false, 'error' => 'That SKU is already used by another product in your store.'], 409);
        }
    }
    $product = array_merge($productIndex === null ? [] : $products[$productIndex], $cleanData, [
        'id' => $id,
        'sellerId' => $sellerId,
        'status' => 'Submitted',
        'createdAt' => $productIndex === null ? gmdate('c') : ($products[$productIndex]['createdAt'] ?? gmdate('c')),
    ]);
    if ($productIndex === null) $products[] = $product;
    else $products[$productIndex] = $product;
    $inventory = json_store('inventory');
    $inventoryChanged = false;
    foreach ($inventory as $index => $record) {
        if (($record['productId'] ?? '') === $id) {
            $inventory[$index]['quantity'] = $stock;
            $inventoryChanged = true;
        }
    }
    if (!save_store('products', $products)) response(['success' => false, 'error' => 'Could not save product.'], 500);
    if ($inventoryChanged && !save_store('inventory', $inventory)) {
        if (!save_store('products', $originalProducts)) {
            response(['success' => false, 'error' => 'Inventory update failed and requires operator recovery.'], 500);
        }
        response(['success' => false, 'error' => 'Could not update product stock.'], 500);
    }
    release_marketplace_lock($marketplaceLock);
    if ($productIndex === null) notify_roles(['admin', 'super_admin', 'moderator'], 'product', 'Product submitted for review', 'A seller submitted a product for moderation.', $product['id']);
    response(['success' => true, 'data' => $product]);
}

if ($action === 'public_store') {
    $slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
    $stores = json_store('seller_stores');
    $store = null;
    foreach ($stores as $candidate) {
        if (($candidate['slug'] ?? '') === $slug && ($candidate['status'] ?? '') === 'Approved') {
            $store = $candidate;
            break;
        }
    }
    if (!$store) response(['success' => false, 'error' => 'Store not found.'], 404);
    $products = json_store('products');
    $approved = array_values(array_filter($products, fn($product) =>
        ($product['sellerId'] ?? '') === $store['sellerId'] && ($product['status'] ?? '') === 'Approved'
    ));
    $approved = public_products($approved);
    $publicStore = array_intersect_key($store, array_flip([
        'storeName', 'location', 'country', 'slug', 'description',
        'deliveryCoverage', 'status', 'updatedAt',
    ]));
    $sellerReviews = array_values(array_filter(json_store('reviews'), fn($review) =>
        ($review['sellerId'] ?? '') === ($store['sellerId'] ?? '') &&
        ($review['status'] ?? '') === 'Published' && !empty($review['verifiedPurchase']
    )));
    $ratingTotal = array_sum(array_map(fn($review) => (int) $review['rating'], $sellerReviews));
    $publicStore['ratingAverage'] = $sellerReviews ? round($ratingTotal / count($sellerReviews), 2) : null;
    $publicStore['reviewCount'] = count($sellerReviews);
    response(['success' => true, 'data' => ['store' => $publicStore, 'products' => $approved]]);
}

if ($action === 'create_order') {
    require_role('buyer');
    $data = body();
    require_fields($data, ['idempotencyKey']);
    $idempotencyKey = strtolower(trim((string) $data['idempotencyKey']));
    if (!preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) response(['success' => false, 'error' => 'Invalid checkout request key. Refresh checkout and try again.'], 422);
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    if (!$items) response(['success' => false, 'error' => 'The cart is empty.'], 422);
    $address = is_array($data['address'] ?? null) ? $data['address'] : [];
    require_fields($address, ['recipient', 'phone', 'country', 'region']);
    $quantities = [];
    foreach ($items as $item) {
        if (!is_array($item) || empty($item['id'])) response(['success' => false, 'error' => 'Invalid cart item.'], 422);
        $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        if ($quantity === false) response(['success' => false, 'error' => 'Invalid product quantity.'], 422);
        $productId = (string) $item['id'];
        $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        if ($quantities[$productId] > 50) response(['success' => false, 'error' => 'Product quantity exceeds the order limit.'], 422);
    }
    if (!consume_rate_limit('order:' . $_SESSION['user']['id'], 10, 3600)) {
        response(['success' => false, 'error' => 'Too many order attempts. Please try again later.'], 429);
    }

    $marketplaceLock = acquire_marketplace_lock();
    $orders = json_store('orders');
    foreach ($orders as $existingOrder) {
        if (($existingOrder['buyerId'] ?? '') === $_SESSION['user']['id'] &&
            ($existingOrder['idempotencyKey'] ?? '') === $idempotencyKey) {
            $carts = json_store('carts');
            $carts[$_SESSION['user']['id']] = [];
            $cartSaved = save_store('carts', $carts);
            release_marketplace_lock($marketplaceLock);
            response([
                'success' => true,
                'data' => $existingOrder,
                'warning' => $cartSaved ? null : 'The order exists, but the saved cart could not be cleared.',
            ]);
        }
    }

    $catalog = json_store('products');
    $inventory = json_store('inventory');
    $updatedCatalog = $catalog;
    $updatedInventory = $inventory;
    $catalogChanged = false;
    $inventoryChanged = false;
    $groups = [];
    $verifiedItems = [];
    $subtotal = 0;
    foreach ($quantities as $productId => $quantity) {
        $product = null;
        $catalogIndex = null;
        foreach ($updatedCatalog as $index => $candidate) {
            if (($candidate['id'] ?? '') === $productId && ($candidate['status'] ?? '') === 'Approved') {
                $product = $candidate;
                $catalogIndex = $index;
                break;
            }
        }
        if (!$product) response(['success' => false, 'error' => 'A product in your cart is no longer available.'], 409);
        $price = filter_var($product['price'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2000000000]]);
        if ($price === false) response(['success' => false, 'error' => 'A product has an invalid server price.'], 409);
        $stock = filter_var($product['stock'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $inventoryIndex = null;
        foreach ($updatedInventory as $index => $record) {
            if (($record['productId'] ?? '') === $product['id']) {
                $inventoryIndex = $index;
                $stock = filter_var($record['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                break;
            }
        }
        if ($stock === false) response(['success' => false, 'error' => 'A product has invalid server stock data.'], 409);
        if ($quantity > $stock) response(['success' => false, 'error' => 'A product no longer has enough stock.'], 409);
        $sellerId = (string) ($product['sellerId'] ?? '');
        if ($sellerId === '') response(['success' => false, 'error' => 'A product has no valid seller.'], 409);
        if ($price > intdiv(PHP_INT_MAX - $subtotal, $quantity)) response(['success' => false, 'error' => 'Order total exceeds the supported limit.'], 422);
        $lineTotal = $price * $quantity;
        $subtotal += $lineTotal;
        $verifiedItem = ['id' => $product['id'], 'name' => $product['name'], 'brand' => $product['brand'] ?? '', 'sellerId' => $sellerId, 'quantity' => $quantity, 'unitPrice' => $price, 'lineTotal' => $lineTotal];
        $verifiedItems[] = $verifiedItem;
        $groups[$sellerId]['sellerId'] = $sellerId;
        $groups[$sellerId]['items'][] = $verifiedItem;
        $groups[$sellerId]['subtotal'] = ($groups[$sellerId]['subtotal'] ?? 0) + $lineTotal;
        if ($inventoryIndex !== null) {
            $updatedInventory[$inventoryIndex]['quantity'] = $stock - $quantity;
            $inventoryChanged = true;
        } else {
            $updatedCatalog[$catalogIndex]['stock'] = $stock - $quantity;
            $catalogChanged = true;
        }
    }
    $reference = 'AMS-' . gmdate('Y') . '-' . strtoupper(bin2hex(random_bytes(5)));
    $deliveryFee = 0;
    $discount = 0;
    $order = [
        'reference' => $reference,
        'buyerId' => $_SESSION['user']['id'],
        'idempotencyKey' => $idempotencyKey,
        'date' => gmdate('c'),
        'status' => 'awaiting_payment_verification',
        'paymentStatus' => 'Pending',
        'items' => $verifiedItems,
        'fulfilments' => array_values($groups),
        'subtotal' => $subtotal,
        'deliveryFee' => $deliveryFee,
        'discount' => $discount,
        'total' => $subtotal + $deliveryFee - $discount,
        'address' => array_map(fn($value) => trim((string) $value), array_intersect_key($address, array_flip(['recipient', 'phone', 'country', 'region', 'city', 'area', 'street', 'landmark']))),
        'deliveryMethod' => trim((string) ($data['deliveryMethod'] ?? '')),
        'verified' => false,
    ];
    if ($catalogChanged && !save_store('products', $updatedCatalog)) {
        release_marketplace_lock($marketplaceLock);
        response(['success' => false, 'error' => 'Could not reserve product stock. No order was created.'], 500);
    }
    if ($inventoryChanged && !save_store('inventory', $updatedInventory)) {
        if ($catalogChanged && !save_store('products', $catalog)) {
            response(['success' => false, 'error' => 'Stock reservation failed and requires operator recovery.'], 500);
        }
        release_marketplace_lock($marketplaceLock);
        response(['success' => false, 'error' => 'Could not reserve product stock. No order was created.'], 500);
    }
    $orders[] = $order;
    if (!save_store('orders', $orders)) {
        $rollbackSucceeded = true;
        if ($catalogChanged) $rollbackSucceeded = save_store('products', $catalog) && $rollbackSucceeded;
        if ($inventoryChanged) $rollbackSucceeded = save_store('inventory', $inventory) && $rollbackSucceeded;
        if (!$rollbackSucceeded) response(['success' => false, 'error' => 'Order creation failed and stock rollback requires operator recovery.'], 500);
        release_marketplace_lock($marketplaceLock);
        response(['success' => false, 'error' => 'Could not create order. Stock was restored.'], 500);
    }
    $carts = json_store('carts');
    $carts[$_SESSION['user']['id']] = [];
    $cartSaved = save_store('carts', $carts);
    release_marketplace_lock($marketplaceLock);
    audit_event($_SESSION['user']['id'], 'pending_order_created', 'order', $reference);
    response([
        'success' => true,
        'data' => $order,
        'warning' => $cartSaved ? null : 'Order created, but the saved cart could not be cleared.',
    ]);
}

response(['success' => false, 'error' => 'Unknown API action.'], 404);
