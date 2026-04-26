<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

use App\Auth;
use App\Database;
use App\Helpers;
use App\Voucher;

Auth::require(Helpers::url('/admin/login.php'));
$pdo = Database::pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Helpers::csrfCheck($_POST['_csrf'] ?? null)) {
        Helpers::flash('error', 'CSRF token tidak valid.');
        Helpers::redirect(Helpers::url('/admin/transactions.php'));
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'retry_push') {
        $voucherId = (int) ($_POST['voucher_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM vouchers WHERE id=?');
        $stmt->execute([$voucherId]);
        $v = $stmt->fetch();
        if (!$v) {
            Helpers::flash('error', 'Voucher tidak ditemukan.');
        } else {
            $err = Voucher::pushToMikrotik(
                (int) $v['id'],
                (string) $v['username'],
                (string) $v['password'],
                (string) $v['profile'],
                (string) $v['comment']
            );
            if ($err === null) {
                Helpers::flash('success', 'Voucher berhasil di-push ke MikroTik.');
            } else {
                Helpers::flash('error', 'Gagal: ' . $err);
            }
        }
    } elseif ($action === 'provision') {
        $trxId = (int) ($_POST['trx_id'] ?? 0);
        try {
            Voucher::provisionForTransaction($trxId);
            Helpers::flash('success', 'Voucher berhasil di-generate / sync.');
        } catch (\Throwable $e) {
            Helpers::flash('error', 'Gagal: ' . $e->getMessage());
        }
    }
    Helpers::redirect(Helpers::url('/admin/transactions.php' . (isset($_POST['status']) ? '?status=' . urlencode($_POST['status']) : '')));
}

$filterStatus = (string) ($_GET['status'] ?? '');
$where = '';
$params = [];
if ($filterStatus !== '' && in_array($filterStatus, ['pending', 'paid', 'expired', 'failed', 'refunded'], true)) {
    $where = 'WHERE t.status = ?';
    $params[] = $filterStatus;
}

$sql = "SELECT t.*, p.name AS package_name, v.id AS voucher_id, v.username AS voucher_username,
               v.password AS voucher_password, v.pushed_to_mikrotik, v.push_error
        FROM transactions t
        JOIN packages p ON p.id = t.package_id
        LEFT JOIN vouchers v ON v.transaction_id = t.id
        {$where}
        ORDER BY t.id DESC LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$csrf = Helpers::csrfToken();

ob_start(); ?>
<div class="bg-white rounded-xl shadow">
  <div class="p-4 border-b flex flex-wrap items-center gap-2">
    <span class="text-sm text-slate-500">Filter:</span>
    <a href="?" class="px-3 py-1 rounded text-sm <?= $filterStatus === '' ? 'bg-blue-600 text-white' : 'bg-slate-100' ?>">Semua</a>
    <?php foreach (['pending', 'paid', 'expired', 'failed', 'refunded'] as $s): ?>
      <a href="?status=<?= $s ?>" class="px-3 py-1 rounded text-sm <?= $filterStatus === $s ? 'bg-blue-600 text-white' : 'bg-slate-100' ?>"><?= ucfirst($s) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="text-xs text-slate-500 uppercase border-b">
        <tr>
          <th class="text-left py-2 px-3">Ref / Waktu</th>
          <th class="text-left py-2 px-3">Pelanggan</th>
          <th class="text-left py-2 px-3">Paket</th>
          <th class="text-right py-2 px-3">Jumlah</th>
          <th class="text-left py-2 px-3">Status</th>
          <th class="text-left py-2 px-3">Voucher</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr class="border-b align-top">
          <td class="py-2 px-3">
            <code class="text-xs"><?= Helpers::e($r['reference_id']) ?></code>
            <div class="text-xs text-slate-400"><?= Helpers::e($r['created_at']) ?></div>
          </td>
          <td class="py-2 px-3">
            <?= Helpers::e($r['customer_name']) ?>
            <div class="text-xs text-slate-500"><?= Helpers::e($r['customer_email']) ?></div>
            <div class="text-xs text-slate-500"><?= Helpers::e($r['customer_phone']) ?></div>
          </td>
          <td class="py-2 px-3"><?= Helpers::e($r['package_name']) ?></td>
          <td class="py-2 px-3 text-right"><?= Helpers::e(Helpers::rupiah((int) $r['amount'])) ?></td>
          <td class="py-2 px-3"><span class="text-xs font-semibold"><?= Helpers::e(strtoupper($r['status'])) ?></span></td>
          <td class="py-2 px-3">
            <?php if ($r['voucher_id']): ?>
              <code class="text-sm"><?= Helpers::e($r['voucher_username']) ?></code>
              <?php if ($r['voucher_password'] !== $r['voucher_username']): ?>
                / <code class="text-sm"><?= Helpers::e($r['voucher_password']) ?></code>
              <?php endif; ?>
              <div class="text-xs <?= $r['pushed_to_mikrotik'] ? 'text-emerald-600' : 'text-rose-600' ?>">
                <?= $r['pushed_to_mikrotik'] ? 'Synced' : 'Belum sync' ?>
              </div>
              <?php if (!empty($r['push_error'])): ?>
                <div class="text-xs text-rose-600 max-w-xs truncate" title="<?= Helpers::e($r['push_error']) ?>"><?= Helpers::e($r['push_error']) ?></div>
              <?php endif; ?>
            <?php else: ?>
              <span class="text-xs text-slate-400">-</span>
            <?php endif; ?>
          </td>
          <td class="py-2 px-3 whitespace-nowrap">
            <?php if ($r['status'] === 'paid' && empty($r['voucher_id'])): ?>
              <form method="post" class="inline">
                <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
                <input type="hidden" name="action" value="provision">
                <input type="hidden" name="trx_id" value="<?= (int) $r['id'] ?>">
                <input type="hidden" name="status" value="<?= Helpers::e($filterStatus) ?>">
                <button class="text-blue-600 hover:underline text-sm">Generate Voucher</button>
              </form>
            <?php elseif (!empty($r['voucher_id']) && empty($r['pushed_to_mikrotik'])): ?>
              <form method="post" class="inline">
                <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
                <input type="hidden" name="action" value="retry_push">
                <input type="hidden" name="voucher_id" value="<?= (int) $r['voucher_id'] ?>">
                <input type="hidden" name="status" value="<?= Helpers::e($filterStatus) ?>">
                <button class="text-amber-600 hover:underline text-sm">Retry Push</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="7" class="py-4 text-center text-slate-500">Tidak ada transaksi.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
$content = ob_get_clean();
$title = 'Transaksi';
$active = 'transactions';
require __DIR__ . '/_layout.php';
