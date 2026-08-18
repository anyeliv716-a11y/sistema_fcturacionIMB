<?php
// ============================================================
//  factura.php — Crear nueva factura
//  Incluye lector de código de barras y QR por cámara,
//  búsqueda por número de producto / código manual,
//  y autocompletado por nombre.
// ============================================================
require_once 'includes/auth.php';
require_once 'db.php';

$base         = '';
$paginaActual = 'factura';
$titulo       = 'Nueva Factura';
$empresa      = getEmpresa($conn);

$msgOk  = '';
$msgErr = '';

// ---- Requisito fiscal: no se puede facturar sin un CAI vigente ----
$caiActivo = getCaiActivo($conn);
$puedeFacturar = ($caiActivo !== null);

// ---- Guardar factura (POST) --------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_factura'])) {

    if (!$puedeFacturar) {
        $msgErr = 'No hay un CAI vigente registrado. No es posible emitir facturas hasta que un administrador registre un rango CAI valido en "Config. Fiscal".';
    } else {

    $cliente_id   = (int)$_POST['cliente_id'];
    $metodo_pago  = esc($conn, $_POST['metodo_pago']);
    $notas        = esc($conn, $_POST['notas']);
    $descuento_g  = floatval($_POST['descuento_global']);
    $codigos      = isset($_POST['prod_id'])    ? $_POST['prod_id']    : array();
    $cantidades   = isset($_POST['cantidad'])   ? $_POST['cantidad']   : array();
    $precios      = isset($_POST['precio'])     ? $_POST['precio']     : array();
    $impuestos    = isset($_POST['impuesto'])   ? $_POST['impuesto']   : array();

    if (empty($codigos)) {
        $msgErr = 'Debes agregar al menos un producto.';
    } else {
        // Numero correlativo dentro del rango CAI activo (sin saltos, nunca retrocede)
        $caiId       = (int)$caiActivo['id'];
        $correlativo = (int)$caiActivo['correlativo_actual'] + 1;
        $numero      = formatoNumeroFactura($caiActivo, $correlativo);
        $usuarioId   = (int)$usuarioActual['id'];

        $subtotal = 0; $impTotal = 0;
        foreach ($codigos as $i => $pid) {
            $q = floatval($cantidades[$i]);
            $p = floatval($precios[$i]);
            $t = floatval($impuestos[$i]);
            $sub = $q * $p;
            $subtotal += $sub;
            $impTotal += $sub * ($t / 100);
        }
        $total = $subtotal - $descuento_g + $impTotal;
        $fecha = date('Y-m-d');

        $stmt = $conn->prepare(
            "INSERT INTO facturas (numero, cliente_id, usuario_id, cai_id, correlativo, fecha, subtotal, descuento, impuesto_total, total, metodo_pago, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('siiiisddddss', $numero, $cliente_id, $usuarioId, $caiId, $correlativo, $fecha,
                          $subtotal, $descuento_g, $impTotal, $total, $metodo_pago, $notas);

        if ($stmt->execute()) {
            $fid = $conn->insert_id;
            foreach ($codigos as $i => $pid) {
                $pid2 = (int)$pid;
                $q    = floatval($cantidades[$i]);
                $p    = floatval($precios[$i]);
                $t    = floatval($impuestos[$i]);
                $sub  = $q * $p;
                $dStmt = $conn->prepare(
                    "INSERT INTO factura_detalle (factura_id, producto_id, cantidad, precio_unit, impuesto, subtotal)
                     VALUES (?,?,?,?,?,?)"
                );
                $dStmt->bind_param('iidddd', $fid, $pid2, $q, $p, $t, $sub);
                $dStmt->execute();
                $dStmt->close();
                // Reducir stock
                $conn->query("UPDATE productos SET stock = stock - $q WHERE id = $pid2 AND stock >= $q");
            }
            $stmt->close();
            // Avanzar el correlativo del CAI: nunca puede retroceder, garantiza numeracion sin saltos
            $conn->query("UPDATE cai SET correlativo_actual = $correlativo WHERE id = $caiId AND correlativo_actual = " . ((int)$caiActivo['correlativo_actual']));
            header('Location: factura_ver.php?id=' . $fid . '&nuevo=1');
            exit;
        } else {
            $msgErr = 'Error al guardar la factura: ' . $conn->error;
            $stmt->close();
        }
    }
    }
}

