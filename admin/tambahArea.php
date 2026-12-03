<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
require_once '../koneksi.php';

// Proteksi Halaman
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("Location: ../login.php");
    exit();
}

// Deteksi kolom dinamis pada tabel area_lokasi agar kompatibel dengan struktur database
$area_cols = [];
$res_acols = mysqli_query($conn, "SHOW COLUMNS FROM area_lokasi");
if ($res_acols) {
    while ($c = mysqli_fetch_assoc($res_acols)) {
        $area_cols[] = $c['Field'];
    }
}

$has_kode_area  = in_array('kode_area', $area_cols, true);
$has_kode_mitra = in_array('kode_mitra', $area_cols, true);
$has_id_mitra   = in_array('id_mitra', $area_cols, true);
$has_nama_gate  = in_array('nama_gate', $area_cols, true);
$has_wilayah    = in_array('wilayah_kota', $area_cols, true) || in_array('kota', $area_cols, true) || in_array('wilayah', $area_cols, true) || in_array('alamat', $area_cols, true);
$col_wilayah    = in_array('wilayah_kota', $area_cols, true) ? 'wilayah_kota'
                : (in_array('kota', $area_cols, true) ? 'kota'
                : (in_array('wilayah', $area_cols, true) ? 'wilayah'
                : (in_array('alamat', $area_cols, true) ? 'alamat' : '')));
$has_status     = in_array('status_area', $area_cols, true);

// Deteksi kolom id pada tabel mitra
$mitra_cols = [];
$res_mcols = mysqli_query($conn, "SHOW COLUMNS FROM mitra");
if ($res_mcols) {
    while ($c = mysqli_fetch_assoc($res_mcols)) {
        $mitra_cols[] = $c['Field'];
    }
}
$has_mitra_id = in_array('id_mitra', $mitra_cols, true);

$pesan_error = '';

// Cek apakah sedang mode edit (?id=...)
$edit_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$data_edit = null;

if ($edit_id > 0) {
    $q_edit = mysqli_query($conn, "SELECT * FROM area_lokasi WHERE id_area = $edit_id LIMIT 1");
    if ($q_edit && ($row_e = mysqli_fetch_assoc($q_edit))) {
        $data_edit = $row_e;
    } else {
        header("Location: daftarArea.php");
        exit();
    }
}

// Hitung kode area otomatis berikutnya (AR-001, AR-002, ...)
$q_next = mysqli_query($conn, "SELECT COALESCE(MAX(id_area), 0) + 1 AS next_num FROM area_lokasi");
$next_num = ($q_next && ($rn = mysqli_fetch_assoc($q_next))) ? (int)$rn['next_num'] : 1;
$default_kode_area = 'AR-' . str_pad((string)$next_num, 3, '0', STR_PAD_LEFT);

// Nilai awal form
$val_id_area     = $data_edit ? (int)$data_edit['id_area'] : 0;
$val_kode_area   = ($data_edit && !empty($data_edit['kode_area']))
                   ? $data_edit['kode_area']
                   : ($data_edit ? ('AR-' . str_pad((string)$edit_id, 3, '0', STR_PAD_LEFT)) : $default_kode_area);
$val_kode_mitra  = ($data_edit && isset($data_edit['kode_mitra'])) ? (string)$data_edit['kode_mitra'] : '';
$val_nama_area   = ($data_edit && isset($data_edit['nama_area'])) ? (string)$data_edit['nama_area'] : '';
$val_nama_lokasi = ($data_edit && isset($data_edit['nama_lokasi'])) ? (string)$data_edit['nama_lokasi'] : '';
$val_nama_gate   = ($data_edit && isset($data_edit['nama_gate'])) ? (string)$data_edit['nama_gate'] : '';
$val_wilayah     = ($data_edit && $col_wilayah !== '' && isset($data_edit[$col_wilayah])) ? (string)$data_edit[$col_wilayah] : '';
$raw_stat_edit   = ($data_edit && isset($data_edit['status_area'])) ? strtolower(trim((string)$data_edit['status_area'])) : 'aktif';
$val_status_area = in_array($raw_stat_edit, ['nonaktif', 'nonactive', '0', 'tidak aktif'], true) ? 'Nonaktif' : 'Aktif';

