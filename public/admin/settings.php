<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

use App\Auth;
use App\Helpers;
use App\Settings;
use App\Voucher;

Auth::require(Helpers::url('/admin/login.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Helpers::csrfCheck($_POST['_csrf'] ?? null)) {
        Helpers::flash('error', 'CSRF token tidak valid.');
        Helpers::redirect(Helpers::url('/admin/settings.php'));
    }

    $charset = (string) ($_POST['voucher_charset'] ?? 'alnum_lower');
    $mode = (string) ($_POST['voucher_mode'] ?? 'same');
    $length = (int) ($_POST['voucher_length'] ?? 8);

    if (!isset(Settings::VOUCHER_CHARSETS[$charset])) {
        $charset = 'alnum_lower';
    }
    if (!isset(Settings::VOUCHER_MODES[$mode])) {
        $mode = 'same';
    }
    if ($length < 4) $length = 4;
    if ($length > 32) $length = 32;

    Settings::set('voucher_charset', $charset);
    Settings::set('voucher_mode', $mode);
    Settings::set('voucher_length', (string) $length);

    Helpers::flash('success', 'Pengaturan voucher disimpan.');
    Helpers::redirect(Helpers::url('/admin/settings.php'));
}

$currentCharset = Settings::voucherCharset();
$currentMode = Settings::voucherMode();
$currentLength = Settings::voucherLength();

// Generate preview samples (purely cosmetic; not saved).
$samples = [];
for ($i = 0; $i < 3; $i++) {
    $samples[] = Helpers::generateVoucherCode($currentLength, $currentCharset);
}

$csrf = Helpers::csrfToken();

ob_start(); ?>
<div class="grid gap-6 lg:grid-cols-2">
  <div class="bg-white rounded-xl shadow p-6">
    <h2 class="font-semibold mb-4">Format Voucher</h2>
    <form method="post" class="space-y-4">
      <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>">

      <div>
        <label class="block text-sm font-medium text-slate-700">Karakter</label>
        <select name="voucher_charset" class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
          <?php foreach (Settings::VOUCHER_CHARSETS as $key => $label): ?>
            <option value="<?= Helpers::e($key) ?>" <?= $currentCharset === $key ? 'selected' : '' ?>><?= Helpers::e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="text-xs text-slate-500 mt-1">Karakter ambigu (0/O, 1/l/I) otomatis dikecualikan.</p>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700">Mode Username/Password</label>
        <select name="voucher_mode" class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
          <?php foreach (Settings::VOUCHER_MODES as $key => $label): ?>
            <option value="<?= Helpers::e($key) ?>" <?= $currentMode === $key ? 'selected' : '' ?>><?= Helpers::e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700">Panjang Kode</label>
        <input type="number" name="voucher_length" min="4" max="32" value="<?= (int) $currentLength ?>"
               class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2">
        <p class="text-xs text-slate-500 mt-1">Minimum 4, maksimum 32. Default: 8.</p>
      </div>

      <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">Simpan</button>
    </form>
  </div>

  <div class="bg-white rounded-xl shadow p-6 h-fit">
    <h2 class="font-semibold mb-4">Preview Kode</h2>
    <p class="text-xs text-slate-500 mb-3">Contoh kode dengan setting saat ini:</p>
    <ul class="space-y-1 font-mono text-lg">
      <?php foreach ($samples as $s): ?>
        <li class="bg-slate-50 px-3 py-1 rounded inline-block mr-2"><?= Helpers::e($s) ?></li>
      <?php endforeach; ?>
    </ul>
    <hr class="my-4">
    <p class="text-xs text-slate-500">Comment di MikroTik akan otomatis berformat <code class="bg-slate-100 px-1 rounded"><?= Helpers::e(Voucher::COMMENT_PREFIX) ?>&lt;kode&gt;</code> (sesuai spec).</p>
  </div>
</div>
<?php
$content = ob_get_clean();
$title = 'Pengaturan Voucher';
$active = 'settings';
require __DIR__ . '/_layout.php';
