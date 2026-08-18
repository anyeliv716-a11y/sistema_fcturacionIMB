# 🧾 Sistema de Facturación — XAMPP / PHP / MySQL

## Estructura de archivos

```
sistema_facturacion/
│
├── database.sql          ← Importar primero en phpMyAdmin
├── db.php                ← Conexión a la base de datos (editar aquí si cambias contraseña)
│
├── login.php              ← 🔐 Pantalla de inicio de sesión
├── logout.php             ← Cerrar sesión
│
├── index.php             ← Dashboard con estadísticas del día
├── factura.php           ← Crear nueva factura (con lector QR/código de barras)
├── factura_ver.php       ← Ver, imprimir y anular una factura
├── facturas_lista.php    ← Historial con búsqueda y filtros
├── productos.php         ← Catálogo de productos (CRUD completo)
├── clientes.php          ← Gestión de clientes (CRUD)
├── reportes.php          ← Reportes de ventas por período
│
├── api_producto.php      ← API JSON: buscar producto por código, nombre o ID
│
├── includes/
│   ├── auth.php           ← 🔐 Verifica sesión activa (incluido en cada página protegida)
│   ├── header.php        ← Cabecera HTML + barra de navegación lateral
│   └── footer.php        ← Pie de página y scripts comunes
│
├── css/
│   └── style.css         ← Estilos globales (paleta azul índigo)
│
└── js/
    └── app.js            ← JavaScript global
```

---

## 🔐 Login de Empleados

Al entrar a `http://localhost/sistema_facturacion/`, si no hay sesión activa serás redirigido automáticamente a `login.php`.

**Usuarios de prueba (ya en `database.sql`):**

| Usuario | Contraseña | Rol |
|---------|-----------|-----|
| `admin` | `admin123` | Administrador |
| `cajero` | `cajero123` | Cajero |

**Cómo funciona:**
- Cada página protegida (`index.php`, `factura.php`, `productos.php`, etc.) incluye `includes/auth.php` como primera línea, que verifica si hay sesión activa y redirige a `login.php` si no la hay.
- La sesión expira automáticamente tras **2 horas de inactividad**.
- El botón **"🚪 Salir"** en la esquina superior derecha cierra la sesión.
- El nombre y rol del empleado que inició sesión aparece en la barra superior.

**Agregar más empleados:**
```sql
INSERT INTO usuarios (nombre, usuario, password, rol)
VALUES ('Nombre del Empleado', 'usuario_login', SHA2('su_contraseña', 256), 'cajero');
```
Ejecuta esa consulta en phpMyAdmin (pestaña SQL) reemplazando los valores.

---

## ⚙️ Instalación paso a paso

### 1. Copiar archivos
Copia la carpeta `sistema_facturacion` dentro de:
```
C:\xampp\htdocs\sistema_facturacion\
```

### 2. Importar la base de datos
1. Abre **phpMyAdmin** → `http://localhost/phpmyadmin`
2. Haz clic en **"Importar"** (pestaña superior)
3. Selecciona el archivo `database.sql`
4. Haz clic en **"Continuar"**

Esto crea la base de datos `sistema_facturacion` con todas las tablas y datos de ejemplo.

### 3. (Opcional) Cambiar contraseña de MySQL
Si tu XAMPP tiene contraseña en MySQL, abre `db.php` y cambia:
```php
define('DB_PASS', 'tu_contraseña_aqui');
```

### 4. Abrir el sistema
```
http://localhost/sistema_facturacion/
```

---

## 🔍 Lector de Código de Barras / QR

El sistema incluye **dos formas** de agregar productos:

### Por cámara (QR y código de barras)
- En la pantalla de **Nueva Factura**, haz clic en **"📷 Cámara"**
- Apunta la cámara del dispositivo al código de barras o QR del producto
- El producto se agrega automáticamente al detectar el código
- Funciona con cualquier formato: EAN-13, Code 128, QR, etc.
- También disponible al crear/editar productos (para leer el código del producto)

### Por texto (teclado o pistola lectora USB)
- Escribe o pega el código en el campo de búsqueda
- Presiona **Enter** para buscar
- Las pistolas lectoras USB simulan teclado → funcionan automáticamente

### Autocompletado por nombre
- Escribe 2+ letras del nombre del producto
- Aparece una lista desplegable con los resultados

---

## 📱 API de Productos

El archivo `api_producto.php` responde peticiones JSON:

| Parámetro | Descripción | Ejemplo |
|-----------|-------------|---------|
| `?codigo=` | Buscar por código exacto | `api_producto.php?codigo=7501000111171` |
| `?q=` | Buscar por nombre (parcial) | `api_producto.php?q=laptop` |
| `?id=` | Buscar por ID interno | `api_producto.php?id=1` |

---

## 🗃️ Tablas de la base de datos

| Tabla | Descripción |
|-------|-------------|
| `empresa` | Datos de la empresa (nombre, RTN, dirección) |
| `productos` | Catálogo con código de barras, precio, stock |
| `categorias` | Categorías de productos |
| `clientes` | Registro de clientes con RTN |
| `facturas` | Cabecera de cada factura emitida |
| `factura_detalle` | Líneas de productos por factura |
| `usuarios` | Usuarios del sistema (admin/cajero) |

---

## 🔑 Usuarios por defecto

| Usuario | Contraseña | Rol |
|---------|-----------|-----|
| `admin` | `admin123` | Administrador |
| `cajero` | `cajero123` | Cajero |

> ⚠️ Cambia estas contraseñas antes de usar en producción.

---

## 🆕 Cambios recientes

- **CAI:** ahora se puede **editar** un rango CAI ya registrado (antes solo se podía desactivar). El botón "Desactivar" no borra el rango, solo lo deja de usar para numerar facturas nuevas (útil si se registró por error o si la SAR canceló ese rango).
- **Unidades en productos:** el selector de unidad al crear/editar un producto ahora se llena desde "Unidades de Medida" en vez de una lista fija; cualquier unidad que agregues ahí aparecerá automáticamente.
- **Presentación alterna (ej. Caja):** cada producto puede tener, además de su unidad base, una presentación alterna (Caja, Paquete, Docena, etc.) con la cantidad de unidades que contiene. Al facturar, si el cajero elige esa presentación, el precio se calcula automáticamente (precio unitario × cantidad contenida) y el stock se descuenta siempre en unidades individuales (ej. vender 2 Cajas de 24 descuenta 48 del stock). Requiere correr `migracion_presentaciones.sql` (después de `migracion_unidades.sql`) si ya tenías el sistema instalado.

## 🧾 Funcionalidades

- ✅ Nueva factura con lector QR / código de barras por cámara
- ✅ Búsqueda de productos por código, nombre o autocompletado
- ✅ Cálculo automático de ISV (15%), subtotales y total
- ✅ Descuento global por factura
- ✅ Métodos de pago: efectivo, tarjeta, transferencia, crédito
- ✅ Impresión de factura con diseño profesional
- ✅ Anulación de facturas
- ✅ CRUD completo de productos con imagen de código
- ✅ CRUD de clientes con RTN
- ✅ Reportes de ventas por período, producto y método de pago
- ✅ Dashboard con estadísticas del día y mes
- ✅ Diseño responsive (funciona en móvil/tablet)
- ✅ Compatible con PHP 5.6+ y PHP 7/8
