<?php
// ============================================================
//  cai.php — Configuracion fiscal: CAI (Codigo de Autorizacion
//  de Impresion) y rangos autorizados de numeracion — SAR Honduras
//  Acceso exclusivo de ADMINISTRADOR.
// ============================================================
require_once 'includes/auth.php';
requireRol(array('admin'));
require_once 'db.php';

$base = ''; $paginaActual = 'cai'; $titulo = 'Configuracion Fiscal (CAI)';
$msgOk = ''; $msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

    if ($accion === 'crear') {
        $cai        = esc($conn, $_POST['cai']);
        $estab      = esc($conn, $_POST['establecimiento']);
        $punto      = esc($conn, $_POST['punto_emision']);
        $tipo       = esc($conn, $_POST['tipo_documento']);
        $rIni       = (int)$_POST['rango_inicio'];
        $rFin       = (int)$_POST['rango_fin'];
        $fInicio    = esc($conn, $_POST['fecha_inicio']);
        $fLimite    = esc($conn, $_POST['fecha_limite']);

        if ($cai === '' || $rFin <= $rIni || $fLimite === '' || $fInicio === '') {
            $msgErr = 'Verifica el CAI, el rango (fin > inicio), la fecha inicial y la fecha limite.';
        } else {
            // Desactivar los CAI anteriores activos: solo uno debe estar vigente para emitir a la vez.
            $conn->query("UPDATE cai SET activo=0 WHERE activo=1");
            $stmt = $conn->prepare("INSERT INTO cai (cai,establecimiento,punto_emision,tipo_documento,rango_inicio,rango_fin,fecha_inicio,correlativo_actual,fecha_limite,activo) VALUES (?,?,?,?,?,?,?,0,?,1)");
            $stmt->bind_param('ssssiiss', $cai, $estab, $punto, $tipo, $rIni, $rFin, $fInicio, $fLimite);
            if ($stmt->execute()) {
                registrarAuditoria($conn, 'CAI_CREADO', $cai, "Rango $rIni-$rFin, desde $fInicio hasta $fLimite");
                $msgOk = 'Rango CAI registrado y activado correctamente.';
            } else {
                $msgErr = 'Error al guardar: ' . $conn->error;
            }
            $stmt->close();
        }
    } elseif ($accion === 'desactivar') {
        $id = (int)$_POST['id'];
        $conn->query("UPDATE cai SET activo=0 WHERE id=$id");
        registrarAuditoria($conn, 'CAI_DESACTIVADO', "id=$id", '');
        $msgOk = 'Rango CAI desactivado.';

    } elseif ($accion === 'editar') {
        $id      = (int)$_POST['id'];
        $cai     = esc($conn, $_POST['cai']);
        $estab   = esc($conn, $_POST['establecimiento']);
        $punto   = esc($conn, $_POST['punto_emision']);
        $tipo    = esc($conn, $_POST['tipo_documento']);
        $rIni    = (int)$_POST['rango_inicio'];
        $rFin    = (int)$_POST['rango_fin'];
        $fInicio = esc($conn, $_POST['fecha_inicio']);
        $fLimite = esc($conn, $_POST['fecha_limite']);

        if ($cai === '' || $rFin <= $rIni || $fLimite === '' || $fInicio === '') {
            $msgErr = 'Verifica el CAI, el rango (fin > inicio), la fecha inicial y la fecha limite.';
        } else {
            $stmt = $conn->prepare("UPDATE cai SET cai=?, establecimiento=?, punto_emision=?, tipo_documento=?, rango_inicio=?, rango_fin=?, fecha_inicio=?, fecha_limite=? WHERE id=?");
            $stmt->bind_param('ssssiissi', $cai, $estab, $punto, $tipo, $rIni, $rFin, $fInicio, $fLimite, $id);
            if ($stmt->execute()) {
                registrarAuditoria($conn, 'CAI_EDITADO', $cai, "id=$id, Rango $rIni-$rFin, desde $fInicio hasta $fLimite");
                $msgOk = 'Rango CAI actualizado correctamente.';
            } else {
                $msgErr = 'Error al guardar: ' . $conn->error;
            }
            $stmt->close();
        }
    }
}

