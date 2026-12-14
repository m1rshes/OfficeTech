<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/../lib/db.php';

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Получаем данные пользователя
$stmt = $pdo->prepare("
    SELECT last_name, first_name, middle_name, address, phone, email
    FROM users
    WHERE id = ?
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: login.php');
    exit;
}

// Получаем заказы текущего пользователя
$stmt = $pdo->prepare("
    SELECT id, delivery_address, status, total, created_at
    FROM orders
    WHERE user_id = ?
    ORDER BY created_at DESC
");
$stmt->execute([$userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Личный кабинет';
require __DIR__ . '/../lib/header.php';

// Переводим статусы на русский язык
$statusNames = [
    'new'       => 'Новый',
    'paid'      => 'Оплачен',
    'shipped'   => 'Отправлен',
    'done'      => 'Выполнен',
    'cancelled' => 'Отменён'
];
?>

<div class="account-container">

    <h1>Личный кабинет</h1>

    <section class="account-info">
        <h2>Мои данные</h2>

        <p>
            <strong>Фамилия:</strong>
            <?= htmlspecialchars($user['last_name']) ?>
        </p>

        <p>
            <strong>Имя:</strong>
            <?= htmlspecialchars($user['first_name']) ?>
        </p>

        <?php if (!empty($user['middle_name'])): ?>
            <p>
                <strong>Отчество:</strong>
                <?= htmlspecialchars($user['middle_name']) ?>
            </p>
        <?php endif; ?>

        <p>
            <strong>Телефон:</strong>
            <?= htmlspecialchars($user['phone']) ?>
        </p>

        <p>
            <strong>Email:</strong>
            <?= htmlspecialchars($user['email']) ?>
        </p>

        <p>
            <strong>Адрес:</strong>
            <?= htmlspecialchars($user['address']) ?>
        </p>
    </section>

    <section class="account-orders">
        <h2>Мои заказы</h2>

        <?php if (!$orders): ?>

            <p>У вас пока нет оформленных заказов.</p>

        <?php else: ?>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>№ заказа</th>
                            <th>Дата</th>
                            <th>Адрес доставки</th>
                            <th>Статус</th>
                            <th>Сумма</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>
                                    №<?= (int)$order['id'] ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($order['created_at']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($order['delivery_address']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        $statusNames[$order['status']] ?? $order['status']
                                    ) ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (float)$order['total'],
                                        0,
                                        ',',
                                        ' '
                                    ) ?> ₽
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </section>

    <a href="catalog.php" class="btn">Вернуться в каталог</a>

</div>

<?php require __DIR__ . '/../lib/footer.php'; ?>
