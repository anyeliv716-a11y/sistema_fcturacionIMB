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
// Devuelve el rango CAI activo. Si llegó a su fecha límite o agotó la
// cantidad autorizada (correlativo_actual >= rango_fin), reinicia el
// correlativo desde rango_inicio (regla de negocio pedida por el cliente:
// el CAI "vuelve a empezar" en vez de bloquear la facturación).
// NOTA: la SAR (Honduras) exige normalmente solicitar un CAI nuevo al
// agotarse un rango — este reinicio automático es una decisión del
// negocio, no un requisito fiscal. Revisar si aplica a tu caso real.
function getCaiActivo($conn) {
    $hoy = date('Y-m-d');
    $r = $conn->query("SELECT * FROM cai WHERE activo=1 ORDER BY id DESC LIMIT 1");
    if (!$r || $r->num_rows === 0) return null;
    $cai = $r->fetch_assoc();

    if (!empty($cai['fecha_inicio']) && strtotime($cai['fecha_inicio']) > strtotime($hoy)) {
        return null; // Aun no inicia su vigencia
    }

    $vencido = strtotime($cai['fecha_limite']) < strtotime($hoy);
    $agotado = (int)$cai['correlativo_actual'] >= (int)$cai['rango_fin'];

    if ($vencido || $agotado) {
        $nuevoCorrelativo = (int)$cai['rango_inicio'] - 1;
        $conn->query("UPDATE cai SET correlativo_actual=$nuevoCorrelativo WHERE id=" . (int)$cai['id']);
        $cai['correlativo_actual'] = $nuevoCorrelativo;
        registrarAuditoria($conn, 'CAI_REINICIADO', $cai['cai'], $vencido ? 'Se alcanzo la fecha limite' : 'Se alcanzo la cantidad limite');
    }
    return $cai;
}
// Formatea el numero de factura al estandar SAR: EstablecimientoPuntoTipo-Correlativo (000-001-01-00000001)
function formatoNumeroFactura($cai, $correlativo) {
    return $cai['establecimiento'].'-'.$cai['punto_emision'].'-'.$cai['tipo_documento'].'-'.str_pad($correlativo, 8, '0', STR_PAD_LEFT);
}
