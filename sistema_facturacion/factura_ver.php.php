<?php
require_once 'includes/auth.php';
require_once 'db.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: facturas_lista.php'); exit; }

$rF = $conn->query("SELECT f.*, c.nombre AS cliente_nombre, c.identidad AS cliente_identidad,
                           c.rtn AS cliente_rtn, c.telefono AS cliente_tel, c.correo AS cliente_correo,
                           u.nombre AS vendedor_nombre, k.cai AS cai_codigo, k.fecha_limite AS cai_fecha_limite,
                           k.rango_inicio AS cai_rango_inicio, k.rango_fin AS cai_rango_fin
                    FROM facturas f LEFT JOIN clientes c ON c.id=f.cliente_id
                    LEFT JOIN usuarios u ON u.id=f.usuario_id
                    LEFT JOIN cai k ON k.id=f.cai_id
                    WHERE f.id=$id LIMIT 1");
if (!$rF || $rF->num_rows===0) { die('Factura no encontrada.'); }
$f = $rF->fetch_assoc();

$rD = $conn->query("SELECT d.*, p.nombre AS prod_nombre, p.codigo AS prod_codigo
                    FROM factura_detalle d LEFT JOIN productos p ON p.id=d.producto_id
                    WHERE d.factura_id=$id");

$msgErrAnular = '';
// Anular una factura es una operacion fiscal sensible: solo el administrador puede hacerlo,
// y siempre debe quedar un motivo y quien la anulo (trazabilidad obligatoria, sin borrar el registro).
if (isset($_POST['anular'])) {
    requireRol(array('admin'));
    if ($f['estado'] === 'anulada') {
        $msgErrAnular = 'Esta factura ya se encuentra anulada.';
    } else {
    $motivo = trim(isset($_POST['motivo_anulacion']) ? $_POST['motivo_anulacion'] : '');
    if ($motivo === '') {
        $msgErrAnular = 'Debes indicar el motivo de anulación (requisito de auditoría fiscal).';
    } else {
        $motivoEsc = esc($conn, $motivo);
        $adminId   = (int)$usuarioActual['id'];
        $conn->query("UPDATE facturas SET estado='anulada', anulado_por=$adminId, anulado_motivo='$motivoEsc', anulado_at=NOW() WHERE id=$id");
        registrarAuditoria($conn, 'FACTURA_ANULADA', $f['numero'], $motivo);
        header('Location: factura_ver.php?id='.$id); exit;
    }
    }
}

$nuevo        = isset($_GET['nuevo']);
$base         = '';
$paginaActual = 'facturas';
$titulo       = 'Factura '.$f['numero'];
$empresa      = getEmpresa($conn);
require 'includes/header.php';
?>

<?php if ($nuevo): ?>
<div class="alert alert-success">Factura <strong><?php echo htmlspecialchars($f['numero']); ?></strong> emitida correctamente.</div>
<?php endif; ?>

<div class="no-print" style="display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap;">
  <a href="facturas_lista.php" class="btn btn-gray">Volver</a>
  <button onclick="window.print()" class="btn btn-primary">Imprimir / PDF</button>
  <a href="factura.php" class="btn btn-success">Nueva Factura</a>
  <?php if ($f['estado']!=='anulada' && esAdmin()): ?>
  <button type="button" class="btn btn-danger" onclick="document.getElementById('cajaAnular').style.display='flex';">Anular Factura</button>
  <?php endif; ?>
</div>

<?php if ($msgErrAnular): ?><div class="alert alert-danger">⚠️ <?php echo htmlspecialchars($msgErrAnular); ?></div><?php endif; ?>

<?php if ($f['estado']!=='anulada' && esAdmin()): ?>
<div id="cajaAnular" class="card no-print" style="display:none;margin-bottom:16px;border:1px solid #fecaca;">
  <div class="card-body">
    <form method="POST" onsubmit="return confirm('Esta acción quedará registrada en la bitácora de Operaciones y no se puede deshacer. ¿Continuar?');">
      <label style="font-weight:700;color:#b91c1c;">Motivo de la anulación (obligatorio) *</label>
      <textarea name="motivo_anulacion" class="form-control" rows="2" required placeholder="Ej: Error en cantidad, cliente canceló la compra, factura duplicada..." style="margin:8px 0;"></textarea>
      <button type="submit" name="anular" class="btn btn-danger">Confirmar Anulación</button>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($f['estado']==='anulada'): ?>
<div class="alert alert-danger no-print">
  Esta factura fue <strong>anulada</strong><?php echo $f['anulado_at'] ? ' el '.date('d/m/Y H:i', strtotime($f['anulado_at'])) : ''; ?>.
  Motivo: <?php echo htmlspecialchars($f['anulado_motivo'] ?: '—'); ?>
</div>
<?php endif; ?>

<div class="card factura-print">

  <!-- Encabezado de la factura -->
  <div class="card-body">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;align-items:start;">
      <div style="display:flex;align-items:center;gap:14px;">
        <img src="img/logo.png" alt="Logo" class="factura-logo">
        <div>
          <div style="font-size:1.05rem;font-weight:800;color:var(--color-sidebar);"><?php echo htmlspecialchars($empresa['nombre']); ?></div>
          <div style="font-size:.76rem;color:var(--color-muted);line-height:1.7;margin-top:3px;">
            RTN: <?php echo htmlspecialchars($empresa['rtn']); ?><br>
            <?php echo htmlspecialchars($empresa['direccion']); ?><br>
            Tel: <?php echo htmlspecialchars($empresa['telefono']); ?> &nbsp;|&nbsp; <?php echo htmlspecialchars($empresa['correo']); ?>
          </div>
        </div>
      </div>
      <div style="text-align:right;">
        <div style="font-size:1.6rem;font-weight:900;color:var(--color-accent);letter-spacing:-1px;"><?php echo htmlspecialchars($f['numero']); ?></div>
        <div style="margin:4px 0;">
          <span class="badge badge-<?php echo $f['estado']==='emitida'?'success':($f['estado']==='anulada'?'danger':'warning'); ?>">
            <?php echo strtoupper($f['estado']); ?>
          </span>
        </div>
        <div style="font-size:.78rem;color:var(--color-muted);margin-top:6px;">
          Fecha: <strong><?php echo date('d/m/Y', strtotime($f['fecha'])); ?></strong><br>
          Metodo de pago: <strong><?php echo ucfirst($f['metodo_pago']); ?></strong><br>
          Atendido por: <strong><?php echo htmlspecialchars($f['vendedor_nombre'] ?: '—'); ?></strong>
        </div>
      </div>
    </div>

    <!-- Datos fiscales obligatorios (CAI) -->
    <div style="font-size:.7rem;color:var(--color-muted);text-align:center;border-top:1px dashed var(--color-border);border-bottom:1px dashed var(--color-border);padding:8px 0;margin-bottom:16px;line-height:1.6;">
      <?php if ($f['cai_codigo']): ?>
      CAI: <strong><?php echo htmlspecialchars($f['cai_codigo']); ?></strong> &nbsp;|&nbsp;
      Rango Autorizado: <strong><?php echo number_format($f['cai_rango_inicio']); ?> — <?php echo number_format($f['cai_rango_fin']); ?></strong> &nbsp;|&nbsp;
      Fecha Límite de Emisión: <strong><?php echo date('d/m/Y', strtotime($f['cai_fecha_limite'])); ?></strong>
      <?php else: ?>
      <span style="color:#b91c1c;">⚠ Esta factura no tiene un CAI asociado (registro anterior a la actualización fiscal).</span>
      <?php endif; ?>
      <br>La factura original es el que sirve para reclamos de garantía. Original: Cliente / Copia: Obligado Tributario.
    </div>

    <!-- Cliente -->
    <div style="background:#f0f4fa;border-radius:6px;padding:12px 16px;margin-bottom:20px;border:1px solid var(--color-border);">
      <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--color-muted);margin-bottom:4px;">Facturado a</div>
      <div style="font-weight:700;font-size:.96rem;"><?php echo htmlspecialchars($f['cliente_nombre']); ?></div>
      <div style="font-size:.78rem;color:var(--color-muted);margin-top:2px;">
        Identidad: <?php echo htmlspecialchars($f['cliente_identidad'] ?: '—'); ?>
        <?php if ($f['cliente_rtn']): ?>&nbsp;&nbsp;|&nbsp;&nbsp;RTN: <?php echo htmlspecialchars($f['cliente_rtn']); ?><?php endif; ?>
        <?php if ($f['cliente_tel']): ?>&nbsp;&nbsp;|&nbsp;&nbsp;Tel: <?php echo htmlspecialchars($f['cliente_tel']); ?><?php endif; ?>
      </div>
    </div>

    <!-- Tabla de productos -->
    <div class="table-wrap" style="margin-bottom:20px;">
      <table>
        <thead><tr>
          <th>#</th><th>Codigo</th><th>Descripcion</th>
          <th class="text-right">Precio</th><th class="text-right">Cant.</th>
          <th class="text-right">ISV</th><th class="text-right">Subtotal</th>
        </tr></thead>
        <tbody>
        <?php $n=1; if($rD): while($d=$rD->fetch_assoc()): ?>
        <tr>
          <td><?php echo $n++; ?></td>
          <td style="font-size:.74rem;color:var(--color-muted);"><?php echo htmlspecialchars($d['prod_codigo']); ?></td>
          <td><?php echo htmlspecialchars($d['prod_nombre']); ?></td>
          <td class="text-right">L <?php echo number_format($d['precio_unit'],2); ?></td>
          <td class="text-right"><?php echo $d['cantidad']; ?></td>
          <td class="text-right"><?php echo $d['impuesto']; ?>%</td>
          <td class="text-right"><strong>L <?php echo number_format($d['subtotal'],2); ?></strong></td>
        </tr>
        <?php endwhile; endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Totales -->
    <div style="display:flex;justify-content:flex-end;">
      <div class="total-box">
        <div class="total-row"><span>Subtotal:</span> <strong>L <?php echo number_format($f['subtotal'],2); ?></strong></div>
        <div class="total-row"><span>Descuento:</span> <strong>-L <?php echo number_format($f['descuento'],2); ?></strong></div>
        <div class="total-row"><span>ISV (15%):</span> <strong>L <?php echo number_format($f['impuesto_total'],2); ?></strong></div>
        <div class="total-row total-final">
          <span>Total <?php echo htmlspecialchars($empresa['moneda']); ?>:</span>
          <strong>L <?php echo number_format($f['total'],2); ?></strong>
        </div>
      </div>
    </div>

    <?php if ($f['notas']): ?>
    <div style="margin-top:16px;padding:10px 14px;background:#fffbeb;border-radius:6px;font-size:.82rem;color:#92400e;border:1px solid #fde68a;">
      <strong>Observaciones:</strong> <?php echo htmlspecialchars($f['notas']); ?>
    </div>
    <?php endif; ?>

    <div style="margin-top:22px;padding-top:14px;border-top:1px solid var(--color-border);text-align:center;font-size:.73rem;color:var(--color-muted);">
      Gracias por su preferencia &mdash; <?php echo htmlspecialchars($empresa['nombre']); ?>
    </div>
  </div>
</div>

<?php require 'includes/footer.php'; ?>
