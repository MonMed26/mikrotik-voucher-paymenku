<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

use App\Auth;
use App\Database;
use App\Helpers;
use App\Mikrotik;

Auth::require(Helpers::url('/admin/login.php'));
$pdo = Database::pdo();

$today = date('Y-m-d');
$stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE DATE(created_at) = ?");
$stmt->execute([$today]);
$trxToday = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE status='paid' AND DATE(paid_at) = ?");
$stmt->execute([$today]);
$revenueToday = (int) $stmt->fetchColumn();

$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM transactions WHERE status='pending'")->fetchColumn();
$paidCount = (int) $pdo->query("SELECT COUNT(*) FROM transactions WHERE status='paid'")->fetchColumn();
$failedPushCount = (int) $pdo->query("SELECT COUNT(*) FROM vouchers WHERE pushed_to_mikrotik = 0")->fetchColumn();

$mtOnline = (new Mikrotik())->ping();

$recent = $pdo->query(
    "SELECT t.reference_id, t.customer_name, t.amount, t.status, t.created_at, p.name AS package_name
     FROM transactions t JOIN packages p ON p.id = t.package_id
     ORDER BY t.id DESC LIMIT 10"
)->fetchAll();

ob_start(); ?>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-6">
  <div class="bg-white rounded-xl shadow p-4">
    <p class="text-xs text-slate-500 uppercase">Trx Hari Ini</p>
    <p class="text-2xl font-bold mt-1"><?= $trxToday ?></p>
  </div>
  <div class="bg-white rounded-xl shadow p-4">
    <p class="text-xs text-slate-500 uppercase">Omset Hari Ini</p>
    <p class="text-2xl font-bold mt-1 text-emerald-700"><?= Helpers::e(Helpers::rupiah($revenueToday)) ?></p>
  </div>
  <div class="bg-white rounded-xl shadow p-4">
    <p class="text-xs text-slate-500 uppercase">Pending / Paid</p>
    <p class="text-2xl font-bold mt-1"><?= $pendingCount ?> / <?= $paidCount ?></p>
  </div>
  <div class="bg-white rounded-xl shadow p-4">
    <p class="text-xs text-slate-500 uppercase">MikroTik Status</p>
    <p class="text-2xl font-bold mt-1 <?= $mtOnline ? 'text-emerald-700' : 'text-rose-600' ?>">
      <?= $mtOnline ? 'Online' : 'Offline' ?>
    </p>
    <?php if ($failedPushCount > 0): ?>
      <p class="text-xs text-rose-600 mt-1"><?= $failedPushCount ?> voucher gagal sync</p>
    <?php endif; ?>
  </div>
</div>

<div class="bg-white rounded-xl shadow p-6">
  <h2 class="font-semibold mb-3">Transaksi Terbaru</h2>
  <div class="overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="text-xs text-slate-500 uppercase border-b">
        <tr>
          <th class="text-left py-2 px-2">Ref</th>
          <th class="text-left py-2 px-2">Pelanggan</th>
          <th class="text-left py-2 px-2">Paket</th>
          <th class="text-right py-2 px-2">Jumlah</th>
          <th class="text-left py-2 px-2">Status</th>
          <th class="text-left py-2 px-2">Waktu</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($recent as $r): ?>
        <tr class="border-b last:border-b-0">
          <td class="py-2 px-2"><code class="text-xs"><?= Helpers::e($r['reference_id']) ?></code></td>
          <td class="py-2 px-2"><?= Helpers::e($r['customer_name']) ?></td>
          <td class="py-2 px-2"><?= Helpers::e($r['package_name']) ?></td>
          <td class="py-2 px-2 text-right"><?= Helpers::e(Helpers::rupiah((int) $r['amount'])) ?></td>
          <td class="py-2 px-2"><span class="text-xs font-semibold"><?= Helpers::e(strtoupper($r['status'])) ?></span></td>
          <td class="py-2 px-2 text-xs text-slate-500"><?= Helpers::e($r['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($recent)): ?>
        <tr><td colspan="6" class="py-4 text-center text-slate-500">Belum ada transaksi.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
$content = ob_get_clean();
$title = 'Dashboard';
$active = 'dashboard';
require __DIR__ . '/_layout.php';
