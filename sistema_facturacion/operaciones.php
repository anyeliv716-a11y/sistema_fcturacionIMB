<?php
// ============================================================
//  operaciones.php — Bitacora de operaciones sensibles
//  ADMIN: ve todo el historial (anulaciones, cambios de CAI, etc.)
//  CAJERO: solo ve sus propias facturas emitidas del dia (sin
//          acceso a anulaciones, que son exclusivas del admin).
// ============================================================
require_once 'includes/auth.php';
require_once 'db.php';

$base = ''; $paginaActual = 'operaciones'; $titulo = 'Operaciones';

if (esAdmin()) {
    $desde = isset($_GET['desde']) ? esc($conn, $_GET['desde']) : date('Y-m-d', strtotime('-7 days'));
    $hasta = isset($_GET['hasta']) ? esc($conn, $_GET['hasta']) : date('Y-m-d');
    $rAud = $conn->query("SELECT a.*, u.nombre AS usuario_nombre FROM auditoria a
                           LEFT JOIN usuarios u ON u.id=a.usuario_id
                           WHERE DATE(a.created_at) BETWEEN '$desde' AND '$hasta'
                           ORDER BY a.id DESC LIMIT 300");
    $rAnuladas = $conn->query("SELECT f.numero, f.total, f.anulado_at, f.anulado_motivo, u1.nombre AS vendedor, u2.nombre AS anulado_por_nombre
                                FROM facturas f
                                LEFT JOIN usuarios u1 ON u1.id=f.usuario_id
                                LEFT JOIN usuarios u2 ON u2.id=f.anulado_por
                                WHERE f.estado='anulada' AND DATE(f.anulado_at) BETWEEN '$desde' AND '$hasta'
                                ORDER BY f.anulado_at DESC");
} else {
    // Cajero: solo su propia actividad del dia, de forma informativa (sin datos de otros usuarios)
    $hoy = date('Y-m-d');
    $rMias = $conn->query("SELECT numero, total, estado, metodo_pago, created_at FROM facturas
                            WHERE usuario_id=".(int)$usuarioActual['id']." AND DATE(created_at)='$hoy'
                            ORDER BY id DESC");
    $rResumenMio = $conn->query("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS monto FROM facturas
                                  WHERE usuario_id=".(int)$usuarioActual['id']." AND DATE(created_at)='$hoy' AND estado='emitida'");
    $resMio = $rResumenMio->fetch_assoc();
}

require 'includes/header.php';
?>

<?php if (esAdmin()): ?>
<div class="page-header"><div><h2>Operaciones</h2><p>Bitacora de auditoria: anulaciones y eventos sensibles del sistema</p></div></div>

<div class="card no-print" style="margin-bottom:16px;"><div class="card-body">
  <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
    <div class="form-group"><label>Desde</label><input type="date" name="desde" class="form-control" value="<?php echo $desde; ?>"></div>
    <div class="form-group"><label>Hasta</label><input type="date" name="hasta" class="form-control" value="<?php echo $hasta; ?>"></div>
    <button type="submit" class="btn btn-primary">Filtrar</button>
  </form>
</div></div>

<div style="display:grid;grid-template-columns:1fr;gap:18px;">
  <div class="card">
    <div class="card-header"><span class="card-title">Facturas Anuladas — Trazabilidad</span></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Factura</th><th class="text-right">Monto</th><th>Vendedor Original</th><th>Anulada por</th><th>Fecha/Hora</th><th>Motivo</th></tr></thead>
      <tbody>
      <?php if ($rAnuladas && $rAnuladas->num_rows > 0): while ($a = $rAnuladas->fetch_assoc()): ?>
      <tr>
        <td><strong><?php echo htmlspecialchars($a['numero']); ?></strong></td>
        <td class="text-right">L <?php echo number_format($a['total'],2); ?></td>
        <td><?php echo htmlspecialchars($a['vendedor'] ?: '—'); ?></td>
        <td><?php echo htmlspecialchars($a['anulado_por_nombre'] ?: '—'); ?></td>
        <td class="text-muted"><?php echo $a['anulado_at'] ? date('d/m/Y H:i', strtotime($a['anulado_at'])) : '—'; ?></td>
        <td><?php echo htmlspecialchars($a['anulado_motivo'] ?: '—'); ?></td>
      </tr>
      <?php endwhile; else: ?><tr><td colspan="6" class="text-center text-muted" style="padding:20px;">Sin facturas anuladas en el periodo — buena señal.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">Bitacora General (CAI, configuracion y otros eventos)</span></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Fecha/Hora</th><th>Usuario</th><th>Accion</th><th>Referencia</th><th>Detalle</th></tr></thead>
      <tbody>
      <?php if ($rAud && $rAud->num_rows > 0): while ($a = $rAud->fetch_assoc()): ?>
      <tr>
        <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($a['created_at'])); ?></td>
        <td><?php echo htmlspecialchars($a['usuario_nombre'] ?: '—'); ?></td>
        <td><span class="badge badge-info"><?php echo htmlspecialchars($a['accion']); ?></span></td>
        <td><?php echo htmlspecialchars($a['referencia']); ?></td>
        <td style="font-size:.82rem;"><?php echo htmlspecialchars($a['detalle']); ?></td>
      </tr>
      <?php endwhile; else: ?><tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Sin eventos registrados en el periodo.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<?php else: /* ===================== VISTA CAJERO ===================== */ ?>
<div class="page-header"><div><h2>Mis Operaciones de Hoy</h2><p>Resumen de tu actividad — solo puedes ver tus propias ventas</p></div></div>

<div class="stats-grid" style="grid-template-columns:repeat(2,1fr);margin-bottom:18px;">
  <div class="stat-card accent"><div class="stat-label">Facturas Emitidas Hoy</div><div class="stat-val"><?php echo $resMio['n']; ?></div></div>
  <div class="stat-card success"><div class="stat-label">Total Vendido Hoy</div><div class="stat-val">L <?php echo number_format($resMio['monto'],2); ?></div></div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Mis Facturas de Hoy</span></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Numero</th><th class="text-right">Total</th><th>Pago</th><th>Estado</th><th>Hora</th></tr></thead>
    <tbody>
    <?php if ($rMias && $rMias->num_rows > 0): while ($m = $rMias->fetch_assoc()): ?>
    <tr>
      <td><strong><?php echo htmlspecialchars($m['numero']); ?></strong></td>
      <td class="text-right">L <?php echo number_format($m['total'],2); ?></td>
      <td><?php echo ucfirst($m['metodo_pago']); ?></td>
      <td><?php $bc=array('emitida'=>'success','borrador'=>'warning','anulada'=>'danger'); echo '<span class="badge badge-'.$bc[$m['estado']].'">'.htmlspecialchars($m['estado']).'</span>'; ?></td>
      <td class="text-muted"><?php echo date('H:i', strtotime($m['created_at'])); ?></td>
    </tr>
    <?php endwhile; else: ?><tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Aun no has emitido facturas hoy.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <p style="font-size:.78rem;color:var(--color-muted);padding:12px 16px;">Nota: solo un Administrador puede anular facturas. Si necesitas anular una venta, solicitalo al administrador.</p>
</div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
