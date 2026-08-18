<?php
require_once 'includes/auth.php';
require_once 'db.php';
$base=''; $paginaActual='dashboard'; $titulo='Dashboard';
$hoy=date('Y-m-d'); $iniMes=date('Y-m-01');

// ============================================================
//  VISTA CAJERO — operativa, sin cifras de negocio
//  Sin ventas del dia/mes, sin grafica, sin cobros por metodo,
//  sin montos de otras facturas. Solo: Nueva Factura, acceso a
//  Facturas, alerta de stock y su propio conteo de hoy.
// ============================================================
if (esCajero()) {

    $rStockBajo=$conn->query("SELECT COUNT(*) AS n FROM productos WHERE activo=1 AND stock<=stock_minimo");
    $stockBajoN=(int)$rStockBajo->fetch_assoc()['n'];
    $rStock=$conn->query("SELECT nombre,codigo,stock,stock_minimo FROM productos WHERE activo=1 AND stock<=stock_minimo ORDER BY stock ASC LIMIT 8");

    // "Mis facturas de hoy" — solo cantidad, nunca montos de la empresa.
    // Se verifica primero si la tabla facturas tiene columna usuario_id.
    $misFacturasHoyN = null;
    $chkCol = $conn->query("SHOW COLUMNS FROM facturas LIKE 'usuario_id'");
    if ($chkCol && $chkCol->num_rows > 0) {
        $uid = (int)$usuarioActual['id'];
        $rMias = $conn->query("SELECT COUNT(*) AS n FROM facturas WHERE usuario_id=$uid AND DATE(created_at)='$hoy' AND estado='emitida'");
        if ($rMias) { $misFacturasHoyN = (int)$rMias->fetch_assoc()['n']; }
    }

    require 'includes/header.php';
    ?>
    <style>
      .cajero-hero{display:block;background:var(--color-accent);color:#fff;border-radius:16px;padding:34px 28px;text-align:center;text-decoration:none;box-shadow:0 6px 18px rgba(0,0,0,.12);margin-bottom:22px;transition:transform .15s ease,opacity .15s ease;}
      .cajero-hero:hover{opacity:.92;transform:translateY(-2px);}
      .cajero-hero .cajero-icon{font-size:2.6rem;line-height:1;margin-bottom:8px;display:block;}
      .cajero-hero .cajero-title{font-size:1.6rem;font-weight:800;display:block;}
      .cajero-hero .cajero-sub{font-size:.95rem;opacity:.9;display:block;margin-top:4px;}
      .cajero-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;}
      .cajero-tile{display:block;background:var(--color-card);border:1px solid var(--color-border);border-radius:14px;padding:24px 20px;text-decoration:none;color:inherit;transition:transform .15s ease,box-shadow .15s ease;}
      .cajero-tile:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(0,0,0,.4);border-color:#2c3c36;}
      .cajero-tile .tile-icon{font-size:1.8rem;display:block;margin-bottom:10px;}
      .cajero-tile .tile-title{font-size:1.15rem;font-weight:700;display:block;}
      .cajero-tile .tile-sub{font-size:.85rem;color:var(--color-muted);display:block;margin-top:4px;}
      .cajero-tile.alert{border-color:var(--color-gold);background:rgba(220,172,76,.1);}
      .cajero-tile .tile-count{font-size:2rem;font-weight:800;display:block;margin:2px 0;}
      @media (max-width:640px){ .cajero-hero{padding:26px 18px;} .cajero-hero .cajero-title{font-size:1.35rem;} }
    </style>

    <div class="page-header">
      <div><h2>Hola, <?php echo htmlspecialchars($usuarioActual['nombre']); ?></h2><p><?php echo date('d \d\e F \d\e Y'); ?></p></div>
    </div>

    <a href="factura.php" class="cajero-hero">
      <span class="cajero-icon">🧾</span>
      <span class="cajero-title">Nueva Factura</span>
      <span class="cajero-sub">Toca aqui para comenzar a facturar</span>
    </a>

    <div class="cajero-grid">
      <a href="facturas_lista.php" class="cajero-tile">
        <span class="tile-icon">📋</span>
        <span class="tile-title">Ver Facturas</span>
        <span class="tile-sub">Consultar facturas emitidas</span>
      </a>

      <?php if ($misFacturasHoyN !== null): ?>
      <a href="facturas_lista.php" class="cajero-tile">
        <span class="tile-icon">✅</span>
        <span class="tile-count"><?php echo $misFacturasHoyN; ?></span>
        <span class="tile-title" style="font-size:.95rem;">Mis Facturas de Hoy</span>
      </a>
      <?php endif; ?>

      <?php if ($stockBajoN > 0): ?>
      <a href="productos.php" class="cajero-tile alert">
        <span class="tile-icon">⚠️</span>
        <span class="tile-count"><?php echo $stockBajoN; ?></span>
        <span class="tile-title" style="font-size:.95rem;">Producto<?php echo $stockBajoN!=1?'s':''; ?> con Stock Bajo</span>
      </a>
      <?php endif; ?>
    </div>

    <?php if ($stockBajoN > 0 && $rStock && $rStock->num_rows > 0): ?>
    <div class="card" style="margin-top:20px;">
      <div class="card-header"><span class="card-title">Alerta de Stock</span><a href="productos.php" class="btn btn-gray btn-sm">Ver todos</a></div>
      <div class="table-wrap"><table>
        <thead><tr><th>Producto</th><th class="text-right">Mínimo</th><th class="text-right">Stock</th></tr></thead>
        <tbody>
        <?php while($p=$rStock->fetch_assoc()): ?>
        <tr>
          <td><div style="font-weight:600;font-size:.9rem;"><?php echo htmlspecialchars($p['nombre']); ?></div><div style="font-size:.75rem;color:var(--color-muted);"><?php echo htmlspecialchars($p['codigo']); ?></div></td>
          <td class="text-right" style="color:var(--color-muted);"><?php echo (int)$p['stock_minimo']; ?></td>
          <td class="text-right"><span class="<?php echo $p['stock']==0?'badge badge-danger':'stock-low'; ?>"><?php echo $p['stock']==0?'Agotado':$p['stock']; ?></span></td>
        </tr>
        <?php endwhile; ?>
        </tbody>
      </table></div>
    </div>
    <?php endif; ?>

    <?php require 'includes/footer.php'; ?>
    <?php
    exit;
}

