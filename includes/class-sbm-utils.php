<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_Utils {
    private static $settings_cache = null;
    private static $availability_version_cache = null;
    private static $data_version_cache = null;

    public static function settings() {
        if ( null !== self::$settings_cache ) { return self::$settings_cache; }
        $defaults = array(
            'business_name'       => get_bloginfo( 'name' ),
            'admin_email'         => get_option( 'admin_email' ),
            'sender_name'         => get_bloginfo( 'name' ),
            'sender_email'        => get_option( 'admin_email' ),
            'timezone'            => wp_timezone_string() ?: 'UTC',
            'currency'            => 'USD',
            'currency_position'   => 'before',
            'rate_limit_per_hour'  => 20,
            'primary_color'       => '#2563eb',
            'secondary_color'     => '#0f172a',
            'booking_status'      => 'confirmed',
            'min_notice_hours'    => 2,
            'max_days_ahead'      => 90,
            'slot_interval'       => 15,
            'cancel_limit_hours'  => 4,
            'reschedule_limit_hours' => 4,
            'email_enabled'       => 1,
            'sender_force_site_domain' => 1,
            'reply_to_email'      => get_option( 'admin_email' ),
            'whatsapp_mode'       => 'manual',
            'whatsapp_number'     => '',
            'wa_phone_number_id'  => '',
            'wa_access_token'     => '',
            'wa_template_name'    => '',
            'wa_template_language'=> 'es',
            'wa_graph_version'     => 'v26.0',
            'wa_template_params'   => 'customer_name,service,date,time',
            'webhook_url'         => '',
            'webhook_secret'      => '',
            'reminder_24h'        => 1,
            'reminder_2h'         => 0,
            'booking_page_id'     => 0,
            'manage_page_id'      => 0,
            'delete_data_uninstall' => 0,
            'email_new_subject'   => 'Reserva recibida: {{service}}',
            'email_new_body'      => "Hola {{customer_name}},\n\nTu reserva ha sido registrada.\n\nServicio: {{service}}\nFecha: {{date}}\nHora: {{time}}\nProfesional: {{staff}}\nSede: {{location}}\nPrecio: {{price}}\nEstado: {{status}}\n\nGestiona tu reserva: {{manage_url}}",
            'email_admin_subject' => 'Nueva reserva de {{customer_name}}',
            'email_admin_body'    => "Nueva reserva:\n\nCliente: {{customer_name}}\nCorreo: {{customer_email}}\nTeléfono: {{customer_phone}}\nServicio: {{service}}\nFecha: {{date}} {{time}}\nProfesional: {{staff}}\nSede: {{location}}\nPrecio: {{price}}",
            'email_confirmed_subject' => 'Reserva confirmada: {{service}}',
            'email_confirmed_body' => "Hola {{customer_name}},\n\nTu reserva ha sido confirmada para el {{date}} a las {{time}}.\n\nGestiona tu reserva: {{manage_url}}",
            'email_cancelled_subject' => 'Reserva cancelada: {{service}}',
            'email_cancelled_body' => "Hola {{customer_name}},\n\nTu reserva del {{date}} a las {{time}} ha sido cancelada.",
            'email_reminder_subject' => 'Recordatorio de tu cita: {{service}}',
            'email_reminder_body' => "Hola {{customer_name}},\n\nTe recordamos tu cita de {{service}} el {{date}} a las {{time}}.\n\nGestiona tu reserva: {{manage_url}}",
            'email_recovery_subject' => 'Acceso a tu reserva: {{service}}',
            'email_recovery_body' => "Hola {{customer_name}},\n\nSolicitaste recuperar el acceso a tu reserva.\n\nServicio: {{service}}\nFecha: {{date}}\nHora: {{time}}\nEstado: {{status}}\n\nGestiona tu reserva: {{manage_url}}\n\nSi no realizaste esta solicitud, puedes ignorar este correo.",
            'wa_message'          => 'Hola {{customer_name}}. Tu reserva de {{service}} quedó registrada para el {{date}} a las {{time}}. Gestiona tu cita: {{manage_url}}',
        );
        self::$settings_cache = wp_parse_args( get_option( 'sbm_settings', array() ), $defaults );
        return self::$settings_cache;
    }

    public static function update_settings( $new ) {
        $current = self::settings();
        update_option( 'sbm_settings', array_merge( $current, $new ), false );
        self::$settings_cache = null;
        self::bump_data_version();
        self::bump_availability_version();
    }

    public static function data_version() {
        if ( null === self::$data_version_cache ) {
            self::$data_version_cache = max( 1, absint( get_option( 'sbm_data_version', 1 ) ) );
        }
        return self::$data_version_cache;
    }

    public static function availability_version() {
        if ( null === self::$availability_version_cache ) {
            self::$availability_version_cache = max( 1, absint( get_option( 'sbm_availability_version', 1 ) ) );
        }
        return self::$availability_version_cache;
    }

    public static function bump_data_version() {
        $previous = self::data_version();
        $next = $previous + 1;
        update_option( 'sbm_data_version', $next, false );
        self::$data_version_cache = $next;
        self::purge_config_cache( $previous );
        return $next;
    }

    /**
     * La clave del caché del frontend combina versión y fecha, así que borrar solo
     * 'sbm_frontend_config_<versión>' nunca acertaba. Subir la versión ya basta para
     * que nadie vuelva a leer la entrada anterior, pero sin este barrido las claves
     * de días previos quedaban acumulándose en wp_options.
     */
    private static function purge_config_cache( $version ) {
        delete_transient( 'sbm_frontend_config_' . $version . '_' . ( new DateTimeImmutable( 'today', self::timezone() ) )->format( 'Ymd' ) );

        // Con caché de objetos externa las claves no viven en la base de datos.
        if ( wp_using_ext_object_cache() ) { return; }

        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_sbm_frontend_config_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_sbm_frontend_config_' ) . '%'
        ) );
    }

    public static function bump_availability_version() {
        $next = self::availability_version() + 1;
        update_option( 'sbm_availability_version', $next, false );
        self::$availability_version_cache = $next;
        return $next;
    }

    /**
     * Acepta separación por comas, punto y coma o espacios porque las direcciones
     * se suelen pegar desde otra parte. Descarta inválidas y repetidas.
     *
     * @return string[]
     */
    public static function email_list( $raw ) {
        $out = array();
        foreach ( (array) preg_split( '/[\s,;]+/', (string) $raw ) as $part ) {
            $email = sanitize_email( $part );
            if ( is_email( $email ) && ! in_array( $email, $out, true ) ) { $out[] = $email; }
        }
        return $out;
    }

    /** Direcciones que reciben el aviso de reserva nueva. */
    public static function admin_emails() {
        return self::email_list( self::settings()['admin_email'] );
    }

    public static function table( $suffix ) {
        global $wpdb;
        return $wpdb->prefix . 'sbm_' . $suffix;
    }

    public static function sanitize_phone( $phone ) {
        return preg_replace( '/[^0-9]/', '', (string) $phone );
    }

    public static function money( $amount ) {
        $s = self::settings();
        $value = number_format_i18n( (float) $amount, 2 );
        return 'after' === $s['currency_position'] ? $value . ' ' . $s['currency'] : $s['currency'] . ' ' . $value;
    }

    public static function timezone() {
        $name = (string) self::settings()['timezone'];
        try {
            return new DateTimeZone( $name ?: 'UTC' );
        } catch ( Exception $e ) {
            return wp_timezone();
        }
    }

    public static function now_mysql() {
        return wp_date( 'Y-m-d H:i:s', time(), self::timezone() );
    }

    public static function token() {
        return wp_generate_password( 40, false, false );
    }

    public static function page_url( $key ) {
        $s = self::settings();
        $id = isset( $s[ $key ] ) ? absint( $s[ $key ] ) : 0;
        return $id ? get_permalink( $id ) : home_url( '/' );
    }

    public static function booking_url( $booking, $action = '' ) {
        $args = array( 'sbm_token' => $booking->public_token );
        if ( $action ) {
            $args['sbm_action'] = sanitize_key( $action );
            $args['sbm_sig']    = self::action_signature( $booking->public_token, $action );
        }
        return add_query_arg( $args, self::page_url( 'manage_page_id' ) );
    }

    public static function action_signature( $token, $action ) {
        return hash_hmac( 'sha256', sanitize_text_field( $token ) . '|' . sanitize_key( $action ), wp_salt( 'auth' ) );
    }

    public static function valid_action_signature( $token, $action, $signature ) {
        $expected = self::action_signature( $token, $action );
        return is_string( $signature ) && hash_equals( $expected, sanitize_text_field( $signature ) );
    }

    public static function booking_vars( $booking ) {
        $service  = get_the_title( $booking->service_id );
        $staff    = $booking->staff_id ? get_the_title( $booking->staff_id ) : __( 'Cualquier profesional', 'smart-booking-manager' );
        $location = $booking->location_id ? get_the_title( $booking->location_id ) : __( 'Sin sede', 'smart-booking-manager' );
        $date_obj = date_create( $booking->start_at, self::timezone() );
        $date     = $date_obj ? wp_date( get_option( 'date_format' ), $date_obj->getTimestamp(), self::timezone() ) : $booking->start_at;
        $time     = $date_obj ? wp_date( get_option( 'time_format' ), $date_obj->getTimestamp(), self::timezone() ) : '';
        return array(
            '{{booking_id}}'    => (string) $booking->id,
            '{{customer_name}}' => $booking->customer_name,
            '{{customer_email}}'=> $booking->customer_email,
            '{{customer_phone}}'=> $booking->customer_phone,
            '{{service}}'       => $service,
            '{{staff}}'         => $staff,
            '{{location}}'      => $location,
            '{{date}}'          => $date,
            '{{time}}'          => $time,
            '{{price}}'         => self::money( $booking->total ),
            '{{status}}'        => self::status_label( $booking->status ),
            '{{notes}}'         => (string) $booking->notes,
            '{{manage_url}}'    => self::booking_url( $booking ),
            '{{confirm_url}}'   => self::booking_url( $booking, 'confirm' ),
            '{{cancel_url}}'    => self::booking_url( $booking, 'cancel' ),
            '{{reschedule_url}}'=> self::booking_url( $booking, 'reschedule' ),
            '{{business_name}}' => self::settings()['business_name'],
        );
    }

    public static function render_template( $text, $booking ) {
        return strtr( (string) $text, self::booking_vars( $booking ) );
    }

    public static function status_label( $status ) {
        $labels = array(
            'pending' => __( 'Pendiente', 'smart-booking-manager' ),
            'confirmed' => __( 'Confirmada', 'smart-booking-manager' ),
            'cancelled' => __( 'Cancelada', 'smart-booking-manager' ),
            'completed' => __( 'Completada', 'smart-booking-manager' ),
            'no_show' => __( 'No asistió', 'smart-booking-manager' ),
        );
        return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
    }

    public static function log( $booking_id, $channel, $event, $status, $message = '', $response = '' ) {
        global $wpdb;
        $wpdb->insert(
            self::table( 'logs' ),
            array(
                'booking_id' => absint( $booking_id ), 'channel' => sanitize_key( $channel ),
                'event' => sanitize_key( $event ), 'status' => sanitize_key( $status ),
                'message' => wp_strip_all_tags( $message ), 'response' => is_scalar( $response ) ? (string) $response : wp_json_encode( $response ),
                'created_at' => self::now_mysql(),
            ),
            array( '%d','%s','%s','%s','%s','%s','%s' )
        );
    }
}
