<?php
require_once 'includes/auth.php'; require_once 'db.php';
$base=''; $paginaActual='facturas'; $titulo='Facturas';
$busq=isset($_GET['busq'])?esc($conn,$_GET['busq']):'';
$estado=isset($_GET['estado'])?esc($conn,$_GET['estado']):'';
$desde=isset($_GET['desde'])?esc($conn,$_GET['desde']):'';
$hasta=isset($_GET['hasta'])?esc($conn,$_GET['hasta']):'';
$pag=max(1,isset($_GET['pag'])?(int)$_GET['pag']:1); $porPag=20;
$where='1=1';
if($busq)   $where.=" AND (f.numero LIKE '%$busq%' OR c.nombre LIKE '%$busq%' OR c.identidad LIKE '%$busq%')";
if($estado) $where.=" AND f.estado='$estado'";
if($desde)  $where.=" AND f.fecha>='$desde'";
if($hasta)  $where.=" AND f.fecha<='$hasta'";
$rTotal=$conn->query("SELECT COUNT(*) AS n FROM facturas f LEFT JOIN clientes c ON c.id=f.cliente_id WHERE $where");
$total=(int)$rTotal->fetch_assoc()['n'];
$paginas=max(1,(int)ceil($total/$porPag)); $offset=($pag-1)*$porPag;
$rF=$conn->query("SELECT f.*,c.nombre AS cliente_nombre FROM facturas f LEFT JOIN clientes c ON c.id=f.cliente_id WHERE $where ORDER BY f.id DESC LIMIT $porPag OFFSET $offset");
$rSum=$conn->query("SELECT COALESCE(SUM(total),0) AS gt,COUNT(*) AS n FROM facturas f LEFT JOIN clientes c ON c.id=f.cliente_id WHERE $where AND f.estado='emitida'");
$sum=$rSum->fetch_assoc();
$qStr=http_build_query(array('busq'=>$busq,'estado'=>$estado,'desde'=>$desde,'hasta'=>$hasta));
require 'includes/header.php';
?>
<div class="page-header"><div><h2>Facturas</h2><p>Historial y busqueda de facturas</p></div><a href="factura.php" class="btn btn-primary">Nueva Factura</a></div>
<div class="card" style="margin-bottom:14px;">
  <div class="card-body">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
      <div class="form-group" style="flex:2;min-width:140px;"><label>Buscar</label><input type="text" name="busq" class="form-control" placeholder="N. factura, cliente, identidad..." value="<?php echo htmlspecialchars($busq); ?>"></div>
      <div class="form-group"><label>Estado</label><select name="estado" class="form-control"><option value="">Todos</option><option value="emitida" <?php echo $estado==='emitida'?'selected':''; ?>>Emitida</option><option value="borrador" <?php echo $estado==='borrador'?'selected':''; ?>>Borrador</option><option value="anulada" <?php echo $estado==='anulada'?'selected':''; ?>>Anulada</option></select></div>
      <div class="form-group"><label>Desde</label><input type="date" name="desde" class="form-control" value="<?php echo $desde; ?>"></div>
      <div class="form-group"><label>Hasta</label><input type="date" name="hasta" class="form-control" value="<?php echo $hasta; ?>"></div>
      <button type="submit" class="btn btn-primary">Filtrar</button>
      <a href="facturas_lista.php" class="btn btn-gray">Limpiar</a>
    </form>
  </div>
</div>
<div style="display:flex;gap:16px;margin-bottom:14px;align-items:center;flex-wrap:wrap;">
  <span style="font-size:.84rem;color:var(--color-muted);"><strong><?php echo $total; ?></strong> facturas encontradas &nbsp;|&nbsp; Total emitidas: <strong>L <?php echo number_format($sum['gt'],2); ?></strong></span>
</div>
<div class="card">
  <div class="table-wrap"><table>
    <thead><tr><th>N. Factura</th><th>Fecha</th><th>Cliente</th><th class="text-right">Subtotal</th><th class="text-right">ISV</th><th class="text-right">Total</th><th>Pago</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php if($rF&&$rF->num_rows>0): while($f=$rF->fetch_assoc()): ?>
    <tr>
      <td><strong><?php echo htmlspecialchars($f['numero']); ?></strong></td>
      <td><?php echo date('d/m/Y',strtotime($f['fecha'])); ?></td>
      <td><?php echo htmlspecialchars($f['cliente_nombre']); ?></td>
      <td class="text-right">L <?php echo number_format($f['subtotal'],2); ?></td>
      <td class="text-right">L <?php echo number_format($f['impuesto_total'],2); ?></td>
      <td class="text-right"><strong>L <?php echo number_format($f['total'],2); ?></strong></td>
      <td><?php echo ucfirst($f['metodo_pago']); ?></td>
      <td><?php $bc=array('emitida'=>'success','borrador'=>'warning','anulada'=>'danger');$claseBadge=isset($bc[$f['estado']])?$bc[$f['estado']]:'gray';echo '<span class="badge badge-'.$claseBadge.'">'.htmlspecialchars($f['estado']).'</span>'; ?></td>
      <td><a href="factura_ver.php?id=<?php echo $f['id']; ?>" class="btn btn-outline btn-sm">Ver</a></td>
    </tr>
    <?php endwhile; else: ?><tr><td colspan="9" class="text-center text-muted" style="padding:24px;">No se encontraron facturas.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?php if($paginas>1): ?>
  <div style="display:flex;gap:6px;justify-content:center;padding:14px;flex-wrap:wrap;">
    <?php for($i=1;$i<=$paginas;$i++): ?><a href="?pag=<?php echo $i; ?>&<?php echo $qStr; ?>" class="btn <?php echo $i===$pag?'btn-primary':'btn-gray'; ?> btn-sm"><?php echo $i; ?></a><?php endfor; ?>
  </div>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
