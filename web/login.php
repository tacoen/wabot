<?php
session_name('wa_dashboard');
session_start();

require_once 'config.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';
    if ($pass === DASHBOARD_PASSWORD) {
        $_SESSION['logged_in'] = true;
        header('Location: index.php');
        exit;
    }
    $error = 'Password salah.';
}

if (!empty($_SESSION['logged_in'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — WA Bot Dashboard</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
<div class="login-card">
    <div class="login-logo">
        <span class="logo-icon">💬</span>
        <h1>WA Bot</h1>
        <p>Dashboard Admin</p>
    </div>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST" class="login-form">
        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" placeholder="Masukkan password" autofocus required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>
</div>
</body>
</html>
