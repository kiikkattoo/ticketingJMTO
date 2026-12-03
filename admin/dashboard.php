<?php
session_start();
date_default_timezone_set('Asia/Jakarta'); // samakan 'hari ini' dengan waktu transaksi (WIB)
require_once '../koneksi.php';

// Proteksi Halaman
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['error' => 'Sesi login berakhir, silakan muat ulang halaman.']);
        exit();
    }
    header("Location: ../login.php");
    exit();
}

// Helper Koordinat Wilayah
function deteksiKoordinatWilayah($teks) {
    $s = strtolower((string)$teks);
    $wilayah = [
        // Jakarta Selatan (termasuk Taman Literasi & Blok M)
        'taman literasi'   => [-6.2435, 106.7984],
        'literasi'         => [-6.2435, 106.7984],
        'blok m'           => [-6.2442, 106.7998],
        'kebayoran baru'   => [-6.2398, 106.7992],
        'kebayoran'        => [-6.2442, 106.7998],
        'jakarta selatan'  => [-6.2615, 106.8106],
        'jaksel'           => [-6.2615, 106.8106],

        // Area & wilayah Jakarta / Jabodetabek lainnya
        'ancol'            => [-6.1255, 106.8365],
        'ragunan'          => [-6.3125, 106.8202],
        'tmii'             => [-6.3024, 106.8866],
        'taman mini'       => [-6.3024, 106.8866],
        'gbk'              => [-6.2185, 106.8027],
        'gelora bung karno'=> [-6.2185, 106.8027],
        'senayan'          => [-6.2259, 106.8003],
        'bekasi'           => [-6.2383, 106.9756],
        'jakarta timur'    => [-6.2250, 106.9004],
        'jakarta utara'    => [-6.1214, 106.9004],
        'jakarta pusat'    => [-6.1862, 106.8341],
        'jakarta barat'    => [-6.1683, 106.7588],
        'jakarta'          => [-6.2088, 106.8456],

        // Wilayah luar Jakarta
        'nusa dua'         => [-8.8005, 115.2333],
        'denpasar'         => [-8.6705, 115.2126],
        'badung'           => [-8.5819, 115.1771],
        'bali'             => [-8.4095, 115.1889],
        'medan'            => [3.5952, 98.6722],
        'samosir'          => [2.6845, 98.8568],
        'sumatra'          => [0.7893, 101.4431],
        'sumatera'         => [0.7893, 101.4431],
        'balikpapan'       => [-1.2379, 116.8529],
        'samarinda'        => [-0.5022, 117.1536],
        'kalimantan'       => [-0.7893, 113.9213],
    ];
    foreach ($wilayah as $kunci => $koor) {
        if (strpos($s, $kunci) !== false) {
            return $koor;
        }
    }
    return null;
}