// ---- Cargar clientes y empresa ----------------------------
$rClientes = $conn->query("SELECT id, nombre FROM clientes WHERE activo=1 ORDER BY nombre");

require 'includes/header.php';
?>

<?php if ($msgErr): ?>
<div class="alert alert-danger">⚠️ <?php echo htmlspecialchars($msgErr); ?></div>
<?php endif; ?>

<?php if (!$puedeFacturar): ?>
<div class="alert alert-danger">
  🚫 <strong>No se pueden emitir facturas.</strong> No existe un rango CAI vigente (activo, dentro de su fecha límite y con folios disponibles).
  <?php if (esAdmin()): ?>Ve a <a href="cai.php" style="text-decoration:underline;font-weight:700;">Config. Fiscal (CAI)</a> para registrar el rango autorizado por la SAR.
  <?php else: ?>Solicita a un administrador que registre el CAI vigente antes de continuar.<?php endif; ?>
</div>
<?php else: ?>
<div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-size:.82rem;">
  📋 CAI vigente: <strong><?php echo htmlspecialchars($caiActivo['cai']); ?></strong> &nbsp;|&nbsp;
  Próximo N°: <strong><?php echo htmlspecialchars(formatoNumeroFactura($caiActivo,(int)$caiActivo['correlativo_actual']+1)); ?></strong> &nbsp;|&nbsp;
  Vence: <?php echo date('d/m/Y', strtotime($caiActivo['fecha_limite'])); ?>
</div>
<?php endif; ?>

<form method="POST" id="formFactura" <?php echo !$puedeFacturar ? 'style="opacity:.55;pointer-events:none;"' : ''; ?>>
<div style="display:grid;grid-template-columns:1fr 360px;gap:20px;align-items:start;">

  <!-- ===== COLUMNA IZQUIERDA: Productos =================== -->
  <div>

    <!-- Scanner QR / Código de barras -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">📷 Agregar Producto</span>
        <div style="display:flex;gap:8px;">
          <button type="button" class="btn btn-outline btn-sm" id="btnOpenScanner">📷 Cámara</button>
          <button type="button" class="btn btn-outline btn-sm" id="btnCloseScanner" style="display:none;">✖ Cerrar cámara</button>
        </div>
      </div>

      <!-- Video scanner -->
      <div id="scannerContainer" style="display:none;margin-bottom:16px;">
        <div class="scanner-wrap">
          <video id="scannerVideo" autoplay playsinline muted></video>
          <div class="scanner-overlay">
            <div class="scanner-box"></div>
            <div class="scanner-line"></div>
          </div>
        </div>
        <p style="text-align:center;color:var(--color-muted);font-size:.82rem;margin-top:8px;">
          Apunta la cámara al código de barras o QR del producto
        </p>
      </div>

      <!-- Búsqueda manual -->
      <div class="form-grid" style="grid-template-columns:1fr 1fr 1fr auto;">
        <div class="form-group" style="grid-column:span 2;">
          <label>Código / Nombre del producto</label>
          <input type="text" id="buscarProducto" class="form-control"
                 placeholder="Escribe código o nombre..." autocomplete="off">
          <div id="autocompleteList" style="position:relative;"></div>
        </div>
        <div class="form-group">
          <label>Cantidad</label>
          <input type="number" id="cantidadInput" class="form-control" value="1" min="1" step="1">
        </div>
        <div class="form-group" style="justify-content:flex-end;">
          <label>&nbsp;</label>
          <button type="button" class="btn btn-primary" id="btnAgregar">Agregar</button>
        </div>
      </div>
    </div>

    <!-- Tabla de productos en la factura -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">Detalle de la Factura</span>
        <span id="itemCount" style="color:var(--color-muted);font-size:.85rem;">0 productos</span>
      </div>
      <div class="table-wrap">
        <table id="tablaDetalle">
          <thead><tr>
            <th>Producto</th><th>Código</th><th class="text-right">Precio</th>
            <th class="text-right">Cant.</th><th class="text-right">ISV%</th>
            <th class="text-right">Subtotal</th><th></th>
          </tr></thead>
          <tbody id="tbodyDetalle">
            <tr id="filaVacia"><td colspan="7" class="text-center" style="color:var(--color-muted);padding:24px;">
              Escanea un código o busca un producto para comenzar
            </td></tr>
          </tbody>
        </table>
      </div>
    </div>

  </div><!-- /columna izquierda -->

  <!-- ===== COLUMNA DERECHA: Datos de la factura =========== -->
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">Datos de la Factura</span></div>

      <div class="form-group" style="margin-bottom:12px;">
        <label>Cliente</label>
        <select name="cliente_id" class="form-control" id="selectCliente">
          <?php if ($rClientes): while ($cl = $rClientes->fetch_assoc()): ?>
          <option value="<?php echo $cl['id']; ?>"><?php echo htmlspecialchars($cl['nombre']); ?></option>
          <?php endwhile; endif; ?>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label>Método de Pago</label>
        <select name="metodo_pago" class="form-control">
          <option value="efectivo">💵 Efectivo</option>
          <option value="tarjeta">💳 Tarjeta</option>
          <option value="transferencia">🏦 Transferencia</option>
          <option value="credito">📃 Crédito</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label>Descuento Global (L)</label>
        <input type="number" name="descuento_global" id="descuentoGlobal"
               class="form-control" value="0" min="0" step="0.01">
      </div>

      <div class="form-group" style="margin-bottom:16px;">
        <label>Notas / Observaciones</label>
        <textarea name="notas" class="form-control" rows="2" placeholder="Opcional..."></textarea>
      </div>

      <!-- Totales -->
      <div class="total-box" style="margin-bottom:16px;">
        <div class="total-row"><span>Subtotal:</span> <span id="dispSubtotal">L 0.00</span></div>
        <div class="total-row"><span>Descuento:</span> <span id="dispDescuento">-L 0.00</span></div>
        <div class="total-row"><span>ISV (15%):</span> <span id="dispImpuesto">L 0.00</span></div>
        <div class="total-row total-final"><span>TOTAL:</span> <span id="dispTotal">L 0.00</span></div>
      </div>

      <button type="submit" name="guardar_factura" class="btn btn-success btn-block btn-lg">
        🧾 Emitir Factura
      </button>

    </div>
  </div><!-- /columna derecha -->

