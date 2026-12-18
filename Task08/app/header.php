<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title ?? 'Стоматологическая клиника') ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <div class="top-inner">
        <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">+</span> Стоматологическая клиника</a>
        <nav><a href="index.php">Врачи</a><a href="index.php?archive=1">Архив</a></nav>
    </div>
</header>
<main class="container">
<?php if (isset($_SESSION['message'])): ?>
    <div class="notice" role="status"><?= h($_SESSION['message']) ?></div>
    <?php unset($_SESSION['message']); ?>
<?php endif; ?>
