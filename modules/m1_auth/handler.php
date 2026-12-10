<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

/**
 * POST /api/auth/register
 */
if ($rest === '/register' && $method === 'POST') {
    $data = json_body();

    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');

    $fields = [];

    if ($username === '') {
        $fields['username'] = 'required';
    } elseif (strlen($username) > 50) {
        $fields['username'] = 'max_length';
    }

    if ($password === '') {
        $fields['password'] = 'required';
    }

    if ($fields !== []) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $stmt = $pdo->prepare(
        'SELECT id FROM users WHERE username = ? LIMIT 1'
    );
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        send_error(409, 'USERNAME_TAKEN');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'pgsql') {
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, is_admin)
                 VALUES (?, ?, 0) RETURNING id'
            );
            $stmt->execute([$username, $passwordHash]);
            $id = (int) $stmt->fetchColumn();
        } else {
            $id = db_insert_and_get_id($pdo, 'users', [
                'username' => $username,
                'password_hash' => $passwordHash,
                'is_admin' => 0,
            ]);
        }
    } catch (PDOException $e) {
        if (in_array($e->getCode(), ['23000', '23505', '19'], true)) {
            send_error(409, 'USERNAME_TAKEN');
        }
        throw $e;
    }

    send_json(201, [
        'id' => $id,
        'username' => $username,
        'is_admin' => 0,
    ]);
}

/**
 * POST /api/auth/login
 */
if ($rest === '/login' && $method === 'POST') {
    $data = json_body();

    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');

    if ($username === '' || $password === '') {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, password_hash, is_admin
         FROM users
         WHERE username = ?
         LIMIT 1'
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($password, $user['password_hash'])) {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];

    $token = bin2hex(random_bytes(32));
    $_SESSION['auth_token'] = $token;

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin'],
        'token' => $token,
    ]);
}

/**
 * POST /api/auth/logout
 */
if ($rest === '/logout' && $method === 'POST') {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    send_json(200, ['ok' => true]);
}

/**
 * GET /api/auth/me
 */
if ($rest === '/me' && $method === 'GET') {
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, is_admin
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $_SESSION = [];
        session_destroy();
        send_error(401, 'AUTH_REQUIRED');
    }

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin'],
    ]);
}

send_error(404, 'NOT_FOUND');