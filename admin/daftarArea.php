<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
require_once '../koneksi.php';

// Proteksi Halaman
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("Location: ../login.php");
    exit();
}

// Deteksi kolom dinamis pada tabel area_lokasi agar kompatibel dengan database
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
$has_status     = in_array('status_area', $area_cols, true);

$pesan_sukses = '';
$pesan_error  = '';

// Notifikasi redirect dari tambahArea.php
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'created') {
        $pesan_sukses = 'Area baru berhasil ditambahkan.';
    } elseif ($_GET['status'] === 'updated') {
        $pesan_sukses = 'Data area berhasil diperbarui.';
    }
}

// =========================================================================
// PROSES HAPUS AREA
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus') {
    $id_area_del = (int)($_POST['id_area'] ?? 0);
    if ($id_area_del > 0) {
        $cek_trx = mysqli_query($conn, "SELECT COUNT(*) AS jml FROM transaksi WHERE id_area = $id_area_del");
        $jml_trx = $cek_trx ? (int)mysqli_fetch_assoc($cek_trx)['jml'] : 0;

        $cek_dev = mysqli_query($conn, "SELECT COUNT(*) AS jml FROM perangkat WHERE id_area = $id_area_del");
        $jml_dev = $cek_dev ? (int)mysqli_fetch_assoc($cek_dev)['jml'] : 0;

        if ($jml_trx > 0 || $jml_dev > 0) {
            $pesan_error = "Area tidak dapat dihapus karena masih terhubung dengan data transaksi ($jml_trx) atau perangkat ($jml_dev).";
        } else {
            if (mysqli_query($conn, "DELETE FROM area_lokasi WHERE id_area = $id_area_del")) {
                $pesan_sukses = 'Data area berhasil dihapus.';
            } else {
                $pesan_error = 'Gagal menghapus area: ' . mysqli_error($conn);
            }
        }
    }
}

// =========================================================================
// AMBIL OPSI FILTER & DATA DAFTAR AREA
// =========================================================================
$opt_area = [];
$res_opt_area = mysqli_query($conn, "SELECT DISTINCT nama_area FROM area_lokasi ORDER BY nama_area ASC");
if ($res_opt_area) {
    while ($oa = mysqli_fetch_assoc($res_opt_area)) {
        $opt_area[] = $oa['nama_area'];
    }
}

$select_ka_col   = $has_kode_area  ? "COALESCE(NULLIF(a.kode_area, ''), CONCAT('AR-', LPAD(a.id_area, 3, '0'))) AS kode_area"
                                   : "CONCAT('AR-', LPAD(a.id_area, 3, '0')) AS kode_area";
$select_gate_col = $has_nama_gate  ? "COALESCE(NULLIF(a.nama_gate, ''), '-') AS nama_gate" : "'-' AS nama_gate";
$select_stat_col = $has_status     ? "COALESCE(NULLIF(a.status_area, ''), 'Aktif') AS status_area" : "'Aktif' AS status_area";
$select_km_col   = $has_kode_mitra ? "COALESCE(a.kode_mitra, '') AS kode_mitra" : "'' AS kode_mitra";

$query_area = "SELECT 
                    a.id_area,
                    $select_ka_col,
                    a.nama_area,
                    a.nama_lokasi,
                    $select_gate_col,
                    $select_stat_col,
                    $select_km_col,
                    COALESCE(m.nama_mitra, 'Tanpa Mitra') AS nama_mitra,
                    COUNT(DISTINCT p.id_perangkat) AS jml_perangkat
               FROM area_lokasi a
               LEFT JOIN mitra m ON COALESCE(NULLIF(a.kode_mitra, ''), a.id_mitra) = m.kode_mitra
               LEFT JOIN perangkat p ON p.id_area = a.id_area
               GROUP BY a.id_area, kode_area, a.nama_area, a.nama_lokasi, nama_gate, status_area, kode_mitra, m.nama_mitra
               ORDER BY a.id_area ASC";

