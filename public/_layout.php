<?php
/** @var string $title */
/** @var string $content */
use App\Helpers;
$appName = (string) \App\Config::get('APP_NAME', 'Voucher WiFi');
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= Helpers::e($title ?? $appName) ?> &middot; <?= Helpers::e($appName) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>body{font-family:ui-sans-serif,system-ui,-apple-system,Segoe UI,Roboto,Inter,sans-serif}</style>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen">
<header class="bg-white shadow-sm">
  <div class="max-w-5xl mx-auto px-4 py-4 flex items-center justify-between">
    <a href="<?= Helpers::e(Helpers::url('/')) ?>" class="text-xl font-bold text-blue-700"><?= Helpers::e($appName) ?></a>
    <nav class="text-sm">
      <a href="<?= Helpers::e(Helpers::url('/')) ?>" class="text-slate-600 hover:text-blue-700">Beli Voucher</a>
    </nav>
  </div>
</header>
<main class="max-w-5xl mx-auto px-4 py-8">
<?= $content ?? '' ?>
</main>
<footer class="max-w-5xl mx-auto px-4 py-8 text-center text-xs text-slate-500">
  &copy; <?= date('Y') ?> <?= Helpers::e($appName) ?>. Powered by paymenku.com &amp; MikroTik.
</footer>
</body>
</html>
