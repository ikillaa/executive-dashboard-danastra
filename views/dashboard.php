<?php
$katalog_path = __DIR__ . '/../models/katalog_danastra.json';
$katalog = file_exists($katalog_path) ? json_decode(file_get_contents($katalog_path), true) : [];
$shap_top15 = $katalog['shap_top15'] ?? [];

// Hitung Metrik Ringkasan dari $data_nasabah
$total_data = count($data_nasabah);
$risiko_tinggi = 0;
$kategori_aman = 0;
foreach ($data_nasabah as $row) {
    if ($row['Prediksi_Risiko'] === 'MEDIUM' || $row['Prediksi_Risiko'] === 'BAD') {
        $risiko_tinggi++;
    } else {
        $kategori_aman++;
    }
}
$persen_risiko = $total_data > 0 ? round(($risiko_tinggi / $total_data) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Danastra Portfolio Executive Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root { --brand-maroon: #8f1818; }
        body { background-color: #f3f4f8; font-family: 'Segoe UI', system-ui, sans-serif; }
        
        .airlume-maroon-bg {
            background: radial-gradient(circle at 50% 18%, #b52020 0%, #8f1818 35%, #160202 100%);
            color: #fff; padding-top: 15px; padding-bottom: 70px;
            border-bottom-left-radius: 40px; border-bottom-right-radius: 40px;
        }
        
        .kpi-card {
            background: #fff; border-radius: 20px; padding: 20px;
            box-shadow: 0 10px 26px rgba(25, 10, 10, 0.06); height: 100%;
        }
        
        .chart-box {
            background: #fff; border-radius: 20px; padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05); height: 100%; border: 1px solid #eee;
        }
        
        .table-wrapper {
            background: #fff; border-radius: 20px; padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05); border: 1px solid #eee;
        }
    </style>
</head>
<body>

<div class="airlume-maroon-bg">
    <div class="container">
        <!-- NAVBAR -->
        <div class="d-flex justify-content-between align-items-center mb-4 bg-white bg-opacity-10 p-2 rounded-pill px-4 border border-light border-opacity-25">
            <div class="d-flex align-items-center gap-2">
                <h5 class="mb-0 fw-bold">DANASTRA <span class="fw-light">| Executive Portfolio Dashboard</span></h5>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-sm btn-light rounded-pill px-3 fw-bold text-danger" data-bs-toggle="modal" data-bs-target="#importModal">Import CSV Booking</button>
                <a href="index.php?action=logout" class="btn btn-sm btn-outline-light rounded-pill px-3">Logout</a>
            </div>
        </div>

        <div class="text-center py-2">
            <h2 class="fw-bold display-6 mb-2">Audit Kualitas Portofolio Kredit</h2>
            <p class="text-white-50">Pemantauan distribusi risiko kontrak pasca-pencairan berdasarkan model Prediktif CatBoost.</p>
        </div>
    </div>
</div>

<div class="container pb-5">
    <!-- FILTER BAR -->
    <form method="GET" action="index.php" class="bg-white p-3 rounded-4 shadow-sm mb-4 d-flex flex-wrap gap-3 align-items-center border" style="margin-top: -30px; position:relative; z-index:10;">
        <input type="hidden" name="action" value="dashboard">
        <span class="fw-bold text-danger">Filter Portofolio:</span>
        
        <select name="bulan" class="form-select form-select-sm rounded-pill" style="width:200px;">
            <?php if(empty($list_bulan)): ?>
                <option value="">Belum Ada Data Bulan</option>
            <?php else: ?>
                <?php foreach ($list_bulan as $b): ?>
                    <option value="<?= htmlspecialchars($b) ?>" <?= ($filter_bulan == $b) ? 'selected' : '' ?>>
                        Bulan Booking: <?= htmlspecialchars($b) ?>
                    </option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
        
        <select name="pos" class="form-select form-select-sm rounded-pill" style="width:230px;">
    <option value="">Semua Kios (Area Malang)</option>
    <?php 
    $list_kios = [
        '80700' => 'Malang Pusat (80700)',
        '80707' => 'Kios Lawang (80707)',
        '80750' => 'Kios Singosari (80750)',
        '80771' => 'Kios Kepanjen (80771)',
        '80773' => 'Kios Batu (80773)',
        '80774' => 'Kios Dinoyo (80774)',
        '80775' => 'Kios Turen (80775)',
        '80776' => 'Kios Dampit (80776)',
        '80777' => 'Kios Gondanglegi (80777)',
        '80778' => 'Kios Tumpang (80778)',
        '80779' => 'Kios Sumberpucung (80779)'
    ];
    foreach ($list_kios as $kode => $nama_kios): 
    ?>
        <option value="<?= $kode ?>" <?= (($filter_pos ?? '') == $kode) ? 'selected' : '' ?>><?= $nama_kios ?></option>
    <?php endforeach; ?>
</select>
        
        <button type="submit" class="btn btn-sm text-white rounded-pill px-4 fw-bold" style="background:#8f1818;">Terapkan Filter</button>
        <a href="index.php?action=dashboard" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Reset Filter</a>
    </form>

    <?php if (!empty($_SESSION['flash_msg'])): ?>
    <div class="alert alert-info alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
        <?= $_SESSION['flash_msg']; unset($_SESSION['flash_msg']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

    <!-- KPI CARDS -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="kpi-card">
                <small class="text-muted fw-semibold">Total Kontrak (Bulan Ini)</small>
                <h3 class="fw-bold my-2"><?= number_format($total_data) ?></h3>
                <span class="badge bg-secondary-subtle text-dark rounded-pill">Data Booking Masuk</span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-card">
                <small class="text-muted fw-semibold">Prediksi Risiko (MEDIUM/BAD)</small>
                <h3 class="fw-bold my-2 text-danger"><?= number_format($risiko_tinggi) ?></h3>
                <span class="badge bg-danger-subtle text-danger rounded-pill">Wajib Pantau PB1-4</span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-card">
                <small class="text-muted fw-semibold">Kategori Sehat (GOOD/LOYAL)</small>
                <h3 class="fw-bold my-2 text-success"><?= number_format($kategori_aman) ?></h3>
                <span class="badge bg-success-subtle text-success rounded-pill">Struktur Kredit Aman</span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-card">
                <small class="text-muted fw-semibold">Rasio Risiko Portofolio Cabang</small>
                <h3 class="fw-bold my-2 text-warning"><?= $persen_risiko ?>%</h3>
                <span class="badge bg-warning-subtle text-dark rounded-pill">Persentase Kontrak Berisiko</span>
            </div>
        </div>
    </div>

    <!-- CHARTS SECTION -->
    <div class="row g-4 mb-4 align-items-stretch">
        <!-- Grafik Kios (Distribusi Risiko) -->
        <div class="col-lg-6">
            <div class="chart-box">
                <h6 class="fw-bold mb-1">Peringkat Kontrak Berisiko per Kios</h6>
                <small class="text-muted mb-3 d-block">Jumlah prediksi MEDIUM/BAD berdasarkan asal Kantor Layanan.</small>
                <div style="position: relative; height: 320px; width: 100%;">
                    <canvas id="kiosChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Grafik SHAP Global -->
        <div class="col-lg-6">
            <div class="chart-box">
                <h6 class="fw-bold mb-1">Analisis Faktor Risiko Utama</h6>
                <small class="text-muted mb-3 d-block">Proporsi pendorong risiko portofolio secara keseluruhan.</small>
                <div style="position: relative; height: 320px; width: 100%;">
                    <canvas id="shapChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- DATA TABLE & EXPORT -->
    <div class="table-wrapper">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="fw-bold mb-0">Daftar Kontrak Berisiko MEDIUM/BAD</h5>
                <small class="text-muted">Ekspor data ini untuk ditindak lanjut.</small>
            </div>
            <!-- Tombol Export Excel -->
            <a href="index.php?action=export_berisiko&bulan=<?= urlencode($filter_bulan) ?>&pos=<?= urlencode($filter_pos ?? '') ?>" class="btn btn-success fw-bold rounded-pill px-4">
                Export Excel
            </a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle border text-center">
    <thead class="table-light">
        <tr>
            <th class="text-start">No Kontrak</th>
            <th>Nama Kios</th>
            <th>Risiko</th>
            <th>Probabilitas</th>
            <th>Tipe RO</th>
            <th>SIP Grade</th>
            <th>Utilisasi Plafon</th>
            <th>LTV Agunan</th>
            <th>Angsuran</th>
        </tr>
    </thead>
   <tbody>
        <?php 
        $ada_berisiko = false;
        foreach ($data_nasabah as $row): 
            if ($row['Prediksi_Risiko'] === 'MEDIUM' || $row['Prediksi_Risiko'] === 'BAD'):
                $ada_berisiko = true;
                $info = explode(' | ', $row['Info_Fitur']);
                $raw_status = str_replace('RO:', '', $info[0] ?? '-');
                $ro_type = $raw_status;
                $sip_grade = '-';

                if (strpos($raw_status, '(SIP:') !== false) {
                    $parts = explode('(', $raw_status);
                    $ro_type = trim($parts[0]); // Mendapatkan "NEW CUST"
                    $sip_grade = str_replace(['SIP:', ')'], '', $parts[1]); // Mendapatkan "SILVER", "GOLD", dll
                }

                $util = str_replace('Util:', '', $info[1] ?? '-');
                $ltv  = str_replace('LTV:', '', $info[2] ?? '-');
                $angs = str_replace('Angs:', '', $info[3] ?? '-');
                
                // Ambil nama Kios
                $nama_pos = $list_kios[$row['POS_ID']] ?? 'POS ' . $row['POS_ID'];
        ?>
            <tr>
                <td class="text-start fw-bold">#<?= htmlspecialchars($row['Cont_No']) ?></td>
                <td class="small fw-semibold text-secondary"><?= htmlspecialchars($nama_pos) ?></td>
                <td><span class="badge bg-danger rounded-pill px-3 py-2"><?= htmlspecialchars($row['Prediksi_Risiko']) ?></span></td>
                <td class="fw-bold"><?= floatval($row['Kepastian_Persen']) ?>%</td>
                <td class="small fw-semibold"><?= htmlspecialchars($ro_type) ?></td>
                <td class="small"><?= htmlspecialchars($sip_grade) ?></td>
                <td class="small"><?= htmlspecialchars($util) ?></td>
                <td class="small"><?= htmlspecialchars($ltv) ?></td>
                <td class="small"><?= htmlspecialchars($angs) ?></td>
            </tr>
      <?php 
            endif;
        endforeach; 
        if (!$ada_berisiko):
        ?>
            <tr>
                <td colspan="9" class="text-center py-4 text-muted">Tidak ada kontrak berisiko di bulan ini.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
        </div>
    </div>
</div>

<!-- MODAL IMPORT CSV -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="index.php?action=import_csv" enctype="multipart/form-data" class="modal-content rounded-4">
            <div class="modal-header text-white" style="background:#8f1818;">
                <h5 class="modal-title fw-bold">Import CSV Booking (Audit Bulanan)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Unggah file CSV data booking bulanan untuk mengelompokkan risiko portofolio.</p>
                <div class="mb-3">
                    <input type="file" name="file_csv" accept=".csv" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn text-white rounded-pill px-4 fw-bold" style="background:#8f1818;">Proses Data & Prediksi</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// DATA UNTUK GRAFIK KIOS
const dataNasabah = <?= json_encode($data_nasabah) ?>;
const listKiosJS = <?= json_encode($list_kios ?? []) ?>;
// Proses data untuk menghitung jumlah Red Flag per Kios (POS_ID)
const kiosCounts = {};
dataNasabah.forEach(row => {
    if (row.Prediksi_Risiko === 'MEDIUM' || row.Prediksi_Risiko === 'BAD') {
        const pos = row.POS_ID;
        kiosCounts[pos] = (kiosCounts[pos] || 0) + 1;
    }
});

// Urutkan Kios dari yang risikonya terbanyak
const sortedKios = Object.entries(kiosCounts).sort((a, b) => b[1] - a[1]);
const lblKios = sortedKios.map(item => {
    const kode = item[0];
    return listKiosJS[kode] ? listKiosJS[kode] : 'POS ' + kode;
});
const valKios = sortedKios.map(item => item[1]);

new Chart(document.getElementById('kiosChart'), {
    type: 'bar',
    data: {
        labels: lblKios,
        datasets: [{
            label: 'Jumlah Kontrak Berisiko',
            data: valKios,
            backgroundColor: '#dc3545',
            borderRadius: 4
        }]
   },
    options: {
        responsive: true, 
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, title: { display: true, text: 'Jumlah Kontrak' } },
            x: { 
                title: { display: true, text: 'Kantor Layanan' },
                ticks: {
                    maxRotation: 45,
                    minRotation: 45
                 }
            }
        }
    }
});

// DATA UNTUK GRAFIK SHAP
const shapTop15 = <?= json_encode($shap_top15) ?>;
const defaultLabels = ['Utilisasi_Plafon', 'RO_TYPE', 'LTV_Taksasi', 'LAST_BU', 'SERV_OFFICE_CODE'];
const defaultValues = [31, 27, 18, 6, 3];

const lblShap = shapTop15.length > 0 ? shapTop15.slice(0,10).map(i => i.Fitur) : defaultLabels;
const valShap = shapTop15.length > 0 ? shapTop15.slice(0,10).map(i => parseFloat(i.Persentase_SHAP)) : defaultValues;

new Chart(document.getElementById('shapChart'), {
    type: 'bar',
    data: {
        labels: lblShap,
        datasets: [{
            label: 'Proporsi Dampak Risiko (%)',
            data: valShap,
            backgroundColor: '#8f1818',
            borderRadius: 4
        }]
    },
    options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { title: { display: true, text: 'Pengaruh terhadap Risiko (%)' } }
        }
    }
});
</script>
</body>
</html>