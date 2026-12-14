<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../lib/db.php';

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Получаем номер заказа
$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($orderId <= 0) {
    header('Location: index.php');
    exit;
}

// Получаем заказ только текущего пользователя
$stmt = $pdo->prepare("
    SELECT id, delivery_address, status, total, created_at
    FROM orders
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$orderId, $_SESSION['user_id']]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header('Location: index.php');
    exit;
}

$pageTitle = 'Заказ успешно оформлен';
require __DIR__ . '/../lib/header.php';
?>

<div class="container order-success">
    <h1>Заказ успешно оформлен!</h1>

    <p>Спасибо за покупку!</p>

    <div class="checkout-summary">
        <p><strong>Номер заказа:</strong> №<?= (int)$order['id'] ?></p>

        <p><strong>Дата оформления:</strong>
            <?= htmlspecialchars($order['created_at']) ?>
        </p>

        <p><strong>Статус:</strong>
            <?= htmlspecialchars($order['status']) ?>
        </p>

        <p><strong>Адрес доставки:</strong>
            <?= htmlspecialchars($order['delivery_address']) ?>
        </p>

        <p><strong>Сумма заказа:</strong>
            <?= number_format((float)$order['total'], 0, ',', ' ') ?> ₽
        </p>
    </div>

    <a href="catalog.php" class="btn">Вернуться в каталог</a>
    <a href="index.php" class="btn">На главную</a>
</div>

<?php require __DIR__ . '/../lib/footer.php'; ?>