// Proses simpan data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $val_id_area     = (int)($_POST['id_area'] ?? 0);
    $val_kode_area   = trim($_POST['kode_area'] ?? $default_kode_area);
    $val_kode_mitra  = trim($_POST['kode_mitra'] ?? '');
    $val_nama_area   = trim($_POST['nama_area'] ?? '');
    $val_nama_lokasi = trim($_POST['nama_lokasi'] ?? '');
    $val_nama_gate   = trim($_POST['nama_gate'] ?? '');
    $val_wilayah     = trim($_POST['wilayah_kota'] ?? '');
    $val_status_area = (($_POST['status_area'] ?? 'Aktif') === 'Nonaktif') ? 'Nonaktif' : 'Aktif';

    if ($val_nama_area === '' || $val_nama_lokasi === '') {
        $pesan_error = 'Nama Area dan Nama Lokasi wajib diisi.';
    } else {
        if ($val_kode_area === '') {
            $val_kode_area = $default_kode_area;
        }

        // Ambil id_mitra jika tersedia di tabel mitra
        $id_mitra_val = null;
        if ($val_kode_mitra !== '' && $has_mitra_id) {
            $km_esc = mysqli_real_escape_string($conn, $val_kode_mitra);
            $q_m = mysqli_query($conn, "SELECT id_mitra FROM mitra WHERE kode_mitra = '$km_esc' LIMIT 1");
            if ($q_m && ($row_m = mysqli_fetch_assoc($q_m))) {
                $id_mitra_val = (int)$row_m['id_mitra'];
            }
        }

        $ka_esc     = mysqli_real_escape_string($conn, $val_kode_area);
        $area_esc   = mysqli_real_escape_string($conn, $val_nama_area);
        $lokasi_esc = mysqli_real_escape_string($conn, $val_nama_lokasi);
        $gate_esc   = mysqli_real_escape_string($conn, $val_nama_gate);
        $wil_esc    = mysqli_real_escape_string($conn, $val_wilayah);
        $km_sql     = $val_kode_mitra !== '' ? "'" . mysqli_real_escape_string($conn, $val_kode_mitra) . "'" : "NULL";
        $idm_sql    = $id_mitra_val !== null ? (string)$id_mitra_val : "NULL";
        $stat_esc   = mysqli_real_escape_string($conn, $val_status_area);

        if ($val_id_area > 0) {
            $sets = [
                "nama_area = '$area_esc'",
                "nama_lokasi = '$lokasi_esc'"
            ];
            if ($has_kode_area)  $sets[] = "kode_area = '$ka_esc'";
            if ($has_kode_mitra) $sets[] = "kode_mitra = $km_sql";
            if ($has_id_mitra)   $sets[] = "id_mitra = $idm_sql";
            if ($has_nama_gate)  $sets[] = "nama_gate = '$gate_esc'";
            if ($has_wilayah && $col_wilayah !== '') $sets[] = "$col_wilayah = '$wil_esc'";
            if ($has_status)     $sets[] = "status_area = '$stat_esc'";

            $sql_save = "UPDATE area_lokasi SET " . implode(", ", $sets) . " WHERE id_area = $val_id_area";
            if (mysqli_query($conn, $sql_save)) {
                header("Location: daftarArea.php?status=updated");
                exit();
            } else {
                $pesan_error = 'Gagal memperbarui area: ' . mysqli_error($conn);
            }
        } else {
            $cols = ["nama_area", "nama_lokasi"];
            $vals = ["'$area_esc'", "'$lokasi_esc'"];

            if ($has_kode_area)  { $cols[] = "kode_area";   $vals[] = "'$ka_esc'"; }
            if ($has_kode_mitra) { $cols[] = "kode_mitra";  $vals[] = $km_sql; }
            if ($has_id_mitra)   { $cols[] = "id_mitra";    $vals[] = $idm_sql; }
            if ($has_nama_gate)  { $cols[] = "nama_gate";   $vals[] = "'$gate_esc'"; }
            if ($has_wilayah && $col_wilayah !== '') { $cols[] = $col_wilayah; $vals[] = "'$wil_esc'"; }
            if ($has_status)     { $cols[] = "status_area"; $vals[] = "'$stat_esc'"; }

            $sql_save = "INSERT INTO area_lokasi (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $vals) . ")";
            if (mysqli_query($conn, $sql_save)) {
                header("Location: daftarArea.php?status=created");
                exit();
            } else {
                $pesan_error = 'Gagal menambahkan area: ' . mysqli_error($conn);
            }
        }
    }
}

