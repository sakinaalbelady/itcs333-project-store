<?php
declare(strict_types=1);

/**
 * m3_cart: per-user shopping cart. Contract: contracts/cart.md
 * Routes: GET /api/cart, POST /api/cart, PATCH|DELETE /api/cart/{id}
 */

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo    = db();

/** Logged-in user id (set by M1 in the session) or 401. */
function m3_current_user_id(): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    return (int) $_SESSION['user_id'];
}

/** Build one cart line in the contract shape. */
function m3_line(int $id, int $productId, int $qty, $price): array
{
    $unit = (float) $price;
    return [
        'id'         => $id,
        'product_id' => $productId,
        'qty'        => $qty,
        'unit_price' => $unit,
        'subtotal'   => round($unit * $qty, 2),
    ];
}

/** qty must be an integer >= 1, otherwise 422. */
function m3_require_qty(array $body): int
{
    $qty = isset($body['qty']) ? filter_var($body['qty'], FILTER_VALIDATE_INT) : false;
    if ($qty === false || $qty < 1) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }
    return $qty;
}

// ---- routing: "" or "/{id}" ----
$lineId = null;
if ($rest !== '') {
    if (!preg_match('#^/(\d+)$#', $rest, $m) || param_id($m[1]) === null) {
        send_error(404, 'NOT_FOUND');
    }
    $lineId = (int) $m[1];
}

// GET /api/cart
if ($lineId === null && $method === 'GET') {
    $uid = m3_current_user_id();
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.user_id = ?
         ORDER BY c.id'
    );
    $stmt->execute([$uid]);

    $lines = [];
    $total = 0.0;
    foreach ($stmt->fetchAll() as $r) {
        $line = m3_line((int) $r['id'], (int) $r['product_id'], (int) $r['qty'], $r['price']);
        $lines[] = $line;
        $total += $line['subtotal'];
    }
    send_json(200, ['data' => $lines, 'total' => round($total, 2)]);
}

// POST /api/cart
if ($lineId === null && $method === 'POST') {
    $uid  = m3_current_user_id();
    $body = json_body();

    $pid = param_id(isset($body['product_id']) ? (string) $body['product_id'] : null);
    if ($pid === null) {
        send_error(422, 'VALIDATION', ['fields' => ['product_id' => 'required']]);
    }
    $qty = m3_require_qty($body);

    $stmt = $pdo->prepare('SELECT id, price FROM products WHERE id = ?');
    $stmt->execute([$pid]);
    $product = $stmt->fetch();
    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $id = db_insert_and_get_id($pdo, 'cart_items', [
        'user_id'    => $uid,
        'product_id' => $pid,
        'qty'        => $qty,
    ]);
    send_json(201, m3_line($id, $pid, $qty, $product['price']));
}

// PATCH /api/cart/{id}
if ($lineId !== null && $method === 'PATCH') {
    $uid = m3_current_user_id();
    $qty = m3_require_qty(json_body());

    // Only the owner's line is visible: someone else's line looks like "not found".
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, p.price
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.id = ? AND c.user_id = ?'
    );
    $stmt->execute([$lineId, $uid]);
    $row = $stmt->fetch();
    if (!$row) {
        send_error(404, 'NOT_FOUND');
    }

    $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ?')->execute([$qty, $lineId]);
    send_json(200, m3_line($lineId, (int) $row['product_id'], $qty, $row['price']));
}

// DELETE /api/cart/{id}
if ($lineId !== null && $method === 'DELETE') {
    $uid = m3_current_user_id();
    $stmt = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?');
    $stmt->execute([$lineId, $uid]);
    if ($stmt->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }
    send_json(200, ['deleted' => true]);
}

send_error(404, 'NOT_FOUND');