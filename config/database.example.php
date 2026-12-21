<?php
// ============================================
// GESIFAR - Template de Configuración
// Copiar como database.php y editar credenciales
// ============================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');          // XAMPP default
define('DB_PASS', '');              // XAMPP default (vacío)
define('DB_NAME', 'gesifar');

class Database {
    private $conn;
    
    public function getConnection() {
        $this->conn = null;
        
        try {
            $this->conn = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME,
                DB_USER,
                DB_PASS,
                array(PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4")
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $e) {
            // El detalle (usuario, host, motivo) va al log del servidor, nunca a la pantalla
            error_log("GESIFAR - Error de conexión a la base: " . $e->getMessage());
            http_response_code(503);
            echo "El sistema no está disponible en este momento. Intente nuevamente en unos minutos o avise al administrador.";
            exit();   // sin conexión no tiene sentido seguir: evita el 'Call to a member function ... on null'
        }
        
        return $this->conn;
    }
}
?>