# Smart Booking Manager

[Español](#español) · [English](#english)

![CI](https://github.com/lmilo/smart-booking-manager/actions/workflows/ci.yml/badge.svg)
![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

## Español

Plugin de WordPress para reservas de citas: servicios, profesionales, sedes, horarios, bloqueos, correos, enlace de WhatsApp (manual o con WhatsApp Cloud API) y webhooks firmados.

**Requisitos:** WordPress 6.4 o superior, PHP 7.4 o superior.

### Características

- Servicios con precio, duración, capacidad y descansos; profesionales y sedes opcionales.
- Horarios globales o por servicio, profesional o sede; bloqueos de día completo o por franja.
- Formulario de reserva por shortcode, en tres pasos, con motor de disponibilidad por lotes.
- Confirmación y cancelación con enlaces firmados; reprogramación y recuperación de reservas por correo y teléfono.
- Correos editables (HTML y texto plano), recordatorios con WP-Cron y diagnóstico de entregabilidad.
- WhatsApp: botón manual con mensaje prellenado (`wa.me`) o envío automático con Meta WhatsApp Cloud API.
- Webhooks firmados para n8n, Make, Zapier y similares.

### Uso

1. Copia la carpeta en `wp-content/plugins/` (o sube el ZIP) y activa el plugin.
2. Crea un servicio y define los horarios en **Smart Booking > Horarios**.
3. Configura correo y WhatsApp en **Smart Booking > Configuración**.
4. Usa la página **Reservar cita** creada al activar, o inserta `[smart_booking]`.

Shortcodes: `[smart_booking]`, `[smart_booking service="ID"]`, `[smart_booking staff="ID"]`, `[smart_booking location="ID"]`, `[smart_booking_button text="Reservar" service="ID"]`, `[smart_booking_manage]`.

![Reserva confirmada con enlace de WhatsApp](docs/screenshots/reserva-confirmada.png)
![Panel de reservas](docs/screenshots/admin-reservas.png)

### Desarrollo

```bash
composer install
composer lint     # PHPCS con WordPress Coding Standards
composer test     # PHPUnit: lógica de disponibilidad
```

Entorno local (WordPress + MariaDB, solo en `127.0.0.1:8150`; la base de datos no publica puertos):

```bash
docker compose -f dev/docker-compose.yml up -d
```

Luego instala WordPress en <http://127.0.0.1:8150> y activa el plugin. La red del compose usa una subred fija (`10.250.150.0/24`); cámbiala en `dev/docker-compose.yml` si choca con otra.

Más documentación en [`docs/`](docs/).

### Licencia

GPL-2.0-or-later. Ver [LICENSE](LICENSE).

## English

WordPress plugin for appointment booking: services, staff, locations, schedules, time-off blocks, emails, a WhatsApp link (manual or via WhatsApp Cloud API) and signed webhooks.

**Requirements:** WordPress 6.4+, PHP 7.4+.

### Features

- Services with price, duration, capacity and buffers; optional staff and locations.
- Global or per-service/staff/location schedules; full-day or time-range blocks.
- Three-step booking form via shortcode, backed by a batched availability engine.
- Signed confirm/cancel links; rescheduling and booking recovery by email and phone.
- Editable emails (HTML and plain text), WP-Cron reminders and a deliverability diagnostic.
- WhatsApp: manual button with a prefilled message (`wa.me`) or automatic sending through Meta WhatsApp Cloud API.
- Signed webhooks for n8n, Make, Zapier and similar tools.

Note: the admin interface and default texts are in Spanish; the strings use the `smart-booking-manager` text domain.

### Usage

1. Copy the folder into `wp-content/plugins/` (or upload the ZIP) and activate it.
2. Create a service and set opening hours under **Smart Booking > Horarios**.
3. Configure email and WhatsApp under **Smart Booking > Configuración**.
4. Use the **Reservar cita** page created on activation, or add `[smart_booking]`.

### Development

```bash
composer install
composer lint     # PHPCS with WordPress Coding Standards
composer test     # PHPUnit: availability logic
docker compose -f dev/docker-compose.yml up -d   # WordPress + MariaDB on 127.0.0.1:8150
```

The compose network uses a fixed subnet (`10.250.150.0/24`); change it in `dev/docker-compose.yml` if it clashes with another network.

### License

GPL-2.0-or-later. See [LICENSE](LICENSE).
