# intranet_jpl_backend

Backend REST en Symfony 5.2 para la Intranet JPL (`api_intranet`).

## Levantar con Docker (Desarrollo)

### 1. Requisitos previos
- Tener instalado **Docker** y **Docker Compose**.
- Verificar que exista `api_intranet/.env.local` con las credenciales locales (por ejemplo `CORREOS_API_URL` y `CORREOS_API_TOKEN`, este archivo está ignorado por Git).

### 2. Construir y levantar los contenedores
Desde la raíz del repositorio:

```bash
docker compose up -d --build
```

Al iniciar por primera vez, el contenedor `api` realiza automáticamente:
1. Crea `api_intranet/.env` desde `.env.example` si no existe.
2. Instala dependencias con `composer install` dentro del volumen `api_vendor`.
3. Genera el par de llaves JWT en `api_intranet/config/jwt/`.
4. Espera a MariaDB, crea el esquema inicial si la base está vacía, marca las migraciones como aplicadas y ejecuta `app:seed-database` (`AUTO_SEED=true`).

### 3. URLs principales
- **API Base:** `http://localhost:8000`
- **Documentación Swagger (OpenAPI):** `http://localhost:8000/api/doc`
- **Base de datos MariaDB (host):** `127.0.0.1:3307` (`db: intranet`, `user: intranet`, `pass: intranet`)

### 4. Usuarios de prueba (Seed)
| Rol | Correo | Contraseña |
|---|---|---|
| `ROLE_SUPER_ADMIN` | `admin@intranet.com` | `admin` |
| `ROLE_ADMIN` | `jlopez@intranet.com` | `123` |
| `ROLE_LOGISTICS` | `logistica@intranet.com` | `123` |
| `ROLE_SOLICITUDES` | `solicitudes@intranet.com` | `123` |
| `ROLE_USER` | `mgarcia@intranet.com` | `123` |

### 5. Comandos útiles
```bash
# Ver logs del arranque e instalación
docker compose logs -f api

# Sincronizar manualmente solicitudes desde la API de Correos
docker compose exec api php bin/console app:sync-solicitudes

# Ejecutar migraciones pendientes
docker compose exec api php bin/console doctrine:migrations:migrate

# Limpiar caché de Symfony
docker compose exec api php bin/console cache:clear

# Detener los contenedores
docker compose down
```
