<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Helpers;

$pdo = Database::pdo();
$packages = $pdo->query('SELECT id, name, description, price, mikrotik_profile FROM packages WHERE is_active = 1 ORDER BY price ASC')->fetchAll();

ob_start(); ?>
<section class="text-center mb-10">
  <h1 class="text-3xl md:text-4xl font-bold text-slate-900">Voucher WiFi Online</h1>
  <p class="mt-3 text-slate-600">Pilih paket, bayar online, langsung dapat kode voucher.</p>
</section>

<?php if (empty($packages)): ?>
  <div class="bg-white rounded-lg shadow p-6 text-center text-slate-500">
    Belum ada paket voucher tersedia. Hubungi admin.
  </div>
<?php else: ?>
  <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($packages as $pkg): ?>
      <div class="bg-white rounded-xl shadow hover:shadow-lg transition p-5 flex flex-col">
        <h2 class="text-lg font-semibold text-slate-900"><?= Helpers::e($pkg['name']) ?></h2>
        <?php if (!empty($pkg['description'])): ?>
          <p class="text-sm text-slate-500 mt-1"><?= Helpers::e($pkg['description']) ?></p>
        <?php endif; ?>
        <div class="mt-4 text-2xl font-bold text-blue-700"><?= Helpers::e(Helpers::rupiah((int) $pkg['price'])) ?></div>
        <p class="mt-3 text-xs text-slate-500">Profile: <code class="bg-slate-100 px-1 rounded"><?= Helpers::e($pkg['mikrotik_profile']) ?></code></p>
        <a href="<?= Helpers::e(Helpers::url('/checkout.php?package_id=' . (int) $pkg['id'])) ?>"
           class="mt-5 inline-flex justify-center bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg">Beli Sekarang</a>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
$content = ob_get_clean();
$title = 'Beli Voucher WiFi';
require __DIR__ . '/_layout.php';