$rCais = $conn->query("SELECT * FROM cai ORDER BY id DESC");
$caiActivo = getCaiActivo($conn);
$empresa = getEmpresa($conn);

$editCai = null;
if (isset($_GET['editar'])) {
    $r = $conn->query("SELECT * FROM cai WHERE id=" . (int)$_GET['editar'] . " LIMIT 1");
    if ($r) { $editCai = $r->fetch_assoc(); }
}

require 'includes/header.php';
?>

<div class="page-header">
  <div><h2>Configuracion Fiscal — CAI</h2><p>Codigo de Autorizacion de Impresion y rangos autorizados por la SAR</p></div>
</div>

<?php if ($msgOk): ?><div class="alert alert-success">✅ <?php echo htmlspecialchars($msgOk); ?></div><?php endif; ?>
<?php if ($msgErr): ?><div class="alert alert-danger">⚠️ <?php echo htmlspecialchars($msgErr); ?></div><?php endif; ?>

<div class="card" style="margin-bottom:18px;background:rgba(220,172,76,.1);border:1px solid rgba(220,172,76,.35);">
  <div class="card-body" style="font-size:.85rem;color:#edc373;line-height:1.7;">
    <strong>Requisito legal (SAR — Honduras):</strong> toda factura debe llevar el CAI, el rango de numeracion
    autorizado y la fecha limite de emision. La numeracion es correlativa y no puede tener saltos.
    <br><br>
    <strong>⚠️ Reinicio automatico configurado:</strong> al llegar a la fecha limite o agotar la cantidad
    de facturas del rango, este sistema reinicia el correlativo desde el numero inicial en vez de bloquear
    la facturacion. Esto es una decision de negocio — la norma SAR indica que, en la practica, debes
    solicitar un CAI nuevo cuando un rango se agota o vence. Verifica con tu contador si el reinicio
    automatico aplica a tu caso antes de emitir facturas bajo un rango reiniciado.
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 380px;gap:20px;align-items:start;">

  <div class="card">
    <div class="card-header"><span class="card-title">Rangos CAI Registrados</span></div>
    <div class="table-wrap"><table>
      <thead><tr><th>CAI</th><th>Rango</th><th class="text-right">Emitidas</th><th>Vigencia</th><th>Estado</th><th></th></tr></thead>
      <tbody>
      <?php if ($rCais && $rCais->num_rows > 0): while ($c = $rCais->fetch_assoc()):
          $vencido = strtotime($c['fecha_limite']) < strtotime(date('Y-m-d'));
          $agotado = $c['correlativo_actual'] >= $c['rango_fin'];
      ?>
      <tr>
        <td style="font-family:monospace;font-size:.78rem;"><?php echo htmlspecialchars($c['cai']); ?><br>
          <span style="color:var(--color-muted);"><?php echo htmlspecialchars($c['establecimiento'].'-'.$c['punto_emision'].'-'.$c['tipo_documento']); ?></span></td>
        <td><?php echo number_format($c['rango_inicio']); ?> — <?php echo number_format($c['rango_fin']); ?></td>
        <td class="text-right"><?php echo number_format($c['correlativo_actual']); ?> / <?php echo number_format($c['rango_fin']-$c['rango_inicio']+1); ?></td>
        <td style="font-size:.78rem;">
          <?php echo !empty($c['fecha_inicio']) ? date('d/m/Y', strtotime($c['fecha_inicio'])) : '—'; ?>
          &rarr; <?php echo date('d/m/Y', strtotime($c['fecha_limite'])); ?><?php if($vencido): ?> <span class="badge badge-danger">vencido</span><?php endif; ?>
        </td>
        <td>
          <?php if (!$c['activo']): ?><span class="badge badge-gray">inactivo</span>
          <?php elseif ($vencido || $agotado): ?><span class="badge badge-danger">no disponible</span>
          <?php else: ?><span class="badge badge-success">vigente</span><?php endif; ?>
        </td>
        <td style="white-space:nowrap;">
          <a href="?editar=<?php echo $c['id']; ?>" class="btn btn-warning btn-sm">✏️</a>
          <?php if ($c['activo']): ?>
          <form method="POST" style="margin:0;display:inline;" onsubmit="return confirm('¿Desactivar este rango CAI?');">
            <input type="hidden" name="accion" value="desactivar">
            <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
            <button type="submit" class="btn btn-danger btn-sm">Desactivar</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endwhile; else: ?><tr><td colspan="6" class="text-center text-muted" style="padding:20px;">Sin rangos registrados.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title"><?php echo $editCai ? '✏️ Editar Rango CAI' : '➕ Registrar Nuevo CAI'; ?></span>
      <?php if ($editCai): ?><a href="cai.php" class="btn btn-outline btn-sm">+ Nuevo</a><?php endif; ?>
    </div>
    <form method="POST">
      <input type="hidden" name="accion" value="<?php echo $editCai ? 'editar' : 'crear'; ?>">
      <?php if ($editCai): ?><input type="hidden" name="id" value="<?php echo $editCai['id']; ?>"><?php endif; ?>
      <div class="form-group" style="margin-bottom:12px;">
        <label>CAI (proporcionado por la SAR) *</label>
        <input type="text" name="cai" id="inputCai" class="form-control" required maxlength="37" placeholder="XXXXXX-XXXXXX-XXXXXX-XXXXXX-XXXXXX-XX" value="<?php echo $editCai ? htmlspecialchars($editCai['cai']) : ''; ?>">
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:4px;">
        <div class="form-group">
          <label>Establecimiento</label>
          <input type="text" name="establecimiento" id="inputEstab" class="form-control" value="<?php echo $editCai ? htmlspecialchars($editCai['establecimiento']) : '001'; ?>" inputmode="numeric" maxlength="3" required>
          <div style="font-size:.68rem;color:var(--color-muted);margin-top:3px;">Código de la sucursal (3 dígitos). Ej: <strong>210</strong></div>
        </div>
        <div class="form-group">
          <label>Punto de Emisión</label>
          <input type="text" name="punto_emision" id="inputPunto" class="form-control" value="<?php echo $editCai ? htmlspecialchars($editCai['punto_emision']) : '001'; ?>" inputmode="numeric" maxlength="3" required>
          <div style="font-size:.68rem;color:var(--color-muted);margin-top:3px;">Caja o punto de venta (3 dígitos). Ej: <strong>001</strong></div>
        </div>
        <div class="form-group">
          <label>Tipo de Documento</label>
          <input type="text" name="tipo_documento" id="inputTipo" class="form-control" value="<?php echo $editCai ? htmlspecialchars($editCai['tipo_documento']) : '01'; ?>" inputmode="numeric" maxlength="2" required>
          <div style="font-size:.68rem;color:var(--color-muted);margin-top:3px;">01 = Factura (2 dígitos)</div>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:4px;">
        <div class="form-group">
          <label>Rango Inicio *</label>
          <input type="text" name="rango_inicio" id="inputRangoInicio" class="form-control" inputmode="numeric" maxlength="8" placeholder="00000001" required value="<?php echo $editCai ? htmlspecialchars($editCai['rango_inicio']) : ''; ?>">
          <div style="font-size:.68rem;color:var(--color-muted);margin-top:3px;">Correlativo inicial autorizado (8 dígitos)</div>
        </div>
        <div class="form-group">
          <label>Rango Fin *</label>
          <input type="text" name="rango_fin" id="inputRangoFin" class="form-control" inputmode="numeric" maxlength="8" placeholder="00000000" required value="<?php echo $editCai ? htmlspecialchars($editCai['rango_fin']) : ''; ?>">
          <div style="font-size:.68rem;color:var(--color-muted);margin-top:3px;">Correlativo final autorizado (8 dígitos)</div>
        </div>
      </div>

      <!-- Vista previa en vivo: como se vera el numero de factura con estos datos -->
      <div id="previaNumero" style="background:rgba(64,120,220,.1);border:1px solid rgba(64,120,220,.35);border-radius:6px;padding:8px 12px;margin-bottom:16px;font-size:.78rem;color:#8fb4f5;text-align:center;">
        Número de factura resultante: <strong id="previaNumeroTexto" style="font-family:monospace;">001-001-01-00000001</strong>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
        <div class="form-group">
          <label>Fecha de Inicio *</label>
          <input type="date" name="fecha_inicio" class="form-control" value="<?php echo $editCai ? htmlspecialchars($editCai['fecha_inicio']) : date('Y-m-d'); ?>" required>
        </div>
        <div class="form-group">
          <label>Fecha Limite de Emision *</label>
          <input type="date" name="fecha_limite" class="form-control" value="<?php echo $editCai ? htmlspecialchars($editCai['fecha_limite']) : ''; ?>" required>
        </div>
      </div>
      <button type="submit" class="btn btn-success btn-block"><?php echo $editCai ? '💾 Guardar Cambios' : 'Registrar y Activar CAI'; ?></button>
      <?php if ($editCai): ?>
      <p style="font-size:.75rem;color:var(--color-muted);margin-top:10px;">Editar este rango no cambia el correlativo actual ni cuál CAI está activo, solo corrige los datos guardados.</p>
      <?php else: ?>
      <p style="font-size:.75rem;color:var(--color-muted);margin-top:10px;">Al registrar un nuevo CAI se desactiva automaticamente cualquier rango activo anterior. El rango inicio es el numero desde el que se reinicia la numeracion al agotarse o vencer.</p>
      <?php endif; ?>
    </form>

  </div>

