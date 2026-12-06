<?php
/**
 * Halaman Sistem › SLiMS Bridge (dulu KCL Jembatan) — membuat/memutar token API dan mengatur daftar IP.
 *
 * Gerbang: sesi admin SLiMS + hak TULIS modul Sistem. Formulir memakai token
 * CSRF bawaan SLiMS (`simbio_form_maker::isTokenValid()`).
 *
 * Token mentah ditampilkan SEKALI lewat sesi (`$_SESSION['kcl_jembatan_token_baru']`),
 * lalu dihapus dari sesi begitu tampil.
 */

defined('INDEX_AUTH') or die('Direct access not allowed!');

require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require SIMBIO . 'simbio_GUI/form_maker/simbio_form_table_AJAX.inc.php';
require SIMBIO . 'simbio_GUI/table/simbio_table.inc.php';
require_once dirname(__DIR__) . '/src/Pengaturan.php';

use KclJembatan\Pengaturan;

if (! utility::havePrivilege('system', 'w')) {
    die('<div class="errorBox">' . __('You are not authorized to view this section') . '</div>');
}

$e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$urlHalaman = $_SERVER['PHP_SELF'] . '?' . http_build_query(array_intersect_key($_GET, array_flip(['mod', 'id'])));

if (! Pengaturan::tabelSiap()) {
    echo '<div class="errorBox">Tabel plugin belum ada. Nonaktifkan lalu aktifkan ulang plugin <strong>SLiMS Bridge</strong> di Sistem › Plugin agar migration berjalan.</div>';

    return;
}

// ------------------------------------------------------------- simpan (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (! simbio_form_maker::isTokenValid()) {
        toastr('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.')->error();
        exit;
    }

    if (isset($_POST['buatToken'])) {
        $_SESSION['kcl_jembatan_token_baru'] = Pengaturan::buatToken();
        echo '<script>parent.$("#mainContent").simbioAJAX(' . json_encode($urlHalaman) . ');</script>';
        exit;
    }

    if (isset($_POST['simpanIp'])) {
        $ditolak = Pengaturan::simpanDaftarIp((string) ($_POST['ip_diizinkan'] ?? ''));
        if ($ditolak !== []) {
            toastr('IP tidak sah diabaikan: ' . $e(implode(', ', $ditolak)))->warning();
        } else {
            toastr('Daftar IP disimpan.')->success();
        }
        echo '<script>parent.$("#mainContent").simbioAJAX(' . json_encode($urlHalaman) . ');</script>';
        exit;
    }
}

