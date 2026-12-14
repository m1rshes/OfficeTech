<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/../../lib/db.php';

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Проверяем права администратора
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

// Получаем статистику
$usersCount = (int)$pdo->query("
    SELECT COUNT(*) FROM users
")->fetchColumn();

$productsCount = (int)$pdo->query("
    SELECT COUNT(*) FROM products
")->fetchColumn();

$ordersCount = (int)$pdo->query("
    SELECT COUNT(*) FROM orders
")->fetchColumn();

$newOrdersCount = (int)$pdo->query("
    SELECT COUNT(*) FROM orders
    WHERE status = 'new'
")->fetchColumn();

$totalRevenue = (float)$pdo->query("
    SELECT COALESCE(SUM(total), 0)
    FROM orders
    WHERE status NOT IN ('cancelled')
")->fetchColumn();

$pageTitle = 'Панель администратора';

require __DIR__ . '/../../lib/header.php';
?>

<style>
.admin-dashboard {
    max-width: 1150px;
    margin: 35px auto;
    padding: 0 20px;
}

.admin-welcome {
    color: #777;
    margin-bottom: 30px;
}

.admin-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 18px;
    margin: 25px 0 40px;
}

.admin-stat-card {
    background: white;
    border: 1px solid #e8e8e8;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.admin-stat-card h3 {
    font-size: 15px;
    color: #777;
    margin: 0 0 12px;
}

.admin-stat-card p {
    font-size: 29px;
    font-weight: bold;
    margin: 0;
}

.admin-menu {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 18px;
    margin: 20px 0 30px;
}

.admin-menu-item {
    display: block;
    padding: 23px;
    border: 1px solid #e5e5e5;
    border-radius: 12px;
    background: white;
    text-decoration: none;
    color: inherit;
    transition: .2s;
}

.admin-menu-item:hover {
    transform: translateY(-3px);
    border-color: #999;
    box-shadow: 0 5px 15px rgba(0,0,0,.07);
}

.admin-menu-item h3 {
    margin: 0 0 10px;
}

.admin-menu-item p {
    color: #777;
    margin: 0;
    line-height: 1.5;
}

.admin-back {
    display: inline-block;
    padding: 12px 20px;
    background: #333;
    color: white;
    text-decoration: none;
    border-radius: 8px;
}

.admin-back:hover {
    opacity: .85;
}

@media (max-width: 600px) {
    .admin-dashboard {
        padding: 0 12px;
    }
}


</style>

<div class="admin-dashboard">

    <h1>Панель администратора</h1>

    <p class="admin-welcome">
        Добро пожаловать,
        <strong>
            <?= htmlspecialchars(
                $_SESSION['user_name'] ?? 'Администратор',
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </strong>!
        Здесь вы можете управлять интернет-магазином.
    </p>

    <h2>Статистика магазина</h2>

    <div class="admin-stats">

        <div class="admin-stat-card">
            <h3>Пользователи</h3>
            <p><?= $usersCount ?></p>
        </div>

        <div class="admin-stat-card">
            <h3>Товары</h3>
            <p><?= $productsCount ?></p>
        </div>

        <div class="admin-stat-card">
            <h3>Всего заказов</h3>
            <p><?= $ordersCount ?></p>
        </div>

        <div class="admin-stat-card">
            <h3>Новые заказы</h3>
            <p><?= $newOrdersCount ?></p>
        </div>

        <div class="admin-stat-card">
            <h3>Выручка</h3>
            <p>
                <?= number_format($totalRevenue, 0, ',', ' ') ?> ₽
            </p>
        </div>

    </div>

    <h2>Управление магазином</h2>

    <div class="admin-menu">

        <a href="products.php" class="admin-menu-item">
            <h3>Товары</h3>
            <p>
                Добавление новых товаров, изменение информации,
                цен и остатков на складе.
            </p>
        </a>

        <a href="orders.php" class="admin-menu-item">
            <h3>Заказы</h3>
            <p>
                Просмотр заказов, поиск покупателей,
                изменение статусов и удаление заказов.
            </p>
        </a>

        <a href="users.php" class="admin-menu-item">
            <h3>Пользователи</h3>
            <p>
                Просмотр зарегистрированных клиентов,
                поиск пользователей и управление ролями.
            </p>
        </a>

    </div>

    <a href="../index.php" class="admin-back">
        ← Вернуться в магазин
    </a>

</div>

<?php require __DIR__ . '/../../lib/footer.php'; ?>
