<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Helpers;
use App\Paymenku;
use App\Voucher;

$ref = (string) ($_GET['ref'] ?? '');
if ($ref === '' || !preg_match('/^INV-[A-Z0-9\-]{6,40}$/i', $ref)) {
    http_response_code(400);
    echo 'Reference ID tidak valid.';
    exit;
}

$pdo = Database::pdo();
$stmt = $pdo->prepare(
    'SELECT t.*, p.name AS package_name, p.description AS package_description
     FROM transactions t
     JOIN packages p ON p.id = t.package_id
     WHERE t.reference_id = ? LIMIT 1'
);
$stmt->execute([$ref]);
$trx = $stmt->fetch();
if (!$trx) {
    http_response_code(404);
    echo 'Transaksi tidak ditemukan.';
    exit;
}

// If transaction still pending, attempt a manual re-check against paymenku.
if ($trx['status'] === 'pending') {
    try {
        $api = new Paymenku();
        $resp = $api->checkStatus($ref);
        $remoteStatus = $resp['data']['status'] ?? null;
        if ($remoteStatus && $remoteStatus !== 'pending') {
            $upd = $pdo->prepare('UPDATE transactions SET status = ?, paid_at = ? WHERE id = ?');
            $upd->execute([
                $remoteStatus,
                $resp['data']['paid_at'] ?? null,
                $trx['id'],
            ]);
            $trx['status'] = $remoteStatus;
            if ($remoteStatus === 'paid') {
                try {
                    Voucher::provisionForTransaction((int) $trx['id']);
                } catch (\Throwable $e) {
                    Helpers::logLine('Voucher provision (status.php) failed: ' . $e->getMessage());
                }
            }
        }
    } catch (\Throwable $e) {
        Helpers::logLine('paymenku checkStatus failed: ' . $e->getMessage());
    }
}

$voucher = null;
if ($trx['status'] === 'paid') {
    $vstmt = $pdo->prepare('SELECT * FROM vouchers WHERE transaction_id = ?');
    $vstmt->execute([$trx['id']]);
    $voucher = $vstmt->fetch();
}

ob_start(); ?>
<div class="max-w-xl mx-auto bg-white rounded-xl shadow p-6">
  <h1 class="text-xl font-bold mb-1">Status Pembayaran</h1>
  <p class="text-sm text-slate-500 mb-4">Ref: <code class="bg-slate-100 px-1 rounded"><?= Helpers::e($trx['reference_id']) ?></code></p>

  <dl class="text-sm grid grid-cols-3 gap-2 mb-4">
    <dt class="text-slate-500">Paket</dt><dd class="col-span-2 font-medium"><?= Helpers::e($trx['package_name']) ?></dd>
    <dt class="text-slate-500">Total</dt><dd class="col-span-2 font-medium"><?= Helpers::e(Helpers::rupiah((int) $trx['amount'])) ?></dd>
    <dt class="text-slate-500">Status</dt>
    <dd class="col-span-2">
      <?php
      $badges = [
          'pending' => 'bg-amber-100 text-amber-800',
          'paid' => 'bg-emerald-100 text-emerald-800',
          'expired' => 'bg-slate-200 text-slate-700',
          'failed' => 'bg-rose-100 text-rose-800',
          'refunded' => 'bg-slate-200 text-slate-700',
      ];
      $cls = $badges[$trx['status']] ?? 'bg-slate-200 text-slate-700';
      ?>
      <span class="inline-block px-2 py-0.5 rounded text-xs font-semibold <?= Helpers::e($cls) ?>"><?= Helpers::e(strtoupper($trx['status'])) ?></span>
    </dd>
  </dl>

  <?php if ($trx['status'] === 'paid' && $voucher): ?>
    <div class="border-2 border-emerald-300 bg-emerald-50 rounded-lg p-4 text-center">
      <p class="text-xs uppercase tracking-wide text-emerald-700 font-semibold">Kode Voucher Anda</p>
      <p class="text-3xl font-bold tracking-widest mt-2 text-emerald-900"><?= Helpers::e($voucher['username']) ?></p>
      <?php if ($voucher['username'] !== $voucher['password']): ?>
        <p class="text-sm text-emerald-700 mt-2">Password: <strong><?= Helpers::e($voucher['password']) ?></strong></p>
      <?php endif; ?>
      <p class="text-xs text-slate-500 mt-3">Connect ke WiFi Hotspot, lalu masukkan kode di atas.</p>
      <?php if (empty($voucher['pushed_to_mikrotik'])): ?>
        <p class="text-xs text-amber-600 mt-2">Catatan: voucher belum tersinkron ke router. Hubungi admin.</p>
      <?php endif; ?>
    </div>
  <?php elseif ($trx['status'] === 'paid' && !$voucher): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded p-3">
      Pembayaran sudah masuk, voucher sedang di-generate. Refresh halaman ini sebentar lagi.
    </div>
    <script>setTimeout(function(){location.reload();}, 4000);</script>
  <?php elseif ($trx['status'] === 'pending'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded p-3">
      Menunggu pembayaran. Halaman akan otomatis refresh.
      <?php if (!empty($trx['pay_url'])): ?>
        <a href="<?= Helpers::e($trx['pay_url']) ?>" class="block mt-2 text-blue-700 underline">Buka kembali halaman pembayaran &rarr;</a>
      <?php endif; ?>
    </div>
    <script>setTimeout(function(){location.reload();}, 8000);</script>
  <?php else: ?>
    <div class="bg-rose-50 border border-rose-200 text-rose-800 text-sm rounded p-3">
      Transaksi tidak dapat diproses (<?= Helpers::e($trx['status']) ?>).
    </div>
  <?php endif; ?>

  <a href="<?= Helpers::e(Helpers::url('/')) ?>" class="block mt-6 text-center text-sm text-slate-500 hover:text-blue-700">&larr; Kembali ke beranda</a>
</div>
<?php
$content = ob_get_clean();
$title = 'Status Pembayaran';
require __DIR__ . '/_layout.php';
