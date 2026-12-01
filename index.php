<?php
session_start();

// ==================== 1. KONEKSI & AUTO-SETUP DATABASE ====================
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_vending_machine";

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    die("<h3 style='font-family:sans-serif;color:#b91c1c;padding:20px;'>
        Gagal konek ke MySQL ($db). Pastikan MySQL di XAMPP menyala dan database <b>$db</b> sudah dibuat di phpMyAdmin.<br>
        Error: " . mysqli_connect_error() . "</h3>");
}

// Buat tabel otomatis jika belum ada
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS produk (
    kode VARCHAR(10) PRIMARY KEY,
    nama VARCHAR(50) NOT NULL,
    harga INT NOT NULL,
    stok INT NOT NULL
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS keuangan (
    id INT PRIMARY KEY,
    saldo_admin INT NOT NULL DEFAULT 0,
    saldo_mesin INT NOT NULL DEFAULT 50000,
    pin_admin VARCHAR(10) NOT NULL DEFAULT '1234'
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_produk VARCHAR(10),
    nama_produk VARCHAR(50),
    harga INT,
    uang_bayar INT,
    kembalian INT,
    waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Isi data awal produk jika tabel kosong
$cek_prod = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS jml FROM produk"));
if ((int)$cek_prod['jml'] === 0) {
    mysqli_query($conn, "INSERT INTO produk (kode, nama, harga, stok) VALUES
        ('A1', 'INDOMIE', 4000, 10),
        ('A2', 'ONIGIRI', 8000, 8),
        ('A3', 'SANDWICH', 10000, 6),
        ('B1', 'LAYS', 9000, 7),
        ('B2', 'CHEETOS', 7000, 9),
        ('B3', 'NABATI', 5000, 12),
        ('C1', 'MILO', 6000, 10),
        ('C2', 'TEH', 4000, 15),
        ('C3', 'AIR', 3000, 20)
    ");
}

// Isi data awal keuangan jika tabel kosong
$cek_keu = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS jml FROM keuangan"));
if ((int)$cek_keu['jml'] === 0) {
    mysqli_query($conn, "INSERT INTO keuangan (id, saldo_admin, saldo_mesin, pin_admin) VALUES (1, 0, 50000, '1234')");
}

// Helper cari gambar di folder img/ (mengabaikan huruf besar/kecil & spasi)
function cari_gambar_produk($nama_produk) {
    $target = strtolower(preg_replace('/[^a-z0-9]/i', '', $nama_produk));
    $files = glob(__DIR__ . '/img/*.{png,PNG,jpg,JPG,jpeg,JPEG,webp,WEBP}', GLOB_BRACE);
    if ($files) {
        foreach ($files as $file) {
            $basename = pathinfo($file, PATHINFO_FILENAME);
            $clean = strtolower(preg_replace('/[^a-z0-9]/i', '', $basename));
            if ($clean === $target) {
                return 'img/' . basename($file);
            }
        }
    }
    return '';
}

function rp($angka) {
    return "Rp " . number_format((int)$angka, 0, ',', '.');
}

$keuangan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM keuangan WHERE id = 1"));
$pesan_layar = "SELAMAT DATANG,<br>APAKAH ANDA TERTARIK<br>MEMBELI SESUATU :)";
$tipe_pesan = "";
$barang_keluar = null;
$info_kembalian = 0;

// ==================== 2. LOGIKA PEMBELI ====================
if (isset($_POST['beli'])) {
    $kode = strtoupper(trim($_POST['kode_produk']));
    $uang_bayar = (int)$_POST['uang_bayar'];

    $stmt = mysqli_prepare($conn, "SELECT * FROM produk WHERE kode = ?");
    mysqli_stmt_bind_param($stmt, "s", $kode);
    mysqli_stmt_execute($stmt);
    $item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$item) {
        $pesan_layar = "KODE '$kode' TIDAK DITEMUKAN!";
        $tipe_pesan = "error";
    } elseif ($item['stok'] <= 0) {
        $pesan_layar = "DITOLAK! STOK<br>{$item['nama']} HABIS.";
        $tipe_pesan = "error";
    } elseif ($uang_bayar < $item['harga']) {
        $kurang = rp($item['harga'] - $uang_bayar);
        $pesan_layar = "DITOLAK! UANG KURANG<br>$kurang.<br>UANG DIKEMBALIKAN.";
        $tipe_pesan = "error";
    } else {
        $kembalian = $uang_bayar - $item['harga'];
        if ($kembalian > $keuangan['saldo_mesin']) {
            $pesan_layar = "DIBATALKAN! KAS<br>KEMBALIAN MESIN KURANG.";
            $tipe_pesan = "error";
        } else {
            $stok_baru = $item['stok'] - 1;
            $saldo_admin_baru = $keuangan['saldo_admin'] + $item['harga'];
            $saldo_mesin_baru = $keuangan['saldo_mesin'] + $item['harga'] - $kembalian;

            mysqli_query($conn, "UPDATE produk SET stok = $stok_baru WHERE kode = '{$item['kode']}'");
            mysqli_query($conn, "UPDATE keuangan SET saldo_admin = $saldo_admin_baru, saldo_mesin = $saldo_mesin_baru WHERE id = 1");

            $ins = mysqli_prepare($conn, "INSERT INTO transaksi (kode_produk, nama_produk, harga, uang_bayar, kembalian) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, "ssiii", $item['kode'], $item['nama'], $item['harga'], $uang_bayar, $kembalian);
            mysqli_stmt_execute($ins);

            $pesan_layar = "BERHASIL!<br>AMBIL {$item['nama']}<br>KEMBALI: " . rp($kembalian);
            $tipe_pesan = "success";
            $barang_keluar = $item['nama'];
            $info_kembalian = $kembalian;
            $keuangan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM keuangan WHERE id = 1"));
        }
    }
}

// ==================== 3. LOGIKA ADMIN ====================
if (isset($_POST['login_admin'])) {
    if (trim($_POST['pin']) === $keuangan['pin_admin']) {
        $_SESSION['is_admin'] = true;
    } else {
        $pesan_layar = "PIN ADMIN SALAH!<br>AKSES DITOLAK.";
        $tipe_pesan = "error";
    }
}

if (isset($_GET['logout_admin'])) {
    unset($_SESSION['is_admin']);
    header("Location: index.php");
    exit;
}

if (!empty($_SESSION['is_admin'])) {
    if (isset($_POST['tambah_produk'])) {
        $kode_b = strtoupper(trim($_POST['kode']));
        $nama_b = strtoupper(trim($_POST['nama']));
        $harga_b = (int)$_POST['harga'];
        $stok_b = (int)$_POST['stok'];
        if ($kode_b !== '' && $nama_b !== '' && $harga_b >= 0 && $stok_b >= 0) {
            $stmt = mysqli_prepare($conn, "INSERT INTO produk (kode, nama, harga, stok) VALUES (?, ?, ?, ?)
                                          ON DUPLICATE KEY UPDATE nama = VALUES(nama), harga = VALUES(harga), stok = VALUES(stok)");
            mysqli_stmt_bind_param($stmt, "ssii", $kode_b, $nama_b, $harga_b, $stok_b);
            mysqli_stmt_execute($stmt);
        }
        header("Location: index.php");
        exit;
    }

    if (isset($_GET['hapus'])) {
        $kode_h = trim($_GET['hapus']);
        $stmt = mysqli_prepare($conn, "DELETE FROM produk WHERE kode = ?");
        mysqli_stmt_bind_param($stmt, "s", $kode_h);
        mysqli_stmt_execute($stmt);
        header("Location: index.php");
        exit;
    }

    if (isset($_POST['update_produk'])) {
        $kode_e = trim($_POST['kode_edit']);
        $harga_e = (int)$_POST['harga_edit'];
        $stok_e = (int)$_POST['stok_edit'];
        if ($harga_e >= 0 && $stok_e >= 0) {
            $stmt = mysqli_prepare($conn, "UPDATE produk SET harga = ?, stok = ? WHERE kode = ?");
            mysqli_stmt_bind_param($stmt, "iis", $harga_e, $stok_e, $kode_e);
            mysqli_stmt_execute($stmt);
        }
        header("Location: index.php");
        exit;
    }

    if (isset($_POST['tambah_kas'])) {
        $tambah = (int)$_POST['nominal_kas'];
        if ($tambah > 0) {
            mysqli_query($conn, "UPDATE keuangan SET saldo_mesin = saldo_mesin + $tambah WHERE id = 1");
        }
        header("Location: index.php");
        exit;
    }

    if (isset($_POST['tarik_saldo'])) {
        mysqli_query($conn, "UPDATE keuangan SET saldo_admin = 0 WHERE id = 1");
        header("Location: index.php");
        exit;
    }
}

$produk_list = mysqli_query($conn, "SELECT * FROM produk ORDER BY kode ASC");
$produk_rows = [];
while ($r = mysqli_fetch_assoc($produk_list)) {
    $produk_rows[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vending Machine</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Arial, sans-serif; }
        body {
            margin: 0;
            padding: 24px 12px;
            background: #0f172a;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .machine-box {
            display: flex;
            width: 840px;
            max-width: 100%;
            background: #f1f5f9;
            border: 4px solid #334155;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 20px 45px rgba(0,0,0,0.5);
        }
        .left-panel {
            flex: 2.3;
            padding: 20px;
            border-right: 4px solid #334155;
            background: #e2e8f0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .grid-produk {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            background: #1e293b;
            padding: 16px;
            border-radius: 10px;
        }
        .slot {
            background: #ffffff;
            border: 2px solid #94a3b8;
            border-radius: 8px;
            padding: 10px 8px;
            text-align: center;
            cursor: pointer;
            position: relative;
            transition: transform 0.12s, border-color 0.12s;
        }
        .slot:hover {
            transform: translateY(-2px);
            border-color: #2563eb;
        }
        .slot.habis {
            opacity: 0.55;
            background: #fee2e2;
        }
        .kode-badge {
            position: absolute;
            top: 6px;
            left: 6px;
            background: #0f172a;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
        }
        .slot img {
            width: 66px;
            height: 66px;
            object-fit: contain;
            margin-top: 14px;
        }
        .nama-prod { font-weight: 800; font-size: 14px; margin-top: 6px; color: #0f172a; }
        .harga-prod { font-weight: 700; font-size: 13px; color: #2563eb; margin-top: 2px; }
        .stok-prod { font-size: 11px; color: #475569; margin-top: 2px; }

        .push-area {
            margin-top: 18px;
            height: 76px;
            background: #334155;
            border: 3px solid #0f172a;
            border-radius: 8px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #e2e8f0;
            font-weight: 800;
            letter-spacing: 3px;
            font-size: 18px;
        }
        .dropped-tag {
            margin-top: 4px;
            background: #22c55e;
            color: #052e16;
            font-size: 12px;
            letter-spacing: 0.3px;
            padding: 3px 12px;
            border-radius: 999px;
        }

        .right-panel {
            flex: 1;
            padding: 18px 14px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: #f8fafc;
        }
        .screen {
            background: #064e3b;
            color: #a7f3d0;
            border: 3px solid #1e293b;
            border-radius: 6px;
            padding: 12px 8px;
            min-height: 110px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.4;
        }
        .screen.error { background: #7f1d1d; color: #fecaca; }
        .screen.success { background: #14532d; color: #bbf7d0; }

        .form-beli { display: flex; flex-direction: column; gap: 10px; margin-top: 14px; }
        .form-beli label { font-size: 11px; font-weight: 700; color: #334155; }
        .form-beli input {
            width: 100%;
            padding: 8px;
            border: 2px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
        }
        .btn-primary {
            background: #2563eb;
            color: #fff;
            border: none;
            padding: 10px;
            border-radius: 6px;
            font-weight: 800;
            cursor: pointer;
        }
        .btn-primary:hover { background: #1d4ed8; }

        .admin-trigger {
            margin-top: 18px;
            padding-top: 12px;
            border-top: 2px dashed #cbd5e1;
        }
        .btn-admin {
            background: #fff;
            color: #0f172a;
            border: 2px solid #334155;
            padding: 8px 10px;
            border-radius: 6px;
            font-weight: 800;
            font-size: 12px;
            cursor: pointer;
        }
        .btn-admin:hover { background: #334155; color: #fff; }

        .legs {
            display: flex;
            justify-content: space-between;
            width: 840px;
            max-width: 100%;
        }
        .leg {
            width: 120px;
            height: 22px;
            background: #334155;
            border-radius: 0 0 8px 8px;
        }

        .admin-box {
            width: 840px;
            max-width: 100%;
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            margin-top: 22px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.35);
        }
        .kas-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 18px; }
        .kas-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px; }
        .kas-nominal { font-size: 20px; font-weight: 800; margin: 6px 0 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: left; }
        th { background: #f1f5f9; }
        .row-form { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
        .row-form input { padding: 6px 8px; border: 1px solid #94a3b8; border-radius: 5px; }
        .btn-s { padding: 6px 10px; border: none; border-radius: 5px; color: #fff; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 12px; }
        .g { background: #16a34a; }
        .b { background: #2563eb; }
        .r { background: #dc2626; }
    </style>
</head>
<body>

<div class="machine-box">
    <div class="left-panel">
        <div class="grid-produk">
            <?php foreach ($produk_rows as $p):
                $img_src = cari_gambar_produk($p['nama']);
            ?>
                <div class="slot <?= $p['stok'] <= 0 ? 'habis' : '' ?>" onclick="pilihKode('<?= htmlspecialchars($p['kode']) ?>')">
                    <span class="kode-badge"><?= htmlspecialchars($p['kode']) ?></span>
                    <?php if ($img_src !== ''): ?>
                        <img src="<?= htmlspecialchars($img_src) ?>" alt="<?= htmlspecialchars($p['nama']) ?>">
                    <?php else: ?>
                        <div style="height:66px;margin-top:14px;display:flex;align-items:center;justify-content:center;font-size:11px;color:#64748b;">No Image</div>
                    <?php endif; ?>
                    <div class="nama-prod"><?= htmlspecialchars($p['nama']) ?></div>
                    <div class="harga-prod"><?= rp($p['harga']) ?></div>
                    <div class="stok-prod">Stok: <?= $p['stok'] > 0 ? $p['stok'] : 'HABIS' ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="push-area">
            <span>PUSH</span>
            <?php if ($barang_keluar): ?>
                <span class="dropped-tag"><?= htmlspecialchars($barang_keluar) ?> | Kembali: <?= rp($info_kembalian) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="right-panel">
        <div>
            <div class="screen <?= $tipe_pesan ?>"><?= $pesan_layar ?></div>

            <form method="POST" class="form-beli">
                <div>
                    <label>KODE PRODUK</label>
                    <input type="text" name="kode_produk" id="kode_produk" placeholder="Klik produk / A1" required>
                </div>
                <div>
                    <label>NOMINAL UANG (RP)</label>
                    <input type="number" name="uang_bayar" placeholder="Contoh: 10000" min="100" required>
                </div>
                <button type="submit" name="beli" class="btn-primary">BELI</button>
            </form>
        </div>

        <div class="admin-trigger">
            <?php if (empty($_SESSION['is_admin'])): ?>
                <form method="POST" style="display:flex;gap:6px;">
                    <input type="password" name="pin" placeholder="PIN (1234)" required style="width:55%;padding:7px;border:1px solid #94a3b8;border-radius:6px;">
                    <button type="submit" name="login_admin" class="btn-admin" style="width:45%;">ADMIN</button>
                </form>
            <?php else: ?>
                <a href="?logout_admin=1" class="btn-admin" style="display:block;text-align:center;text-decoration:none;color:#dc2626;">KELUAR ADMIN</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="legs">
    <div class="leg"></div>
    <div class="leg"></div>
</div>

<?php if (!empty($_SESSION['is_admin'])):
    $riwayat = mysqli_query($conn, "SELECT * FROM transaksi ORDER BY id DESC LIMIT 5");
?>
<div class="admin-box">
    <h3 style="margin-top:0;">Menu Admin (Database Localhost)</h3>

    <div class="kas-grid">
        <div class="kas-card">
            <div style="font-size:12px;font-weight:700;color:#475569;">SALDO ADMIN (HASIL PENJUALAN)</div>
            <div class="kas-nominal" style="color:#16a34a;"><?= rp($keuangan['saldo_admin']) ?></div>
            <form method="POST">
                <button type="submit" name="tarik_saldo" class="btn-s b" onclick="return confirm('Tarik saldo penjualan & reset ke Rp 0?')">Tarik Saldo Admin</button>
            </form>
        </div>
        <div class="kas-card">
            <div style="font-size:12px;font-weight:700;color:#475569;">KAS KEMBALIAN MESIN</div>
            <div class="kas-nominal"><?= rp($keuangan['saldo_mesin']) ?></div>
            <form method="POST" class="row-form">
                <input type="number" name="nominal_kas" placeholder="Nominal (Rp)" min="500" required style="width:130px;">
                <button type="submit" name="tambah_kas" class="btn-s g">+ Kas</button>
            </form>
        </div>
    </div>

    <strong>Tambah Produk</strong>
    <form method="POST" class="row-form">
        <input type="text" name="kode" placeholder="Kode (D1)" required style="width:90px;">
        <input type="text" name="nama" placeholder="Nama" required style="width:150px;">
        <input type="number" name="harga" placeholder="Harga" min="0" required style="width:110px;">
        <input type="number" name="stok" placeholder="Stok" min="0" required style="width:80px;">
        <button type="submit" name="tambah_produk" class="btn-s g">Simpan Produk</button>
    </form>

    <strong style="display:block;margin-top:16px;">Atur Harga & Stok</strong>
    <table>
        <thead>
            <tr><th>Kode</th><th>Produk</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr>
        </thead>
        <tbody>
            <?php foreach ($produk_rows as $p): ?>
            <tr>
                <form method="POST">
                    <td><?= htmlspecialchars($p['kode']) ?><input type="hidden" name="kode_edit" value="<?= htmlspecialchars($p['kode']) ?>"></td>
                    <td><?= htmlspecialchars($p['nama']) ?></td>
                    <td><input type="number" name="harga_edit" value="<?= (int)$p['harga'] ?>" min="0" style="width:100px;padding:4px;"></td>
                    <td><input type="number" name="stok_edit" value="<?= (int)$p['stok'] ?>" min="0" style="width:70px;padding:4px;"></td>
                    <td>
                        <button type="submit" name="update_produk" class="btn-s b">Update</button>
                        <a href="?hapus=<?= urlencode($p['kode']) ?>" class="btn-s r" onclick="return confirm('Hapus produk?')">Hapus</a>
                    </td>
                </form>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <strong style="display:block;margin-top:16px;">5 Transaksi Terakhir</strong>
    <table>
        <thead>
            <tr><th>Waktu</th><th>Produk</th><th>Harga</th><th>Bayar</th><th>Kembalian</th></tr>
        </thead>
        <tbody>
            <?php while ($t = mysqli_fetch_assoc($riwayat)): ?>
            <tr>
                <td><?= htmlspecialchars($t['waktu']) ?></td>
                <td><?= htmlspecialchars($t['kode_produk'] . ' - ' . $t['nama_produk']) ?></td>
                <td><?= rp($t['harga']) ?></td>
                <td><?= rp($t['uang_bayar']) ?></td>
                <td><?= rp($t['kembalian']) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<script>
function pilihKode(kode) {
    document.getElementById('kode_produk').value = kode;
}
</script>
</body>
</html>