// Helper Ambil Data Sebaran & Performa Ticketing per Area (Bisa dipakai awal & saat AJAX Filter)
function ambilDataSebaranMitra($conn, $filters = []) {
    $existing_mitra_cols = [];
    $res_mcols = mysqli_query($conn, "SHOW COLUMNS FROM mitra");
    if ($res_mcols) {
        while ($c = mysqli_fetch_assoc($res_mcols)) {
            $existing_mitra_cols[] = $c['Field'];
        }
    }

    $has_alamat = in_array('alamat', $existing_mitra_cols, true);
    $has_lat    = in_array('latitude', $existing_mitra_cols, true);
    $has_lng    = in_array('longitude', $existing_mitra_cols, true);

    $select_extra = [];
    $group_extra  = [];
    if ($has_alamat) { $select_extra[] = "m.alamat";    $group_extra[] = "m.alamat"; }
    if ($has_lat)    { $select_extra[] = "m.latitude";  $group_extra[] = "m.latitude"; }
    if ($has_lng)    { $select_extra[] = "m.longitude"; $group_extra[] = "m.longitude"; }

    $extra_sql_select = $select_extra ? (", " . implode(", ", $select_extra)) : "";
    $extra_sql_group  = $group_extra  ? (", " . implode(", ", $group_extra))  : "";

    // Kondisi transaksi mengikuti filter jika ada, default ke total akumulasi + hari ini
    $trx_conds = ["t.status_transaksi = 'Berhasil'"];
    $is_filtered = false;

    if (!empty($filters['dari']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['dari'])) {
        $dari_esc = mysqli_real_escape_string($conn, $filters['dari']);
        $trx_conds[] = "DATE(t.waktu_transaksi) >= '$dari_esc'";
        $is_filtered = true;
    }
    if (!empty($filters['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['sampai'])) {
        $sampai_esc = mysqli_real_escape_string($conn, $filters['sampai']);
        $trx_conds[] = "DATE(t.waktu_transaksi) <= '$sampai_esc'";
        $is_filtered = true;
    }

    $trx_join_cond = implode(" AND ", $trx_conds);

    // Filter mitra/area/lokasi
    $where_mitra = ["(m.status_mitra = 'Aktif' OR m.status_mitra IS NULL)"];
    if (!empty($filters['kategori'])) {
        $kat_esc = mysqli_real_escape_string($conn, $filters['kategori']);
        $where_mitra[] = "m.kategori_mitra = '$kat_esc'";
    }
    if (!empty($filters['mitra'])) {
        $mtr_esc = mysqli_real_escape_string($conn, $filters['mitra']);
        $where_mitra[] = "m.nama_mitra = '$mtr_esc'";
    }
    if (!empty($filters['area'])) {
        $area_esc = mysqli_real_escape_string($conn, $filters['area']);
        $where_mitra[] = "a.nama_area = '$area_esc'";
    }
    if (!empty($filters['lokasi'])) {
        $lok_esc = mysqli_real_escape_string($conn, $filters['lokasi']);
        $where_mitra[] = "a.nama_lokasi = '$lok_esc'";
    }
    $where_sql = "WHERE " . implode(" AND ", $where_mitra);

    $koordinat_default = [
        'MTR 001' => [-6.3024, 106.8866],
        'MTR-001' => [-6.3024, 106.8866],
        'MTR 002' => [-6.1255, 106.8365],
        'MTR-002' => [-6.1255, 106.8365],
        'MTR 003' => [-8.8005, 115.2333],
        'MTR-003' => [-8.8005, 115.2333],
        'MTR 005' => [-6.2383, 106.9756],
        'MTR-005' => [-6.2383, 106.9756],
        'MTR 006' => [-6.2250, 106.9004],
        'MTR-006' => [-6.2250, 106.9004],
    ];

    // Data dirinci per Area (nama area saja, digabung per nama_area & mitra)
    $query_performa_area = "SELECT 
                                a.nama_area,
                                GROUP_CONCAT(DISTINCT a.nama_lokasi ORDER BY a.nama_lokasi SEPARATOR ', ') AS daftar_lokasi,
                                COALESCE(m.kode_mitra, '') AS kode_mitra,
                                COALESCE(m.nama_mitra, 'Tanpa Mitra') AS nama_mitra
                                $extra_sql_select,
                                COUNT(DISTINCT p.id_perangkat) AS total_perangkat,
                                COUNT(DISTINCT CASE WHEN p.status_perangkat = 'Nonaktif' THEN p.id_perangkat END) AS perangkat_nonaktif
                            FROM area_lokasi a
                            LEFT JOIN mitra m ON COALESCE(NULLIF(a.kode_mitra, ''), a.id_mitra) = m.kode_mitra
                            LEFT JOIN perangkat p ON p.id_area = a.id_area
                            $where_sql
                            GROUP BY a.nama_area, m.kode_mitra, m.nama_mitra $extra_sql_group
                            ORDER BY a.nama_area ASC";

    $sql_trx_area = "SELECT 
                        a.nama_area,
                        COALESCE(m.kode_mitra, '') AS kode_mitra,
                        COUNT(t.id_transaksi) AS jml_tiket,
                        COALESCE(SUM(t.nominal), 0) AS total_pendapatan,
                        COUNT(CASE WHEN DATE(t.waktu_transaksi) = CURDATE() THEN 1 END) AS tiket_today
                     FROM area_lokasi a
                     LEFT JOIN mitra m ON COALESCE(NULLIF(a.kode_mitra, ''), a.id_mitra) = m.kode_mitra
                     LEFT JOIN transaksi t ON t.id_area = a.id_area AND $trx_join_cond
                     $where_sql
                     GROUP BY a.nama_area, m.kode_mitra";

    $map_trx_area = [];
    $res_ta = mysqli_query($conn, $sql_trx_area);
    if ($res_ta) {
        while ($ta = mysqli_fetch_assoc($res_ta)) {
            $key_area = $ta['nama_area'] . '|' . $ta['kode_mitra'];
            $map_trx_area[$key_area] = [
                'jml_tiket'        => (int)$ta['jml_tiket'],
                'total_pendapatan' => (float)$ta['total_pendapatan'],
                'tiket_today'      => (int)$ta['tiket_today'],
            ];
        }
    }

    $label_waktu = $is_filtered ? 'Periode dipilih' : 'Akumulasi';
    $areas = [];
    $res_area = mysqli_query($conn, $query_performa_area);
    if ($res_area) {
        while ($ar = mysqli_fetch_assoc($res_area)) {
            $kode_m     = (string)$ar['kode_mitra'];
            $nama_area  = trim((string)($ar['nama_area'] ?? 'Area'));
            $lok_txt    = trim((string)($ar['daftar_lokasi'] ?? ''));
            $nama_mitra = trim((string)($ar['nama_mitra'] ?? 'Tanpa Mitra'));
            $alamat_txt = trim((string)($ar['alamat'] ?? ''));
            $nonaktif   = (int)($ar['perangkat_nonaktif'] ?? 0);
            $total_dev  = (int)($ar['total_perangkat'] ?? 0);

            $key_area      = $nama_area . '|' . $kode_m;
            $stat_a        = $map_trx_area[$key_area] ?? ['jml_tiket' => 0, 'total_pendapatan' => 0, 'tiket_today' => 0];
            $tiket_utama   = $stat_a['jml_tiket'];
            $pend_utama    = $stat_a['total_pendapatan'];
            $tiket_today_f = number_format($stat_a['tiket_today'], 0, ',', '.');

            if ($nonaktif >= 2) {
                $status_warna  = 'red';
                $status_device = "{$nonaktif} perangkat gangguan";
            } elseif ($nonaktif === 1) {
                $status_warna  = 'yellow';
                $status_device = "1 perangkat perhatian";
            } elseif ($total_dev === 0) {
                $status_warna  = 'green';
                $status_device = "Belum ada perangkat";
            } else {
                $status_warna  = 'green';
                $status_device = "Perangkat normal";
            }

            // Prioritaskan deteksi nama area & lokasi terlebih dahulu, lalu alamat mitra, lalu koordinat mitra/DB
            $koor_area   = deteksiKoordinatWilayah($nama_area . ' ' . $lok_txt);
            $koor_alamat = deteksiKoordinatWilayah($alamat_txt);
            $lat_db      = ($has_lat && isset($ar['latitude']) && $ar['latitude'] !== null && $ar['latitude'] !== '')
                ? (float)$ar['latitude'] : null;
            $lng_db      = ($has_lng && isset($ar['longitude']) && $ar['longitude'] !== null && $ar['longitude'] !== '')
                ? (float)$ar['longitude'] : null;

            $lat = $koor_area[0] ?? ($koor_alamat[0] ?? ($lat_db ?? ($koordinat_default[$kode_m][0] ?? null)));
            $lng = $koor_area[1] ?? ($koor_alamat[1] ?? ($lng_db ?? ($koordinat_default[$kode_m][1] ?? null)));

            $pend_fmt   = 'Rp ' . number_format($pend_utama, 0, ',', '.');
            $judul_area = $nama_area;
            $keterangan = "{$nama_mitra} · {$pend_fmt} ({$label_waktu}) · Hari ini {$tiket_today_f} tiket · {$status_device}";

            $areas[] = [
                'id_key'        => $key_area,
                'kode_mitra'    => $kode_m,
                'nama_area'     => $nama_area,
                'judul_area'    => $judul_area,
                'nama_mitra'    => $nama_mitra,
                'lokasi'        => $lok_txt,
                'lat'           => $lat,
                'lng'           => $lng,
                'status'        => $status_warna,
                'status_device' => $status_device,
                'tiket_badge'   => number_format($tiket_utama, 0, ',', '.') . ' Tiket',
                'tiket_angka'   => $tiket_utama,
                'pendapatan_rp' => $pend_fmt,
                'keterangan'    => $keterangan
            ];
        }

        usort($areas, function ($a, $b) {
            return $b['tiket_angka'] <=> $a['tiket_angka'];
        });
    }

    return [
        'areas' => $areas
    ];
}

// =========================================================================
// HANDLER AJAX UNTUK FILTER GRAFIK, KPI & SEBARAN AREA
// =========================================================================
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json; charset=utf-8');

    $dari     = trim($_GET['dari'] ?? '');
    $sampai   = trim($_GET['sampai'] ?? '');
    $kategori = trim($_GET['kategori'] ?? '');
    $mitra    = trim($_GET['mitra'] ?? '');
    $area     = trim($_GET['area'] ?? '');
    $lokasi   = trim($_GET['lokasi'] ?? '');

    $where = ["t.status_transaksi = 'Berhasil'"];

    if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
        $dari_esc = mysqli_real_escape_string($conn, $dari);
        $where[] = "DATE(t.waktu_transaksi) >= '$dari_esc'";
    }
    if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
        $sampai_esc = mysqli_real_escape_string($conn, $sampai);
        $where[] = "DATE(t.waktu_transaksi) <= '$sampai_esc'";
    }
    if ($kategori !== '') {
        $kat_esc = mysqli_real_escape_string($conn, $kategori);
        $where[] = "m.kategori_mitra = '$kat_esc'";
    }
    if ($mitra !== '') {
        $mitra_esc = mysqli_real_escape_string($conn, $mitra);
        $where[] = "m.nama_mitra = '$mitra_esc'";
    }
    if ($area !== '') {
        $area_esc = mysqli_real_escape_string($conn, $area);
        $where[] = "a.nama_area = '$area_esc'";
    }
    if ($lokasi !== '') {
        $lok_esc = mysqli_real_escape_string($conn, $lokasi);
        $where[] = "a.nama_lokasi = '$lok_esc'";
    }

    $where_sql = "WHERE " . implode(" AND ", $where);

    $join_sql = "FROM transaksi t
                 LEFT JOIN area_lokasi a ON t.id_area = a.id_area
                 LEFT JOIN mitra m ON COALESCE(NULLIF(a.kode_mitra, ''), a.id_mitra) = m.kode_mitra";

    // 1. Hitung ulang KPI sesuai filter
    $sql_kpi = "SELECT 
                    COUNT(t.id_transaksi) AS total_trx,
                    COALESCE(SUM(t.nominal), 0) AS total_pendapatan,
                    COUNT(DISTINCT a.nama_gate) AS total_gate,
                    COUNT(DISTINCT a.nama_area) AS total_area,
                    COUNT(DISTINCT m.kode_mitra) AS total_mitra
                $join_sql
                $where_sql";
    $res_kpi = mysqli_query($conn, $sql_kpi);
    $kpi_row = $res_kpi ? mysqli_fetch_assoc($res_kpi) : [];

    // 2. Data per jam (00 - 23)
    $traffic_jam    = array_fill(0, 24, 0);
    $pendapatan_jam = array_fill(0, 24, 0.0);

    $sql_jam = "SELECT 
                    HOUR(t.waktu_transaksi) AS jam,
                    COUNT(t.id_transaksi) AS jml_pengunjung,
                    COALESCE(SUM(t.nominal), 0) AS total_pendapatan
                $join_sql
                $where_sql
                GROUP BY HOUR(t.waktu_transaksi)";

    $res_jam = mysqli_query($conn, $sql_jam);
    if (!$res_jam) {
        http_response_code(500);
        echo json_encode(['error' => 'Query gagal: ' . mysqli_error($conn)]);
        exit();
    }

    while ($row = mysqli_fetch_assoc($res_jam)) {
        $h = (int)$row['jam'];
        if ($h >= 0 && $h <= 23) {
            $traffic_jam[$h]    = (int)$row['jml_pengunjung'];
            $pendapatan_jam[$h] = (float)$row['total_pendapatan'];
        }
    }

    // 3. Data per bulan (Jan - Des)
    $bulan_traffic    = array_fill(0, 12, 0);
    $bulan_pendapatan = array_fill(0, 12, 0.0);

    $sql_bulan = "SELECT 
                      MONTH(t.waktu_transaksi) AS bln,
                      COUNT(t.id_transaksi) AS jml_pengunjung,
                      COALESCE(SUM(t.nominal), 0) AS total_pendapatan
                  $join_sql
                  $where_sql
                  GROUP BY MONTH(t.waktu_transaksi)";

    $res_bulan = mysqli_query($conn, $sql_bulan);
    if ($res_bulan) {
        while ($row = mysqli_fetch_assoc($res_bulan)) {
            $idx = (int)$row['bln'] - 1;
            if ($idx >= 0 && $idx <= 11) {
                $bulan_traffic[$idx]    = (int)$row['jml_pengunjung'];
                $bulan_pendapatan[$idx] = (float)$row['total_pendapatan'];
            }
        }
    }

    // 4. Data sebaran & performa area ikut terfilter
    $sebaran_filtered = ambilDataSebaranMitra($conn, [
        'dari'     => $dari,
        'sampai'   => $sampai,
        'kategori' => $kategori,
        'mitra'    => $mitra,
        'area'     => $area,
        'lokasi'   => $lokasi,
    ]);

    echo json_encode([
        'stats' => [
            'transaksi'  => number_format((int)($kpi_row['total_trx'] ?? 0), 0, ',', '.'),
            'gate'       => (string)($kpi_row['total_gate'] ?? 0),
            'area'       => (string)($kpi_row['total_area'] ?? 0),
            'mitra'      => (string)($kpi_row['total_mitra'] ?? 0),
            'pendapatan' => 'Rp ' . number_format((float)($kpi_row['total_pendapatan'] ?? 0), 0, ',', '.')
        ],
        'traffic'          => array_values($traffic_jam),
        'pendapatan'       => array_values($pendapatan_jam),
        'bulan_traffic'    => array_values($bulan_traffic),
        'bulan_pendapatan' => array_values($bulan_pendapatan),
        'sebaran'          => $sebaran_filtered
    ]);
    exit();
}

