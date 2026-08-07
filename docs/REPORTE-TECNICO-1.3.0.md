# Reporte técnico — Smart Booking Manager 1.3.0

## Problemas corregidos

1. **Reservas aparentemente fallidas o duplicadas por cortes de red**
   - Cada intento del formulario genera una clave única.
   - Si el servidor guardó la reserva pero el navegador no recibió la respuesta, el reintento recupera la misma reserva.

2. **Fallo de tablas o migraciones incompletas**
   - El plugin verifica las cuatro tablas necesarias.
   - Se añadió migración automática y fallback SQL para la columna e índice `request_key`.
   - Se agregó reparación manual desde **Smart Booking → Herramientas**.

3. **Demora al confirmar una reserva**
   - El guardado ya no espera a que terminen SMTP, WhatsApp o webhooks.
   - Las notificaciones se encolan en WP-Cron y se disparan de forma no bloqueante.

4. **Asignación incorrecta de profesional con sede automática**
   - Cuando un servicio tiene una sola sede, esta se resuelve antes de buscar profesional disponible.

5. **Errores de base de datos poco visibles**
   - El detalle técnico de MySQL se registra en el log de PHP.
   - El usuario recibe un mensaje seguro sin exponer información sensible.

## Pruebas realizadas

- `php -l` en todos los archivos PHP.
- `node --check` en el JavaScript del frontend.
- Prueba aislada de creación de reserva.
- Prueba de reintento idempotente sin duplicar filas.
- Prueba de asignación de sede antes del profesional.
- Prueba de una sola notificación encolada por reserva.
- Verificación de estructura e integridad del ZIP final.

## Limitación de la validación

Las pruebas se realizaron sobre el código y un entorno aislado de lógica. Se recomienda completar una reserva de prueba en el WordPress real después de instalar, porque el resultado final también depende de MySQL, permisos del hosting, caché, WP-Cron, SMTP y plugins de seguridad del sitio.
