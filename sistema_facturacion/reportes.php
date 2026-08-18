<?php
// ============================================================
//  reportes.php — Reportes de ventas para el dueño del negocio
//  Acceso exclusivo ADMIN (el cajero tiene su propia vista
//  resumida en operaciones.php).
// ============================================================
require_once 'includes/auth.php';
requireRol(array('admin'));
require_once 'db.php';

$desde = isset($_GET['desde']) ? esc($conn, $_GET['desde']) : date('Y-m-01');
$hasta = isset($_GET['hasta']) ? esc($conn, $_GET['hasta']) : date('Y-m-d');

// ============================================================
//  EXPORTAR A CSV (Excel) — se ejecuta antes de imprimir HTML
// ============================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $tipo = isset($_GET['tipo']) ? $_GET['tipo'] : 'general';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=reporte_'.$tipo.'_'.$desde.'_a_'.$hasta.'.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM para acentos en Excel

    if ($tipo === 'vendedor') {
        fputcsv($out, array('Vendedor','Facturas','Total Vendido'));
        $r = $conn->query("SELECT COALESCE(u.nombre,'Sin asignar') AS vendedor, COUNT(*) AS n, SUM(f.total) AS monto
                            FROM facturas f LEFT JOIN usuarios u ON u.id=f.usuario_id
                            WHERE f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                            GROUP BY f.usuario_id ORDER BY monto DESC");
        while ($row = $r->fetch_assoc()) { fputcsv($out, array($row['vendedor'],$row['n'],number_format($row['monto'],2,'.',''))); }

    } elseif ($tipo === 'productos') {
        fputcsv($out, array('Codigo','Producto','Cantidad Vendida','Ingreso'));
        $r = $conn->query("SELECT p.codigo,p.nombre,SUM(d.cantidad) AS vendidos,SUM(d.subtotal) AS ingreso
                            FROM factura_detalle d LEFT JOIN productos p ON p.id=d.producto_id LEFT JOIN facturas f ON f.id=d.factura_id
                            WHERE f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                            GROUP BY d.producto_id ORDER BY ingreso DESC");
        while ($row = $r->fetch_assoc()) { fputcsv($out, array($row['codigo'],$row['nombre'],$row['vendidos'],number_format($row['ingreso'],2,'.',''))); }

    } elseif ($tipo === 'margen') {
        fputcsv($out, array('Codigo','Producto','Categoria','Precio','Costo','Margen L','Margen %','Cant. Vendida','Utilidad Total'));
        $r = $conn->query("SELECT p.codigo,p.nombre,c.nombre AS categoria,p.precio,p.costo,
                            COALESCE(SUM(d.cantidad),0) AS vendidos, COALESCE(SUM(d.cantidad),0)*(p.precio-p.costo) AS utilidad
                            FROM productos p LEFT JOIN categorias c ON c.id=p.categoria_id
                            LEFT JOIN factura_detalle d ON d.producto_id=p.id
                            LEFT JOIN facturas f ON f.id=d.factura_id AND f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                            WHERE p.activo=1 GROUP BY p.id ORDER BY utilidad DESC");
        while ($row = $r->fetch_assoc()) {
            $margenL = $row['precio']-$row['costo']; $margenPct = $row['precio']>0 ? ($margenL/$row['precio']*100) : 0;
            fputcsv($out, array($row['codigo'],$row['nombre'],$row['categoria'],number_format($row['precio'],2,'.',''),number_format($row['costo'],2,'.',''),number_format($margenL,2,'.',''),number_format($margenPct,1,'.',''),$row['vendidos'],number_format($row['utilidad'],2,'.','')));
        }
    } else {
        fputcsv($out, array('Fecha','Facturas','Monto'));
        $r = $conn->query("SELECT DATE(created_at) AS dia,COUNT(*) AS n,SUM(total) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at) BETWEEN '$desde' AND '$hasta' GROUP BY dia ORDER BY dia DESC");
        while ($row = $r->fetch_assoc()) { fputcsv($out, array($row['dia'],$row['n'],number_format($row['monto'],2,'.',''))); }
    }
    fclose($out);
    exit;
}

$base=''; $paginaActual='reportes'; $titulo='Reportes de Ventas';

// ---- Reporte General -----------------------------------------
$rDia=$conn->query("SELECT DATE(created_at) AS dia,COUNT(*) AS n,SUM(total) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at) BETWEEN '$desde' AND '$hasta' GROUP BY dia ORDER BY dia ASC");
$diasLbl=array(); $diasMonto=array(); $filasDia=array();
if($rDia){ while($d=$rDia->fetch_assoc()){ $diasLbl[]=date('d/m',strtotime($d['dia'])); $diasMonto[]=(float)$d['monto']; $filasDia[]=$d; } }
$rPago=$conn->query("SELECT metodo_pago,COUNT(*) AS n,SUM(total) AS monto FROM facturas WHERE estado='emitida' AND DATE(created_at) BETWEEN '$desde' AND '$hasta' GROUP BY metodo_pago ORDER BY monto DESC");
$pagoLbl=array(); $pagoMonto=array(); $filasPago=array();
if($rPago){ while($p=$rPago->fetch_assoc()){ $pagoLbl[]=ucfirst($p['metodo_pago']); $pagoMonto[]=(float)$p['monto']; $filasPago[]=$p; } }
$rGen=$conn->query("SELECT COUNT(*) AS n,COALESCE(SUM(total),0) AS total,COALESCE(SUM(impuesto_total),0) AS isv,COALESCE(SUM(descuento),0) AS desc_total FROM facturas WHERE estado='emitida' AND DATE(created_at) BETWEEN '$desde' AND '$hasta'");
$gen=$rGen->fetch_assoc();

// ---- Por Vendedor ----------------------------------------------
$rVend=$conn->query("SELECT COALESCE(u.nombre,'Sin asignar') AS vendedor, COUNT(*) AS n, SUM(f.total) AS monto
                      FROM facturas f LEFT JOIN usuarios u ON u.id=f.usuario_id
                      WHERE f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                      GROUP BY f.usuario_id ORDER BY monto DESC");
$vendLbl=array(); $vendMonto=array(); $filasVend=array();
if($rVend){ while($v=$rVend->fetch_assoc()){ $vendLbl[]=$v['vendedor']; $vendMonto[]=(float)$v['monto']; $filasVend[]=$v; } }

// ---- Productos: mas vendidos / menos vendidos -------------------
$rTop=$conn->query("SELECT p.nombre,p.codigo,SUM(d.cantidad) AS vendidos,SUM(d.subtotal) AS ingreso FROM factura_detalle d LEFT JOIN productos p ON p.id=d.producto_id LEFT JOIN facturas f ON f.id=d.factura_id WHERE f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta' GROUP BY d.producto_id ORDER BY ingreso DESC LIMIT 10");
$rBottom=$conn->query("SELECT p.nombre,p.codigo,p.stock,COALESCE(SUM(d.cantidad),0) AS vendidos FROM productos p LEFT JOIN factura_detalle d ON d.producto_id=p.id LEFT JOIN facturas f ON f.id=d.factura_id AND f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta' WHERE p.activo=1 GROUP BY p.id ORDER BY vendidos ASC LIMIT 10");

// ---- Margen por producto y por categoria -------------------------
$rMargen=$conn->query("SELECT p.codigo,p.nombre,p.precio,p.costo,COALESCE(SUM(d.cantidad),0) AS vendidos, COALESCE(SUM(d.cantidad),0)*(p.precio-p.costo) AS utilidad
                        FROM productos p LEFT JOIN factura_detalle d ON d.producto_id=p.id
                        LEFT JOIN facturas f ON f.id=d.factura_id AND f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                        WHERE p.activo=1 GROUP BY p.id ORDER BY utilidad DESC LIMIT 15");
$rMargenCat=$conn->query("SELECT c.nombre AS categoria, COALESCE(SUM(d.cantidad),0) AS vendidos, COALESCE(SUM(d.cantidad*(p.precio-p.costo)),0) AS utilidad
                           FROM categorias c LEFT JOIN productos p ON p.categoria_id=c.id
                           LEFT JOIN factura_detalle d ON d.producto_id=p.id
                           LEFT JOIN facturas f ON f.id=d.factura_id AND f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                           GROUP BY c.id ORDER BY utilidad DESC");
$catLbl=array(); $catMonto=array(); $filasCat=array();
if($rMargenCat){ while($c=$rMargenCat->fetch_assoc()){ $catLbl[]=$c['categoria']; $catMonto[]=(float)$c['utilidad']; $filasCat[]=$c; } }

// ---- Fiscal / Cumplimiento ----------------------------------------
$rFiscal=$conn->query("SELECT COUNT(*) AS n_anuladas, COALESCE(SUM(total),0) AS monto_anuladas FROM facturas WHERE estado='anulada' AND DATE(created_at) BETWEEN '$desde' AND '$hasta'");
$fiscal=$rFiscal->fetch_assoc();
$rIsvDetalle=$conn->query("SELECT impuesto, COUNT(DISTINCT f.id) AS facturas, SUM(d.subtotal) AS base, SUM(d.subtotal*d.impuesto/100) AS isv
                            FROM factura_detalle d LEFT JOIN facturas f ON f.id=d.factura_id
                            WHERE f.estado='emitida' AND DATE(f.created_at) BETWEEN '$desde' AND '$hasta'
                            GROUP BY impuesto ORDER BY impuesto");
$caiTodos = $conn->query("SELECT * FROM cai ORDER BY id DESC");
$empresa = getEmpresa($conn);

require 'includes/header.php';
?>
<div class="page-header"><div><h2>Reportes de Ventas</h2><p>Analisis de facturacion, vendedores, productos y margenes</p></div>
  <div style="display:flex;gap:8px;">
    <button onclick="window.print()" class="btn btn-gray no-print">🖨️ Imprimir / PDF</button>
  </div>
</div>

<div class="card no-print" style="margin-bottom:16px;"><div class="card-body"><form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
  <div class="form-group"><label>Desde</label><input type="date" name="desde" class="form-control" value="<?php echo $desde; ?>"></div>
  <div class="form-group"><label>Hasta</label><input type="date" name="hasta" class="form-control" value="<?php echo $hasta; ?>"></div>
  <button type="submit" class="btn btn-primary">Generar Reporte</button>
</form></div></div>

<div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:18px;">
  <div class="stat-card accent"><div class="stat-label">Facturas Emitidas</div><div class="stat-val"><?php echo $gen['n']; ?></div></div>
  <div class="stat-card success"><div class="stat-label">Total Vendido</div><div class="stat-val">L <?php echo number_format($gen['total'],2); ?></div></div>
  <div class="stat-card warning"><div class="stat-label">ISV Cobrado</div><div class="stat-val">L <?php echo number_format($gen['isv'],2); ?></div></div>
  <div class="stat-card <?php echo $fiscal['n_anuladas']>0?'danger':''; ?>"><div class="stat-label">Facturas Anuladas</div><div class="stat-val"><?php echo $fiscal['n_anuladas']; ?></div></div>
</div>

<div class="tabs no-print">
  <div class="tab-link active" data-tab="tGeneral">General</div>
  <div class="tab-link" data-tab="tVendedor">Ventas por Vendedor</div>
  <div class="tab-link" data-tab="tProductos">Productos</div>
  <div class="tab-link" data-tab="tMargen">Margen de Ganancia</div>
  <div class="tab-link" data-tab="tFiscal">Fiscal / Cumplimiento</div>
</div>

<!-- ============ TAB GENERAL ============ -->
<div class="tab-panel active" id="tGeneral">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px;">
    <div class="card">
      <div class="card-header"><span class="card-title">Ventas por Dia</span></div>
      <div class="card-body"><canvas id="chartDia" height="200"></canvas></div>
    </div>
    <div class="card">
      <div class="card-header"><span class="card-title">Por Metodo de Pago</span></div>
      <div class="card-body"><canvas id="chartPago" height="200"></canvas></div>
    </div>
  </div>
  <div class="card" style="margin-top:18px;">
    <div class="card-header"><span class="card-title">Detalle Diario</span>
      <a href="?desde=<?php echo $desde; ?>&hasta=<?php echo $hasta; ?>&export=csv&tipo=general" class="btn btn-outline btn-sm no-print">⬇ Exportar Excel</a>
    </div>
    <div class="table-wrap"><table><thead><tr><th>Fecha</th><th class="text-right">Facturas</th><th class="text-right">Monto</th></tr></thead><tbody>
    <?php if(count($filasDia)>0): foreach(array_reverse($filasDia) as $d): ?><tr><td><?php echo date('d/m/Y',strtotime($d['dia'])); ?></td><td class="text-right"><?php echo $d['n']; ?></td><td class="text-right"><strong>L <?php echo number_format($d['monto'],2); ?></strong></td></tr><?php endforeach; else: ?><tr><td colspan="3" class="text-center text-muted" style="padding:20px;">Sin datos.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
</div>

<!-- ============ TAB VENDEDOR ============ -->
<div class="tab-panel" id="tVendedor">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px;">
    <div class="card"><div class="card-header"><span class="card-title">Ventas por Vendedor</span></div><div class="card-body"><canvas id="chartVend" height="220"></canvas></div></div>
    <div class="card">
      <div class="card-header"><span class="card-title">Detalle por Vendedor</span>
        <a href="?desde=<?php echo $desde; ?>&hasta=<?php echo $hasta; ?>&export=csv&tipo=vendedor" class="btn btn-outline btn-sm no-print">⬇ Exportar Excel</a>
      </div>
      <div class="table-wrap"><table><thead><tr><th>Vendedor</th><th class="text-right">Facturas</th><th class="text-right">Monto</th></tr></thead><tbody>
      <?php if(count($filasVend)>0): foreach($filasVend as $v): ?><tr><td><?php echo htmlspecialchars($v['vendedor']); ?></td><td class="text-right"><?php echo $v['n']; ?></td><td class="text-right"><strong>L <?php echo number_format($v['monto'],2); ?></strong></td></tr><?php endforeach; else: ?><tr><td colspan="3" class="text-center text-muted" style="padding:20px;">Sin datos.</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
  </div>
</div>

<!-- ============ TAB PRODUCTOS ============ -->
<div class="tab-panel" id="tProductos">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px;">
    <div class="card">
      <div class="card-header"><span class="card-title">Top 10 Mas Vendidos</span>
        <a href="?desde=<?php echo $desde; ?>&hasta=<?php echo $hasta; ?>&export=csv&tipo=productos" class="btn btn-outline btn-sm no-print">⬇ Excel</a>
      </div>
      <div class="table-wrap"><table><thead><tr><th>Producto</th><th class="text-right">Cant.</th><th class="text-right">Ingreso</th></tr></thead><tbody>
      <?php if($rTop&&$rTop->num_rows>0): while($p=$rTop->fetch_assoc()): ?><tr><td><div style="font-weight:600;"><?php echo htmlspecialchars($p['nombre']); ?></div><div style="font-size:.72rem;color:var(--color-muted);"><?php echo htmlspecialchars($p['codigo']); ?></div></td><td class="text-right"><?php echo $p['vendidos']; ?></td><td class="text-right"><strong>L <?php echo number_format($p['ingreso'],2); ?></strong></td></tr><?php endwhile; else: ?><tr><td colspan="3" class="text-center text-muted" style="padding:20px;">Sin datos.</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
    <div class="card">
      <div class="card-header"><span class="card-title">Menos Vendidos (rotacion lenta)</span></div>
      <div class="table-wrap"><table><thead><tr><th>Producto</th><th class="text-right">Vendidos</th><th class="text-right">Stock actual</th></tr></thead><tbody>
      <?php if($rBottom&&$rBottom->num_rows>0): while($p=$rBottom->fetch_assoc()): ?><tr><td><div style="font-weight:600;"><?php echo htmlspecialchars($p['nombre']); ?></div><div style="font-size:.72rem;color:var(--color-muted);"><?php echo htmlspecialchars($p['codigo']); ?></div></td><td class="text-right"><?php echo $p['vendidos']; ?></td><td class="text-right"><?php echo $p['stock']; ?></td></tr><?php endwhile; else: ?><tr><td colspan="3" class="text-center text-muted" style="padding:20px;">Sin datos.</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
  </div>
</div>

<!-- ============ TAB MARGEN ============ -->
<div class="tab-panel" id="tMargen">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px;">
    <div class="card"><div class="card-header"><span class="card-title">Utilidad por Categoria</span></div><div class="card-body"><canvas id="chartCat" height="220"></canvas></div></div>
    <div class="card">
      <div class="card-header"><span class="card-title">Margen por Producto</span>
        <a href="?desde=<?php echo $desde; ?>&hasta=<?php echo $hasta; ?>&export=csv&tipo=margen" class="btn btn-outline btn-sm no-print">⬇ Excel</a>
      </div>
      <div class="table-wrap"><table><thead><tr><th>Producto</th><th class="text-right">Precio</th><th class="text-right">Costo</th><th class="text-right">Margen</th><th class="text-right">Utilidad</th></tr></thead><tbody>
      <?php if($rMargen&&$rMargen->num_rows>0): while($m=$rMargen->fetch_assoc()):
          $margenPct = $m['precio']>0 ? (($m['precio']-$m['costo'])/$m['precio']*100) : 0; ?>
      <tr><td><?php echo htmlspecialchars($m['nombre']); ?></td><td class="text-right">L <?php echo number_format($m['precio'],2); ?></td><td class="text-right">L <?php echo number_format($m['costo'],2); ?></td>
      <td class="text-right"><span class="badge <?php echo $margenPct>=25?'badge-success':($margenPct>=10?'badge-warning':'badge-danger'); ?>"><?php echo number_format($margenPct,1); ?>%</span></td>
      <td class="text-right"><strong>L <?php echo number_format($m['utilidad'],2); ?></strong></td></tr>
      <?php endwhile; else: ?><tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Sin datos.</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
  </div>
</div>

<!-- ============ TAB FISCAL ============ -->
<div class="tab-panel" id="tFiscal">
  <div class="card" style="margin-bottom:18px;">
    <div class="card-header"><span class="card-title">ISV por Tasa (15% / 18%)</span></div>
    <div class="table-wrap"><table><thead><tr><th>Tasa ISV</th><th class="text-right">Facturas involucradas</th><th class="text-right">Base Gravable</th><th class="text-right">ISV Recaudado</th></tr></thead><tbody>
    <?php if($rIsvDetalle&&$rIsvDetalle->num_rows>0): while($i=$rIsvDetalle->fetch_assoc()): ?>
    <tr><td><?php echo number_format($i['impuesto'],0); ?>%</td><td class="text-right"><?php echo $i['facturas']; ?></td><td class="text-right">L <?php echo number_format($i['base'],2); ?></td><td class="text-right"><strong>L <?php echo number_format($i['isv'],2); ?></strong></td></tr>
    <?php endwhile; else: ?><tr><td colspan="4" class="text-center text-muted" style="padding:20px;">Sin datos.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>

  <div class="card" style="margin-bottom:18px;">
    <div class="card-header"><span class="card-title">Rangos CAI y Consumo de Numeracion</span></div>
    <div class="table-wrap"><table><thead><tr><th>CAI</th><th>Rango</th><th class="text-right">Emitidas</th><th>Vence</th><th>Estado</th></tr></thead><tbody>
    <?php if($caiTodos&&$caiTodos->num_rows>0): while($c=$caiTodos->fetch_assoc()):
        $vencido = strtotime($c['fecha_limite']) < strtotime(date('Y-m-d'));
        $agotado = $c['correlativo_actual'] >= $c['rango_fin']; ?>
    <tr><td style="font-family:monospace;font-size:.78rem;"><?php echo htmlspecialchars($c['cai']); ?></td>
    <td><?php echo number_format($c['rango_inicio']); ?>—<?php echo number_format($c['rango_fin']); ?></td>
    <td class="text-right"><?php echo number_format($c['correlativo_actual']); ?></td>
    <td><?php echo date('d/m/Y',strtotime($c['fecha_limite'])); ?></td>
    <td><?php if(!$c['activo']): ?><span class="badge badge-gray">inactivo</span><?php elseif($vencido||$agotado): ?><span class="badge badge-danger">no disponible</span><?php else: ?><span class="badge badge-success">vigente</span><?php endif; ?></td></tr>
    <?php endwhile; else: ?><tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Sin rangos CAI registrados. Ve a <a href="cai.php">Config. Fiscal</a>.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">Cumplimiento — Resumen del Periodo</span></div>
    <div class="card-body" style="font-size:.85rem;line-height:1.9;">
      RTN Empresa: <strong><?php echo htmlspecialchars($empresa['rtn']); ?></strong><br>
      Facturas emitidas: <strong><?php echo $gen['n']; ?></strong> &nbsp;|&nbsp;
      Facturas anuladas: <strong><?php echo $fiscal['n_anuladas']; ?></strong> (monto: L <?php echo number_format($fiscal['monto_anuladas'],2); ?>)<br>
      Descuentos otorgados: <strong>L <?php echo number_format($gen['desc_total'],2); ?></strong><br>
      <span style="color:var(--color-muted);">La numeracion de facturas es correlativa dentro de cada rango CAI y no permite saltos ni reutilizacion de folios anulados.</span>
      <br><a href="operaciones.php" style="text-decoration:underline;">Ver bitácora completa de anulaciones →</a>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
// ---- Graficas ----
var diasLbl   = <?php echo json_encode($diasLbl); ?>;
var diasMonto = <?php echo json_encode($diasMonto); ?>;
var pagoLbl   = <?php echo json_encode($pagoLbl); ?>;
var pagoMonto = <?php echo json_encode($pagoMonto); ?>;
var vendLbl   = <?php echo json_encode($vendLbl); ?>;
var vendMonto = <?php echo json_encode($vendMonto); ?>;
var catLbl    = <?php echo json_encode($catLbl); ?>;
var catMonto  = <?php echo json_encode($catMonto); ?>;
var paleta = ['#5cd6ab','#d1ab68','#8fb4f5','#e2705a','#a78bda','#4fc3d9','#e28ab0','#9ec26a'];

// Colores base de Chart.js ajustados al tema oscuro (texto, rejilla, tooltip)
Chart.defaults.color = '#98a49d';
Chart.defaults.borderColor = 'rgba(255,255,255,.08)';
Chart.defaults.plugins.tooltip.backgroundColor = '#0a1214';
Chart.defaults.plugins.tooltip.titleColor = '#e9edea';
Chart.defaults.plugins.tooltip.bodyColor = '#e9edea';
Chart.defaults.plugins.tooltip.borderColor = '#24312c';
Chart.defaults.plugins.tooltip.borderWidth = 1;

new Chart(document.getElementById('chartDia'), { type:'line', data:{ labels:diasLbl, datasets:[{label:'Ventas (L)', data:diasMonto, borderColor:'#5cd6ab', backgroundColor:'rgba(46,168,130,.15)', fill:true, tension:.3}] }, options:{ plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true}} } });
new Chart(document.getElementById('chartPago'), { type:'doughnut', data:{ labels:pagoLbl, datasets:[{data:pagoMonto, backgroundColor:paleta}] }, options:{ plugins:{legend:{position:'bottom'}} } });
new Chart(document.getElementById('chartVend'), { type:'bar', data:{ labels:vendLbl, datasets:[{label:'Total Vendido (L)', data:vendMonto, backgroundColor:'#5cd6ab'}] }, options:{ plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true}} } });
new Chart(document.getElementById('chartCat'), { type:'pie', data:{ labels:catLbl, datasets:[{data:catMonto, backgroundColor:paleta}] }, options:{ plugins:{legend:{position:'bottom'}} } });
</script>

<?php require 'includes/footer.php'; ?>
