# Actualización Smart Booking Manager 1.1.0

## Qué corrige

- Evita que una respuesta antigua de disponibilidad reemplace una consulta más reciente.
- Cancela automáticamente consultas anteriores cuando el usuario cambia servicio, profesional, sede o fecha.
- Desactiva la caché de las rutas de horarios y añade un parámetro único por consulta.
- Mantiene estable la hora seleccionada mientras no cambien los criterios de la reserva.
- Sugiere hasta tres próximas fechas disponibles cuando el día elegido está lleno o cerrado.
- Excluye la propia reserva al calcular horas durante una reprogramación.
- Selecciona automáticamente profesional o sede cuando solo existe una opción relacionada.
- Permite recuperar hasta diez reservas anteriores mediante el mismo correo y teléfono usados al reservar.
- Conserva en el navegador un acceso a la última reserva, incluso después de cerrarlo.
- Envía un correo de recuperación con un enlace de gestión cuando los datos coinciden.

## Cómo actualizar desde 1.0.0

1. Realiza una copia de seguridad de WordPress y de la base de datos.
2. En WordPress entra en **Plugins > Añadir plugin > Subir plugin**.
3. Selecciona `smart-booking-manager-1.1.0.zip`.
4. WordPress detectará que el plugin ya existe. Pulsa **Reemplazar el actual con el subido**.
5. Confirma que Smart Booking Manager aparece en versión **1.1.0**.
6. Vacía la caché del plugin de caché, del servidor y del CDN, si están activos.
7. Abre la página de reservas en una ventana privada y prueba varias fechas.

No desinstales la versión anterior antes de subir la actualización. La actualización reemplaza los archivos y conserva reservas, servicios, horarios, profesionales, sedes y configuración.

## Prueba recomendada

1. Selecciona un servicio, sede, profesional y fecha.
2. Cambia rápidamente entre dos fechas y confirma que la última fecha elegida es la que permanece visible.
3. Selecciona una hora y espera unos segundos; no debe desaparecer.
4. Crea una reserva de prueba.
5. Cierra el navegador y vuelve a abrir la página **Gestionar reserva**.
6. Usa el correo y teléfono de la reserva para recuperarla.
7. Reprograma la reserva y confirma que la hora actual no bloquea el cálculo.

## Nota sobre las reservas pasadas

Las reservas finalizadas o canceladas pueden consultarse desde el enlace recuperado. Las acciones de cancelar o reprogramar solo se muestran cuando el estado y el límite de tiempo configurado permiten el cambio.
