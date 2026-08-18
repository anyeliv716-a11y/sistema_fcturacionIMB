<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status()===PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['usuario_id'])) { http_response_code(401); echo json_encode(array('ok'=>false,'error'=>'Sesion no valida.')); exit; }
require_once 'db.php';
$resp = array('ok'=>false,'producto'=>null,'error'=>'');
if (isset($_GET['unidades'])) {
    $r = $conn->query("SELECT id,nombre FROM unidades_medida WHERE activo=1 ORDER BY id ASC");
    $list=array(); if($r){while($row=$r->fetch_assoc()){$list[]=$row;}}
    $resp['ok']=true; $resp['unidades']=$list;
} elseif (!empty($_GET['codigo'])) {
    $c = esc($conn, $_GET['codigo']);
    $r = $conn->query("SELECT p.*, c.nombre AS categoria_nombre, ua.nombre AS unidad_alt_nombre FROM productos p LEFT JOIN categorias c ON c.id=p.categoria_id LEFT JOIN unidades_medida ua ON ua.id=p.unidad_alt_id WHERE p.codigo='$c' AND p.activo=1 LIMIT 1");
    if ($r && $r->num_rows>0) { $resp['ok']=true; $resp['producto']=$r->fetch_assoc(); }
    else { $resp['error']='Producto no encontrado.'; }
} elseif (!empty($_GET['q'])) {
    $q = esc($conn, $_GET['q']);
    $r = $conn->query("SELECT p.id,p.codigo,p.nombre,p.precio,p.stock,p.unidad,p.impuesto,p.imagen_url,p.unidad_alt_id,p.unidad_alt_cantidad,ua.nombre AS unidad_alt_nombre FROM productos p LEFT JOIN unidades_medida ua ON ua.id=p.unidad_alt_id WHERE (p.nombre LIKE '%$q%' OR p.codigo LIKE '%$q%') AND p.activo=1 ORDER BY p.nombre LIMIT 20");
    $list=array(); if($r){while($row=$r->fetch_assoc()){$list[]=$row;}}
    $resp['ok']=true; $resp['productos']=$list;
} elseif (!empty($_GET['id'])) {
    $id=(int)$_GET['id'];
    $r=$conn->query("SELECT p.*,c.nombre AS categoria_nombre, ua.nombre AS unidad_alt_nombre FROM productos p LEFT JOIN categorias c ON c.id=p.categoria_id LEFT JOIN unidades_medida ua ON ua.id=p.unidad_alt_id WHERE p.id=$id AND p.activo=1 LIMIT 1");
    if($r&&$r->num_rows>0){$resp['ok']=true;$resp['producto']=$r->fetch_assoc();}
    else{$resp['error']='Producto no encontrado.';}
} else { $resp['error']='Parametro requerido: codigo, q o id.'; }
echo json_encode($resp, JSON_UNESCAPED_UNICODE); $conn->close();
