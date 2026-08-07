# Actualización Smart Booking Manager 1.3.0

## Objetivo

Esta versión refuerza el guardado de reservas, evita duplicados cuando una solicitud se repite por problemas de red y reduce el tiempo de respuesta del formulario.

## Cambios principales

- Guardado idempotente mediante una clave única por intento de reserva.
- Reintento seguro del formulario ante errores temporales de red o servidor.
- Nueva columna `request_key` y migración automática de la tabla de reservas.
- Verificación y reparación automática de las tablas del plugin.
- Herramienta manual en **Smart Booking → Herramientas → Estado de la base de datos**.
- Notificaciones de correo, WhatsApp y webhook procesadas en cola para no bloquear el guardado.
- Corrección de la asignación automática: primero se resuelve la sede y después el profesional.
- Registro del error real de MySQL en el log de PHP cuando una inserción falla.
- Caché del navegador más corta para mostrar horarios actualizados.

## Proceso de actualización

1. Realiza una copia de seguridad de archivos y base de datos.
2. En WordPress, entra en **Plugins → Añadir plugin → Subir plugin**.
3. Selecciona el archivo ZIP de la versión 1.3.0.
4. WordPress detectará que el plugin ya existe; elige **Reemplazar el actual con el subido**.
5. Mantén el plugin activado. La migración se ejecuta automáticamente.
6. Entra en **Smart Booking → Herramientas** y confirma que el estado de la base de datos aparezca como **Correcta**.
7. Limpia la caché de WordPress, del servidor/CDN y del navegador.
8. Crea una reserva de prueba y comprueba que aparece inmediatamente en **Smart Booking → Reservas**.

## Conservación de datos

La actualización no elimina servicios, profesionales, sedes, horarios, excepciones, configuraciones ni reservas anteriores. La nueva columna admite valores nulos para conservar todas las filas existentes.

## Si aparece una alerta de base de datos

Entra en **Smart Booking → Herramientas** y pulsa **Verificar y reparar tablas**. Si la alerta continúa, revisa el registro de errores de PHP/MySQL del hosting; el plugin guardará allí el detalle técnico del fallo.
