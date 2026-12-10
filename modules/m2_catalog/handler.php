<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m2_catalog handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

// TODO: implement your module's endpoints here (see contracts/).

$method = http_method();
$pdo = db();

// Convert database product values to the required API format.
function m2_product_row(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'category_id' => (int) $r['category_id'],
        'name' => $r['name'],
        'price' => (float) $r['price'],
        'stock' => (int) $r['stock'],
    ];
}

switch (true) {

    // 1. List products with optional search and category filter.
    case $method === 'GET' && $rest === '/products': {

        $sql = 'SELECT * FROM products WHERE 1=1';
        $args = [];

        if (isset($_GET['category_id']) && is_numeric($_GET['category_id'])) {
            $sql .= ' AND category_id = ?';
            $args[] = (int) $_GET['category_id'];
        }

        if (isset($_GET['q']) && is_string($_GET['q']) && $_GET['q'] !== '') {            
            $sql .= ' AND name LIKE ?';
            $args[] = '%' . $_GET['q'] . '%';
        }

        $sql .= ' ORDER BY id';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);

        $rows = array_map('m2_product_row', $stmt->fetchAll());

        send_json(200, ['data' => $rows]);
    }

    // 2. Get one product by ID.
    case $method === 'GET' && preg_match('#^/products/(\d+)$#', $rest, $mm): {

        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([(int) $mm[1]]);

        $row = $stmt->fetch();

        if (!$row) {
            send_error(404, 'NOT_FOUND');
        }

        send_json(200, m2_product_row($row));
    }

    // 3. List all categories.
    case $method === 'GET' && $rest === '/categories': {

        $rows = $pdo->query(
            'SELECT id, name FROM categories ORDER BY id'
        )->fetchAll();

        send_json(200, [
            'data' => array_map(
                fn($r) => [
                    'id' => (int) $r['id'],
                    'name' => $r['name']
                ],
                $rows
            )
        ]);
    }

    default:
        send_error(404, 'NOT_FOUND');
}
