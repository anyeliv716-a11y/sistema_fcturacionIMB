<?php
require_once 'includes/auth.php'; require_once 'db.php';
$base=''; $paginaActual='clientes'; $titulo='Clientes';
$msgOk=''; $msgErr='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $accion=isset($_POST['accion'])?$_POST['accion']:'';
    if($accion==='eliminar'){
        $id=(int)$_POST['id']; $conn->query("UPDATE clientes SET activo=0 WHERE id=$id"); $msgOk='Cliente desactivado.';
    } elseif($accion==='crear'||$accion==='editar'){
        if($accion==='editar' && !esAdmin()){ $msgErr='No tienes permiso para editar clientes.'; }
        else {
        $nombre=esc($conn,isset($_POST['nombre'])?$_POST['nombre']:'');
        $identidad=esc($conn,isset($_POST['identidad'])?$_POST['identidad']:'');
        $rtn=esc($conn,isset($_POST['rtn'])?$_POST['rtn']:'');
        $telefono=esc($conn,isset($_POST['telefono'])?$_POST['telefono']:'');
        $correo=esc($conn,isset($_POST['correo'])?$_POST['correo']:'');
        $direccion=esc($conn,isset($_POST['direccion'])?$_POST['direccion']:'');
        if(empty($nombre)||empty($identidad)){ $msgErr='Nombre e identidad son obligatorios.'; }
        elseif($accion==='crear'){
            if($conn->query("INSERT INTO clientes (nombre,identidad,rtn,telefono,correo,direccion) VALUES ('$nombre','$identidad','$rtn','$telefono','$correo','$direccion')")){ $msgOk='Cliente creado.'; } else { $msgErr='Error: '.$conn->error; }
        } else {
            $id=(int)$_POST['id'];
            if($conn->query("UPDATE clientes SET nombre='$nombre',identidad='$identidad',rtn='$rtn',telefono='$telefono',correo='$correo',direccion='$direccion' WHERE id=$id")){ $msgOk='Cliente actualizado.'; } else { $msgErr='Error: '.$conn->error; }
        }
        }
    }
}
$busq=isset($_GET['busq'])?esc($conn,$_GET['busq']):'';
$where="activo=1"; if($busq) $where.=" AND (nombre LIKE '%$busq%' OR identidad LIKE '%$busq%' OR rtn LIKE '%$busq%')";
$rCl=$conn->query("SELECT * FROM clientes WHERE $where ORDER BY nombre");
$editCl=null; if(esAdmin() && isset($_GET['editar'])){$r=$conn->query("SELECT * FROM clientes WHERE id=".(int)$_GET['editar']." LIMIT 1");if($r)$editCl=$r->fetch_assoc();}
require 'includes/header.php';
?>
<?php if($msgOk): ?><div class="alert alert-success"><?php echo htmlspecialchars($msgOk); ?></div><?php endif; ?>
<?php if($msgErr): ?><div class="alert alert-danger"><?php echo htmlspecialchars($msgErr); ?></div><?php endif; ?>
<div class="page-header"><div><h2>Clientes</h2><p>Registro y gestion de clientes</p></div></div>
<div style="display:grid;grid-template-columns:1fr 320px;gap:18px;align-items:start;">
  <div>
    <div class="card" style="margin-bottom:14px;"><div class="card-body"><form method="GET" style="display:flex;gap:10px;align-items:flex-end;"><div class="form-group" style="flex:1;"><label>Buscar cliente</label><input type="text" name="busq" class="form-control" placeholder="Nombre, identidad, RTN..." value="<?php echo htmlspecialchars($busq); ?>"></div><button type="submit" class="btn btn-primary">Buscar</button><a href="clientes.php" class="btn btn-gray">Limpiar</a></form></div></div>
    <div class="card"><div class="table-wrap"><table>
      <thead><tr><th>Nombre</th><th>Identidad</th><th>RTN</th><th>Telefono</th><th>Correo</th><th></th></tr></thead>
      <tbody>
      <?php if($rCl&&$rCl->num_rows>0): while($c=$rCl->fetch_assoc()): ?>
      <tr><td><strong><?php echo htmlspecialchars((isset($c['nombre']) ? $c['nombre'] : '')); ?></strong></td><td><?php echo htmlspecialchars((isset($c['identidad']) ? $c['identidad'] : '—')); ?></td><td><?php echo htmlspecialchars((isset($c['rtn']) ? $c['rtn'] : '—')); ?></td><td><?php echo htmlspecialchars((isset($c['telefono']) ? $c['telefono'] : '—')); ?></td><td><?php echo htmlspecialchars((isset($c['correo']) ? $c['correo'] : '—')); ?></td>
      <td style="white-space:nowrap;"><?php if(esAdmin()): ?><a href="?editar=<?php echo $c['id']; ?>" class="btn btn-warning btn-sm">Editar</a><?php endif; ?>
      <?php if($c['id']!=1): ?><form method="POST" style="display:inline;" onsubmit="return confirm('Desactivar cliente?');"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo $c['id']; ?>"><button type="submit" class="btn btn-danger btn-sm">Eliminar</button></form><?php endif; ?></td></tr>
      <?php endwhile; else: ?><tr><td colspan="6" class="text-center text-muted" style="padding:24px;">No hay clientes.</td></tr><?php endif; ?>
      </tbody>
    </table></div></div>
  </div>
  <div><div class="card">
    <div class="card-header"><span class="card-title"><?php echo $editCl?'Editar Cliente':'Nuevo Cliente'; ?></span><?php if($editCl): ?><a href="clientes.php" class="btn btn-gray btn-sm">+ Nuevo</a><?php endif; ?></div>
    <div class="card-body"><form method="POST">
      <input type="hidden" name="accion" value="<?php echo $editCl?'editar':'crear'; ?>">
      <?php if($editCl): ?><input type="hidden" name="id" value="<?php echo $editCl['id']; ?>"><?php endif; ?>
      <div class="form-group" style="margin-bottom:12px;"><label>Nombre <span class="required-mark">*</span></label><input type="text" name="nombre" class="form-control" required value="<?php echo $editCl?htmlspecialchars((isset($editCl['nombre']) ? $editCl['nombre'] : '')):''; ?>"></div>
      <div class="form-group" style="margin-bottom:12px;"><label>N. Identidad <span class="required-mark">*</span></label><input type="text" name="identidad" class="form-control mask-identidad" required placeholder="0501-1990-00001" value="<?php echo $editCl?htmlspecialchars((isset($editCl['identidad']) ? $editCl['identidad'] : '')):''; ?>"></div>
      <div class="form-group" style="margin-bottom:12px;"><label>RTN <span style="font-weight:400;color:var(--color-muted);">(opcional)</span></label><input type="text" name="rtn" class="form-control mask-rtn" placeholder="0801-1999-123456" value="<?php echo $editCl?htmlspecialchars((isset($editCl['rtn']) ? $editCl['rtn'] : '')):''; ?>"></div>
      <div class="form-group" style="margin-bottom:12px;"><label>Telefono</label><input type="text" name="telefono" class="form-control mask-telefono" placeholder="9999-0000" value="<?php echo $editCl?htmlspecialchars((isset($editCl['telefono']) ? $editCl['telefono'] : '')):''; ?>"></div>
      <div class="form-group" style="margin-bottom:12px;"><label>Correo</label><input type="email" name="correo" class="form-control" value="<?php echo $editCl?htmlspecialchars((isset($editCl['correo']) ? $editCl['correo'] : '')):''; ?>"></div>
      <div class="form-group" style="margin-bottom:16px;"><label>Direccion</label><textarea name="direccion" class="form-control" rows="2"><?php echo $editCl?htmlspecialchars((isset($editCl['direccion']) ? $editCl['direccion'] : '')):''; ?></textarea></div>
      <button type="submit" class="btn btn-success btn-block"><?php echo $editCl?'Guardar Cambios':'Crear Cliente'; ?></button>
    </form></div>
  </div></div>
</div>
<?php require 'includes/footer.php'; ?>