// Ambil daftar mitra
$list_mitra = [];
$res_mitra = mysqli_query($conn, "SELECT kode_mitra, nama_mitra FROM mitra WHERE status_mitra = 'Aktif' OR status_mitra IS NULL ORDER BY nama_mitra ASC");
if ($res_mitra) {
    while ($m = mysqli_fetch_assoc($res_mitra)) {
        $list_mitra[] = $m;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $val_id_area > 0 ? 'Edit Area' : 'Tambah Area Baru'; ?> - JMTO Ticketing</title>
    <link rel="stylesheet" href="../style.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .page-top-head {
            margin-bottom: 22px;
        }
        .page-top-head .breadcrumb-label {
            margin: 0 0 4px 0;
            font-size: 13px;
            color: #64748b;
        }
        .page-top-head .main-page-title {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
        }

        .form-page-card {
            background: #ffffff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 28px 30px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
        }

        .form-stack-group {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .form-field-block {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-field-block label.field-label {
            font-size: 13px;
            font-weight: 500;
            color: #1e293b;
        }

        .form-field-block input[type="text"],
        .form-field-block select {
            width: 100%;
            height: 44px;
            padding: 0 14px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            color: #0f172a;
            background: #ffffff;
            box-sizing: border-box;
            transition: border-color 0.15s ease;
        }

        .form-field-block input[type="text"]:focus,
        .form-field-block select:focus {
            outline: none;
            border-color: #0b4a8b;
        }

        .form-field-block input[readonly] {
            background: #e5e7eb;
            color: #6b7280;
            border-color: #d1d5db;
            cursor: not-allowed;
        }

        .status-radio-row {
            display: flex;
            align-items: center;
            gap: 120px;
            flex-wrap: wrap;
            padding-top: 2px;
        }
        @media (max-width: 600px) {
            .status-radio-row {
                gap: 28px;
            }
        }

        .status-choice-item {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 400;
            color: #1e293b;
            user-select: none;
        }

        .status-choice-item input[type="radio"] {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .custom-box-indicator {
            width: 16px;
            height: 16px;
            border: 1.5px solid #334155;
            border-radius: 3px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #ffffff;
            transition: all 0.15s ease;
        }

        .status-choice-item input[type="radio"]:checked + .custom-box-indicator {
            background: #0b4a8b;
            border-color: #0b4a8b;
        }

        .status-choice-item input[type="radio"]:checked + .custom-box-indicator::after {
            content: "";
            width: 4px;
            height: 8px;
            border: solid #ffffff;
            border-width: 0 2px 2px 0;
            transform: rotate(45deg);
            margin-bottom: 1px;
        }

        .form-bottom-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 14px;
            margin-top: 22px;
        }

        .btn-cancel-form {
            min-width: 112px;
            height: 40px;
            padding: 0 22px;
            border-radius: 7px;
            border: 1px solid #94a3b8;
            background: #ffffff;
            color: #334155;
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .btn-cancel-form:hover {
            background: #f1f5f9;
        }

        .btn-submit-form {
            min-width: 112px;
            height: 40px;
            padding: 0 24px;
            border-radius: 7px;
            border: none;
            background: #0b4a8b;
            color: #ffffff;
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .btn-submit-form:hover {
            background: #08396c;
        }

        .alert-error-box {
            padding: 12px 16px;
            border-radius: 8px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
            font-size: 12.5px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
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
                    <a href="daftarMitra.php">Mitra</a>
                    <a href="daftarPerangkat.php">Perangkat</a>
                    <a href="daftarArea.php" class="active">Area</a>
                    <a href="daftarVenue.php">Venue</a>
                </div>
            </div>

            <a href="../logout.php" class="menu-item logout">
                <i class="fa-solid fa-right-from-bracket icon"></i> Keluar
            </a>
        </nav>
    </aside>

    <!-- Area Konten Utama -->
    <main class="main-content">
        <header class="page-top-head">
            <p class="breadcrumb-label">Manajemen</p>
            <h1 class="main-page-title"><?= $val_id_area > 0 ? 'Edit Area' : 'Tambah Area Baru'; ?></h1>
        </header>

        <?php if ($pesan_error !== ''): ?>
            <div class="alert-error-box">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?= htmlspecialchars($pesan_error); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="tambahArea.php<?= $val_id_area > 0 ? '?id=' . $val_id_area : ''; ?>">
            <input type="hidden" name="id_area" value="<?= $val_id_area; ?>">

            <section class="form-page-card">
                <div class="form-stack-group">
                    <div class="form-field-block">
                        <label class="field-label" for="kodeAreaField">ID</label>
                        <input type="text" id="kodeAreaField" name="kode_area" value="<?= htmlspecialchars($val_kode_area); ?>" readonly>
                    </div>

                    <div class="form-field-block">
                        <label class="field-label" for="mitraField">Mitra</label>
                        <select id="mitraField" name="kode_mitra" required>
                            <option value="">Pilih Opsi</option>
                            <?php foreach ($list_mitra as $m): ?>
                                <option value="<?= htmlspecialchars($m['kode_mitra']); ?>" <?= ($val_kode_mitra === $m['kode_mitra']) ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($m['nama_mitra']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field-block">
                        <label class="field-label" for="namaAreaField">Nama Area</label>
                        <input type="text" id="namaAreaField" name="nama_area" value="<?= htmlspecialchars($val_nama_area); ?>" placeholder="Masukkan nama area (contoh: Ancol, TMII, Ragunan)" required>
                    </div>

                    <div class="form-field-block">
                        <label class="field-label" for="namaLokasiField">Nama Lokasi</label>
                        <input type="text" id="namaLokasiField" name="nama_lokasi" value="<?= htmlspecialchars($val_nama_lokasi); ?>" placeholder="Masukkan nama lokasi/titik (contoh: Pintu Timur, KG A)" required>
                    </div>

                    <div class="form-field-block">
                        <label class="field-label" for="namaGateField">Nama Gate</label>
                        <input type="text" id="namaGateField" name="nama_gate" value="<?= htmlspecialchars($val_nama_gate); ?>" placeholder="Masukkan nama gate (contoh: Gate 01)">
                    </div>

                    <div class="form-field-block">
                        <label class="field-label" for="wilayahKotaField">Alamat / Lokasi Lengkap</label>
                        <input type="text" id="wilayahKotaField" name="wilayah_kota" value="<?= htmlspecialchars($val_wilayah); ?>" placeholder="Masukkan alamat/lokasi lengkap untuk pin peta otomatis (contoh: Jl. Sisingamangaraja, Blok M, Jakarta Selatan)">
                    </div>

                    <div class="form-field-block">
                        <span class="field-label">Status</span>
                        <div class="status-radio-row">
                            <label class="status-choice-item">
                                <input type="radio" name="status_area" value="Aktif" <?= ($val_status_area === 'Aktif') ? 'checked' : ''; ?>>
                                <span class="custom-box-indicator"></span>
                                <span>Aktif</span>
                            </label>

                            <label class="status-choice-item">
                                <input type="radio" name="status_area" value="Nonaktif" <?= ($val_status_area === 'Nonaktif') ? 'checked' : ''; ?>>
                                <span class="custom-box-indicator"></span>
                                <span>Nonaktif</span>
                            </label>
                        </div>
                    </div>
                </div>
            </section>

            <div class="form-bottom-actions">
                <a href="daftarArea.php" class="btn-cancel-form">Cancel</a>
                <button type="submit" class="btn-submit-form">Submit</button>
            </div>
        </form>
    </main>
</div>

<script>
function toggleDropdown(element) {
    element.parentElement.classList.toggle('active');
}
</script>
</body>
</html>