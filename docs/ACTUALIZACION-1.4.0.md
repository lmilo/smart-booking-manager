# Smart Booking Manager 1.4.0

## Correos que dejan de caer en spam

Los correos del plugin se enviaban con un encabezado construido a mano y sin versión de texto plano. Esta versión centraliza todo el envío en `SBM_Mailer` y corrige las causas de spam que dependen del plugin.

### Remitente del dominio del sitio

Por defecto el remitente era el correo del administrador, que en la mayoría de instalaciones es una dirección de Gmail o de otro proveedor externo. Enviar un mensaje con `From: alguien@gmail.com` desde el servidor del hosting hace fallar la comprobación DMARC del dominio del remitente, y proveedores como Gmail lo rechazan o lo mandan directo a spam.

Ahora existe la opción **Forzar que el remitente pertenezca al dominio del sitio**, activada por defecto. Cuando el remitente configurado es de otro dominio, el mensaje sale desde `no-reply@tu-dominio` y la dirección original pasa al encabezado `Reply-To`, de modo que las respuestas del cliente siguen llegando a donde el negocio las espera.

Si envías mediante un SMTP que sí está autorizado para ese otro dominio, desactiva la opción.

### Encabezado del remitente correcto

El nombre del remitente se concatenaba sin comillas. Un nombre de negocio con coma, como `Academia de Luz, S.A.S.`, hacía que el servidor de correo interpretara el encabezado como dos direcciones distintas y el mensaje fuera rechazado. El nombre ahora viaja siempre entrecomillado.

### Mensajes multipart

Los correos se enviaban solo como HTML, y ese HTML era el texto plano envuelto en párrafos, sin `<html>`, `<head>` ni charset declarado. Los filtros antispam penalizan ambas cosas.

Ahora cada mensaje viaja como `multipart/alternative`: una versión HTML con documento completo, cabecera con el color y el nombre del negocio y pie de contexto, más una versión en texto plano equivalente.

### Correo para respuestas

Nuevo campo en **Configuración → Correo electrónico**. Se envía como `Reply-To` y por defecto toma el correo que recibe las reservas.

## Comprobación de envío

### La prueba de correo ahora prueba lo real

La herramienta anterior llamaba a `wp_mail()` sin los encabezados del plugin, así que podía dar resultado correcto mientras los correos reales caían en spam. Ahora la prueba usa la misma ruta que las notificaciones: mismo remitente, mismo `Reply-To`, mismo formato multipart. Además queda registrada en **Registros**.

Cuando falla, se muestra el motivo real informado por PHPMailer en lugar de un mensaje genérico.

### Diagnóstico de entregabilidad

**Herramientas** incluye una tabla nueva con lo que se puede verificar desde el servidor:

| Comprobación | Qué informa |
|---|---|
| Remitente efectivo | Dirección desde la que salen los mensajes, y si fue reescrita |
| Dominio del remitente | Si el remitente pertenece al dominio del sitio |
| Transporte | Si hay SMTP configurado o se está usando `mail()` de PHP |
| SPF | Registro `v=spf1` del dominio |
| DMARC | Registro `v=DMARC1` en `_dmarc.tu-dominio` |
| DKIM | No verificable desde WordPress; depende del selector del proveedor |

## Registro de fallos con motivo

El registro guardaba `wp_mail=true` o `wp_mail=false`, sin información útil para diagnosticar. Ahora cada línea incluye remitente, destinatario y, cuando falla, el error concreto devuelto por el servidor de correo.

## Lo que esta versión no resuelve

Los cambios anteriores cubren la parte del problema que depende del plugin. La entregabilidad depende sobre todo de la configuración del dominio y del transporte:

1. **Usar SMTP autenticado.** Sin él, WordPress usa `mail()` de PHP y envía desde el servidor web sin autenticación. Es la causa más frecuente de spam.
2. **Publicar SPF** en el DNS del dominio, autorizando al proveedor de envío.
3. **Activar DKIM** en el panel del proveedor y publicar el registro que indique.
4. **Publicar DMARC**, empezando por `v=DMARC1; p=none; rua=mailto:tu@correo` para observar antes de endurecer.

El diagnóstico de Herramientas indica cuáles de estos puntos faltan.

## Varios destinatarios para el aviso de reserva

El campo **Correos que reciben las reservas** acepta ahora una lista separada por comas. También se admiten punto y coma o espacios, porque las direcciones se suelen pegar desde otro sitio. Las repetidas se descartan.

Cada destinatario recibe **su propio mensaje**, no una copia con todas las direcciones visibles. Así un fallo en una dirección no impide la entrega a las demás, y **Registros** guarda una línea por destinatario con su resultado.

Como `Reply-To` debe ser una única dirección, se usa la del campo **Correo para respuestas**; si está vacío, la primera de la lista.

Al guardar, las direcciones mal escritas se descartan con un aviso que las nombra, en lugar de desaparecer en silencio. Si no queda ninguna válida se muestra un error, porque en ese caso nadie recibiría el aviso de reserva nueva. El diagnóstico de Herramientas incluye la misma comprobación.

## Sedes y profesionales que aplican a cada servicio

Las cajas **Sedes permitidas** y **Profesionales permitidos** funcionan con una regla implícita: sin selección se permiten todos los elementos activos. El efecto secundario es que, al crear una sede nueva, esta desaparece en silencio de todos los servicios que ya tenían una selección concreta, sin ningún aviso.

Ahora cada caja indica la cobertura real:

| Situación | Aviso |
|---|---|
| Ninguna marcada | Se permiten todas, incluidas las que se creen después |
| Algunas marcadas | Aplican N de M; las no marcadas no aparecen en el formulario |
| Todas marcadas | Aplican las M de hoy; una nueva no se incluirá hasta marcarla |

Los dos últimos casos se destacan en ámbar. El aviso se recalcula al instante al marcar casillas o usar **Seleccionar todas** y **Limpiar**, sin esperar a guardar.

## Limpieza de la caché del formulario

La clave del caché del formulario público combina la versión de datos con la fecha, pero la rutina de limpieza solo borraba `sbm_frontend_config_<versión>`, sin la fecha, de modo que nunca acertaba con ninguna entrada real.

No afectaba a lo que veía el visitante, porque la versión forma parte de la clave y basta con subirla para que nadie vuelva a leer la entrada anterior. Sí dejaba entradas huérfanas acumulándose en `wp_options`. La limpieza ahora borra la clave correcta y barre los restos de días anteriores. Cuando hay caché de objetos externa el barrido se omite, porque esas claves no viven en la base de datos.

## Compatibilidad

No hay cambios de esquema en la base de datos. Las plantillas de correo, las reservas y el resto de la configuración se conservan. Las dos opciones nuevas toman valores por defecto seguros al actualizar.