$tokenBaru = $_SESSION['kcl_jembatan_token_baru'] ?? null;
unset($_SESSION['kcl_jembatan_token_baru']);
$ringkasan = Pengaturan::ringkasanLog();
$base = rtrim((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/') . SWB;
?>
<div class="menuBox">
  <div class="menuBoxInner systemIcon">
    <div class="per_title"><h2>SLiMS Bridge — API baca-saja untuk aplikasi lain</h2></div>
    <div class="infoBox">
      API baca-saja: <code><?= $e($base) ?>index.php?p=api/kcl/ping</code>.
      Setiap permintaan wajib membawa token (<code>Authorization: Bearer &lt;token&gt;</code> atau <code>X-KCL-Token</code>).
    </div>
  </div>
</div>

<?php /* Isi halaman diberi jarak dari menu samping & tepi — .menuBox SLiMS sendiri sudah berjarak, tabel & form tidak. */ ?>
<div class="kcl-jembatan-isi" style="padding: 1rem 1.5rem 1.5rem;">

<?php if ($tokenBaru) : ?>
  <div class="alert alert-warning" style="word-break: break-all">
    <strong>Token baru — salin SEKARANG, tidak akan ditampilkan lagi:</strong><br>
    <code style="font-size: 1.1em"><?= $e($tokenBaru) ?></code><br>
    Simpan di konfigurasi aplikasi klien (Kampus Cerdas LTE: <code>SLIMS_TOKEN</code> di <code>.env</code>). Token lama sudah tidak berlaku.
  </div>
<?php endif; ?>

<?php /* Kolom SAMA dengan tabel simbio_form_table_AJAX di bawahnya (20% · 1% ":" · 79%) supaya isi sejajar. */ ?>
<table class="s-table table">
  <tr><td width="20%" valign="top">Status token</td><td width="1%" valign="top">:</td>
      <td width="79%"><?= Pengaturan::tokenTerpasang()
          ? 'Terpasang sejak ' . $e(Pengaturan::ambil(Pengaturan::KUNCI_TOKEN_DIBUAT))
          : '<strong class="text-danger">Belum dibuat — API menolak semua permintaan</strong>' ?></td></tr>
  <tr><td valign="top">IP diizinkan</td><td valign="top">:</td>
      <td><?= Pengaturan::daftarIp() ? $e(implode(', ', Pengaturan::daftarIp())) : '<em>Semua IP (tetap wajib token)</em>' ?></td></tr>
  <tr><td valign="top">Permintaan 24 jam</td><td valign="top">:</td>
      <td><?= (int) $ringkasan['total_24j'] ?> (ditolak: <?= (int) $ringkasan['ditolak_24j'] ?>)</td></tr>
</table>

<?php
// ⚠️ printOut() bawaan mencetak blok tombol kirim DI ATAS dan DI BAWAH tabel (tombol ganda). Blok bawaan dimatikan lewat
// `customBtnLayout()` (isi tak kosong tanpa tampilan; propertinya protected) dan SATU tombol diletakkan sebagai baris terakhir di dalam form.
$tanpaTombolBawaan = '<!-- tombol: baris terakhir form -->';

$formToken = new simbio_form_table_AJAX('kclTokenForm', $urlHalaman, 'post');
$formToken->customBtnLayout(fn () => $tanpaTombolBawaan);
$formToken->table_attr = 'class="s-table table"';
$formToken->addAnything('Token API', 'Token baru dibuat acak 64 karakter heksadesimal; yang disimpan hanya hash SHA-256-nya.');
$formToken->addAnything('', '<input type="submit" name="buatToken" class="s-btn btn btn-danger" value="' . (Pengaturan::tokenTerpasang() ? 'Putar token (buat ulang)' : 'Buat token')
    . '" onclick="return confirm(\'Token lama akan langsung tidak berlaku. Lanjutkan?\')">');
echo $formToken->printOut();

$formIp = new simbio_form_table_AJAX('kclIpForm', $urlHalaman, 'post');
$formIp->customBtnLayout(fn () => $tanpaTombolBawaan);
$formIp->table_attr = 'class="s-table table"';
$formIp->addTextField('textarea', 'ip_diizinkan', 'IP diizinkan (pisahkan koma/baris; kosong = semua)', implode("\n", Pengaturan::daftarIp()), 'rows="3" class="form-control"');
$formIp->addAnything('', '<input type="submit" name="simpanIp" class="s-btn btn btn-primary" value="Simpan daftar IP">');
echo $formIp->printOut();
?>

<h5 style="margin-top: 1rem">15 permintaan terakhir</h5>
<table class="s-table table">
  <tr><th>Waktu</th><th>IP</th><th>Rute</th><th>Status</th></tr>
  <?php foreach ($ringkasan['terakhir'] as $baris) : ?>
    <tr><td><?= $e($baris['waktu']) ?></td><td><?= $e($baris['ip']) ?></td><td><?= $e($baris['rute']) ?></td><td><?= (int) $baris['status'] ?></td></tr>
  <?php endforeach; ?>
  <?php if (! $ringkasan['terakhir']) : ?><tr><td colspan="4"><em>Belum ada permintaan.</em></td></tr><?php endif; ?>
</table>
</div>
