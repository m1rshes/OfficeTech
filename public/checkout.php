<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/../lib/db.php';

// Оформлять заказ могут только авторизованные пользователи
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$error = '';

// Получаем данные пользователя
$stmt = $pdo->prepare(
    "SELECT last_name, first_name, phone, address
     FROM users
     WHERE id = ?"
);
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: logout.php');
    exit;
}

// Получаем корзину
$stmt = $pdo->prepare(
    "SELECT ci.product_id, ci.quantity, p.name, p.price, p.stock
     FROM cart_items ci
     JOIN products p ON p.id = ci.product_id
     WHERE ci.user_id = ?"
);
$stmt->execute([$userId]);
$items = $stmt->fetchAll();

if (!$items) {
    header('Location: cart.php');
    exit;
}

// Обработка оформления заказа
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim($_POST['delivery_address'] ?? '');

    if ($address === '') {
        $error = 'Укажите адрес доставки.';
    } elseif (mb_strlen($address) > 255) {
        $error = 'Адрес слишком длинный.';
    } else {
        try {
            $pdo->beginTransaction();

            // Повторно проверяем корзину и остатки непосредственно перед заказом
            $stmt = $pdo->prepare(
                "SELECT ci.product_id, ci.quantity, p.name, p.price, p.stock
                 FROM cart_items ci
                 JOIN products p ON p.id = ci.product_id
                 WHERE ci.user_id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$userId]);
            $orderItems = $stmt->fetchAll();

            if (!$orderItems) {
                throw new Exception('Корзина пуста.');
            }

            $total = 0;

            foreach ($orderItems as $item) {
                if ((int)$item['quantity'] > (int)$item['stock']) {
                    throw new Exception(
                        'Недостаточно товара «' . $item['name'] .
                        '». Доступно: ' . $item['stock'] . ' шт.'
                    );
                }

                $total += (float)$item['price'] * (int)$item['quantity'];
            }

            // Создаём заказ
            $stmt = $pdo->prepare(
                "INSERT INTO orders (user_id, delivery_address, status, total)
                 VALUES (?, ?, 'new', ?)"
            );
            $stmt->execute([$userId, $address, $total]);

            $orderId = (int)$pdo->lastInsertId();

            // Сохраняем состав заказа и цену на момент покупки
            $insertItem = $pdo->prepare(
                "INSERT INTO order_items (order_id, product_id, quantity, price)
                 VALUES (?, ?, ?, ?)"
            );

            // Уменьшаем остатки товаров
            $updateStock = $pdo->prepare(
                "UPDATE products
                 SET stock = stock - ?
                 WHERE id = ? AND stock >= ?"
            );

            foreach ($orderItems as $item) {
                $insertItem->execute([
                    $orderId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['price']
                ]);

                $updateStock->execute([
                    $item['quantity'],
                    $item['product_id'],
                    $item['quantity']
                ]);

                if ($updateStock->rowCount() !== 1) {
                    throw new Exception(
                        'Не удалось обновить остаток товара «' .
                        $item['name'] . '». Попробуйте ещё раз.'
                    );
                }
            }

            // Очищаем корзину пользователя
            $stmt = $pdo->prepare(
                "DELETE FROM cart_items WHERE user_id = ?"
            );
            $stmt->execute([$userId]);

            $pdo->commit();

            header('Location: order_success.php?id=' . $orderId);
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e instanceof PDOException
                ? 'Не удалось оформить заказ. Попробуйте ещё раз.'
                : $e->getMessage();
        }
    }
}

$pageTitle = 'Оформление заказа';
require __DIR__ . '/../lib/header.php';
?>

<h1 id="page-title">Оформление заказа</h1>

<?php if ($error): ?>
    <p class="error"><?= h($error) ?></p>
<?php endif; ?>

<div class="checkout-container">

    <section class="checkout-info">
        <h2>Данные покупателя</h2>

        <p>
            <strong>ФИО:</strong>
            <?= h($user['last_name'] . ' ' . $user['first_name']) ?>
        </p>

        <p>
            <strong>Телефон:</strong>
            <?= h($user['phone']) ?>
        </p>

        <form method="post">
            <h2>Адрес доставки</h2>

            <label for="delivery_address">Укажите адрес доставки:</label>
            <textarea
                id="delivery_address"
                name="delivery_address"
                rows="3"
                maxlength="255"
                required
            ><?= h($_POST['delivery_address'] ?? $user['address']) ?></textarea>

            <button type="submit">Подтвердить заказ</button>
        </form>
    </section>

    <section class="checkout-summary">
        <h2>Ваш заказ</h2>

        <?php $total = 0; ?>

        <?php foreach ($items as $item): ?>
            <?php
                $lineTotal = (float)$item['price'] * (int)$item['quantity'];
                $total += $lineTotal;
            ?>

            <div class="checkout-item">
                <p><?= h($item['name']) ?></p>
                <p>
                    <?= (int)$item['quantity'] ?> шт. ×
                    <?= number_format((float)$item['price'], 2, ',', ' ') ?> ₽
                </p>
                <strong>
                    <?= number_format($lineTotal, 2, ',', ' ') ?> ₽
                </strong>
            </div>
        <?php endforeach; ?>

        <h3>
            Итого:
            <?= number_format($total, 2, ',', ' ') ?> ₽
        </h3>
    </section>

</div>

<?php require __DIR__ . '/../lib/footer.php'; ?>
