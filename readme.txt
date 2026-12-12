=== Smart Booking Manager ===
Contributors: lmilo
Tags: booking, appointments, calendar, whatsapp, reservations
Requires at least: 6.4
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sistema universal de reservas para WordPress con servicios, profesionales, sedes, horarios, correo, WhatsApp Cloud API y webhooks.

== Description ==

Smart Booking Manager permite configurar reservas sin editar código:

* Servicios con precio, duración, capacidad y descansos.
* Profesionales y sedes opcionales.
* Horarios globales o específicos.
* Bloqueos de día completo o por franja horaria.
* Formulario responsive mediante shortcode.
* Correos editables al cliente y al administrador.
* WhatsApp manual o automático mediante Meta WhatsApp Cloud API.
* Confirmación y cancelación mediante formularios firmados, además de reprogramación por enlace seguro.
* Recordatorios mediante WP-Cron.
* Webhooks firmados para n8n, Make, Zapier y otros sistemas.
* Exportación de reservas y plantillas reutilizables con remapeo de profesionales, sedes, horarios y bloqueos.
* Recuperación de reservas anteriores mediante correo y teléfono.
* Motor de disponibilidad por lotes, consultas simultáneas controladas y sugerencias de próximas fechas sin bloquear la carga principal.

== Installation ==

1. Sube el ZIP desde Plugins > Añadir plugin > Subir plugin.
2. Activa Smart Booking Manager.
3. Crea al menos un servicio publicado.
4. Configura horarios en Smart Booking > Horarios.
5. Revisa correo, WhatsApp y reglas en Smart Booking > Configuración.
6. Abre la página Reservar cita creada automáticamente o inserta [smart_booking].

== Shortcodes ==

[smart_booking]
[smart_booking service="123"]
[smart_booking staff="456"]
[smart_booking location="789"]
[smart_booking_button text="Reservar ahora" service="123"]

== Changelog ==

= 1.4.0 =
* Todos los correos se envían por una única ruta centralizada, así que la prueba de correo comprueba exactamente lo mismo que reciben los clientes.
* Los mensajes viajan como multipart: versión HTML con estructura completa y versión en texto plano, para reducir la clasificación como spam.
* El nombre del remitente se entrecomilla correctamente; antes una coma en el nombre del negocio rompía el encabezado del mensaje.
* Nueva opción para forzar que el remitente pertenezca al dominio del sitio, evitando los rechazos por DMARC.
* Nuevo campo de correo para respuestas, que se envía como Reply-To.
* El registro de notificaciones guarda el motivo real de un fallo de envío en lugar de un simple verdadero o falso.
* Nuevo diagnóstico de entregabilidad en Herramientas: remitente efectivo, transporte SMTP, SPF y DMARC.
* Los servicios avisan cuántas sedes y profesionales activos aplican realmente, para que una sede nueva no quede fuera del formulario sin que se note.
* Corrige la limpieza de la caché del formulario, que dejaba entradas acumuladas en la base de datos.
* El aviso de reserva nueva admite varios destinatarios separados por comas, cada uno con su propio mensaje y su propia línea en el registro.

= 1.3.2 =
* Los servicios pueden asociarse a varias sedes mediante casillas independientes, sin usar Ctrl/Cmd.
* Añade acciones para seleccionar todas las sedes o limpiar la selección.
* Conserva las asociaciones de sedes y profesionales creadas en versiones anteriores.

= 1.3.1 =
* El precio se oculta en el formulario y en el resumen de la reserva cuando el servicio no tiene importe establecido o su valor es 0.

= 1.3.0 =
* Guardado idempotente para evitar reservas duplicadas o perdidas cuando falla la respuesta de red.
* Reparación automática y diagnóstico de las tablas de reservas.
* Notificaciones en cola para acelerar la confirmación en pantalla.
* Mejor registro de errores de base de datos y validación de solicitudes.
* Optimización de disponibilidad y caché del frontend.

= 1.2.0 =
* Reduce el cálculo de un día completo de decenas de consultas SQL a tres consultas agrupadas.
* Precarga servicios, profesionales y sedes en la página, evitando una solicitud REST inicial.
* Carga las próximas fechas disponibles de forma secundaria para no retrasar las horas del día seleccionado.
* Añade caché breve en memoria para no repetir la misma consulta al avanzar y retroceder.
* Añade índices compuestos para reservas, horarios, bloqueos y recuperación por correo.
* Invalida la disponibilidad inmediatamente al crear, reprogramar, confirmar, cancelar o editar horarios.
* Reintenta una vez las consultas GET ante fallos temporales, sin repetir solicitudes de creación de reservas.

= 1.1.0 =
* Corrige consultas simultáneas que hacían desaparecer horarios seleccionados.
* Evita caché de disponibilidad en navegador, WordPress y CDN.
* Sugiere próximas fechas cuando un día no tiene horas.
* Permite recuperar reservas antiguas mediante correo y teléfono.
* Guarda acceso a la última reserva en el navegador.
* Corrige la reprogramación para que una cita no bloquee su propia franja.


= 1.0.0 =
* Primera versión funcional.
* Servicios, profesionales, sedes, horarios y bloqueos.
* Reservas públicas y gestión administrativa.
* Correo, WhatsApp Cloud API, enlace manual y webhooks.
* Confirmación, cancelación, reprogramación y recordatorios.
* Importación y exportación.
