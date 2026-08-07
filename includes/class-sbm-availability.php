<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Motor de disponibilidad optimizado.
 *
 * La versión anterior consultaba excepciones y reservas por cada franja horaria.
 * Esta implementación carga horarios, excepciones y reservas una sola vez por día
 * y realiza el cálculo restante en memoria.
 */
class SBM_Availability {
    private static $request_cache = array();

    public static function slots( $service_id, $date, $staff_id = 0, $location_id = 0, $exclude_booking_id = 0 ) {
        $service_id        = absint( $service_id );
        $staff_id          = absint( $staff_id );
        $location_id       = absint( $location_id );
        $exclude_booking_id = absint( $exclude_booking_id );

        if ( ! $service_id || 'sbm_service' !== get_post_type( $service_id ) || 'publish' !== get_post_status( $service_id ) ) {
            return new WP_Error( 'invalid_service', __( 'Servicio no válido.', 'smart-booking-manager' ) );
        }
        if ( ! self::valid_date( $date ) ) {
            return new WP_Error( 'invalid_date', __( 'Fecha no válida.', 'smart-booking-manager' ) );
        }

        $cache_key = md5( implode( '|', array(
            SBM_Utils::availability_version(), $service_id, $date, $staff_id, $location_id, $exclude_booking_id,
        ) ) );

        if ( isset( self::$request_cache[ $cache_key ] ) ) {
            return self::$request_cache[ $cache_key ];
        }

        $cached = wp_cache_get( $cache_key, 'sbm_availability' );
        if ( false !== $cached ) {
            self::$request_cache[ $cache_key ] = $cached;
            return $cached;
        }

        $tz       = SBM_Utils::timezone();
        $day      = DateTimeImmutable::createFromFormat( '!Y-m-d', sanitize_text_field( $date ), $tz );
        $settings = SBM_Utils::settings();
        $today    = new DateTimeImmutable( 'today', $tz );
        $max      = $today->modify( '+' . absint( $settings['max_days_ahead'] ) . ' days' );

        if ( ! $day || $day < $today || $day > $max ) {
            return self::cache_result( $cache_key, array() );
        }

        $candidate_staff = $staff_id
            ? array( $staff_id )
            : self::service_entity_ids( $service_id, '_sbm_staff_ids', 'sbm_staff' );

        // Un negocio sin profesionales configurados sigue pudiendo reservar por servicio.
        if ( empty( $candidate_staff ) ) {
            $candidate_staff = array( 0 );
        }

        $duration = max( 5, absint( get_post_meta( $service_id, '_sbm_duration', true ) ?: 60 ) );
        $buffer   = max( 0, absint( get_post_meta( $service_id, '_sbm_buffer_after', true ) ) );
        $capacity = max( 1, absint( get_post_meta( $service_id, '_sbm_capacity', true ) ?: 1 ) );
        $interval = max( 5, absint( $settings['slot_interval'] ) );
        $notice_at = ( new DateTimeImmutable( 'now', $tz ) )->modify( '+' . absint( $settings['min_notice_hours'] ) . ' hours' )->getTimestamp();

        $context = self::day_context(
            $service_id,
            $date,
            (int) $day->format( 'N' ),
            $candidate_staff,
            $location_id,
            $exclude_booking_id,
            $tz
        );

        $merged = array();

        foreach ( $candidate_staff as $candidate_id ) {
            $ranges = self::ranges_for_staff( $context['schedules'], $service_id, $candidate_id, $location_id );
            if ( empty( $ranges ) ) { continue; }

            $exceptions = self::exceptions_for_staff( $context['exceptions'], $service_id, $candidate_id, $location_id );
            if ( self::has_full_day_block( $exceptions ) ) { continue; }

            $bookings = isset( $context['bookings'][ $candidate_id ] ) ? $context['bookings'][ $candidate_id ] : array();
            $candidate_seen = array();

            foreach ( $ranges as $range ) {
                try {
                    $cursor_dt = new DateTimeImmutable( $date . ' ' . substr( $range->start_time, 0, 8 ), $tz );
                    $end_dt    = new DateTimeImmutable( $date . ' ' . substr( $range->end_time, 0, 8 ), $tz );
                } catch ( Exception $e ) {
                    continue;
                }

                $cursor    = $cursor_dt->getTimestamp();
                $range_end = $end_dt->getTimestamp();

                while ( ( $cursor + ( $duration * MINUTE_IN_SECONDS ) ) <= $range_end ) {
                    $appointment_end = $cursor + ( $duration * MINUTE_IN_SECONDS );
                    $occupied_end    = $appointment_end + ( $buffer * MINUTE_IN_SECONDS );

                    if ( $cursor >= $notice_at && ! self::timestamp_overlaps_block( $cursor, $occupied_end, $exceptions, $date, $tz ) ) {
                        $count = self::overlapping_booking_count( $cursor, $occupied_end, $bookings );
                        if ( $count < $capacity ) {
                            $value = wp_date( 'Y-m-d H:i:s', $cursor, $tz );
                            if ( isset( $candidate_seen[ $value ] ) ) {
                                $cursor += $interval * MINUTE_IN_SECONDS;
                                continue;
                            }
                            $candidate_seen[ $value ] = true;
                            if ( ! isset( $merged[ $value ] ) ) {
                                $merged[ $value ] = array(
                                    'value'     => $value,
                                    'end'       => wp_date( 'Y-m-d H:i:s', $appointment_end, $tz ),
                                    'label'     => wp_date( get_option( 'time_format' ), $cursor, $tz ),
                                    'remaining' => 0,
                                    'staff_ids' => array(),
                                );
                            }
                            $merged[ $value ]['remaining'] += $capacity - $count;
                            if ( $candidate_id && ! in_array( absint( $candidate_id ), $merged[ $value ]['staff_ids'], true ) ) {
                                $merged[ $value ]['staff_ids'][] = absint( $candidate_id );
                            }
                        }
                    }

                    $cursor += $interval * MINUTE_IN_SECONDS;
                }
            }
        }

        ksort( $merged );
        return self::cache_result( $cache_key, array_values( $merged ) );
    }

