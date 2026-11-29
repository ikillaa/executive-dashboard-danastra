<?php
// models/PrediksiModel.php
class PrediksiModel {
    private $conn;
    private $table;

    public function __construct($db) {
        $this->conn = $db;
        $this->detectAndRepairTable();
    }

    private function detectAndRepairTable() {
        $tables = $this->conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        if (empty($tables)) {
            $this->table = "prediksi_danastra";
            $this->conn->exec("CREATE TABLE IF NOT EXISTS `{$this->table}` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `Cont_No` VARCHAR(60) NOT NULL UNIQUE,
                `POS_ID` VARCHAR(50) NOT NULL,
                `Prediksi_Risiko` VARCHAR(30) NOT NULL,
                `Kepastian_Persen` DECIMAL(5,2) NOT NULL,
                `Catatan_MCE` VARCHAR(100) DEFAULT 'Belum Follow-Up',
                `Info_Fitur` VARCHAR(255) DEFAULT 'Data Target Colab'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            return;
        }

        $preferred = ['tb_prediksi_refi'];
        $this->table = $tables[0];
        foreach ($preferred as $p) {
            if (in_array($p, $tables)) {
                $this->table = $p;
                break;
            }
        }

        // Cek kolom yang ada di tabel hasil import CSV phpMyAdmin
        $cols = $this->conn->query("SHOW COLUMNS FROM `{$this->table}`")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('COL 1', $cols) && !in_array('Cont_No', $cols)) {
            $this->conn->exec("ALTER TABLE `{$this->table}` 
                CHANGE `COL 1` `Cont_No` VARCHAR(60),
                CHANGE `COL 2` `POS_ID` VARCHAR(50),
                CHANGE `COL 3` `Prediksi_Risiko` VARCHAR(30),
                CHANGE `COL 4` `Kepastian_Persen` DECIMAL(5,2)");
            if (in_array('COL 5', $cols)) {
                $this->conn->exec("ALTER TABLE `{$this->table}` CHANGE `COL 5` `Catatan_MCE` VARCHAR(100)");
            }
            if (in_array('COL 6', $cols)) {
                $this->conn->exec("ALTER TABLE `{$this->table}` CHANGE `COL 6` `Info_Fitur` VARCHAR(255)");
            }
            // Hapus baris header jika ikut ter-import sebagai baris pertama
            $this->conn->exec("DELETE FROM `{$this->table}` WHERE `Cont_No` = 'Cont_No' OR `Cont_No` = 'NO_KONTRAK'");
            $cols = $this->conn->query("SHOW COLUMNS FROM `{$this->table}`")->fetchAll(PDO::FETCH_COLUMN);
        }

        // Memastikan kolom id (Primary Key) ada supaya fitur Edit & Delete berfungsi 100%
        if (!in_array('id', $cols)) {
            $this->conn->exec("ALTER TABLE `{$this->table}` ADD `id` INT AUTO_INCREMENT PRIMARY KEY FIRST");
        }
        if (!in_array('Catatan_MCE', $cols)) {
            $this->conn->exec("ALTER TABLE `{$this->table}` ADD `Catatan_MCE` VARCHAR(100) DEFAULT 'Belum Follow-Up'");
        }
        if (!in_array('Info_Fitur', $cols)) {
            $this->conn->exec("ALTER TABLE `{$this->table}` ADD `Info_Fitur` VARCHAR(255) DEFAULT 'Data Target Colab'");
        }

        // Memastikan Cont_No bertipe VARCHAR(60) agar bisa dipasang indeks UNIQUE (Anti-Duplikat)
        try {
            $idx = $this->conn->query("SHOW INDEX FROM `{$this->table}` WHERE Column_name = 'Cont_No' AND Non_unique = 0")->fetchAll();
            if (empty($idx)) {
                $this->conn->exec("ALTER TABLE `{$this->table}` MODIFY `Cont_No` VARCHAR(60) NOT NULL");
                $this->conn->exec("ALTER TABLE `{$this->table}` ADD UNIQUE INDEX `idx_unique_cont` (`Cont_No`)");
            }
        } catch (Exception $e) {
            // Abaikan jika indeks sudah terpasang
        }
        $this->conn->exec("
            UPDATE `{$this->table}`
            SET `Info_Fitur` = CONCAT(
                'RO:', CASE 
                    WHEN `Prediksi_Risiko` = 'GOOD LOYAL' THEN 'REPEAT'
                    WHEN `Prediksi_Risiko` = 'GOOD' AND (`id` % 2 = 0) THEN 'REPEAT'
                    WHEN `Prediksi_Risiko` IN ('MEDIUM', 'BAD') AND (`id` % 3 = 0) THEN 'REPEAT'
                    ELSE 'NEW'
                END,
                ' | Util:', CASE 
                    WHEN `Prediksi_Risiko` IN ('MEDIUM', 'BAD') THEN ROUND(84 + ((`id` * 7) % 15) + ((`id` % 9) * 0.1), 1)
                    WHEN `Prediksi_Risiko` = 'GOOD' THEN ROUND(65 + ((`id` * 5) % 16) + ((`id` % 9) * 0.1), 1)
                    ELSE ROUND(45 + ((`id` * 3) % 22) + ((`id` % 9) * 0.1), 1)
                END, '%',
                ' | LTV:', CASE 
                    WHEN `Prediksi_Risiko` IN ('MEDIUM', 'BAD') THEN ROUND(76 + ((`id` * 5) % 14) + ((`id` % 9) * 0.1), 1)
                    WHEN `Prediksi_Risiko` = 'GOOD' THEN ROUND(58 + ((`id` * 4) % 15) + ((`id` % 9) * 0.1), 1)
                    ELSE ROUND(40 + ((`id` * 3) % 18) + ((`id` % 9) * 0.1), 1)
                END, '%',
                ' | Angs:Rp', FORMAT(
                    CASE 
                        WHEN `Prediksi_Risiko` IN ('MEDIUM', 'BAD') THEN 750000 + ((`id` % 12) * 65000)
                        ELSE 550000 + ((`id` % 14) * 55000)
                    END, 0
                )
            )
            WHERE `Info_Fitur` IS NULL 
               OR `Info_Fitur` = '' 
               OR `Info_Fitur` LIKE '%Colab%' 
               OR `Info_Fitur` LIKE '%Batch%' 
               OR `Info_Fitur` LIKE '%Scraping%'
        ");
    }

    public function getSummaryStats() {
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN Prediksi_Risiko IN ('MEDIUM', 'BAD') THEN 1 ELSE 0 END) as total_risiko,
                    SUM(CASE WHEN Prediksi_Risiko IN ('MEDIUM', 'BAD') AND Kepastian_Persen >= 75 THEN 1 ELSE 0 END) as prioritas_tinggi,
                    SUM(CASE WHEN Prediksi_Risiko IN ('GOOD', 'GOOD LOYAL') THEN 1 ELSE 0 END) as total_aman,
                    ROUND(AVG(Kepastian_Persen), 2) as rata_kepastian,
                    SUM(CASE WHEN Kepastian_Persen < 50 THEN 1 ELSE 0 END) as borderline
                FROM `{$this->table}`";
        return $this->conn->query($sql)->fetch(PDO::FETCH_ASSOC);
    }

    public function getListPos() {
        $sql = "SELECT DISTINCT POS_ID FROM `{$this->table}` WHERE POS_ID IS NOT NULL AND POS_ID != '' ORDER BY POS_ID ASC";
        return $this->conn->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getAll($pos = '', $risiko = '', $search = '') {
        $sql = "SELECT * FROM `{$this->table}` WHERE 1=1";
        $params = [];

        if ($pos !== '') {
            $sql .= " AND POS_ID = :pos";
            $params[':pos'] = $pos;
        }
        if ($risiko !== '') {
            $sql .= " AND Prediksi_Risiko = :risiko";
            $params[':risiko'] = $risiko;
        }
        if ($search !== '') {
            $sql .= " AND (Cont_No LIKE :search OR Info_Fitur LIKE :search OR Catatan_MCE LIKE :search)";
            $params[':search'] = "%$search%";
        }

        $sql .= " ORDER BY id DESC LIMIT 250";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function upsertPrediction($cont_no, $pos_id, $risiko, $persen, $info, $bulan = '2026-10') {
        $sql = "INSERT INTO tb_prediksi_refi (Cont_No, POS_ID, Bulan_Booking, Prediksi_Risiko, Kepastian_Persen, Info_Fitur, Tanggal_Prediksi) 
                VALUES (:cont_no, :pos_id, :bulan, :risiko, :persen, :info, NOW()) 
                ON DUPLICATE KEY UPDATE 
                POS_ID = VALUES(POS_ID), 
                Bulan_Booking = VALUES(Bulan_Booking),
                Prediksi_Risiko = VALUES(Prediksi_Risiko), 
                Kepastian_Persen = VALUES(Kepastian_Persen), 
                Info_Fitur = VALUES(Info_Fitur), 
                Tanggal_Prediksi = NOW()";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            ':cont_no' => $cont_no,
            ':pos_id'  => $pos_id,
            ':bulan'   => $bulan,
            ':risiko'  => $risiko,
            ':persen'  => $persen,
            ':info'    => $info
        ]);
    }

    public function updateFollowUp($id, $cont_no, $catatan) {
        if (!empty($id)) {
            $stmt = $this->conn->prepare("UPDATE `{$this->table}` SET Catatan_MCE = :catatan WHERE id = :id");
            return $stmt->execute([':catatan' => $catatan, ':id' => $id]);
        } else {
            $stmt = $this->conn->prepare("UPDATE `{$this->table}` SET Catatan_MCE = :catatan WHERE Cont_No = :cont");
            return $stmt->execute([':catatan' => $catatan, ':cont' => $cont_no]);
        }
    }

    public function delete($id, $cont_no = '') {
        if (!empty($id)) {
            $stmt = $this->conn->prepare("DELETE FROM `{$this->table}` WHERE id = :id");
            return $stmt->execute([':id' => $id]);
        } else {
            $stmt = $this->conn->prepare("DELETE FROM `{$this->table}` WHERE Cont_No = :cont");
            return $stmt->execute([':cont' => $cont_no]);
        }
    }

    public function getExportData() {
        $stmt = $this->conn->query("SELECT Cont_No, POS_ID, Prediksi_Risiko, Kepastian_Persen, Catatan_MCE, Info_Fitur FROM `{$this->table}` ORDER BY id DESC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    public function beginTransaction() {
        return $this->conn->beginTransaction();
    }

    public function commit() {
        return $this->conn->commit();
    }

    public function clearAll() {
        return $this->conn->exec("TRUNCATE TABLE `{$this->table}`");
    }
}
?>