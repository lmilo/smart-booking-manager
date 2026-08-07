# Actualización Smart Booking Manager 1.2.0

## Objetivo

Esta versión prioriza el funcionamiento y la velocidad de carga de servicios y horarios. Conserva todas las reservas, servicios, profesionales, sedes, horarios y configuraciones existentes.

## Mejoras principales

- El formulario ya no espera una llamada REST para cargar servicios, profesionales y sedes.
- El motor dejó de consultar la base de datos por cada botón de hora.
- Cada fecha se calcula con tres consultas agrupadas: horarios, bloqueos y reservas.
- Las fechas alternativas se cargan después y no retrasan las horas principales.
- Se añadió caché breve en memoria para evitar recargas repetidas al avanzar y regresar.
- Se añadieron índices de base de datos para búsquedas de disponibilidad y recuperación.
- Los cambios de reservas y horarios invalidan inmediatamente la disponibilidad.
- Los fallos temporales de lectura se reintentan una vez; la creación de una reserva nunca se reintenta automáticamente.

## Actualización desde 1.1.0

1. Realiza una copia de seguridad del sitio y la base de datos.
2. Entra en **WordPress → Plugins → Añadir plugin → Subir plugin**.
3. Selecciona `smart-booking-manager-1.2.0.zip`.
4. Pulsa **Instalar ahora**.
5. Cuando WordPress detecte la versión anterior, elige **Reemplazar el actual con el subido**.
6. No desinstales la versión anterior.
7. Vacía la caché del sitio, servidor y CDN.
8. Abre **Plugins** y confirma la versión **1.2.0**.
9. Abre la página de reservas en una ventana privada y prueba varias fechas.

Al cargar la primera página después de actualizar, el plugin ejecuta `dbDelta` para añadir los índices nuevos sin borrar información.

## Prueba recomendada

- Selecciona un servicio y verifica que aparezca inmediatamente.
- Selecciona una fecha entre lunes y viernes y comprueba que las horas aparezcan sin una espera prolongada.
- Cambia varias veces de fecha rápidamente.
- Avanza al paso de datos, regresa a horarios y verifica que no vuelva a cargar innecesariamente.
- Crea una reserva y confirma que la hora ocupada desaparezca al consultar de nuevo.
