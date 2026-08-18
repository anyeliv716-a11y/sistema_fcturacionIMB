<?php
if (!isset($paginaActual)) { $paginaActual = ''; }
if (!isset($empresa) || empty($empresa)) { $empresa = getEmpresa($conn); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo isset($titulo) ? htmlspecialchars($titulo).' | CONTASYS' : 'CONTASYS BONILLA'; ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;700&family=Inter:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="<?php echo $base; ?>css/style.css?v=<?php echo file_exists(__DIR__.'/../css/style.css') ? filemtime(__DIR__.'/../css/style.css') : time(); ?>">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/zxing-js/0.19.1/index.min.js"></script>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <img src="<?php echo $base; ?>img/logo-icon.png?v=<?php echo file_exists(__DIR__.'/../img/logo-icon.png') ? filemtime(__DIR__.'/../img/logo-icon.png') : time(); ?>" alt="Logo" style="width:42px;height:42px;object-fit:contain;flex-shrink:0;display:block;" onerror="this.onerror=null;this.style.display='none';document.getElementById('logoIconFallback').style.display='flex';">
    <div id="logoIconFallback" style="display:none;width:42px;height:42px;border-radius:50%;background:#fff;color:var(--color-accent);font-weight:800;font-size:.8rem;align-items:center;justify-content:center;flex-shrink:0;">IMB</div>
    <div class="brand-text">
      <span class="brand-name">CONTASYS</span>
      <span class="brand-sub">Sistema de Facturacion</span>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Principal</div>
    <a href="<?php echo $base; ?>index.php" class="nav-item <?php echo $paginaActual=='dashboard'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
      Dashboard
    </a>
    <a href="<?php echo $base; ?>factura.php" class="nav-item <?php echo $paginaActual=='factura'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
      Nueva Factura
    </a>
    <a href="<?php echo $base; ?>facturas_lista.php" class="nav-item <?php echo $paginaActual=='facturas'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
      Facturas
    </a>

    <div class="nav-section-label">Catalogo</div>
    <a href="<?php echo $base; ?>productos.php" class="nav-item <?php echo $paginaActual=='productos'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
      Productos
    </a>
    <a href="<?php echo $base; ?>clientes.php" class="nav-item <?php echo $paginaActual=='clientes'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Clientes
    </a>

    <div class="nav-section-label">Operaciones</div>
    <a href="<?php echo $base; ?>operaciones.php" class="nav-item <?php echo $paginaActual=='operaciones'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
      <?php echo (isset($usuarioActual) && $usuarioActual['rol']==='admin') ? 'Operaciones' : 'Mis Operaciones'; ?>
    </a>

    <?php if (isset($usuarioActual) && $usuarioActual['rol']==='admin'): ?>
    <div class="nav-section-label">Reportes</div>
    <a href="<?php echo $base; ?>reportes.php" class="nav-item <?php echo $paginaActual=='reportes'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
      Reportes de Ventas
    </a>

    <div class="nav-section-label">Administracion</div>
    <a href="<?php echo $base; ?>empleados.php" class="nav-item <?php echo $paginaActual=='empleados'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Empleados
    </a>
    <a href="<?php echo $base; ?>categorias.php" class="nav-item <?php echo $paginaActual=='categorias'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41 11 3.83 3.83 11l9.58 9.58a2 2 0 0 0 2.83 0l4.35-4.35a2 2 0 0 0 0-2.82z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>
      Categorias
    </a>
    <a href="<?php echo $base; ?>unidades.php" class="nav-item <?php echo $paginaActual=='unidades'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v2"/><path d="M21 16v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2"/><line x1="3" y1="12" x2="21" y2="12"/></svg>
      Unidades de Medida
    </a>
    <a href="<?php echo $base; ?>cai.php" class="nav-item <?php echo $paginaActual=='cai'?'active':''; ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      Config. Fiscal (CAI)
    </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    Instituto Manuel Bonilla &mdash; La Ceiba, Atl.
  </div>
</aside>

<div class="main-wrapper">
<header class="topbar">
  <button class="menu-toggle" id="menuToggle">&#9776;</button>
  <h1 class="topbar-title"><?php echo isset($titulo) ? htmlspecialchars($titulo) : 'Dashboard'; ?></h1>
  <div class="topbar-right">
    <span class="badge-empresa"><?php echo htmlspecialchars($empresa['moneda']); ?></span>
    <?php if (isset($usuarioActual)): ?>
    <span class="user-pill"><strong><?php echo htmlspecialchars($usuarioActual['nombre']); ?></strong>
      &nbsp;&mdash;&nbsp;<?php echo htmlspecialchars($usuarioActual['rol']); ?></span>
    <a href="<?php echo $base; ?>logout.php" class="btn btn-gray btn-sm"
       onclick="return confirm('Cerrar sesion?');">Salir</a>
    <?php endif; ?>
  </div>
</header>

<main class="content">
