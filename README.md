# ArkadeKeys · Proyecto final (TP12)

Tienda de videojuegos físicos y digitales (los códigos de activación son inventados). Un solo sistema con:

- **Acceso y roles** (Administrador, Vendedor, Cliente, más la vista de Invitado antes de ingresar), con contraseñas en bcrypt, CSRF, sesión con tiempo de inactividad y límite de intentos.
- **Panel dinámico** con métricas y gráficos calculados desde MySQL, filtros, paginación, reportes y exportación a CSV.
- **Tiempo real** con WebSocket (Ratchet): avisos de pedidos, códigos y stock, chat y presencia en línea.

## Estructura

```
app/            lógica en PHP (sesión, permisos, pedidos, notificaciones, consultas)
config/         entorno (.env) y conexión a la base
includes/       header, sidebar y footer comunes
public/         lo único que sirve el servidor web (páginas, assets, panel/, mensajes/)
vendor/         dependencias de Composer (no se sube a GitHub)
docker/         configuración de Apache y arranque para Render
ratchet-server.php   servidor WebSocket
base_datos.sql  tablas y datos de ejemplo
.env.example    plantilla de variables de entorno
```

## Probarlo en tu computadora

Requisitos: PHP 8.1 o más (con `pdo_mysql`), MySQL/MariaDB y Composer.

1. Crear la base e importar los datos:
   ```
   mysql -u root -e "CREATE DATABASE arkadekeys CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root --default-character-set=utf8mb4 arkadekeys < base_datos.sql
   ```
2. Copiar `.env.example` como `.env` y completar `DB_USER`/`DB_PASS` (en XAMPP: `root` sin contraseña).
3. Instalar dependencias (si no existe la carpeta `vendor/`): `composer install`
4. En una terminal, el servidor WebSocket: `php ratchet-server.php`
5. En otra, el sitio: `php -S localhost:8000 -t public`
6. Abrir <http://localhost:8000>.

## Cuentas de prueba

| Rol | Usuario | Contraseña |
|---|---|---|
| Administrador | `admin` | `Admin#2026` |
| Vendedor | `vendedor` | `Vende#2026` |
| Cliente | `cliente` | `Cliente#2026` |

Para ver los avisos en vivo, abrí dos ventanas distintas (por ejemplo, una normal y una privada): cliente en una y vendedor en la otra. Comprá como cliente y mirá cómo le llega el aviso al vendedor; cobrá el pedido y mirá cómo le llega el código al cliente.

## Publicarlo (GitHub + Render)

Los pasos completos, con los comandos, están en [`docs/GUIA_DEPLOY.md`](docs/GUIA_DEPLOY.md).

## Seguridad en pocas líneas

- Consultas preparadas con PDO en todo el sistema (sin concatenar datos del usuario en el SQL).
- Todo lo que se imprime pasa por `h()` (`htmlspecialchars`); el chat usa `textContent`.
- Formularios con token CSRF; las acciones que cambian datos son siempre `POST`.
- Permisos controlados en el servidor en cada página y cada endpoint; el rol se relee de la base en cada pedido.
- Pase del WebSocket firmado con HMAC y de corta vida; el remitente de cada mensaje sale del pase, no de lo que mande el navegador; se controla el `Origin`.
- Credenciales en variables de entorno: el `.env` está en `.gitignore`.
