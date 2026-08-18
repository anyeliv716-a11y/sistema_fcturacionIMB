<?php
// ============================================================
//  productos.php — CRUD completo de productos
//  Crear, leer, editar y eliminar productos con código de barras
// ============================================================
require_once 'includes/auth.php';
require_once 'db.php';

$base         = '';
$paginaActual = 'productos';
$titulo       = 'Productos';

$msgOk  = '';
$msgErr = '';

// ---- GUARDAR (crear o actualizar) — exclusivo ADMIN ---------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    requireRol(array('admin')); // El cajero solo puede consultar el catálogo, no modificarlo

    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

    // --- Eliminar (solo necesita el ID) ---
    if ($accion === 'eliminar') {
        $id = (int)$_POST['id'];
        $conn->query("UPDATE productos SET activo=0 WHERE id=$id");
        $msgOk = 'Producto desactivado.';

    // --- Crear o editar (necesita todos los campos) ---
    } elseif ($accion === 'crear' || $accion === 'editar') {

        $codigo      = esc($conn, isset($_POST['codigo'])       ? $_POST['codigo']       : '');
        $nombre      = esc($conn, isset($_POST['nombre'])       ? $_POST['nombre']       : '');
        $descripcion = esc($conn, isset($_POST['descripcion'])  ? $_POST['descripcion']  : '');
        $cat_id      = (int)(isset($_POST['categoria_id'])      ? $_POST['categoria_id'] : 1);
        $precio      = floatval(isset($_POST['precio'])         ? $_POST['precio']       : 0);
        $costo       = floatval(isset($_POST['costo'])          ? $_POST['costo']        : 0);
        $stock       = (int)(isset($_POST['stock'])             ? $_POST['stock']        : 0);
        $unidad      = esc($conn, isset($_POST['unidad'])       ? $_POST['unidad']       : 'unidad');
        $impuesto    = floatval(isset($_POST['impuesto'])       ? $_POST['impuesto']     : 15);

        if (empty($codigo) || empty($nombre) || $precio < 0) {
            $msgErr = 'Código, nombre y precio son obligatorios.';

        } elseif ($accion === 'crear') {
            $sql = "INSERT INTO productos
                        (codigo, nombre, descripcion, categoria_id, precio, costo, stock, unidad, impuesto)
                    VALUES (
                        '$codigo', '$nombre', '$descripcion',
                        $cat_id, $precio, $costo, $stock, '$unidad', $impuesto
                    )";
            if ($conn->query($sql)) { $msgOk = 'Producto creado correctamente.'; }
            else                    { $msgErr = 'Error: ' . $conn->error; }

        } elseif ($accion === 'editar') {
            $id  = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $sql = "UPDATE productos SET
                        codigo='$codigo', nombre='$nombre', descripcion='$descripcion',
                        categoria_id=$cat_id, precio=$precio, costo=$costo, stock=$stock,
                        unidad='$unidad', impuesto=$impuesto
                    WHERE id=$id";
            if ($conn->query($sql)) { $msgOk = 'Producto actualizado.'; }
            else                    { $msgErr = 'Error: ' . $conn->error; }
        }

    // --- Ofertas: desactivar ---
    } elseif ($accion === 'oferta_eliminar') {
        $id = (int)$_POST['id'];
        $conn->query("UPDATE ofertas SET activo=0 WHERE id=$id");
        $msgOk = 'Oferta desactivada.';

    // --- Ofertas: crear o editar ---
    } elseif ($accion === 'oferta_crear' || $accion === 'oferta_editar') {

        $of_producto = (int)(isset($_POST['producto_id']) ? $_POST['producto_id'] : 0);
        $of_nombre   = esc($conn, isset($_POST['of_nombre']) ? $_POST['of_nombre'] : '');
        $of_tipo     = esc($conn, isset($_POST['of_tipo'])   ? $_POST['of_tipo']   : 'porcentaje');
        $of_valor    = floatval(isset($_POST['of_valor']) ? $_POST['of_valor'] : 0);
        $of_ini      = esc($conn, isset($_POST['of_inicio']) ? $_POST['of_inicio'] : '');
        $of_fin      = esc($conn, isset($_POST['of_fin'])    ? $_POST['of_fin']    : '');

        if ($of_producto <= 0 || $of_nombre === '' || $of_ini === '' || $of_fin === '' || $of_fin < $of_ini || $of_valor <= 0) {
            $msgErr = 'Revisa el producto, nombre, valor y las fechas de la oferta (fin debe ser posterior a inicio).';
        } elseif ($accion === 'oferta_crear') {
            $sql = "INSERT INTO ofertas (producto_id,nombre,tipo,valor,fecha_inicio,fecha_fin)
                    VALUES ($of_producto,'$of_nombre','$of_tipo',$of_valor,'$of_ini','$of_fin')";
            if ($conn->query($sql)) { $msgOk = 'Oferta registrada correctamente.'; }
            else                    { $msgErr = 'Error: ' . $conn->error; }
        } else {
            $of_id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $sql = "UPDATE ofertas SET producto_id=$of_producto, nombre='$of_nombre', tipo='$of_tipo',
                        valor=$of_valor, fecha_inicio='$of_ini', fecha_fin='$of_fin'
                    WHERE id=$of_id";
            if ($conn->query($sql)) { $msgOk = 'Oferta actualizada.'; }
            else                    { $msgErr = 'Error: ' . $conn->error; }
        }
    }
}
// ---- FILTROS -----------------------------------------------
$busq    = isset($_GET['busq'])   ? esc($conn, $_GET['busq'])   : '';
$catFil  = isset($_GET['cat'])    ? (int)$_GET['cat']           : 0;
$pag     = max(1, isset($_GET['pag']) ? (int)$_GET['pag'] : 1);
$porPag  = 15;

