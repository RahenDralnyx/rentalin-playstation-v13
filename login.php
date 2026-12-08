<?php
require __DIR__ . '/db.php';
if (!empty($_SESSION['user_id'])) { header('Location: index.php'); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? '')); $password = (string)($_POST['password'] ?? '');
    $q = $pdo->prepare('SELECT user_id, username, password, role FROM users WHERE username = ? AND is_active = 1 LIMIT 1'); $q->execute([$username]); $u = $q->fetch();
    if ($u && password_verify($password, $u['password'])) { session_regenerate_id(true); $_SESSION['user_id']=(int)$u['user_id']; $_SESSION['username']=$u['username']; $_SESSION['role']=$u['role']; header('Location: index.php'); exit; }
    $error = 'Username atau password salah.';
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login · Rentalin</title><link rel="stylesheet" href="assets/style.css"></head><body class="login-page"><main class="login-card"><div class="brand"><div class="brand-mark">R</div><div><strong>rentalin</strong><small>RENTAL MANAGEMENT</small></div></div><h1>Login kasir</h1><p>Masuk untuk mengelola operasional rental.</p><?php if($error): ?><div class="login-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><form method="post" class="modal-form"><label class="form-field">Username<input name="username" required autocomplete="username"></label><label class="form-field">Password<input type="password" name="password" required autocomplete="current-password"></label><button class="button primary" type="submit">Masuk</button></form></main></body></html>
