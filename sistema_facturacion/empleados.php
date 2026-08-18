<?php
// ============================================================
//  empleados.php — Gestion de empleados (usuarios del sistema)
//  Acceso exclusivo ADMIN. Permite crear/editar cuentas,
//  asignar rol (admin/cajero) y guardar datos de identidad.
// ============================================================
require_once 'includes/auth.php';
requireRol(array('admin'));
require_once 'db.php';

$base=''; $paginaActual='empleados'; $titulo='Empleados';
$msgOk=''; $msgErr='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

    // --- Activar / Desactivar cuenta ---
    if ($accion === 'desactivar' || $accion === 'activar') {
        $id = (int)$_POST['id'];

        if ($accion === 'desactivar' && $id === (int)$usuarioActual['id']) {
            $msgErr = 'No puedes desactivar tu propia cuenta.';
        } elseif ($accion === 'desactivar') {
            // No permitir quedarse sin ningun administrador activo
            $rAdmins = $conn->query("SELECT COUNT(*) AS n FROM usuarios WHERE rol='admin' AND activo=1 AND id != $id");
            $quedan = $rAdmins->fetch_assoc()['n'];
            $rEsAdmin = $conn->query("SELECT rol FROM usuarios WHERE id=$id");
            $esAdminObjetivo = $rEsAdmin->num_rows > 0 && $rEsAdmin->fetch_assoc()['rol'] === 'admin';
            if ($esAdminObjetivo && $quedan == 0) {
                $msgErr = 'No puedes desactivar al unico administrador activo del sistema.';
            } else {
                $conn->query("UPDATE usuarios SET activo=0 WHERE id=$id");
                registrarAuditoria($conn, 'EMPLEADO_DESACTIVADO', "id=$id", '');
                $msgOk = 'Empleado desactivado. Ya no podra iniciar sesion.';
            }
        } else {
            $conn->query("UPDATE usuarios SET activo=1 WHERE id=$id");
            registrarAuditoria($conn, 'EMPLEADO_ACTIVADO', "id=$id", '');
            $msgOk = 'Empleado reactivado.';
        }

    // --- Crear o editar ---
    } elseif ($accion === 'crear' || $accion === 'editar') {

        $nombre    = esc($conn, isset($_POST['nombre'])    ? $_POST['nombre']    : '');
        $identidad = esc($conn, isset($_POST['identidad']) ? $_POST['identidad'] : '');
        $telefono  = esc($conn, isset($_POST['telefono'])  ? $_POST['telefono']  : '');
        $correo    = esc($conn, isset($_POST['correo'])    ? $_POST['correo']    : '');
        $direccion = esc($conn, isset($_POST['direccion']) ? $_POST['direccion'] : '');
        $usuario   = esc($conn, isset($_POST['usuario'])   ? $_POST['usuario']   : '');
        $rol       = isset($_POST['rol']) && in_array($_POST['rol'], array('admin','cajero')) ? $_POST['rol'] : 'cajero';
        $password  = isset($_POST['password']) ? $_POST['password'] : '';

        if (empty($nombre) || empty($usuario)) {
            $msgErr = 'Nombre y usuario (login) son obligatorios.';

        } elseif ($accion === 'crear' && empty($password)) {
            $msgErr = 'La contraseña es obligatoria para un empleado nuevo.';

        } else {
            // Verificar que el usuario (login) no este repetido
            $chkId = $accion === 'editar' ? (int)(isset($_POST['id']) ? $_POST['id'] : 0) : 0;
            $rChk = $conn->query("SELECT id FROM usuarios WHERE usuario='$usuario' AND id != $chkId");
            if ($rChk && $rChk->num_rows > 0) {
                $msgErr = 'Ese nombre de usuario ya está en uso por otro empleado.';

            } elseif ($accion === 'crear') {
                $passHash = hash('sha256', $password);
                $sql = "INSERT INTO usuarios (nombre,identidad,telefono,correo,direccion,usuario,password,rol)
                        VALUES ('$nombre','$identidad','$telefono','$correo','$direccion','$usuario','$passHash','$rol')";
                if ($conn->query($sql)) {
                    registrarAuditoria($conn, 'EMPLEADO_CREADO', $usuario, "Rol: $rol");
                    $msgOk = 'Empleado creado correctamente.';
                } else { $msgErr = 'Error: ' . $conn->error; }

            } else { // editar
                $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);

                // Evitar que el admin se quite su propio rol de admin si es el ultimo
                if ($id === (int)$usuarioActual['id'] && $rol !== 'admin') {
                    $msgErr = 'No puedes quitarte a ti mismo el rol de Administrador.';
                } else {
                    $sqlPass = '';
                    if (!empty($password)) {
                        $passHash = hash('sha256', $password);
                        $sqlPass = ", password='$passHash'";
                    }
                    $sql = "UPDATE usuarios SET nombre='$nombre', identidad='$identidad', telefono='$telefono',
                                correo='$correo', direccion='$direccion', usuario='$usuario', rol='$rol' $sqlPass
                            WHERE id=$id";
                    if ($conn->query($sql)) {
                        registrarAuditoria($conn, 'EMPLEADO_EDITADO', $usuario, "Rol: $rol");
                        $msgOk = 'Empleado actualizado.';
                    } else { $msgErr = 'Error: ' . $conn->error; }
                }
            }
        }
    }
}

