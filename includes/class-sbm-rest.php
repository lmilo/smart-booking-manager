<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_REST {
    const NS = 'smart-booking/v1';

    public static function register_routes() {
        register_rest_route( self::NS, '/config', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array( __CLASS__, 'config' ),
            'permission_callback' => '__return_true',
        ) );
        register_rest_route( self::NS, '/slots', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array( __CLASS__, 'slots' ),
            'permission_callback' => '__return_true',
            'args' => array(
                'service_id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
                'date' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
                'staff_id' => array( 'sanitize_callback' => 'absint', 'default' => 0 ),
                'location_id' => array( 'sanitize_callback' => 'absint', 'default' => 0 ),
                'booking_token' => array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ),
            ),
        ) );
        register_rest_route( self::NS, '/next-dates', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array( __CLASS__, 'next_dates' ),
            'permission_callback' => '__return_true',
            'args' => array(
                'service_id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
                'date' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
                'staff_id' => array( 'sanitize_callback' => 'absint', 'default' => 0 ),
                'location_id' => array( 'sanitize_callback' => 'absint', 'default' => 0 ),
                'booking_token' => array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ),
            ),
        ) );
        register_rest_route( self::NS, '/bookings', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array( __CLASS__, 'create_booking' ),
            'permission_callback' => '__return_true',
        ) );
        register_rest_route( self::NS, '/bookings/recover', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array( __CLASS__, 'recover_booking' ),
            'permission_callback' => '__return_true',
        ) );
        register_rest_route( self::NS, '/bookings/(?P<token>[A-Za-z0-9]+)/reschedule', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array( __CLASS__, 'reschedule' ),
            'permission_callback' => '__return_true',
            'args' => array( 'token' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ) ),
        ) );
    }

    private static function no_cache_response( $data, $status = 200 ) {
        $response = new WP_REST_Response( $data, $status );
        $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
        $response->header( 'Pragma', 'no-cache' );
        $response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
        return $response;
    }

    private static function request_data( WP_REST_Request $request ) {
        $data = $request->get_json_params();
        if ( ! is_array( $data ) ) { $data = $request->get_body_params(); }
        return is_array( $data ) ? $data : array();
    }

    private static function normalize_request_key( $value ) {
        $key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value );
        return substr( $key, 0, 64 );
    }

    private static function log_database_error( $context ) {
        global $wpdb;
        $message = $wpdb->last_error ? $wpdb->last_error : 'Error de base de datos sin detalle';
        error_log( '[Smart Booking Manager][' . sanitize_key( $context ) . '] ' . $message );
    }

    public static function config() {
        return self::no_cache_response( self::config_data() );
    }

    public static function config_data() {
        $version = SBM_Utils::data_version();
        $s = SBM_Utils::settings();
        $tz = SBM_Utils::timezone();
        $today = new DateTimeImmutable( 'today', $tz );
        $key = 'sbm_frontend_config_' . $version . '_' . $today->format( 'Ymd' );
        $cached = get_transient( $key );
        if ( is_array( $cached ) ) { return $cached; }

        $data = array(
            'version' => $version,
            'business_name' => $s['business_name'],
            'currency' => $s['currency'],
            'primary_color' => $s['primary_color'],
            'secondary_color' => $s['secondary_color'],
            'min_date' => $today->format( 'Y-m-d' ),
            'max_date' => $today->modify( '+' . absint( $s['max_days_ahead'] ) . ' days' )->format( 'Y-m-d' ),
            'services' => self::items( 'sbm_service' ),
            'staff' => self::items( 'sbm_staff' ),
            'locations' => self::items( 'sbm_location' ),
        );
        set_transient( $key, $data, DAY_IN_SECONDS );
        return $data;
    }

    private static function items( $type ) {
        $output = array();
        $posts = SBM_Entities::public_items( $type );
        if ( $posts ) { update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) ); }

        foreach ( $posts as $post ) {
            $description = wp_trim_words( wp_strip_all_tags( $post->post_excerpt ?: $post->post_content ), 45, '…' );
            $item = array(
                'id' => (int) $post->ID,
                'name' => $post->post_title,
                'description' => $description,
            );
            if ( 'sbm_service' === $type ) {
                $item['duration'] = absint( get_post_meta( $post->ID, '_sbm_duration', true ) ?: 60 );
                $item['price'] = (float) get_post_meta( $post->ID, '_sbm_price', true );
                $item['price_formatted'] = SBM_Utils::money( $item['price'] );
                $item['staff_ids'] = self::csv_ids( get_post_meta( $post->ID, '_sbm_staff_ids', true ) );
                $item['location_ids'] = self::csv_ids( get_post_meta( $post->ID, '_sbm_location_ids', true ) );
            } elseif ( 'sbm_location' === $type ) {
                $item['address'] = get_post_meta( $post->ID, '_sbm_address', true );
            }
            $output[] = $item;
        }
        return $output;
    }

    private static function csv_ids( $value ) {
        if ( ! $value ) { return array(); }
        return array_values( array_filter( array_map( 'absint', preg_split( '/\s*,\s*/', $value ) ) ) );
    }

    public static function slots( WP_REST_Request $request ) {
        $exclude_booking_id = 0;
        $booking_token = sanitize_text_field( $request['booking_token'] );
        if ( $booking_token ) {
            $booking = self::booking_by_token( $booking_token );
            $service_matches = $booking && absint( $booking->service_id ) === absint( $request['service_id'] );
            $staff_matches = $booking && ( ! absint( $request['staff_id'] ) || absint( $booking->staff_id ) === absint( $request['staff_id'] ) );
            $location_matches = $booking && ( ! absint( $request['location_id'] ) || absint( $booking->location_id ) === absint( $request['location_id'] ) );
            if ( $service_matches && $staff_matches && $location_matches ) { $exclude_booking_id = absint( $booking->id ); }
        }

        $started = microtime( true );
        $slots = SBM_Availability::slots( $request['service_id'], $request['date'], $request['staff_id'], $request['location_id'], $exclude_booking_id );
        if ( is_wp_error( $slots ) ) { return $slots; }
        return self::no_cache_response( array(
            'slots' => $slots,
            'suggested_dates' => array(),
            'generated_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
            'availability_version' => SBM_Utils::availability_version(),
        ) );
    }

    public static function next_dates( WP_REST_Request $request ) {
        $exclude_booking_id = 0;
        $booking_token = sanitize_text_field( $request['booking_token'] );
        if ( $booking_token ) {
            $booking = self::booking_by_token( $booking_token );
            if ( $booking && absint( $booking->service_id ) === absint( $request['service_id'] ) ) {
                $exclude_booking_id = absint( $booking->id );
            }
        }
        $dates = SBM_Availability::next_available_dates(
            $request['service_id'],
            $request['date'],
            $request['staff_id'],
            $request['location_id'],
            3,
            14,
            $exclude_booking_id
        );
        return self::no_cache_response( array( 'suggested_dates' => $dates ) );
    }

    private static function rate_limit( $scope = 'booking', $custom_limit = 0 ) {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        $key = 'sbm_rate_' . sanitize_key( $scope ) . '_' . md5( $ip );
        $count = (int) get_transient( $key );
        $limit = $custom_limit ? absint( $custom_limit ) : max( 5, absint( SBM_Utils::settings()['rate_limit_per_hour'] ) );
        if ( $count >= $limit ) { return new WP_Error( 'rate_limit', __( 'Demasiadas solicitudes. Inténtalo más tarde.', 'smart-booking-manager' ), array( 'status' => 429 ) ); }
        set_transient( $key, $count + 1, HOUR_IN_SECONDS );
        return true;
    }

    private static function lock_key( $service_id, $staff_id, $location_id, $start_at ) {
        return 'sbm_lock_' . md5( implode( '|', array( absint( $service_id ), absint( $staff_id ), absint( $location_id ), sanitize_text_field( $start_at ) ) ) );
    }

    private static function acquire_lock( $key ) {
        $now = time();
        $existing = (int) get_option( $key, 0 );
        if ( $existing && ( $now - $existing ) > 30 ) { delete_option( $key ); }
        return add_option( $key, $now, '', false );
    }

    private static function release_lock( $key ) { delete_option( $key ); }

    public static function create_booking( WP_REST_Request $request ) {
        global $wpdb;

        if ( ! SBM_Install::ensure_schema() ) {
            return new WP_Error( 'database_schema_error', __( 'El sistema de reservas necesita reparar su base de datos. Inténtalo nuevamente o avisa al administrador.', 'smart-booking-manager' ), array( 'status' => 503 ) );
        }

        $limited = self::rate_limit( 'booking' );
        if ( is_wp_error( $limited ) ) { return $limited; }
        $data = self::request_data( $request );
        if ( ! empty( $data['website'] ) ) { return new WP_Error( 'spam', __( 'Solicitud rechazada.', 'smart-booking-manager' ), array( 'status' => 400 ) ); }

        $service_id = absint( $data['service_id'] ?? 0 );
        $staff_id = absint( $data['staff_id'] ?? 0 );
        $location_id = absint( $data['location_id'] ?? 0 );
        $start_at = sanitize_text_field( $data['start_at'] ?? '' );
        $name = sanitize_text_field( $data['customer_name'] ?? '' );
        $email = sanitize_email( $data['customer_email'] ?? '' );
        $phone = sanitize_text_field( $data['customer_phone'] ?? '' );
        $notes = sanitize_textarea_field( $data['notes'] ?? '' );
        $request_key = self::normalize_request_key( $data['request_key'] ?? '' );

        if ( ! $name || ! is_email( $email ) || ! $phone ) { return new WP_Error( 'missing_fields', __( 'Completa nombre, correo y teléfono.', 'smart-booking-manager' ), array( 'status' => 400 ) ); }
        if ( empty( $data['consent'] ) ) { return new WP_Error( 'consent_required', __( 'Debes aceptar el uso de datos para gestionar la reserva.', 'smart-booking-manager' ), array( 'status' => 400 ) ); }
        if ( 'publish' !== get_post_status( $service_id ) || 'sbm_service' !== get_post_type( $service_id ) ) { return new WP_Error( 'invalid_service', __( 'Servicio no válido.', 'smart-booking-manager' ), array( 'status' => 400 ) ); }
        if ( $staff_id && ( 'publish' !== get_post_status( $staff_id ) || 'sbm_staff' !== get_post_type( $staff_id ) ) ) { return new WP_Error( 'invalid_staff', __( 'Profesional no válido.', 'smart-booking-manager' ), array( 'status' => 400 ) ); }
        if ( $location_id && ( 'publish' !== get_post_status( $location_id ) || 'sbm_location' !== get_post_type( $location_id ) ) ) { return new WP_Error( 'invalid_location', __( 'Sede no válida.', 'smart-booking-manager' ), array( 'status' => 400 ) ); }
        if ( ! self::relationship_allowed( $service_id, $staff_id, '_sbm_staff_ids' ) || ! self::relationship_allowed( $service_id, $location_id, '_sbm_location_ids' ) ) {
            return new WP_Error( 'invalid_relationship', __( 'La combinación seleccionada no está disponible.', 'smart-booking-manager' ), array( 'status' => 400 ) );
        }

        // Recupera de forma segura una reserva ya guardada si el navegador perdió la respuesta.
        if ( $request_key ) {
            $existing = self::booking_by_request_key( $request_key );
            if ( $existing ) {
                if ( absint( $existing->service_id ) === $service_id && strtolower( $existing->customer_email ) === strtolower( $email ) ) {
                    return self::booking_response( $existing, 200, true );
                }
                return new WP_Error( 'request_key_conflict', __( 'La solicitud ya fue utilizada. Recarga el formulario e inténtalo nuevamente.', 'smart-booking-manager' ), array( 'status' => 409 ) );
            }
        }

        // Primero fija la única sede permitida para que la asignación automática de profesional sea exacta.
        if ( ! $location_id ) {
            $allowed_locations = self::csv_ids( get_post_meta( $service_id, '_sbm_location_ids', true ) );
            if ( 1 === count( $allowed_locations ) ) { $location_id = absint( $allowed_locations[0] ); }
        }

        if ( ! $staff_id ) {
            $has_staff = ! empty( SBM_Entities::public_items( 'sbm_staff' ) );
            $staff_id = self::assign_staff( $service_id, $start_at, $location_id );
            if ( $has_staff && ! $staff_id ) { return new WP_Error( 'staff_unavailable', __( 'No hay un profesional disponible para ese horario.', 'smart-booking-manager' ), array( 'status' => 409 ) ); }
        }

        $lock_key = self::lock_key( $service_id, $staff_id, $location_id, $start_at );
        if ( ! self::acquire_lock( $lock_key ) ) {
            if ( $request_key ) {
                $existing = self::booking_by_request_key( $request_key );
                if ( $existing && absint( $existing->service_id ) === $service_id && strtolower( $existing->customer_email ) === strtolower( $email ) ) {
                    return self::booking_response( $existing, 200, true );
                }
            }
            return new WP_Error( 'booking_in_progress', __( 'Ese horario se está reservando en este momento. Actualiza la disponibilidad e inténtalo nuevamente.', 'smart-booking-manager' ), array( 'status' => 409 ) );
        }

        try {
            if ( $request_key ) {
                $existing = self::booking_by_request_key( $request_key );
                if ( $existing ) { return self::booking_response( $existing, 200, true ); }
            }

            $slot = SBM_Availability::validate_slot( $service_id, $start_at, $staff_id, $location_id );
            if ( is_wp_error( $slot ) ) { return $slot; }

            $settings = SBM_Utils::settings();
            $status = in_array( $settings['booking_status'], array( 'pending', 'confirmed' ), true ) ? $settings['booking_status'] : 'confirmed';
            $price = (float) get_post_meta( $service_id, '_sbm_price', true );
            $now = SBM_Utils::now_mysql();
            $inserted = $wpdb->insert( SBM_Utils::table( 'bookings' ), array(
                'service_id' => $service_id,
                'staff_id' => $staff_id,
                'location_id' => $location_id,
                'customer_name' => $name,
                'customer_email' => $email,
                'customer_phone' => $phone,
                'start_at' => $slot['value'],
                'end_at' => $slot['end'],
                'timezone' => $settings['timezone'],
                'status' => $status,
                'total' => $price,
                'notes' => $notes,
                'custom_data' => wp_json_encode( array() ),
                'public_token' => SBM_Utils::token(),
                'request_key' => $request_key ?: null,
                'source' => 'website',
                'created_at' => $now,
                'updated_at' => $now,
            ), array( '%d','%d','%d','%s','%s','%s','%s','%s','%s','%s','%f','%s','%s','%s','%s','%s','%s','%s' ) );

            if ( ! $inserted ) {
                if ( $request_key ) {
                    $existing = self::booking_by_request_key( $request_key );
                    if ( $existing && absint( $existing->service_id ) === $service_id && strtolower( $existing->customer_email ) === strtolower( $email ) ) {
                        return self::booking_response( $existing, 200, true );
                    }
                }
                self::log_database_error( 'create_booking' );
                return new WP_Error( 'database_error', __( 'No se pudo guardar la reserva. El error quedó registrado para revisión.', 'smart-booking-manager' ), array( 'status' => 500 ) );
            }

            $booking_id = absint( $wpdb->insert_id );
            $booking = self::booking_by_id( $booking_id );
            if ( ! $booking ) {
                self::log_database_error( 'booking_readback' );
                return new WP_Error( 'database_read_error', __( 'La reserva fue procesada, pero no pudo verificarse. Busca la reserva con tu correo y teléfono antes de volver a intentarlo.', 'smart-booking-manager' ), array( 'status' => 500 ) );
            }

            SBM_Utils::bump_availability_version();
            SBM_Notifications::queue( 'created', $booking_id );
            if ( 'confirmed' === $status ) {
                try {
                    do_action( 'sbm_booking_confirmed', $booking );
                } catch ( Throwable $e ) {
                    error_log( '[Smart Booking Manager][booking_confirmed_hook] ' . $e->getMessage() );
                }
            }
            return self::booking_response( $booking, 201, false );
        } finally {
            self::release_lock( $lock_key );
        }
    }

    private static function booking_response( $booking, $status = 200, $idempotent = false ) {
        return self::no_cache_response( array(
            'success' => true,
            'message' => $idempotent ? __( 'La reserva ya había sido registrada correctamente.', 'smart-booking-manager' ) : __( 'Reserva creada correctamente.', 'smart-booking-manager' ),
            'booking_id' => (int) $booking->id,
            'status' => $booking->status,
            'manage_url' => SBM_Utils::booking_url( $booking ),
            'whatsapp_url' => self::manual_whatsapp_url( $booking ),
            'idempotent' => (bool) $idempotent,
        ), $status );
    }

    public static function recover_booking( WP_REST_Request $request ) {
        global $wpdb;
        $limited = self::rate_limit( 'recovery', 8 );
        if ( is_wp_error( $limited ) ) { return $limited; }
        $data = self::request_data( $request );
        $email = sanitize_email( $data['customer_email'] ?? '' );
        $phone = SBM_Utils::sanitize_phone( $data['customer_phone'] ?? '' );
        if ( ! is_email( $email ) || strlen( $phone ) < 7 ) {
            return new WP_Error( 'invalid_recovery_data', __( 'Escribe el mismo correo y teléfono utilizados en la reserva.', 'smart-booking-manager' ), array( 'status' => 400 ) );
        }

        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT * FROM ' . SBM_Utils::table( 'bookings' ) . ' WHERE customer_email=%s ORDER BY start_at DESC, id DESC LIMIT 30',
            $email
        ) );
        $matches = array();
        foreach ( $rows as $candidate ) {
            if ( hash_equals( $phone, SBM_Utils::sanitize_phone( $candidate->customer_phone ) ) ) {
                $vars = SBM_Utils::booking_vars( $candidate );
                $matches[] = array(
                    'id' => absint( $candidate->id ),
                    'service' => $vars['{{service}}'],
                    'date' => $vars['{{date}}'],
                    'time' => $vars['{{time}}'],
                    'status' => $vars['{{status}}'],
                    'manage_url' => SBM_Utils::booking_url( $candidate ),
                );
                if ( count( $matches ) >= 10 ) { break; }
            }
        }

        $message = __( 'Si los datos coinciden con una reserva, podrás abrirla y también recibirás un enlace por correo.', 'smart-booking-manager' );
        if ( empty( $matches ) ) { return self::no_cache_response( array( 'success' => true, 'message' => $message, 'manage_url' => '', 'bookings' => array() ) ); }

        $first_booking = self::booking_by_id( $matches[0]['id'] );
        SBM_Notifications::send_recovery_link( $first_booking );
        return self::no_cache_response( array(
            'success' => true,
            'message' => $message,
            'manage_url' => 1 === count( $matches ) ? $matches[0]['manage_url'] : '',
            'bookings' => $matches,
        ) );
    }

    private static function assign_staff( $service_id, $start_at, $location_id ) {
        if ( ! is_string( $start_at ) || strlen( $start_at ) < 10 ) { return 0; }
        $slots = SBM_Availability::slots( $service_id, substr( $start_at, 0, 10 ), 0, $location_id );
        if ( is_wp_error( $slots ) ) { return 0; }
        foreach ( $slots as $slot ) {
            if ( $slot['value'] === $start_at && ! empty( $slot['staff_ids'] ) ) {
                return absint( $slot['staff_ids'][0] );
            }
        }
        return 0;
    }

    private static function relationship_allowed( $service_id, $entity_id, $meta_key ) {
        $allowed = self::csv_ids( get_post_meta( $service_id, $meta_key, true ) );
        return empty( $allowed ) || ! $entity_id || in_array( $entity_id, $allowed, true );
    }

    public static function reschedule( WP_REST_Request $request ) {
        global $wpdb;
        $booking = self::booking_by_token( $request['token'] );
        if ( ! $booking || ! in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) { return new WP_Error( 'not_found', __( 'Reserva no encontrada o no editable.', 'smart-booking-manager' ), array( 'status' => 404 ) ); }
        if ( ! self::within_change_window( $booking, 'reschedule_limit_hours' ) ) { return new WP_Error( 'too_late', __( 'Ya no es posible reprogramar esta reserva.', 'smart-booking-manager' ), array( 'status' => 403 ) ); }
        $data = self::request_data( $request );
        $start_at = sanitize_text_field( $data['start_at'] ?? '' );
        $lock_key = self::lock_key( $booking->service_id, $booking->staff_id, $booking->location_id, $start_at );
        if ( ! self::acquire_lock( $lock_key ) ) { return new WP_Error( 'booking_in_progress', __( 'Ese horario se está reservando en este momento. Inténtalo nuevamente.', 'smart-booking-manager' ), array( 'status' => 409 ) ); }
        try {
            $slot = SBM_Availability::validate_slot( $booking->service_id, $start_at, $booking->staff_id, $booking->location_id, $booking->id );
            if ( is_wp_error( $slot ) ) { return $slot; }
            $updated = $wpdb->update( SBM_Utils::table( 'bookings' ), array( 'start_at' => $slot['value'], 'end_at' => $slot['end'], 'updated_at' => SBM_Utils::now_mysql(), 'reminder_24h_sent' => 0, 'reminder_2h_sent' => 0 ), array( 'id' => $booking->id ), array( '%s','%s','%s','%d','%d' ), array( '%d' ) );
            if ( false === $updated ) { return new WP_Error( 'database_error', __( 'No se pudo reprogramar la reserva.', 'smart-booking-manager' ), array( 'status' => 500 ) ); }
            SBM_Utils::bump_availability_version();
            $booking = self::booking_by_id( $booking->id );
            SBM_Notifications::dispatch( 'rescheduled', $booking );
            return self::no_cache_response( array( 'success' => true, 'message' => __( 'Reserva reprogramada.', 'smart-booking-manager' ) ) );
        } finally {
            self::release_lock( $lock_key );
        }
    }

    public static function booking_by_id( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SBM_Utils::table( 'bookings' ) . ' WHERE id=%d', absint( $id ) ) );
    }

    public static function booking_by_request_key( $request_key ) {
        global $wpdb;
        $request_key = self::normalize_request_key( $request_key );
        if ( ! $request_key ) { return null; }
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SBM_Utils::table( 'bookings' ) . ' WHERE request_key=%s LIMIT 1', $request_key ) );
    }

    public static function booking_by_token( $token ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SBM_Utils::table( 'bookings' ) . ' WHERE public_token=%s', sanitize_text_field( $token ) ) );
    }

    public static function within_change_window( $booking, $setting_key ) {
        $s = SBM_Utils::settings();
        $start = date_create( $booking->start_at, SBM_Utils::timezone() );
        if ( ! $start ) { return false; }
        return ( $start->getTimestamp() - time() ) >= absint( $s[ $setting_key ] ) * HOUR_IN_SECONDS;
    }

    public static function manual_whatsapp_url( $booking ) {
        $s = SBM_Utils::settings();
        $number = SBM_Utils::sanitize_phone( $s['whatsapp_number'] );
        if ( ! $number || 'disabled' === $s['whatsapp_mode'] ) { return ''; }
        $message = SBM_Utils::render_template( $s['wa_message'], $booking );
        return 'https://wa.me/' . $number . '?text=' . rawurlencode( $message );
    }
}
