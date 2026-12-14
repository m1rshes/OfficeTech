<?php
$pageTitle = 'Главная';

require __DIR__ . '/../lib/header.php';
?>

<section class="home-hero">
    <div class="home-hero-content">
        <span class="home-label">Добро пожаловать в OfficeTech</span>

        <h1>Всё для комфортной и эффективной работы</h1>

        <p>
            Широкий выбор офисной техники и оборудования.
            Найдите всё необходимое для вашего рабочего пространства
            в одном месте.
        </p>

        <a href="catalog.php" class="home-button">
            Перейти в каталог
        </a>
    </div>
</section>

<section class="home-categories">
    <h2>Наш каталог</h2>

    <p class="home-subtitle">
        Выбирайте необходимую технику для работы и офиса
    </p>

    <div class="home-category-grid">
        <a href="catalog.php" class="home-category-card">
            <span class="category-icon">🖨️</span>
            <h3>Принтеры</h3>
            <p>Печать документов и материалов</p>
        </a>

        <a href="catalog.php" class="home-category-card">
            <span class="category-icon">💻</span>
            <h3>Компьютеры</h3>
            <p>Техника для работы и бизнеса</p>
        </a>

        <a href="catalog.php" class="home-category-card">
            <span class="category-icon">🖥️</span>
            <h3>Мониторы</h3>
            <p>Качественное изображение</p>
        </a>

        <a href="catalog.php" class="home-category-card">
            <span class="category-icon">⌨️</span>
            <h3>Аксессуары</h3>
            <p>Всё для удобной работы</p>
        </a>
    </div>
</section>

<section class="home-advantages">
    <h2>Почему выбирают OfficeTech?</h2>

    <div class="home-advantages-grid">
        <div class="home-advantage">
            <h3>Большой ассортимент</h3>
            <p>Техника для различных задач и потребностей.</p>
        </div>

        <div class="home-advantage">
            <h3>Удобный каталог</h3>
            <p>Простой поиск и выбор необходимых товаров.</p>
        </div>

        <div class="home-advantage">
            <h3>Удобное оформление</h3>
            <p>Добавляйте товары в корзину и оформляйте заказ.</p>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../lib/footer.php'; ?>
