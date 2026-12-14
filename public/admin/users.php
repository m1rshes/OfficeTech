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

// Проверка администратора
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

$error = '';
$success = '';

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = 'Ошибка безопасности. Обновите страницу.';
    } else {

        $action = $_POST['action'] ?? '';
        $userId = (int)($_POST['user_id'] ?? 0);

        // Изменение роли
        if ($action === 'change_role' && $userId > 0) {

            $newRole = $_POST['role'] ?? '';

            if (!in_array($newRole, ['user', 'admin'], true)) {
                $error = 'Некорректная роль.';
            } elseif ($userId === (int)$_SESSION['user_id']) {
                $error = 'Нельзя изменить собственную роль.';
            } else {

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE id = ?
                ");
                $stmt->execute([$userId]);

                if (!$stmt->fetch()) {
                    $error = 'Пользователь не найден.';
                } else {

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET role = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([$newRole, $userId]);

                    $success = 'Роль пользователя успешно изменена.';
                }
            }
        }

        // Удаление пользователя
        elseif ($action === 'delete' && $userId > 0) {

            if ($userId === (int)$_SESSION['user_id']) {
                $error = 'Нельзя удалить собственный аккаунт.';
            } else {

                try {
                    $pdo->beginTransaction();

                    // Проверяем существование пользователя
                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM users
                        WHERE id = ?
                        FOR UPDATE
                    ");

                    $stmt->execute([$userId]);

                    if (!$stmt->fetch()) {
                        throw new Exception('Пользователь не найден.');
                    }

                    // Проверяем наличие заказов
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM orders
                        WHERE user_id = ?
                    ");

                    $stmt->execute([$userId]);

                    $orderCount = (int)$stmt->fetchColumn();

                    if ($orderCount > 0) {
                        throw new Exception(
                            'Нельзя удалить пользователя: у него есть заказы.'
                        );
                    }

                    // Удаляем корзину пользователя
                    $stmt = $pdo->prepare("
                        DELETE FROM cart_items
                        WHERE user_id = ?
                    ");

                    $stmt->execute([$userId]);

                    // Удаляем пользователя
                    $stmt = $pdo->prepare("
                        DELETE FROM users
                        WHERE id = ?
                    ");

                    $stmt->execute([$userId]);

                    $pdo->commit();

                    $success = 'Пользователь успешно удалён.';

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $error = $e->getMessage();
                }
            }
        }
    }
}

// Поиск пользователей
$search = trim($_GET['q'] ?? '');

$sql = "
    SELECT
        u.id,
        u.last_name,
        u.first_name,
        u.middle_name,
        u.address,
        u.phone,
        u.email,
        u.role,
        u.created_at,
        (
            SELECT COUNT(*)
            FROM orders o
            WHERE o.user_id = u.id
        ) AS orders_count
    FROM users u
";

$params = [];

if ($search !== '') {

    $sql .= "
        WHERE
            CAST(u.id AS CHAR) LIKE ?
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

$sql .= " ORDER BY u.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Управление пользователями';

require __DIR__ . '/../../lib/header.php';
?>


<style>
.admin-users {
    width: 100%;
    max-width: 1250px;
    margin: 30px auto;
    padding: 0 20px;
    box-sizing: border-box;
}

.admin-users h1 {
    margin-bottom: 10px;
}

.admin-subtitle {
    color: #777;
    margin-bottom: 25px;
}

/* Поиск */
.users-search {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.users-search input {
    flex: 1;
    min-width: 200px;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    box-sizing: border-box;
}

/* Кнопки */
.admin-btn {
    display: inline-block;
    padding: 9px 12px;
    border: none;
    border-radius: 6px;
    background: #333;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
    box-sizing: border-box;
}

.admin-btn:hover {
    opacity: .85;
}

.btn-save {
    background: #26734d;
}

.btn-delete {
    background: #c0392b;
}

/* Таблица */
.users-table-wrap {
    width: 100%;
    max-width: 100%;
    overflow: hidden;
    box-sizing: border-box;
}

.users-table {
    width: 100%;
    max-width: 100%;
    min-width: 0;
    table-layout: fixed;
    border-collapse: collapse;
    background: white;
}

.users-table th,
.users-table td {
    padding: 10px 5px;
    border-bottom: 1px solid #eee;
    text-align: left;
    vertical-align: middle;
    font-size: 12px;
    overflow-wrap: anywhere;
    box-sizing: border-box;
}

.users-table th {
    background: #f5f5f5;
}

/* Ширина столбцов */
.users-table th:nth-child(1) { width: 4%; }
.users-table th:nth-child(2) { width: 11%; }
.users-table th:nth-child(3) { width: 9%; }
.users-table th:nth-child(4) { width: 10%; }
.users-table th:nth-child(5) { width: 11%; }
.users-table th:nth-child(6) { width: 5%; }
.users-table th:nth-child(7) { width: 8%; }
.users-table th:nth-child(8) { width: 12%; }
.users-table th:nth-child(9) { width: 30%; }

.users-table select {
    width: 100%;
    max-width: 100%;
    padding: 7px 5px;
    border: 1px solid #ddd;
    border-radius: 6px;
    box-sizing: border-box;
}

.role-admin {
    color: #26734d;
    font-weight: bold;
}

.role-user {
    color: #2874a6;
    font-weight: bold;
}

/* Действия — ПК */
.user-actions {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 7px;
    width: 100%;
}

.user-actions form {
    display: flex;
    flex-direction: column;
    gap: 7px;
    width: 100%;
    margin: 0;
}

.user-actions .admin-btn {
    width: 100%;
    text-align: center;
    white-space: normal;
}

/* Сообщения */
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

.no-users {
    padding: 30px;
    text-align: center;
    background: #f7f7f7;
    border-radius: 10px;
}

/* Планшеты */
@media (max-width: 900px) {
    .admin-users {
        padding: 0 12px;
    }

    .users-table th,
    .users-table td {
        padding: 7px 4px;
        font-size: 11px;
    }
}

/* Телефоны */
@media (max-width: 650px) {
    .admin-users {
        margin: 20px auto;
        padding: 0 10px;
    }

    .users-search {
        flex-direction: column;
    }

    .users-search input,
    .users-search .admin-btn {
        width: 100%;
        min-width: 0;
    }

    .users-table {
        display: block;
        width: 100%;
    }

    .users-table thead {
        display: none;
    }

    .users-table tbody {
        display: block;
        width: 100%;
    }

    .users-table tbody tr {
        display: block;
        width: 100%;
        margin-bottom: 15px;
        padding: 10px;
        border: 1px solid #e5e5e5;
        border-radius: 10px;
        background: white;
        box-sizing: border-box;
    }

    .users-table tbody td {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        width: 100%;
        padding: 9px 0;
        border: none;
        border-bottom: 1px solid #eee;
        text-align: right;
        font-size: 13px;
    }

    .users-table tbody td::before {
        flex: 0 0 35%;
        text-align: left;
        font-weight: 600;
        color: #777;
    }

    .users-table tbody td:nth-child(1)::before { content: "ID"; }
    .users-table tbody td:nth-child(2)::before { content: "ФИО"; }
    .users-table tbody td:nth-child(3)::before { content: "Телефон"; }
    .users-table tbody td:nth-child(4)::before { content: "Email"; }
    .users-table tbody td:nth-child(5)::before { content: "Адрес"; }
    .users-table tbody td:nth-child(6)::before { content: "Заказы"; }
    .users-table tbody td:nth-child(7)::before { content: "Роль"; }
    .users-table tbody td:nth-child(8)::before { content: "Регистрация"; }
    .users-table tbody td:nth-child(9)::before { content: "Действия"; }

    .users-table tbody td:last-child {
        border-bottom: none;
        align-items: flex-start;
    }

    .user-actions {
        width: 65%;
    }

    .user-actions form {
        width: 100%;
    }

    .user-actions .admin-btn {
        width: 100%;
    }
}
</style>


<div class="admin-users">

    <h1>Управление пользователями</h1>

    <p class="admin-subtitle">
        Просмотр зарегистрированных пользователей и управление их правами.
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

    <form method="GET" class="users-search">

        <input
            type="text"
            name="q"
            placeholder="Поиск по ФИО, телефону, email или ID"
            value="<?= h($search) ?>"
        >

        <button type="submit" class="admin-btn">
            Найти
        </button>

        <a href="users.php" class="admin-btn">
            Сбросить
        </a>

    </form>

    <p>
        Всего пользователей:
        <strong><?= count($users) ?></strong>
    </p>

    <?php if (empty($users)): ?>

        <div class="no-users">
            Пользователи не найдены.
        </div>

    <?php else: ?>

        <div class="users-table-wrap">

            <table class="users-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ФИО</th>
                        <th>Телефон</th>
                        <th>Email</th>
                        <th>Адрес</th>
                        <th>Заказы</th>
                        <th>Роль</th>
                        <th>Дата регистрации</th>
                        <th>Действия</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($users as $user): ?>

                    <tr>

                        <td><?= (int)$user['id'] ?></td>

                        <td>
                            <?= h($user['last_name']) ?>
                            <?= h($user['first_name']) ?>
                            <?= h($user['middle_name']) ?>
                        </td>

                        <td><?= h($user['phone']) ?></td>

                        <td><?= h($user['email']) ?></td>

                        <td><?= h($user['address']) ?></td>

                        <td><?= (int)$user['orders_count'] ?></td>

                        <td>
                            <span class="role-<?= h($user['role']) ?>">
                                <?= $user['role'] === 'admin'
                                    ? 'Администратор'
                                    : 'Пользователь' ?>
                            </span>
                        </td>

                        <td><?= h($user['created_at']) ?></td>

                        <td>

                            <div class="user-actions">

                                <?php if ((int)$user['id'] !== (int)$_SESSION['user_id']): ?>

                                    <form method="POST">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= h($csrfToken) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="change_role">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user['id'] ?>">

                                        <select name="role">

                                            <option value="user"
                                                <?= $user['role'] === 'user' ? 'selected' : '' ?>>
                                                Пользователь
                                            </option>

                                            <option value="admin"
                                                <?= $user['role'] === 'admin' ? 'selected' : '' ?>>
                                                Администратор
                                            </option>

                                        </select>

                                        <button type="submit"
                                                class="admin-btn btn-save">
                                            Сохранить
                                        </button>

                                    </form>

                                    <form method="POST"
                                          onsubmit="return confirm('Удалить пользователя <?= h($user['first_name']) ?>?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= h($csrfToken) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="delete">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user['id'] ?>">

                                        <button type="submit"
                                                class="admin-btn btn-delete">
                                            Удалить
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span>Текущий аккаунт</span>

                                <?php endif; ?>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

    <p style="margin-top: 25px;">
        <a href="index.php" class="admin-btn">
            ← Вернуться в админку
        </a>
    </p>

</div>

<?php require __DIR__ . '/../../lib/footer.php'; ?>
