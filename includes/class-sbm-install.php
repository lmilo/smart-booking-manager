<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_Install {
    const SCHEMA_TRANSIENT = 'sbm_schema_ok_1_3_0';

    public static function maybe_upgrade() {
        $settings = SBM_Utils::settings();
        if ( empty( $settings['installed_version'] ) || version_compare( $settings['installed_version'], SBM_VERSION, '<' ) ) {
            self::ensure_schema( true );
            self::roles();
            self::pages();
            SBM_Utils::update_settings( array( 'installed_version' => SBM_VERSION ) );
        }
        if ( ! wp_next_scheduled( 'sbm_process_reminders' ) ) {
            wp_schedule_event( time() + 300, 'sbm_every_fifteen_minutes', 'sbm_process_reminders' );
        }
    }

    public static function activate() {
        self::ensure_schema( true );
        self::roles();
        self::pages();
        SBM_Utils::update_settings( array( 'installed_version' => SBM_VERSION ) );
        if ( ! wp_next_scheduled( 'sbm_process_reminders' ) ) {
            wp_schedule_event( time() + 300, 'sbm_every_fifteen_minutes', 'sbm_process_reminders' );
        }
        flush_rewrite_rules();
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( 'sbm_process_reminders' );
        wp_clear_scheduled_hook( 'sbm_dispatch_booking_event' );
        flush_rewrite_rules();
    }

    public static function cron_schedules( $schedules ) {
        $schedules['sbm_every_fifteen_minutes'] = array( 'interval' => 900, 'display' => __( 'Cada 15 minutos', 'smart-booking-manager' ) );
        return $schedules;
    }

    /**
     * Verifica y repara la estructura. La comprobación se guarda en caché para
     * no ejecutar dbDelta durante cada solicitud de disponibilidad o reserva.
     */
    public static function ensure_schema( $force = false ) {
        if ( ! $force && get_transient( self::SCHEMA_TRANSIENT ) ) { return true; }

        self::tables();
        $health = self::database_health();
        if ( ! empty( $health['ok'] ) ) {
            set_transient( self::SCHEMA_TRANSIENT, 1, 12 * HOUR_IN_SECONDS );
            delete_option( 'sbm_schema_error' );
            return true;
        }

        delete_transient( self::SCHEMA_TRANSIENT );
        update_option( 'sbm_schema_error', implode( '; ', $health['issues'] ), false );
        return false;
    }

    public static function database_health() {
        global $wpdb;
        $issues = array();
        $required = array(
            'schedules'  => array( 'id', 'entity_type', 'entity_id', 'weekday', 'start_time', 'end_time', 'is_active' ),
            'exceptions' => array( 'id', 'entity_type', 'entity_id', 'exception_date', 'start_time', 'end_time', 'kind' ),
            'bookings'   => array( 'id', 'service_id', 'customer_name', 'customer_email', 'start_at', 'end_at', 'status', 'public_token', 'request_key', 'created_at', 'updated_at' ),
            'logs'       => array( 'id', 'booking_id', 'channel', 'event', 'status', 'created_at' ),
        );

        foreach ( $required as $suffix => $columns ) {
            $table = SBM_Utils::table( $suffix );
            $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
            if ( $exists !== $table ) {
                $issues[] = sprintf( 'Falta la tabla %s', $table );
                continue;
            }
            $found = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            foreach ( $columns as $column ) {
                if ( ! in_array( $column, $found, true ) ) {
                    $issues[] = sprintf( 'Falta la columna %s.%s', $table, $column );
                }
            }
            if ( 'bookings' === $suffix && in_array( 'request_key', $found, true ) ) {
                $index = $wpdb->get_var( "SHOW INDEX FROM `{$table}` WHERE Key_name='request_key'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                if ( ! $index ) { $issues[] = sprintf( 'Falta el índice único %s.request_key', $table ); }
            }
        }

        return array( 'ok' => empty( $issues ), 'issues' => $issues );
    }

    private static function roles() {
        $caps = array(
            'read' => true, 'sbm_manage_bookings' => true, 'sbm_manage_services' => true,
            'sbm_manage_schedules' => true, 'sbm_manage_settings' => true,
            'edit_sbm_entity' => true, 'read_sbm_entity' => true, 'delete_sbm_entity' => true,
            'edit_sbm_entities' => true, 'edit_others_sbm_entities' => true, 'publish_sbm_entities' => true,
            'read_private_sbm_entities' => true, 'delete_sbm_entities' => true, 'delete_private_sbm_entities' => true,
            'delete_published_sbm_entities' => true, 'delete_others_sbm_entities' => true,
            'edit_private_sbm_entities' => true, 'edit_published_sbm_entities' => true,
        );
        add_role( 'sbm_booking_manager', __( 'Gestor de reservas', 'smart-booking-manager' ), $caps );
        $manager = get_role( 'sbm_booking_manager' );
        if ( $manager ) { foreach ( array_keys( $caps ) as $cap ) { $manager->add_cap( $cap ); } }
        $admin = get_role( 'administrator' );
        if ( $admin ) { foreach ( array_keys( $caps ) as $cap ) { $admin->add_cap( $cap ); } }
    }

    private static function pages() {
        $settings = SBM_Utils::settings();
        $booking_id = absint( $settings['booking_page_id'] );
        if ( ! $booking_id || 'trash' === get_post_status( $booking_id ) ) {
            $booking_id = wp_insert_post( array(
                'post_title' => __( 'Reservar cita', 'smart-booking-manager' ),
                'post_content' => '[smart_booking]', 'post_status' => 'publish', 'post_type' => 'page',
            ) );
        }
        $manage_id = absint( $settings['manage_page_id'] );
        if ( ! $manage_id || 'trash' === get_post_status( $manage_id ) ) {
            $manage_id = wp_insert_post( array(
                'post_title' => __( 'Gestionar reserva', 'smart-booking-manager' ),
                'post_content' => '[smart_booking_manage]', 'post_status' => 'publish', 'post_type' => 'page',
            ) );
        }
        SBM_Utils::update_settings( array( 'booking_page_id' => absint( $booking_id ), 'manage_page_id' => absint( $manage_id ) ) );
    }

    public static function tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $sql1 = 'CREATE TABLE ' . SBM_Utils::table( 'schedules' ) . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entity_type varchar(20) NOT NULL DEFAULT 'global',
            entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
            weekday tinyint(1) unsigned NOT NULL,
            start_time time NOT NULL,
            end_time time NOT NULL,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            KEY entity_day (entity_type,entity_id,weekday),
            KEY day_active (weekday,is_active,entity_type,entity_id,start_time)
        ) $charset;";

        $sql2 = 'CREATE TABLE ' . SBM_Utils::table( 'exceptions' ) . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entity_type varchar(20) NOT NULL DEFAULT 'global',
            entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
            exception_date date NOT NULL,
            start_time time NULL,
            end_time time NULL,
            kind varchar(20) NOT NULL DEFAULT 'blocked',
            label varchar(190) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY entity_date (entity_type,entity_id,exception_date),
            KEY date_kind (exception_date,kind,entity_type,entity_id)
        ) $charset;";

        $sql3 = 'CREATE TABLE ' . SBM_Utils::table( 'bookings' ) . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            service_id bigint(20) unsigned NOT NULL,
            staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
            location_id bigint(20) unsigned NOT NULL DEFAULT 0,
            customer_name varchar(190) NOT NULL,
            customer_email varchar(190) NOT NULL,
            customer_phone varchar(60) NOT NULL DEFAULT '',
            start_at datetime NOT NULL,
            end_at datetime NOT NULL,
            timezone varchar(100) NOT NULL DEFAULT 'UTC',
            status varchar(30) NOT NULL DEFAULT 'pending',
            total decimal(12,2) NOT NULL DEFAULT 0,
            notes text NULL,
            custom_data longtext NULL,
            public_token varchar(64) NOT NULL,
            request_key varchar(64) NULL DEFAULT NULL,
            source varchar(50) NOT NULL DEFAULT 'website',
            reminder_24h_sent tinyint(1) NOT NULL DEFAULT 0,
            reminder_2h_sent tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY public_token (public_token),
            UNIQUE KEY request_key (request_key),
            KEY start_status (start_at,status),
            KEY service_id (service_id),
            KEY staff_id (staff_id),
            KEY active_staff_time (staff_id,status,start_at,end_at),
            KEY active_service_time (service_id,status,start_at,end_at),
            KEY location_time (location_id,start_at),
            KEY email_start (customer_email(100),start_at)
        ) $charset;";

        $sql4 = 'CREATE TABLE ' . SBM_Utils::table( 'logs' ) . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
            channel varchar(30) NOT NULL,
            event varchar(50) NOT NULL,
            status varchar(30) NOT NULL,
            message text NULL,
            response longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY booking_id (booking_id),
            KEY channel_status (channel,status)
        ) $charset;";

        dbDelta( $sql1 ); dbDelta( $sql2 ); dbDelta( $sql3 ); dbDelta( $sql4 );

        // Fallback explícito para hostings donde dbDelta no añade columnas o índices nuevos.
        $bookings_table = SBM_Utils::table( 'bookings' );
        $request_key_column = $wpdb->get_var( "SHOW COLUMNS FROM `{$bookings_table}` LIKE 'request_key'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( ! $request_key_column ) {
            $wpdb->query( "ALTER TABLE `{$bookings_table}` ADD `request_key` varchar(64) NULL DEFAULT NULL AFTER `public_token`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        $request_key_index = $wpdb->get_var( "SHOW INDEX FROM `{$bookings_table}` WHERE Key_name='request_key'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( ! $request_key_index ) {
            $wpdb->query( "ALTER TABLE `{$bookings_table}` ADD UNIQUE KEY `request_key` (`request_key`)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        $count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SBM_Utils::table( 'schedules' ) );
        if ( 0 === $count ) {
            for ( $day = 1; $day <= 5; $day++ ) {
                $wpdb->insert( SBM_Utils::table( 'schedules' ), array(
                    'entity_type' => 'global', 'entity_id' => 0, 'weekday' => $day,
                    'start_time' => '09:00:00', 'end_time' => '18:00:00', 'is_active' => 1,
                ), array( '%s','%d','%d','%s','%s','%d' ) );
            }
        }
    }
}
