<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_Admin {
    public static function menu() {
        add_menu_page( __( 'Smart Booking', 'smart-booking-manager' ), __( 'Smart Booking', 'smart-booking-manager' ), 'sbm_manage_bookings', 'smart-booking-manager', array( __CLASS__, 'dashboard' ), 'dashicons-calendar-alt', 26 );
        add_submenu_page( 'smart-booking-manager', __( 'Escritorio', 'smart-booking-manager' ), __( 'Escritorio', 'smart-booking-manager' ), 'sbm_manage_bookings', 'smart-booking-manager', array( __CLASS__, 'dashboard' ) );
        add_submenu_page( 'smart-booking-manager', __( 'Reservas', 'smart-booking-manager' ), __( 'Reservas', 'smart-booking-manager' ), 'sbm_manage_bookings', 'sbm-bookings', array( __CLASS__, 'bookings' ) );
        add_submenu_page( 'smart-booking-manager', __( 'Horarios', 'smart-booking-manager' ), __( 'Horarios', 'smart-booking-manager' ), 'sbm_manage_schedules', 'sbm-schedules', array( __CLASS__, 'schedules' ) );
        add_submenu_page( 'smart-booking-manager', __( 'Configuración', 'smart-booking-manager' ), __( 'Configuración', 'smart-booking-manager' ), 'sbm_manage_settings', 'sbm-settings', array( __CLASS__, 'settings' ) );
        add_submenu_page( 'smart-booking-manager', __( 'Herramientas', 'smart-booking-manager' ), __( 'Herramientas', 'smart-booking-manager' ), 'sbm_manage_settings', 'sbm-tools', array( __CLASS__, 'tools' ) );
        add_submenu_page( 'smart-booking-manager', __( 'Registros', 'smart-booking-manager' ), __( 'Registros', 'smart-booking-manager' ), 'sbm_manage_settings', 'sbm-logs', array( __CLASS__, 'logs' ) );
    }

    public static function assets( $hook ) {
        if ( false === strpos( $hook, 'sbm' ) && false === strpos( $hook, 'smart-booking' ) && ! in_array( get_current_screen()->post_type, array( 'sbm_service', 'sbm_staff', 'sbm_location' ), true ) ) { return; }
        wp_enqueue_style( 'sbm-admin', SBM_URL . 'assets/css/admin.css', array(), SBM_VERSION );
        wp_enqueue_script( 'sbm-admin', SBM_URL . 'assets/js/admin.js', array(), SBM_VERSION, true );
    }

    public static function database_notice() {
        if ( ! current_user_can( 'sbm_manage_settings' ) ) { return; }
        $error = get_option( 'sbm_schema_error', '' );
        if ( ! $error ) { return; }
        echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Smart Booking Manager detectó un problema en la base de datos.', 'smart-booking-manager' ) . '</strong> ' . esc_html( $error ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=sbm-tools' ) ) . '">' . esc_html__( 'Reparar ahora', 'smart-booking-manager' ) . '</a></p></div>';
    }

    public static function setup_notice() {
        if ( ! current_user_can( 'sbm_manage_settings' ) || get_option( 'sbm_setup_notice_dismissed' ) ) { return; }
        $services = wp_count_posts( 'sbm_service' );
        if ( $services && (int) $services->publish > 0 ) { return; }
        echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Smart Booking Manager está instalado.', 'smart-booking-manager' ) . '</strong> ' . esc_html__( 'Crea tu primer servicio y revisa la configuración antes de publicar el calendario.', 'smart-booking-manager' ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=sbm_service' ) ) . '">' . esc_html__( 'Crear servicio', 'smart-booking-manager' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=sbm-settings' ) ) . '">' . esc_html__( 'Configurar', 'smart-booking-manager' ) . '</a></p></div>';
    }

    private static function header( $title, $subtitle = '' ) {
        echo '<div class="wrap sbm-admin"><div class="sbm-admin-head"><div><h1>' . esc_html( $title ) . '</h1>';
        if ( $subtitle ) { echo '<p>' . esc_html( $subtitle ) . '</p>'; }
        echo '</div><span class="sbm-version">v' . esc_html( SBM_VERSION ) . '</span></div>';
    }

    private static function footer() { echo '</div>'; }

    public static function dashboard() {
        global $wpdb;
        self::header( __( 'Smart Booking Manager', 'smart-booking-manager' ), __( 'Resumen de citas y accesos rápidos.', 'smart-booking-manager' ) );
        $table = SBM_Utils::table( 'bookings' );
        $today = wp_date( 'Y-m-d', time(), SBM_Utils::timezone() );
        $counts = array(
            'today' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE DATE(start_at)=%s AND status IN ('pending','confirmed')", $today ) ),
            'pending' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='pending'" ),
            'upcoming' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE start_at>=%s AND status='confirmed'", SBM_Utils::now_mysql() ) ),
            'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ),
        );
        echo '<div class="sbm-cards">';
        self::card( __( 'Citas de hoy', 'smart-booking-manager' ), $counts['today'], 'dashicons-clock' );
        self::card( __( 'Pendientes', 'smart-booking-manager' ), $counts['pending'], 'dashicons-warning' );
        self::card( __( 'Próximas confirmadas', 'smart-booking-manager' ), $counts['upcoming'], 'dashicons-yes-alt' );
        self::card( __( 'Reservas totales', 'smart-booking-manager' ), $counts['total'], 'dashicons-chart-bar' );
        echo '</div><div class="sbm-panel"><h2>' . esc_html__( 'Accesos rápidos', 'smart-booking-manager' ) . '</h2><div class="sbm-quick">';
        $links = array(
            array( 'post-new.php?post_type=sbm_service', __( 'Crear servicio', 'smart-booking-manager' ) ),
            array( 'post-new.php?post_type=sbm_staff', __( 'Crear profesional', 'smart-booking-manager' ) ),
            array( 'post-new.php?post_type=sbm_location', __( 'Crear sede', 'smart-booking-manager' ) ),
            array( 'admin.php?page=sbm-schedules', __( 'Configurar horarios', 'smart-booking-manager' ) ),
            array( 'admin.php?page=sbm-settings', __( 'Correo y WhatsApp', 'smart-booking-manager' ) ),
            array( 'admin.php?page=sbm-bookings', __( 'Ver reservas', 'smart-booking-manager' ) ),
        );
        foreach ( $links as $link ) { echo '<a class="button button-secondary" href="' . esc_url( admin_url( $link[0] ) ) . '">' . esc_html( $link[1] ) . '</a>'; }
        $s = SBM_Utils::settings();
        echo '</div></div><div class="sbm-panel"><h2>' . esc_html__( 'Páginas públicas', 'smart-booking-manager' ) . '</h2><p><a target="_blank" href="' . esc_url( get_permalink( $s['booking_page_id'] ) ) . '">' . esc_html__( 'Abrir página de reservas', 'smart-booking-manager' ) . '</a></p><code>[smart_booking]</code><p class="description">' . esc_html__( 'También puedes usar: [smart_booking service="123" staff="456" location="789"]', 'smart-booking-manager' ) . '</p></div>';
        self::footer();
    }

    private static function card( $label, $value, $icon ) {
        echo '<div class="sbm-card"><span class="dashicons ' . esc_attr( $icon ) . '"></span><div><strong>' . esc_html( number_format_i18n( $value ) ) . '</strong><span>' . esc_html( $label ) . '</span></div></div>';
    }

    public static function bookings() {
        global $wpdb;
        self::process_booking_action();
        self::header( __( 'Reservas', 'smart-booking-manager' ), __( 'Busca, filtra y cambia el estado de las citas.', 'smart-booking-manager' ) );
        $status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
        $search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $where = '1=1'; $params = array();
        if ( $status ) { $where .= ' AND b.status=%s'; $params[] = $status; }
        if ( $search ) { $where .= ' AND (b.customer_name LIKE %s OR b.customer_email LIKE %s OR b.customer_phone LIKE %s)'; $like = '%' . $wpdb->esc_like( $search ) . '%'; $params[]=$like;$params[]=$like;$params[]=$like; }
        $sql = 'SELECT b.* FROM ' . SBM_Utils::table( 'bookings' ) . ' b WHERE ' . $where . ' ORDER BY b.start_at DESC LIMIT 300';
        $rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
        echo '<form method="get" class="sbm-filter"><input type="hidden" name="page" value="sbm-bookings"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Nombre, correo o teléfono', 'smart-booking-manager' ) . '"><select name="status"><option value="">' . esc_html__( 'Todos los estados', 'smart-booking-manager' ) . '</option>';
        foreach ( array( 'pending','confirmed','completed','cancelled','no_show' ) as $st ) { echo '<option value="' . esc_attr( $st ) . '" ' . selected( $status, $st, false ) . '>' . esc_html( SBM_Utils::status_label( $st ) ) . '</option>'; }
        echo '</select><button class="button">' . esc_html__( 'Filtrar', 'smart-booking-manager' ) . '</button></form>';
        echo '<div class="sbm-table-wrap"><table class="widefat striped sbm-table"><thead><tr><th>ID</th><th>' . esc_html__( 'Cliente', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Servicio', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Fecha', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Profesional / sede', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Estado', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Acciones', 'smart-booking-manager' ) . '</th></tr></thead><tbody>';
        if ( ! $rows ) { echo '<tr><td colspan="7">' . esc_html__( 'No hay reservas.', 'smart-booking-manager' ) . '</td></tr>'; }
        foreach ( $rows as $row ) {
            $date = date_create( $row->start_at, SBM_Utils::timezone() );
            echo '<tr><td>#' . absint( $row->id ) . '</td><td><strong>' . esc_html( $row->customer_name ) . '</strong><br><a href="mailto:' . esc_attr( $row->customer_email ) . '">' . esc_html( $row->customer_email ) . '</a><br>' . esc_html( $row->customer_phone ) . '</td><td>' . esc_html( get_the_title( $row->service_id ) ) . '<br><small>' . esc_html( SBM_Utils::money( $row->total ) ) . '</small></td><td>' . esc_html( $date ? wp_date( 'd/m/Y H:i', $date->getTimestamp(), SBM_Utils::timezone() ) : $row->start_at ) . '</td><td>' . esc_html( $row->staff_id ? get_the_title( $row->staff_id ) : '—' ) . '<br><small>' . esc_html( $row->location_id ? get_the_title( $row->location_id ) : '—' ) . '</small></td><td><span class="sbm-badge sbm-badge--' . esc_attr( $row->status ) . '">' . esc_html( SBM_Utils::status_label( $row->status ) ) . '</span></td><td><form method="post" class="sbm-inline">';
            wp_nonce_field( 'sbm_booking_action_' . $row->id, 'sbm_nonce' );
            echo '<input type="hidden" name="booking_id" value="' . absint( $row->id ) . '"><select name="new_status">';
            foreach ( array( 'pending','confirmed','completed','cancelled','no_show' ) as $st ) { echo '<option value="' . esc_attr( $st ) . '" ' . selected( $row->status, $st, false ) . '>' . esc_html( SBM_Utils::status_label( $st ) ) . '</option>'; }
            echo '</select><button class="button" name="sbm_change_status" value="1">' . esc_html__( 'Guardar', 'smart-booking-manager' ) . '</button></form><a class="button-link" target="_blank" href="' . esc_url( SBM_Utils::booking_url( $row ) ) . '">' . esc_html__( 'Abrir enlace', 'smart-booking-manager' ) . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
        self::footer();
    }

    private static function process_booking_action() {
        if ( empty( $_POST['sbm_change_status'] ) ) { return; }
        $id = absint( $_POST['booking_id'] ?? 0 );
        if ( ! current_user_can( 'sbm_manage_bookings' ) || ! isset( $_POST['sbm_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sbm_nonce'] ) ), 'sbm_booking_action_' . $id ) ) { return; }
        $new = sanitize_key( $_POST['new_status'] ?? '' );
        if ( ! in_array( $new, array( 'pending','confirmed','completed','cancelled','no_show' ), true ) ) { return; }
        global $wpdb;
        $old = SBM_REST::booking_by_id( $id );
        $wpdb->update( SBM_Utils::table( 'bookings' ), array( 'status' => $new, 'updated_at' => SBM_Utils::now_mysql() ), array( 'id' => $id ), array( '%s','%s' ), array( '%d' ) );
        $booking = SBM_REST::booking_by_id( $id );
        if ( $old && $old->status !== $new ) { SBM_Utils::bump_availability_version(); }
        if ( $old && $old->status !== $new && in_array( $new, array( 'confirmed','cancelled' ), true ) ) { SBM_Notifications::dispatch( $new, $booking ); }
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Reserva actualizada.', 'smart-booking-manager' ) . '</p></div>';
    }

    public static function schedules() {
        global $wpdb;
        self::process_schedule_actions();
        self::header( __( 'Horarios y bloqueos', 'smart-booking-manager' ), __( 'Los horarios específicos tienen prioridad sobre el horario global.', 'smart-booking-manager' ) );
        echo '<div class="sbm-columns"><div class="sbm-panel"><h2>' . esc_html__( 'Añadir intervalo semanal', 'smart-booking-manager' ) . '</h2><form method="post">';
        wp_nonce_field( 'sbm_schedule_add', 'sbm_nonce' );
        self::entity_fields();
        echo '<p><label><strong>' . esc_html__( 'Día', 'smart-booking-manager' ) . '</strong><select name="weekday">';
        $days = array( 1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo' );
        foreach ( $days as $key=>$label ) { echo '<option value="' . absint( $key ) . '">' . esc_html( $label ) . '</option>'; }
        echo '</select></label></p><div class="sbm-two"><p><label><strong>' . esc_html__( 'Desde', 'smart-booking-manager' ) . '</strong><input type="time" name="start_time" value="09:00" required></label></p><p><label><strong>' . esc_html__( 'Hasta', 'smart-booking-manager' ) . '</strong><input type="time" name="end_time" value="18:00" required></label></p></div><button class="button button-primary" name="sbm_add_schedule" value="1">' . esc_html__( 'Añadir horario', 'smart-booking-manager' ) . '</button></form></div>';
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Bloquear fecha u horario', 'smart-booking-manager' ) . '</h2><form method="post">';
        wp_nonce_field( 'sbm_exception_add', 'sbm_nonce' ); self::entity_fields();
        echo '<p><label><strong>' . esc_html__( 'Fecha', 'smart-booking-manager' ) . '</strong><input type="date" name="exception_date" required></label></p><div class="sbm-two"><p><label><strong>' . esc_html__( 'Desde (opcional)', 'smart-booking-manager' ) . '</strong><input type="time" name="start_time"></label></p><p><label><strong>' . esc_html__( 'Hasta (opcional)', 'smart-booking-manager' ) . '</strong><input type="time" name="end_time"></label></p></div><p><label><strong>' . esc_html__( 'Motivo', 'smart-booking-manager' ) . '</strong><input type="text" name="label" placeholder="Vacaciones, festivo…"></label></p><p class="description">' . esc_html__( 'Deja las horas vacías para bloquear todo el día.', 'smart-booking-manager' ) . '</p><button class="button button-primary" name="sbm_add_exception" value="1">' . esc_html__( 'Añadir bloqueo', 'smart-booking-manager' ) . '</button></form></div></div>';

        $rows = $wpdb->get_results( 'SELECT * FROM ' . SBM_Utils::table( 'schedules' ) . ' ORDER BY entity_type,entity_id,weekday,start_time' );
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Intervalos configurados', 'smart-booking-manager' ) . '</h2><div class="sbm-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Aplica a', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Día', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Horario', 'smart-booking-manager' ) . '</th><th></th></tr></thead><tbody>';
        foreach ( $rows as $row ) { echo '<tr><td>' . esc_html( self::entity_label( $row->entity_type, $row->entity_id ) ) . '</td><td>' . esc_html( $days[ $row->weekday ] ) . '</td><td>' . esc_html( substr( $row->start_time,0,5 ) . '–' . substr( $row->end_time,0,5 ) ) . '</td><td><form method="post">'; wp_nonce_field( 'sbm_delete_schedule_' . $row->id, 'sbm_nonce' ); echo '<input type="hidden" name="schedule_id" value="' . absint( $row->id ) . '"><button class="button-link-delete" name="sbm_delete_schedule" value="1">' . esc_html__( 'Eliminar', 'smart-booking-manager' ) . '</button></form></td></tr>'; }
        echo '</tbody></table></div></div>';
        $exceptions = $wpdb->get_results( 'SELECT * FROM ' . SBM_Utils::table( 'exceptions' ) . ' ORDER BY exception_date DESC LIMIT 300' );
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Bloqueos configurados', 'smart-booking-manager' ) . '</h2><div class="sbm-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Aplica a', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Fecha', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Horario', 'smart-booking-manager' ) . '</th><th>' . esc_html__( 'Motivo', 'smart-booking-manager' ) . '</th><th></th></tr></thead><tbody>';
        foreach ( $exceptions as $row ) { $range = $row->start_time ? substr($row->start_time,0,5).'–'.substr($row->end_time,0,5) : __( 'Día completo', 'smart-booking-manager' ); echo '<tr><td>' . esc_html( self::entity_label( $row->entity_type, $row->entity_id ) ) . '</td><td>' . esc_html( $row->exception_date ) . '</td><td>' . esc_html( $range ) . '</td><td>' . esc_html( $row->label ) . '</td><td><form method="post">'; wp_nonce_field( 'sbm_delete_exception_' . $row->id, 'sbm_nonce' ); echo '<input type="hidden" name="exception_id" value="' . absint( $row->id ) . '"><button class="button-link-delete" name="sbm_delete_exception" value="1">' . esc_html__( 'Eliminar', 'smart-booking-manager' ) . '</button></form></td></tr>'; }
        echo '</tbody></table></div></div>';
        self::footer();
    }

    private static function entity_fields() {
        echo '<div class="sbm-two"><p><label><strong>' . esc_html__( 'Tipo', 'smart-booking-manager' ) . '</strong><select name="entity_type" class="sbm-entity-type"><option value="global">' . esc_html__( 'Horario global', 'smart-booking-manager' ) . '</option><option value="service">' . esc_html__( 'Servicio', 'smart-booking-manager' ) . '</option><option value="staff">' . esc_html__( 'Profesional', 'smart-booking-manager' ) . '</option><option value="location">' . esc_html__( 'Sede', 'smart-booking-manager' ) . '</option></select></label></p><p><label><strong>' . esc_html__( 'Elemento', 'smart-booking-manager' ) . '</strong><select name="entity_id" class="sbm-entity-id"><option value="0">' . esc_html__( 'Global', 'smart-booking-manager' ) . '</option>';
        foreach ( array( 'sbm_service'=>'service','sbm_staff'=>'staff','sbm_location'=>'location' ) as $type=>$group ) { foreach ( SBM_Entities::public_items( $type ) as $post ) { echo '<option data-type="' . esc_attr( $group ) . '" value="' . absint( $post->ID ) . '">' . esc_html( get_the_title( $post ) ) . '</option>'; } }
        echo '</select></label></p></div>';
    }

    private static function entity_label( $type, $id ) {
        if ( 'global' === $type || ! $id ) { return __( 'Global', 'smart-booking-manager' ); }
        $prefix = array( 'service'=>'Servicio','staff'=>'Profesional','location'=>'Sede' );
        return ( $prefix[$type] ?? ucfirst($type) ) . ': ' . get_the_title( $id );
    }

    private static function process_schedule_actions() {
        if ( ! current_user_can( 'sbm_manage_schedules' ) ) { return; }
        global $wpdb;
        $changed = false;

        if ( isset( $_POST['sbm_add_schedule'] ) && isset( $_POST['sbm_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sbm_nonce'] ) ), 'sbm_schedule_add' ) ) {
            $type = sanitize_key( $_POST['entity_type'] ?? 'global' );
            $id = 'global' === $type ? 0 : absint( $_POST['entity_id'] ?? 0 );
            $start = sanitize_text_field( $_POST['start_time'] ?? '' );
            $end = sanitize_text_field( $_POST['end_time'] ?? '' );
            if ( in_array( $type, array( 'global','service','staff','location' ), true ) && $start && $end && $start < $end ) {
                $changed = (bool) $wpdb->insert( SBM_Utils::table( 'schedules' ), array(
                    'entity_type' => $type, 'entity_id' => $id, 'weekday' => absint( $_POST['weekday'] ?? 1 ),
                    'start_time' => $start, 'end_time' => $end, 'is_active' => 1,
                ), array( '%s','%d','%d','%s','%s','%d' ) );
            }
        }

        if ( isset( $_POST['sbm_add_exception'] ) && isset( $_POST['sbm_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sbm_nonce'] ) ), 'sbm_exception_add' ) ) {
            $type = sanitize_key( $_POST['entity_type'] ?? 'global' );
            $id = 'global' === $type ? 0 : absint( $_POST['entity_id'] ?? 0 );
            $start = sanitize_text_field( $_POST['start_time'] ?? '' );
            $end = sanitize_text_field( $_POST['end_time'] ?? '' );
            if ( in_array( $type, array( 'global','service','staff','location' ), true ) && ! empty( $_POST['exception_date'] ) && ( ( ! $start && ! $end ) || ( $start && $end && $start < $end ) ) ) {
                $changed = (bool) $wpdb->insert( SBM_Utils::table( 'exceptions' ), array(
                    'entity_type' => $type, 'entity_id' => $id, 'exception_date' => sanitize_text_field( $_POST['exception_date'] ),
                    'start_time' => $start ?: null, 'end_time' => $end ?: null, 'kind' => 'blocked',
                    'label' => sanitize_text_field( $_POST['label'] ?? '' ),
                ), array( '%s','%d','%s','%s','%s','%s','%s' ) ) || $changed;
            }
        }

        if ( isset( $_POST['sbm_delete_schedule'] ) ) {
            $id = absint( $_POST['schedule_id'] ?? 0 );
            if ( isset( $_POST['sbm_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sbm_nonce'] ) ), 'sbm_delete_schedule_' . $id ) ) {
                $changed = (bool) $wpdb->delete( SBM_Utils::table( 'schedules' ), array( 'id' => $id ), array( '%d' ) ) || $changed;
            }
        }
        if ( isset( $_POST['sbm_delete_exception'] ) ) {
            $id = absint( $_POST['exception_id'] ?? 0 );
            if ( isset( $_POST['sbm_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sbm_nonce'] ) ), 'sbm_delete_exception_' . $id ) ) {
                $changed = (bool) $wpdb->delete( SBM_Utils::table( 'exceptions' ), array( 'id' => $id ), array( '%d' ) ) || $changed;
            }
        }

        if ( $changed ) { SBM_Utils::bump_availability_version(); }
    }

    public static function settings() {
        self::save_settings();
        $s = SBM_Utils::settings();
        self::header( __( 'Configuración', 'smart-booking-manager' ), __( 'Todos los datos cambian desde aquí; no es necesario editar código.', 'smart-booking-manager' ) );
        echo '<form method="post" class="sbm-settings-form">'; wp_nonce_field( 'sbm_save_settings', 'sbm_nonce' );
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Negocio y apariencia', 'smart-booking-manager' ) . '</h2><div class="sbm-form-grid">';
        self::input( 'business_name', __( 'Nombre del negocio', 'smart-booking-manager' ), $s['business_name'] );
        self::input( 'admin_email', __( 'Correos que reciben las reservas', 'smart-booking-manager' ), $s['admin_email'], 'text', __( 'Uno o varios, separados por comas. Cada uno recibe su propio mensaje.', 'smart-booking-manager' ) );
        self::input( 'timezone', __( 'Zona horaria', 'smart-booking-manager' ), $s['timezone'] );
        self::input( 'currency', __( 'Moneda', 'smart-booking-manager' ), $s['currency'] );
        self::select( 'currency_position', __( 'Posición de la moneda', 'smart-booking-manager' ), $s['currency_position'], array( 'before' => __( 'Antes del valor', 'smart-booking-manager' ), 'after' => __( 'Después del valor', 'smart-booking-manager' ) ) );
        self::input( 'primary_color', __( 'Color principal', 'smart-booking-manager' ), $s['primary_color'], 'color' );
        self::input( 'secondary_color', __( 'Color secundario', 'smart-booking-manager' ), $s['secondary_color'], 'color' );
        echo '</div></div>';
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Reglas de reserva', 'smart-booking-manager' ) . '</h2><div class="sbm-form-grid">';
        self::select( 'booking_status', __( 'Estado inicial', 'smart-booking-manager' ), $s['booking_status'], array('confirmed'=>'Confirmada automáticamente','pending'=>'Pendiente de aprobación') );
        self::input( 'min_notice_hours', __( 'Anticipación mínima (horas)', 'smart-booking-manager' ), $s['min_notice_hours'], 'number' );
        self::input( 'max_days_ahead', __( 'Días futuros disponibles', 'smart-booking-manager' ), $s['max_days_ahead'], 'number' );
        self::input( 'slot_interval', __( 'Intervalo de inicio (minutos)', 'smart-booking-manager' ), $s['slot_interval'], 'number' );
        self::input( 'cancel_limit_hours', __( 'Límite para cancelar (horas)', 'smart-booking-manager' ), $s['cancel_limit_hours'], 'number' );
        self::input( 'reschedule_limit_hours', __( 'Límite para reprogramar (horas)', 'smart-booking-manager' ), $s['reschedule_limit_hours'], 'number' );
        self::input( 'rate_limit_per_hour', __( 'Máximo de reservas por IP y hora', 'smart-booking-manager' ), $s['rate_limit_per_hour'], 'number' );
        echo '</div></div>';
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Correo electrónico', 'smart-booking-manager' ) . '</h2><p><label><input type="checkbox" name="email_enabled" value="1" ' . checked($s['email_enabled'],1,false) . '> ' . esc_html__( 'Activar correos automáticos', 'smart-booking-manager' ) . '</label></p><div class="sbm-form-grid">';
        self::input( 'sender_name', __( 'Nombre del remitente', 'smart-booking-manager' ), $s['sender_name'] );
        self::input( 'sender_email', __( 'Correo del remitente', 'smart-booking-manager' ), $s['sender_email'], 'email', __( 'Usa una dirección del mismo dominio del sitio.', 'smart-booking-manager' ) );
        self::input( 'reply_to_email', __( 'Correo para respuestas', 'smart-booking-manager' ), $s['reply_to_email'], 'email', __( 'A donde llegan las respuestas del cliente.', 'smart-booking-manager' ) );
        echo '</div><p><label><input type="checkbox" name="sender_force_site_domain" value="1" ' . checked($s['sender_force_site_domain'],1,false) . '> ' . esc_html__( 'Forzar que el remitente pertenezca al dominio del sitio', 'smart-booking-manager' ) . '</label></p><p class="description">' . esc_html( sprintf( __( 'Recomendado. Si el remitente es de otro dominio (por ejemplo @gmail.com), se sustituye por no-reply@%s y la dirección original pasa a Reply-To. Enviar desde un dominio ajeno hace fallar DMARC y los correos acaban en spam o son rechazados. Desactívalo solo si usas un SMTP autorizado para ese otro dominio.', 'smart-booking-manager' ), SBM_Mailer::site_domain() ) ) . '</p>';
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=sbm-tools' ) ) . '">' . esc_html__( 'Ver diagnóstico de entregabilidad y enviar correo de prueba', 'smart-booking-manager' ) . '</a></p>';
        self::template_fields( $s ); echo '</div>';
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'WhatsApp', 'smart-booking-manager' ) . '</h2><div class="sbm-form-grid">';
        self::select( 'whatsapp_mode', __( 'Modo', 'smart-booking-manager' ), $s['whatsapp_mode'], array('disabled'=>'Desactivado','manual'=>'Botón con mensaje preparado','cloud'=>'WhatsApp Cloud API') );
        self::input( 'whatsapp_number', __( 'Número público con código de país', 'smart-booking-manager' ), $s['whatsapp_number'] );
        self::input( 'wa_phone_number_id', __( 'Phone Number ID de Meta', 'smart-booking-manager' ), $s['wa_phone_number_id'] );
        self::input( 'wa_access_token', __( 'Token permanente de Meta', 'smart-booking-manager' ), '', 'password', __( 'Déjalo vacío para conservar el actual.', 'smart-booking-manager' ) );
        self::input( 'wa_template_name', __( 'Nombre de plantilla aprobada', 'smart-booking-manager' ), $s['wa_template_name'] );
        self::input( 'wa_template_language', __( 'Idioma de plantilla', 'smart-booking-manager' ), $s['wa_template_language'] );
        self::input( 'wa_graph_version', __( 'Versión de Graph API', 'smart-booking-manager' ), $s['wa_graph_version'], 'text', __( 'Ejemplo: v26.0. Se puede actualizar sin editar el plugin.', 'smart-booking-manager' ) );
        self::input( 'wa_template_params', __( 'Parámetros del cuerpo', 'smart-booking-manager' ), $s['wa_template_params'], 'text', __( 'Variables sin llaves y separadas por comas, en el mismo orden de la plantilla.', 'smart-booking-manager' ) );
        echo '</div>'; self::textarea( 'wa_message', __( 'Mensaje para botón manual', 'smart-booking-manager' ), $s['wa_message'], __( 'Variables disponibles: {{customer_name}}, {{service}}, {{date}}, {{time}}, {{manage_url}}.', 'smart-booking-manager' ) ); echo '</div>';
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Automatizaciones y recordatorios', 'smart-booking-manager' ) . '</h2><div class="sbm-form-grid">';
        self::input( 'webhook_url', __( 'URL de webhook (n8n, Make, Zapier)', 'smart-booking-manager' ), $s['webhook_url'], 'url' );
        self::input( 'webhook_secret', __( 'Secreto de firma HMAC', 'smart-booking-manager' ), '', 'password', __( 'Déjalo vacío para conservar el actual.', 'smart-booking-manager' ) );
        echo '</div><p><label><input type="checkbox" name="reminder_24h" value="1" ' . checked($s['reminder_24h'],1,false) . '> ' . esc_html__( 'Recordatorio aproximadamente 24 horas antes', 'smart-booking-manager' ) . '</label></p><p><label><input type="checkbox" name="reminder_2h" value="1" ' . checked($s['reminder_2h'],1,false) . '> ' . esc_html__( 'Recordatorio aproximadamente 2 horas antes', 'smart-booking-manager' ) . '</label></p></div>';
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Desinstalación', 'smart-booking-manager' ) . '</h2><p><label><input type="checkbox" name="delete_data_uninstall" value="1" ' . checked($s['delete_data_uninstall'],1,false) . '> ' . esc_html__( 'Eliminar reservas, horarios, servicios y configuración al borrar el plugin', 'smart-booking-manager' ) . '</label></p><p class="description">' . esc_html__( 'Déjalo desactivado para conservar todos los datos si reinstalas o actualizas el plugin.', 'smart-booking-manager' ) . '</p></div>';
        echo '<p class="submit"><button class="button button-primary button-hero" name="sbm_save_settings" value="1">' . esc_html__( 'Guardar configuración', 'smart-booking-manager' ) . '</button></p></form>';
        self::footer();
    }

    private static function input( $name, $label, $value, $type='text', $help='' ) { echo '<p><label><strong>' . esc_html($label) . '</strong><input class="widefat" type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"></label>'; if($help)echo'<small>'.esc_html($help).'</small>'; echo'</p>'; }
    private static function textarea( $name, $label, $value, $help='' ) { echo '<p><label><strong>' . esc_html($label) . '</strong><textarea class="widefat" rows="6" name="' . esc_attr($name) . '">' . esc_textarea($value) . '</textarea></label>'; if($help)echo'<small>'.esc_html($help).'</small>'; echo'</p>'; }
    private static function select( $name, $label, $value, $options ) { echo '<p><label><strong>' . esc_html($label) . '</strong><select class="widefat" name="' . esc_attr($name) . '">'; foreach($options as $key=>$text)echo'<option value="'.esc_attr($key).'" '.selected($value,$key,false).'>'.esc_html($text).'</option>'; echo'</select></label></p>'; }
    private static function template_fields( $s ) { echo '<details><summary><strong>' . esc_html__( 'Editar plantillas de correo', 'smart-booking-manager' ) . '</strong></summary>'; foreach(array('email_new'=>'Reserva nueva','email_admin'=>'Aviso al administrador','email_confirmed'=>'Confirmación','email_cancelled'=>'Cancelación','email_reminder'=>'Recordatorio','email_recovery'=>'Recuperación de acceso') as $prefix=>$label){echo'<h3>'.esc_html($label).'</h3>';self::input($prefix.'_subject',__('Asunto','smart-booking-manager'),$s[$prefix.'_subject']);self::textarea($prefix.'_body',__('Contenido','smart-booking-manager'),$s[$prefix.'_body']);} echo '<p class="description">' . esc_html__( 'Variables: {{customer_name}}, {{customer_email}}, {{customer_phone}}, {{service}}, {{staff}}, {{location}}, {{date}}, {{time}}, {{price}}, {{status}}, {{manage_url}}.', 'smart-booking-manager' ) . '</p></details>'; }

    private static function save_settings() {
        if ( empty($_POST['sbm_save_settings']) ) return;
        if(!current_user_can('sbm_manage_settings')||!isset($_POST['sbm_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sbm_nonce'])),'sbm_save_settings'))return;
        $text=array('business_name','timezone','currency','currency_position','booking_status','sender_name','whatsapp_mode','whatsapp_number','wa_phone_number_id','wa_template_name','wa_template_language','wa_graph_version','wa_template_params');
        $emails=array('sender_email','reply_to_email'); $urls=array('webhook_url'); $numbers=array('min_notice_hours','max_days_ahead','slot_interval','cancel_limit_hours','reschedule_limit_hours','rate_limit_per_hour');
        $values=array(); foreach($text as $k)$values[$k]=sanitize_text_field(wp_unslash($_POST[$k]??'')); foreach($emails as $k)$values[$k]=sanitize_email(wp_unslash($_POST[$k]??'')); foreach($urls as $k)$values[$k]=esc_url_raw(wp_unslash($_POST[$k]??'')); foreach($numbers as $k)$values[$k]=absint($_POST[$k]??0);
        $values['primary_color']=sanitize_hex_color($_POST['primary_color']??'')?:'#2563eb'; $values['secondary_color']=sanitize_hex_color($_POST['secondary_color']??'')?:'#0f172a';
        foreach(array('email_enabled','sender_force_site_domain','reminder_24h','reminder_2h','delete_data_uninstall') as $k)$values[$k]=isset($_POST[$k])?1:0;
        foreach(array('email_new_subject','email_new_body','email_admin_subject','email_admin_body','email_confirmed_subject','email_confirmed_body','email_cancelled_subject','email_cancelled_body','email_reminder_subject','email_reminder_body','email_recovery_subject','email_recovery_body','wa_message') as $k)$values[$k]=sanitize_textarea_field(wp_unslash($_POST[$k]??''));
        if(!empty($_POST['wa_access_token']))$values['wa_access_token']=sanitize_text_field(wp_unslash($_POST['wa_access_token'])); if(!empty($_POST['webhook_secret']))$values['webhook_secret']=sanitize_text_field(wp_unslash($_POST['webhook_secret']));
        $values['currency_position']=in_array($values['currency_position'],array('before','after'),true)?$values['currency_position']:'before';
        try { new DateTimeZone( $values['timezone'] ); } catch ( Exception $e ) { $values['timezone']=SBM_Utils::settings()['timezone']; }
        $values['wa_graph_version']=preg_match('/^v\d+\.\d+$/',$values['wa_graph_version'])?$values['wa_graph_version']:'v26.0';
        $values['rate_limit_per_hour']=max(5,absint($values['rate_limit_per_hour']));

        // Una dirección mal escrita se descartaría en silencio, así que se avisa.
        $admin_tokens=array_filter(array_map('trim',(array)preg_split('/[\s,;]+/',(string)wp_unslash($_POST['admin_email']??''))));
        $values['admin_email']=implode(', ',SBM_Utils::email_list(implode(',',$admin_tokens)));
        $discarded=array_values(array_filter($admin_tokens,function($token){return !is_email(sanitize_email($token));}));

        SBM_Utils::update_settings($values); echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Configuración guardada.','smart-booking-manager').'</p></div>';
        if($discarded)echo'<div class="notice notice-warning is-dismissible"><p><strong>'.esc_html__('Se descartaron direcciones no válidas:','smart-booking-manager').'</strong> '.esc_html(implode(', ',$discarded)).'</p></div>';
        if(!$values['admin_email'])echo'<div class="notice notice-error is-dismissible"><p>'.esc_html__('No queda ningún correo válido para recibir las reservas. Nadie recibirá el aviso de reserva nueva.','smart-booking-manager').'</p></div>';
    }

    public static function tools() {
        self::header( __( 'Herramientas', 'smart-booking-manager' ), __( 'Exporta configuraciones, reservas o comprueba las notificaciones.', 'smart-booking-manager' ) );
        self::process_tools();
        $health = SBM_Install::database_health();
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Estado de la base de datos', 'smart-booking-manager' ) . '</h2>';
        if ( ! empty( $health['ok'] ) ) {
            echo '<p><span class="sbm-badge sbm-badge--confirmed">' . esc_html__( 'Correcta', 'smart-booking-manager' ) . '</span> ' . esc_html__( 'Las tablas necesarias para guardar reservas están disponibles.', 'smart-booking-manager' ) . '</p>';
        } else {
            echo '<p><span class="sbm-badge sbm-badge--cancelled">' . esc_html__( 'Requiere reparación', 'smart-booking-manager' ) . '</span></p><ul>';
            foreach ( $health['issues'] as $issue ) { echo '<li>' . esc_html( $issue ) . '</li>'; }
            echo '</ul>';
        }
        echo '<form method="post">'; wp_nonce_field( 'sbm_repair_database', 'sbm_nonce' ); echo '<button class="button button-primary" name="sbm_repair_database" value="1">' . esc_html__( 'Verificar y reparar tablas', 'smart-booking-manager' ) . '</button></form></div>';
        echo '<div class="sbm-columns"><div class="sbm-panel"><h2>' . esc_html__( 'Exportar', 'smart-booking-manager' ) . '</h2><p>' . esc_html__( 'Descarga la configuración reutilizable o las reservas en CSV.', 'smart-booking-manager' ) . '</p><p><a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url('admin.php?page=sbm-tools&sbm_export=config'), 'sbm_export_config' ) ) . '">' . esc_html__( 'Exportar configuración JSON', 'smart-booking-manager' ) . '</a></p><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url('admin.php?page=sbm-tools&sbm_export=bookings'), 'sbm_export_bookings' ) ) . '">' . esc_html__( 'Exportar reservas CSV', 'smart-booking-manager' ) . '</a></p></div><div class="sbm-panel"><h2>' . esc_html__( 'Importar configuración', 'smart-booking-manager' ) . '</h2><form method="post" enctype="multipart/form-data">'; wp_nonce_field('sbm_import_config','sbm_nonce'); echo '<input type="file" name="config_file" accept="application/json" required><p><label><input type="checkbox" name="include_entities" value="1" checked> ' . esc_html__( 'Importar también servicios, profesionales, sedes y horarios', 'smart-booking-manager' ) . '</label></p><button class="button button-primary" name="sbm_import_config" value="1">' . esc_html__( 'Importar', 'smart-booking-manager' ) . '</button></form></div></div>';
        self::email_panel();
        self::footer();
    }

    private static function email_panel() {
        $badges = array(
            'ok'      => array( 'sbm-badge--confirmed', __( 'Correcto', 'smart-booking-manager' ) ),
            'warning' => array( 'sbm-badge--pending', __( 'Revisar', 'smart-booking-manager' ) ),
            'error'   => array( 'sbm-badge--cancelled', __( 'Problema', 'smart-booking-manager' ) ),
            'info'    => array( '', __( 'Info', 'smart-booking-manager' ) ),
        );
        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Entregabilidad del correo', 'smart-booking-manager' ) . '</h2><p class="description">' . esc_html__( 'Comprobaciones que se pueden resolver desde el servidor. No garantizan la entrega, pero detectan las causas más frecuentes de que los mensajes caigan en spam.', 'smart-booking-manager' ) . '</p><div class="sbm-table-wrap"><table class="widefat striped"><tbody>';
        foreach ( SBM_Mailer::diagnostics() as $check ) {
            $badge = $badges[ $check['level'] ] ?? $badges['info'];
            echo '<tr><td style="width:150px"><strong>' . esc_html( $check['label'] ) . '</strong></td><td style="width:110px"><span class="sbm-badge ' . esc_attr( $badge[0] ) . '">' . esc_html( $badge[1] ) . '</span></td><td>' . esc_html( $check['detail'] ) . '</td></tr>';
        }
        echo '</tbody></table></div></div>';

        echo '<div class="sbm-panel"><h2>' . esc_html__( 'Prueba de correo', 'smart-booking-manager' ) . '</h2><p class="description">' . esc_html__( 'Envía un mensaje por la misma ruta que usan las notificaciones reales: mismos encabezados, mismo remitente y mismo formato. Queda registrado en Registros.', 'smart-booking-manager' ) . '</p><form method="post">';
        wp_nonce_field( 'sbm_test_email', 'sbm_nonce' );
        echo '<input type="email" name="test_email" value="' . esc_attr( get_option( 'admin_email' ) ) . '" required><button class="button button-primary" name="sbm_test_email" value="1">' . esc_html__( 'Enviar correo de prueba', 'smart-booking-manager' ) . '</button></form><p class="description">' . esc_html__( 'Si llega, revisa la carpeta de spam y abre el encabezado del mensaje: SPF, DKIM y DMARC deben marcar PASS.', 'smart-booking-manager' ) . '</p></div>';
    }

    private static function process_tools() {
        if(!current_user_can('sbm_manage_settings'))return;
        if(isset($_POST['sbm_repair_database'])&&isset($_POST['sbm_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sbm_nonce'])),'sbm_repair_database')){ $ok=SBM_Install::ensure_schema(true); echo '<div class="notice '.($ok?'notice-success':'notice-error').' is-dismissible"><p>'.esc_html($ok?__('Las tablas fueron verificadas y reparadas correctamente.','smart-booking-manager'):__('No fue posible reparar todas las tablas. Revisa el registro de errores del servidor.','smart-booking-manager')).'</p></div>'; }
        if(isset($_POST['sbm_test_email'])&&isset($_POST['sbm_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sbm_nonce'])),'sbm_test_email')){
            $to=sanitize_email(wp_unslash($_POST['test_email']??''));
            $subject=__('Prueba de Smart Booking Manager','smart-booking-manager');
            $body=sprintf(__("Este es un correo de prueba enviado desde %s.\n\nSi lo recibiste en la bandeja de entrada, la ruta de notificaciones funciona. Si llegó a spam, revisa el diagnóstico de entregabilidad en Herramientas.",'smart-booking-manager'),home_url());
            $result=SBM_Mailer::send($to,$subject,$body);
            SBM_Utils::log(0,'email','test',$result['ok']?'sent':'failed',$subject,SBM_Mailer::log_response($result));
            if($result['ok'])echo'<div class="notice notice-success is-dismissible"><p>'.esc_html(sprintf(__('El servidor aceptó el envío a %1$s desde %2$s. Aceptado no es lo mismo que entregado: confirma que llegó y en qué carpeta.','smart-booking-manager'),$to,$result['from'])).'</p></div>';
            else echo'<div class="notice notice-error is-dismissible"><p><strong>'.esc_html__('No se pudo enviar.','smart-booking-manager').'</strong> '.esc_html($result['error']).'</p></div>';
        }
        if(isset($_POST['sbm_import_config'])&&isset($_POST['sbm_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sbm_nonce'])),'sbm_import_config')&&!empty($_FILES['config_file']['tmp_name'])){ $raw=file_get_contents($_FILES['config_file']['tmp_name']);$data=json_decode($raw,true);if(is_array($data)&&isset($data['settings'])){SBM_Utils::update_settings(self::strip_secrets($data['settings']));if(!empty($_POST['include_entities']))self::import_entities($data);echo'<div class="notice notice-success"><p>'.esc_html__('Configuración importada.','smart-booking-manager').'</p></div>';}else echo'<div class="notice notice-error"><p>'.esc_html__('El archivo no es válido.','smart-booking-manager').'</p></div>'; }
    }

    private static function strip_secrets($settings) {unset($settings['wa_access_token'],$settings['webhook_secret']);return $settings;}
    private static function import_entities($data) {
        global $wpdb;
        $maps=array('service'=>array(),'staff'=>array(),'location'=>array());
        $created=array();
        $definitions=array('services'=>array('sbm_service','service'),'staff'=>array('sbm_staff','staff'),'locations'=>array('sbm_location','location'));
        foreach($definitions as $key=>$definition){
            if(empty($data[$key])||!is_array($data[$key]))continue;
            foreach($data[$key] as $item){
                $id=wp_insert_post(array('post_type'=>$definition[0],'post_status'=>'publish','post_title'=>sanitize_text_field($item['title']??''),'post_content'=>wp_kses_post($item['content']??'')));
                if($id&&!is_wp_error($id)){
                    $old_id=absint($item['id']??0);
                    if($old_id)$maps[$definition[1]][$old_id]=absint($id);
                    $created[]=array('new_id'=>absint($id),'kind'=>$definition[1],'meta'=>is_array($item['meta']??null)?$item['meta']:array());
                }
            }
        }
        foreach($created as $item){
            foreach($item['meta'] as $mk=>$mv){
                $meta_key=sanitize_key($mk);
                if('service'===$item['kind']&&in_array($meta_key,array('_sbm_staff_ids','_sbm_location_ids'),true)){
                    $map_key='_sbm_staff_ids'===$meta_key?'staff':'location';
                    $old_ids=array_values(array_filter(array_map('absint',preg_split('/\s*,\s*/',(string)$mv))));
                    $new_ids=array();foreach($old_ids as $old_id)if(isset($maps[$map_key][$old_id]))$new_ids[]=$maps[$map_key][$old_id];
                    update_post_meta($item['new_id'],$meta_key,implode(',',array_unique($new_ids)));
                }else{
                    update_post_meta($item['new_id'],$meta_key,is_scalar($mv)?sanitize_text_field((string)$mv):sanitize_text_field(wp_json_encode($mv)));
                }
            }
        }
        if(!empty($data['schedules'])&&is_array($data['schedules'])){
            $wpdb->query('DELETE FROM '.SBM_Utils::table('schedules'));
            foreach($data['schedules'] as $r){
                $type=sanitize_key($r['entity_type']??'global');$old=absint($r['entity_id']??0);$entity_id=0;
                if('global'!==$type){if(!isset($maps[$type][$old]))continue;$entity_id=$maps[$type][$old];}
                $wpdb->insert(SBM_Utils::table('schedules'),array('entity_type'=>$type,'entity_id'=>$entity_id,'weekday'=>min(7,max(1,absint($r['weekday']??1))),'start_time'=>sanitize_text_field($r['start_time']??'09:00:00'),'end_time'=>sanitize_text_field($r['end_time']??'18:00:00'),'is_active'=>empty($r['is_active'])?0:1),array('%s','%d','%d','%s','%s','%d'));
            }
        }
        if(!empty($data['exceptions'])&&is_array($data['exceptions'])){
            $wpdb->query('DELETE FROM '.SBM_Utils::table('exceptions'));
            foreach($data['exceptions'] as $r){
                $type=sanitize_key($r['entity_type']??'global');$old=absint($r['entity_id']??0);$entity_id=0;
                if('global'!==$type){if(!isset($maps[$type][$old]))continue;$entity_id=$maps[$type][$old];}
                $wpdb->insert(SBM_Utils::table('exceptions'),array('entity_type'=>$type,'entity_id'=>$entity_id,'exception_date'=>sanitize_text_field($r['exception_date']??''),'start_time'=>empty($r['start_time'])?null:sanitize_text_field($r['start_time']),'end_time'=>empty($r['end_time'])?null:sanitize_text_field($r['end_time']),'kind'=>'blocked','label'=>sanitize_text_field($r['label']??'')),array('%s','%d','%s','%s','%s','%s','%s'));
            }
        }
        SBM_Utils::bump_data_version();
        SBM_Utils::bump_availability_version();
    }

    public static function maybe_export() {
        if(!is_admin()||!current_user_can('sbm_manage_settings')||empty($_GET['page'])||'sbm-tools'!==$_GET['page']||empty($_GET['sbm_export']))return;
        $type=sanitize_key($_GET['sbm_export']);if(!wp_verify_nonce($_GET['_wpnonce']??'','sbm_export_'.$type))wp_die(esc_html__('Enlace no válido.','smart-booking-manager'));
        if('config'===$type)self::export_config();if('bookings'===$type)self::export_bookings();
    }

    private static function export_config() {global $wpdb;$data=array('plugin'=>'smart-booking-manager','version'=>SBM_VERSION,'exported_at'=>gmdate('c'),'settings'=>self::strip_secrets(SBM_Utils::settings()),'services'=>self::export_posts('sbm_service'),'staff'=>self::export_posts('sbm_staff'),'locations'=>self::export_posts('sbm_location'),'schedules'=>$wpdb->get_results('SELECT entity_type,entity_id,weekday,start_time,end_time,is_active FROM '.SBM_Utils::table('schedules'),ARRAY_A),'exceptions'=>$wpdb->get_results('SELECT entity_type,entity_id,exception_date,start_time,end_time,kind,label FROM '.SBM_Utils::table('exceptions'),ARRAY_A));nocache_headers();header('Content-Type: application/json');header('Content-Disposition: attachment; filename=smart-booking-config-'.gmdate('Ymd-His').'.json');echo wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;}
    private static function export_posts($type) {$out=array();foreach(get_posts(array('post_type'=>$type,'post_status'=>'any','numberposts'=>-1)) as $p){$meta=array();foreach(get_post_meta($p->ID) as $k=>$v)if(0===strpos($k,'_sbm_'))$meta[$k]=maybe_unserialize($v[0]);$out[]=array('id'=>$p->ID,'title'=>$p->post_title,'content'=>$p->post_content,'meta'=>$meta);}return$out;}
    private static function export_bookings() {global $wpdb;$rows=$wpdb->get_results('SELECT * FROM '.SBM_Utils::table('bookings').' ORDER BY start_at DESC',ARRAY_A);nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename=smart-booking-reservas-'.gmdate('Ymd-His').'.csv');$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");if($rows){fputcsv($f,array_keys($rows[0]));foreach($rows as $r)fputcsv($f,$r);}fclose($f);exit;}

    public static function logs() {
        global $wpdb; self::header(__( 'Registros de notificaciones','smart-booking-manager'),__( 'Últimos 300 intentos de correo, WhatsApp y webhook.','smart-booking-manager'));
        $rows=$wpdb->get_results('SELECT * FROM '.SBM_Utils::table('logs').' ORDER BY id DESC LIMIT 300');echo'<div class="sbm-table-wrap"><table class="widefat striped"><thead><tr><th>ID</th><th>'.esc_html__('Reserva','smart-booking-manager').'</th><th>'.esc_html__('Canal','smart-booking-manager').'</th><th>'.esc_html__('Evento','smart-booking-manager').'</th><th>'.esc_html__('Estado','smart-booking-manager').'</th><th>'.esc_html__('Fecha','smart-booking-manager').'</th><th>'.esc_html__('Respuesta','smart-booking-manager').'</th></tr></thead><tbody>';foreach($rows as $r)echo'<tr><td>'.absint($r->id).'</td><td>#'.absint($r->booking_id).'</td><td>'.esc_html($r->channel).'</td><td>'.esc_html($r->event).'</td><td><span class="sbm-badge">'.esc_html($r->status).'</span></td><td>'.esc_html($r->created_at).'</td><td><details><summary>'.esc_html__('Ver','smart-booking-manager').'</summary><pre>'.esc_html($r->response).'</pre></details></td></tr>';if(!$rows)echo'<tr><td colspan="7">'.esc_html__('Todavía no hay registros.','smart-booking-manager').'</td></tr>';echo'</tbody></table></div>';self::footer();
    }
}

add_action( 'admin_init', array( 'SBM_Admin', 'maybe_export' ) );
