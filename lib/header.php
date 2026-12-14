<?php
// Общая шапка сайта: начало HTML, меню, зависит от сессии
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$pageTitle  = $pageTitle ?? 'Интернет-магазин оргтехники';
$isLoggedIn = isset($_SESSION['user_id']);
$userName   = $_SESSION['user_name'] ?? '';
$isAdmin    = ($_SESSION['role'] ?? '') === 'admin';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?> | ОфисТехника</title>

    <!-- Внешняя таблица стилей -->
    <link rel="stylesheet" href="/public/css/style.css">
</head>
<body>

<header class="site-header">
    <div class="header-inner">
        <a class="logo" href="/public/index.php">ОфисТехника</a>

        <button class="menu-toggle" type="button" aria-label="Меню"
                onclick="document.getElementById('main-nav').classList.toggle('open')">
            ☰
        </button>

        <nav id="main-nav" class="main-nav">
            <ul>
                <li><a href="/public/catalog.php">Каталог</a></li>
                <li><a href="/public/cart.php">Корзина</a></li>
                <?php if ($isAdmin): ?>
                    <li><a href="/public/admin/index.php">Админ-панель</a></li>
                <?php endif; ?>
            </ul>

            <ul class="account">
    <?php if ($isLoggedIn): ?>
        <li class="user-name">Здравствуйте, <?= h($userName) ?></li>
        <li><a href="/public/account.php">Личный кабинет</a></li>
        <li><a href="/public/login.php?logout=1">Выход</a></li>
    <?php else: ?>
        <li><a href="/public/login.php">Вход</a></li>
        <li><a href="/public/register.php">Регистрация</a></li>
    <?php endif; ?>
</ul>
        </nav>
    </div>
</header>

<main class="container">