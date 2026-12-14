<?php
session_start();

require __DIR__ . '/../lib/db.php';

$id = (isset($_GET['id']) && ctype_digit($_GET['id']))
    ? (int)$_GET['id'] : 0;

// Загружаем товар
$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category, b.name AS brand
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN brands b ON b.id = p.brand_id
     WHERE p.id = ?"
);

$stmt->execute([$id]);
$product = $stmt->fetch();

$error = '';

// Добавление товара в корзину
if ($product && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    $qty = (isset($_POST['quantity']) &&
            ctype_digit((string)$_POST['quantity']))
        ? (int)$_POST['quantity'] : 0;

    $stock = (int)$product['stock'];

    if ($stock <= 0) {
        $error = 'Товара нет в наличии';

    } elseif ($qty < 1) {
        $error = 'Укажите количество не меньше 1';

    } elseif ($qty > $stock) {
        $error = 'Доступно только ' . $stock . ' шт.';

    } else {

        $add = $pdo->prepare(
            "INSERT INTO cart_items (user_id, product_id, quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE
             quantity = LEAST(quantity + ?, ?)"
        );

        $add->execute([
            $_SESSION['user_id'],
            $product['id'],
            $qty,
            $qty,
            $stock
        ]);

        header(
            'Location: product.php?id=' .
            $product['id'] . '&added=1'
        );
        exit;
    }
}

$pageTitle = $product ? $product['name'] : 'Товар не найден';

require __DIR__ . '/../lib/header.php';

// Определяем адрес изображения
function getProductImage($image)
{
    $image = trim((string)$image);

    if ($image === '') {
        return null;
    }

    if (filter_var($image, FILTER_VALIDATE_URL)) {
        $scheme = strtolower(parse_url($image, PHP_URL_SCHEME) ?? '');

        if (in_array($scheme, ['http', 'https'], true)) {
            return $image;
        }

        return null;
    }

    $filename = basename($image);
    $path = __DIR__ . '/images/' . $filename;

    if (is_file($path)) {
        return 'images/' . $filename;
    }

    return null;
}
?>

<?php if (!$product): ?>

    <h1 id="page-title">Товар не найден</h1>
    <p><a href="catalog.php">Вернуться в каталог</a></p>

<?php else: ?>

    <?php $imageUrl = getProductImage($product['image']); ?>

    <h1 id="page-title"><?= h($product['name']) ?></h1>

    <div class="product-detail">

        <div>

            <?php if ($imageUrl): ?>

                <img
                    class="detail-img"
                    src="<?= h($imageUrl) ?>"
                    alt="<?= h($product['name']) ?>"
                >

            <?php else: ?>

                <div class="detail-img detail-noimg">
                    Нет фото
                </div>

            <?php endif; ?>

        </div>

        <div class="product-info">

            <p class="meta">
                Артикул: <?= h($product['article']) ?>
            </p>

            <p class="meta">
                Категория: <?= h($product['category']) ?>
            </p>

            <p class="meta">
                Бренд: <?= h($product['brand']) ?>
            </p>

            <p class="price">
                <?= number_format((float)$product['price'], 0, ',', ' ') ?> ₽
            </p>

            <p class="stock">
                <?= $product['stock'] > 0
                    ? 'В наличии: ' . (int)$product['stock'] . ' шт.'
                    : 'Нет в наличии' ?>
            </p>

            <?php if ($product['description']): ?>
                <p class="description">
                    <?= nl2br(h($product['description'])) ?>
                </p>
            <?php endif; ?>

            <?php if (isset($_GET['added']) && !$error): ?>
                <p class="success">Товар добавлен в корзину.</p>
            <?php endif; ?>

            <?php if ($error): ?>
                <p class="error"><?= h($error) ?></p>
            <?php endif; ?>

            <?php if (!isset($_SESSION['user_id'])): ?>

                <p>
                    <a href="login.php">Войдите</a>,
                    чтобы добавить товар в корзину.
                </p>

            <?php elseif ($product['stock'] > 0): ?>

                <form method="post" class="add-form">

                    <label>
                        Количество

                        <input
                            type="number"
                            name="quantity"
                            value="1"
                            min="1"
                            max="<?= (int)$product['stock'] ?>"
                        >
                    </label>

                    <button type="submit">В корзину</button>

                </form>

            <?php endif; ?>

            <p><a href="catalog.php">← Назад в каталог</a></p>

        </div>

    </div>

<?php endif; ?>

<?php require __DIR__ . '/../lib/footer.php'; ?>
