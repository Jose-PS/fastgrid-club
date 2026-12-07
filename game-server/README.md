# acevo-server

Servidor dedicado de Assetto Corsa EVO en Docker. Usa el proyecto comunitario [zino1337/acevo-server](https://github.com/zino1337/acevo-server), que ejecuta el servidor Windows bajo Proton con renderizado por software (sin GPU).

## Dónde corre

VPS compartido con otras webs. El panel del servidor no se publica: solo lo alcanza la web por la red Docker privada `games`, y su API exige token.

La imagen se llama `ghcr.io/jose-ps/proton-game-server` y parte de zino1337/acevo-server.

## Estructura

```
(rutas relativas a game-server/)
deploy/server/docker-compose.override.yml   override del compose upstream (imagen, límites, puertos, red games)
deploy/server/.env.example                  variables del servidor, con marcadores en lugar de secretos
docs/instalacion.md                         cómo se montó
docs/operacion.md                           uso diario, mediciones, pendientes y desinstalación
```

El `.env` real nunca se versiona (`.gitignore`).

## Web

La app Laravel que gestiona el servidor vive en la raíz del repo.
