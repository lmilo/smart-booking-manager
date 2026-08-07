# Instalación de Smart Booking Manager 1.3.0

## Requisitos

- WordPress 6.4 o superior.
- PHP 7.4 o superior. Recomendado: PHP 8.1–8.3.
- HTTPS activo para producción.
- Envío SMTP configurado si se necesitan correos confiables.
- Para WhatsApp automático: cuenta de Meta Business, número de WhatsApp Business habilitado, plantilla aprobada, Phone Number ID y token permanente.

## Instalación desde WordPress

1. Haz una copia de seguridad del sitio y de la base de datos.
2. Entra a **WordPress → Plugins → Añadir plugin → Subir plugin**.
3. Selecciona `smart-booking-manager-1.3.0.zip`.
4. Pulsa **Instalar ahora** y después **Activar**.
5. El plugin crea automáticamente:
   - Las tablas de reservas, horarios, bloqueos y registros.
   - La página **Reservar cita** con `[smart_booking]`.
   - La página **Gestionar reserva** con `[smart_booking_manage]`.
   - El rol **Gestor de reservas**.
   - Un horario global inicial de lunes a viernes, 09:00–18:00.

## Instalación por SSH o VPS

Desde el directorio donde se encuentre el ZIP:

```bash
cd /ruta/donde/esta/el/zip
unzip smart-booking-manager-1.3.0.zip
sudo cp -R smart-booking-manager /ruta/de/wordpress/wp-content/plugins/
sudo chown -R www-data:www-data /ruta/de/wordpress/wp-content/plugins/smart-booking-manager
```

Actívalo desde el panel de WordPress o, si WP-CLI está instalado:

```bash
cd /ruta/de/wordpress
wp plugin activate smart-booking-manager
```

Ajusta `www-data` si el servidor web utiliza otro usuario.

## Configuración inicial

### 1. Negocio

En **Smart Booking → Configuración** completa:

- Nombre del negocio.
- Correo que recibe nuevas reservas.
- Zona horaria.
- Moneda.
- Colores.
- Estado inicial de las reservas.

### 2. Servicios

En **Smart Booking → Servicios → Añadir nuevo** configura:

- Nombre y descripción.
- Duración en minutos.
- Precio.
- Descanso posterior.
- Capacidad por horario.
- Profesionales y sedes permitidos mediante selectores visuales. No es necesario escribir IDs.
- Estado activo.

El servicio debe quedar **Publicado**.

### 3. Profesionales y sedes

Son opcionales. Puedes trabajar con un solo calendario global sin crearlos.

- **Profesionales:** correo, teléfono, usuario WordPress y enlace de videollamada.
- **Sedes:** dirección, correo, teléfono y mapa.

### 4. Horarios

En **Smart Booking → Horarios** puedes crear:

- Horario global.
- Horario específico de un servicio.
- Horario específico de un profesional.
- Horario específico de una sede.
- Varios intervalos para un mismo día.
- Bloqueos completos o parciales por fecha.

Un horario específico reemplaza al global para esa combinación.

### 5. Formulario público

Usa cualquiera de estos shortcodes:

```text
[smart_booking]
[smart_booking service="123"]
[smart_booking staff="456"]
[smart_booking location="789"]
[smart_booking service="123" staff="456" location="789"]
```

Botón hacia la página de reservas:

```text
[smart_booking_button text="Reservar ahora" service="123"]
```

## Correo electrónico

En **Smart Booking → Configuración → Correo electrónico**:

1. Activa los correos.
2. Define nombre y correo del remitente.
3. Edita asuntos y mensajes.
4. Ejecuta una prueba en **Smart Booking → Herramientas**.

Variables disponibles:

```text
{{customer_name}}
{{customer_email}}
{{customer_phone}}
{{service}}
{{staff}}
{{location}}
{{date}}
{{time}}
{{price}}
{{status}}
{{manage_url}}
{{confirm_url}}
{{cancel_url}}
{{reschedule_url}}
```

Para producción, configura SMTP con el proveedor del sitio. Que WordPress acepte `wp_mail()` no demuestra por sí solo que el correo haya sido entregado.

## WhatsApp manual

Selecciona **Botón con mensaje preparado** y completa:

- Número público con código de país, solo dígitos.
- Mensaje editable.

Al completar la reserva, el cliente verá un botón que abre una conversación con el negocio. El cliente debe pulsar **Enviar**.

## WhatsApp automático con Meta Cloud API

Selecciona **WhatsApp Cloud API** y completa:

- Phone Number ID.
- Token permanente.
- Nombre de plantilla aprobada.
- Idioma de plantilla.

La versión 1.2.0 permite definir el orden de los parámetros desde **Configuración → WhatsApp → Parámetros del cuerpo**.

El valor inicial es:

```text
customer_name,service,date,time
```

Con esa configuración, la plantilla de Meta puede usar cuatro parámetros en el cuerpo:

```text
Hola {{1}}, tu reserva de {{2}} quedó registrada para el {{3}} a las {{4}}.
```

