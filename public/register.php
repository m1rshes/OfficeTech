<?php
require __DIR__ . '/../lib/db.php';

// Экранирование вывода, защита от XSS
function h($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$errors  = [];
$old     = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'last_name'   => trim($_POST['last_name'] ?? ''),
        'first_name'  => trim($_POST['first_name'] ?? ''),
        'middle_name' => trim($_POST['middle_name'] ?? ''),
        'address'     => trim($_POST['address'] ?? ''),
        'phone'       => trim($_POST['phone'] ?? ''),
        'email'       => trim($_POST['email'] ?? ''),
    ];
    $password  = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    // Обязательные поля
    if ($old['last_name'] === '')  $errors[] = 'Укажите фамилию';
    if ($old['first_name'] === '') $errors[] = 'Укажите имя';
    if ($old['address'] === '')    $errors[] = 'Укажите адрес';
    if ($old['phone'] === '')      $errors[] = 'Укажите телефон';
    if ($old['email'] === '')      $errors[] = 'Укажите электронную почту';

    // Формат данных
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Некорректная электронная почта';
    }
    if ($old['phone'] !== '' && !preg_match('/^\+?[0-9\s\-()]{10,20}$/', $old['phone'])) {
        $errors[] = 'Некорректный формат номера телефона';
    }

    // Сложность пароля: не короче 9 символов, буквы, цифры, спецсимволы
    if (!preg_match('/^(?=.*[A-Za-zА-Яа-яЁё])(?=.*\d)(?=.*[^A-Za-zА-Яа-яЁё\d\s]).{9,}$/u', $password)) {
        $errors[] = 'Пароль должен быть не короче 9 символов и содержать буквы, цифры и спецсимволы';
    }
    if ($password !== $password2) {
        $errors[] = 'Пароли не совпадают';
    }

    // Уникальность email
    if (!$errors) {
        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$old['email']]);
        if ($check->fetch()) {
            $errors[] = 'Пользователь с такой почтой уже зарегистрирован';
        }
    }

    // Запись в базу
    if (!$errors) {
        $stmt = $pdo->prepare(
            "INSERT INTO users (last_name, first_name, middle_name, address, phone, email, password_hash, role)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'user')"
        );
        $stmt->execute([
            $old['last_name'],
            $old['first_name'],
            $old['middle_name'] !== '' ? $old['middle_name'] : null,
            $old['address'],
            $old['phone'],
            $old['email'],
            password_hash($password, PASSWORD_DEFAULT),
        ]);
        $success = true;
        $old = [];
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta charset="UTF-8">
    <title>Регистрация</title>

    <!-- 1. Внешняя таблица стилей -->
    <link rel="stylesheet" href="css/style.css">

    <!-- 2. Внутренняя таблица стилей (только для этой страницы) -->
    <style>
        .container {
            max-width: 520px;
        }
        #regForm p {
            margin: 0 0 14px;
        }
    </style>
</head>
<body>
<div class="container">

<!-- 3. Встроенный стиль (атрибут style внутри тега) -->
<h1 id="page-title" style="margin-top: 0;">Создать новый аккаунт</h1>

<?php if ($success): ?>
    <p class="success">Аккаунт создан. Теперь можно войти.</p>
<?php endif; ?>

<?php if ($errors): ?>
    <ul class="error">
        <?php foreach ($errors as $e): ?>
            <li><?= h($e) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form method="post" id="regForm" novalidate>
    <p>
        <label>Фамилия *<br>
            <input type="text" name="last_name" value="<?= h($old['last_name'] ?? '') ?>">
        </label>
    </p>
    <p>
        <label>Имя *<br>
            <input type="text" name="first_name" value="<?= h($old['first_name'] ?? '') ?>">
        </label>
    </p>
    <p>
        <label>Отчество<br>
            <input type="text" name="middle_name" value="<?= h($old['middle_name'] ?? '') ?>">
        </label>
    </p>
    <p>
        <label>Адрес доставки *<br>
            <input type="text" name="address" value="<?= h($old['address'] ?? '') ?>">
        </label>
    </p>
    <p>
        <label>Телефон *<br>
            <input type="text" name="phone" value="<?= h($old['phone'] ?? '') ?>">
        </label>
    </p>
    <p>
        <label>Электронная почта *<br>
            <input type="email" name="email" value="<?= h($old['email'] ?? '') ?>">
        </label>
    </p>
    <p>
        <label>Пароль *<br>
            <input type="password" name="password" id="password">
        </label>
        <span id="strength" class="strength"></span>
    </p>
    <p>
        <label>Повторите пароль *<br>
            <input type="password" name="password2" id="password2">
        </label>
    </p>
    <p>
        <button type="submit">Зарегистрироваться</button>
    </p>
</form>

</div>

<script>
// Индикатор стойкости пароля
const pwd = document.getElementById('password');
const out = document.getElementById('strength');

pwd.addEventListener('input', () => {
    const v = pwd.value;
    const hasLetters = /[A-Za-zА-Яа-яЁё]/.test(v);
    const hasDigits  = /\d/.test(v);
    const hasSpecial = /[^A-Za-zА-Яа-яЁё\d\s]/.test(v);
    const score = [hasLetters, hasDigits, hasSpecial].filter(Boolean).length;

    if (v.length === 0) {
        out.textContent = '';
    } else if (v.length >= 9 && score === 3) {
        out.textContent = 'Стойкий пароль';
        out.style.color = '#137333';
    } else if (v.length >= 6 && score >= 2) {
        out.textContent = 'Пароль средней стойкости';
        out.style.color = '#b26a00';
    } else {
        out.textContent = 'Слабый пароль';
        out.style.color = '#b00020';
    }
});

// Проверка обязательных полей и совпадения паролей до отправки
document.getElementById('regForm').addEventListener('submit', (e) => {
    const required = ['last_name', 'first_name', 'address', 'phone', 'email'];
    for (const name of required) {
        const field = document.querySelector(`[name="${name}"]`);
        if (!field.value.trim()) {
            alert('Заполните все обязательные поля');
            e.preventDefault();
            return;
        }
    }
    if (pwd.value !== document.getElementById('password2').value) {
        alert('Пароли не совпадают');
        e.preventDefault();
    }
});
</script>

</body>
</html>