// =========================================================================
// 1. QUERY 6 KARTU KPI REAL-TIME DARI DATABASE
// =========================================================================
$res_trx = mysqli_query($conn, "SELECT COUNT(*) AS total_trx, COALESCE(SUM(nominal), 0) AS total_pendapatan FROM transaksi WHERE status_transaksi = 'Berhasil'");
$row_trx = mysqli_fetch_assoc($res_trx);
$total_transaksi  = (int)$row_trx['total_trx'];
$total_pendapatan = (float)$row_trx['total_pendapatan'];

$res_area_cnt = mysqli_query($conn, "SELECT COUNT(DISTINCT nama_gate) AS total_gate, COUNT(DISTINCT nama_area) AS total_area FROM area_lokasi");
$row_area_cnt = mysqli_fetch_assoc($res_area_cnt);
$total_gate = (int)$row_area_cnt['total_gate'];
$total_area = (int)$row_area_cnt['total_area'];

$res_mitra_cnt = mysqli_query($conn, "SELECT COUNT(*) AS total_mitra FROM mitra WHERE status_mitra = 'Aktif'");
$total_mitra = (int)mysqli_fetch_assoc($res_mitra_cnt)['total_mitra'];

$res_turnstile = mysqli_query($conn, "SELECT COUNT(*) AS jml FROM perangkat WHERE jenis_perangkat = 'Turnstile' AND status_perangkat = 'Aktif'");
$total_turnstile = (int)mysqli_fetch_assoc($res_turnstile)['jml'];

$res_cctv = mysqli_query($conn, "SELECT COUNT(*) AS jml FROM perangkat WHERE jenis_perangkat = 'CCTV' AND status_perangkat = 'Aktif'");
$total_cctv = (int)mysqli_fetch_assoc($res_cctv)['jml'];

// =========================================================================
// 2. QUERY OPSI DROPDOWN FILTER & RELASI BERTINGKAT DARI DATABASE
// =========================================================================
$opt_mitra_rows = [];
$res_opt_mitra  = mysqli_query($conn, "SELECT DISTINCT nama_mitra, kategori_mitra FROM mitra WHERE status_mitra = 'Aktif' OR status_mitra IS NULL ORDER BY nama_mitra ASC");
if ($res_opt_mitra) {
    while ($m = mysqli_fetch_assoc($res_opt_mitra)) {
        $opt_mitra_rows[] = $m;
    }
}

$opt_area   = [];
$opt_lokasi = [];
$relasi_area_lokasi = [];

$sql_relasi = "SELECT DISTINCT
                   a.nama_area,
                   a.nama_lokasi,
                   COALESCE(m.nama_mitra, '') AS nama_mitra,
                   COALESCE(m.kategori_mitra, '') AS kategori_mitra
               FROM area_lokasi a
               LEFT JOIN mitra m ON COALESCE(NULLIF(a.kode_mitra, ''), a.id_mitra) = m.kode_mitra
               WHERE (m.status_mitra = 'Aktif' OR m.status_mitra IS NULL)
               ORDER BY a.nama_area ASC, a.nama_lokasi ASC";
$res_relasi = mysqli_query($conn, $sql_relasi);
if ($res_relasi) {
    while ($r = mysqli_fetch_assoc($res_relasi)) {
        $na = trim((string)($r['nama_area'] ?? ''));
        $nl = trim((string)($r['nama_lokasi'] ?? ''));
        $nm = trim((string)($r['nama_mitra'] ?? ''));
        $km = trim((string)($r['kategori_mitra'] ?? ''));

        if ($na !== '' && !in_array($na, $opt_area, true)) {
            $opt_area[] = $na;
        }
        if ($nl !== '' && !in_array($nl, $opt_lokasi, true)) {
            $opt_lokasi[] = $nl;
        }
        $relasi_area_lokasi[] = [
            'area'     => $na,
            'lokasi'   => $nl,
            'mitra'    => $nm,
            'kategori' => $km,
        ];
    }
}

// =========================================================================
// 3. QUERY DATASET GRAFIK PER AREA (SUMBU X = NAMA AREA)
// =========================================================================
$query_chart_area = "SELECT 
                        a.nama_area,
                        COUNT(CASE WHEN DATE(t.waktu_transaksi) = CURDATE() AND t.status_transaksi = 'Berhasil' THEN 1 END) AS traffic_harian,
                        COUNT(CASE WHEN MONTH(t.waktu_transaksi) = MONTH(CURDATE()) AND YEAR(t.waktu_transaksi) = YEAR(CURDATE()) AND t.status_transaksi = 'Berhasil' THEN 1 END) AS traffic_bulanan,
                        COALESCE(SUM(CASE WHEN DATE(t.waktu_transaksi) = CURDATE() AND t.status_transaksi = 'Berhasil' THEN t.nominal ELSE 0 END), 0) AS pend_harian,
                        COALESCE(SUM(CASE WHEN MONTH(t.waktu_transaksi) = MONTH(CURDATE()) AND YEAR(t.waktu_transaksi) = YEAR(CURDATE()) AND t.status_transaksi = 'Berhasil' THEN t.nominal ELSE 0 END), 0) AS pend_bulanan
                    FROM area_lokasi a
                    LEFT JOIN transaksi t ON a.id_area = t.id_area
                    GROUP BY a.nama_area
                    ORDER BY a.nama_area ASC";

$res_chart_area     = mysqli_query($conn, $query_chart_area);
$area_labels        = [];
$traffic_harian     = [];
$traffic_bulanan    = [];
$pendapatan_harian  = [];
$pendapatan_bulanan = [];

while ($ca = mysqli_fetch_assoc($res_chart_area)) {
    $area_labels[]        = $ca['nama_area'];
    $traffic_harian[]     = (int)$ca['traffic_harian'];
    $traffic_bulanan[]    = (int)$ca['traffic_bulanan'];
    $pendapatan_harian[]  = (float)$ca['pend_harian'];
    $pendapatan_bulanan[] = (float)$ca['pend_bulanan'];
}

// =========================================================================
// 4. LABEL STATIS: JAM 00 - 23 DAN BULAN
// =========================================================================
$jam_labels = [];
for ($i = 0; $i <= 23; $i++) {
    $jam_labels[] = str_pad((string)$i, 2, '0', STR_PAD_LEFT);
}
$bulan_nama = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

