<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Centraliza el envío de correo del plugin.
 *
 * Todos los mensajes (notificaciones, recuperación y prueba) pasan por send()
 * para que la herramienta de comprobación ejercite exactamente el mismo camino
 * que la producción: mismos encabezados, mismo transporte, mismo cuerpo.
 */
class SBM_Mailer {
    private static $last_error = '';
    private static $alt_body = '';
    private static $hooked = false;

    public static function site_domain() {
        $host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        return preg_replace( '/^www\./', '', $host );
    }

    private static function domain_of( $email ) {
        $at = strrchr( (string) $email, '@' );
        return $at ? strtolower( substr( $at, 1 ) ) : '';
    }

    /**
     * Un From cuyo dominio no es el del sitio falla DMARC cuando se envía desde
     * el servidor web. Se conserva la dirección configurada como Reply-To para
     * que las respuestas sigan llegando a donde el negocio las espera.
     */
    public static function resolve_from() {
        $s = SBM_Utils::settings();
        $configured = is_email( $s['sender_email'] ) ? $s['sender_email'] : '';
        $site       = self::site_domain();
        $fallback   = $site ? 'no-reply@' . $site : '';
        // En entornos locales el host puede no formar una dirección válida.
        if ( ! is_email( $fallback ) ) { $fallback = $configured ?: get_option( 'admin_email' ); }

        if ( ! $configured ) {
            return array( 'email' => $fallback, 'rewritten' => true, 'configured' => '' );
        }
        if ( empty( $s['sender_force_site_domain'] ) ) {
            return array( 'email' => $configured, 'rewritten' => false, 'configured' => $configured );
        }
        if ( self::domain_of( $configured ) === $site ) {
            return array( 'email' => $configured, 'rewritten' => false, 'configured' => $configured );
        }
        return array( 'email' => $fallback, 'rewritten' => true, 'configured' => $configured );
    }

    public static function resolve_reply_to() {
        $s    = SBM_Utils::settings();
        $from = self::resolve_from();
        foreach ( array( $s['reply_to_email'] ?? '', $from['configured'] ) as $candidate ) {
            if ( is_email( $candidate ) ) { return $candidate; }
        }
        // Reply-To debe ser una sola dirección: se usa la primera de la lista.
        $admins = SBM_Utils::admin_emails();
        return $admins ? $admins[0] : '';
    }

    /**
     * Las comas o comillas dentro del nombre rompen el parseo de la lista de
     * direcciones, así que el display name siempre viaja entrecomillado.
     */
    private static function address_header( $label, $name, $email ) {
        $name = trim( str_replace( array( '"', '\\', "\r", "\n" ), '', (string) $name ) );
        return $name
            ? sprintf( '%s: "%s" <%s>', $label, $name, $email )
            : sprintf( '%s: %s', $label, $email );
    }

    private static function plain_text( $body ) {
        $text = wp_strip_all_tags( (string) $body );
        return trim( preg_replace( "/\n{3,}/", "\n\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) ) );
    }

    private static function html_document( $subject, $body ) {
        $s       = SBM_Utils::settings();
        $primary = sanitize_hex_color( $s['primary_color'] ) ?: '#2563eb';
        $content = wpautop( make_clickable( esc_html( $body ) ) );
        $brand   = esc_html( $s['business_name'] );

        return '<!DOCTYPE html><html lang="' . esc_attr( substr( get_locale(), 0, 2 ) ) . '"><head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . esc_html( $subject ) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#f1f5f9;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
            . '<tr><td style="background:' . esc_attr( $primary ) . ';padding:20px 28px;color:#ffffff;font-size:17px;font-weight:600;">' . $brand . '</td></tr>'
            . '<tr><td style="padding:28px;color:#0f172a;font-size:15px;line-height:1.6;">' . $content . '</td></tr>'
            . '<tr><td style="padding:18px 28px;background:#f8fafc;color:#64748b;font-size:12px;line-height:1.5;">'
            . esc_html__( 'Recibes este mensaje porque hay una reserva asociada a tu correo.', 'smart-booking-manager' )
            . '</td></tr></table></td></tr></table></body></html>';
    }

    public static function capture_error( $error ) {
        if ( is_wp_error( $error ) ) {
            $data = $error->get_error_data();
            $extra = is_array( $data ) && ! empty( $data['phpmailer_exception_code'] ) ? ' (code ' . $data['phpmailer_exception_code'] . ')' : '';
            self::$last_error = $error->get_error_message() . $extra;
        }
    }

    /**
     * wp_mail() con Content-Type text/html manda HTML puro. La parte de texto
     * plano hay que inyectarla en PHPMailer para obtener multipart/alternative.
     */
    public static function inject_alt_body( $phpmailer ) {
        if ( self::$alt_body ) { $phpmailer->AltBody = self::$alt_body; }
    }

    private static function hook() {
        if ( self::$hooked ) { return; }
        add_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );
        add_action( 'phpmailer_init', array( __CLASS__, 'inject_alt_body' ) );
        self::$hooked = true;
    }

    private static function unhook() {
        remove_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );
        remove_action( 'phpmailer_init', array( __CLASS__, 'inject_alt_body' ) );
        self::$hooked   = false;
        self::$alt_body = '';
    }