$res_area = mysqli_query($conn, $query_area);
$daftar_area = [];
if ($res_area) {
    while ($row = mysqli_fetch_assoc($res_area)) {
        $daftar_area[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Area - JMTO Ticketing</title>
    <link rel="stylesheet" href="../style.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .page-top-bar {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .page-top-bar .welcome-text {
            margin: 0 0 4px 0;
            font-size: 13px;
            color: #64748b;
        }
        .page-top-bar .page-header-title {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
        }
        .btn-tambah-area {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #0b4a8b;
            color: #ffffff;
            text-decoration: none;
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            box-shadow: 0 3px 10px rgba(11, 74, 139, 0.2);
            transition: background-color 0.2s ease, transform 0.15s ease;
        }
        .btn-tambah-area:hover {
            background: #08396c;
            transform: translateY(-1px);
        }

        /* Filter Card */
        .area-filter-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 18px 22px;
            border: 1px solid #e5eaf1;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
            margin-bottom: 20px;
        }
        .area-filter-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 18px;
            align-items: end;
        }
        @media (max-width: 860px) {
            .area-filter-row {
                grid-template-columns: 1fr;
            }
        }
        .area-filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .area-filter-group label {
            font-size: 12px;
            font-weight: 500;
            color: #475569;
        }
        .area-filter-group select {
            height: 40px;
            padding: 0 14px;
            border: 1px solid #d1d5db;
            border-radius: 7px;
            background: #ffffff;
            font-family: 'Poppins', sans-serif;
            font-size: 12.5px;
            color: #334155;
        }
        .area-filter-group select:focus {
            outline: none;
            border-color: #0b4a8b;
        }
        .area-filter-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .area-filter-actions .btn-reset,
        .area-filter-actions .btn-filter {
            height: 40px;
            padding: 0 22px;
            border-radius: 7px;
            font-family: 'Poppins', sans-serif;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
        }
        .area-filter-actions .btn-reset {
            background: #ffffff;
            border: 1px solid #94a3b8;
            color: #334155;
        }
        .area-filter-actions .btn-reset:hover {
            background: #f1f5f9;
        }
        .area-filter-actions .btn-filter {
            background: #0b4a8b;
            border: 1px solid #0b4a8b;
            color: #ffffff;
        }
        .area-filter-actions .btn-filter:hover {
            background: #08396c;
        }

        /* Table Card */
        .area-table-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px 22px;
            border: 1px solid #e5eaf1;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
        }
        .table-toolbar-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .per-page-select {
            height: 36px;
            padding: 0 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #ffffff;
            font-family: 'Poppins', sans-serif;
            font-size: 12.5px;
            color: #334155;
            cursor: pointer;
        }
        .table-search-input {
            height: 36px;
            padding: 0 14px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-family: 'Poppins', sans-serif;
            font-size: 12.5px;
            color: #1e293b;
            min-width: 240px;
        }
        .table-search-input:focus {
            outline: none;
            border-color: #0b4a8b;
        }

        .table-scroll-wrap {
            width: 100%;
            overflow-x: auto;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        table.jmto-area-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            background: #ffffff;
        }
        table.jmto-area-table thead tr {
            background: #14508c;
            color: #ffffff;
        }
        table.jmto-area-table th {
            padding: 12px 14px;
            text-align: left;
            font-weight: 600;
            font-size: 12px;
            white-space: nowrap;
            border-right: 1px solid rgba(255, 255, 255, 0.14);
        }
        table.jmto-area-table th:last-child {
            border-right: none;
        }
        table.jmto-area-table td {
            padding: 12px 14px;
            color: #1e293b;
            border-bottom: 1px solid #e5e7eb;
            border-right: 1px solid #e5e7eb;
            vertical-align: middle;
        }
        table.jmto-area-table td:last-child {
            border-right: none;
        }
        table.jmto-area-table tbody tr:last-child td {
            border-bottom: none;
        }
        table.jmto-area-table tbody tr:hover td {
            background: #f8fafc;
        }

        /* Status Pill */
        .pill-status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 78px;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 11.5px;
            font-weight: 500;
        }
        .pill-active {
            background: #dcfce7;
            color: #16a34a;
        }
        .pill-nonactive {
            background: #fee2e2;
            color: #dc2626;
        }

        /* Aksi Icon Buttons */
        .aksi-icon-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            vertical-align: middle;
        }
        .btn-icon-edit,
        .btn-icon-del {
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 6px;
            border: none;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            line-height: 1;
            font-size: 14px;
            transition: transform 0.12s ease, background-color 0.15s ease;
        }
        .btn-icon-edit {
            background: #e8f1fd;
            color: #0b4a8b;
        }
        .btn-icon-edit:hover {
            background: #d3e5fb;
            transform: translateY(-1px);
        }
        .btn-icon-del {
            background: #fde2e2;
            color: #c81e3a;
        }
        .btn-icon-del:hover {
            background: #fbcaca;
            transform: translateY(-1px);
        }

        /* Pagination Footer */
        .table-footer-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 18px;
        }
        .table-info-text {
            font-size: 12px;
            color: #64748b;
        }
        .pagination-controls {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .page-btn {
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            border-radius: 6px;
            border: none;
            background: transparent;
            color: #334155;
            font-family: 'Poppins', sans-serif;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .page-btn:hover:not(:disabled):not(.active) {
            background: #f1f5f9;
        }
        .page-btn.active {
            background: #0b4a8b;
            color: #ffffff;
            font-weight: 600;
        }
        .page-btn:disabled {
            opacity: 0.4;
            cursor: default;
        }

        /* Alert */
        .alert-banner {
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-banner.success {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .alert-banner.error {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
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
                    <a href="daftarVenue.php">Venue</a>
                    <a href="daftarArea.php" class="active">Area</a>
                </div>
            </div>

            <a href="../logout.php" class="menu-item logout">
                <i class="fa-solid fa-right-from-bracket icon"></i> Keluar
            </a>
        </nav>
    </aside>

    <!-- Area Konten Utama -->
    <main class="main-content">
        <header class="page-top-bar">
            <div>
                <p class="welcome-text">Manajemen</p>
                <h1 class="page-header-title">Daftar Area</h1>
            </div>
            <a href="tambahArea.php" class="btn-tambah-area">
                <i class="fa-solid fa-plus"></i> Tambah Area
            </a>
        </header>

        <?php if ($pesan_sukses !== ''): ?>
            <div class="alert-banner success">
                <i class="fa-solid fa-circle-check"></i>
                <span><?= htmlspecialchars($pesan_sukses); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($pesan_error !== ''): ?>
            <div class="alert-banner error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?= htmlspecialchars($pesan_error); ?></span>
            </div>
        <?php endif; ?>

        <!-- Filter Card -->
        <section class="area-filter-card">
            <div class="area-filter-row">
                <div class="area-filter-group">
                    <label for="filterAreaSelect">Area</label>
                    <select id="filterAreaSelect">
                        <option value="">Pilih semua area</option>
                        <?php foreach ($opt_area as $oa): ?>
                            <option value="<?= htmlspecialchars($oa); ?>"><?= htmlspecialchars($oa); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="area-filter-group">
                    <label for="filterStatusSelect">Status</label>
                    <select id="filterStatusSelect">
                        <option value="">Pilih status</option>
                        <option value="active">Active</option>
                        <option value="nonactive">Nonactive</option>
                    </select>
                </div>

                <div class="area-filter-actions">
                    <button type="button" class="btn-reset" onclick="resetFilterArea()">Reset</button>
                    <button type="button" class="btn-filter" onclick="terapkanFilterArea()">Filter</button>
                </div>
            </div>
        </section>

        <!-- Table Card -->
        <section class="area-table-card">
            <div class="table-toolbar-top">
                <select id="perPageSelect" class="per-page-select" onchange="ubahPerPage()">
                    <option value="10" selected>10/page</option>
                    <option value="25">25/page</option>
                    <option value="50">50/page</option>
                </select>

                <input type="text" id="searchAreaInput" class="table-search-input" placeholder="Search">
            </div>

            <div class="table-scroll-wrap">
                <table class="jmto-area-table" id="tabelDaftarArea">
                    <thead>
                        <tr>
                            <th style="width: 56px;">No.</th>
                            <th>Kode Area</th>
                            <th>Nama Area</th>
                            <th>Lokasi/Titik</th>
                            <th>Gate</th>
                            <th>Mitra</th>
                            <th>Perangkat</th>
                            <th style="width: 115px;">Status</th>
                            <th style="width: 96px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyDaftarArea">
                        <?php if (empty($daftar_area)): ?>
                            <tr class="empty-row-db">
                                <td colspan="9" style="text-align: center; color: #64748b; padding: 24px;">
                                    Belum ada data area. Klik <strong>+ Tambah Area</strong> untuk menambahkan.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($daftar_area as $idx => $ar): ?>
                                <?php
                                    $raw_stat  = strtolower(trim((string)($ar['status_area'] ?? 'Aktif')));
                                    $is_active = in_array($raw_stat, ['aktif', 'active', '1'], true);
                                    $stat_key  = $is_active ? 'active' : 'nonactive';
                                    $stat_lbl  = $is_active ? 'Active' : 'Nonactive';
                                ?>
                                <tr class="data-area-row"
                                    data-area="<?= htmlspecialchars($ar['nama_area']); ?>"
                                    data-status="<?= $stat_key; ?>"
                                    data-search="<?= htmlspecialchars(strtolower($ar['kode_area'] . ' ' . $ar['nama_area'] . ' ' . $ar['nama_lokasi'] . ' ' . $ar['nama_gate'] . ' ' . $ar['nama_mitra'])); ?>">
                                    <td class="col-no"><?= $idx + 1; ?>.</td>
                                    <td><?= htmlspecialchars($ar['kode_area']); ?></td>
                                    <td><?= htmlspecialchars($ar['nama_area']); ?></td>
                                    <td><?= htmlspecialchars($ar['nama_lokasi']); ?></td>
                                    <td><?= htmlspecialchars($ar['nama_gate']); ?></td>
                                    <td><?= htmlspecialchars($ar['nama_mitra']); ?></td>
                                    <td><?= (int)$ar['jml_perangkat']; ?> Perangkat</td>
                                    <td>
                                        <span class="pill-status <?= $is_active ? 'pill-active' : 'pill-nonactive'; ?>">
                                            <?= $stat_lbl; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="aksi-icon-wrap">
                                            <a href="tambahArea.php?id=<?= (int)$ar['id_area']; ?>" class="btn-icon-edit" title="Edit Area">
                                                <i class="fa-regular fa-pen-to-square"></i>
                                            </a>

                                            <form method="POST" action="daftarArea.php" style="display:inline-flex;margin:0;" onsubmit="return confirm('Yakin ingin menghapus area <?= htmlspecialchars($ar['nama_area'] . ' - ' . $ar['nama_lokasi']); ?>?');">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="id_area" value="<?= (int)$ar['id_area']; ?>">
                                                <button type="submit" class="btn-icon-del" title="Hapus Area">
                                                    <i class="fa-regular fa-trash-can"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer-bar">
                <span class="table-info-text" id="infoTabelArea"></span>
                <div class="pagination-controls" id="paginationArea"></div>
            </div>
        </section>
    </main>
</div>

<script>
function toggleDropdown(element) {
    element.parentElement.classList.toggle('active');
}

// ===== Filter, Pencarian & Pagination Tabel =====
const allRows = Array.from(document.querySelectorAll('#tbodyDaftarArea tr.data-area-row'));
let activeAreaFilter   = '';
let activeStatusFilter = '';
let searchKeyword      = '';
let currentPage        = 1;
let perPage            = 10;

function renderTableArea() {
    const tbody = document.getElementById('tbodyDaftarArea');
    const oldEmpty = tbody.querySelector('tr.empty-filter-row');
    if (oldEmpty) oldEmpty.remove();

    if (!allRows.length) {
        document.getElementById('infoTabelArea').innerText = 'Menampilkan 0 data';
        document.getElementById('paginationArea').innerHTML = '';
        return;
    }

    const filtered = allRows.filter(tr => {
        const matchArea   = !activeAreaFilter || tr.dataset.area === activeAreaFilter;
        const matchStatus = !activeStatusFilter || tr.dataset.status === activeStatusFilter;
        const matchSearch = !searchKeyword || (tr.dataset.search || '').includes(searchKeyword);
        return matchArea && matchStatus && matchSearch;
    });

    const totalItems = filtered.length;
    const totalPages = Math.max(1, Math.ceil(totalItems / perPage));
    if (currentPage > totalPages) currentPage = totalPages;

    const startIdx = (currentPage - 1) * perPage;
    const endIdx   = startIdx + perPage;

    allRows.forEach(tr => tr.style.display = 'none');

    if (totalItems === 0) {
        const emptyTr = document.createElement('tr');
        emptyTr.className = 'empty-filter-row';
        emptyTr.innerHTML = '<td colspan="9" style="text-align:center;color:#64748b;padding:22px;">Data area tidak ditemukan.</td>';
        tbody.appendChild(emptyTr);
        document.getElementById('infoTabelArea').innerText = 'Menampilkan 0 dari ' + allRows.length + ' data';
        document.getElementById('paginationArea').innerHTML = '';
        return;
    }

    filtered.slice(startIdx, endIdx).forEach((tr, i) => {
        tr.style.display = '';
        const noCell = tr.querySelector('.col-no');
        if (noCell) noCell.innerText = (startIdx + i + 1) + '.';
    });

    const showFrom = startIdx + 1;
    const showTo   = Math.min(endIdx, totalItems);
    document.getElementById('infoTabelArea').innerText = `Menampilkan ${showFrom}–${showTo} dari ${totalItems} area`;

    renderPagination(totalPages);
}

function renderPagination(totalPages) {
    const pagEl = document.getElementById('paginationArea');
    pagEl.innerHTML = '';

    const prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'page-btn';
    prevBtn.innerHTML = '<i class="fa-solid fa-chevron-left"></i>';
    prevBtn.disabled = currentPage <= 1;
    prevBtn.onclick = () => { if (currentPage > 1) { currentPage--; renderTableArea(); } };
    pagEl.appendChild(prevBtn);

    for (let p = 1; p <= totalPages; p++) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'page-btn' + (p === currentPage ? ' active' : '');
        btn.innerText = p;
        btn.onclick = () => { currentPage = p; renderTableArea(); };
        pagEl.appendChild(btn);
    }

    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'page-btn';
    nextBtn.innerHTML = '<i class="fa-solid fa-chevron-right"></i>';
    nextBtn.disabled = currentPage >= totalPages;
    nextBtn.onclick = () => { if (currentPage < totalPages) { currentPage++; renderTableArea(); } };
    pagEl.appendChild(nextBtn);
}

function terapkanFilterArea() {
    activeAreaFilter   = document.getElementById('filterAreaSelect').value;
    activeStatusFilter = document.getElementById('filterStatusSelect').value;
    currentPage = 1;
    renderTableArea();
}

function resetFilterArea() {
    document.getElementById('filterAreaSelect').value = '';
    document.getElementById('filterStatusSelect').value = '';
    document.getElementById('searchAreaInput').value = '';
    activeAreaFilter   = '';
    activeStatusFilter = '';
    searchKeyword      = '';
    currentPage        = 1;
    renderTableArea();
}

function ubahPerPage() {
    perPage = parseInt(document.getElementById('perPageSelect').value, 10) || 10;
    currentPage = 1;
    renderTableArea();
}

document.getElementById('searchAreaInput').addEventListener('input', function () {
    searchKeyword = this.value.trim().toLowerCase();
    currentPage = 1;
    renderTableArea();
});

renderTableArea();
</script>
</body>
</html>