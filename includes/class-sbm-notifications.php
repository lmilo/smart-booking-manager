<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_Notifications {
    /**
     * Encola las notificaciones para que el guardado de la reserva no dependa
     * de servicios externos lentos (SMTP, WhatsApp o webhooks).
     */
    public static function queue( $event, $booking_id ) {
        $event = sanitize_key( $event );
        $booking_id = absint( $booking_id );
        if ( ! $event || ! $booking_id ) { return false; }

        $args = array( $event, $booking_id );
        if ( wp_next_scheduled( 'sbm_dispatch_booking_event', $args ) ) { return true; }
        $scheduled = wp_schedule_single_event( time(), 'sbm_dispatch_booking_event', $args, true );
        if ( is_wp_error( $scheduled ) || false === $scheduled ) {
            $booking = SBM_REST::booking_by_id( $booking_id );
            try {
                self::dispatch( $event, $booking );
                return true;
            } catch ( Throwable $e ) {
                error_log( '[Smart Booking Manager] Error de notificación: ' . $e->getMessage() );
                return false;
            }
        }
        if ( function_exists( 'spawn_cron' ) && ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) ) {
            spawn_cron( time() );
        }
        return true;
    }

    public static function process_queued_event( $event, $booking_id ) {
        $booking = SBM_REST::booking_by_id( absint( $booking_id ) );
        if ( ! $booking ) { return; }
        try {
            self::dispatch( sanitize_key( $event ), $booking );
        } catch ( Throwable $e ) {
            error_log( '[Smart Booking Manager] Error procesando notificación en cola: ' . $e->getMessage() );
        }
    }
    public static function dispatch( $event, $booking ) {
        if ( ! $booking ) { return; }
        self::email( $event, $booking );
        self::whatsapp( $event, $booking );
        self::webhook( $event, $booking );
        do_action( 'sbm_booking_event', $event, $booking );
    }

    private static function email( $event, $booking ) {
        $s = SBM_Utils::settings();
        if ( empty( $s['email_enabled'] ) ) { return; }
        $map = array(
            'created' => array( 'email_new_subject', 'email_new_body' ),
            'confirmed' => array( 'email_confirmed_subject', 'email_confirmed_body' ),
            'cancelled' => array( 'email_cancelled_subject', 'email_cancelled_body' ),
            'reminder' => array( 'email_reminder_subject', 'email_reminder_body' ),
            'rescheduled' => array( 'email_confirmed_subject', 'email_confirmed_body' ),
        );
        if ( ! isset( $map[ $event ] ) ) { return; }
        $subject = SBM_Utils::render_template( $s[ $map[ $event ][0] ], $booking );
        $body = SBM_Utils::render_template( $s[ $map[ $event ][1] ], $booking );
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        if ( $s['sender_email'] ) { $headers[] = 'From: ' . $s['sender_name'] . ' <' . $s['sender_email'] . '>'; }
        $html = wpautop( make_clickable( esc_html( $body ) ) );
        $ok = wp_mail( $booking->customer_email, $subject, $html, $headers );
        SBM_Utils::log( $booking->id, 'email', $event, $ok ? 'sent' : 'failed', $subject, $ok ? 'wp_mail=true' : 'wp_mail=false' );

        if ( 'created' === $event && is_email( $s['admin_email'] ) ) {
            $admin_subject = SBM_Utils::render_template( $s['email_admin_subject'], $booking );
            $admin_body = wpautop( make_clickable( esc_html( SBM_Utils::render_template( $s['email_admin_body'], $booking ) ) ) );
            $admin_ok = wp_mail( $s['admin_email'], $admin_subject, $admin_body, $headers );
            SBM_Utils::log( $booking->id, 'email_admin', $event, $admin_ok ? 'sent' : 'failed', $admin_subject, $admin_ok ? 'wp_mail=true' : 'wp_mail=false' );
        }
    }

    private static function whatsapp( $event, $booking ) {
        $s = SBM_Utils::settings();
        if ( ! in_array( $event, array( 'created', 'confirmed', 'rescheduled', 'reminder' ), true ) ) { return; }
        if ( 'cloud' !== $s['whatsapp_mode'] ) { return; }
        $phone = SBM_Utils::sanitize_phone( $booking->customer_phone );
        if ( ! $phone || ! $s['wa_phone_number_id'] || ! $s['wa_access_token'] || ! $s['wa_template_name'] ) {
            SBM_Utils::log( $booking->id, 'whatsapp', $event, 'skipped', '', 'Configuración incompleta' );
            return;
        }
        $vars = SBM_Utils::booking_vars( $booking );
        $parameter_names = array_values( array_filter( array_map( 'sanitize_key', preg_split( '/\s*,\s*/', (string) $s['wa_template_params'] ) ) ) );
        $parameters = array();
        foreach ( $parameter_names as $name ) {
            $placeholder = '{{' . $name . '}}';
            if ( isset( $vars[ $placeholder ] ) ) {
                $parameters[] = array( 'type' => 'text', 'text' => (string) $vars[ $placeholder ] );
            }
        }
        $template = array(
            'name' => $s['wa_template_name'],
            'language' => array( 'code' => $s['wa_template_language'] ),
        );
        if ( $parameters ) {
            $template['components'] = array( array( 'type' => 'body', 'parameters' => $parameters ) );
        }
        $payload = array(
            'messaging_product' => 'whatsapp', 'to' => $phone, 'type' => 'template',
            'template' => $template,
        );
        $graph_version = preg_match( '/^v\d+\.\d+$/', (string) $s['wa_graph_version'] ) ? $s['wa_graph_version'] : 'v26.0';
        $response = wp_remote_post( 'https://graph.facebook.com/' . rawurlencode( $graph_version ) . '/' . rawurlencode( $s['wa_phone_number_id'] ) . '/messages', array(
            'timeout' => 10,
            'headers' => array( 'Authorization' => 'Bearer ' . $s['wa_access_token'], 'Content-Type' => 'application/json' ),
            'body' => wp_json_encode( $payload ),
        ) );
        $failed = is_wp_error( $response );
        $code = $failed ? 0 : wp_remote_retrieve_response_code( $response );
        $body = $failed ? $response->get_error_message() : wp_remote_retrieve_body( $response );
        SBM_Utils::log( $booking->id, 'whatsapp', $event, ( $code >= 200 && $code < 300 ) ? 'sent' : 'failed', wp_json_encode( $payload ), $body );
    }

    private static function webhook( $event, $booking ) {
        $s = SBM_Utils::settings();
        if ( empty( $s['webhook_url'] ) ) { return; }
        $payload = array(
            'event' => 'booking.' . $event, 'sent_at' => gmdate( 'c' ),
            'booking' => array(
                'id' => (int) $booking->id, 'status' => $booking->status,
                'service_id' => (int) $booking->service_id, 'service' => get_the_title( $booking->service_id ),
                'staff_id' => (int) $booking->staff_id, 'staff' => $booking->staff_id ? get_the_title( $booking->staff_id ) : '',
                'location_id' => (int) $booking->location_id, 'location' => $booking->location_id ? get_the_title( $booking->location_id ) : '',
                'customer' => array( 'name' => $booking->customer_name, 'email' => $booking->customer_email, 'phone' => $booking->customer_phone ),
                'start_at' => $booking->start_at, 'end_at' => $booking->end_at, 'timezone' => $booking->timezone,
                'total' => (float) $booking->total, 'notes' => $booking->notes,
            ),
        );
        $json = wp_json_encode( $payload );
        $headers = array( 'Content-Type' => 'application/json', 'X-SBM-Event' => 'booking.' . $event );
        if ( $s['webhook_secret'] ) { $headers['X-SBM-Signature'] = hash_hmac( 'sha256', $json, $s['webhook_secret'] ); }
        $response = wp_safe_remote_post( esc_url_raw( $s['webhook_url'] ), array( 'timeout' => 10, 'headers' => $headers, 'body' => $json ) );
        $failed = is_wp_error( $response );
        $code = $failed ? 0 : wp_remote_retrieve_response_code( $response );
        SBM_Utils::log( $booking->id, 'webhook', $event, ( $code >= 200 && $code < 300 ) ? 'sent' : 'failed', $json, $failed ? $response->get_error_message() : wp_remote_retrieve_body( $response ) );
    }

    public static function send_recovery_link( $booking ) {
        $s = SBM_Utils::settings();
        if ( ! $booking || empty( $s['email_enabled'] ) || ! is_email( $booking->customer_email ) ) { return false; }
        $subject = SBM_Utils::render_template( $s['email_recovery_subject'], $booking );
        $body = SBM_Utils::render_template( $s['email_recovery_body'], $booking );
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        if ( $s['sender_email'] ) { $headers[] = 'From: ' . $s['sender_name'] . ' <' . $s['sender_email'] . '>'; }
        $html = wpautop( make_clickable( esc_html( $body ) ) );
        $ok = wp_mail( $booking->customer_email, $subject, $html, $headers );
        SBM_Utils::log( $booking->id, 'email', 'recovery', $ok ? 'sent' : 'failed', $subject, $ok ? 'wp_mail=true' : 'wp_mail=false' );
        return $ok;
    }

    public static function process_reminders() {
        global $wpdb;
        $s = SBM_Utils::settings();
        $table = SBM_Utils::table( 'bookings' );
        $now = time();
        if ( ! empty( $s['reminder_24h'] ) ) {
            $from = wp_date( 'Y-m-d H:i:s', $now + 23 * HOUR_IN_SECONDS, SBM_Utils::timezone() );
            $to = wp_date( 'Y-m-d H:i:s', $now + 25 * HOUR_IN_SECONDS, SBM_Utils::timezone() );
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status='confirmed' AND reminder_24h_sent=0 AND start_at BETWEEN %s AND %s", $from, $to ) );
            foreach ( $rows as $booking ) { self::dispatch( 'reminder', $booking ); $wpdb->update( $table, array( 'reminder_24h_sent' => 1 ), array( 'id' => $booking->id ), array( '%d' ), array( '%d' ) ); }
        }
        if ( ! empty( $s['reminder_2h'] ) ) {
            $from = wp_date( 'Y-m-d H:i:s', $now + 90 * MINUTE_IN_SECONDS, SBM_Utils::timezone() );
            $to = wp_date( 'Y-m-d H:i:s', $now + 150 * MINUTE_IN_SECONDS, SBM_Utils::timezone() );
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status='confirmed' AND reminder_2h_sent=0 AND start_at BETWEEN %s AND %s", $from, $to ) );
            foreach ( $rows as $booking ) { self::dispatch( 'reminder', $booking ); $wpdb->update( $table, array( 'reminder_2h_sent' => 1 ), array( 'id' => $booking->id ), array( '%d' ), array( '%d' ) ); }
        }
    }
}
