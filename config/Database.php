<?php
// config/Database.php
class Database {
    private $host = "localhost";
    private $db_name = "db_danastra";
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $e) {
            die("Koneksi ke database db_danastra gagal: " . $e->getMessage());
        }
        return $this->conn;
    }
}
?>