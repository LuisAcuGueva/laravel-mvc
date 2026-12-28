# Contrato de la API para la app móvil

La API está en `/api/v1`, bajo la misma dirección del sistema. El detalle de cada ruta está en `openapi.json`
(se puede importar en Postman o Swagger).

## Autenticación

1. `POST /api/v1/auth/login` con `email` y `password` devuelve `access_token` y `refresh_token`.
2. Cada petición lleva los dos: `Authorization: Bearer <access>` y `X-Refresh-Token: <refresh>`.
3. No existe una ruta de renovación. Si el access token caducó (15 min), la misma petición se atiende y
   responde con `X-New-Access-Token` y `X-New-Refresh-Token`.
4. La sesión caduca a los 7 días sin uso y, en todo caso, a los 30 días.

## Reglas que la app debe cumplir

1. Guardar los tokens en Keychain (iOS) o Keystore (Android), nunca en almacenamiento sin cifrar ni en logs.
2. Enviar los dos tokens solo a este dominio y siempre por HTTPS.
3. **Revisar `X-New-*` en todas las respuestas, también en las de error,** y guardar ambos tokens juntos antes
   de la siguiente petición.
4. No sustituir un token por otro más antiguo si las respuestas llegan desordenadas.
5. Ante un 401, borrar los tokens y pedir login. No reintentar en bucle.

Al cambiar la contraseña (`PUT /account/password`), el par nuevo llega en el cuerpo (`data`) y los anteriores
dejan de valer.

## Errores

Todos tienen la misma forma. `errors` solo viene en el 422.

```json
{ "message": "El campo email es obligatorio.", "request_id": "…", "errors": { "email": ["…"] } }
```

Al reportar un fallo, incluir el `request_id`: permite encontrarlo en los registros del servidor.

## Para quien despliega

- **Red móvil inestable:** si la app pierde la respuesta con los tokens nuevos y reintenta pasados 20 s, se
  interpreta como robo y se cierra la sesión. Si ocurre a menudo, subir `JWT_GRACE_SECONDS` a 60; a cambio,
  un token robado sirve durante ese margen.
- Los proxies y registros (nginx, herramienta de errores) no deben guardar `Authorization`, `X-Refresh-Token`
  ni `X-New-*`.
- CORS está cerrado a otros dominios. Las apps nativas no lo necesitan. Para un front web en otro dominio,
  usar `CORS_ALLOWED_ORIGINS`.
- Los cambios incompatibles van en `/api/v2`: las apps instaladas no se actualizan a la vez.
