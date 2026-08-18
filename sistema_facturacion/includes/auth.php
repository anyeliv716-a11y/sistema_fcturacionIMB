<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['usuario_id'])) { header('Location: login.php'); exit; }
$TIEMPO_MAX = 7200;
if (isset($_SESSION['ultima_actividad']) && (time() - $_SESSION['ultima_actividad']) > $TIEMPO_MAX) {
    session_unset(); session_destroy(); header('Location: login.php?expirada=1'); exit;
}
$_SESSION['ultima_actividad'] = time();
$usuarioActual = array(
    'id'     => $_SESSION['usuario_id'],
    'nombre' => $_SESSION['usuario_nombre'],
    'user'   => $_SESSION['usuario_user'],
    'rol'    => $_SESSION['usuario_rol'],
);
function requireRol($roles) {
    global $usuarioActual;
    if (!in_array($usuarioActual['rol'], $roles)) {
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;"><h2>Acceso restringido</h2><p>No tienes permisos para ver esta pagina.</p><a href="index.php">Volver</a></div>');
    }
}
// ---- Helpers de rol, para usar en vistas (menu, botones, columnas) ----
function esAdmin() {
    global $usuarioActual;
    return isset($usuarioActual['rol']) && $usuarioActual['rol'] === 'admin';
}
function esCajero() {
    global $usuarioActual;
    return isset($usuarioActual['rol']) && $usuarioActual['rol'] === 'cajero';
}
// ---- Registro de auditoria (anulaciones y otras operaciones sensibles) ----
function registrarAuditoria($conn, $accion, $referencia = '', $detalle = '') {
    global $usuarioActual;
    $uid = isset($usuarioActual['id']) ? (int)$usuarioActual['id'] : null;
    $stmt = $conn->prepare("INSERT INTO auditoria (usuario_id, accion, referencia, detalle) VALUES (?,?,?,?)");
    $stmt->bind_param('isss', $uid, $accion, $referencia, $detalle);
    $stmt->execute();
    $stmt->close();
}
