# Instalación

## En el VPS

```
git clone https://github.com/zino1337/acevo-server.git ~/acevo-server
cp deploy/server/docker-compose.override.yml ~/acevo-server/
cp deploy/server/.env.example ~/acevo-server/.env
chmod 600 ~/acevo-server/.env
```

Editar `.env` con las credenciales reales, incluido `API_TOKEN` (mínimo 32 caracteres; el mismo valor que `SERVER_TOKEN` en la web).

## Override de compose

- `cpus: 1.5`, `mem_limit: 2g`, `memswap_limit: 2.5g`, `restart: unless-stopped`.
- Publica `9700/tcp`, `9700/udp` y `8080/tcp`.
- Imagen `ghcr.io/jose-ps/proton-game-server:${IMAGE_TAG:-latest}`.
- El dashboard (8090) no se publica ni pasa por Caddy: el contenedor se une a la red docker externa `games`, la misma que la web.
- La red se crea una vez en el VPS: `docker network create games`.

## Login de Steam

La cuenta tiene Steam Guard móvil. La aprobación por notificación la bloquea Steam como sospechosa (login desde el datacenter de OVH). El login automático del contenedor siempre pasa la contraseña, por eso vuelve a pedir confirmación móvil y falla (exit code 5).

Solución: `AUTO_UPDATE=false` y descarga manual interactiva.

```
cd ~/acevo-server
docker compose exec -it acevo-server steamcmd
@sSteamCmdForcePlatformType windows
force_install_dir /data/server
login <usuario>
app_update 4564210 validate
quit
```

`login` pide la contraseña y después el código Steam Guard de la app.

Después:

```
docker compose exec -T acevo-server chown -R 1001:1001 /data /root/.local/share/Steam
docker compose down && docker compose up -d
```

App id del servidor dedicado: `4564210`. Unos 435 MB de descarga y 1.1 GB instalado.

## Panel y API

El panel no se publica en internet. La web lo llama por `http://acevo-server:8090` dentro de la red `games`. La API exige la cabecera `Authorization: Bearer <token>`: el token es `API_TOKEN` en el servidor y `SERVER_TOKEN` en la web.

## Puertos de juego

9700 TCP+UDP y 8080 TCP (listado/HTTP) van directos a la IP, sin pasar por Cloudflare. firewalld no necesitó cambios (Docker publica los puertos).