$busq = isset($_GET['busq']) ? esc($conn, $_GET['busq']) : '';
$where = "1=1";
if ($busq) { $where .= " AND (nombre LIKE '%$busq%' OR usuario LIKE '%$busq%' OR identidad LIKE '%$busq%')"; }
$rEmp = $conn->query("SELECT * FROM usuarios WHERE $where ORDER BY activo DESC, nombre");

$editEmp = null;
if (isset($_GET['editar'])) {
    $r = $conn->query("SELECT * FROM usuarios WHERE id=" . (int)$_GET['editar'] . " LIMIT 1");
    if ($r) { $editEmp = $r->fetch_assoc(); }
}

require 'includes/header.php';
?>

<?php if ($msgOk):  ?><div class="alert alert-success">✅ <?php echo htmlspecialchars($msgOk); ?></div><?php endif; ?>
<?php if ($msgErr): ?><div class="alert alert-danger">⚠️ <?php echo htmlspecialchars($msgErr); ?></div><?php endif; ?>

<div class="page-header"><div><h2>Empleados</h2><p>Cuentas de acceso al sistema — Administradores y Cajeros</p></div></div>

<div style="display:grid;grid-template-columns:1fr 360px;gap:20px;align-items:start;">

  <!-- ===== LISTA DE EMPLEADOS ============================== -->
  <div>
    <div class="card" style="margin-bottom:16px;"><div class="card-body">
      <form method="GET" style="display:flex;gap:10px;align-items:flex-end;">
        <div class="form-group" style="flex:1;">
          <label>Buscar empleado</label>
          <input type="text" name="busq" class="form-control" placeholder="Nombre, usuario o identidad..." value="<?php echo htmlspecialchars($busq); ?>">
        </div>
        <button type="submit" class="btn btn-primary">Buscar</button>
        <a href="empleados.php" class="btn btn-gray">Limpiar</a>
      </form>
    </div></div>

    <div class="card">
      <div class="card-header"><span class="card-title">Empleados Registrados</span></div>
      <div class="table-wrap"><table>
        <thead><tr><th>Nombre</th><th>Identidad</th><th>Usuario</th><th>Teléfono</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php if ($rEmp && $rEmp->num_rows > 0): while ($e = $rEmp->fetch_assoc()): ?>
        <tr <?php echo !$e['activo'] ? 'style="opacity:.55;"' : ''; ?>>
          <td><strong><?php echo htmlspecialchars((isset($e['nombre']) ? $e['nombre'] : '')); ?></strong>
            <?php if (!empty($e['correo'])): ?><br><small style="color:var(--color-muted);"><?php echo htmlspecialchars($e['correo']); ?></small><?php endif; ?>
          </td>
          <td><?php echo htmlspecialchars((isset($e['identidad']) ? $e['identidad'] : '—')); ?></td>
          <td style="font-family:monospace;font-size:.82rem;"><?php echo htmlspecialchars((isset($e['usuario']) ? $e['usuario'] : '')); ?></td>
          <td><?php echo htmlspecialchars((isset($e['telefono']) ? $e['telefono'] : '—')); ?></td>
          <td><span class="badge <?php echo $e['rol']==='admin' ? 'badge-info' : 'badge-gray'; ?>"><?php echo $e['rol']==='admin' ? 'Administrador' : 'Cajero'; ?></span></td>
          <td><?php echo $e['activo'] ? '<span class="badge badge-success">activo</span>' : '<span class="badge badge-danger">inactivo</span>'; ?></td>
          <td style="white-space:nowrap;">
            <a href="?editar=<?php echo $e['id']; ?>" class="btn btn-warning btn-sm">✏️</a>
            <?php if ($e['activo']): ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('¿Desactivar a este empleado? No podrá iniciar sesión.');">
              <input type="hidden" name="accion" value="desactivar">
              <input type="hidden" name="id" value="<?php echo $e['id']; ?>">
              <button type="submit" class="btn btn-danger btn-sm" <?php echo $e['id']==(int)$usuarioActual['id']?'disabled title="No puedes desactivarte a ti mismo"':''; ?>>🚫</button>
            </form>
            <?php else: ?>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="accion" value="activar">
              <input type="hidden" name="id" value="<?php echo $e['id']; ?>">
              <button type="submit" class="btn btn-success btn-sm">✔️</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endwhile; else: ?>
        <tr><td colspan="7" class="text-center text-muted" style="padding:24px;">No hay empleados registrados.</td></tr>
        <?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <!-- ===== FORMULARIO CREAR / EDITAR ======================= -->
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title"><?php echo $editEmp ? '✏️ Editar Empleado' : '➕ Nuevo Empleado'; ?></span>
        <?php if ($editEmp): ?><a href="empleados.php" class="btn btn-outline btn-sm">+ Nuevo</a><?php endif; ?>
      </div>
      <form method="POST">
        <input type="hidden" name="accion" value="<?php echo $editEmp ? 'editar' : 'crear'; ?>">
        <?php if ($editEmp): ?><input type="hidden" name="id" value="<?php echo $editEmp['id']; ?>"><?php endif; ?>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Nombre Completo *</label>
          <input type="text" name="nombre" class="form-control" required
                 value="<?php echo $editEmp ? htmlspecialchars((isset($editEmp['nombre']) ? $editEmp['nombre'] : '')) : ''; ?>">
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label>N. Identidad</label>
          <input type="text" name="identidad" class="form-control mask-identidad" placeholder="0501-1990-00001"
                 value="<?php echo $editEmp ? htmlspecialchars((isset($editEmp['identidad']) ? $editEmp['identidad'] : '')) : ''; ?>">
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;">
          <div class="form-group">
            <label>Teléfono</label>
            <input type="text" name="telefono" class="form-control mask-telefono" placeholder="9999-0000"
                   value="<?php echo $editEmp ? htmlspecialchars((isset($editEmp['telefono']) ? $editEmp['telefono'] : '')) : ''; ?>">
          </div>
          <div class="form-group">
            <label>Correo</label>
            <input type="email" name="correo" class="form-control"
                   value="<?php echo $editEmp ? htmlspecialchars((isset($editEmp['correo']) ? $editEmp['correo'] : '')) : ''; ?>">
          </div>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Dirección</label>
          <textarea name="direccion" class="form-control" rows="2"><?php echo $editEmp ? htmlspecialchars((isset($editEmp['direccion']) ? $editEmp['direccion'] : '')) : ''; ?></textarea>
        </div>

        <hr style="border:none;border-top:1px solid var(--color-border);margin:16px 0;">

        <div class="form-group" style="margin-bottom:12px;">
          <label>Usuario (login) *</label>
          <input type="text" name="usuario" class="form-control" required
                 value="<?php echo $editEmp ? htmlspecialchars((isset($editEmp['usuario']) ? $editEmp['usuario'] : '')) : ''; ?>">
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label>Contraseña <?php echo $editEmp ? '<span style="font-weight:400;color:var(--color-muted);">(dejar en blanco para no cambiarla)</span>' : '*'; ?></label>
          <input type="password" name="password" class="form-control" <?php echo $editEmp ? '' : 'required'; ?> placeholder="<?php echo $editEmp ? '••••••••' : ''; ?>">
        </div>

        <div class="form-group" style="margin-bottom:16px;">
          <label>Rol *</label>
          <select name="rol" class="form-control" required <?php echo ($editEmp && $editEmp['id']==(int)$usuarioActual['id']) ? 'disabled' : ''; ?>>
            <option value="cajero" <?php echo ($editEmp && $editEmp['rol']==='cajero') ? 'selected' : ''; ?>>Cajero</option>
            <option value="admin"  <?php echo ($editEmp && $editEmp['rol']==='admin')  ? 'selected' : ''; ?>>Administrador</option>
          </select>
          <?php if ($editEmp && $editEmp['id']==(int)$usuarioActual['id']): ?>
          <input type="hidden" name="rol" value="admin">
          <p style="font-size:.75rem;color:var(--color-muted);margin-top:6px;">No puedes cambiar tu propio rol.</p>
          <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-success btn-block">
          <?php echo $editEmp ? '💾 Guardar Cambios' : '➕ Crear Empleado'; ?>
        </button>
      </form>
    </div>

    <div class="card" style="margin-top:16px;background:rgba(64,120,220,.1);border:1px solid rgba(64,120,220,.35);">
      <div class="card-body" style="font-size:.8rem;color:#8fb4f5;line-height:1.6;">
        💡 <strong>Admin</strong> tiene acceso completo (productos, ofertas, CAI, reportes, empleados).
        <strong>Cajero</strong> solo puede facturar y consultar catálogos, sin ver costos ni anular facturas.
      </div>
    </div>
  </div>

</div>

<?php require 'includes/footer.php'; ?>
