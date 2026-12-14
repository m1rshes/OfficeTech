<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/../../lib/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

// Защита форм от CSRF
if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

// Сообщения после перенаправления
if (!empty($_SESSION['admin_message'])) {
    $message = $_SESSION['admin_message'];
    unset($_SESSION['admin_message']);
}

// Обработка форм
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['admin_csrf'], $_POST['csrf_token'])
    ) {
        $error = 'Ошибка проверки безопасности. Обновите страницу.';
    } else {

        $action = $_POST['action'] ?? '';

        // Добавление или редактирование товара
        if ($action === 'save') {

            $id = (int)($_POST['id'] ?? 0);
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $brandId = (int)($_POST['brand_id'] ?? 0);
            $article = trim($_POST['article'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $price = str_replace(',', '.', trim($_POST['price'] ?? ''));
            $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
            $image = trim($_POST['image'] ?? '');

            if (
                $categoryId <= 0 ||
                $brandId <= 0 ||
                $article === '' ||
                $name === '' ||
                !is_numeric($price) ||
                (float)$price < 0 ||
                $stock === false ||
                $stock === null ||
                $stock < 0
            ) {
                $error = 'Проверьте заполнение обязательных полей.';
            } elseif (
                $image !== '' &&
                filter_var($image, FILTER_VALIDATE_URL) &&
                !in_array(
                    strtolower(parse_url($image, PHP_URL_SCHEME) ?? ''),
                    ['http', 'https'],
                    true
                )
            ) {
                $error = 'Разрешены только ссылки HTTP и HTTPS.';
            } elseif (
                $image !== '' &&
                !filter_var($image, FILTER_VALIDATE_URL) &&
                basename($image) !== $image
            ) {
                $error = 'Для локального изображения укажите только имя файла.';
            } else {

                // Проверяем существование категории и бренда
                $check = $pdo->prepare("
                    SELECT COUNT(*) FROM categories WHERE id = ?
                ");
                $check->execute([$categoryId]);
                $categoryExists = (int)$check->fetchColumn() > 0;

                $check = $pdo->prepare("
                    SELECT COUNT(*) FROM brands WHERE id = ?
                ");
                $check->execute([$brandId]);
                $brandExists = (int)$check->fetchColumn() > 0;

                if (!$categoryExists || !$brandExists) {
                    $error = 'Выбранная категория или бренд не существуют.';
                } else {
                    try {
                        if ($id > 0) {
                            $stmt = $pdo->prepare("
                                UPDATE products
                                SET category_id = ?,
                                    brand_id = ?,
                                    article = ?,
                                    name = ?,
                                    description = ?,
                                    price = ?,
                                    stock = ?,
                                    image = ?
                                WHERE id = ?
                            ");

                            $stmt->execute([
                                $categoryId,
                                $brandId,
                                $article,
                                $name,
                                $description,
                                $price,
                                $stock,
                                $image,
                                $id
                            ]);

                            $_SESSION['admin_message'] = 'Товар успешно обновлён.';
                        } else {
                            $stmt = $pdo->prepare("
                                INSERT INTO products
                                (category_id, brand_id, article, name,
                                 description, price, stock, image)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                            ");

                            $stmt->execute([
                                $categoryId,
                                $brandId,
                                $article,
                                $name,
                                $description,
                                $price,
                                $stock,
                                $image
                            ]);

                            $_SESSION['admin_message'] = 'Товар успешно добавлен.';
                        }

                        header('Location: products.php');
                        exit;

                    } catch (PDOException $e) {
                        $error = 'Не удалось сохранить товар. Проверьте артикул и данные.';
                    }
                }
            }
        }

        // Удаление товара
        if ($action === 'delete') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                $error = 'Некорректный ID товара.';
            } else {
                try {
                    $check = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM order_items
                        WHERE product_id = ?
                    ");
                    $check->execute([$id]);

                    if ((int)$check->fetchColumn() > 0) {
                        $error = 'Нельзя удалить товар, который уже присутствует в заказах.';
                    } else {
                        $pdo->beginTransaction();

                        $stmt = $pdo->prepare("
                            DELETE FROM cart_items WHERE product_id = ?
                        ");
                        $stmt->execute([$id]);

                        $stmt = $pdo->prepare("
                            DELETE FROM product_compatibility
                            WHERE printer_id = ? OR cartridge_id = ?
                        ");
                        $stmt->execute([$id, $id]);

                        $stmt = $pdo->prepare("
                            DELETE FROM products WHERE id = ?
                        ");
                        $stmt->execute([$id]);

                        $pdo->commit();

                        $_SESSION['admin_message'] = 'Товар удалён.';
                        header('Location: products.php');
                        exit;
                    }

                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $error = 'Не удалось удалить товар.';
                }
            }
        }
    }
}

// Получаем категории и бренды
$categories = $pdo->query("
    SELECT id, name FROM categories ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$brands = $pdo->query("
    SELECT id, name FROM brands ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

// Данные редактируемого товара
$editProduct = null;

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $stmt = $pdo->prepare("
        SELECT * FROM products WHERE id = ?
    ");
    $stmt->execute([(int)$_GET['edit']]);
    $editProduct = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$editProduct) {
        $error = 'Товар не найден.';
    }
}

// Все товары
$products = $pdo->query("
    SELECT
        p.id,
        p.article,
        p.name,
        p.price,
        p.stock,
        p.image,
        c.name AS category,
        b.name AS brand
    FROM products p
    JOIN categories c ON c.id = p.category_id
    JOIN brands b ON b.id = p.brand_id
    ORDER BY p.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Управление товарами';
require __DIR__ . '/../../lib/header.php';
?>

<style>

/* Контейнер страницы */
.admin-container {
    width: 100%;
    max-width: 1250px;
    margin: 30px auto;
    padding: 0 20px;
    box-sizing: border-box;
}

/* Форма товара */
.admin-form {
    width: 100%;
    max-width: 700px;
    background: #f5f5f5;
    padding: 22px;
    border-radius: 12px;
    margin: 25px 0;
    box-sizing: border-box;
}

.admin-form label {
    display: block;
    margin: 12px 0 5px;
    font-weight: 600;
}

.admin-form input,
.admin-form textarea,
.admin-form select {
    display: block;
    width: 100%;
    max-width: 100%;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 6px;
    box-sizing: border-box;
}

.admin-form textarea {
    min-height: 80px;
    resize: vertical;
}

.admin-submit {
    margin-top: 18px;
}

/* Таблица товаров — компьютер */
.admin-table {
    width: 100%;
    min-width: 0;
    max-width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
}

.admin-table {
    width: 100%;
    min-width: 0;
    table-layout: fixed;
    border-collapse: collapse;
}

.admin-table th,
.admin-table td {
    padding: 10px 6px;
    border-bottom: 1px solid #ddd;
    text-align: left;
    vertical-align: middle;
    font-size: 13px;
    overflow-wrap: anywhere;
    box-sizing: border-box;
}

.admin-table th {
    background: #f0f0f0;
}

.admin-table th:nth-child(1) { width: 4%; }
.admin-table th:nth-child(2) { width: 8%; }
.admin-table th:nth-child(3) { width: 16%; }
.admin-table th:nth-child(4) { width: 10%; }
.admin-table th:nth-child(5) { width: 12%; }
.admin-table th:nth-child(6) { width: 8%; }
.admin-table th:nth-child(7) { width: 10%; }
.admin-table th:nth-child(8) { width: 7%; }
.admin-table th:nth-child(9) { width: 25%; }

.admin-product-image {
    width: 100%;
    max-width: 65px;
    height: 50px;
    object-fit: contain;
    border-radius: 6px;
}

.admin-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.admin-actions form {
    margin: 0;
}

.admin-actions a,
.admin-actions button,
.admin-edit,
.admin-delete {
    display: inline-block;
    padding: 7px 9px;
    border: 0;
    border-radius: 6px;
    cursor: pointer;
    text-decoration: none;
    font-size: 12px;
}

.admin-edit {
    background: #e4edf9;
    color: #174b83;
}

.admin-delete {
    background: #ffe4e4;
    color: #a00000;
}

.admin-message,
.admin-error {
    padding: 12px;
    border-radius: 7px;
    margin: 15px 0;
}

.admin-message {
    background: #e4f6e8;
}

.admin-error {
    background: #ffe5e5;
}

/* Планшеты */
@media (max-width: 900px) {
    .admin-container {
        padding: 0 12px;
    }

    .admin-table th,
    .admin-table td {
        padding: 7px 4px;
        font-size: 11px;
    }

    .admin-product-image {
        max-width: 45px;
        height: 40px;
    }
}

/* Телефоны — таблица превращается в карточки */
@media (max-width: 650px) {
    .admin-container {
        width: 100%;
        margin: 20px auto;
        padding: 0 10px;
    }

    .admin-form {
        padding: 15px;
        margin: 18px 0;
    }

    .admin-table-wrap {
    overflow: hidden;
    }

    .admin-table {
        display: block;
        width: 100%;
        min-width: 0;
    }

    .admin-table thead {
        display: none;
    }

    .admin-table tbody {
        display: block;
        width: 100%;
    }

    .admin-table tbody tr {
        display: block;
        width: 100%;
        margin-bottom: 15px;
        padding: 10px;
        border: 1px solid #e5e5e5;
        border-radius: 10px;
        background: #fff;
        box-sizing: border-box;
    }

    .admin-table tbody td {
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
        box-sizing: border-box;
    }

    .admin-table tbody td::before {
        flex: 0 0 35%;
        text-align: left;
        font-weight: 600;
        color: #777;
    }

    .admin-table tbody td:nth-child(1)::before { content: "ID"; }
    .admin-table tbody td:nth-child(2)::before { content: "Фото"; }
    .admin-table tbody td:nth-child(3)::before { content: "Название"; }
    .admin-table tbody td:nth-child(4)::before { content: "Артикул"; }
    .admin-table tbody td:nth-child(5)::before { content: "Категория"; }
    .admin-table tbody td:nth-child(6)::before { content: "Бренд"; }
    .admin-table tbody td:nth-child(7)::before { content: "Цена"; }
    .admin-table tbody td:nth-child(8)::before { content: "Остаток"; }
    .admin-table tbody td:nth-child(9)::before { content: "Действия"; }

    .admin-table tbody td:last-child {
        border-bottom: none;
        align-items: flex-start;
    }

    .admin-actions {
        justify-content: flex-end;
    }

    .admin-product-image {
        width: 65px;
        height: 50px;
    }
}
</style>

<div class="container admin-container">

    <h1>Управление товарами</h1>

    <p>
        <a href="index.php">← Вернуться в панель администратора</a>
    </p>

    <?php if ($message): ?>
        <div class="admin-message"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="admin-error"><?= h($error) ?></div>
    <?php endif; ?>

    <h2><?= $editProduct ? 'Редактирование товара' : 'Добавить товар' ?></h2>

    <form method="post" class="admin-form">

        <input type="hidden" name="csrf_token"
               value="<?= h($_SESSION['admin_csrf']) ?>">

        <input type="hidden" name="action" value="save">

        <input type="hidden" name="id"
               value="<?= (int)($editProduct['id'] ?? 0) ?>">

        <label>Название товара *</label>
        <input type="text" name="name" required
               value="<?= h($editProduct['name'] ?? '') ?>">

        <label>Артикул *</label>
        <input type="text" name="article" required
               value="<?= h($editProduct['article'] ?? '') ?>">

        <label>Категория *</label>
        <select name="category_id" required>
            <option value="">Выберите категорию</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int)$category['id'] ?>"
                    <?= (int)($editProduct['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>>
                    <?= h($category['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Бренд *</label>
        <select name="brand_id" required>
            <option value="">Выберите бренд</option>
            <?php foreach ($brands as $brand): ?>
                <option value="<?= (int)$brand['id'] ?>"
                    <?= (int)($editProduct['brand_id'] ?? 0) === (int)$brand['id'] ? 'selected' : '' ?>>
                    <?= h($brand['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Описание</label>
        <textarea name="description"><?= h($editProduct['description'] ?? '') ?></textarea>

        <label>Цена (₽) *</label>
        <input type="number" name="price" min="0" step="0.01" required
               value="<?= h($editProduct['price'] ?? '') ?>">

        <label>Количество на складе *</label>
        <input type="number" name="stock" min="0" step="1" required
               value="<?= h($editProduct['stock'] ?? '') ?>">

        <label>Изображение (URL или имя файла)</label>
        <input type="text" name="image"
               value="<?= h($editProduct['image'] ?? '') ?>"
               placeholder="https://... или printer.jpg">

        <button type="submit" class="btn admin-submit">
            <?= $editProduct ? 'Сохранить изменения' : 'Добавить товар' ?>
        </button>

        <?php if ($editProduct): ?>
            <a href="products.php" class="btn">Отмена</a>
        <?php endif; ?>

    </form>

    <h2>Список товаров (<?= count($products) ?>)</h2>

    <?php if (!$products): ?>

        <p>Товаров пока нет.</p>

    <?php else: ?>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Фото</th>
                        <th>Название</th>
                        <th>Артикул</th>
                        <th>Категория</th>
                        <th>Бренд</th>
                        <th>Цена</th>
                        <th>Остаток</th>
                        <th>Действия</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?= (int)$product['id'] ?></td>

                            <td>
                                <?php
                                $img = trim((string)$product['image']);
                                $imageUrl = '';

                                if (filter_var($img, FILTER_VALIDATE_URL)) {
                                    $scheme = strtolower(parse_url($img, PHP_URL_SCHEME) ?? '');
                                    if (in_array($scheme, ['http', 'https'], true)) {
                                        $imageUrl = $img;
                                    }
                                } elseif ($img !== '' && basename($img) === $img) {
                                    $localPath = __DIR__ . '/../images/' . $img;
                                    if (is_file($localPath)) {
                                        $imageUrl = '../images/' . $img;
                                    }
                                }
                                ?>

                                <?php if ($imageUrl): ?>
                                    <img class="admin-product-image"
                                         src="<?= h($imageUrl) ?>"
                                         alt="<?= h($product['name']) ?>">
                                <?php else: ?>
                                    Нет фото
                                <?php endif; ?>
                            </td>

                            <td><?= h($product['name']) ?></td>
                            <td><?= h($product['article']) ?></td>
                            <td><?= h($product['category']) ?></td>
                            <td><?= h($product['brand']) ?></td>
                            <td><?= number_format((float)$product['price'], 0, ',', ' ') ?> ₽</td>
                            <td><?= (int)$product['stock'] ?></td>

                            <td>
                                <div class="admin-actions">

                                    <a class="admin-edit"
                                       href="products.php?edit=<?= (int)$product['id'] ?>">
                                        Изменить
                                    </a>

                                    <form method="post"
                                          onsubmit="return confirm('Удалить этот товар?');">

                                        <input type="hidden" name="csrf_token"
                                               value="<?= h($_SESSION['admin_csrf']) ?>">

                                        <input type="hidden" name="action" value="delete">

                                        <input type="hidden" name="id"
                                               value="<?= (int)$product['id'] ?>">

                                        <button type="submit" class="admin-delete">
                                            Удалить
                                        </button>

                                    </form>

                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../../lib/footer.php'; ?>