    /**
     * @return array{ok:bool,error:string,from:string,to:string}
     */
    public static function send( $to, $subject, $body ) {
        $s = SBM_Utils::settings();
        $result = array( 'ok' => false, 'error' => '', 'from' => '', 'to' => (string) $to );

        if ( ! is_email( $to ) ) {
            $result['error'] = __( 'Dirección de destino no válida.', 'smart-booking-manager' );
            return $result;
        }

        $from           = self::resolve_from();
        $reply_to       = self::resolve_reply_to();
        $result['from'] = $from['email'];

        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $headers[] = self::address_header( 'From', $s['sender_name'], $from['email'] );
        if ( $reply_to ) { $headers[] = self::address_header( 'Reply-To', $s['sender_name'], $reply_to ); }

        self::$last_error = '';
        self::$alt_body   = self::plain_text( $body );
        self::hook();
        $ok = wp_mail( $to, $subject, self::html_document( $subject, $body ), $headers );
        self::unhook();

        $result['ok']    = (bool) $ok;
        $result['error'] = $ok ? '' : ( self::$last_error ?: __( 'wp_mail() devolvió false sin detallar el motivo.', 'smart-booking-manager' ) );
        return $result;
    }

    /** Texto para la columna «respuesta» del registro de notificaciones. */
    public static function log_response( $result ) {
        $parts = array( 'from=' . $result['from'], 'to=' . $result['to'], 'wp_mail=' . ( $result['ok'] ? 'true' : 'false' ) );
        if ( ! $result['ok'] ) { $parts[] = 'error=' . $result['error']; }
        return implode( ' | ', $parts );
    }

    // ---------------------------------------------------------------- Diagnóstico

