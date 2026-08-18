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

    $clienteIdRaw = isset($_POST['cliente_id']) ? $_POST['cliente_id'] : '';
    $metodo_pago  = esc($conn, $_POST['metodo_pago']);
    $notas        = esc($conn, $_POST['notas']);
    $descuento_g  = floatval($_POST['descuento_global']);
    $codigos      = isset($_POST['prod_id'])    ? $_POST['prod_id']    : array();
    $cantidades   = isset($_POST['cantidad'])   ? $_POST['cantidad']   : array();
    $precios      = isset($_POST['precio'])     ? $_POST['precio']     : array();
    $impuestos    = isset($_POST['impuesto'])   ? $_POST['impuesto']   : array();
    $descuentos   = isset($_POST['descuento'])  ? $_POST['descuento']  : array();
    $unidadesMed  = isset($_POST['unidad_medida']) ? $_POST['unidad_medida'] : array();
    $multiplicadores = isset($_POST['multiplicador']) ? $_POST['multiplicador'] : array();
    $efectivoPost = isset($_POST['efectivo_recibido']) && $_POST['efectivo_recibido'] !== ''
                    ? floatval($_POST['efectivo_recibido']) : null;

    if (empty($codigos)) {
        $msgErr = 'Debes agregar al menos un producto.';
    } else {
        // Resolver cliente: seleccion normal (id existente) o RTN manual
        // (crea un cliente nuevo, o reutiliza uno existente si el RTN ya esta registrado)
        $cliente_id = 0;
        if ($clienteIdRaw === '__manual__') {
            $rtnManual    = trim(isset($_POST['rtn_manual']) ? $_POST['rtn_manual'] : '');
            $nombreManual = trim(isset($_POST['nombre_manual']) ? $_POST['nombre_manual'] : '');
            if ($nombreManual === '') {
                $msgErr = 'Debes indicar el nombre de la empresa, institucion o persona para el cliente con RTN manual.';
            } else {
                $rtnManualEsc    = esc($conn, $rtnManual);
                $nombreManualEsc = esc($conn, $nombreManual);
                $clienteExistenteId = null;
                if ($rtnManual !== '') {
                    $rChk = $conn->query("SELECT id FROM clientes WHERE rtn='$rtnManualEsc' LIMIT 1");
                    if ($rChk && $rChk->num_rows > 0) {
                        $filaChk = $rChk->fetch_assoc();
                        $clienteExistenteId = (int)$filaChk['id'];
                    }
                }
                if ($clienteExistenteId) {
                    // Ya existe un cliente con ese RTN: se reutiliza en vez de duplicar
                    $cliente_id = $clienteExistenteId;
                } else {
                    $conn->query("INSERT INTO clientes (nombre, identidad, rtn) VALUES ('$nombreManualEsc', '', '$rtnManualEsc')");
                    $cliente_id = (int)$conn->insert_id;
                }
            }
        } else {
            $cliente_id = (int)$clienteIdRaw;
        }

        // Numero correlativo dentro del rango CAI activo (sin saltos, nunca retrocede)
        $caiId       = (int)$caiActivo['id'];
        $correlativo = (int)$caiActivo['correlativo_actual'] + 1;
        $numero      = formatoNumeroFactura($caiActivo, $correlativo);
        $usuarioId   = (int)$usuarioActual['id'];

        // Desglose por tasa de ISV (15% / 18%), igual al formato exigido por la SAR.
        // El descuento por linea reduce la base imponible antes de calcular el ISV.
        $subtotal = 0; $impTotal = 0; $descLineasTotal = 0;
        $gravado15 = 0; $gravado18 = 0; $impuesto15 = 0; $impuesto18 = 0;
        foreach ($codigos as $i => $pid) {
            $q = floatval($cantidades[$i]);
            $p = floatval($precios[$i]);
            $t = floatval($impuestos[$i]);
            $sub = $q * $p;
            $d = isset($descuentos[$i]) ? floatval($descuentos[$i]) : 0;
            if ($d < 0) { $d = 0; }
            if ($d > $sub) { $d = $sub; }
            $baseImponible = $sub - $d;
            $subtotal += $sub;
            $descLineasTotal += $d;
            $impLinea = $baseImponible * ($t / 100);
            $impTotal += $impLinea;
            if (abs($t - 15) < 0.001) {
                $gravado15 += $baseImponible; $impuesto15 += $impLinea;
            } elseif (abs($t - 18) < 0.001) {
                $gravado18 += $baseImponible; $impuesto18 += $impLinea;
            }
        }
        $descuentoTotal = $descuento_g + $descLineasTotal;
        $total = $subtotal - $descuentoTotal + $impTotal;
        $fecha = date('Y-m-d');

        // Efectivo recibido y cambio: solo aplica si el metodo de pago es efectivo
        $efectivoRecibido = null; $cambio = null;
        if ($metodo_pago === 'efectivo' && $efectivoPost !== null) {
            if ($efectivoPost < $total) {
                $msgErr = 'El efectivo recibido (L ' . number_format($efectivoPost, 2) . ') es menor al total de la factura (L ' . number_format($total, 2) . ').';
            } else {
                $efectivoRecibido = $efectivoPost;
                $cambio = $efectivoPost - $total;
            }
        }

        if ($msgErr) {
            // Efectivo insuficiente: no se guarda la factura, se muestra el error arriba del formulario
        } else {

        $stmt = $conn->prepare(
            "INSERT INTO facturas (numero, cliente_id, usuario_id, cai_id, correlativo, fecha, subtotal, descuento, impuesto_total, total, gravado_15, gravado_18, impuesto_15, impuesto_18, efectivo_recibido, cambio, metodo_pago, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('siiiisddddddddddss', $numero, $cliente_id, $usuarioId, $caiId, $correlativo, $fecha,
                          $subtotal, $descuentoTotal, $impTotal, $total, $gravado15, $gravado18, $impuesto15, $impuesto18,
                          $efectivoRecibido, $cambio, $metodo_pago, $notas);

        if ($stmt->execute()) {
            $fid = $conn->insert_id;
            foreach ($codigos as $i => $pid) {
                $pid2 = (int)$pid;
                $q    = floatval($cantidades[$i]);
                $p    = floatval($precios[$i]);
                $t    = floatval($impuestos[$i]);
                $sub  = $q * $p;
                $d    = isset($descuentos[$i]) ? floatval($descuentos[$i]) : 0;
                if ($d < 0) { $d = 0; }
                if ($d > $sub) { $d = $sub; }
                $umRaw = isset($unidadesMed[$i]) ? $unidadesMed[$i] : '';
                $unidadMedidaId = ($umRaw !== '' && ctype_digit((string)$umRaw)) ? (int)$umRaw : null;
                // Multiplicador: cuántas unidades individuales representa cada
                // línea de esta presentación (ej. 24 si es "Caja de 24"). El
                // stock siempre se descuenta en unidades individuales aunque
                // la factura muestre la cantidad en cajas/paquetes.
                $multRaw = isset($multiplicadores[$i]) ? (int)$multiplicadores[$i] : 1;
                $mult = $multRaw > 0 ? $multRaw : 1;
                $qStockReal = $q * $mult;
                $dStmt = $conn->prepare(
                    "INSERT INTO factura_detalle (factura_id, producto_id, unidad_medida_id, cantidad, precio_unit, descuento, impuesto, subtotal)
                     VALUES (?,?,?,?,?,?,?,?)"
                );
                $dStmt->bind_param('iiiddddd', $fid, $pid2, $unidadMedidaId, $q, $p, $d, $t, $sub);
                $dStmt->execute();
                $dStmt->close();
                // Reducir stock (en unidades individuales)
                $conn->query("UPDATE productos SET stock = stock - $qStockReal WHERE id = $pid2 AND stock >= $qStockReal");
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
<div class="alert" style="background:rgba(64,120,220,.1);border:1px solid rgba(64,120,220,.35);color:#8fb4f5;font-size:.82rem;">
  📋 CAI vigente: <strong><?php echo htmlspecialchars($caiActivo['cai']); ?></strong> &nbsp;|&nbsp;
  Próximo N°: <strong><?php echo htmlspecialchars(formatoNumeroFactura($caiActivo,(int)$caiActivo['correlativo_actual']+1)); ?></strong> &nbsp;|&nbsp;
  Vence: <?php echo date('d/m/Y', strtotime($caiActivo['fecha_limite'])); ?>
</div>
<?php endif; ?>

<form method="POST" id="formFactura" <?php echo !$puedeFacturar ? 'style="opacity:.55;pointer-events:none;"' : ''; ?>>
<div class="factura-grid">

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
      <div class="form-grid" style="grid-template-columns:1fr auto 1fr auto;">
        <div class="form-group" style="grid-column:span 2;">
          <label>Código / Nombre del producto</label>
          <div style="display:flex;gap:8px;">
            <input type="text" id="buscarProducto" class="form-control"
                   placeholder="Escribe código o nombre..." autocomplete="off" style="flex:1;">
            <button type="button" class="btn btn-outline" id="btnBuscarProducto">🔍 Buscar</button>
          </div>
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
        <div class="form-group" style="grid-column:1/-1;max-width:220px;">
          <label>Unidad</label>
          <select id="unidadInput" class="form-control">
            <option value="">Unidad (por defecto)</option>
          </select>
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
            <th class="text-right">Cant.</th><th>Unidad</th>
            <th class="text-right">Descuento</th>
            <th class="text-right">ISV%</th><th class="text-right">ISV (L)</th>
            <th class="text-right">Subtotal</th><th class="text-right">Total</th><th></th>
          </tr></thead>
          <tbody id="tbodyDetalle">
            <tr id="filaVacia"><td colspan="11" class="text-center" style="color:var(--color-muted);padding:24px;">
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
          <option value="__manual__">➕ RTN manual (cliente nuevo)</option>
        </select>
      </div>

      <div class="form-group" id="panelClienteManual" style="display:none;margin-bottom:12px;background:rgba(64,120,220,.07);border:1px solid rgba(64,120,220,.25);border-radius:8px;padding:12px;">
        <label>RTN <span style="font-weight:400;color:var(--color-muted);">(opcional)</span></label>
        <input type="text" name="rtn_manual" id="rtnManual" class="form-control mask-rtn" placeholder="0801-1999-123456">
        <label style="margin-top:10px;">Nombre de empresa / institución / persona <span class="required-mark">*</span></label>
        <input type="text" name="nombre_manual" id="nombreManual" class="form-control" placeholder="Ej: Instituto Manuel Bonilla">
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label>Método de Pago</label>
        <select name="metodo_pago" id="metodoPago" class="form-control">
          <option value="efectivo">💵 Efectivo</option>
          <option value="tarjeta">💳 Tarjeta</option>
          <option value="transferencia">🏦 Transferencia</option>
          <option value="credito">📃 Crédito</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;" id="grupoEfectivo">
        <label>Efectivo Recibido (L)</label>
        <input type="number" name="efectivo_recibido" id="efectivoRecibido"
               class="form-control" min="0" step="0.01" placeholder="0.00">
        <div style="font-size:.8rem;color:var(--color-muted);margin-top:4px;">
          Cambio: <strong id="dispCambio">L 0.00</strong>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label>Descuento Adicional (L)</label>
        <input type="number" name="descuento_global" id="descuentoGlobal"
               class="form-control" value="0" min="0" step="0.01">
        <div class="form-hint">Aparte del descuento que le pongas a cada producto en la tabla.</div>
      </div>

      <div class="form-group" style="margin-bottom:16px;">
        <label>Notas / Observaciones</label>
        <textarea name="notas" class="form-control" rows="2" placeholder="Opcional..."></textarea>
      </div>

    </div>

    <!-- Totales + Emitir: pegado siempre visible al fondo de la pantalla,
         para no tener que bajar/subir la pantalla en cada venta. -->
    <div class="factura-resumen-sticky">
      <div class="total-box" style="margin-bottom:12px;">
        <div class="total-row"><span>Subtotal:</span> <span id="dispSubtotal">L 0.00</span></div>
        <div class="total-row"><span>Descuento:</span> <span id="dispDescuento">-L 0.00</span></div>
        <div class="total-row" id="filaIsv15" style="display:none;"><span>ISV (15%):</span> <span id="dispImpuesto15">L 0.00</span></div>
        <div class="total-row" id="filaIsv18" style="display:none;"><span>ISV (18%):</span> <span id="dispImpuesto18">L 0.00</span></div>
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
var unidadInput     = document.getElementById('unidadInput');

// ============================================================
//  0. CATÁLOGO DE UNIDADES DE MEDIDA (unidad, caja, paquete...)
// ============================================================
var unidadesCache = [];
fetch('api_producto.php?unidades=1')
  .then(function(r){ return r.json(); })
  .then(function(data) {
    if (data.ok && data.unidades) {
      unidadesCache = data.unidades;
      unidadesCache.forEach(function(u) {
        var opt = document.createElement('option');
        opt.value = u.id;
        opt.textContent = u.nombre;
        unidadInput.appendChild(opt);
      });
    }
  })
  .catch(function(){ /* Si falla, se factura igual sin unidad seleccionada */ });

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
        agregarProducto(data.producto, parseInt(document.getElementById('cantidadInput').value, 10) || 1, unidadSeleccionada());
        cerrarScanner();
      } else {
        alert('Producto no encontrado: ' + codigo);
      }
    })
    .catch(function(e){ alert('Error de conexión: ' + e); });
}