</div>

<script>
// ============================================================
//  Auto-formato de campos fiscales del CAI (formato SAR Honduras)
// ============================================================

// CAI: solo letras/numeros, mayusculas, guiones automaticos cada 6
// caracteres (grupos 6-6-6-6-6-2, igual al formato que emite la SAR)
document.getElementById('inputCai').addEventListener('input', function() {
  var pos = this.selectionStart;
  var antes = this.value.length;
  var limpio = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 32);
  var formateado = limpio.replace(/(.{6})(?=.)/g, '$1-');
  this.value = formateado;
  // Ajustar la posicion del cursor considerando los guiones agregados
  var diff = formateado.length - antes;
  this.setSelectionRange(pos + diff, pos + diff);
});

// Establecimiento / Punto de Emision / Tipo de Documento: solo digitos
function soloDigitos(input, maxLen) {
  input.addEventListener('input', function() {
    this.value = this.value.replace(/\D/g, '').slice(0, maxLen);
  });
  input.addEventListener('blur', function() {
    if (this.value !== '') { this.value = this.value.padStart(maxLen, '0'); }
  });
}
soloDigitos(document.getElementById('inputEstab'), 3);
soloDigitos(document.getElementById('inputPunto'), 3);
soloDigitos(document.getElementById('inputTipo'), 2);