    private static function dns_txt( $host ) {
        if ( ! function_exists( 'dns_get_record' ) ) { return null; }
        $records = @dns_get_record( $host, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        if ( ! is_array( $records ) ) { return array(); }
        $out = array();
        foreach ( $records as $record ) {
            if ( ! empty( $record['txt'] ) ) { $out[] = $record['txt']; }
            elseif ( ! empty( $record['entries'] ) ) { $out[] = implode( '', $record['entries'] ); }
        }
        return $out;
    }

    private static function smtp_active() {
        if ( has_filter( 'phpmailer_init' ) ) { return true; }
        return defined( 'WPMS_ON' ) || class_exists( 'WPMailSMTP\\Core' ) || class_exists( 'PostmanOptions' ) || function_exists( 'fluentmail_get_provider' );
    }

    /**
     * Comprobaciones que se pueden resolver desde el servidor. No sustituyen una
     * prueba real de entrega, pero detectan las causas más frecuentes de spam.
     *
     * @return array<int,array{level:string,label:string,detail:string}>
     */
    public static function diagnostics() {
        $s      = SBM_Utils::settings();
        $site   = self::site_domain();
        $from   = self::resolve_from();
        $checks = array();

        $checks[] = array(
            'level'  => 'info',
            'label'  => __( 'Remitente efectivo', 'smart-booking-manager' ),
            'detail' => $from['email'] . ( $from['rewritten'] && $from['configured'] ? sprintf( __( ' (reescrito desde %s por no pertenecer al dominio del sitio)', 'smart-booking-manager' ), $from['configured'] ) : '' ),
        );

        $smtp  = self::smtp_active();
        $label = __( 'Dominio del remitente', 'smart-booking-manager' );
        $configured_domain = self::domain_of( $s['sender_email'] );

        if ( ! $configured_domain || $configured_domain === $site ) {
            $checks[] = array( 'level' => 'ok', 'label' => $label, 'detail' => sprintf( __( 'El remitente pertenece a %s.', 'smart-booking-manager' ), $site ) );
        } elseif ( ! empty( $s['sender_force_site_domain'] ) ) {
            $checks[] = array( 'level' => 'warning', 'label' => $label, 'detail' => sprintf( __( 'El remitente configurado (%1$s) no pertenece a %2$s, así que se reescribe automáticamente antes de enviar. Configura un remitente del dominio del sitio para evitar la reescritura.', 'smart-booking-manager' ), $s['sender_email'], $site ) );
        } elseif ( $smtp ) {
            // Un SMTP autenticado para ese dominio (por ejemplo el de Gmail con esa
            // misma cuenta) firma el mensaje y hace que la diferencia sea correcta.
            $checks[] = array( 'level' => 'info', 'label' => $label, 'detail' => sprintf( __( 'El remitente (%1$s) no pertenece a %2$s y la reescritura está desactivada. Es correcto si tu SMTP está autorizado a enviar como esa dirección; si no lo está, los mensajes fallarán por DMARC.', 'smart-booking-manager' ), $s['sender_email'], $site ) );
        } else {
            $checks[] = array( 'level' => 'error', 'label' => $label, 'detail' => sprintf( __( 'El remitente (%1$s) no pertenece a %2$s, no hay SMTP y la reescritura está desactivada. Proveedores como Gmail rechazarán estos correos por DMARC.', 'smart-booking-manager' ), $s['sender_email'], $site ) );
        }

        $checks[] = $smtp
            ? array( 'level' => 'ok', 'label' => __( 'Transporte', 'smart-booking-manager' ), 'detail' => __( 'Hay un plugin o código que personaliza PHPMailer; probablemente SMTP autenticado.', 'smart-booking-manager' ) )
            : array( 'level' => 'error', 'label' => __( 'Transporte', 'smart-booking-manager' ), 'detail' => __( 'No se detectó SMTP. WordPress usará mail() de PHP, que envía sin autenticación desde el servidor web: es la causa más común de que los correos caigan en spam.', 'smart-booking-manager' ) );

        $spf = self::dns_txt( $site );
        if ( null === $spf ) {
            $checks[] = array( 'level' => 'info', 'label' => 'SPF', 'detail' => __( 'No se pudo consultar el DNS desde este servidor (dns_get_record deshabilitada).', 'smart-booking-manager' ) );
        } else {
            $found = array_filter( $spf, function ( $txt ) { return 0 === stripos( $txt, 'v=spf1' ); } );
            $checks[] = $found
                ? array( 'level' => 'ok', 'label' => 'SPF', 'detail' => reset( $found ) )
                : array( 'level' => 'error', 'label' => 'SPF', 'detail' => sprintf( __( 'No hay registro SPF en %s. Sin él, cualquier receptor puede tratar el correo como no autorizado.', 'smart-booking-manager' ), $site ) );

            $dmarc = self::dns_txt( '_dmarc.' . $site );
            $dmarc_found = array_filter( (array) $dmarc, function ( $txt ) { return 0 === stripos( $txt, 'v=DMARC1' ); } );
            $checks[] = $dmarc_found
                ? array( 'level' => 'ok', 'label' => 'DMARC', 'detail' => reset( $dmarc_found ) )
                : array( 'level' => 'warning', 'label' => 'DMARC', 'detail' => sprintf( __( 'No hay registro DMARC en %s. Se recomienda empezar con v=DMARC1; p=none; rua=mailto:tu@correo.', 'smart-booking-manager' ), $site ) );
        }

        $checks[] = array(
            'level'  => 'info',
            'label'  => 'DKIM',
            'detail' => __( 'No se puede verificar desde WordPress porque depende del selector del proveedor de envío. Confírmalo en el panel de tu servicio SMTP.', 'smart-booking-manager' ),
        );

        $recipients = SBM_Utils::admin_emails();
        $checks[] = $recipients
            ? array( 'level' => 'ok', 'label' => __( 'Avisos de reserva', 'smart-booking-manager' ), 'detail' => sprintf( _n( 'Se envía a %s.', 'Se envía a %s, un mensaje por destinatario.', count( $recipients ), 'smart-booking-manager' ), implode( ', ', $recipients ) ) )
            : array( 'level' => 'error', 'label' => __( 'Avisos de reserva', 'smart-booking-manager' ), 'detail' => __( 'No hay ningún correo válido configurado: nadie recibirá el aviso de reserva nueva.', 'smart-booking-manager' ) );

        if ( empty( $s['email_enabled'] ) ) {
            $checks[] = array( 'level' => 'error', 'label' => __( 'Correos automáticos', 'smart-booking-manager' ), 'detail' => __( 'Están desactivados en la configuración: no se enviará ninguna notificación.', 'smart-booking-manager' ) );
        }

        return $checks;
    }
}
