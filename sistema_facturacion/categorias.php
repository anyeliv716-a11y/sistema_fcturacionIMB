<?php
// ============================================================
//  categorias.php — CRUD de categorias de productos
//  Acceso exclusivo de ADMINISTRADOR.
// ============================================================
require_once 'includes/auth.php';
requireRol(array('admin'));
require_once 'db.php';

$base = ''; $paginaActual = 'categorias'; $titulo = 'Categorias';
$msgOk = ''; $msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

    if ($accion === 'crear' || $accion === 'editar') {
        $nombre = trim(esc($conn, isset($_POST['nombre']) ? $_POST['nombre'] : ''));
        if ($nombre === '') {
            $msgErr = 'El nombre de la categoria es obligatorio.';
        } elseif ($accion === 'crear') {
            if ($conn->query("INSERT INTO categorias (nombre) VALUES ('$nombre')")) {
                $msgOk = 'Categoria creada.';
            } else {
                $msgErr = ($conn->errno == 1062) ? 'Ya existe una categoria con ese nombre.' : 'Error: ' . $conn->error;
            }
        } else {
            $id = (int)$_POST['id'];
            if ($conn->query("UPDATE categorias SET nombre='$nombre' WHERE id=$id")) {
                $msgOk = 'Categoria actualizada.';
            } else {
                $msgErr = ($conn->errno == 1062) ? 'Ya existe una categoria con ese nombre.' : 'Error: ' . $conn->error;
            }
        }
    } elseif ($accion === 'eliminar') {
        $id = (int)$_POST['id'];
        $enUso = $conn->query("SELECT COUNT(*) AS n FROM productos WHERE categoria_id=$id");
        $n = $enUso ? (int)$enUso->fetch_assoc()['n'] : 0;
        if ($n > 0) {
            $msgErr = "No se puede eliminar: hay $n producto(s) usando esta categoria. Reasignalos primero.";
        } elseif ($id === 1) {
            $msgErr = 'La categoria "General" no se puede eliminar.';
        } else {
            $conn->query("DELETE FROM categorias WHERE id=$id");
            $msgOk = 'Categoria eliminada.';
        }
    }
}

$rCats = $conn->query("SELECT c.*, (SELECT COUNT(*) FROM productos p WHERE p.categoria_id=c.id) AS n_productos
                        FROM categorias c ORDER BY c.nombre");

$editCat = null;
$prodsCat = null;
if (isset($_GET['editar'])) {
    $r = $conn->query("SELECT * FROM categorias WHERE id=" . (int)$_GET['editar'] . " LIMIT 1");
    if ($r) $editCat = $r->fetch_assoc();
    if ($editCat) {
        $prodsCat = $conn->query("SELECT id, codigo, nombre, precio, stock FROM productos WHERE categoria_id=" . (int)$editCat['id'] . " AND activo=1 ORDER BY nombre");
    }
}

require 'includes/header.php';
?>

<?php if ($msgOk): ?><div class="alert alert-success"><?php echo htmlspecialchars($msgOk); ?></div><?php endif; ?>
<?php if ($msgErr): ?><div class="alert alert-danger"><?php echo htmlspecialchars($msgErr); ?></div><?php endif; ?>

<div class="page-header">
  <div><h2>Categorias</h2><p>Clasificacion de productos del catalogo</p></div>
</div>

<div style="display:grid;grid-template-columns:1fr 320px;gap:18px;align-items:start;">

  <div class="card">
    <div class="card-header"><span class="card-title">Categorias Registradas</span></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Nombre</th><th class="text-right">Productos</th><th></th></tr></thead>
      <tbody>
      <?php if ($rCats && $rCats->num_rows > 0): while ($c = $rCats->fetch_assoc()): ?>
      <tr>
        <td><strong><?php echo htmlspecialchars($c['nombre']); ?></strong></td>
        <td class="text-right"><?php echo (int)$c['n_productos']; ?></td>
        <td style="white-space:nowrap;">
          <a href="?editar=<?php echo $c['id']; ?>" class="btn btn-warning btn-sm">Editar</a>
          <?php if ($c['id'] != 1): ?>
          <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar esta categoria?');">
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
            <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endwhile; else: ?>
      <tr><td colspan="3" class="text-center text-muted" style="padding:20px;">Sin categorias registradas.</td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title"><?php echo $editCat ? '✏️ Editar Categoria' : '➕ Nueva Categoria'; ?></span></div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="accion" value="<?php echo $editCat ? 'editar' : 'crear'; ?>">
        <?php if ($editCat): ?><input type="hidden" name="id" value="<?php echo $editCat['id']; ?>"><?php endif; ?>
        <div class="form-group" style="margin-bottom:16px;">
          <label>Nombre <span class="required-mark">*</span></label>
          <input type="text" name="nombre" class="form-control" required
                 placeholder="Ej: Bebidas"
                 value="<?php echo $editCat ? htmlspecialchars($editCat['nombre']) : ''; ?>">
        </div>
        <button type="submit" class="btn btn-success btn-block"><?php echo $editCat ? '💾 Guardar Cambios' : '➕ Crear Categoria'; ?></button>
        <?php if ($editCat): ?><a href="categorias.php" class="btn btn-gray btn-block" style="margin-top:8px;">Cancelar</a><?php endif; ?>
      </form>
    </div>
  </div>

  <?php if ($editCat): ?>
  <div class="card" style="grid-column:2;">
    <div class="card-header">
      <span class="card-title">📦 Productos en "<?php echo htmlspecialchars($editCat['nombre']); ?>"</span>
      <span style="color:var(--color-muted);font-size:.85rem;"><?php echo $prodsCat ? $prodsCat->num_rows : 0; ?></span>
    </div>
    <div class="table-wrap">
      <?php if ($prodsCat && $prodsCat->num_rows > 0): ?>
      <table>
        <thead><tr><th>Código</th><th>Nombre</th><th class="text-right">Precio</th><th class="text-right">Stock</th></tr></thead>
        <tbody>
        <?php while ($p = $prodsCat->fetch_assoc()): ?>
        <tr>
          <td style="font-size:.74rem;font-family:monospace;"><?php echo htmlspecialchars($p['codigo']); ?></td>
          <td><?php echo htmlspecialchars($p['nombre']); ?></td>
          <td class="text-right">L <?php echo number_format($p['precio'],2); ?></td>
          <td class="text-right">
            <span class="badge <?php echo $p['stock'] <= 5 ? 'badge-danger' : 'badge-success'; ?>"><?php echo $p['stock']; ?></span>
          </td>
        </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
      <?php else: ?>
      <div style="padding:18px;text-align:center;color:var(--color-muted);font-size:.85rem;">Esta categoria no tiene productos asignados.</div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php require 'includes/footer.php'; ?>