// Busca por nombre o código parcial (no exige coincidencia exacta).
// SIEMPRE muestra la lista de coincidencias para que el cajero elija
// con un clic — nunca se agrega un producto automáticamente sin
// confirmación, aunque haya una sola coincidencia.
function buscarPorNombreOCodigo(term) {
  if (!term || term.trim().length < 1) return;
  mostrarResultadosBusqueda(term.trim());
}

// ============================================================
//  3. AUTOCOMPLETADO POR NOMBRE / CÓDIGO MANUAL
// ============================================================
var buscarInput = document.getElementById('buscarProducto');
var acList      = document.getElementById('autocompleteList');
var timerBuscar;

// El dropdown se recortaba dentro de la tarjeta (overflow oculto por los bordes
// redondeados). Se crea aparte, pegado al <body>, y se posiciona "flotando"
// justo debajo del campo de búsqueda para que nunca se corte ni le falte espacio.
var acFloat = document.createElement('div');
acFloat.style.cssText = 'position:fixed;z-index:9999;display:none;';
document.body.appendChild(acFloat);

function posicionarFloat() {
  var r = buscarInput.getBoundingClientRect();
  acFloat.style.top   = r.bottom + 'px';
  acFloat.style.left  = r.left + 'px';
  acFloat.style.width = r.width + 'px';
}
window.addEventListener('resize', posicionarFloat);
window.addEventListener('scroll', posicionarFloat, true);
document.addEventListener('click', function(e) {
  if (e.target !== buscarInput && !acFloat.contains(e.target)) { acFloat.style.display = 'none'; }
});

