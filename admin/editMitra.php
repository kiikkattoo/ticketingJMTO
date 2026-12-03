<?php
session_start();
require_once dirname(__FILE__) . '/../koneksi.php';

// ===== FUNGSI VALIDASI NPWP & NIB =====
function nomorAsal($digits) {
    if (preg_match('/^(\d)\1+$/', $digits)) return true;
    if (strpos('01234567890123456789', $digits) !== false) return true;
    if (strpos('98765432109876543210', $digits) !== false) return true;
    return false;
}

function validNPWP($npwp) {
    $d = preg_replace('/\D/', '', $npwp);
    return in_array(strlen($d), [15, 16]) && !nomorAsal($d);
}

function validNIB($nib) {
    $d = preg_replace('/\D/', '', $nib);
    return strlen($d) === 13 && !nomorAsal($d);
}

// ===== FUNGSI KOORDINAT OTOMATIS DARI LOKASI/ALAMAT =====
function cariKoordinatAlamat($alamat) {
    $alamat = trim($alamat);
    if ($alamat === '') {
        return ['lat' => null, 'lng' => null];
    }

    $url = "https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=id&q=" . urlencode($alamat);
    $opts = [
        "http" => [
            "method"  => "GET",
            "timeout" => 5,
            "header"  => "User-Agent: JMTOTicketing/1.0\r\n"
        ]
    ];

    $context  = stream_context_create($opts);
    $response = @file_get_contents($url, false, $context);

    if ($response !== false) {
        $json = json_decode($response, true);
        if (!empty($json[0]['lat']) && !empty($json[0]['lon'])) {
            return [
                'lat' => (float)$json[0]['lat'],
                'lng' => (float)$json[0]['lon']
            ];
        }
    }

    return ['lat' => null, 'lng' => null];
}

// Proteksi Halaman
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("Location: ../login.php");
    exit();
}

$kode_mitra_raw = trim($_GET['id'] ?? $_POST['id_mitra'] ?? '');
if ($kode_mitra_raw === '') {
    header("Location: daftarMitra.php");
    exit();
}
$kode_mitra = mysqli_real_escape_string($conn, $kode_mitra_raw);

$success_msg = "";
$error_msg   = "";

// Ambil data mitra saat ini
$q_mitra = mysqli_query($conn, "SELECT * FROM mitra WHERE kode_mitra = '$kode_mitra' LIMIT 1");
if (!$q_mitra || mysqli_num_rows($q_mitra) === 0) {
    header("Location: daftarMitra.php");
    exit();
}
$mitra = mysqli_fetch_assoc($q_mitra);

