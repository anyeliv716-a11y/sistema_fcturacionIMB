<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sistema_facturacion');
define('DB_CHARSET', 'utf8mb4');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die('<div style="font-family:sans-serif;color:red;padding:20px;"><strong>Error de conexion:</strong><br>'.htmlspecialchars($conn->connect_error).'<br><br>Verifica que XAMPP este corriendo y que hayas importado database.sql.</div>');
}
$conn->set_charset(DB_CHARSET);

function esc($conn, $valor) { return $conn->real_escape_string(trim($valor)); }
function getEmpresa($conn) {
    $r = $conn->query("SELECT * FROM empresa LIMIT 1");
    return $r ? $r->fetch_assoc() : array('nombre'=>'Mi Empresa','rtn'=>'','direccion'=>'','telefono'=>'','correo'=>'','moneda'=>'HNL');
}
// Devuelve el rango CAI activo y vigente (no vencido, con folios disponibles), o null si no hay ninguno.
function getCaiActivo($conn) {
    $hoy = date('Y-m-d');
    $r = $conn->query("SELECT * FROM cai WHERE activo=1 AND fecha_limite>='$hoy' AND correlativo_actual < rango_fin ORDER BY id ASC LIMIT 1");
    return ($r && $r->num_rows > 0) ? $r->fetch_assoc() : null;
}
// Formatea el numero de factura al estandar SAR: EstablecimientoPuntoTipo-Correlativo (000-001-01-00000001)
function formatoNumeroFactura($cai, $correlativo) {
    return $cai['establecimiento'].'-'.$cai['punto_emision'].'-'.$cai['tipo_documento'].'-'.str_pad($correlativo, 8, '0', STR_PAD_LEFT);
}
