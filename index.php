<?php
require __DIR__ . '/db.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rental Billing</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div class="brand"><div class="brand-mark">P</div><div><strong>rentalin</strong><small>RENTAL MANAGEMENT</small></div></div>
    <div class="nav-label">WORKSPACE</div>
    <button class="nav-item active" data-view="dashboard"><span>▦</span> Dashboard</button>
    <button class="nav-item" data-view="billing"><span>◷</span> Rental berjalan <b id="nav-active-count">0</b></button>
    <button class="nav-item" data-view="stations"><span>▣</span> Unit PlayStation</button>
    <button class="nav-item" data-view="products"><span>▤</span> Snack & minuman</button>
    <button class="nav-item" data-view="members"><span>♙</span> Member</button>
    <button class="nav-item" data-view="history"><span>◴</span> Riwayat penyewaan</button>
    <button class="nav-item" data-view="reports"><span>▥</span> Laporan keuangan</button>
    <button class="nav-item" data-view="cashiers"><span>♙</span> Pengguna kasir</button>
    <div class="sidebar-bottom"><div class="system-dot"></div><div><strong>Sistem lokal</strong><small>MySQL · Terhubung via PHP</small></div></div>
  </aside>
  <main class="main-content">
    <header class="topbar"><div><div class="eyebrow">RENTAL CONTROL CENTER</div><h1 id="page-title">Dashboard</h1></div><div class="topbar-right"><span class="today-label" id="today-label"></span><button class="button secondary theme-toggle" id="theme-toggle" type="button" aria-label="Ganti tema">☾ Dark mode</button><span class="today-label">Kasir: <?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8') ?></span><a class="button secondary" href="logout.php">Keluar</a></div></header>
    <section class="view active" id="view-dashboard">
      <div class="welcome-row"><div><h2>Ringkasan operasional</h2><p>Pantau sesi aktif, pemasukan, dan performa rental.</p></div><button class="button primary" id="quick-start">＋ Mulai rental</button></div>
      <div class="metric-grid">
        <article class="metric-card"><div class="metric-top"><span>Sesi berjalan</span><span class="metric-icon blue">◷</span></div><strong id="metric-active">0</strong><small>Unit sedang digunakan</small></article>
        <article class="metric-card"><div class="metric-top"><span>Pendapatan rental hari ini</span><span class="metric-icon blue">↗</span></div><strong id="metric-today">Rp0</strong><small id="metric-today-sessions">0 sesi selesai</small></article>
        <article class="metric-card"><div class="metric-top"><span>Pendapatan rental bulan ini</span><span class="metric-icon blue">▥</span></div><strong id="metric-month">Rp0</strong><small id="metric-month-sessions">0 sesi selesai</small></article>
        <article class="metric-card"><div class="metric-top"><span>Penjualan snack hari ini</span><span class="metric-icon cyan">▤</span></div><strong id="metric-snacks">Rp0</strong><small>Di luar tarif rental</small></article>
      </div>
      <div class="content-grid charts-grid">
        <article class="panel"><div class="panel-heading"><div><h3>Grafik pendapatan harian</h3><p>7 hari terakhir · sesi yang sudah selesai</p></div><span class="legend"><i></i> Rental</span></div><div class="chart-area" id="daily-chart"></div></article>
        <article class="panel"><div class="panel-heading"><div><h3>Performa bulanan</h3><p>6 bulan terakhir</p></div></div><div class="chart-area monthly-chart" id="monthly-chart"></div></article>
      </div>
      <article class="panel station-panel"><div class="panel-heading"><div><h3>Status unit PlayStation</h3><p>Pilih unit tersedia untuk memulai sesi.</p></div><button class="text-button" data-goto="stations">Kelola unit →</button></div><div class="station-grid" id="station-grid"></div></article>
      <article class="panel"><div class="panel-heading"><div><h3>Rental yang sedang berjalan</h3><p>Timer diperbarui otomatis di browser.</p></div><button class="text-button" data-goto="billing">Lihat semua →</button></div><div id="active-preview"></div></article>
    </section>
    <section class="view" id="view-billing"><div class="section-intro"><div><h2>Manajemen rental</h2><p>Mulai sesi, tambahkan pesanan, lalu selesaikan pembayaran.</p></div><button class="button primary" id="billing-start">＋ Mulai sesi baru</button></div><div id="active-list"></div></section>
    <section class="view" id="view-stations"><div class="section-intro"><div><h2>Unit PlayStation</h2><p>Daftar unit, tarif per jam, dan status penggunaan.</p></div><button class="button primary" id="add-station-open">＋ Tambah PlayStation</button></div><div class="panel"><div class="table-wrap"><table><thead><tr><th>Unit</th><th>Tarif / jam</th><th>Status</th><th>Aksi</th></tr></thead><tbody id="station-table"></tbody></table></div></div></section>
    <section class="view" id="view-products"><div class="section-intro"><div><h2>Snack & minuman</h2><p>Kelola daftar produk yang dapat ditambahkan ke rental aktif.</p></div><button class="button primary" id="add-product-open">＋ Tambah produk</button></div><div class="panel"><div class="table-wrap"><table><thead><tr><th>Nama produk</th><th>Harga jual</th><th>Stok tersedia</th><th>Status</th><th>Aksi</th></tr></thead><tbody id="product-table"></tbody></table></div></div></section>
    <section class="view" id="view-members"><div class="section-intro"><div><h2>Member</h2><p>Kelola member dan tentukan tier secara manual.</p></div><button class="button primary" id="add-member-open">＋ Tambah member</button></div><div class="panel"><div class="table-wrap"><table><thead><tr><th>Nama member</th><th>Nomor telepon</th><th>Tier</th><th>Diskon</th><th>Status</th><th>Aksi</th></tr></thead><tbody id="member-table"></tbody></table></div></div></section>
    <section class="view" id="view-history"><div class="section-intro"><div><h2>Riwayat penyewaan</h2><p>Daftar sesi yang telah selesai, termasuk durasi dan diskon member.</p></div></div><div class="panel report-filter"><label>Dari tanggal<input type="date" id="history-from"></label><label>Sampai tanggal<input type="date" id="history-to"></label><button class="button primary" id="run-history">Tampilkan riwayat</button></div><div class="panel"><div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Pelanggan</th><th>Unit</th><th>Durasi</th><th>Diskon</th><th>Rental</th><th>Snack</th><th>Total</th></tr></thead><tbody id="history-table"></tbody></table></div></div></section>
    <section class="view" id="view-reports"><div class="section-intro"><div><h2>Laporan keuangan</h2><p>Hitung pendapatan, biaya operasional, dan laba untuk rentang tanggal pilihan.</p></div></div><div class="panel report-filter"><label>Dari tanggal<input type="date" id="report-from"></label><label>Sampai tanggal<input type="date" id="report-to"></label><button class="button primary" id="run-report">Tampilkan laporan</button><button class="button secondary" id="add-expense-open">＋ Catat biaya</button></div><div id="report-output"></div></section>
    <section class="view" id="view-cashiers"><div class="section-intro"><div><h2>Pengguna kasir</h2><p>Buat akun kasir baru menggunakan tabel users yang sudah ada.</p></div><button class="button primary" id="add-cashier-open">＋ Tambah kasir</button></div><div class="panel"><div class="table-wrap"><table><thead><tr><th>Username</th><th>ID pengguna</th></tr></thead><tbody id="cashier-table"></tbody></table></div></div></section>
  </main>
</div>
<div class="modal-backdrop" id="modal-backdrop" hidden><section class="modal" role="dialog" aria-modal="true"><div class="modal-heading"><div><div class="eyebrow">RENTAL WORKSPACE</div><h2 id="modal-title">Mulai rental</h2></div><button class="icon-button" id="modal-close" aria-label="Tutup">×</button></div><div id="modal-body"></div></section></div>
<div class="toast" id="toast" role="status"></div>
<script src="assets/app.js"></script>
</body></html>