</div><!-- /grid -->
</form>

<!-- ======================================================== -->
<!--  JAVASCRIPT: Lógica del formulario                       -->
<!-- ======================================================== -->
<script>
// ---- Estado de la factura ----------------------------------
var items = [];
var productoSeleccionado = null;

// ---- Elemento DOM ------------------------------------------
var tbodyDetalle   = document.getElementById('tbodyDetalle');
var filaVacia      = document.getElementById('filaVacia');
var itemCount      = document.getElementById('itemCount');
var descuentoGlobal = document.getElementById('descuentoGlobal');

// ============================================================
//  1. LECTOR DE CÓDIGO DE BARRAS / QR  (ZXing)
// ============================================================
var scannerActive = false;
var codeReader;

document.getElementById('btnOpenScanner').addEventListener('click', function() {
  if (typeof ZXing === 'undefined') {
    alert('La librería ZXing no está disponible. Usa la búsqueda manual.');
    return;
  }
  document.getElementById('scannerContainer').style.display = 'block';
  document.getElementById('btnOpenScanner').style.display   = 'none';
  document.getElementById('btnCloseScanner').style.display  = 'inline-flex';

  codeReader = new ZXing.BrowserMultiFormatReader();
  codeReader.decodeFromVideoDevice(null, 'scannerVideo', function(result, err) {
    if (result) {
      buscarPorCodigo(result.getText());
    }
  });
  scannerActive = true;
});

document.getElementById('btnCloseScanner').addEventListener('click', cerrarScanner);

function cerrarScanner() {
  if (codeReader && scannerActive) {
    codeReader.reset();
    scannerActive = false;
  }
  document.getElementById('scannerContainer').style.display = 'none';
  document.getElementById('btnOpenScanner').style.display   = 'inline-flex';
  document.getElementById('btnCloseScanner').style.display  = 'none';
}

// ============================================================
//  2. BÚSQUEDA POR CÓDIGO (llamada AJAX a api_producto.php)
// ============================================================
function buscarPorCodigo(codigo) {
  fetch('api_producto.php?codigo=' + encodeURIComponent(codigo))
    .then(function(r){ return r.json(); })
    .then(function(data) {
      if (data.ok && data.producto) {
        productoSeleccionado = data.producto;
        document.getElementById('buscarProducto').value = data.producto.nombre;
        agregarProducto(data.producto, parseInt(document.getElementById('cantidadInput').value, 10) || 1);
        cerrarScanner();
      } else {
        alert('Producto no encontrado: ' + codigo);
      }
    })
    .catch(function(e){ alert('Error de conexión: ' + e); });
}

