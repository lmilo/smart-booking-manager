# Pruebas de Smart Booking Manager 1.3.0

## Verificaciones automatizadas realizadas

- Validación sintáctica de todos los archivos PHP con `php -l`.
- Validación sintáctica de JavaScript con `node --check`.
- Comprobación de que la versión del encabezado y la constante interna coinciden.
- Comprobación de integridad del ZIP mediante `unzip -t`.
- Prueba aislada del motor de disponibilidad con horario 09:00–18:00, servicio de 60 minutos y una reserva existente.
- Verificación de que el motor nuevo genera las horas correctas usando tres consultas SQL agrupadas.
- Comparación controlada con el motor 1.1.0: 68 consultas frente a 3 para el mismo día de prueba.
- Verificación de que la asignación automática conserva el profesional disponible asociado a cada franja.
- Verificación de que las próximas fechas se solicitan en una ruta separada y no bloquean la carga principal.
- Verificación de reintentos GET y reintentos POST únicamente cuando la solicitud incluye clave idempotente.
- Prueba aislada del guardado: una primera solicitud crea la reserva y el reintento devuelve la misma sin duplicarla.
- Verificación de que la sede única se asigna antes de calcular el profesional disponible.
- Verificación de que una reserva idempotente solo encola una notificación.

## Escenarios funcionales cubiertos por código

- El formulario muestra servicios, profesional y sede sin esperar una solicitud REST adicional.
- Cambiar rápidamente de fecha cancela la consulta anterior.
- Una respuesta antigua no puede sobrescribir una selección reciente.
- Volver a una combinación consultada durante los últimos 5 segundos evita una llamada repetida.
- Si una fecha no tiene horas, el mensaje aparece primero y las fechas alternativas se cargan después.
- Crear, reprogramar, confirmar, cancelar o cambiar una reserva invalida la disponibilidad.
- Editar servicios, profesionales, sedes, horarios o bloqueos invalida los datos almacenados.
- Toda hora se vuelve a validar al guardar para evitar dobles reservas.
- Una respuesta perdida puede reintentarse sin crear una segunda fila.
- La herramienta de reparación valida tablas, columnas e índice único de solicitudes.

## Verificaciones que deben realizarse en WordPress real

- Probar con el plugin de caché y CDN concretos del sitio.
- Medir la ruta REST `/smart-booking/v1/slots` en el alojamiento real.
- Probar varias reservas simultáneas desde dos navegadores.
- Confirmar zona horaria, correo SMTP y WhatsApp.
- Revisar funcionamiento en móvil, Safari, Chrome y Firefox.