// Indice del item resaltado por teclado (flechas arriba/abajo) dentro del
// dropdown actualmente visible. -1 significa que no hay ninguno resaltado.
var acItems = [];
var acIndex = -1;

function acResaltar(nuevoIndex) {
  if (!acItems.length) return;
  if (acIndex >= 0 && acItems[acIndex]) { acItems[acIndex].classList.remove('ac-item-active'); }
  acIndex = Math.max(0, Math.min(nuevoIndex, acItems.length - 1));
  var el = acItems[acIndex];
  el.classList.add('ac-item-active');
  el.scrollIntoView({ block: 'nearest' });
}

function mostrarResultadosBusqueda(q) {
  if (!q) { acFloat.style.display = 'none'; acFloat.innerHTML = ''; acItems = []; acIndex = -1; return; }
  fetch('api_producto.php?q=' + encodeURIComponent(q))
    .then(function(r){ return r.json(); })
    .then(function(data) {
      acFloat.innerHTML = '';
      acItems = [];
      acIndex = -1;
      posicionarFloat();
      acFloat.style.display = 'block';

      if (!data.ok || !data.productos || data.productos.length === 0) {
        var vacio = document.createElement('div');
        vacio.className = 'ac-dropdown-empty';
        vacio.textContent = 'Sin resultados para "' + q + '"';
        acFloat.appendChild(vacio);
        return;
      }
      // El panel es relativo a la cantidad de resultados reales (crece o
      // se achica segun lo que se va escribiendo), con un tope de unos 10
      // productos visibles sin scroll y ajustado al espacio disponible
      // debajo del campo de busqueda para que nunca se corte.
      var espacioDisponible = window.innerHeight - buscarInput.getBoundingClientRect().bottom - 16;
      var altoItem     = 64;
      var altoDeseado   = Math.min(data.productos.length, 10) * altoItem;
      var altoMax   = Math.min(altoDeseado, Math.round(window.innerHeight * 0.85), Math.max(espacioDisponible, 260));
      var div = document.createElement('div');
      div.className = 'ac-dropdown';
      div.style.maxHeight = altoMax + 'px';
      data.productos.forEach(function(p) {
        var item = document.createElement('div');
        item.className = 'ac-item';
        var thumb = p.imagen_url
          ? '<img src="' + escHtml(p.imagen_url) + '" class="ac-item-thumb" alt="" onerror="this.outerHTML=\'<div class=&quot;ac-item-thumb-empty&quot;>📦</div>\';">'
          : '<div class="ac-item-thumb-empty">📦</div>';
        item.innerHTML = thumb +
          '<div class="ac-item-info"><strong>' + escHtml(p.nombre) + '</strong> &nbsp;<span class="ac-codigo">' + escHtml(p.codigo) + '</span>' +
          '<br><span class="ac-precio">L ' + parseFloat(p.precio).toFixed(2) + '</span> &nbsp;|&nbsp; <span class="ac-stock">Stock: ' + p.stock + '</span></div>';
        item.addEventListener('click', function() {
          // Se agrega de inmediato a la factura, sin pasar por el boton "Agregar".
          var cantidad = parseInt(document.getElementById('cantidadInput').value, 10) || 1;
          agregarProducto(p, cantidad, determinarUnidad(p));
          acFloat.style.display = 'none';
        });
        item.addEventListener('mouseenter', function() {
          acResaltar(acItems.indexOf(item));
        });
        div.appendChild(item);
        acItems.push(item);
      });
      acFloat.appendChild(div);
    });
}

