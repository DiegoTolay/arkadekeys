# Guía para subir el proyecto a GitHub y publicarlo en Render

Esto lo tenés que hacer vos con tus propias cuentas. Tiempo estimado: 30 a 45 minutos la primera vez.

## 0. Qué se necesita

- Cuenta de **GitHub** y **Git** instalado.
- Cuenta de **Render** (render.com, se puede entrar con GitHub).
- Una base **MySQL en internet**. Render no ofrece MySQL gratis (solo PostgreSQL), así que se usa una externa. Opciones con plan gratuito al momento de armar esta guía:
  - **Aiven for MySQL** (plan Free: 1 CPU, 1 GB de RAM y 1 GB de disco; apaga el servicio si no se usa, hay que volver a encenderlo desde su consola).
  - **TiDB Cloud** (compatible con MySQL, tiene plan gratuito).
  Los planes gratuitos cambian: revisá las condiciones actuales en la página de cada servicio.

## 1. Crear la base MySQL e importar los datos

1. Creá el servicio en Aiven (o el que elijas) y esperá a que diga "Running".
2. En la pestaña de conexión copiá: **host, puerto, usuario, contraseña** y el nombre de la base (`defaultdb` en Aiven; podés usar esa o crear `arkadekeys`).
3. Importá los datos desde tu computadora (reemplazá los valores):
   ```
   mysql -h HOST -P PUERTO -u USUARIO -p --ssl-mode=REQUIRED --default-character-set=utf8mb4 NOMBRE_BASE < base_datos.sql
   ```
   Si no tenés cliente `mysql`, podés usar MySQL Workbench o DBeaver con la misma conexión (SSL activado) y ejecutar el archivo `base_datos.sql`.
4. Verificá que existan las tablas `usuarios`, `productos`, `pedidos`, `claves`, `notificaciones` e `intentos_login`.

## 2. Subir el código a GitHub

1. En github.com creá un repositorio nuevo, vacío (sin README), por ejemplo `arkadekeys`.
2. En la carpeta del proyecto:
   ```
   git init
   git add .
   git status
   ```
   **Revisá que en la lista NO aparezcan `.env` ni `vendor/`.** Si aparecen, algo está mal con el `.gitignore`.
   ```
   git commit -m "ArkadeKeys: proyecto final"
   git branch -M main
   git remote add origin https://github.com/TU_USUARIO/arkadekeys.git
   git push -u origin main
   ```
3. Si GitHub pide contraseña, usá un *Personal Access Token* (Settings → Developer settings → Tokens) o iniciá sesión con GitHub Desktop.

## 3. Crear el servicio en Render

1. En Render: **New → Web Service** → conectá tu cuenta de GitHub y elegí el repositorio.
2. Render detecta el `Dockerfile`. Dejá *Language/Runtime: Docker*, y elegí el plan **Free**.
3. En **Environment** cargá estas variables (sin comillas):

   | Variable | Valor |
   |---|---|
   | `DB_HOST` | host de tu MySQL |
   | `DB_PORT` | puerto de tu MySQL |
   | `DB_NAME` | nombre de la base |
   | `DB_USER` | usuario |
   | `DB_PASS` | contraseña |
   | `DB_SSL` | `1` |
   | `APP_SECRETO` | un texto largo y aleatorio (inventalo) |
   | `TRUST_PROXY` | `1` |
   | `APP_URL` | la URL que te da Render, p. ej. `https://arkadekeys.onrender.com` (podés cargarla después del primer despliegue) |

   Alternativa: el archivo `render.yaml` ya describe este servicio (New → Blueprint).
4. **Create Web Service**. El primer despliegue tarda unos minutos (instala PHP, Apache y Composer).
5. Cuando diga "Live", abrí la URL. Entrá con `admin` / `Admin#2026`.

## 4. Verificar el tiempo real

En el panel, arriba a la derecha, debe decir **En vivo** (punto verde). Si dice "Sin conexión":

- Revisá `APP_URL`/dominio: el servidor WebSocket solo acepta conexiones de tu propio dominio.
- Mirá los *Logs* de Render: tienen que aparecer las líneas "Servidor WebSocket listo".

Probá con dos navegadores (uno como cliente, otro como vendedor): comprar, cobrar y chatear.

## 5. Cosas a saber (para la presentación)

- El plan gratuito de Render **se duerme tras 15 minutos sin visitas** y tarda cerca de un minuto en despertar: abrí la página unos minutos antes de presentar.
- Las bases gratuitas pueden apagarse por inactividad: verificá que esté encendida.
- Por qué Docker: Render no tiene entorno PHP nativo. El `Dockerfile` instala PHP + Apache, y Apache reenvía `/ws` al servidor WebSocket que corre en el mismo contenedor.
- Por qué `.env` no se sube: tiene contraseñas. En Render esos valores se cargan en el panel.
- El proyecto no se pudo probar con Docker en el entorno donde se armó (solo se probó con PHP y MariaDB directamente). Si el despliegue falla, copiá el error de los *Logs* y revisalo con tu docente o conmigo.

## 6. Qué entregar

Link del repositorio de GitHub y link de Render (según pida la cartilla), más el informe en PDF.
