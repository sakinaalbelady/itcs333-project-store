<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m4_orders handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = strtoupper(http_method());

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$currentUser = null;
if (isset($_SESSION['user']) && is_array($_SESSION['user']) && isset($_SESSION['user']['id'])) {
    $currentUser = [
        'id' => (int) $_SESSION['user']['id'],
        'is_admin' => !empty($_SESSION['user']['is_admin']) ? 1 : 0,
    ];
} elseif (isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])) {
    $currentUser = [
        'id' => (int) $_SESSION['user_id'],
        'is_admin' => !empty($_SESSION['is_admin']) ? 1 : 0,
    ];
} elseif (!empty($_SERVER['HTTP_X_USER_ID']) && is_numeric($_SERVER['HTTP_X_USER_ID'])) {
    $currentUser = [
        'id' => (int) $_SERVER['HTTP_X_USER_ID'],
        'is_admin' => !empty($_SERVER['HTTP_X_IS_ADMIN']) && (string) $_SERVER['HTTP_X_IS_ADMIN'] === '1' ? 1 : 0,
    ];
}


if ($currentUser === null) {
    send_error(401, 'AUTH_REQUIRED');
}

$pdo = db();

$trimmedRest = trim($rest, '/');
$segments = $trimmedRest === '' ? [] : explode('/', $trimmedRest);

if ($method === 'POST' && count($segments) === 0) {
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT ci.product_id, ci.qty, p.price, p.stock
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.user_id = ?
             ORDER BY ci.id ASC'
        );
        $stmt->execute([$currentUser['id']]);
        $cartRows = $stmt->fetchAll();

        if (!$cartRows || count($cartRows) === 0) {
            $pdo->rollBack();
            send_error(400, 'CART_EMPTY');
        }
$total = 0.0;
        $orderItems = [];
        foreach ($cartRows as $row) {
            $productId = (int) $row['product_id'];
            $qty = (int) $row['qty'];
            $unitPrice = (float) $row['price'];
            $stock = (int) $row['stock'];

            if ($qty <= 0 || $stock < $qty) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => $productId]);
            }

            $total += ($qty * $unitPrice);
            $orderItems[] = [
                'product_id' => $productId,
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ];
        }

        $total = round($total, 2);
        $createdAt = gmdate('c');
        $orderId = db_insert_and_get_id($pdo, 'orders', [
            'user_id' => $currentUser['id'],
            'total' => $total,
            'created_at' => $createdAt,
        ]);
        $insertItemStmt = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, qty, unit_price) VALUES (?, ?, ?, ?)'
        );
        $updateStockStmt = $pdo->prepare(
            'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
        );

        foreach ($orderItems as $item) {
            $insertItemStmt->execute([
                $orderId,
                $item['product_id'],
                $item['qty'],
                $item['unit_price'],
            ]);

            $updateStockStmt->execute([
                $item['qty'],
                $item['product_id'],
                $item['qty'],
            ]);

            if ($updateStockStmt->rowCount() === 0) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => $item['product_id']]);
            }
        }$clearCartStmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
        $clearCartStmt->execute([$currentUser['id']]);

        $pdo->commit();

        send_json(201, [
            'id' => $orderId,
            'user_id' => $currentUser['id'],
            'total' => $total,
            'created_at' => $createdAt,
            'items' => $orderItems,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        send_error(500, 'ORDER_CHECKOUT_FAILED');
    }
}
if ($method === 'GET' && count($segments) === 0) {
    $stmt = $pdo->prepare(
        'SELECT id, total, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY id DESC'
    );
    $stmt->execute([$currentUser['id']]);
    $rows = $stmt->fetchAll();

    $data = [];
    foreach ($rows as $row) {
        $data[] = [
            'id' => (int) $row['id'],
            'total' => (float) $row['total'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    send_json(200, ['data' => $data]);
}
if ($method === 'GET' && count($segments) === 1) {
    $orderId = param_id($segments[0]);
    if ($orderId === null) {
        send_error(404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare(
        'SELECT id, user_id, total, created_at
         FROM orders
         WHERE id = ?'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        send_error(404, 'NOT_FOUND');
    }

    $ownerId = (int) $order['user_id'];
    $isAdmin = $currentUser['is_admin'] === 1;
    if ($ownerId !== $currentUser['id'] && !$isAdmin) {
        send_error(403, 'FORBIDDEN');
    }

    $itemsStmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price
         FROM order_items
         WHERE order_id = ?
         ORDER BY id ASC'
    );
    $itemsStmt->execute([$orderId]);
    $rawItems = $itemsStmt->fetchAll();

    $items = [];
    foreach ($rawItems as $item) {
        $items[] = [
            'product_id' => (int) $item['product_id'],
            'qty' => (int) $item['qty'],
            'unit_price' => (float) $item['unit_price'],
        ];
    }

    send_json(200, [
        'id' => (int) $order['id'],
        'user_id' => $ownerId,
        'total' => (float) $order['total'],
        'created_at' => (string) $order['created_at'],
        'items' => $items,
    ]);
}

send_error(404, 'NOT_FOUND');