    public static function next_available_dates( $service_id, $date, $staff_id = 0, $location_id = 0, $limit = 3, $scan_days = 21, $exclude_booking_id = 0 ) {
        if ( ! self::valid_date( $date ) ) { return array(); }

        $cache_key = 'next_' . md5( implode( '|', array(
            SBM_Utils::availability_version(), absint( $service_id ), $date, absint( $staff_id ), absint( $location_id ), absint( $limit ), absint( $scan_days ), absint( $exclude_booking_id ),
        ) ) );
        $cached = wp_cache_get( $cache_key, 'sbm_availability' );
        if ( false !== $cached ) { return $cached; }

        $tz       = SBM_Utils::timezone();
        $cursor   = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
        $settings = SBM_Utils::settings();
        $today    = new DateTimeImmutable( 'today', $tz );
        $max      = $today->modify( '+' . absint( $settings['max_days_ahead'] ) . ' days' );
        $found    = array();
        $limit    = max( 1, min( 5, absint( $limit ) ) );
        $scan_days = max( 1, min( 31, absint( $scan_days ) ) );

        if ( ! $cursor ) { return array(); }

        for ( $i = 1; $i <= $scan_days && count( $found ) < $limit; $i++ ) {
            $candidate = $cursor->modify( '+' . $i . ' days' );
            if ( $candidate > $max ) { break; }

            $candidate_date  = $candidate->format( 'Y-m-d' );
            $candidate_slots = self::slots( $service_id, $candidate_date, $staff_id, $location_id, $exclude_booking_id );

            if ( ! is_wp_error( $candidate_slots ) && ! empty( $candidate_slots ) ) {
                $found[] = array(
                    'date'        => $candidate_date,
                    'label'       => wp_date( 'D, j M', $candidate->getTimestamp(), $tz ),
                    'slots_count' => count( $candidate_slots ),
                );
            }
        }

        wp_cache_set( $cache_key, $found, 'sbm_availability', 30 );
        return $found;
    }

