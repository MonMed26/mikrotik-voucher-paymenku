<?php
/** @var string $title */
/** @var string $content */
/** @var string|null $active */
use App\Auth;
use App\Helpers;

$user = Auth::user();
$appName = (string) \App\Config::get('APP_NAME', 'Voucher WiFi');
$active = $active ?? '';
function adminNav(string $key, string $current, string $href, string $label): string
{
    $cls = $key === $current
        ? 'bg-blue-600 text-white'
        : 'text-slate-200 hover:bg-slate-700';
    return '<a href="' . htmlspecialchars($href) . '" class="block px-3 py-2 rounded-lg text-sm ' . $cls . '">'
        . htmlspecialchars($label) . '</a>';
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= Helpers::e($title ?? 'Admin') ?> &middot; <?= Helpers::e($appName) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen flex">
<aside class="w-56 bg-slate-900 text-white p-4 flex flex-col">
  <div class="text-lg font-bold mb-6"><?= Helpers::e($appName) ?></div>
  <nav class="space-y-1 flex-1">
    <?= adminNav('dashboard', $active, Helpers::url('/admin/dashboard.php'), 'Dashboard') ?>
    <?= adminNav('packages', $active, Helpers::url('/admin/packages.php'), 'Paket Voucher') ?>
    <?= adminNav('transactions', $active, Helpers::url('/admin/transactions.php'), 'Transaksi') ?>
    <?= adminNav('settings', $active, Helpers::url('/admin/settings.php'), 'Pengaturan Voucher') ?>
  </nav>
  <div class="mt-6 text-xs text-slate-400">
    <p>Login sebagai <strong class="text-white"><?= Helpers::e($user['username'] ?? '-') ?></strong></p>
    <a href="<?= Helpers::e(Helpers::url('/admin/logout.php')) ?>" class="text-rose-300 hover:underline">Logout</a>
  </div>
</aside>
<main class="flex-1 p-8 overflow-auto">
  <h1 class="text-2xl font-bold mb-6"><?= Helpers::e($title ?? '') ?></h1>
  <?php if ($flash = Helpers::flash('success')): ?>
    <div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-2 rounded"><?= Helpers::e($flash) ?></div>
  <?php endif; ?>
  <?php if ($flash = Helpers::flash('error')): ?>
    <div class="mb-4 bg-rose-50 border border-rose-200 text-rose-800 px-4 py-2 rounded"><?= Helpers::e($flash) ?></div>
  <?php endif; ?>
  <?= $content ?? '' ?>
</main>
</body>
</html>