// Rango Inicio / Fin: solo digitos, autocompletados a 8 digitos con
// ceros a la izquierda al salir del campo (igual al correlativo de
// la factura, ej. 00600001 — 00700000)
soloDigitos(document.getElementById('inputRangoInicio'), 8);
soloDigitos(document.getElementById('inputRangoFin'), 8);

// Vista previa en vivo del numero de factura resultante
// (Establecimiento-PuntoEmision-TipoDocumento-Correlativo, ej: 210-001-01-00600001)
function actualizarPreviaNumero() {
  var estab = document.getElementById('inputEstab').value.padStart(3, '0') || '000';
  var punto = document.getElementById('inputPunto').value.padStart(3, '0') || '000';
  var tipo  = document.getElementById('inputTipo').value.padStart(2, '0') || '00';
  var rango = document.getElementById('inputRangoInicio').value.padStart(8, '0') || '00000000';
  document.getElementById('previaNumeroTexto').textContent = estab + '-' + punto + '-' + tipo + '-' + rango;
}
['inputEstab','inputPunto','inputTipo','inputRangoInicio'].forEach(function(id) {
  document.getElementById(id).addEventListener('input', actualizarPreviaNumero);
});
actualizarPreviaNumero();
</script>

<?php require 'includes/footer.php'; ?>
