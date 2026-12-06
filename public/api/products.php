<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$id = $_GET['id'] ?? null;

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

function respond(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data);
}

function find_product(PDO $pdo, $id): ?array
{
    if (!is_numeric($id)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function validate_product(array $input): array
{
    $errors = [];

    $name = $input['name'] ?? null;
    if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100) {
        $errors['name'] = 'name is required (1-100 characters)';
    }

    $price = $input['price'] ?? null;
    if (!is_numeric($price) || $price < 0) {
        $errors['price'] = 'price is required and must be a number >= 0';
    }

    $stock = $input['stock'] ?? 0;
    if (!is_int($stock) || $stock < 0) {
        $errors['stock'] = 'stock must be an integer >= 0';
    }

    return $errors;
}

try {
    switch ($method) {
        case 'GET':
            if ($id === null) {
                $stmt = $pdo->query('SELECT * FROM products ORDER BY id');
                respond(200, $stmt->fetchAll());
                break;
            }
            $product = find_product($pdo, $id);
            if ($product === null) {
                respond(404, ['error' => 'not found']);
                break;
            }
            respond(200, $product);
            break;

        case 'POST':
            $errors = validate_product($input);
            if (!empty($errors)) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
                break;
            }
            $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)');
            $stmt->execute([trim($input['name']), $input['price'], $input['stock'] ?? 0]);
            $newId = $pdo->lastInsertId();
            respond(201, find_product($pdo, $newId) ?? ['id' => $newId]);
            break;

        case 'PUT':
            $product = find_product($pdo, $id);
            if ($product === null) {
                respond(404, ['error' => 'not found']);
                break;
            }
            $errors = validate_product($input);
            if (!empty($errors)) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
                break;
            }
            $stmt = $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?');
            $stmt->execute([trim($input['name']), $input['price'], $input['stock'] ?? 0, $id]);
            respond(200, find_product($pdo, $id) ?? []);
            break;

        case 'DELETE':
            $product = find_product($pdo, $id);
            if ($product === null) {
                respond(404, ['error' => 'not found']);
                break;
            }
            $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
            $stmt->execute([$id]);
            respond(200, ['deleted' => true]);
            break;

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Exception $e) {
    respond(500, ['error' => 'server error']);
}