// ============================================================
//  VISTA ADMIN — sin cambios
// ============================================================
$rHoy=$conn->query("SELECT COUNT(*) AS n,COALESCE(SUM(total),0) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at)='$hoy'");
$hoyData=$rHoy->fetch_assoc();
$rMes=$conn->query("SELECT COUNT(*) AS n,COALESCE(SUM(total),0) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at) BETWEEN '$iniMes' AND '$hoy'");
$mesData=$rMes->fetch_assoc();
$rBorr=$conn->query("SELECT COUNT(*) AS n FROM facturas WHERE estado='borrador'");
$borrData=$rBorr->fetch_assoc();
$rStockBajo=$conn->query("SELECT COUNT(*) AS n FROM productos WHERE activo=1 AND stock<=stock_minimo");
$stockBajoN=(int)$rStockBajo->fetch_assoc()['n'];
$rGrafica=$conn->query("SELECT DATE(created_at) AS dia,COALESCE(SUM(total),0) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at)>=DATE_SUB('$hoy',INTERVAL 13 DAY) GROUP BY dia ORDER BY dia ASC");
$graficaDias=array();$graficaMontos=array();$graficaMax=0;
$mapaG=array();
if($rGrafica){while($g=$rGrafica->fetch_assoc()){$mapaG[$g['dia']]=(float)$g['monto'];}}
for($i=13;$i>=0;$i--){$d=date('Y-m-d',strtotime("-$i days",strtotime($hoy)));$m=isset($mapaG[$d])?$mapaG[$d]:0;$graficaDias[]=date('d/m',strtotime($d));$graficaMontos[]=$m;if($m>$graficaMax)$graficaMax=$m;}
$rPagos=$conn->query("SELECT metodo_pago,COUNT(*) AS n,SUM(total) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at)='$hoy' GROUP BY metodo_pago ORDER BY monto DESC");
$rUlt=$conn->query("SELECT f.numero,f.id,f.total,f.estado,f.metodo_pago,f.created_at,c.nombre AS cliente FROM facturas f LEFT JOIN clientes c ON c.id=f.cliente_id ORDER BY f.id DESC LIMIT 6");
$rStock=$conn->query("SELECT nombre,codigo,stock,stock_minimo FROM productos WHERE activo=1 AND stock<=stock_minimo ORDER BY stock ASC LIMIT 8");
require 'includes/header.php';
?>
<div class="page-header">
  <div><h2>Dashboard</h2><p>Resumen operativo — <?php echo date('d \d\e F \d\e Y'); ?></p></div>
  <a href="factura.php" class="btn btn-primary">Nueva Factura</a>
</div>
<div class="stats-grid">
  <div class="stat-card accent"><div class="stat-label">Ventas Hoy</div><div class="stat-val">L <?php echo number_format($hoyData['monto'],2); ?></div><div class="stat-sub"><?php echo $hoyData['n']; ?> factura<?php echo $hoyData['n']!=1?'s':''; ?> emitida<?php echo $hoyData['n']!=1?'s':''; ?></div></div>
  <div class="stat-card success"><div class="stat-label">Ventas Este Mes</div><div class="stat-val">L <?php echo number_format($mesData['monto'],2); ?></div><div class="stat-sub"><?php echo $mesData['n']; ?> facturas — <?php echo date('F Y'); ?></div></div>
  <div class="stat-card warning"><div class="stat-label">Stock Bajo</div><div class="stat-val"><?php echo $stockBajoN; ?></div><div class="stat-sub">Productos por debajo de su stock mínimo</div></div>
  <div class="stat-card <?php echo $borrData['n']>0?'danger':'accent'; ?>"><div class="stat-label">Facturas Borrador</div><div class="stat-val"><?php echo $borrData['n']; ?></div><div class="stat-sub">Sin emitir</div></div>
