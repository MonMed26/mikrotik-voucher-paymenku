<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

use App\Auth;
use App\Database;
use App\Helpers;

Auth::require(Helpers::url('/admin/login.php'));
$pdo = Database::pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Helpers::csrfCheck($_POST['_csrf'] ?? null)) {
        Helpers::flash('error', 'CSRF token tidak valid.');
        Helpers::redirect(Helpers::url('/admin/packages.php'));
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $price = (int) ($_POST['price'] ?? 0);
        $profile = trim((string) ($_POST['mikrotik_profile'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        if ($name === '' || $price <= 0 || $profile === '') {
            Helpers::flash('error', 'Nama, harga, dan profile MikroTik wajib diisi.');
        } else {
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE packages SET name=?, description=?, price=?, mikrotik_profile=?, is_active=? WHERE id=?');
                $stmt->execute([$name, $description, $price, $profile, $isActive, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO packages (name, description, price, mikrotik_profile, is_active) VALUES (?,?,?,?,?)');
                $stmt->execute([$name, $description, $price, $profile, $isActive]);
            }
            Helpers::flash('success', 'Paket berhasil disimpan.');
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare('DELETE FROM packages WHERE id=?');
            $stmt->execute([$id]);
            Helpers::flash('success', 'Paket dihapus.');
        } catch (\Throwable $e) {
            Helpers::flash('error', 'Gagal hapus: ' . $e->getMessage() . ' (mungkin sudah ada transaksi).');
        }
    }
    Helpers::redirect(Helpers::url('/admin/packages.php'));
}

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM packages WHERE id=?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
}
$packages = $pdo->query('SELECT * FROM packages ORDER BY price ASC')->fetchAll();
$csrf = Helpers::csrfToken();

ob_start(); ?>
<div class="grid gap-6 lg:grid-cols-3">
  <div class="lg:col-span-2 bg-white rounded-xl shadow">
    <div class="p-6 border-b flex items-center justify-between">
      <h2 class="font-semibold">Daftar Paket</h2>
      <a href="<?= Helpers::e(Helpers::url('/admin/packages.php')) ?>" class="text-sm text-blue-600 hover:underline">+ Paket Baru</a>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="text-xs text-slate-500 uppercase border-b">
          <tr>
            <th class="text-left py-2 px-3">Nama</th>
            <th class="text-right py-2 px-3">Harga</th>
            <th class="text-left py-2 px-3">Profile</th>
            <th class="text-left py-2 px-3">Aktif</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($packages as $p): ?>
          <tr class="border-b">
            <td class="py-2 px-3">
              <div class="font-medium"><?= Helpers::e($p['name']) ?></div>
              <?php if (!empty($p['description'])): ?>
                <div class="text-xs text-slate-500"><?= Helpers::e($p['description']) ?></div>
              <?php endif; ?>
            </td>
            <td class="py-2 px-3 text-right"><?= Helpers::e(Helpers::rupiah((int) $p['price'])) ?></td>
            <td class="py-2 px-3"><code class="text-xs"><?= Helpers::e($p['mikrotik_profile']) ?></code></td>
            <td class="py-2 px-3"><?= $p['is_active'] ? 'Ya' : 'Tidak' ?></td>
            <td class="py-2 px-3 text-right whitespace-nowrap">
              <a href="?edit=<?= (int) $p['id'] ?>" class="text-blue-600 hover:underline text-sm">Edit</a>
              <form method="post" class="inline" onsubmit="return confirm('Hapus paket ini?')">
                <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                <button type="submit" class="text-rose-600 hover:underline text-sm ml-2">Hapus</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($packages)): ?>
          <tr><td colspan="5" class="py-4 text-center text-slate-500">Belum ada paket.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="bg-white rounded-xl shadow p-6 h-fit">
    <h2 class="font-semibold mb-3"><?= $editing ? 'Edit Paket' : 'Paket Baru' ?></h2>
    <form method="post" class="space-y-3">
      <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
      <div>
        <label class="block text-sm font-medium">Nama Paket</label>
        <input type="text" name="name" required maxlength="100" value="<?= Helpers::e($editing['name'] ?? '') ?>"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium">Deskripsi</label>
        <input type="text" name="description" maxlength="255" value="<?= Helpers::e($editing['description'] ?? '') ?>"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium">Harga (Rp)</label>
        <input type="number" name="price" required min="100" step="100" value="<?= Helpers::e((string) ($editing['price'] ?? '')) ?>"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium">MikroTik Profile</label>
        <input type="text" name="mikrotik_profile" required maxlength="100" value="<?= Helpers::e($editing['mikrotik_profile'] ?? '') ?>"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2 font-mono">
        <p class="text-xs text-slate-500 mt-1">Harus sama persis dengan nama profile di <code>/ip hotspot user-profile</code>.</p>
      </div>
      <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_active" value="1" <?= ($editing['is_active'] ?? 1) ? 'checked' : '' ?>>
        Aktifkan paket
      </label>
      <div class="flex gap-2">
        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-lg">Simpan</button>
        <?php if ($editing): ?>
          <a href="<?= Helpers::e(Helpers::url('/admin/packages.php')) ?>" class="px-3 py-2 text-slate-600 hover:underline">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>
<?php
$content = ob_get_clean();
$title = 'Paket Voucher';
$active = 'packages';
require __DIR__ . '/_layout.php';
