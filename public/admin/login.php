<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

use App\Auth;
use App\Helpers;

Auth::start();
if (Auth::check()) {
    Helpers::redirect(Helpers::url('/admin/dashboard.php'));
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Helpers::csrfCheck($_POST['_csrf'] ?? null)) {
        $error = 'CSRF token tidak valid.';
    } else {
        $u = trim((string) ($_POST['username'] ?? ''));
        $p = (string) ($_POST['password'] ?? '');
        if (Auth::login($u, $p)) {
            Helpers::redirect(Helpers::url('/admin/dashboard.php'));
        }
        $error = 'Username atau password salah.';
    }
}
$csrf = Helpers::csrfToken();
$appName = (string) \App\Config::get('APP_NAME', 'Voucher WiFi');
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login Admin &middot; <?= Helpers::e($appName) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center p-4">
<div class="bg-white rounded-xl shadow-lg p-8 w-full max-w-sm">
  <h1 class="text-xl font-bold text-center"><?= Helpers::e($appName) ?></h1>
  <p class="text-center text-slate-500 text-sm mb-6">Login Admin</p>
  <?php if ($error): ?>
    <div class="bg-rose-50 border border-rose-200 text-rose-800 text-sm rounded p-2 mb-4"><?= Helpers::e($error) ?></div>
  <?php endif; ?>
  <form method="post" class="space-y-3">
    <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
    <div>
      <label class="block text-sm font-medium text-slate-700">Username</label>
      <input type="text" name="username" required class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700">Password</label>
      <input type="password" name="password" required class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
    </div>
    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 rounded-lg">Login</button>
  </form>
  <p class="text-xs text-slate-400 text-center mt-4">Default: admin / admin123 (ganti setelah login pertama!)</p>
</div>
</body>
</html>
