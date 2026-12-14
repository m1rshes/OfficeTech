<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/../../lib/db.php';

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Проверка прав администратора
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

// Экранирование вывода
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF-токен
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$allowedStatuses = [
    'new' => 'Новый',
    'paid' => 'Оплачен',
    'shipped' => 'Отправлен',
    'done' => 'Выполнен',
    'cancelled' => 'Отменён'
];

$error = '';
$success = '';

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = 'Ошибка безопасности. Обновите страницу и попробуйте снова.';
    } else {

        $action = $_POST['action'] ?? '';
        $orderId = (int)($_POST['order_id'] ?? 0);

        // Изменение статуса заказа
        if ($action === 'change_status' && $orderId > 0) {

            $newStatus = $_POST['status'] ?? '';

            if (!array_key_exists($newStatus, $allowedStatuses)) {
                $error = 'Выбран неизвестный статус.';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET status = ?
                    WHERE id = ?
                ");

                $stmt->execute([$newStatus, $orderId]);

                $success = 'Статус заказа успешно изменён.';
            }
        }

        // Удаление заказа
        elseif ($action === 'delete' && $orderId > 0) {

            try {
                $pdo->beginTransaction();

                // Получаем заказ
                $stmt = $pdo->prepare("
                    SELECT status
                    FROM orders
                    WHERE id = ?
                    FOR UPDATE
                ");
                $stmt->execute([$orderId]);
                $order = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$order) {
                    throw new Exception('Заказ не найден.');
                }

                // Если заказ ещё новый, возвращаем товары на склад
                if ($order['status'] === 'new') {

                    $stmt = $pdo->prepare("
                        SELECT product_id, quantity
                        FROM order_items
                        WHERE order_id = ?
                    ");
                    $stmt->execute([$orderId]);
                    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    $restore = $pdo->prepare("
                        UPDATE products
                        SET stock = stock + ?
                        WHERE id = ?
                    ");

                    foreach ($items as $item) {
                        $restore->execute([
                            $item['quantity'],
                            $item['product_id']
                        ]);
                    }
                }

                // Удаляем состав заказа
                $stmt = $pdo->prepare("
                    DELETE FROM order_items
                    WHERE order_id = ?
                ");
                $stmt->execute([$orderId]);

                // Удаляем сам заказ
                $stmt = $pdo->prepare("
                    DELETE FROM orders
                    WHERE id = ?
                ");
                $stmt->execute([$orderId]);

                $pdo->commit();

                $success = 'Заказ успешно удалён.';

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = 'Не удалось удалить заказ: ' . $e->getMessage();
            }
        }
    }
}

// Поиск заказов
$search = trim($_GET['q'] ?? '');

$sql = "
    SELECT
        o.id,
        o.user_id,
        o.delivery_address,
        o.status,
        o.total,
        o.created_at,
        u.last_name,
        u.first_name,
        u.middle_name,
        u.phone,
        u.email
    FROM orders o
    JOIN users u ON o.user_id = u.id
";

$params = [];

if ($search !== '') {
    $sql .= "
        WHERE
            CAST(o.id AS CHAR) LIKE ?
            OR u.last_name LIKE ?
            OR u.first_name LIKE ?
            OR u.middle_name LIKE ?
            OR u.phone LIKE ?
            OR u.email LIKE ?
    ";

    $term = '%' . $search . '%';

    $params = [
        $term,
        $term,
        $term,
        $term,
        $term,
        $term
    ];
}

$sql .= " ORDER BY o.created_at DESC, o.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получаем товары всех найденных заказов
$orderItems = [];

if (!empty($orders)) {

    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $stmt = $pdo->prepare("
        SELECT
            oi.order_id,
            oi.quantity,
            oi.price,
            p.name AS product_name
        FROM order_items oi
        JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id IN ($placeholders)
        ORDER BY oi.order_id DESC
    ");

    $stmt->execute($orderIds);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $orderItems[$item['order_id']][] = $item;
    }
}

$pageTitle = 'Управление заказами';
require __DIR__ . '/../../lib/header.php';
?>

<style>
.admin-orders {
    max-width: 1200px;
    margin: 35px auto;
    padding: 0 20px;
}

.admin-orders h1 {
    margin-bottom: 10px;
}

.admin-subtitle {
    color: #777;
    margin-bottom: 25px;
}

.admin-search {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.admin-search input {
    flex: 1;
    min-width: 220px;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.admin-btn {
    display: inline-block;
    padding: 10px 16px;
    border: none;
    border-radius: 7px;
    background: #333;
    color: white;
    text-decoration: none;
    cursor: pointer;
}

.admin-btn:hover {
    opacity: .85;
}

.order-card {
    border: 1px solid #e5e5e5;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    background: white;
}

.order-top {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 15px;
}

.order-number {
    font-size: 20px;
    font-weight: bold;
}

.order-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}

.order-info p {
    margin: 0;
    line-height: 1.5;
}

.order-products {
    background: #f7f7f7;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.order-products h3 {
    margin-top: 0;
    font-size: 16px;
}

.order-products ul {
    padding-left: 20px;
    margin-bottom: 0;
}

.order-actions {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.order-actions select {
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

.btn-save {
    background: #26734d;
}

.btn-delete {
    background: #c0392b;
}

.status-new {
    color: #b7791f;
    font-weight: bold;
}

.status-paid {
    color: #26734d;
    font-weight: bold;
}

.status-shipped {
    color: #2874a6;
    font-weight: bold;
}

.status-done {
    color: #26734d;
    font-weight: bold;
}

.status-cancelled {
    color: #c0392b;
    font-weight: bold;
}

.admin-message {
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.admin-success {
    background: #e6f4ea;
    color: #26734d;
}

.admin-error {
    background: #fdecea;
    color: #c0392b;
}

.no-orders {
    padding: 30px;
    text-align: center;
    background: #f7f7f7;
    border-radius: 10px;
}

@media (max-width: 600px) {
    .admin-orders {
        padding: 0 12px;
    }

    .order-card {
        padding: 14px;
    }
}
</style>

<div class="admin-orders">

    <h1>Управление заказами</h1>

    <p class="admin-subtitle">
        Просмотр, поиск и редактирование заказов покупателей.
    </p>

    <?php if ($success): ?>
        <div class="admin-message admin-success">
            <?= h($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="admin-message admin-error">
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="admin-search">

        <input
            type="text"
            name="q"
            placeholder="Номер заказа, ФИО, телефон или email"
            value="<?= h($search) ?>"
        >

        <button type="submit" class="admin-btn">
            Найти
        </button>

        <a href="orders.php" class="admin-btn">
            Сбросить
        </a>

    </form>

    <p>
        Найдено заказов: <strong><?= count($orders) ?></strong>
    </p>

    <?php if (empty($orders)): ?>

        <div class="no-orders">
            Заказы не найдены.
        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <div class="order-card">

                <div class="order-top">

                    <div class="order-number">
                        Заказ №<?= (int)$order['id'] ?>
                    </div>

                    <div>
                        <?php
                        $status = $order['status'];
                        $statusText = $allowedStatuses[$status] ?? $status;
                        ?>
                        <span class="status-<?= h($status) ?>">
                            <?= h($statusText) ?>
                        </span>
                    </div>

                </div>

                <div class="order-info">

                    <p>
                        <strong>Покупатель:</strong><br>
                        <?= h($order['last_name']) ?>
                        <?= h($order['first_name']) ?>
                        <?= h($order['middle_name']) ?>
                    </p>

                    <p>
                        <strong>Телефон:</strong><br>
                        <?= h($order['phone']) ?>
                    </p>

                    <p>
                        <strong>Email:</strong><br>
                        <?= h($order['email']) ?>
                    </p>

                    <p>
                        <strong>Дата заказа:</strong><br>
                        <?= h($order['created_at']) ?>
                    </p>

                    <p>
                        <strong>Адрес доставки:</strong><br>
                        <?= h($order['delivery_address']) ?>
                    </p>

                    <p>
                        <strong>Сумма заказа:</strong><br>
                        <?= number_format((float)$order['total'], 0, ',', ' ') ?> ₽
                    </p>

                </div>

                <div class="order-products">

                    <h3>Состав заказа</h3>

                    <?php if (!empty($orderItems[$order['id']])): ?>

                        <ul>
                            <?php foreach ($orderItems[$order['id']] as $item): ?>

                                <li>
                                    <?= h($item['product_name']) ?>
                                    — <?= (int)$item['quantity'] ?> шт.
                                    × <?= number_format((float)$item['price'], 0, ',', ' ') ?> ₽
                                </li>

                            <?php endforeach; ?>
                        </ul>

                    <?php else: ?>

                        <p>Товары не найдены.</p>

                    <?php endif; ?>

                </div>

                <div class="order-actions">

                    <form method="POST" class="order-actions">

                        <input type="hidden" name="csrf_token"
                               value="<?= h($csrfToken) ?>">

                        <input type="hidden" name="action"
                               value="change_status">

                        <input type="hidden" name="order_id"
                               value="<?= (int)$order['id'] ?>">

                        <select name="status">

                            <?php foreach ($allowedStatuses as $value => $label): ?>

                                <option
                                    value="<?= h($value) ?>"
                                    <?= $order['status'] === $value ? 'selected' : '' ?>
                                >
                                    <?= h($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button type="submit" class="admin-btn btn-save">
                            Сохранить статус
                        </button>

                    </form>

                    <form method="POST"
                          onsubmit="return confirm('Вы действительно хотите удалить заказ №<?= (int)$order['id'] ?>?');">

                        <input type="hidden" name="csrf_token"
                               value="<?= h($csrfToken) ?>">

                        <input type="hidden" name="action"
                               value="delete">

                        <input type="hidden" name="order_id"
                               value="<?= (int)$order['id'] ?>">

                        <button type="submit" class="admin-btn btn-delete">
                            Удалить заказ
                        </button>

                    </form>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="index.php" class="admin-btn">
            ← Вернуться в админку
        </a>
    </p>

</div>

<?php require __DIR__ . '/../../lib/footer.php'; ?>
