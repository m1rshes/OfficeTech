<?php
session_start();
require __DIR__ . '/../lib/db.php';

// Корзина доступна только вошедшим пользователям
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$userId = (int)$_SESSION['user_id'];

$error = '';

// Обработка изменения количества и удаления
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? '';
    $productId = (isset($_POST['product_id']) && ctype_digit((string)$_POST['product_id']))
                    ? (int)$_POST['product_id'] : 0;

    if ($productId > 0 && $action === 'delete') {
        $pdo->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?")
            ->execute([$userId, $productId]);
        header('Location: cart.php?ok=deleted');
        exit;
    }

    if ($productId > 0 && $action === 'update') {
        $qty = (isset($_POST['quantity']) && ctype_digit((string)$_POST['quantity']))
                    ? (int)$_POST['quantity'] : -1;

        // Остаток товара на сервере
        $st = $pdo->prepare("SELECT stock, name FROM products WHERE id = ?");
        $st->execute([$productId]);
        $prod = $st->fetch();

        if (!$prod) {
            $error = 'Товар не найден';
        } elseif ($qty < 0) {
            $error = 'Укажите количество';
        } elseif ($qty === 0) {
            $pdo->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?")
                ->execute([$userId, $productId]);
            header('Location: cart.php?ok=deleted');
            exit;
        } elseif ($qty > (int)$prod['stock']) {
            $error = 'Товара «' . $prod['name'] . '» доступно только ' . (int)$prod['stock'] . ' шт.';
        } else {
            $pdo->prepare("UPDATE cart_items SET quantity = ? WHERE user_id = ? AND product_id = ?")
                ->execute([$qty, $userId, $productId]);
            header('Location: cart.php?ok=updated');
            exit;
        }
    }
}

// Позиции корзины с актуальными ценами и остатками
$stmt = $pdo->prepare(
    "SELECT ci.product_id, ci.quantity, p.name, p.article, p.price, p.stock, p.image
     FROM cart_items ci
     JOIN products p ON p.id = ci.product_id
     WHERE ci.user_id = ?
     ORDER BY p.name"
);
$stmt->execute([$userId]);
$items = $stmt->fetchAll();

$total     = 0;
$hasIssues = false;
foreach ($items as &$row) {
    $row['line_total'] = $row['price'] * $row['quantity'];
    $total += $row['line_total'];
    // Товара не хватает или его нет в наличии
    $row['issue'] = $row['stock'] < $row['quantity'];
    if ($row['issue']) $hasIssues = true;
}
unset($row);

$okMessages = [
    'updated' => 'Количество обновлено.',
    'deleted' => 'Товар удалён из корзины.',
];
$ok = $okMessages[$_GET['ok'] ?? ''] ?? '';

$pageTitle = 'Корзина';
require __DIR__ . '/../lib/header.php';
?>

<h1 id="page-title">Корзина</h1>

<?php if ($ok): ?>
    <p class="success"><?= h($ok) ?></p>
<?php endif; ?>

<?php if ($error): ?>
    <p class="error"><?= h($error) ?></p>
<?php endif; ?>

<?php if (!$items): ?>
    <p>Корзина пуста. <a href="catalog.php">Перейти в каталог</a></p>
<?php else: ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Товар</th>
                    <th>Цена</th>
                    <th>Количество</th>
                    <th>Сумма</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $row): ?>
                <tr class="<?= $row['issue'] ? 'row-issue' : '' ?>">
                    <td>
                        <a href="product.php?id=<?= (int)$row['product_id'] ?>"><?= h($row['name']) ?></a>
                        <br><small>Артикул: <?= h($row['article']) ?></small>
                        <?php if ($row['issue']): ?>
                            <br><small class="error">Доступно только <?= (int)$row['stock'] ?> шт.</small>
                        <?php endif; ?>
                    </td>
                    <td><?= number_format((float)$row['price'], 0, ',', ' ') ?> ₽</td>
                    <td>
                        <form method="post" class="qty-form">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="product_id" value="<?= (int)$row['product_id'] ?>">
                            <input type="number" name="quantity" value="<?= (int)$row['quantity'] ?>"
                                   min="0" max="<?= (int)$row['stock'] ?>" aria-label="Количество">
                            <button type="submit" class="btn-small">Обновить</button>
                        </form>
                    </td>
                    <td><?= number_format((float)$row['line_total'], 0, ',', ' ') ?> ₽</td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="product_id" value="<?= (int)$row['product_id'] ?>">
                            <button type="submit" class="btn-danger">Удалить</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="cart-summary">
        <p class="cart-total">Итого: <strong><?= number_format((float)$total, 0, ',', ' ') ?> ₽</strong></p>

        <?php if ($hasIssues): ?>
            <p class="error">Исправьте количество у товаров, которых не хватает на складе, и только потом оформляйте заказ.</p>
        <?php else: ?>
            <a class="btn-checkout" href="checkout.php">Оформить заказ</a>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/../lib/footer.php'; ?>