</div>
<div style="display:grid;grid-template-columns:2fr 1fr;gap:18px;">
  <div class="card">
    <div class="card-header"><span class="card-title">Ventas — Ultimos 14 Dias (L)</span></div>
    <div class="card-body">
      <?php if($graficaMax>0): ?>
      <div class="chart-bar-wrap">
        <?php foreach($graficaMontos as $idx=>$monto): $pct=$graficaMax>0?max(3,round(($monto/$graficaMax)*100)):3; ?>
        <div class="chart-bar-col">
          <?php if($monto>0): ?><div class="chart-val">L<?php echo number_format($monto,0); ?></div><?php endif; ?>
          <div class="chart-bar" style="height:<?php echo $pct; ?>%" title="<?php echo $graficaDias[$idx]; ?>: L <?php echo number_format($monto,2); ?>"></div>
          <div class="chart-label"><?php echo $graficaDias[$idx]; ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?><div style="text-align:center;padding:30px 0;color:var(--color-muted);font-size:.85rem;">Sin ventas en los ultimos 14 dias.</div><?php endif; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><span class="card-title">Cobros de Hoy</span></div>
    <div class="card-body" style="padding:0;">
      <?php if($rPagos&&$rPagos->num_rows>0): ?>
      <table><thead><tr><th>Metodo</th><th class="text-right">Fact.</th><th class="text-right">Monto</th></tr></thead><tbody>
      <?php while($p=$rPagos->fetch_assoc()): ?><tr><td><?php echo ucfirst($p['metodo_pago']); ?></td><td class="text-right"><?php echo $p['n']; ?></td><td class="text-right"><strong>L <?php echo number_format($p['monto'],2); ?></strong></td></tr><?php endwhile; ?>
      </tbody></table>
      <?php else: ?><div style="padding:20px;text-align:center;color:var(--color-muted);font-size:.84rem;">Sin cobros registrados hoy.</div><?php endif; ?>
    </div>
  </div>
</div>
<div style="display:grid;grid-template-columns:3fr 2fr;gap:18px;">
  <div class="card">
    <div class="card-header"><span class="card-title">Ultimas Facturas</span><a href="facturas_lista.php" class="btn btn-gray btn-sm">Ver todas</a></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Numero</th><th>Cliente</th><th>Hora</th><th class="text-right">Total</th><th>Estado</th></tr></thead>
      <tbody>
      <?php if($rUlt&&$rUlt->num_rows>0): while($f=$rUlt->fetch_assoc()): ?>
      <tr>
        <td><a href="factura_ver.php?id=<?php echo $f['id']; ?>" style="color:var(--color-accent);font-weight:600;"><?php echo htmlspecialchars($f['numero']); ?></a></td>
        <td><?php echo htmlspecialchars($f['cliente']); ?></td>
        <td class="text-muted"><?php echo date('H:i',strtotime($f['created_at'])); ?></td>
        <td class="text-right"><strong>L <?php echo number_format($f['total'],2); ?></strong></td>
        <td><?php $bc=array('emitida'=>'success','borrador'=>'warning','anulada'=>'danger');$claseBadge=isset($bc[$f['estado']])?$bc[$f['estado']]:'gray';echo '<span class="badge badge-'.$claseBadge.'">'.htmlspecialchars($f['estado']).'</span>'; ?></td>
      </tr>
      <?php endwhile; else: ?><tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Sin facturas registradas.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-header"><span class="card-title">Alerta de Stock</span><a href="productos.php" class="btn btn-gray btn-sm">Gestionar</a></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Producto</th><th class="text-right">Mínimo</th><th class="text-right">Stock</th></tr></thead>
      <tbody>
      <?php if($rStock&&$rStock->num_rows>0): while($p=$rStock->fetch_assoc()): ?>
      <tr>
        <td><div style="font-weight:600;font-size:.83rem;"><?php echo htmlspecialchars($p['nombre']); ?></div><div style="font-size:.72rem;color:var(--color-muted);"><?php echo htmlspecialchars($p['codigo']); ?></div></td>
        <td class="text-right" style="color:var(--color-muted);"><?php echo (int)$p['stock_minimo']; ?></td>
        <td class="text-right"><span class="<?php echo $p['stock']==0?'badge badge-danger':'stock-low'; ?>"><?php echo $p['stock']==0?'Agotado':$p['stock']; ?></span></td>
      </tr>
      <?php endwhile; else: ?><tr><td colspan="3" class="text-center text-muted" style="padding:20px;">Todos los productos tienen stock suficiente.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php require 'includes/footer.php'; ?>