// Proses Simpan Perubahan (POST)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nama_mitra_raw     = trim($_POST["nama_mitra"] ?? "");
    $kategori_mitra_raw = trim($_POST["kategori_mitra"] ?? "");
    $lokasi_raw         = trim($_POST["lokasi"] ?? "");
    $no_telp_raw        = trim($_POST["no_telp"] ?? "");
    $email_raw          = trim($_POST["email"] ?? "");
    $masa_kontrak_raw   = trim($_POST["masa_kontrak"] ?? "");
    $status_mitra_raw   = trim($_POST["status_mitra"] ?? "Aktif");
    $status_akun_raw    = trim($_POST["status_akun"] ?? "Invitation");

    // Data PIC & Legal
    $nama_pic_raw  = trim($_POST["nama_pic"] ?? "");
    $jabatan_raw   = trim($_POST["jabatan"] ?? "");
    $email_pic_raw = trim($_POST["email_pic"] ?? "");
    $telp_pic_raw  = trim($_POST["telp_pic"] ?? "");
    $npwp_raw      = trim($_POST["npwp"] ?? "");
    $nib_raw       = trim($_POST["nib"] ?? "");

    if ($nama_mitra_raw === "") {
        $error_msg = "Nama Mitra wajib diisi!";
    } elseif ($npwp_raw !== "" && !validNPWP($npwp_raw)) {
        $error_msg = "Nomor NPWP tidak valid. Masukkan 15 atau 16 digit angka yang benar.";
    } elseif ($nib_raw !== "" && !validNIB($nib_raw)) {
        $error_msg = "Nomor NIB / Izin Usaha tidak valid. Masukkan 13 digit angka yang benar.";
    } else {
        // Handle Upload Logo Baru jika ada
        $logo_filename = $mitra['logo_mitra'] ?? null;
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $allowed_ext = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed_ext, true)) {
                $error_msg = "Format file logo harus JPG, JPEG, PNG, WEBP, atau GIF.";
            } else {
                $upload_dir = dirname(__FILE__) . "/../uploads/logo_mitra/";
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                $new_logo = preg_replace('/[^A-Za-z0-9_-]/', '', $kode_mitra_raw) . "_" . time() . "." . $ext;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_dir . $new_logo)) {
                    $logo_filename = $new_logo;
                }
            }
        }

        if ($error_msg === "") {
            // Update koordinat otomatis jika lokasi berubah atau koordinat lama masih kosong
            $lokasi_lama = trim((string)($mitra['alamat'] ?? ''));
            $lat_final   = (isset($mitra['latitude']) && $mitra['latitude'] !== null && $mitra['latitude'] !== '')
                ? (float)$mitra['latitude'] : null;
            $lng_final   = (isset($mitra['longitude']) && $mitra['longitude'] !== null && $mitra['longitude'] !== '')
                ? (float)$mitra['longitude'] : null;

            if ($lokasi_raw !== '' && ($lokasi_raw !== $lokasi_lama || $lat_final === null || $lng_final === null)) {
                $koordinat = cariKoordinatAlamat($lokasi_raw);
                if ($koordinat['lat'] !== null && $koordinat['lng'] !== null) {
                    $lat_final = $koordinat['lat'];
                    $lng_final = $koordinat['lng'];
                }
            }

            // Deteksi kolom yang tersedia di tabel mitra
            $existing_cols = [];
            $res_cols = mysqli_query($conn, "SHOW COLUMNS FROM mitra");
            if ($res_cols) {
                while ($col = mysqli_fetch_assoc($res_cols)) {
                    $existing_cols[] = $col['Field'];
                }
            }

            $kandidat_update = [
                'nama_mitra'     => $nama_mitra_raw,
                'kategori_mitra' => $kategori_mitra_raw,
                'alamat'         => $lokasi_raw,
                'latitude'       => $lat_final !== null ? (string)$lat_final : null,
                'longitude'      => $lng_final !== null ? (string)$lng_final : null,
                'telepon_mitra'  => $no_telp_raw,
                'email_mitra'    => $email_raw,
                'logo_mitra'     => $logo_filename,
                'masa_kontrak'   => $masa_kontrak_raw,
                'status_mitra'   => $status_mitra_raw,
                'status_akun'    => $status_akun_raw,
                'nama_pic'       => $nama_pic_raw,
                'jabatan_pic'    => $jabatan_raw,
                'email_pic'      => $email_pic_raw,
                'telepon_pic'    => $telp_pic_raw,
                'npwp'           => $npwp_raw,
                'nib'            => $nib_raw,
            ];

            $set_clauses = [];
            foreach ($kandidat_update as $kolom => $nilai) {
                if (in_array($kolom, $existing_cols, true)) {
                    if ($nilai === null) {
                        $set_clauses[] = "`$kolom` = NULL";
                    } else {
                        $val_esc = mysqli_real_escape_string($conn, $nilai);
                        $set_clauses[] = "`$kolom` = '$val_esc'";
                    }
                }
            }

            $sql_update = "UPDATE mitra SET " . implode(", ", $set_clauses) . " WHERE kode_mitra = '$kode_mitra'";
            if (mysqli_query($conn, $sql_update)) {
                $email_user_sync  = mysqli_real_escape_string($conn, $email_pic_raw !== "" ? $email_pic_raw : $email_raw);
                $nama_user_sync   = mysqli_real_escape_string($conn, $nama_mitra_raw);
                $status_user_sync = ($status_akun_raw === 'Accept') ? 'Active' : 'Inactive';

                $sql_sync_user = "UPDATE users 
                                  SET nama_user = '$nama_user_sync', 
                                      email = '$email_user_sync',
                                      status_user = '$status_user_sync'
                                  WHERE id_mitra = '$kode_mitra'";
                mysqli_query($conn, $sql_sync_user);

                $success_msg = "Perubahan data mitra <b>" . htmlspecialchars($nama_mitra_raw) . "</b> (" . htmlspecialchars($kode_mitra_raw) . ") berhasil disimpan!";
                $q_mitra = mysqli_query($conn, "SELECT * FROM mitra WHERE kode_mitra = '$kode_mitra' LIMIT 1");
                $mitra = mysqli_fetch_assoc($q_mitra);
            } else {
                $error_msg = "Gagal memperbarui data mitra: " . mysqli_error($conn);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Mitra - JMTO Ticketing</title>
    <link rel="stylesheet" href="../style.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .field-hint { display: block; margin-top: 6px; font-size: 12px; color: #64748b; }
        .field-hint.error { color: #dc2626; }
        .field-hint.ok { color: #16a34a; }
        input.invalid { border-color: #dc2626 !important; }
        input.valid { border-color: #16a34a !important; }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <!-- Sidebar Fixed -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <img src="../img/jasamarga-logo.png" alt="Logo Jasamarga" class="logo-img">
        </div>
        <nav class="sidebar-menu">
            <a href="dashboard.php" class="menu-item">
                <i class="fa-solid fa-border-all icon"></i> Dashboard
            </a>
            <div class="menu-group">
                <div class="menu-header" onclick="toggleDropdown(this)">
                    <i class="fa-regular fa-file-lines icon"></i> Laporan
                    <i class="fa-solid fa-chevron-down arrow"></i>
                </div>
                <div class="submenu">
                    <a href="detailTransaksi.php">Detail Transaksi</a>
                    <a href="daftarTransaksi.php">Daftar Transaksi</a>
                    <a href="rekapTransaksi.php">Rekap Transaksi</a>
                </div>
            </div>
            <div class="menu-group">
                <div class="menu-header" onclick="toggleDropdown(this)">
                    <i class="fa-solid fa-desktop icon"></i> Monitoring
                    <i class="fa-solid fa-chevron-down arrow"></i>
                </div>
                <div class="submenu">
                    <a href="cctv.php">CCTV</a>
                    <a href="monitoringArea.php">Perangkat Area</a>
                </div>
            </div>
            <div class="menu-group active">
                <div class="menu-header" onclick="toggleDropdown(this)">
                    <i class="fa-solid fa-briefcase icon"></i> Manajemen
                    <i class="fa-solid fa-chevron-down arrow"></i>
                </div>
                <div class="submenu">
                    <a href="daftarUser.php">User</a>
                    <a href="daftarRole.php">Role</a>
                    <a href="daftarMitra.php" class="sub-active">Mitra</a>
                    <a href="daftarPerangkat.php">Perangkat</a>
                    <a href="daftarVenue.php">Venue</a>
                    <a href="daftarArea.php">Area</a>
                </div>
            </div>
            <a href="../logout.php" class="menu-item logout">
                <i class="fa-solid fa-right-from-bracket icon"></i> Keluar
            </a>
        </nav>
    </aside>

    <!-- Area Konten Utama -->
    <main class="main-content">
        <header class="top-header">
            <p class="welcome-text">Manajemen</p>
            <h1 class="page-header-title">Edit Mitra</h1>
        </header>

        <div class="back-link-container">
            <a href="daftarMitra.php" class="btn-back">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>

        <?php if (!empty($error_msg)): ?>
            <div class="alert-error" style="max-width: 100%; margin-bottom: 20px;"><?= $error_msg; ?></div>
        <?php endif; ?>

        <?php if (!empty($success_msg)): ?>
            <div class="alert-success" style="max-width: 100%; margin-bottom: 20px;"><?= $success_msg; ?></div>
        <?php endif; ?>

        <form id="formEditMitra" action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) . '?id=' . urlencode($kode_mitra_raw); ?>" method="POST" enctype="multipart/form-data">
            <!-- 1. DATA MITRA -->
            <section class="form-card-container">
                <h3 class="form-section-title">Data Mitra</h3>

                <div class="form-group-custom">
                    <label for="nama_mitra">Nama Mitra</label>
                    <input type="text" id="nama_mitra" name="nama_mitra" value="<?= htmlspecialchars($mitra['nama_mitra'] ?? ''); ?>" placeholder="Masukkan nama mitra" required autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="id_mitra">ID Mitra</label>
                    <input type="text" id="id_mitra" name="id_mitra" value="<?= htmlspecialchars($mitra['kode_mitra'] ?? ''); ?>" readonly class="input-readonly">
                </div>

                <div class="form-group-custom">
                    <label for="kategori_mitra">Kategori Mitra</label>
                    <div class="select-wrapper">
                        <select id="kategori_mitra" name="kategori_mitra" required>
                            <?php $kat = $mitra['kategori_mitra'] ?? ''; ?>
                            <option value="Transportasi" <?= $kat === 'Transportasi' ? 'selected' : ''; ?>>Transportasi</option>
                            <option value="Wisata & Rekreasi" <?= $kat === 'Wisata & Rekreasi' ? 'selected' : ''; ?>>Wisata & Rekreasi</option>
                            <option value="Retail & F&B" <?= $kat === 'Retail & F&B' ? 'selected' : ''; ?>>Retail & F&B</option>
                        </select>
                    </div>
                </div>

                <div class="form-group-custom">
                    <label for="lokasi">Lokasi</label>
                    <input type="text" id="lokasi" name="lokasi" value="<?= htmlspecialchars($mitra['alamat'] ?? ''); ?>" placeholder="Contoh: Jl. Lodan Timur No. 7, Jakarta Utara" autocomplete="off">
                    <small class="field-hint">Tulis alamat lengkap beserta kota/kabupaten agar titik di peta Sebaran Mitra akurat.</small>
                </div>

                <div class="form-group-custom">
                    <label for="no_telp">Nomor Telepon</label>
                    <input type="text" id="no_telp" name="no_telp" value="<?= htmlspecialchars($mitra['telepon_mitra'] ?? ''); ?>" placeholder="Masukkan nomor telepon" autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($mitra['email_mitra'] ?? ''); ?>" placeholder="Masukkan email" autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="masa_kontrak">Masa Kontrak</label>
                    <input type="text" id="masa_kontrak" name="masa_kontrak" value="<?= htmlspecialchars($mitra['masa_kontrak'] ?? ''); ?>" placeholder="Contoh: 12/01/2025 - 12/01/2026" autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="status_mitra">Status Mitra</label>
                    <div class="select-wrapper">
                        <select id="status_mitra" name="status_mitra">
                            <?php $st_mitra = $mitra['status_mitra'] ?? 'Aktif'; ?>
                            <option value="Aktif" <?= $st_mitra === 'Aktif' ? 'selected' : ''; ?>>Aktif</option>
                            <option value="Pending" <?= $st_mitra === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="Nonaktif" <?= $st_mitra === 'Nonaktif' ? 'selected' : ''; ?>>Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div class="form-group-custom">
                    <label for="status_akun">Status Akun</label>
                    <div class="select-wrapper">
                        <select id="status_akun" name="status_akun">
                            <?php $st_akun = $mitra['status_akun'] ?? 'Invitation'; ?>
                            <option value="Accept" <?= $st_akun === 'Accept' ? 'selected' : ''; ?>>Accept</option>
                            <option value="Invitation" <?= $st_akun === 'Invitation' ? 'selected' : ''; ?>>Invitation</option>
                        </select>
                    </div>
                </div>

                <div class="form-group-custom">
                    <label for="logo">Logo</label>
                    <div class="file-upload-box">
                        <input type="file" id="logo" name="logo" class="file-input" accept="image/*" onchange="document.getElementById('logoFileName').textContent = this.files[0] ? this.files[0].name : ''">
                        <button type="button" class="btn-upload-fake" onclick="document.getElementById('logo').click()">Pilih Gambar</button>
                        <span id="logoFileName" style="font-size: 12px; color: #64748b; margin-left: 10px;">
                            <?= !empty($mitra['logo_mitra']) ? htmlspecialchars($mitra['logo_mitra']) : ''; ?>
                        </span>
                    </div>
                </div>
            </section>

            <!-- 2. DATA PIC -->
            <section class="form-card-container">
                <h3 class="form-section-title">Data PIC</h3>

                <div class="form-group-custom">
                    <label for="nama_pic">Nama PIC</label>
                    <input type="text" id="nama_pic" name="nama_pic" value="<?= htmlspecialchars($mitra['nama_pic'] ?? ''); ?>" placeholder="Masukkan nama PIC" autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="jabatan">Jabatan</label>
                    <input type="text" id="jabatan" name="jabatan" value="<?= htmlspecialchars($mitra['jabatan_pic'] ?? ''); ?>" placeholder="Masukkan jabatan" autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="email_pic">Email PIC</label>
                    <input type="email" id="email_pic" name="email_pic" value="<?= htmlspecialchars($mitra['email_pic'] ?? ''); ?>" placeholder="Masukkan email PIC" autocomplete="off">
                </div>

                <div class="form-group-custom">
                    <label for="telp_pic">Nomor Telepon</label>
                    <input type="text" id="telp_pic" name="telp_pic" value="<?= htmlspecialchars($mitra['telepon_pic'] ?? ''); ?>" placeholder="Masukkan nomor telepon PIC" autocomplete="off">
                </div>
            </section>

            <!-- 3. DATA LEGAL -->
            <section class="form-card-container">
                <h3 class="form-section-title">Data Legal</h3>

                <div class="form-group-custom">
                    <label for="npwp">NPWP</label>
                    <input type="text" id="npwp" name="npwp" value="<?= htmlspecialchars($mitra['npwp'] ?? ''); ?>" placeholder="Masukkan NPWP" autocomplete="off" inputmode="numeric" maxlength="20">
                    <small class="field-hint" id="npwp_hint">Masukkan nomor NPWP dengan benar (15 atau 16 digit).</small>
                </div>

                <div class="form-group-custom">
                    <label for="nib">NIB / Izin Usaha</label>
                    <input type="text" id="nib" name="nib" value="<?= htmlspecialchars($mitra['nib'] ?? ''); ?>" placeholder="Masukkan NIB / Izin Usaha" autocomplete="off" inputmode="numeric" maxlength="13">
                    <small class="field-hint" id="nib_hint">Masukkan nomor izin usaha (NIB) dengan benar (13 digit).</small>
                </div>
            </section>

            <!-- Tombol Action -->
            <div class="form-footer-buttons" style="margin-top: 25px; margin-bottom: 40px;">
                <a href="daftarMitra.php" class="btn-cancel">Cancel</a>
                <button type="submit" class="btn-submit">Simpan Perubahan</button>
            </div>
        </form>
    </main>
</div>

<script>
function toggleDropdown(element) {
    element.parentElement.classList.toggle('active');
}

function nomorAsal(d) {
    if (/^(\d)\1+$/.test(d)) return true;
    if ('01234567890123456789'.includes(d)) return true;
    if ('98765432109876543210'.includes(d)) return true;
    return false;
}

function setupValidasi(inputId, hintId, panjangValid, bolehPemisah, pesanKosong, pesanSalah, pesanBenar) {
    const input = document.getElementById(inputId);
    const hint  = document.getElementById(hintId);
    if (!input || !hint) return;

    function cekNilai() {
        input.value = input.value.replace(bolehPemisah ? /[^0-9.\-]/g : /[^0-9]/g, '');
        const d = input.value.replace(/\D/g, '');
        input.classList.remove('valid', 'invalid');
        hint.classList.remove('error', 'ok');

        if (d.length === 0) {
            hint.textContent = pesanKosong;
        } else if (!panjangValid.includes(d.length) || nomorAsal(d)) {
            hint.textContent = pesanSalah;
            hint.classList.add('error');
            input.classList.add('invalid');
        } else {
            hint.textContent = pesanBenar;
            hint.classList.add('ok');
            input.classList.add('valid');
        }
    }

    input.addEventListener('input', cekNilai);
    if (input.value.trim() !== '') cekNilai();
}

setupValidasi('npwp', 'npwp_hint', [15, 16], true,
    'Masukkan nomor NPWP dengan benar (15 atau 16 digit).',
    'Nomor NPWP belum benar. Masukkan 15 atau 16 digit angka yang valid.',
    'Format NPWP sesuai.');

setupValidasi('nib', 'nib_hint', [13], false,
    'Masukkan nomor izin usaha (NIB) dengan benar (13 digit).',
    'Nomor NIB belum benar. Masukkan 13 digit angka yang valid.',
    'Format NIB sesuai.');

document.getElementById('formEditMitra').addEventListener('submit', function (e) {
    if (document.querySelector('#formEditMitra input.invalid')) {
        e.preventDefault();
        alert('Periksa kembali format NPWP atau NIB sebelum menyimpan.');
    }
});
</script>
</body>
</html>