<?php
session_start();
require __DIR__ . '/../lib/db.php';

// Экранирование вывода, защита от XSS
function h($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

const CAPTCHA_AFTER = 3; // после скольких ошибок показывать капчу

// Задержка в секундах по числу неудачных попыток: 3-я = 5 с, 4-я = 10 с, 5-я и далее = 15 с
function delay_for(int $fails): int {
    if ($fails < 3) return 0;
    if ($fails === 3) return 5;
    if ($fails === 4) return 10;
    return 15;
}

function new_captcha(): array {
    return [random_int(1, 9), random_int(1, 9)];
}

// Выход из системы
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$errors  = [];
$email   = '';
$loggedIn = isset($_SESSION['user_id']);
$welcome  = '';

$showCaptcha = ($_SESSION['login_fails'] ?? 0) >= CAPTCHA_AFTER;
$needCaptcha = $showCaptcha; // запоминаем состояние до текущей попытки

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$loggedIn) {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $now      = time();

    // Ищем пользователя по email
    $user = null;
    if ($email !== '') {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
    }

    $blocked = false;

    // 1. Задержка после серии неудачных попыток (проверка по базе)
    if ($user && (int)$user['failed_attempts'] >= CAPTCHA_AFTER) {
        $wait      = delay_for((int)$user['failed_attempts']);
        $last      = strtotime($user['last_failed_at']);
        $remaining = ($last + $wait) - $now;
        if ($remaining > 0) {
            $blocked  = true;
            $errors[] = "Слишком много попыток. Подождите {$remaining} сек. и попробуйте снова.";
        }
    }

    // 2. Капча, если было много ошибок в этой сессии
    if (!$blocked && $needCaptcha) {
        [$a, $b] = $_SESSION['captcha'] ?? new_captcha();
        $answer  = (int)($_POST['captcha'] ?? -1);
        if ($answer !== $a + $b) {
            $errors[] = 'Неверный ответ на проверку';
            $_SESSION['captcha'] = new_captcha();
            $blocked = true; // пароль не проверяем, пока капча не решена
        }
    }

    // 3. Проверка пароля
    if (!$blocked) {
        if ($user && password_verify($password, $user['password_hash'])) {
            // Успешный вход: сбрасываем счётчики и запоминаем пользователя в сессии
            $pdo->prepare("UPDATE users SET failed_attempts = 0, last_failed_at = NULL WHERE id = ?")
                ->execute([$user['id']]);

            session_regenerate_id(true);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['first_name'];
            $_SESSION['role']      = $user['role'];
            unset($_SESSION['login_fails'], $_SESSION['captcha']);

            header('Location: index.php');
            exit;
        } else {
            $errors[] = 'Неверный email или пароль';

            // Счётчик ошибок в сессии (для капчи)
            $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;

            // Счётчик ошибок в базе (для задержки), только для существующего пользователя
            if ($user) {
                $pdo->prepare(
                    "UPDATE users SET failed_attempts = failed_attempts + 1, last_failed_at = ? WHERE id = ?"
                )->execute([date('Y-m-d H:i:s', $now), $user['id']]);
            }

            if ($_SESSION['login_fails'] >= CAPTCHA_AFTER) {
                $_SESSION['captcha'] = new_captcha();
            }
        }
    }

    // Пересчитываем, нужно ли показывать капчу в форме
    $showCaptcha = ($_SESSION['login_fails'] ?? 0) >= CAPTCHA_AFTER;
    if ($showCaptcha && !isset($_SESSION['captcha'])) {
        $_SESSION['captcha'] = new_captcha();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход в аккаунт</title>

    <!-- 1. Внешняя таблица стилей -->
    <link rel="stylesheet" href="css/style.css">

    <!-- 2. Внутренняя таблица стилей (только для этой страницы) -->
    <style>
        .container {
            max-width: 520px;
        }
        #loginForm p {
            margin: 0 0 14px;
        }
        .captcha-box {
            background: #f0f4fb;
            border-radius: 6px;
            padding: 10px 12px;
        }
    </style>
</head>
<body>
<div class="container">

<!-- 3. Встроенный стиль (атрибут style внутри тега) -->
<h1 id="page-title" style="margin-top: 0;">Вход в аккаунт</h1>

<?php if ($loggedIn): ?>
    <p class="success"><?= h($welcome ?: 'Вы уже вошли в аккаунт.') ?></p>
    <p><a href="login.php?logout=1">Выйти</a></p>

<?php else: ?>

    <?php if ($errors): ?>
        <ul class="error">
            <?php foreach ($errors as $e): ?>
                <li><?= h($e) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" id="loginForm" novalidate>
        <p>
            <label>Электронная почта *<br>
                <input type="email" name="email" value="<?= h($email) ?>">
            </label>
        </p>
        <p>
            <label>Пароль *<br>
                <input type="password" name="password">
            </label>
        </p>

        <?php if ($showCaptcha): ?>
            <p class="captcha-box">
                <label>Проверка: сколько будет
                    <?= $_SESSION['captcha'][0] ?> + <?= $_SESSION['captcha'][1] ?>? *<br>
                    <input type="text" name="captcha" inputmode="numeric" autocomplete="off">
                </label>
            </p>
        <?php endif; ?>

        <p>
            <button type="submit">Войти</button>
        </p>
    </form>

    <p>Нет аккаунта? <a href="register.php">Создать новый аккаунт</a></p>

<?php endif; ?>

</div>

<script>
// Проверка обязательных полей до отправки
document.getElementById('loginForm')?.addEventListener('submit', (e) => {
    const email = document.querySelector('[name="email"]').value.trim();
    const pass  = document.querySelector('[name="password"]').value;
    if (!email || !pass) {
        alert('Заполните email и пароль');
        e.preventDefault();
    }
});
</script>

</body>
</html>