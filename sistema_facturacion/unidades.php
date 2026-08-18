<?php
// ============================================================
//  unidades.php — Catálogo de unidades de medida (Unidad, Caja,
//  Paquete, etc.) usadas al agregar productos a una factura.
//  Acceso exclusivo ADMIN. Es solo informativo: no afecta precio.
// ============================================================
require_once 'includes/auth.php';
requireRol(array('admin'));
require_once 'db.php';

$base=''; $paginaActual='unidades'; $titulo='Unidades de Medida';
$msgOk=''; $msgErr='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

    if ($accion === 'desactivar' || $accion === 'activar') {
        $id = (int)$_POST['id'];
        $conn->query("UPDATE unidades_medida SET activo=" . ($accion === 'activar' ? 1 : 0) . " WHERE id=$id");
        registrarAuditoria($conn, $accion === 'activar' ? 'UNIDAD_ACTIVADA' : 'UNIDAD_DESACTIVADA', "id=$id", '');
        $msgOk = $accion === 'activar' ? 'Unidad reactivada.' : 'Unidad desactivada. Ya no aparecerá al facturar.';

    } elseif ($accion === 'crear' || $accion === 'editar') {
        $nombre = esc($conn, isset($_POST['nombre']) ? $_POST['nombre'] : '');

        if (empty($nombre)) {
            $msgErr = 'El nombre de la unidad es obligatorio.';
        } else {
            $chkId = $accion === 'editar' ? (int)(isset($_POST['id']) ? $_POST['id'] : 0) : 0;
            $rChk = $conn->query("SELECT id FROM unidades_medida WHERE nombre='$nombre' AND id != $chkId");
            if ($rChk && $rChk->num_rows > 0) {
                $msgErr = 'Ya existe una unidad con ese nombre.';
            } elseif ($accion === 'crear') {
                if ($conn->query("INSERT INTO unidades_medida (nombre) VALUES ('$nombre')")) {
                    registrarAuditoria($conn, 'UNIDAD_CREADA', $nombre, '');
                    $msgOk = 'Unidad creada correctamente.';
                } else { $msgErr = 'Error: ' . $conn->error; }
            } else {
                $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
                if ($conn->query("UPDATE unidades_medida SET nombre='$nombre' WHERE id=$id")) {
                    registrarAuditoria($conn, 'UNIDAD_EDITADA', $nombre, '');
                    $msgOk = 'Unidad actualizada.';
                } else { $msgErr = 'Error: ' . $conn->error; }
            }
        }
    }
}

$rUni = $conn->query("SELECT * FROM unidades_medida ORDER BY activo DESC, nombre");

$editUni = null;
if (isset($_GET['editar'])) {
    $r = $conn->query("SELECT * FROM unidades_medida WHERE id=" . (int)$_GET['editar'] . " LIMIT 1");
    if ($r) { $editUni = $r->fetch_assoc(); }
}

require 'includes/header.php';
?>

<?php if ($msgOk):  ?><div class="alert alert-success">✅ <?php echo htmlspecialchars($msgOk); ?></div><?php endif; ?>
<?php if ($msgErr): ?><div class="alert alert-danger">⚠️ <?php echo htmlspecialchars($msgErr); ?></div><?php endif; ?>

<div class="page-header"><div><h2>Unidades de Medida</h2><p>Opciones disponibles al agregar un producto a una factura (unidad, caja, paquete, etc.)</p></div></div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;">

  <div class="card">
    <div class="card-header"><span class="card-title">Unidades Registradas</span></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Nombre</th><th>Estado</th><th></th></tr></thead>
      <tbody>
      <?php if ($rUni && $rUni->num_rows > 0): while ($u = $rUni->fetch_assoc()): ?>
      <tr <?php echo !$u['activo'] ? 'style="opacity:.55;"' : ''; ?>>
        <td><strong><?php echo htmlspecialchars($u['nombre']); ?></strong></td>
        <td><?php echo $u['activo'] ? '<span class="badge badge-success">activa</span>' : '<span class="badge badge-danger">inactiva</span>'; ?></td>
        <td style="white-space:nowrap;">
          <a href="?editar=<?php echo $u['id']; ?>" class="btn btn-warning btn-sm">✏️</a>
          <?php if ($u['activo']): ?>
          <form method="POST" style="display:inline;" onsubmit="return confirm('¿Desactivar esta unidad? Ya no aparecerá al facturar.');">
            <input type="hidden" name="accion" value="desactivar">
            <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
            <button type="submit" class="btn btn-danger btn-sm">🚫</button>
          </form>
          <?php else: ?>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="activar">
            <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
            <button type="submit" class="btn btn-success btn-sm">✔️</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endwhile; else: ?>
      <tr><td colspan="3" class="text-center text-muted" style="padding:24px;">No hay unidades registradas.</td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title"><?php echo $editUni ? '✏️ Editar Unidad' : '➕ Nueva Unidad'; ?></span>
      <?php if ($editUni): ?><a href="unidades.php" class="btn btn-outline btn-sm">+ Nueva</a><?php endif; ?>
    </div>
    <form method="POST">
      <input type="hidden" name="accion" value="<?php echo $editUni ? 'editar' : 'crear'; ?>">
      <?php if ($editUni): ?><input type="hidden" name="id" value="<?php echo $editUni['id']; ?>"><?php endif; ?>
      <div class="form-group" style="margin-bottom:16px;">
        <label>Nombre *</label>
        <input type="text" name="nombre" class="form-control" required placeholder="Ej. Caja, Paquete, Docena..."
               value="<?php echo $editUni ? htmlspecialchars($editUni['nombre']) : ''; ?>">
      </div>
      <button type="submit" class="btn btn-success btn-block">
        <?php echo $editUni ? '💾 Guardar Cambios' : '➕ Crear Unidad'; ?>
      </button>
    </form>
  </div>

</div>

<?php require 'includes/footer.php'; ?>