// =========================================================================
// 5. QUERY SEBARAN & PERFORMA TICKETING PER AREA
// =========================================================================
$sebaran_data = ambilDataSebaranMitra($conn);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - JMTO Ticketing</title>
    <link rel="stylesheet" href="../style.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <style>
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
            gap: 10px;
            flex-wrap: wrap;
        }
        .chart-controls-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .chart-card .toggle-buttons {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .chart-card .toggle-buttons button {
            border: none;
            background: transparent;
            padding: 7px 16px;
            border-radius: 7px;
            font-family: 'Poppins', sans-serif;
            font-size: 12px;
            font-weight: 500;
            color: #475569;
            cursor: pointer;
            transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
        }
        .chart-card .toggle-buttons button:hover:not(.active) {
            background: #eef3f9;
            color: #004687;
        }
        .chart-card .toggle-buttons button.active {
            background: #004b87;
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 2px 6px rgba(0, 75, 135, 0.28);
        }

        .stats-grid {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 22px !important;
            margin-bottom: 24px;
        }
        .stats-grid .stat-card {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: flex-start !important;
            gap: 14px !important;
            min-height: 142px !important;
            height: auto !important;
            padding: 22px 26px !important;
            background: #004080 !important;
            border-radius: 16px !important;
            color: #ffffff !important;
            text-decoration: none !important;
            box-shadow: 0 6px 14px rgba(0, 64, 128, 0.22) !important;
            box-sizing: border-box;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .stats-grid a.stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 22px rgba(0, 64, 128, 0.32) !important;
        }
        .stats-grid .stat-card .card-icon {
            flex: 0 0 36% !important;
            max-width: 36%;
            display: flex !important;
            align-items: center;
            justify-content: center;
            background: transparent !important;
            color: #ffffff !important;
            padding: 0;
            margin: 0;
        }
        .stats-grid .stat-card .card-icon svg {
            width: 58px;
            height: 58px;
            display: block;
        }
        .stats-grid .stat-card .card-info {
            display: flex !important;
            flex-direction: column;
            justify-content: center;
            gap: 4px;
            flex: 1 1 auto;
            min-width: 0;
        }
        .stats-grid .stat-card .card-label {
            font-size: 13px !important;
            font-weight: 600 !important;
            color: #ffffff !important;
            line-height: 1.3;
            margin: 0 !important;
        }
        .stats-grid .stat-card .card-value {
            font-size: clamp(22px, 1.7vw, 32px) !important;
            font-weight: 700 !important;
            color: #ffffff !important;
            line-height: 1.15;
            margin: 0 !important;
            white-space: nowrap;
        }
        .stats-grid .stat-card .card-trend {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11px !important;
            font-weight: 400;
            color: #d3deec !important;
            margin-top: 4px;
        }
        .stats-grid .stat-card .device-sub-badges {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 14px;
            margin-top: 6px;
        }
        .stats-grid .stat-card .device-sub-badges span {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 11px;
            font-weight: 500;
            color: #e3ebf5;
            white-space: nowrap;
        }
        .stats-grid .stat-card .device-sub-badges .dev-ic {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #ffffff;
            color: #004080;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .stats-grid .stat-card .device-sub-badges .dev-ic svg {
            width: 16px;
            height: 16px;
            display: block;
        }
        @media (max-width: 992px) {
            .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        }
        @media (max-width: 600px) {
            .stats-grid { grid-template-columns: 1fr !important; }
            .stats-grid .stat-card .card-icon { flex: 0 0 90px !important; max-width: 90px; }
        }

        .range-picker { position: relative; }
        .range-picker input {
            width: 100%;
            box-sizing: border-box;
            height: 40px;
            padding: 0 38px 0 16px;
            border: 1px solid #d0d7de;
            border-radius: 6px;
            background: #ffffff;
            font-family: 'Poppins', sans-serif;
            font-size: 12px;
            color: #1e293b;
            cursor: pointer;
        }
        .range-picker input::placeholder { color: #6b7280; }
        .range-picker input:focus { outline: none; border-color: #004687; }
        .range-picker .range-icon {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #475569;
            font-size: 14px;
            pointer-events: none;
        }
        .range-popup {
            position: fixed;
            z-index: 1000;
            background: #fafafa;
            border-radius: 14px;
            padding: 16px 20px 14px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.18);
            overflow-y: auto;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        .range-popup[hidden] { display: none; }
        .rp-month + .rp-month { margin-top: 14px; }
        .rp-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            min-height: 28px;
            font-size: 15px;
            font-weight: 600;
            color: #111827;
            margin-bottom: 6px;
        }
        .rp-nav {
            border: none;
            background: transparent;
            width: 28px;
            height: 28px;
            border-radius: 6px;
            cursor: pointer;
            color: #475569;
            font-size: 13px;
        }
        .rp-nav:hover { background: #e5eaf1; }
        .rp-grid { display: grid; grid-template-columns: repeat(7, 1fr); row-gap: 2px; }
        .rp-dow {
            text-align: center;
            font-size: 10px;
            letter-spacing: 0.06em;
            color: #9ca3af;
            padding: 6px 0 8px;
        }
        .rp-day {
            border: none;
            background: transparent;
            height: 38px;
            padding: 0;
            cursor: pointer;
            font-family: inherit;
            font-size: 13px;
            color: #4b5563;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .rp-day span {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }
        .rp-day:hover span { background: #e5eaf1; }
        .rp-day.rp-today span { font-weight: 700; color: #004687; }
        .rp-day.rp-mid { background: #dbeafe; }
        .rp-day.rp-start span, .rp-day.rp-end span {
            background: #1a6fe8;
            color: #ffffff;
            font-weight: 600;
        }
        .rp-day.rp-start.rp-band { background: linear-gradient(to right, transparent 50%, #dbeafe 50%); }
        .rp-day.rp-end.rp-band { background: linear-gradient(to left, transparent 50%, #dbeafe 50%); }

        .sebaran-grid {
            display: grid;
            grid-template-columns: 1.55fr 1.1fr;
            gap: 22px;
            margin-top: 24px;
        }
        .sebaran-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 20px 22px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
            border: 1px solid #eef2f6;
        }
        .sebaran-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .sebaran-title-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sebaran-title {
            margin: 0;
            font-size: 16px;
            font-weight: 600;
            color: #004080;
        }
        .sebaran-legend {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 12px;
            color: #475569;
        }
        .legend-dot-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .sebaran-title-icon {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #b9c8dc;
            color: #334155;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
        }

        .legend-pin {
            width: 12px;
            height: 16px;
            display: block;
            flex-shrink: 0;
        }

        .custom-map-pin {
            background: transparent !important;
            border: none !important;
        }
        .custom-map-pin svg {
            filter: drop-shadow(0 2px 3px rgba(0, 0, 0, 0.35));
            display: block;
        }

        .mitra-pin-badge {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .mitra-pin-badge.green  { background: #bbf7d0; }
        .mitra-pin-badge.yellow { background: #fde68a; }
        .mitra-pin-badge.red    { background: #fecaca; }

        #mapSebaranMitra {
            width: 100%;
            height: 300px;
            border-radius: 12px;
            z-index: 1;
        }

        .search-mitra-box {
            width: 100%;
            box-sizing: border-box;
            height: 38px;
            padding: 0 12px;
            border: 1px solid #d0d7de;
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 12px;
            color: #1e293b;
            margin-bottom: 12px;
        }
        .search-mitra-box:focus {
            outline: none;
            border-color: #004687;
        }

        .status-mitra-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 252px;
            overflow-y: auto;
            padding-right: 2px;
        }
        .mitra-status-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 14px;
            border-radius: 10px;
            cursor: pointer;
            transition: transform 0.15s ease;
            border: 1px solid transparent;
        }
        .mitra-status-item:hover {
            transform: translateX(3px);
        }
        .mitra-status-item.green {
            background: #f8fafc;
            border-color: #e2e8f0;
        }
        .mitra-status-item.yellow {
            background: #fefce8;
            border-color: #fef08a;
        }
        .mitra-status-item.red {
            background: #fef2f2;
            border-color: #fecaca;
        }
        .mitra-item-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
            flex: 1;
        }
        .mitra-status-text {
            min-width: 0;
        }
        .mitra-status-nama {
            font-size: 13px;
            font-weight: 600;
            color: #111827;
            line-height: 1.3;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .mitra-status-sub {
            font-size: 11.5px;
            color: #4b5563;
            line-height: 1.35;
            margin-top: 2px;
        }
        .mitra-tiket-badge {
            flex-shrink: 0;
            background: #004080;
            color: #ffffff;
            font-size: 11.5px;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 20px;
            white-space: nowrap;
        }

        @media (max-width: 992px) {
            .sebaran-grid {
                grid-template-columns: 1fr;
            }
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
            <a href="dashboard.php" class="menu-item active">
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

            <div class="menu-group">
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
            <p class="welcome-text">Selamat Datang, <?= htmlspecialchars($_SESSION['nama_user'] ?? 'Admin'); ?>!</p>
            <h1 class="page-header-title">Dashboard</h1>
        </header>

        <!-- Filter Card 5 Input -->
        <section class="filter-card">
            <div class="filter-row">
                <div class="filter-group">
                    <label>Kategori Mitra</label>
                    <select id="filterKategori">
                        <option value="">Pilih kategori mitra</option>
                        <option value="Transportasi">Transportasi</option>
                        <option value="Wisata & Rekreasi">Wisata & Rekreasi</option>
                        <option value="Retail & F&B">Retail & F&B</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Mitra</label>
                    <select id="filterMitra">
                        <option value="">Pilih mitra</option>
                        <?php foreach ($opt_mitra_rows as $m): ?>
                            <option value="<?= htmlspecialchars($m['nama_mitra']); ?>" data-kategori="<?= htmlspecialchars($m['kategori_mitra'] ?? ''); ?>"><?= htmlspecialchars($m['nama_mitra']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Area</label>
                    <select id="filterArea">
                        <option value="">Pilih Area</option>
                        <?php foreach ($opt_area as $a): ?>
                            <option value="<?= htmlspecialchars($a); ?>"><?= htmlspecialchars($a); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="filter-row align-center" style="margin-top: 15px;">
                <div class="filter-group">
                    <label>Lokasi</label>
                    <select id="filterLokasi">
                        <option value="">Pilih lokasi</option>
                        <?php foreach ($opt_lokasi as $l): ?>
                            <option value="<?= htmlspecialchars($l); ?>"><?= htmlspecialchars($l); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Periode</label>
                    <div class="range-picker" id="rangePicker">
                        <input type="text" id="filterPeriode" placeholder="Pilih periode" readonly autocomplete="off" aria-haspopup="dialog">
                        <i class="fa-regular fa-calendar range-icon"></i>
                        <div class="range-popup" id="rangePopup" hidden></div>
                    </div>
                </div>
                <div class="filter-buttons">
                    <button type="button" class="btn-reset" onclick="resetDashboardFilter()">Reset</button>
                    <button type="button" class="btn-filter" onclick="applyDashboardFilter()">Filter</button>
                </div>
            </div>
        </section>

        <!-- 6 Stat Cards -->
        <section class="stats-grid">
            <a href="detailTransaksi.php" class="stat-card clickable-card">
                <div class="card-icon"><svg viewBox="0 0 48 48" fill="currentColor" aria-hidden="true"><g transform="rotate(-20 24 24)"><mask id="mTicket" maskUnits="userSpaceOnUse" x="-20" y="-20" width="90" height="90"><rect x="-20" y="-20" width="90" height="90" fill="#fff"/><circle cx="3" cy="24" r="3.8" fill="#000"/><circle cx="45" cy="24" r="3.8" fill="#000"/><rect x="15" y="17.2" width="18" height="3" rx="1.2" fill="#000"/><rect x="15" y="22.5" width="18" height="3" rx="1.2" fill="#000"/><rect x="15" y="27.8" width="18" height="3" rx="1.2" fill="#000"/></mask><rect x="3" y="12" width="42" height="24" rx="5.5" mask="url(#mTicket)"/></g></svg></div>
                <div class="card-info">
                    <span class="card-label">Total Transaksi</span>
                    <h2 class="card-value" id="statTransaksi"><?= number_format($total_transaksi, 0, ',', '.'); ?></h2>
                    <span class="card-trend"><i class="fa-solid fa-database"></i> Data real-time</span>
                </div>
            </a>

            <div class="stat-card">
                <div class="card-icon"><svg viewBox="0 0 48 48" fill="currentColor" aria-hidden="true"><g transform="rotate(-8 24 18)"><mask id="mGate" maskUnits="userSpaceOnUse" x="-20" y="-20" width="90" height="90"><rect x="-20" y="-20" width="90" height="90" fill="#fff"/><rect x="9" y="9.5" width="26" height="9" rx="1.6" fill="#000"/></mask><rect x="4" y="5" width="36" height="22" rx="3.6" mask="url(#mGate)"/><rect x="15" y="12" width="14" height="13" rx="1.3"/></g><path d="M24 45V33.5M19 38.5l5-5 5 5" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
                <div class="card-info">
                    <span class="card-label">Gate Aktif</span>
                    <h2 class="card-value" id="statGate"><?= $total_gate; ?></h2>
                </div>
            </div>

            <a href="daftarArea.php" class="stat-card clickable-card">
                <div class="card-icon"><svg viewBox="0 0 48 48" fill="currentColor" aria-hidden="true"><mask id="mPin" maskUnits="userSpaceOnUse" x="-20" y="-20" width="90" height="90"><rect x="-20" y="-20" width="90" height="90" fill="#fff"/><circle cx="24" cy="16.5" r="5.4" fill="#000"/></mask><path d="M24 3C16.3 3 10 9.2 10 16.8 10 26.8 24 38 24 38S38 26.8 38 16.8C38 9.2 31.7 3 24 3z" mask="url(#mPin)"/><ellipse cx="24" cy="38" rx="18.5" ry="5.4" fill="none" stroke="currentColor" stroke-width="2"/></svg></div>
                <div class="card-info">
                    <span class="card-label">Area</span>
                    <h2 class="card-value" id="statArea"><?= $total_area; ?></h2>
                </div>
            </a>

            <a href="daftarMitra.php" class="stat-card clickable-card">
                <div class="card-icon"><svg viewBox="0 0 48 48" fill="currentColor" aria-hidden="true"><circle cx="12" cy="11" r="4.8"/><path d="M3.5 26c0-5 3.8-8 8.5-8s8.5 3 8.5 8z"/><circle cx="36" cy="31" r="4.8"/><path d="M27.5 46c0-5 3.8-8 8.5-8s8.5 3 8.5 8z"/><path d="M25 31A11 11 0 0 1 36 20M18 31A18 18 0 0 1 36 13" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/></svg></div>
                <div class="card-info">
                    <span class="card-label">Mitra Aktif</span>
                    <h2 class="card-value" id="statMitra"><?= $total_mitra; ?></h2>
                </div>
            </a>

            <a href="monitoringArea.php" class="stat-card clickable-card">
                <div class="card-icon"><svg viewBox="0 0 48 48" fill="currentColor" aria-hidden="true"><mask id="mProj" maskUnits="userSpaceOnUse" x="-20" y="-20" width="90" height="90"><rect x="-20" y="-20" width="90" height="90" fill="#fff"/><circle cx="28" cy="22.5" r="7.2" fill="#000"/><circle cx="11" cy="22.5" r="1.9" fill="#000"/></mask><rect x="3" y="11" width="42" height="23" rx="6.5" mask="url(#mProj)"/><circle cx="28" cy="22.5" r="3.5"/><rect x="22" y="36" width="12" height="3.2" rx="1.6"/></svg></div>
                <div class="card-info">
                    <span class="card-label">Perangkat Aktif</span>
                    <div class="device-sub-badges">
                        <span><i class="dev-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="6" height="14" rx="1.5"/><circle cx="9" cy="10.5" r="1"/><line x1="10" y1="10.5" x2="21" y2="10.5"/><line x1="9.8" y1="11.3" x2="17" y2="18"/><line x1="8.6" y1="11.6" x2="12" y2="20"/></svg></i> <?= $total_turnstile; ?> Turnstile</span>
                        <span><i class="dev-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 8.5l12-3.5 2.2 6.3-12 3.5z"/><path d="M16 8l4.5-1.2v4.6L17.6 12"/><path d="M7.5 15.3V20H13"/></svg></i> <?= $total_cctv; ?> CCTV</span>
                    </div>
                </div>
            </a>

            <a href="rekapTransaksi.php" class="stat-card clickable-card">
                <div class="card-icon"><svg viewBox="0 0 48 48" fill="currentColor" aria-hidden="true"><path d="M5 20L15 10l7 6L34 5" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M26 4.6h8.4V13" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/><g transform="rotate(-8 24 35)"><mask id="mMoney" maskUnits="userSpaceOnUse" x="-20" y="-20" width="90" height="90"><rect x="-20" y="-20" width="90" height="90" fill="#fff"/><circle cx="24" cy="35" r="6.4" fill="#000"/><circle cx="10.5" cy="35" r="1.9" fill="#000"/><circle cx="37.5" cy="35" r="1.9" fill="#000"/></mask><rect x="4" y="26" width="40" height="18" rx="3.2" mask="url(#mMoney)"/><circle cx="24" cy="35" r="3.1"/></g></svg></div>
                <div class="card-info">
                    <span class="card-label">Pendapatan</span>
                    <h2 class="card-value" id="statPendapatan">Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?></h2>
                    <span class="card-trend"><i class="fa-solid fa-database"></i> Data real-time</span>
                </div>
            </a>
        </section>

        <!-- Charts Grid -->
        <section class="charts-grid">
            <!-- Chart 1: Traffic -->
            <div class="chart-card">
                <div class="chart-header">
                    <div class="chart-title-group">
                        <span class="chart-title-icon"><i class="fa-solid fa-arrow-right-arrow-left"></i></span>
                        <h3 class="chart-title">Traffic</h3>
                    </div>
                    <div class="chart-controls-right">
                        <div class="toggle-buttons">
                            <button type="button" class="active" onclick="switchTrafficPeriod('harian', this)">Harian</button>
                            <button type="button" onclick="switchTrafficPeriod('bulanan', this)">Bulanan</button>
                        </div>
                    </div>
                </div>
                <div class="chart-canvas-wrapper" style="height: 290px;">
                    <canvas id="trafficChart"></canvas>
                </div>
            </div>

            <!-- Chart 2: Pendapatan -->
            <div class="chart-card">
                <div class="chart-header">
                    <div class="chart-title-group">
                        <span class="chart-title-icon"><i class="fa-solid fa-chart-line"></i></span>
                        <h3 class="chart-title">Pendapatan</h3>
                    </div>
                    <div class="chart-controls-right">
                        <div class="toggle-buttons">
                            <button type="button" class="active" onclick="switchPendapatanPeriod('harian', this)">Harian</button>
                            <button type="button" onclick="switchPendapatanPeriod('bulanan', this)">Bulanan</button>
                        </div>
                    </div>
                </div>
                <div class="chart-canvas-wrapper" style="height: 290px;">
                    <canvas id="pendapatanChart"></canvas>
                </div>
            </div>
        </section>

        <!-- Sebaran Area & Performa Ticketing Area -->
        <section class="sebaran-grid">
            <div class="sebaran-card">
                <div class="sebaran-header">
                    <div class="sebaran-title-wrap">
                        <span class="sebaran-title-icon"><i class="fa-solid fa-globe"></i></span>
                        <h3 class="sebaran-title">Sebaran Area & Ticketing</h3>
                    </div>
                    <div class="sebaran-legend">
                        <span class="legend-dot-item">
                            <svg class="legend-pin" viewBox="0 0 24 32" aria-hidden="true"><path d="M12 0C5.4 0 0 5.3 0 11.8 0 20.6 12 32 12 32s12-11.4 12-20.2C24 5.3 18.6 0 12 0z" fill="#16a34a"/><circle cx="12" cy="11.5" r="4.6" fill="#ffffff"/></svg>
                            Normal
                        </span>
                        <span class="legend-dot-item">
                            <svg class="legend-pin" viewBox="0 0 24 32" aria-hidden="true"><path d="M12 0C5.4 0 0 5.3 0 11.8 0 20.6 12 32 12 32s12-11.4 12-20.2C24 5.3 18.6 0 12 0z" fill="#eab308"/><circle cx="12" cy="11.5" r="4.6" fill="#ffffff"/></svg>
                            Perhatian
                        </span>
                        <span class="legend-dot-item">
                            <svg class="legend-pin" viewBox="0 0 24 32" aria-hidden="true"><path d="M12 0C5.4 0 0 5.3 0 11.8 0 20.6 12 32 12 32s12-11.4 12-20.2C24 5.3 18.6 0 12 0z" fill="#dc2626"/><circle cx="12" cy="11.5" r="4.6" fill="#ffffff"/></svg>
                            Gangguan
                        </span>
                    </div>
                </div>
                <div id="mapSebaranMitra"></div>
            </div>

            <div class="sebaran-card">
                <div class="sebaran-header">
                    <div class="sebaran-title-wrap">
                        <span class="sebaran-title-icon"><i class="fa-solid fa-location-dot"></i></span>
                        <h3 class="sebaran-title">Performa Tiket Area</h3>
                    </div>
                </div>
                <input type="text" id="cariStatusMitra" class="search-mitra-box" placeholder="Cari Area, Lokasi, atau Mitra...">
                <div id="daftarStatusMitra" class="status-mitra-list"></div>
            </div>
        </section>
    </main>
</div>

<script>
function toggleDropdown(element) {
    element.parentElement.classList.toggle('active');
}

// ===== Filter bertingkat: Kategori Mitra -> Mitra -> Area -> Lokasi =====
const selKategori = document.getElementById('filterKategori');
const selMitra    = document.getElementById('filterMitra');
const selArea     = document.getElementById('filterArea');
const selLokasi   = document.getElementById('filterLokasi');

const semuaMitra = Array.from(selMitra.options)
    .filter(o => o.value !== '')
    .map(o => ({ nama: o.value, kategori: o.dataset.kategori || '' }));

const semuaArea   = Array.from(selArea.options)
    .filter(o => o.value !== '')
    .map(o => o.value);

const semuaLokasi = Array.from(selLokasi.options)
    .filter(o => o.value !== '')
    .map(o => o.value);

const relasiAreaLokasi = <?= json_encode($relasi_area_lokasi); ?>;

function isiSelectOpsi(selectEl, items, defaultText, emptyText = '') {
    const dipilih = selectEl.value;
    selectEl.innerHTML = '';

    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = (items.length === 0 && emptyText) ? emptyText : defaultText;
    selectEl.appendChild(placeholder);

    items.forEach(val => {
        const opt = document.createElement('option');
        opt.value = val;
        opt.textContent = val;
        selectEl.appendChild(opt);
    });

    selectEl.value = items.includes(dipilih) ? dipilih : '';
}

function sinkronkanFilterBertingkat(source) {
    const kat = selKategori.value;

    // 1. Sinkronkan opsi Mitra berdasarkan Kategori Mitra
    const mitraCocok = semuaMitra.filter(m => !kat || m.kategori === kat);
    const dipilihMitra = selMitra.value;
    selMitra.innerHTML = '';

    const phMitra = document.createElement('option');
    phMitra.value = '';
    phMitra.textContent = (kat && mitraCocok.length === 0) ? 'Tidak ada mitra di kategori ini' : 'Pilih mitra';
    selMitra.appendChild(phMitra);

    mitraCocok.forEach(m => {
        const opt = document.createElement('option');
        opt.value = m.nama;
        opt.dataset.kategori = m.kategori;
        opt.textContent = m.nama;
        selMitra.appendChild(opt);
    });
    selMitra.value = mitraCocok.some(m => m.nama === dipilihMitra) ? dipilihMitra : '';

    const mtrAktif = selMitra.value;

    // 2. Sinkronkan opsi Area berdasarkan Kategori & Mitra
    const barisArea = relasiAreaLokasi.filter(r => {
        if (!r.area) return false;
        if (kat && r.kategori !== kat) return false;
        if (mtrAktif && r.mitra !== mtrAktif) return false;
        return true;
    });
    const areaTersedia = (kat || mtrAktif)
        ? [...new Set(barisArea.map(r => r.area))]
        : semuaArea;
    isiSelectOpsi(selArea, areaTersedia, 'Pilih Area', 'Tidak ada area tersedia');

    const areAktif = selArea.value;

    // 3. Sinkronkan opsi Lokasi berdasarkan Kategori, Mitra, dan Area
    const barisLokasi = relasiAreaLokasi.filter(r => {
        if (!r.lokasi) return false;
        if (kat && r.kategori !== kat) return false;
        if (mtrAktif && r.mitra !== mtrAktif) return false;
        if (areAktif && r.area !== areAktif) return false;
        return true;
    });
    const lokasiTersedia = (kat || mtrAktif || areAktif)
        ? [...new Set(barisLokasi.map(r => r.lokasi))]
        : semuaLokasi;

    if (source === 'area') {
        selLokasi.value = '';
    }
    isiSelectOpsi(selLokasi, lokasiTersedia, 'Pilih lokasi', 'Tidak ada lokasi tersedia');
}

selKategori.addEventListener('change', () => sinkronkanFilterBertingkat('kategori'));
selMitra.addEventListener('change', () => sinkronkanFilterBertingkat('mitra'));
selArea.addEventListener('change', () => sinkronkanFilterBertingkat('area'));

// DATASET DINAMIS DARI DATABASE MYSQL
const initialStats = {
    transaksi: "<?= number_format($total_transaksi, 0, ',', '.'); ?>",
    gate: "<?= $total_gate; ?>",
    area: "<?= $total_area; ?>",
    mitra: "<?= $total_mitra; ?>",
    pendapatan: "Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?>"
};

const initialSebaran = <?= json_encode($sebaran_data); ?>;

const areaDataset = {
    labels: <?= json_encode($area_labels); ?>,
    trafficHarian: <?= json_encode($traffic_harian); ?>,
    trafficBulanan: <?= json_encode($traffic_bulanan); ?>,
    pendapatanHarian: <?= json_encode($pendapatan_harian); ?>,
    pendapatanBulanan: <?= json_encode($pendapatan_bulanan); ?>
};

const jamLabels   = <?= json_encode($jam_labels); ?>;
const bulanLabels = <?= json_encode($bulan_nama); ?>;

const bulanPanjang  = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const sekarang      = new Date();
const labelHariIni  = sekarang.getDate() + ' ' + bulanLabels[sekarang.getMonth()] + ' ' + sekarang.getFullYear();
const labelBulanIni = bulanPanjang[sekarang.getMonth()] + ' ' + sekarang.getFullYear();

let isFiltered       = false;
let periodLabel      = 'Semua Waktu';
let filteredData     = null;
let trafficPeriod    = 'harian';
let pendapatanPeriod = 'harian';

function formatHourlyTooltipTitle(context) {
    const chart  = context[0].chart;
    const label  = context[0].label;
    const period = (chart.canvas.id === 'trafficChart') ? trafficPeriod : pendapatanPeriod;
    if (isFiltered && period === 'harian') {
        return `Jam ${label}:00 - ${label}:59`;
    }
    if (!isFiltered) {
        return `${label} · ${period === 'harian' ? 'Hari ini' : 'Bulan ini'}`;
    }
    return label;
}

function formatAkumulasiNote(ctx) {
    if (!isFiltered) return '';
    const rentang = (periodLabel && periodLabel !== 'Semua Waktu') ? periodLabel : 'seluruh data';
    return 'Akumulasi ' + rentang;
}

const COLOR_BAR       = '#FFE580';
const COLOR_BAR_HOVER = '#F2C400';
const COLOR_LINE      = '#F7D95A';
const COLOR_LINE_DARK = '#C99A00';

Chart.defaults.font.family = "'Poppins', sans-serif";
Chart.defaults.color = '#6b7280';

const plotAreaBg = {
    id: 'plotAreaBg',
    beforeDraw(chart) {
        const { ctx, chartArea } = chart;
        if (!chartArea) return;
        ctx.save();
        ctx.fillStyle = '#f8fafc';
        ctx.fillRect(chartArea.left, chartArea.top, chartArea.right - chartArea.left, chartArea.bottom - chartArea.top);
        ctx.restore();
    }
};

function xAxisTitlePlugin(getPeriod) {
    return {
        id: 'xAxisTitleAuto',
        beforeUpdate(chart) {
            const p = getPeriod();
            let text;
            if (isFiltered) {
                text = (p === 'harian') ? 'Total per jam · ' + periodLabel : 'Total per bulan · ' + periodLabel;
            } else {
                text = (p === 'harian') ? 'Area · Hari ini (' + labelHariIni + ')' : 'Area · Bulan ini (' + labelBulanIni + ')';
            }
            chart.options.scales.x.title.text = text;
        }
    };
}

function makeXScale() {
    return {
        grid: { display: false },
        border: { display: false },
        ticks: { maxRotation: 0, minRotation: 0, autoSkip: false, font: { size: 11 } },
        title: { display: true, text: 'Area', color: '#111827', font: { size: 11, weight: '600' }, padding: { top: 10 } }
    };
}

const emptyNote = {
    id: 'emptyNote',
    afterDraw(chart) {
        const data = chart.data.datasets[0].data;
        if (data.some(v => v > 0)) return;
        const period = (chart.canvas.id === 'trafficChart') ? trafficPeriod : pendapatanPeriod;
        const pesan  = isFiltered ? 'Belum ada transaksi pada periode ini'
                     : (period === 'harian' ? 'Belum ada transaksi hari ini' : 'Belum ada transaksi bulan ini');
        const { ctx, chartArea } = chart;
        ctx.save();
        ctx.fillStyle = '#9ca3af';
        ctx.font = "500 13px 'Poppins', sans-serif";
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(pesan, (chartArea.left + chartArea.right) / 2, (chartArea.top + chartArea.bottom) / 2);
        ctx.restore();
    }
};

const tooltipStyle = {
    backgroundColor: '#004b87',
    padding: 12,
    cornerRadius: 10,
    displayColors: false,
    titleFont: { size: 12, weight: '600' },
    bodyFont: { size: 12 }
};

const legendStyle = {
    align: 'end',
    position: 'top',
    labels: { usePointStyle: true, pointStyle: 'rect', boxWidth: 10, boxHeight: 10 }
};

const hoverCursor = (evt, els) => {
    evt.native.target.style.cursor = els.length ? 'pointer' : 'default';
};

// TRAFFIC (BAR)
const ctxTraffic = document.getElementById('trafficChart').getContext('2d');
const trafficChart = new Chart(ctxTraffic, {
    type: 'bar',
    data: {
        labels: areaDataset.labels,
        datasets: [{
            label: 'Pengunjung',
            data: areaDataset.trafficHarian,
            backgroundColor: COLOR_BAR,
            hoverBackgroundColor: COLOR_BAR_HOVER,
            borderRadius: { topLeft: 6, topRight: 6 },
            borderSkipped: false,
            maxBarThickness: 30
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 700, easing: 'easeOutQuart' },
        interaction: { mode: 'index', intersect: false },
        onHover: hoverCursor,
        plugins: {
            legend: legendStyle,
            tooltip: {
                ...tooltipStyle,
                callbacks: {
                    title: formatHourlyTooltipTitle,
                    label: ctx => `Total Pengunjung: ${ctx.parsed.y.toLocaleString('id-ID')} orang`,
                    afterLabel: formatAkumulasiNote
                }
            }
        },
        scales: {
            x: makeXScale(),
            y: {
                beginAtZero: true,
                border: { display: false },
                grid: { color: '#e5e7eb' },
                ticks: { precision: 0 }
            }
        }
    },
    plugins: [plotAreaBg, emptyNote, xAxisTitlePlugin(() => trafficPeriod)]
});

// PENDAPATAN (LINE)
const ctxPendapatan = document.getElementById('pendapatanChart').getContext('2d');
const pendapatanChart = new Chart(ctxPendapatan, {
    type: 'line',
    data: {
        labels: areaDataset.labels,
        datasets: [{
            label: 'Pendapatan',
            data: areaDataset.pendapatanHarian,
            borderColor: COLOR_LINE,
            borderWidth: 3,
            tension: 0.35,
            fill: true,
            backgroundColor: function (context) {
                const { ctx, chartArea } = context.chart;
                if (!chartArea) return 'rgba(247,217,90,0.2)';
                const g = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                g.addColorStop(0, 'rgba(247,217,90,0.45)');
                g.addColorStop(1, 'rgba(247,217,90,0.02)');
                return g;
            },
            pointBackgroundColor: COLOR_LINE,
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            pointRadius: 5,
            pointHoverRadius: 8,
            pointHoverBackgroundColor: COLOR_LINE_DARK,
            pointHoverBorderColor: '#ffffff',
            pointHoverBorderWidth: 3
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 800, easing: 'easeOutQuart' },
        interaction: { mode: 'index', intersect: false },
        onHover: hoverCursor,
        plugins: {
            legend: legendStyle,
            tooltip: {
                ...tooltipStyle,
                callbacks: {
                    title: formatHourlyTooltipTitle,
                    label: ctx => `Total Pendapatan: Rp ${ctx.parsed.y.toLocaleString('id-ID')}`,
                    afterLabel: formatAkumulasiNote
                }
            }
        },
        scales: {
            x: makeXScale(),
            y: {
                beginAtZero: true,
                border: { display: false },
                grid: { color: '#e5e7eb' },
                ticks: {
                    callback: v => v >= 1000000 ? (v / 1000000).toLocaleString('id-ID') + ' jt'
                               : v >= 1000    ? (v / 1000).toLocaleString('id-ID') + ' rb'
                               : v
                }
            }
        }
    },
    plugins: [plotAreaBg, emptyNote, xAxisTitlePlugin(() => pendapatanPeriod)]
});

function renderTrafficChart() {
    if (!isFiltered || !filteredData) {
        trafficChart.data.labels = areaDataset.labels;
        trafficChart.data.datasets[0].data = (trafficPeriod === 'harian') ? areaDataset.trafficHarian : areaDataset.trafficBulanan;
    } else if (trafficPeriod === 'harian') {
        trafficChart.data.labels = jamLabels;
        trafficChart.data.datasets[0].data = filteredData.traffic;
    } else {
        trafficChart.data.labels = bulanLabels;
        trafficChart.data.datasets[0].data = filteredData.bulan_traffic;
    }
    trafficChart.update();
}

function renderPendapatanChart() {
    if (!isFiltered || !filteredData) {
        pendapatanChart.data.labels = areaDataset.labels;
        pendapatanChart.data.datasets[0].data = (pendapatanPeriod === 'harian') ? areaDataset.pendapatanHarian : areaDataset.pendapatanBulanan;
    } else if (pendapatanPeriod === 'harian') {
        pendapatanChart.data.labels = jamLabels;
        pendapatanChart.data.datasets[0].data = filteredData.pendapatan;
    } else {
        pendapatanChart.data.labels = bulanLabels;
        pendapatanChart.data.datasets[0].data = filteredData.bulan_pendapatan;
    }
    pendapatanChart.update();
}

function switchTrafficPeriod(period, btn) {
    trafficPeriod = period;
    btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderTrafficChart();
}

function switchPendapatanPeriod(period, btn) {
    pendapatanPeriod = period;
    btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderPendapatanChart();
}

async function applyDashboardFilter() {
    const range  = rangePicker.getRange();
    const params = new URLSearchParams();
    params.set('ajax', '1');

    if (range) {
        params.set('dari', range.from);
        params.set('sampai', range.to);
    }

    const kat = selKategori.value;
    const mtr = selMitra.value;
    const are = selArea.value;
    const lok = selLokasi.value;
    if (kat) params.set('kategori', kat);
    if (mtr) params.set('mitra', mtr);
    if (are) params.set('area', are);
    if (lok) params.set('lokasi', lok);

    const btn = document.querySelector('.filter-buttons .btn-filter');
    try {
        btn.disabled = true;
        const res = await fetch('dashboard.php?' + params.toString(), { credentials: 'same-origin' });
        const data = await res.json();
        if (!res.ok || data.error) throw new Error(data.error || ('HTTP ' + res.status));
        filteredData = data;
    } catch (err) {
        console.error(err);
        alert('Data periode gagal dimuat: ' + err.message);
        return;
    } finally {
        btn.disabled = false;
    }

    if (filteredData.stats) {
        document.getElementById('statTransaksi').innerText  = filteredData.stats.transaksi;
        document.getElementById('statGate').innerText       = filteredData.stats.gate;
        document.getElementById('statArea').innerText       = filteredData.stats.area;
        document.getElementById('statMitra').innerText      = filteredData.stats.mitra;
        document.getElementById('statPendapatan').innerText = filteredData.stats.pendapatan;
    }

    if (filteredData.sebaran && typeof window.updateSebaranMitra === 'function') {
        window.updateSebaranMitra(filteredData.sebaran);
    }

    periodLabel = rangePicker.label() || 'Semua Waktu';
    isFiltered = true;
    renderTrafficChart();
    renderPendapatanChart();
}

function resetDashboardFilter() {
    selKategori.value = "";
    selMitra.value = "";
    selArea.value = "";
    selLokasi.value = "";
    sinkronkanFilterBertingkat('reset');
    document.getElementById('filterPeriode').value = "";
    isFiltered   = false;
    filteredData = null;
    periodLabel  = 'Semua Waktu';
    rangePicker.clear();
    document.getElementById('statTransaksi').innerText  = initialStats.transaksi;
    document.getElementById('statGate').innerText       = initialStats.gate;
    document.getElementById('statArea').innerText       = initialStats.area;
    document.getElementById('statMitra').innerText      = initialStats.mitra;
    document.getElementById('statPendapatan').innerText = initialStats.pendapatan;
    if (typeof window.updateSebaranMitra === 'function') {
        window.updateSebaranMitra(initialSebaran);
    }
    renderTrafficChart();
    renderPendapatanChart();
}

// ===== Kalender rentang tanggal (Periode) =====
const rangePicker = (function () {
    const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const DAYS   = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];
    const input  = document.getElementById('filterPeriode');
    const popup  = document.getElementById('rangePopup');
    let from = null, to = null;
    let viewYear = 0, viewMonth = 0;

    const pad      = n => String(n).padStart(2, '0');
    const iso      = (y, m, d) => `${y}-${pad(m + 1)}-${pad(d)}`;
    const show     = s => `${s.slice(8, 10)}/${s.slice(5, 7)}/${s.slice(0, 4)}`;
    const todayIso = (() => { const n = new Date(); return iso(n.getFullYear(), n.getMonth(), n.getDate()); })();

    function label() {
        if (!from) return '';
        const end = to || from;
        return end === from ? show(from) : `${show(from)} - ${show(end)}`;
    }

    function resetView() {
        const ref   = from ? new Date(from + 'T00:00:00') : new Date();
        const first = from ? new Date(ref.getFullYear(), ref.getMonth(), 1) : new Date(ref.getFullYear(), ref.getMonth() - 1, 1);
        viewYear  = first.getFullYear();
        viewMonth = first.getMonth();
    }

    function monthHtml(y, m, nav) {
        const firstDow = new Date(y, m, 1).getDay();
        const total    = new Date(y, m + 1, 0).getDate();
        const end      = to || from;
        const ranged   = from && end && from !== end;

        let h = `<div class="rp-month"><div class="rp-head"><span>${MONTHS[m]} ${y}</span>`;
        if (nav === 'prev') h += '<button type="button" class="rp-nav" data-nav="-1" aria-label="Bulan sebelumnya"><i class="fa-solid fa-chevron-up"></i></button>';
        if (nav === 'next') h += '<button type="button" class="rp-nav" data-nav="1" aria-label="Bulan berikutnya"><i class="fa-solid fa-chevron-down"></i></button>';
        h += '</div><div class="rp-grid">';
        h += DAYS.map(d => `<div class="rp-dow">${d}</div>`).join('');

        for (let i = 0; i < firstDow; i++) h += '<div></div>';
        for (let d = 1; d <= total; d++) {
            const s = iso(y, m, d);
            let cls = 'rp-day';
            if (from && s === from) cls += ' rp-start' + (ranged ? ' rp-band' : '');
            if (end && s === end)   cls += ' rp-end' + (ranged ? ' rp-band' : '');
            if (ranged && s > from && s < end) cls += ' rp-mid';
            if (s === todayIso) cls += ' rp-today';
            h += `<button type="button" class="${cls}" data-d="${s}"><span>${d}</span></button>`;
        }
        return h + '</div></div>';
    }

    function render() {
        const nm = viewMonth === 11 ? 0 : viewMonth + 1;
        const ny = viewMonth === 11 ? viewYear + 1 : viewYear;
        popup.innerHTML = monthHtml(viewYear, viewMonth, 'prev') + monthHtml(ny, nm, 'next');
    }

    function position() {
        const r = input.getBoundingClientRect();
        popup.style.top       = (r.bottom + 6) + 'px';
        popup.style.left      = r.left + 'px';
        popup.style.width     = Math.min(Math.max(r.width, 340), 440) + 'px';
        popup.style.maxHeight = Math.max(260, window.innerHeight - r.bottom - 20) + 'px';
    }

    function open() { resetView(); render(); popup.hidden = false; position(); }
    function close() { popup.hidden = true; }

    function pick(s) {
        if (!from || to) {
            from = s;
            to   = null;
            input.value = label();
            render();
        } else {
            if (s < from) { to = from; from = s; } else { to = s; }
            input.value = label();
            close();
        }
    }

    input.addEventListener('click', e => { e.stopPropagation(); popup.hidden ? open() : close(); });
    input.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === 'ArrowDown') { e.preventDefault(); if (popup.hidden) open(); }
        if (e.key === 'Escape') close();
    });

    popup.addEventListener('click', e => {
        e.stopPropagation();
        const nav = e.target.closest('[data-nav]');
        if (nav) {
            const first = new Date(viewYear, viewMonth + parseInt(nav.dataset.nav), 1);
            viewYear  = first.getFullYear();
            viewMonth = first.getMonth();
            render();
            return;
        }
        const day = e.target.closest('[data-d]');
        if (day) pick(day.dataset.d);
    });

    document.addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
    window.addEventListener('resize', () => { if (!popup.hidden) position(); });
    window.addEventListener('scroll', () => { if (!popup.hidden) position(); }, true);

    return {
        getRange: () => from ? { from: from, to: to || from } : null,
        label: label,
        clear: () => { from = null; to = null; input.value = ''; close(); }
    };
})();

// ===== Sebaran Area (Peta Pin Warna per Area) & Performa Ticketing Area =====
(function () {
    const normalizeSebaran = raw => ({
        areas: Array.isArray(raw && raw.areas) ? raw.areas : []
    });

    let sebaranState = normalizeSebaran(initialSebaran);
    const listEl     = document.getElementById('daftarStatusMitra');
    const searchEl   = document.getElementById('cariStatusMitra');
    const mapEl      = document.getElementById('mapSebaranMitra');

    if (!listEl || !mapEl || typeof L === 'undefined') return;

    const map = L.map('mapSebaranMitra').setView([-2.5489, 118.0149], 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const pinWarna = {
        green:  '#16a34a',
        yellow: '#eab308',
        red:    '#dc2626'
    };

    const markerLayer = L.layerGroup().addTo(map);
    let markersByArea = {};

    function pinSvg(color, w, h) {
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 32" width="${w}" height="${h}">
            <path d="M12 0C5.4 0 0 5.3 0 11.8 0 20.6 12 32 12 32s12-11.4 12-20.2C24 5.3 18.6 0 12 0z" fill="${color}"/>
            <circle cx="12" cy="11.5" r="4.6" fill="#ffffff"/>
        </svg>`;
    }

    function buatPinIcon(status) {
        const warna = pinWarna[status] || '#16a34a';
        return L.divIcon({
            className: 'custom-map-pin',
            html: pinSvg(warna, 26, 34),
            iconSize: [26, 34],
            iconAnchor: [13, 34],
            popupAnchor: [0, -30]
        });
    }

    function hitungKoordinatTerpisah(areas) {
        const usedCount = {};
        return areas.map(item => {
            if (typeof item.lat !== 'number' || typeof item.lng !== 'number') {
                return { ...item, mapLat: null, mapLng: null };
            }
            const coordKey = `${item.lat.toFixed(4)},${item.lng.toFixed(4)}`;
            const idx = usedCount[coordKey] || 0;
            usedCount[coordKey] = idx + 1;

            if (idx === 0) {
                return { ...item, mapLat: item.lat, mapLng: item.lng };
            }
            const angle = idx * 2.1;
            const radius = 0.012 * Math.ceil(idx / 2);
            return {
                ...item,
                mapLat: item.lat + Math.sin(angle) * radius,
                mapLng: item.lng + Math.cos(angle) * radius
            };
        });
    }

    function renderMarkers(areas) {
        markerLayer.clearLayers();
        markersByArea = {};

        const positionedAreas = hitungKoordinatTerpisah(areas);
        const bounds = [];

        positionedAreas.forEach(item => {
            if (typeof item.mapLat === 'number' && typeof item.mapLng === 'number') {
                const marker = L.marker([item.mapLat, item.mapLng], { icon: buatPinIcon(item.status) })
                    .addTo(markerLayer)
                    .bindPopup(
                        `<div style="min-width:195px;">` +
                        `<strong style="font-size:13px;color:#004080;">${item.judul_area}</strong><br>` +
                        `<span style="font-size:11.5px;color:#64748b;">Mitra: ${item.nama_mitra}</span>` +
                        `<hr style="margin:6px 0;border:0;border-top:1px solid #e2e8f0;">` +
                        `<div style="font-size:12px;"><strong>${item.tiket_badge}</strong></div>` +
                        `<div style="font-size:12px;">Pendapatan: <strong>${item.pendapatan_rp}</strong></div>` +
                        `<div style="font-size:11px;color:#64748b;margin-top:2px;">Status: ${item.status_device}</div>` +
                        `</div>`
                    );
                markersByArea[item.id_key] = marker;
                bounds.push([item.mapLat, item.mapLng]);
            }
        });

        if (bounds.length === 1) {
            map.setView(bounds[0], 11);
        } else if (bounds.length > 1) {
            map.fitBounds(bounds, { padding: [36, 36], maxZoom: 12 });
        }
    }

    function renderList(areas) {
        listEl.innerHTML = '';
        if (!areas.length) {
            listEl.innerHTML = '<div style="font-size:12px;color:#6b7280;padding:8px 2px;">Area tidak ditemukan.</div>';
            return;
        }

        areas.forEach(item => {
            const row = document.createElement('div');
            row.className = `mitra-status-item ${item.status}`;
            row.innerHTML = `
                <div class="mitra-item-left">
                    <span class="mitra-pin-badge ${item.status}">${pinSvg(pinWarna[item.status] || '#16a34a', 14, 18)}</span>
                    <div class="mitra-status-text">
                        <div class="mitra-status-nama">${item.judul_area}</div>
                        <div class="mitra-status-sub">${item.keterangan}</div>
                    </div>
                </div>
                <span class="mitra-tiket-badge">${item.tiket_badge}</span>
            `;

            row.addEventListener('click', () => {
                const targetMarker = markersByArea[item.id_key];
                if (targetMarker) {
                    map.flyTo(targetMarker.getLatLng(), 12);
                    targetMarker.openPopup();
                } else if (typeof item.lat === 'number' && typeof item.lng === 'number') {
                    map.flyTo([item.lat, item.lng], 12);
                    L.popup()
                        .setLatLng([item.lat, item.lng])
                        .setContent(`<strong>${item.judul_area}</strong><br><span style="font-size:12px;">${item.keterangan}</span>`)
                        .openOn(map);
                }
            });

            listEl.appendChild(row);
        });
    }

    window.updateSebaranMitra = function (newItems) {
        sebaranState = normalizeSebaran(newItems);
        renderMarkers(sebaranState.areas);
        if (searchEl) searchEl.value = '';
        renderList(sebaranState.areas);
    };

    renderMarkers(sebaranState.areas);
    renderList(sebaranState.areas);

    if (searchEl) {
        searchEl.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            const filtered = sebaranState.areas.filter(a =>
                (a.nama_area || '').toLowerCase().includes(q) ||
                (a.lokasi || '').toLowerCase().includes(q) ||
                (a.nama_mitra || '').toLowerCase().includes(q)
            );
            renderList(filtered);
        });
    }
})();
</script>
</body>
</html>