    public static function validate_slot( $service_id, $start_at, $staff_id = 0, $location_id = 0, $exclude_booking_id = 0 ) {
        if ( ! is_string( $start_at ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $start_at ) ) {
            return new WP_Error( 'invalid_slot', __( 'El horario seleccionado no es válido.', 'smart-booking-manager' ), array( 'status' => 400 ) );
        }

        $date  = substr( $start_at, 0, 10 );
        $slots = self::slots( $service_id, $date, $staff_id, $location_id, $exclude_booking_id );
        if ( is_wp_error( $slots ) ) { return $slots; }

        foreach ( $slots as $slot ) {
            if ( $slot['value'] === $start_at ) { return $slot; }
        }

        return new WP_Error(
            'slot_unavailable',
            __( 'Ese horario ya no está disponible. Actualizamos la lista para que selecciones otro.', 'smart-booking-manager' ),
            array( 'status' => 409 )
        );
    }

    private static function cache_result( $key, $value ) {
        self::$request_cache[ $key ] = $value;
        wp_cache_set( $key, $value, 'sbm_availability', 30 );
        return $value;
    }

    private static function valid_date( $date ) {
        if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) { return false; }
        $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, SBM_Utils::timezone() );
        $errors = DateTimeImmutable::getLastErrors();
        return $parsed && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $parsed->format( 'Y-m-d' ) === $date;
    }

    private static function service_entity_ids( $service_id, $meta_key, $post_type ) {
        $ids = array_values( array_filter( array_map( 'absint', preg_split( '/\s*,\s*/', (string) get_post_meta( $service_id, $meta_key, true ) ) ) ) );
        if ( empty( $ids ) ) {
            $ids = wp_list_pluck( SBM_Entities::public_items( $post_type ), 'ID' );
        }
        return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
    }

    /**
     * Ejecuta solo tres consultas principales para una fecha:
     * horarios, excepciones y reservas.
     */
    private static function day_context( $service_id, $date, $weekday, array $staff_ids, $location_id, $exclude_booking_id, DateTimeZone $tz ) {
        global $wpdb;

        $schedules_table = SBM_Utils::table( 'schedules' );
        $exceptions_table = SBM_Utils::table( 'exceptions' );
        $bookings_table = SBM_Utils::table( 'bookings' );

        $nonzero_staff = array_values( array_filter( array_map( 'absint', $staff_ids ) ) );
        $entity_conditions = array(
            "(entity_type='global' AND entity_id=0)",
            "(entity_type='service' AND entity_id=%d)",
        );
        $entity_params = array( $service_id );

        if ( $location_id ) {
            $entity_conditions[] = "(entity_type='location' AND entity_id=%d)";
            $entity_params[] = $location_id;
        }
        if ( $nonzero_staff ) {
            $placeholders = implode( ',', array_fill( 0, count( $nonzero_staff ), '%d' ) );
            $entity_conditions[] = "(entity_type='staff' AND entity_id IN ({$placeholders}))";
            $entity_params = array_merge( $entity_params, $nonzero_staff );
        }

        $schedule_sql = "SELECT entity_type,entity_id,start_time,end_time
            FROM {$schedules_table}
            WHERE weekday=%d AND is_active=1 AND start_time < end_time
            AND (" . implode( ' OR ', $entity_conditions ) . ')
            ORDER BY start_time,end_time';
        $schedule_params = array_merge( array( $weekday ), $entity_params );
        $schedule_rows = $wpdb->get_results( $wpdb->prepare( $schedule_sql, $schedule_params ) );

        $exception_sql = "SELECT entity_type,entity_id,start_time,end_time,kind
            FROM {$exceptions_table}
            WHERE exception_date=%s AND (" . implode( ' OR ', $entity_conditions ) . ')';
        $exception_params = array_merge( array( $date ), $entity_params );
        $exception_rows = $wpdb->get_results( $wpdb->prepare( $exception_sql, $exception_params ) );

        $day_start_dt = new DateTimeImmutable( $date . ' 00:00:00', $tz );
        $day_end_dt   = $day_start_dt->modify( '+1 day' );
        $booking_sql  = "SELECT id,service_id,staff_id,location_id,start_at,end_at
            FROM {$bookings_table}
            WHERE status IN ('pending','confirmed') AND start_at < %s AND end_at > %s";
        $booking_params = array( $day_end_dt->format( 'Y-m-d H:i:s' ), $day_start_dt->format( 'Y-m-d H:i:s' ) );

        if ( $nonzero_staff ) {
            $placeholders = implode( ',', array_fill( 0, count( $nonzero_staff ), '%d' ) );
            $booking_sql .= " AND staff_id IN ({$placeholders})";
            $booking_params = array_merge( $booking_params, $nonzero_staff );
        } else {
            $booking_sql .= ' AND service_id=%d';
            $booking_params[] = $service_id;
        }
        if ( $location_id ) {
            $booking_sql .= ' AND location_id=%d';
            $booking_params[] = $location_id;
        }
        if ( $exclude_booking_id ) {
            $booking_sql .= ' AND id<>%d';
            $booking_params[] = $exclude_booking_id;
        }

        $booking_rows = $wpdb->get_results( $wpdb->prepare( $booking_sql, $booking_params ) );
        $bookings_by_staff = array();

        foreach ( $staff_ids as $candidate_id ) {
            $bookings_by_staff[ absint( $candidate_id ) ] = array();
        }
        foreach ( $booking_rows as $row ) {
            $bucket = $nonzero_staff ? absint( $row->staff_id ) : 0;
            if ( ! isset( $bookings_by_staff[ $bucket ] ) ) { continue; }
            try {
                $start = new DateTimeImmutable( $row->start_at, $tz );
                $end   = new DateTimeImmutable( $row->end_at, $tz );
            } catch ( Exception $e ) {
                continue;
            }
            $bookings_by_staff[ $bucket ][] = array(
                'start' => $start->getTimestamp(),
                'end'   => $end->getTimestamp(),
            );
        }

        return array(
            'schedules' => $schedule_rows,
            'exceptions' => $exception_rows,
            'bookings' => $bookings_by_staff,
        );
    }

    private static function ranges_for_staff( array $rows, $service_id, $staff_id, $location_id ) {
        $layers = array(
            array( 'service', absint( $service_id ) ),
            array( 'staff', absint( $staff_id ) ),
            array( 'location', absint( $location_id ) ),
            array( 'global', 0 ),
        );

        foreach ( $layers as $layer ) {
            if ( ! $layer[1] && 'global' !== $layer[0] ) { continue; }
            $matches = array_values( array_filter( $rows, function( $row ) use ( $layer ) {
                return $row->entity_type === $layer[0] && absint( $row->entity_id ) === $layer[1];
            } ) );
            if ( $matches ) { return $matches; }
        }

        return array();
    }

    private static function exceptions_for_staff( array $rows, $service_id, $staff_id, $location_id ) {
        return array_values( array_filter( $rows, function( $row ) use ( $service_id, $staff_id, $location_id ) {
            if ( 'global' === $row->entity_type && 0 === absint( $row->entity_id ) ) { return true; }
            if ( 'service' === $row->entity_type && absint( $row->entity_id ) === absint( $service_id ) ) { return true; }
            if ( $staff_id && 'staff' === $row->entity_type && absint( $row->entity_id ) === absint( $staff_id ) ) { return true; }
            if ( $location_id && 'location' === $row->entity_type && absint( $row->entity_id ) === absint( $location_id ) ) { return true; }
            return false;
        } ) );
    }

    private static function has_full_day_block( array $exceptions ) {
        foreach ( $exceptions as $row ) {
            if ( 'blocked' === $row->kind && empty( $row->start_time ) && empty( $row->end_time ) ) { return true; }
        }
        return false;
    }

    private static function timestamp_overlaps_block( $start, $end, array $exceptions, $date, DateTimeZone $tz ) {
        foreach ( $exceptions as $row ) {
            if ( 'blocked' !== $row->kind || empty( $row->start_time ) || empty( $row->end_time ) ) { continue; }
            try {
                $block_start = ( new DateTimeImmutable( $date . ' ' . $row->start_time, $tz ) )->getTimestamp();
                $block_end   = ( new DateTimeImmutable( $date . ' ' . $row->end_time, $tz ) )->getTimestamp();
            } catch ( Exception $e ) {
                continue;
            }
            if ( $start < $block_end && $end > $block_start ) { return true; }
        }
        return false;
    }

    private static function overlapping_booking_count( $start, $end, array $bookings ) {
        $count = 0;
        foreach ( $bookings as $booking ) {
            if ( $booking['start'] < $end && $booking['end'] > $start ) { $count++; }
        }
        return $count;
    }
}
