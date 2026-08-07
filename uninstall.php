<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$settings = get_option( 'sbm_settings', array() );
if ( empty( $settings['delete_data_uninstall'] ) ) { return; }
global $wpdb;
foreach ( array( 'schedules', 'exceptions', 'bookings', 'logs' ) as $suffix ) {
    $table = $wpdb->prefix . 'sbm_' . $suffix;
    $wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}
foreach ( array( 'sbm_service', 'sbm_staff', 'sbm_location' ) as $type ) {
    $ids = get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
    foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
}
delete_option( 'sbm_settings' );
delete_option( 'sbm_setup_notice_dismissed' );
delete_option( 'sbm_schema_error' );
delete_transient( 'sbm_schema_ok_1_3_0' );
remove_role( 'sbm_booking_manager' );