También puedes cambiar el listado para utilizar otras variables disponibles, por ejemplo `business_name`, `price`, `staff`, `location`, `status` o `manage_url`. El orden escrito en WordPress debe coincidir con el orden de la plantilla aprobada.

Los resultados se consultan en **Smart Booking → Registros**.

## Confirmación, cancelación y reprogramación

Los enlaces enviados por correo incluyen una firma HMAC asociada al token privado de la reserva. Al abrir un enlace de confirmar o cancelar, el sistema muestra primero una pantalla de revisión y solo ejecuta el cambio mediante un formulario POST. Esto evita que una previsualización automática del correo cambie el estado de la cita.

La reprogramación valida nuevamente la disponibilidad antes de guardar y utiliza un bloqueo temporal para reducir reservas simultáneas del mismo horario.


## Recuperación de reservas anteriores

La página creada automáticamente con `[smart_booking_manage]` funciona de dos maneras:

- Con el enlace privado de la reserva muestra sus datos y acciones disponibles.
- Sin enlace muestra un formulario para recuperar reservas usando el mismo correo y teléfono registrados.

Si hay varias reservas coincidentes, el cliente puede elegir cuál abrir. Además, el navegador conserva localmente el enlace de la última reserva para volver a acceder después de cerrarlo. La recuperación también intenta enviar por correo el enlace de gestión.

## Disponibilidad y caché

La versión 1.2.0 cancela consultas antiguas cuando el cliente cambia rápidamente de fecha, profesional o sede. Las respuestas de horarios se envían con cabeceras anti-caché y cada consulta utiliza un identificador único. Si una fecha está llena o cerrada, el formulario sugiere próximas fechas disponibles.

Después de actualizar, vacía la caché del sitio, servidor y CDN para retirar los archivos JavaScript de la versión anterior.

## Webhooks para n8n, Make o Zapier

En **Configuración → Automatizaciones** agrega:

- URL del webhook.
- Secreto HMAC opcional.

Eventos enviados:

```text
booking.created
booking.confirmed
booking.cancelled
booking.rescheduled
booking.reminder
```

Encabezados:

```text
Content-Type: application/json
X-SBM-Event: booking.created
X-SBM-Signature: hash HMAC-SHA256 opcional
```

## Recordatorios

Los recordatorios de 24 y 2 horas utilizan WP-Cron y se revisan cada 15 minutos. En sitios con poco tráfico es recomendable ejecutar `wp-cron.php` desde un cron real del servidor.

Ejemplo cada 5 minutos:

```bash
*/5 * * * * curl -fsS https://tu-dominio.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

Antes de usar un cron real, normalmente se define en `wp-config.php`:

```php
define( 'DISABLE_WP_CRON', true );
```

## Actualización del plugin

1. Haz copia de seguridad.
2. Desactiva temporalmente cachés de objetos o página si interfieren con el panel.
3. Sube el nuevo ZIP desde **Plugins → Añadir plugin → Subir plugin**.
4. WordPress pedirá reemplazar la versión instalada.
5. Activa o verifica que siga activo.
6. Abre **Smart Booking → Escritorio**.
7. Prueba una reserva, un correo y el canal de WhatsApp.

Las tablas se actualizan mediante control de versión sin borrar las reservas existentes. Los datos también se conservan al desinstalar, salvo que actives expresamente la opción **Eliminar datos al borrar el plugin**.

## Verificación recomendada

- Crear un servicio de prueba.
- Reservar desde una ventana privada.
- Confirmar que el horario desaparece cuando se alcanza la capacidad.
- Abrir dos ventanas y comprobar que no se creen reservas simultáneas por encima de la capacidad.
- Abrir el enlace de gestión recibido.
- Probar confirmación, cancelación y reprogramación.
- Revisar el correo del cliente y del administrador.
- Revisar **Smart Booking → Registros**.
- Confirmar que el webhook recibió el evento.

## Alcance de la versión 1.3.0

Esta versión incluye el núcleo funcional reutilizable. Todavía no incorpora pagos, sincronización bidireccional con Google Calendar, clases recurrentes, paquetes, cupones, constructor visual de campos, SMS ni widgets nativos de Elementor. La arquitectura y los eventos permiten añadir esos módulos en siguientes versiones sin rehacer el motor de reservas.


## Rendimiento y fiabilidad de la versión 1.3.0

- Los servicios, profesionales y sedes llegan precargados con el formulario.
- El cálculo de un día consulta horarios, bloqueos y reservas una sola vez.
- La búsqueda de próximas fechas se realiza después de mostrar que el día está lleno.
- Las consultas iguales se conservan durante 5 segundos en memoria del navegador para equilibrar velocidad y frescura.
- Toda reserva se valida nuevamente en el servidor antes de guardarse.
- Los reintentos POST usan una clave idempotente para no duplicar reservas.
- Correo, WhatsApp y webhooks se procesan en cola para no retrasar la confirmación visual.
- Las tablas se verifican y pueden repararse desde **Smart Booking → Herramientas**.
- Los cambios en horarios o reservas invalidan la disponibilidad de inmediato.
