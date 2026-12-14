<?php
$pageTitle = 'Каталог';

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/header.php';

// Категории для фильтра
$categories = $pdo->query(
    "SELECT id, name FROM categories ORDER BY name"
)->fetchAll();

// Параметры фильтра
$categoryId = (isset($_GET['category']) && ctype_digit($_GET['category']))
    ? (int)$_GET['category'] : 0;

$search = trim($_GET['q'] ?? '');

// Получаем товары
$sql = "SELECT p.id, p.name, p.article, p.price, p.stock, p.image,
               c.name AS category, b.name AS brand
        FROM products p
        JOIN categories c ON c.id = p.category_id
        JOIN brands b ON b.id = p.brand_id
        WHERE 1 = 1";

$params = [];

if ($categoryId > 0) {
    $sql .= " AND p.category_id = ?";
    $params[] = $categoryId;
}

if ($search !== '') {
    $sql .= " AND (p.name LIKE ? OR p.article LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY p.name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Определяем адрес изображения:
// если в базе URL — используем его;
// если имя файла — проверяем локальную папку images.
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

<h1 id="page-title">Каталог товаров</h1>

<form method="get" class="filter-form">
    <select name="category">
        <option value="0">Все категории</option>

        <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>"
                <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                <?= h($cat['name']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <input
        type="text"
        name="q"
        value="<?= h($search) ?>"
        placeholder="Название или артикул"
    >

    <button type="submit">Найти</button>
</form>

<?php if (!$products): ?>

    <p>Товары не найдены.</p>

<?php else: ?>

    <div class="product-grid">

        <?php foreach ($products as $p): ?>

            <?php $imageUrl = getProductImage($p['image']); ?>

            <article class="product-card">

                <?php if ($imageUrl): ?>

                    <img
                        src="<?= h($imageUrl) ?>"
                        alt="<?= h($p['name']) ?>"
                        loading="lazy"
                    >

                <?php else: ?>

                    <div class="no-img">Нет фото</div>

                <?php endif; ?>

                <h2 class="product-title">
                    <a href="product.php?id=<?= (int)$p['id'] ?>">
                        <?= h($p['name']) ?>
                    </a>
                </h2>

                <p class="meta">
                    Артикул: <?= h($p['article']) ?> ·
                    Бренд: <?= h($p['brand']) ?>
                </p>

                <p class="meta">
                    Категория: <?= h($p['category']) ?>
                </p>

                <p class="price">
                    <?= number_format((float)$p['price'], 0, ',', ' ') ?> ₽
                </p>

                <p class="stock">
                    <?= $p['stock'] > 0
                        ? 'В наличии: ' . (int)$p['stock']
                        : 'Нет в наличии' ?>
                </p>

            </article>

        <?php endforeach; ?>

    </div>

<?php endif; ?>

<?php require __DIR__ . '/../lib/footer.php'; ?>
