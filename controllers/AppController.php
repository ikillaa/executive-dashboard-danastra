<?php
session_start();
require_once 'config/Database.php';
require_once 'models/PrediksiModel.php';
require_once 'models/CatBoostEngine.php';

class AppController {
    private $model;
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
        $this->model = new PrediksiModel($this->db);
    }

    public function handleRequest() {
        $action = $_GET['action'] ?? 'dashboard';

        if (!isset($_SESSION['user']) && $action !== 'login' && $action !== 'do_login') {
            header("Location: index.php?action=login");
            exit;
        }

        switch ($action) {
            case 'login':
                require 'views/login.php';
                break;

            case 'do_login':
                $user = $_POST['username'] ?? '';
                $pass = $_POST['password'] ?? '';
                if ($user === 'admin' && $pass === 'danastra2026') {
                    $_SESSION['user'] = 'Kepala Cabang Danastra';
                    header("Location: index.php?action=dashboard");
                    exit;
                } else {
                    $error = "Username atau Password salah!";
                    require 'views/login.php';
                }
                break;

            case 'logout':
                session_destroy();
                header("Location: index.php?action=login");
                exit;

            // 1. IMPORT CSV DATA BOOKING BULANAN (BATCH PREDICTION)
            case 'import_csv':
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    header("Location: index.php?action=dashboard");
                    exit;
                }

                if (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
                    $err_code = $_FILES['file_csv']['error'] ?? -1;
                    $_SESSION['flash_msg'] = "<b>Upload file gagal (Kode Error: {$err_code}).</b> Pastikan file berformat CSV dan ukurannya tidak melebihi batas upload XAMPP (php.ini).";
                    header("Location: index.php?action=dashboard");
                    exit;
                }

                set_time_limit(300);
                ini_set('memory_limit', '512M');
                $file = $_FILES['file_csv']['tmp_name'];

                // 22 fitur dasar model CatBoost + SIP_GRADE sebagai metadata tampilan tabel & Export Excel
                $fitur_kirim = [
                    'PRINCIPAL', 'NET_DP', 'GRS_DP', 'TOP', 'OBJ_PRICE', 'OBJ_TAHUN',
                    'MONTH_INST', 'HARGA_PASAR', 'HARGA_TAKSASI', 'MAX_PEMBIAYAAN',
                    'TENOR', 'AP_NET_INVOICE_AMOUNT', 'AP_TOTAL_INVOICE_AMOUNT', 'PINJAMAN',
                    'OBJ_DESC', 'OBJ_BRAND', 'SERV_OFFICE_CODE', 'RO_TYPE',
                    'OCPT_DESC', 'BPKB_SAME_NAME', 'LAST_BU', 'ZIP_CODE',
                    'SIP_GRADE'
                ];

                $toUtf8 = function($val): string {
                    $s = trim((string)$val);
                    if ($s === '') return '';
                    if (function_exists('mb_check_encoding') && !mb_check_encoding($s, 'UTF-8')) {
                        $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252, ISO-8859-1');
                    }
                    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s);
                };

                $extractBulan = function(array $item): string {
                    if (!empty($item['BULAN_BOOKING'])) {
                        $val = trim($item['BULAN_BOOKING']);
                        if (preg_match('/^\d{4}-\d{2}/', $val, $m)) {
                            return $m[0];
                        }
                    }

                    $kandidat = [
                        $item['TANGGAL_AKTIF'] ?? '',
                        $item['TGL_AKTIF'] ?? '',
                        $item['BULAN_AKTIF'] ?? '',
                        $item['APPL_DATE'] ?? ''
                    ];

                    foreach ($kandidat as $raw) {
                        $raw = trim((string)$raw);
                        if ($raw === '') continue;

                        if (preg_match('/^(\d{4})[-\/](\d{1,2})/', $raw, $m)) {
                            return sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
                        }
                        if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/', $raw, $m)) {
                            $bulan_num = ((int)$m[2] > 12 && (int)$m[1] <= 12) ? (int)$m[1] : (int)$m[2];
                            return sprintf('%04d-%02d', (int)$m[3], $bulan_num);
                        }
                        if (preg_match('/^(\d{4})(\d{2})$/', $raw, $m)) {
                            return $m[1] . '-' . $m[2];
                        }
                        $ts = strtotime(str_replace('/', '-', $raw));
                        if ($ts !== false) {
                            return date('Y-m', $ts);
                        }
                    }

                    return date('Y-m');
                };

                $redirect_bulan = '';

                if (($handle = fopen($file, "r")) !== false) {
                    $first_line = (string)fgets($handle);
                    $counts = [
                        ','  => substr_count($first_line, ','),
                        ';'  => substr_count($first_line, ';'),
                        "\t" => substr_count($first_line, "\t"),
                    ];
                    arsort($counts);
                    $delimiter = array_key_first($counts);
                    rewind($handle);

                    $headers = fgetcsv($handle, 0, $delimiter);
                    $headers = array_map(function($h) {
                        $clean = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', (string)$h);
                        return strtoupper(trim($clean));
                    }, $headers ?: []);

                    $raw_rows  = [];
                    $meta_rows = [];

                    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                        if (count($row) < 2) continue;

                        $len  = min(count($headers), count($row));
                        $item = array_combine(array_slice($headers, 0, $len), array_slice($row, 0, $len));

                        $cont_no = $toUtf8($item['NO_KONTRAK'] ?? ($item['CONT_NO'] ?? ('NEW-' . rand(10000, 99999))));
                        $pos_id  = $toUtf8($item['SERV_OFFICE_CODE'] ?? ($item['POS_ID'] ?? '80700'));
                        $bulan   = $extractBulan($item);

                        $pos_id  = preg_replace('/\.0$/', '', $pos_id);
                        $cont_no = preg_replace('/\.0$/', '', $cont_no);

                        $filtered_item = [];
                        foreach ($fitur_kirim as $col) {
                            $filtered_item[$col] = isset($item[$col]) ? $toUtf8($item[$col]) : '';
                        }

                        $raw_rows[]  = $filtered_item;
                        $meta_rows[] = [
                            'Cont_No'       => $cont_no,
                            'POS_ID'        => $pos_id,
                            'Bulan_Booking' => $bulan
                        ];
                        $redirect_bulan = $bulan;
                    }
                    fclose($handle);

                    if (empty($raw_rows)) {
                        $_SESSION['flash_msg'] = "<b>File CSV kosong</b> atau pemisah kolom tidak terbaca.";
                        header("Location: index.php?action=dashboard");
                        exit;
                    }

                    $total_masuk = 0;
                    try {
                        $pred_results = CatBoostEngine::predictBatch($raw_rows);

                        if (!is_array($pred_results) || count($pred_results) !== count($meta_rows)) {
                            $jml_pred = is_array($pred_results) ? count($pred_results) : 0;
                            $jml_row  = count($meta_rows);
                            throw new Exception("Mengirim {$jml_row} baris, menerima {$jml_pred} hasil prediksi.");
                        }

                        if (method_exists($this->model, 'beginTransaction')) {
                            $this->model->beginTransaction();
                        } else {
                            $this->db->beginTransaction();
                        }

                        foreach ($pred_results as $i => $res) {
                            $this->model->upsertPrediction(
                                $meta_rows[$i]['Cont_No'],
                                $meta_rows[$i]['POS_ID'],
                                $res['Prediksi_Risiko'],
                                $res['Kepastian_Persen'],
                                $res['Info_Fitur'],
                                $meta_rows[$i]['Bulan_Booking']
                            );
                            $total_masuk++;
                        }

                        if (method_exists($this->model, 'commit')) {
                            $this->model->commit();
                        } else {
                            $this->db->commit();
                        }

                        $_SESSION['flash_msg'] = "<b>" . number_format($total_masuk) . " kontrak pencairan</b> (Bulan {$redirect_bulan}) berhasil dipetakan risikonya!";
                    } catch (Exception $e) {
                        if (method_exists($this->model, 'rollBack')) {
                            $this->model->rollBack();
                        } elseif ($this->db->inTransaction()) {
                            $this->db->rollBack();
                        }
                        $_SESSION['flash_msg'] = "<b>Gagal memproses data:</b> " . htmlspecialchars($e->getMessage());
                        header("Location: index.php?action=dashboard");
                        exit;
                    }
                }

                $target_url = "index.php?action=dashboard" . (!empty($redirect_bulan) ? "&bulan=" . urlencode($redirect_bulan) : "");
                header("Location: " . $target_url);
                exit;

            // 2. EXPORT EXCEL BERISIKO (Khusus Medium & Bad)
            case 'export_berisiko':
                $filter_bulan = $_GET['bulan'] ?? '';
                $filter_pos   = $_GET['pos'] ?? '';

                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=Berisiko_Kios_' . $filter_bulan . '_' . date('Ymd') . '.csv');
                $output = fopen('php://output', 'w');

                // Tambah UTF-8 BOM agar Excel membaca karakter dengan rapi
                fwrite($output, "\xEF\xBB\xBF");

                fputcsv($output, [
                    'No Kontrak', 'Kantor POS', 'Bulan Booking', 'Prediksi Risiko',
                    'Probabilitas (%)', 'Tipe RO', 'SIP Grade', 'Utilisasi Plafon',
                    'LTV Agunan', 'Angsuran (Rp)'
                ]);

                $sql = "SELECT Cont_No, POS_ID, Bulan_Booking, Prediksi_Risiko, Kepastian_Persen, Info_Fitur
                        FROM tb_prediksi_refi
                        WHERE Prediksi_Risiko IN ('MEDIUM', 'BAD') ";
                $params = [];

                if (!empty($filter_bulan)) {
                    $sql .= " AND Bulan_Booking = :bulan ";
                    $params[':bulan'] = $filter_bulan;
                }
                if (!empty($filter_pos)) {
                    $sql .= " AND POS_ID = :pos ";
                    $params[':pos'] = $filter_pos;
                }
                $sql .= " ORDER BY Kepastian_Persen DESC";

                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);

                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $info = explode(' | ', $row['Info_Fitur']);
                    $raw_status = str_replace('RO:', '', $info[0] ?? '-');

                    $ro_type   = trim($raw_status);
                    $sip_grade = '-';
                    if (strpos($raw_status, '(SIP:') !== false) {
                        $parts     = explode('(', $raw_status);
                        $ro_type   = trim($parts[0]);
                        $sip_grade = trim(str_replace(['SIP:', ')'], '', $parts[1]));
                    }

                    $util       = trim(str_replace('Util:', '', $info[1] ?? '-'));
                    $ltv        = trim(str_replace('LTV:', '', $info[2] ?? '-'));
                    $angs_raw   = str_replace('Angs:', '', $info[3] ?? '0');
                    $angs_angka = preg_replace('/[^0-9]/', '', $angs_raw);

                    fputcsv($output, [
                        '="' . $row['Cont_No'] . '"',
                        $row['POS_ID'],
                        $row['Bulan_Booking'],
                        $row['Prediksi_Risiko'],
                        $row['Kepastian_Persen'],
                        $ro_type,
                        $sip_grade,
                        $util,
                        $ltv,
                        $angs_angka
                    ]);
                }
                fclose($output);
                exit;

            // 3. EXECUTIVE DASHBOARD
            case 'dashboard':
            default:
                $stmt_bulan = $this->db->query("SELECT DISTINCT Bulan_Booking FROM tb_prediksi_refi WHERE Bulan_Booking IS NOT NULL AND Bulan_Booking != '' ORDER BY Bulan_Booking DESC");
                $list_bulan = [];
                while ($row = $stmt_bulan->fetch(PDO::FETCH_ASSOC)) {
                    $list_bulan[] = $row['Bulan_Booking'];
                }

                $filter_bulan = $_GET['bulan'] ?? ($list_bulan[0] ?? '');
                $filter_pos   = $_GET['pos'] ?? '';

                $sql = "SELECT * FROM tb_prediksi_refi WHERE 1=1 ";
                $params = [];

                if (!empty($filter_bulan)) {
                    $sql .= " AND Bulan_Booking = :bulan ";
                    $params[':bulan'] = $filter_bulan;
                }
                if (!empty($filter_pos)) {
                    $sql .= " AND POS_ID = :pos ";
                    $params[':pos'] = $filter_pos;
                }
                $sql .= " ORDER BY Kepastian_Persen DESC";

                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $data_nasabah = $stmt->fetchAll(PDO::FETCH_ASSOC);

                require 'views/dashboard.php';
                break;
        }
    }
}
?>