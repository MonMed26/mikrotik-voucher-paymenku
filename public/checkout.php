<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Helpers;
use App\Paymenku;

$packageId = isset($_GET['package_id']) ? (int) $_GET['package_id'] : 0;
$pdo = Database::pdo();
$stmt = $pdo->prepare('SELECT * FROM packages WHERE id = ? AND is_active = 1');
$stmt->execute([$packageId]);
$pkg = $stmt->fetch();
if (!$pkg) {
    http_response_code(404);
    echo 'Paket tidak ditemukan.';
    exit;
}

// Try to load payment channels; on failure, show a simple fallback list.
$channels = ['va' => [], 'ewallet' => [], 'qris' => [], 'retail' => []];
$channelError = null;
try {
    $api = new Paymenku();
    $channels = array_merge($channels, $api->getPaymentChannels());
} catch (\Throwable $e) {
    $channelError = $e->getMessage();
}

$csrf = Helpers::csrfToken();

ob_start(); ?>
<a href="<?= Helpers::e(Helpers::url('/')) ?>" class="text-sm text-blue-600 hover:underline">&larr; Kembali</a>

<div class="grid gap-6 md:grid-cols-3 mt-4">
  <div class="md:col-span-2 bg-white rounded-xl shadow p-6">
    <h1 class="text-xl font-bold mb-4">Checkout</h1>
    <?php if ($channelError): ?>
      <div class="bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded p-3 mb-4">
        Gagal memuat metode pembayaran dari paymenku: <?= Helpers::e($channelError) ?>
      </div>
    <?php endif; ?>
    <form method="post" action="<?= Helpers::e(Helpers::url('/pay.php')) ?>" class="space-y-4">
      <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
      <input type="hidden" name="package_id" value="<?= (int) $pkg['id'] ?>">

      <div>
        <label class="block text-sm font-medium text-slate-700">Nama Lengkap</label>
        <input type="text" name="customer_name" required maxlength="100"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700">Email</label>
        <input type="email" name="customer_email" required maxlength="100"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700">No. WhatsApp / HP</label>
        <input type="tel" name="customer_phone" required maxlength="20" pattern="[0-9+\-\s]{8,20}"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700 mb-2">Metode Pembayaran</label>
        <div class="space-y-3">
          <?php
          $groups = [
              'qris' => 'QRIS',
              'ewallet' => 'E-Wallet',
              'va' => 'Virtual Account',
              'retail' => 'Retail Outlet',
          ];
          foreach ($groups as $key => $label):
              if (empty($channels[$key])) continue; ?>
            <fieldset class="border border-slate-200 rounded-lg p-3">
              <legend class="text-xs uppercase tracking-wide text-slate-500 px-1"><?= Helpers::e($label) ?></legend>
              <div class="grid sm:grid-cols-2 gap-2">
                <?php foreach ($channels[$key] as $ch): ?>
                  <label class="flex items-center gap-2 border border-slate-200 rounded-lg p-2 cursor-pointer hover:bg-slate-50">
                    <input type="radio" name="channel_code" value="<?= Helpers::e($ch['code']) ?>" required>
                    <?php if (!empty($ch['icon'])): ?>
                      <img src="<?= Helpers::e($ch['icon']) ?>" alt="" class="h-6 w-6 object-contain">
                    <?php endif; ?>
                    <span class="text-sm"><?= Helpers::e($ch['name']) ?></span>
                    <?php if (!empty($ch['fee']['display'])): ?>
                      <span class="ml-auto text-xs text-slate-500"><?= Helpers::e($ch['fee']['display']) ?></span>
                    <?php endif; ?>
                  </label>
                <?php endforeach; ?>
              </div>
            </fieldset>
          <?php endforeach; ?>
          <?php if (empty(array_filter($channels))): ?>
            <p class="text-sm text-slate-500">Tidak ada channel pembayaran tersedia. Periksa konfigurasi paymenku.</p>
          <?php endif; ?>
        </div>
      </div>

      <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 rounded-lg">
        Bayar <?= Helpers::e(Helpers::rupiah((int) $pkg['price'])) ?>
      </button>
    </form>
  </div>

  <aside class="bg-white rounded-xl shadow p-6 h-fit">
    <h2 class="font-semibold mb-3">Ringkasan</h2>
    <dl class="text-sm space-y-2">
      <div class="flex justify-between"><dt class="text-slate-500">Paket</dt><dd class="font-medium text-right"><?= Helpers::e($pkg['name']) ?></dd></div>
      <?php if (!empty($pkg['description'])): ?>
        <div class="flex justify-between"><dt class="text-slate-500">Detail</dt><dd class="text-right"><?= Helpers::e($pkg['description']) ?></dd></div>
      <?php endif; ?>
      <div class="flex justify-between border-t pt-2 mt-2"><dt class="text-slate-500">Harga</dt><dd class="font-bold text-blue-700"><?= Helpers::e(Helpers::rupiah((int) $pkg['price'])) ?></dd></div>
    </dl>
    <p class="text-xs text-slate-500 mt-4">Biaya layanan payment gateway akan ditambahkan oleh paymenku.com.</p>
  </aside>
</div>
<?php
$content = ob_get_clean();
$title = 'Checkout - ' . $pkg['name'];
require __DIR__ . '/_layout.php';