// ============================================================
//  3. AUTOCOMPLETADO POR NOMBRE / CÓDIGO MANUAL
// ============================================================
var buscarInput = document.getElementById('buscarProducto');
var acList      = document.getElementById('autocompleteList');
var timerBuscar;

buscarInput.addEventListener('input', function() {
  clearTimeout(timerBuscar);
  var q = this.value.trim();
  if (q.length < 2) { acList.innerHTML = ''; return; }
  timerBuscar = setTimeout(function() {
    fetch('api_producto.php?q=' + encodeURIComponent(q))
      .then(function(r){ return r.json(); })
      .then(function(data) {
        acList.innerHTML = '';
        if (!data.ok || !data.productos || data.productos.length === 0) return;
        var div = document.createElement('div');
        div.style.cssText = 'position:absolute;z-index:999;background:#fff;border:1.5px solid #dde3f0;border-radius:8px;width:100%;box-shadow:0 4px 16px rgba(0,0,0,.1);max-height:240px;overflow-y:auto;';
        data.productos.forEach(function(p) {
          var item = document.createElement('div');
          item.style.cssText = 'padding:10px 14px;cursor:pointer;border-bottom:1px solid #f0f4ff;font-size:.87rem;';
          item.innerHTML = '<strong>' + escHtml(p.nombre) + '</strong> &nbsp;<span style="color:#6b7280;font-size:.78rem;">' + escHtml(p.codigo) + '</span>' +
            '<br><span style="color:#4f8ef7;font-weight:700;">L ' + parseFloat(p.precio).toFixed(2) + '</span> &nbsp;|&nbsp; Stock: ' + p.stock;
          item.addEventListener('mouseenter', function(){ this.style.background='#f5f8ff'; });
          item.addEventListener('mouseleave', function(){ this.style.background=''; });
          item.addEventListener('click', function() {
            productoSeleccionado = p;
            buscarInput.value    = p.nombre;
            acList.innerHTML     = '';
            var cantInput = document.getElementById('cantidadInput');
            cantInput.max = parseInt(p.stock, 10) || 0;
            if (parseInt(cantInput.value, 10) > cantInput.max) cantInput.value = cantInput.max || 1;
          });
          div.appendChild(item);
        });
        acList.appendChild(div);
      });
  }, 280);
});

// Buscar por Enter (código exacto si no hay autocomplete)
buscarInput.addEventListener('keydown', function(e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    if (productoSeleccionado) {
      agregarProducto(productoSeleccionado, parseInt(document.getElementById('cantidadInput').value, 10) || 1);
    } else {
      buscarPorCodigo(this.value.trim());
    }
  }
});

// ============================================================
//  4. BOTÓN AGREGAR
// ============================================================
document.getElementById('btnAgregar').addEventListener('click', function() {
  if (!productoSeleccionado) {
    var q = buscarInput.value.trim();
    if (q) { buscarPorCodigo(q); }
    else   { alert('Selecciona o escribe un producto primero.'); }
    return;
  }
  agregarProducto(productoSeleccionado, parseInt(document.getElementById('cantidadInput').value, 10) || 1);
});

// ============================================================
//  5. AGREGAR PRODUCTO A LA TABLA
// ============================================================
function agregarProducto(p, cantidad) {
  var stockDisponible = parseInt(p.stock, 10);
  if (isNaN(stockDisponible)) stockDisponible = 0;

  // Si ya existe, aumentar cantidad (sin pasar el stock)
  for (var i = 0; i < items.length; i++) {
    if (items[i].id === p.id) {
      var nuevaCantidad = items[i].cantidad + cantidad;
      if (nuevaCantidad > stockDisponible) {
        alert('Stock insuficiente para "' + p.nombre + '". Disponible: ' + stockDisponible + ', ya tienes ' + items[i].cantidad + ' en la factura.');
        nuevaCantidad = stockDisponible;
      }
      items[i].cantidad = nuevaCantidad;
      items[i].stock    = stockDisponible;
      renderTabla();
      return;
    }
  }

  if (stockDisponible <= 0) {
    alert('"' + p.nombre + '" no tiene stock disponible.');
    return;
  }
  if (cantidad > stockDisponible) {
    alert('Stock insuficiente para "' + p.nombre + '". Disponible: ' + stockDisponible + '.');
    cantidad = stockDisponible;
  }

  items.push({
    id:       parseInt(p.id),
    codigo:   p.codigo,
    nombre:   p.nombre,
    precio:   parseFloat(p.precio),
    cantidad: parseInt(cantidad, 10) || 1,
    impuesto: parseFloat(p.impuesto),
    stock:    stockDisponible
  });
  renderTabla();
  buscarInput.value       = '';
  productoSeleccionado    = null;
  document.getElementById('cantidadInput').value = 1;
  acList.innerHTML        = '';
}