$where = "p.activo = 1";
if ($busq)   { $where .= " AND (p.nombre LIKE '%$busq%' OR p.codigo LIKE '%$busq%')"; }
if ($catFil) { $where .= " AND p.categoria_id = $catFil"; }

$rTotal = $conn->query("SELECT COUNT(*) AS n FROM productos p WHERE $where");
$total  = $rTotal ? (int)$rTotal->fetch_assoc()['n'] : 0;
$paginas = max(1, (int)ceil($total / $porPag));
$offset  = ($pag - 1) * $porPag;

$rProds = $conn->query("SELECT p.*, c.nombre AS cat_nombre
    FROM productos p
    LEFT JOIN categorias c ON c.id = p.categoria_id
    WHERE $where ORDER BY p.nombre LIMIT $porPag OFFSET $offset");

$rCats = $conn->query("SELECT * FROM categorias ORDER BY nombre");

// Producto a editar
$editProd = null;
if (isset($_GET['editar'])) {
    $eid = (int)$_GET['editar'];
    $r   = $conn->query("SELECT * FROM productos WHERE id=$eid LIMIT 1");
    if ($r) { $editProd = $r->fetch_assoc(); }
}

// ---- OFERTAS / PROMOCIONES ----------------------------------
$hoy = date('Y-m-d');
$rOfertas = $conn->query("SELECT o.*, p.nombre AS prod_nombre, p.codigo AS prod_codigo, p.precio AS prod_precio
                           FROM ofertas o LEFT JOIN productos p ON p.id = o.producto_id
                           ORDER BY o.activo DESC, o.fecha_fin DESC");
$rProdsTodos = $conn->query("SELECT id, nombre, codigo, precio FROM productos WHERE activo=1 ORDER BY nombre");

$editOferta = null;
if (isset($_GET['editar_oferta'])) {
    $oid = (int)$_GET['editar_oferta'];
    $r   = $conn->query("SELECT * FROM ofertas WHERE id=$oid LIMIT 1");
    if ($r) { $editOferta = $r->fetch_assoc(); }
}

require 'includes/header.php';
?>

<?php if ($msgOk):  ?><div class="alert alert-success">✅ <?php echo htmlspecialchars($msgOk); ?></div><?php endif; ?>
<?php if ($msgErr): ?><div class="alert alert-danger">⚠️ <?php echo htmlspecialchars($msgErr); ?></div><?php endif; ?>

<div class="tabs">
  <div class="tab-link active" data-tab="tCatalogo">Catálogo</div>
  <div class="tab-link" data-tab="tOfertas">🔥 Ofertas</div>
</div>

<div class="tab-panel active" id="tCatalogo">
<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;">

  <!-- ===== LISTA DE PRODUCTOS ============================== -->
  <div>
    <!-- Filtros -->
    <div class="card" style="margin-bottom:16px;">
      <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
        <div class="form-group" style="flex:2;min-width:140px;">
          <label>Buscar</label>
          <input type="text" name="busq" class="form-control" placeholder="Nombre o código..." value="<?php echo htmlspecialchars($busq); ?>">
        </div>
        <div class="form-group">
          <label>Categoría</label>
          <select name="cat" class="form-control">
            <option value="0">Todas</option>
            <?php $rCats->data_seek(0); while ($c = $rCats->fetch_assoc()): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $catFil === (int)$c['id'] ? 'selected':''; ?>>
              <?php echo htmlspecialchars($c['nombre']); ?>
            </option>
            <?php endwhile; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary">🔍 Filtrar</button>
        <a href="productos.php" class="btn btn-outline">✕</a>
      </form>
    </div>

    <div class="card">
      <div class="card-header">
        <span class="card-title">Catálogo de Productos (<?php echo $total; ?>)</span>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr>
            <th>Código</th><th>Nombre</th><th>Categoría</th>
            <th class="text-right">Precio</th>
            <?php if (esAdmin()): ?><th class="text-right">Costo</th><th class="text-right">Margen</th><?php endif; ?>
            <th class="text-right">Stock</th>
            <th>ISV</th><?php if (esAdmin()): ?><th></th><?php endif; ?>
          </tr></thead>
          <tbody>
          <?php if ($rProds && $rProds->num_rows > 0): while ($p = $rProds->fetch_assoc()):
              $costoVal = isset($p['costo']) ? (float)$p['costo'] : 0.0;
              $margenL = (float)$p['precio'] - $costoVal;
              $margenPct = ((float)$p['precio'] > 0) ? ($margenL / (float)$p['precio'] * 100) : 0;
          ?>
          <tr>
            <td style="font-size:.78rem;font-family:monospace;"><?php echo htmlspecialchars($p['codigo']); ?></td>
            <td><strong><?php echo htmlspecialchars($p['nombre']); ?></strong>
              <?php if ($p['descripcion']): ?>
              <br><small style="color:var(--color-muted);"><?php echo htmlspecialchars(substr($p['descripcion'],0,50)); ?></small>
              <?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars($p['cat_nombre']); ?></td>
            <td class="text-right"><strong>L <?php echo number_format($p['precio'],2); ?></strong></td>
            <?php if (esAdmin()): ?>
            <td class="text-right">L <?php echo number_format($costoVal,2); ?></td>
            <td class="text-right"><span class="badge <?php echo $margenPct>=25?'badge-success':($margenPct>=10?'badge-warning':'badge-danger'); ?>"><?php echo number_format($margenPct,1); ?>%</span></td>
            <?php endif; ?>
            <td class="text-right">
              <span class="badge <?php echo $p['stock'] <= 5 ? 'badge-danger' : 'badge-success'; ?>">
                <?php echo $p['stock']; ?>
              </span>
            </td>
            <td><?php echo $p['impuesto']; ?>%</td>
            <?php if (esAdmin()): ?>
            <td style="white-space:nowrap;">
              <a href="?editar=<?php echo $p['id']; ?>" class="btn btn-warning btn-sm">✏️</a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('¿Desactivar este producto?');">
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id"     value="<?php echo $p['id']; ?>">
                <button type="submit" class="btn btn-danger btn-sm">🗑</button>
              </form>
            </td>
            <?php endif; ?>
          </tr>
          <?php endwhile; else: ?>
          <tr><td colspan="9" class="text-center" style="color:var(--color-muted);padding:24px;">No hay productos.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Paginación -->
      <?php if ($paginas > 1): ?>
      <div style="display:flex;gap:6px;justify-content:center;padding-top:14px;flex-wrap:wrap;">
        <?php for ($i=1;$i<=$paginas;$i++): ?>
        <a href="?pag=<?php echo $i; ?>&busq=<?php echo urlencode($busq); ?>&cat=<?php echo $catFil; ?>"
           class="btn <?php echo $i===$pag?'btn-primary':'btn-outline'; ?> btn-sm"><?php echo $i; ?></a>
        <?php endfor; ?>
      </div>
      <?php endif; ?>
    </div>
  </div><!-- /lista -->

  <!-- ===== FORMULARIO CREAR / EDITAR — solo ADMIN ========== -->
  <div>
    <?php if (!esAdmin()): ?>
    <div class="card"><div class="card-body" style="text-align:center;color:var(--color-muted);padding:30px 16px;">
      🔒 Solo un Administrador puede crear, editar o desactivar productos.<br>Como cajero puedes consultar el catálogo y usarlo al facturar.
    </div></div>
    <?php else: ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title"><?php echo $editProd ? '✏️ Editar Producto' : '➕ Nuevo Producto'; ?></span>
        <?php if ($editProd): ?>
        <a href="productos.php" class="btn btn-outline btn-sm">+ Nuevo</a>
        <?php endif; ?>
      </div>

      <form method="POST">
        <input type="hidden" name="accion" value="<?php echo $editProd ? 'editar' : 'crear'; ?>">
        <?php if ($editProd): ?>
        <input type="hidden" name="id" value="<?php echo $editProd['id']; ?>">
        <?php endif; ?>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Código de Barras / QR *</label>
          <div style="display:flex;gap:6px;">
            <input type="text" name="codigo" class="form-control" id="campoCodigoProducto"
                   placeholder="Ej: 7501000111171 o SRV-001" required
                   value="<?php echo $editProd ? htmlspecialchars($editProd['codigo']) : ''; ?>">
            <button type="button" class="btn btn-outline btn-sm" id="btnScanProd" title="Escanear código">📷</button>
          </div>
        </div>

        <!-- Mini scanner para el campo código -->
        <div id="scannerProdContainer" style="display:none;margin-bottom:12px;">
          <div class="scanner-wrap" style="max-width:100%;">
            <video id="scannerProdVideo" autoplay playsinline muted></video>
            <div class="scanner-overlay"><div class="scanner-box"></div></div>
          </div>
          <button type="button" class="btn btn-danger btn-sm" style="margin-top:6px;width:100%;" id="btnCancelScanProd">Cancelar</button>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Nombre del Producto *</label>
          <input type="text" name="nombre" class="form-control" required
                 value="<?php echo $editProd ? htmlspecialchars($editProd['nombre']) : ''; ?>">
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Descripción</label>
          <textarea name="descripcion" class="form-control" rows="2"><?php echo $editProd ? htmlspecialchars($editProd['descripcion']) : ''; ?></textarea>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;">
          <div class="form-group">
            <label>Categoría</label>
            <select name="categoria_id" class="form-control">
              <?php $rCats->data_seek(0); while ($c = $rCats->fetch_assoc()): ?>
              <option value="<?php echo $c['id']; ?>"
                <?php echo ($editProd && $editProd['categoria_id'] == $c['id']) ? 'selected':''; ?>>
                <?php echo htmlspecialchars($c['nombre']); ?>
              </option>
              <?php endwhile; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Unidad</label>
            <input type="text" name="unidad" class="form-control" value="<?php echo $editProd ? htmlspecialchars($editProd['unidad']) : 'unidad'; ?>">
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;">
          <div class="form-group">
            <label>Precio de Venta (L) *</label>
            <input type="number" name="precio" class="form-control" min="0" step="0.01" required
                   value="<?php echo $editProd ? $editProd['precio'] : '0.00'; ?>">
          </div>
          <div class="form-group">
            <label>Costo (L)</label>
            <input type="number" name="costo" class="form-control" min="0" step="0.01"
                   value="<?php echo $editProd ? (isset($editProd['costo']) ? $editProd['costo'] : '0.00') : '0.00'; ?>">
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
          <div class="form-group">
            <label>Stock</label>
            <input type="number" name="stock" class="form-control" min="0"
                   value="<?php echo $editProd ? $editProd['stock'] : '0'; ?>">
          </div>
          <div class="form-group">
            <label>ISV % (15 estándar / 18 según producto)</label>
            <input type="number" name="impuesto" class="form-control" min="0" max="100" step="0.01"
                   value="<?php echo $editProd ? $editProd['impuesto'] : '15'; ?>">
          </div>
        </div>

        <button type="submit" class="btn btn-success btn-block">
          <?php echo $editProd ? '💾 Guardar Cambios' : '➕ Crear Producto'; ?>
        </button>
      </form>
    </div>
    <?php endif; ?>
  </div>

</div>
</div><!-- /tCatalogo -->

<!-- ============ TAB OFERTAS ============ -->
<div class="tab-panel" id="tOfertas">
<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;">

  <!-- ===== LISTA DE OFERTAS ================================ -->
  <div class="card">
    <div class="card-header"><span class="card-title">🔥 Ofertas y Promociones</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr>
          <th>Producto</th><th>Oferta</th><th class="text-right">Precio Normal</th>
          <th class="text-right">Precio con Oferta</th><th>Vigencia</th><th>Estado</th>
          <?php if (esAdmin()): ?><th></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php if ($rOfertas && $rOfertas->num_rows > 0): while ($o = $rOfertas->fetch_assoc()):
            $precioNormal = (float)$o['prod_precio'];
            if ($o['tipo'] === 'porcentaje') {
                $precioOferta = $precioNormal - ($precioNormal * (float)$o['valor'] / 100);
                $etiquetaValor = number_format($o['valor'],0).'% de descuento';
            } elseif ($o['tipo'] === 'monto') {
                $precioOferta = max(0, $precioNormal - (float)$o['valor']);
                $etiquetaValor = 'L '.number_format($o['valor'],2).' de descuento';
            } else {
                $precioOferta = (float)$o['valor'];
                $etiquetaValor = 'Precio especial';
            }
            $vigente = $o['activo'] && $hoy >= $o['fecha_inicio'] && $hoy <= $o['fecha_fin'];
            $vencida = $hoy > $o['fecha_fin'];
            $proxima = $hoy < $o['fecha_inicio'];
        ?>
        <tr>
          <td><strong><?php echo htmlspecialchars($o['prod_nombre'] ?: '—'); ?></strong><br>
            <small style="color:var(--color-muted);"><?php echo htmlspecialchars($o['prod_codigo']); ?></small></td>
          <td><?php echo htmlspecialchars($o['nombre']); ?><br><small style="color:var(--color-muted);"><?php echo $etiquetaValor; ?></small></td>
          <td class="text-right" style="text-decoration:line-through;color:var(--color-muted);">L <?php echo number_format($precioNormal,2); ?></td>
          <td class="text-right"><strong style="color:#b91c1c;">L <?php echo number_format($precioOferta,2); ?></strong></td>
          <td><?php echo date('d/m/Y',strtotime($o['fecha_inicio'])); ?> — <?php echo date('d/m/Y',strtotime($o['fecha_fin'])); ?></td>
          <td>
            <?php if (!$o['activo']): ?><span class="badge badge-gray">inactiva</span>
            <?php elseif ($vencida): ?><span class="badge badge-danger">vencida</span>
            <?php elseif ($proxima): ?><span class="badge badge-warning">próxima</span>
            <?php elseif ($vigente): ?><span class="badge badge-success">vigente</span>
            <?php endif; ?>
          </td>
          <?php if (esAdmin()): ?>
          <td style="white-space:nowrap;">
            <a href="?editar_oferta=<?php echo $o['id']; ?>#tOfertas" class="btn btn-warning btn-sm" onclick="setTimeout(function(){document.querySelector('[data-tab=tOfertas]').click();},0);">✏️</a>
            <?php if ($o['activo']): ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('¿Desactivar esta oferta?');">
              <input type="hidden" name="accion" value="oferta_eliminar">
              <input type="hidden" name="id" value="<?php echo $o['id']; ?>">
              <button type="submit" class="btn btn-danger btn-sm">🗑</button>
            </form>
            <?php endif; ?>
          </td>
          <?php endif; ?>
        </tr>
        <?php endwhile; else: ?>
        <tr><td colspan="7" class="text-center" style="color:var(--color-muted);padding:24px;">No hay ofertas registradas todavía.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ===== FORMULARIO CREAR / EDITAR OFERTA — solo ADMIN === -->
  <div>
    <?php if (!esAdmin()): ?>
    <div class="card"><div class="card-body" style="text-align:center;color:var(--color-muted);padding:30px 16px;">
      🔒 Solo un Administrador puede crear o desactivar ofertas.<br>Como cajero puedes ver las promociones vigentes aquí.
    </div></div>
    <?php else: ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title"><?php echo $editOferta ? '✏️ Editar Oferta' : '➕ Nueva Oferta'; ?></span>
        <?php if ($editOferta): ?>
        <a href="productos.php#tOfertas" class="btn btn-outline btn-sm">+ Nueva</a>
        <?php endif; ?>
      </div>
      <form method="POST">
        <input type="hidden" name="accion" value="<?php echo $editOferta ? 'oferta_editar' : 'oferta_crear'; ?>">
        <?php if ($editOferta): ?>
        <input type="hidden" name="id" value="<?php echo $editOferta['id']; ?>">
        <?php endif; ?>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Producto *</label>
          <select name="producto_id" class="form-control" required>
            <option value="">Selecciona un producto...</option>
            <?php $rProdsTodos->data_seek(0); while ($pp = $rProdsTodos->fetch_assoc()): ?>
            <option value="<?php echo $pp['id']; ?>" <?php echo ($editOferta && $editOferta['producto_id']==$pp['id'])?'selected':''; ?>>
              <?php echo htmlspecialchars($pp['nombre']); ?> (L <?php echo number_format($pp['precio'],2); ?>)
            </option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Nombre de la Oferta *</label>
          <input type="text" name="of_nombre" class="form-control" required placeholder="Ej: Black Friday, 2x1 Verano..."
                 value="<?php echo $editOferta ? htmlspecialchars($editOferta['nombre']) : ''; ?>">
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;">
          <div class="form-group">
            <label>Tipo de Descuento</label>
            <select name="of_tipo" class="form-control">
              <option value="porcentaje" <?php echo ($editOferta && $editOferta['tipo']=='porcentaje')?'selected':''; ?>>% Porcentaje</option>
              <option value="monto" <?php echo ($editOferta && $editOferta['tipo']=='monto')?'selected':''; ?>>L Monto Fijo</option>
              <option value="precio_especial" <?php echo ($editOferta && $editOferta['tipo']=='precio_especial')?'selected':''; ?>>Precio Especial</option>
            </select>
          </div>
          <div class="form-group">
            <label>Valor *</label>
            <input type="number" name="of_valor" class="form-control" min="0.01" step="0.01" required
                   value="<?php echo $editOferta ? $editOferta['valor'] : ''; ?>">
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
          <div class="form-group">
            <label>Desde *</label>
            <input type="date" name="of_inicio" class="form-control" required
                   value="<?php echo $editOferta ? $editOferta['fecha_inicio'] : date('Y-m-d'); ?>">
          </div>
          <div class="form-group">
            <label>Hasta *</label>
            <input type="date" name="of_fin" class="form-control" required
                   value="<?php echo $editOferta ? $editOferta['fecha_fin'] : ''; ?>">
          </div>
        </div>

        <button type="submit" class="btn btn-success btn-block">
          <?php echo $editOferta ? '💾 Guardar Cambios' : '➕ Crear Oferta'; ?>
        </button>
        <p style="font-size:.75rem;color:var(--color-muted);margin-top:10px;">
          "Porcentaje" y "Monto Fijo" se restan del precio normal. "Precio Especial" reemplaza el precio por el valor indicado.
        </p>
      </form>
    </div>
    <?php endif; ?>
  </div>

</div>
</div><!-- /tOfertas -->

<script>
document.querySelectorAll('.tab-link').forEach(function(tab){
  tab.addEventListener('click', function(){
    document.querySelectorAll('.tab-link').forEach(function(t){ t.classList.remove('active'); });
    document.querySelectorAll('.tab-panel').forEach(function(p){ p.classList.remove('active'); });
    tab.classList.add('active');
    document.getElementById(tab.getAttribute('data-tab')).classList.add('active');
  });
});
<?php if (isset($_GET['editar_oferta'])): ?>
document.querySelector('[data-tab="tOfertas"]').click();
<?php endif; ?>
</script>

<?php if (esAdmin()): ?>
<script>
// Scanner para el campo de código del producto
var scannerProd = null;
document.getElementById('btnScanProd').addEventListener('click', function() {
  if (typeof ZXing === 'undefined') { alert('ZXing no disponible'); return; }
  document.getElementById('scannerProdContainer').style.display = 'block';
  scannerProd = new ZXing.BrowserMultiFormatReader();
  scannerProd.decodeFromVideoDevice(null, 'scannerProdVideo', function(result, err) {
    if (result) {
      document.getElementById('campoCodigoProducto').value = result.getText();
      cerrarScanProd();
    }
  });
});
document.getElementById('btnCancelScanProd').addEventListener('click', cerrarScanProd);
function cerrarScanProd() {
  if (scannerProd) { scannerProd.reset(); scannerProd = null; }
  document.getElementById('scannerProdContainer').style.display = 'none';
}
</script>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