// Búsqueda automática mientras se escribe (con pequeño retraso)
buscarInput.addEventListener('input', function() {
  clearTimeout(timerBuscar);
  var q = this.value.trim();
  if (q.length < 2) { acFloat.style.display = 'none'; acFloat.innerHTML = ''; return; }
  timerBuscar = setTimeout(function() { mostrarResultadosBusqueda(q); }, 280);
});

// Búsqueda inmediata al presionar el botón "Buscar" (sin esperar el retraso)
document.getElementById('btnBuscarProducto').addEventListener('click', function() {
  clearTimeout(timerBuscar);
  var q = buscarInput.value.trim();
  if (q.length < 2) { alert('Escribe al menos 2 caracteres para buscar.'); return; }
  mostrarResultadosBusqueda(q);
});

// Flechas arriba/abajo para recorrer el listado de resultados sin usar el mouse,
// Enter para agregar el producto resaltado, Escape para cerrar el listado.
buscarInput.addEventListener('keydown', function(e) {
  var listaVisible = acFloat.style.display === 'block' && acItems.length > 0;

  if (e.key === 'ArrowDown') {
    if (listaVisible) { e.preventDefault(); acResaltar(acIndex + 1); }
    return;
  }
  if (e.key === 'ArrowUp') {
    if (listaVisible) { e.preventDefault(); acResaltar(acIndex - 1); }
    return;
  }
  if (e.key === 'Escape') {
    if (listaVisible) { acFloat.style.display = 'none'; }
    return;
  }
  if (e.key === 'Enter') {
    e.preventDefault();
    if (listaVisible && acIndex >= 0) {
      acItems[acIndex].dispatchEvent(new Event('click'));
    } else if (productoSeleccionado) {
      agregarProducto(productoSeleccionado, parseInt(document.getElementById('cantidadInput').value, 10) || 1, unidadSeleccionada());
    } else {
      buscarPorNombreOCodigo(this.value.trim());
    }
  }
});

