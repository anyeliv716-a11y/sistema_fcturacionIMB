<?php
session_start();
require_once 'db.php';
if (isset($_SESSION['usuario_id'])) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario  = esc($conn, $_POST['usuario']);
    $password = $_POST['password'];
    if (empty($usuario) || empty($password)) {
        $error = 'Debes ingresar usuario y contrasena.';
    } else {
        $passHash = hash('sha256', $password);
        $r = $conn->query("SELECT id, nombre, usuario, rol FROM usuarios
                           WHERE usuario='$usuario' AND password='$passHash' AND activo=1 LIMIT 1");
        if ($r && $r->num_rows === 1) {
            $u = $r->fetch_assoc();
            session_regenerate_id(true);
            $_SESSION['usuario_id']     = $u['id'];
            $_SESSION['usuario_nombre'] = $u['nombre'];
            $_SESSION['usuario_user']   = $u['usuario'];
            $_SESSION['usuario_rol']    = $u['rol'];
            $_SESSION['login_time']     = time();
            header('Location: index.php'); exit;
        } else {
            $error = 'Usuario o contrasena incorrectos.';
        }
    }
}
$empresa = getEmpresa($conn);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Iniciar Sesion | CONTASYS BONILLA</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;700&family=Inter:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="css/style.css?v=<?php echo file_exists(__DIR__.'/css/style.css') ? filemtime(__DIR__.'/css/style.css') : time(); ?>">
</head>
<body class="login-body">

  <div class="login-card">

    <!-- Encabezado con logo -->
    <div class="login-header" style="padding:34px 32px 20px;text-align:center;">
      <img src="img/logo.png?v=<?php echo file_exists(__DIR__.'/img/logo.png') ? filemtime(__DIR__.'/img/logo.png') : time(); ?>" alt="Instituto Manuel Bonilla" style="height:130px;width:auto;max-width:100%;object-fit:contain;display:block;margin:0 auto 10px;" onerror="this.onerror=null;this.style.display='none';document.getElementById('logoFallback').style.display='flex';">
      <div id="logoFallback" style="display:none;height:90px;width:90px;border-radius:50%;background:var(--color-accent);color:#fff;font-weight:800;font-size:1.6rem;align-items:center;justify-content:center;margin:0 auto 10px;">IMB</div>
      <p style="font-size:.73rem;color:var(--color-muted);margin-top:3px;">Sistema de Facturacion — <?php echo htmlspecialchars($empresa['nombre']); ?></p>
    </div>

    <!-- Formulario -->
    <div class="login-body-form">

      <?php if ($error): ?>
      <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <form method="POST">
        <div class="form-group" style="margin-bottom:14px;">
          <label>Usuario</label>
          <input type="text" name="usuario" class="form-control"
                 placeholder="Ingrese su usuario" required autofocus
                 value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>">
        </div>
        <div class="form-group" style="margin-bottom:20px;">
          <label>Contrasena</label>
          <input type="password" name="password" class="form-control"
                 placeholder="Ingrese su contrasena" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg">
          Iniciar Sesion
        </button>
      </form>

      <div class="login-footer">
        &copy; <?php echo date('Y'); ?> Instituto Manuel Bonilla &mdash; La Ceiba, Atlantida
      </div>
    </div>

  </div>

</body>
</html>