// ============================================================
//  6. RENDERIZAR TABLA Y TOTALES
// ============================================================
function renderTabla() {
  // Limpiar tbody excepto fila vacía
  while (tbodyDetalle.firstChild) { tbodyDetalle.removeChild(tbodyDetalle.firstChild); }

  if (items.length === 0) {
    tbodyDetalle.appendChild(filaVacia);
    itemCount.textContent = '0 productos';
    calcTotales();
    return;
  }

  items.forEach(function(item, idx) {
    var sub = item.cantidad * item.precio;
    var tr  = document.createElement('tr');
    tr.innerHTML =
      '<td>' +
        escHtml(item.nombre) +
        '<input type="hidden" name="prod_id[]" value="' + item.id + '">' +
        '<input type="hidden" name="impuesto[]" value="' + item.impuesto + '">' +
      '</td>' +
      '<td style="font-size:.78rem;color:#6b7280;">' + escHtml(item.codigo) + '</td>' +
      '<td class="text-right">' +
        '<input type="number" name="precio[]" value="' + item.precio.toFixed(2) + '" min="0" step="0.01" ' +
        'class="form-control" style="width:90px;text-align:right;padding:4px 8px;" data-idx="' + idx + '" onchange="updatePrecio(this)">' +
      '</td>' +
      '<td class="text-right">' +
        '<input type="number" name="cantidad[]" value="' + item.cantidad + '" min="1" max="' + item.stock + '" step="1" ' +
        'class="form-control" style="width:70px;text-align:right;padding:4px 8px;" data-idx="' + idx + '" onchange="updateCantidad(this)">' +
      '</td>' +
      '<td class="text-right">' + item.impuesto.toFixed(0) + '%</td>' +
      '<td class="text-right"><strong>L ' + sub.toFixed(2) + '</strong></td>' +
      '<td><button type="button" class="btn btn-danger btn-sm" onclick="eliminarItem(' + idx + ')">✕</button></td>';
    tbodyDetalle.appendChild(tr);
  });

  itemCount.textContent = items.length + (items.length === 1 ? ' producto' : ' productos');
  calcTotales();
}

function updatePrecio(input) {
  var idx = parseInt(input.getAttribute('data-idx'));
  items[idx].precio = parseFloat(input.value) || 0;
  renderTabla();
}

function updateCantidad(input) {
  var idx = parseInt(input.getAttribute('data-idx'));
  var val = parseInt(input.value, 10) || 1;
  var stockDisponible = parseInt(items[idx].stock, 10);
  if (!isNaN(stockDisponible) && val > stockDisponible) {
    alert('Stock insuficiente para "' + items[idx].nombre + '". Disponible: ' + stockDisponible + '.');
    val = stockDisponible;
  }
  if (val < 1) val = 1;
  items[idx].cantidad = val;
  renderTabla();
}

function eliminarItem(idx) {
  items.splice(idx, 1);
  renderTabla();
}

function calcTotales() {
  var sub = 0, imp = 0;
  items.forEach(function(item) {
    var s = item.cantidad * item.precio;
    sub += s;
    imp += s * (item.impuesto / 100);
  });
  var desc  = parseFloat(descuentoGlobal.value) || 0;
  var total = sub - desc + imp;

  document.getElementById('dispSubtotal').textContent  = 'L ' + sub.toFixed(2);
  document.getElementById('dispDescuento').textContent = '-L ' + desc.toFixed(2);
  document.getElementById('dispImpuesto').textContent  = 'L ' + imp.toFixed(2);
  document.getElementById('dispTotal').textContent     = 'L ' + total.toFixed(2);
}

descuentoGlobal.addEventListener('input', calcTotales);

// ============================================================
//  UTIL
// ============================================================
function escHtml(str) {
  return String(str)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;')
    .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
</script>

<?php require 'includes/footer.php'; ?>