// ============================================================
//  4. BOTÓN AGREGAR
// ============================================================
document.getElementById('btnAgregar').addEventListener('click', function() {
  if (!productoSeleccionado) {
    var q = buscarInput.value.trim();
    if (q) { buscarPorNombreOCodigo(q); }
    else   { alert('Selecciona o escribe un producto primero.'); }
    return;
  }
  agregarProducto(productoSeleccionado, parseInt(document.getElementById('cantidadInput').value, 10) || 1, unidadSeleccionada());
});

// Devuelve {id, nombre} de la unidad elegida en el selector, o null si no se eligió ninguna
function unidadSeleccionada() {
  if (!unidadInput.value) return null;
  var u = unidadesCache.find(function(x){ return String(x.id) === String(unidadInput.value); });
  return u || null;
}

// Unidad a usar al agregar un producto desde la lista de resultados: respeta
// lo que el usuario haya elegido manualmente en el selector "Unidad"; si no
// eligió nada, usa la unidad sugerida por el propio producto (si coincide
// con alguna del catálogo).
function determinarUnidad(p) {
  var manual = unidadSeleccionada();
  if (manual) return manual;
  if (p.unidad) {
    var match = unidadesCache.find(function(u){ return u.nombre.toLowerCase() === String(p.unidad).toLowerCase(); });
    if (match) return match;
  }
  return null;
}

// ============================================================
//  5. AGREGAR PRODUCTO A LA TABLA
// ============================================================
function agregarProducto(p, cantidad, unidad) {
  var stockDisponible = parseInt(p.stock, 10);
  if (isNaN(stockDisponible)) stockDisponible = 0;
  var unidadId     = unidad ? unidad.id : '';
  var unidadNombre = unidad ? unidad.nombre : (p.unidad || 'Unidad');

  // Si la unidad elegida coincide con la presentación alterna del producto
  // (ej. "Caja" con 24 unidades), la cantidad ingresada se interpreta como
  // número de cajas: el precio se multiplica automáticamente y el stock
  // (que siempre se maneja en unidades individuales) se descuenta por el
  // total real de unidades (cajas x contenido), no por el número de cajas.
  var multiplicador = 1;
  var precioLinea = parseFloat(p.precio);
  if (unidad && p.unidad_alt_id && String(unidad.id) === String(p.unidad_alt_id) && p.unidad_alt_cantidad) {
    multiplicador = parseInt(p.unidad_alt_cantidad, 10) || 1;
    precioLinea = parseFloat(p.precio) * multiplicador;
  }

  // Si ya existe la MISMA unidad para este producto, aumentar cantidad (sin pasar el stock).
  // Si es el mismo producto pero con otra unidad (ej. Unidad vs Caja), se agrega como línea aparte.
  for (var i = 0; i < items.length; i++) {
    if (items[i].id === p.id && String(items[i].unidad_id) === String(unidadId)) {
      var nuevaCantidad = items[i].cantidad + cantidad;
      if (nuevaCantidad * multiplicador > stockDisponible) {
        alert('Stock insuficiente para "' + p.nombre + '". Disponible: ' + stockDisponible + ', ya tienes ' + items[i].cantidad + ' en la factura.');
        nuevaCantidad = Math.floor(stockDisponible / multiplicador);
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
  if (cantidad * multiplicador > stockDisponible) {
    var maxCant = Math.floor(stockDisponible / multiplicador);
    alert('Stock insuficiente para "' + p.nombre + '". Disponible: ' + stockDisponible + (multiplicador > 1 ? (' (' + maxCant + ' ' + unidadNombre + ' aprox.)') : '') + '.');
    cantidad = maxCant;
  }
  if (cantidad < 1) { return; }

  items.push({
    id:            parseInt(p.id),
    codigo:        p.codigo,
    nombre:        p.nombre,
    precio:        precioLinea,
    cantidad:      parseInt(cantidad, 10) || 1,
    descuento:     0,
    impuesto:      parseFloat(p.impuesto),
    stock:         stockDisponible,
    unidad_id:     unidadId,
    unidad_nombre: unidadNombre,
    multiplicador: multiplicador
  });
  renderTabla();
  buscarInput.value       = '';
  productoSeleccionado    = null;
  document.getElementById('cantidadInput').value = 1;
  unidadInput.value       = '';
  acFloat.style.display   = 'none';
  acFloat.innerHTML       = '';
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
    var sub           = item.cantidad * item.precio;       // subtotal bruto (cant. x precio)
    var descLinea      = item.descuento || 0;
    var baseImponible  = Math.max(sub - descLinea, 0);       // base sobre la que se calcula el ISV
    var impLinea        = baseImponible * (item.impuesto / 100);
    var total           = baseImponible + impLinea;
    var tr  = document.createElement('tr');
    tr.innerHTML =
      '<td>' +
        escHtml(item.nombre) +
        '<input type="hidden" name="prod_id[]" value="' + item.id + '">' +
        '<input type="hidden" name="impuesto[]" value="' + item.impuesto + '">' +
        '<input type="hidden" name="unidad_medida[]" value="' + (item.unidad_id || '') + '">' +
        '<input type="hidden" name="multiplicador[]" value="' + (item.multiplicador || 1) + '">' +
      '</td>' +
      '<td style="font-size:.78rem;color:var(--color-muted);">' + escHtml(item.codigo) + '</td>' +
      '<td class="text-right">' +
        '<input type="number" name="precio[]" value="' + item.precio.toFixed(2) + '" min="0" step="0.01" ' +
        'class="form-control" style="width:90px;text-align:right;padding:4px 8px;" data-idx="' + idx + '" onchange="updatePrecio(this)">' +
      '</td>' +
      '<td class="text-right">' +
        '<input type="number" name="cantidad[]" value="' + item.cantidad + '" min="1" max="' + Math.floor(item.stock / (item.multiplicador || 1)) + '" step="1" ' +
        'class="form-control" style="width:70px;text-align:right;padding:4px 8px;" data-idx="' + idx + '" onchange="updateCantidad(this)">' +
      '</td>' +
      '<td style="font-size:.8rem;color:var(--color-muted);">' + escHtml(item.unidad_nombre || 'Unidad') + (item.multiplicador > 1 ? '<br><span style="font-size:.7rem;">(' + item.multiplicador + ' uds c/u)</span>' : '') + '</td>' +
      '<td class="text-right">' +
        '<input type="number" name="descuento[]" value="' + descLinea.toFixed(2) + '" min="0" step="0.01" ' +
        'class="form-control" style="width:80px;text-align:right;padding:4px 8px;" data-idx="' + idx + '" onchange="updateDescuento(this)">' +
      '</td>' +
      '<td class="text-right">' + item.impuesto.toFixed(0) + '%</td>' +
      '<td class="text-right">L ' + impLinea.toFixed(2) + '</td>' +
      '<td class="text-right">L ' + sub.toFixed(2) + '</td>' +
      '<td class="text-right"><strong>L ' + total.toFixed(2) + '</strong></td>' +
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
  var mult = items[idx].multiplicador || 1;
  var stockDisponible = parseInt(items[idx].stock, 10);
  if (!isNaN(stockDisponible) && (val * mult) > stockDisponible) {
    var maxCant = Math.floor(stockDisponible / mult);
    alert('Stock insuficiente para "' + items[idx].nombre + '". Disponible: ' + stockDisponible + (mult > 1 ? (' (' + maxCant + ' ' + items[idx].unidad_nombre + ' aprox.)') : '') + '.');
    val = maxCant;
  }
  if (val < 1) val = 1;
  items[idx].cantidad = val;
  renderTabla();
}

function updateDescuento(input) {
  var idx = parseInt(input.getAttribute('data-idx'));
  var val = parseFloat(input.value) || 0;
  if (val < 0) val = 0;
  var maxDescuento = items[idx].cantidad * items[idx].precio;
  if (val > maxDescuento) {
    alert('El descuento no puede ser mayor al subtotal de la línea (L ' + maxDescuento.toFixed(2) + ').');
    val = maxDescuento;
  }
  items[idx].descuento = val;
  renderTabla();
}

function eliminarItem(idx) {
  items.splice(idx, 1);
  renderTabla();
}

function calcTotales() {
  var sub = 0, descLineas = 0, imp15 = 0, imp18 = 0;
  items.forEach(function(item) {
    var s = item.cantidad * item.precio;
    var d = item.descuento || 0;
    var baseImponible = Math.max(s - d, 0);
    sub += s;
    descLineas += d;
    if (Math.abs(item.impuesto - 15) < 0.001) {
      imp15 += baseImponible * (item.impuesto / 100);
    } else if (Math.abs(item.impuesto - 18) < 0.001) {
      imp18 += baseImponible * (item.impuesto / 100);
    }
  });
  var descGlobal = parseFloat(descuentoGlobal.value) || 0;
  var desc  = descLineas + descGlobal;
  var imp   = imp15 + imp18;
  var total = sub - desc + imp;

  document.getElementById('dispSubtotal').textContent  = 'L ' + sub.toFixed(2);
  document.getElementById('dispDescuento').textContent = '-L ' + desc.toFixed(2);
  document.getElementById('dispTotal').textContent     = 'L ' + total.toFixed(2);

  var filaIsv15 = document.getElementById('filaIsv15');
  var filaIsv18 = document.getElementById('filaIsv18');
  if (imp15 > 0) { filaIsv15.style.display = 'flex'; document.getElementById('dispImpuesto15').textContent = 'L ' + imp15.toFixed(2); }
  else { filaIsv15.style.display = 'none'; }
  if (imp18 > 0) { filaIsv18.style.display = 'flex'; document.getElementById('dispImpuesto18').textContent = 'L ' + imp18.toFixed(2); }
  else { filaIsv18.style.display = 'none'; }

  actualizarCambio(total);
}

function actualizarCambio(total) {
  var recibido = parseFloat(document.getElementById('efectivoRecibido').value) || 0;
  var cambio = recibido - total;
  document.getElementById('dispCambio').textContent = 'L ' + (cambio > 0 ? cambio.toFixed(2) : '0.00');
}

descuentoGlobal.addEventListener('input', calcTotales);
document.getElementById('efectivoRecibido').addEventListener('input', function() {
  var totalTxt = document.getElementById('dispTotal').textContent.replace('L ', '');
  actualizarCambio(parseFloat(totalTxt) || 0);
});

// Mostrar el panel de RTN manual solo cuando se elige "RTN manual" en el select de cliente
var selectCliente        = document.getElementById('selectCliente');
var panelClienteManual   = document.getElementById('panelClienteManual');
var nombreManualInput    = document.getElementById('nombreManual');
function actualizarPanelClienteManual() {
  var esManual = selectCliente.value === '__manual__';
  panelClienteManual.style.display = esManual ? 'block' : 'none';
  nombreManualInput.required = esManual;
  if (esManual) { activarMascaras(panelClienteManual); }
}
selectCliente.addEventListener('change', actualizarPanelClienteManual);
actualizarPanelClienteManual();

// Mostrar el campo de efectivo/cambio solo cuando el metodo de pago es "efectivo"
var metodoPagoSelect = document.getElementById('metodoPago');
var grupoEfectivo     = document.getElementById('grupoEfectivo');
function actualizarVisibilidadEfectivo() {
  grupoEfectivo.style.display = (metodoPagoSelect.value === 'efectivo') ? 'block' : 'none';
  if (metodoPagoSelect.value !== 'efectivo') { document.getElementById('efectivoRecibido').value = ''; }
}
metodoPagoSelect.addEventListener('change', actualizarVisibilidadEfectivo);
actualizarVisibilidadEfectivo();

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
