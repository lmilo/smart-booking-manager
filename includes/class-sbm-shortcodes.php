<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_Shortcodes {
    private static $localized_with_config = false;
    public static function register() {
        add_shortcode( 'smart_booking', array( __CLASS__, 'booking' ) );
        add_shortcode( 'smart_booking_manage', array( __CLASS__, 'manage' ) );
        add_shortcode( 'smart_booking_button', array( __CLASS__, 'button' ) );
    }

    public static function assets() {
        wp_register_style( 'sbm-frontend', SBM_URL . 'assets/css/frontend.css', array(), SBM_VERSION );
        wp_register_script( 'sbm-frontend', SBM_URL . 'assets/js/frontend.js', array(), SBM_VERSION, true );
    }

    private static function enqueue( $include_config = false, $include_script = true ) {
        // En temas de bloques el shortcode se renderiza antes de wp_enqueue_scripts: sin registrar aqui,
        // wp_localize_script() falla en silencio y SBM_DATA no llega al navegador.
        if ( ! wp_script_is( 'sbm-frontend', 'registered' ) ) { self::assets(); }
        $s = SBM_Utils::settings();
        wp_enqueue_style( 'sbm-frontend' );
        if ( ! $include_script ) { return; }
        wp_enqueue_script( 'sbm-frontend' );
        self::$localized_with_config = self::$localized_with_config || $include_config;
        $tz = SBM_Utils::timezone();
        $today = new DateTimeImmutable( 'today', $tz );
        wp_localize_script( 'sbm-frontend', 'SBM_DATA', array(
            'restUrl' => esc_url_raw( rest_url( SBM_REST::NS . '/' ) ),
            'primaryColor' => $s['primary_color'], 'secondaryColor' => $s['secondary_color'],
            'minDate' => $today->format( 'Y-m-d' ),
            'maxDate' => $today->modify( '+' . absint( $s['max_days_ahead'] ) . ' days' )->format( 'Y-m-d' ),
            'config' => self::$localized_with_config ? SBM_REST::config_data() : null,
            'strings' => array(
                'loading' => __( 'Cargando…', 'smart-booking-manager' ),
                'selectService' => __( 'Selecciona primero un servicio.', 'smart-booking-manager' ),
                'selectSlot' => __( 'Selecciona un horario disponible.', 'smart-booking-manager' ),
                'noSlots' => __( 'No hay horarios disponibles para esta fecha.', 'smart-booking-manager' ),
                'nextAvailable' => __( 'Próximas fechas disponibles:', 'smart-booking-manager' ),
                'error' => __( 'Ocurrió un error. Revisa los datos e inténtalo otra vez.', 'smart-booking-manager' ),
                'sending' => __( 'Guardando reserva…', 'smart-booking-manager' ),
            ),
        ) );
    }

    public static function booking( $atts ) {
        self::enqueue( true, true );
        $atts = shortcode_atts( array( 'service' => 0, 'staff' => 0, 'location' => 0, 'layout' => 'steps' ), $atts, 'smart_booking' );
        $uid = wp_unique_id( 'sbm-booking-' );
        ob_start();
        ?>
        <div id="<?php echo esc_attr( $uid ); ?>" class="sbm-booking" data-service="<?php echo absint( $atts['service'] ); ?>" data-staff="<?php echo absint( $atts['staff'] ); ?>" data-location="<?php echo absint( $atts['location'] ); ?>" data-layout="<?php echo esc_attr( $atts['layout'] ); ?>">
            <div class="sbm-progress" aria-label="<?php esc_attr_e( 'Progreso de la reserva', 'smart-booking-manager' ); ?>">
                <span class="is-active">1. <?php esc_html_e( 'Servicio', 'smart-booking-manager' ); ?></span>
                <span>2. <?php esc_html_e( 'Fecha y hora', 'smart-booking-manager' ); ?></span>
                <span>3. <?php esc_html_e( 'Tus datos', 'smart-booking-manager' ); ?></span>
            </div>
            <form class="sbm-form" novalidate>
                <section class="sbm-step is-active" data-step="1">
                    <h2><?php esc_html_e( 'Elige tu cita', 'smart-booking-manager' ); ?></h2>
                    <div class="sbm-grid">
                        <label><span><?php esc_html_e( 'Servicio', 'smart-booking-manager' ); ?> *</span><select name="service_id" required><option value=""><?php esc_html_e( 'Seleccionar servicio', 'smart-booking-manager' ); ?></option></select></label>
                        <label class="sbm-location-field"><span><?php esc_html_e( 'Sede', 'smart-booking-manager' ); ?></span><select name="location_id"><option value="0"><?php esc_html_e( 'Cualquier sede', 'smart-booking-manager' ); ?></option></select></label>
                        <label class="sbm-staff-field"><span><?php esc_html_e( 'Profesional', 'smart-booking-manager' ); ?></span><select name="staff_id"><option value="0"><?php esc_html_e( 'Cualquier profesional', 'smart-booking-manager' ); ?></option></select></label>
                    </div>
                    <div class="sbm-service-summary" hidden></div>
                    <div class="sbm-actions"><button type="button" class="sbm-button sbm-next" data-next="2"><?php esc_html_e( 'Continuar', 'smart-booking-manager' ); ?></button></div>
                </section>
                <section class="sbm-step" data-step="2">
                    <h2><?php esc_html_e( 'Selecciona fecha y hora', 'smart-booking-manager' ); ?></h2>
                    <label class="sbm-date"><span><?php esc_html_e( 'Fecha', 'smart-booking-manager' ); ?> *</span><input type="date" name="date" required></label>
                    <div class="sbm-slots" role="radiogroup" aria-label="<?php esc_attr_e( 'Horarios disponibles', 'smart-booking-manager' ); ?>"><p><?php esc_html_e( 'Selecciona una fecha para ver los horarios.', 'smart-booking-manager' ); ?></p></div>
                    <input type="hidden" name="start_at" required>
                    <div class="sbm-actions"><button type="button" class="sbm-button sbm-button--light sbm-back" data-back="1"><?php esc_html_e( 'Atrás', 'smart-booking-manager' ); ?></button><button type="button" class="sbm-button sbm-next" data-next="3"><?php esc_html_e( 'Continuar', 'smart-booking-manager' ); ?></button></div>
                </section>
                <section class="sbm-step" data-step="3">
                    <h2><?php esc_html_e( 'Completa tus datos', 'smart-booking-manager' ); ?></h2>
                    <div class="sbm-grid">
                        <label><span><?php esc_html_e( 'Nombre completo', 'smart-booking-manager' ); ?> *</span><input type="text" name="customer_name" autocomplete="name" required></label>
                        <label><span><?php esc_html_e( 'Correo electrónico', 'smart-booking-manager' ); ?> *</span><input type="email" name="customer_email" autocomplete="email" required></label>
                        <label><span><?php esc_html_e( 'Teléfono / WhatsApp', 'smart-booking-manager' ); ?> *</span><input type="tel" name="customer_phone" autocomplete="tel" required></label>
                        <label class="sbm-full"><span><?php esc_html_e( 'Comentarios', 'smart-booking-manager' ); ?></span><textarea name="notes" rows="3"></textarea></label>
                        <label class="sbm-honeypot" aria-hidden="true"><span>Website</span><input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                    </div>
                    <label class="sbm-consent"><input type="checkbox" name="consent" required> <span><?php esc_html_e( 'Acepto que mis datos sean utilizados para gestionar esta reserva y recibir sus notificaciones.', 'smart-booking-manager' ); ?> *</span></label>
                    <div class="sbm-review"></div>
                    <div class="sbm-actions"><button type="button" class="sbm-button sbm-button--light sbm-back" data-back="2"><?php esc_html_e( 'Atrás', 'smart-booking-manager' ); ?></button><button type="submit" class="sbm-button sbm-submit"><?php esc_html_e( 'Confirmar reserva', 'smart-booking-manager' ); ?></button></div>
                </section>
            </form>
            <div class="sbm-message" role="status" aria-live="polite"></div>
            <div class="sbm-last-booking" hidden><a class="sbm-button sbm-button--light" href="#"><?php esc_html_e( 'Gestionar mi última reserva', 'smart-booking-manager' ); ?></a></div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function button( $atts ) {
        self::enqueue( false, false );
        $atts = shortcode_atts( array( 'text' => __( 'Reservar cita', 'smart-booking-manager' ), 'service' => 0 ), $atts, 'smart_booking_button' );
        $url = SBM_Utils::page_url( 'booking_page_id' );
        if ( $atts['service'] ) { $url = add_query_arg( 'service', absint( $atts['service'] ), $url ); }
        return '<a class="sbm-button sbm-link-button" href="' . esc_url( $url ) . '">' . esc_html( $atts['text'] ) . '</a>';
    }

    private static function public_action_form( $booking, $action, $label, $class = '', $confirm = '' ) {
        $signature = SBM_Utils::action_signature( $booking->public_token, $action );
        $attrs = $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '';
        return '<form method="post" class="sbm-public-action-form"' . $attrs . '>'
            . '<input type="hidden" name="sbm_token" value="' . esc_attr( $booking->public_token ) . '">'
            . '<input type="hidden" name="sbm_action" value="' . esc_attr( $action ) . '">'
            . '<input type="hidden" name="sbm_sig" value="' . esc_attr( $signature ) . '">'
            . '<button type="submit" class="sbm-button ' . esc_attr( $class ) . '" name="sbm_do_action" value="1">' . esc_html( $label ) . '</button>'
            . '</form>';
    }

    private static function recovery_form( $error = '' ) {
        ob_start();
        ?>
        <div class="sbm-recovery">
            <?php if ( $error ) : ?><div class="sbm-notice sbm-notice--error"><?php echo esc_html( $error ); ?></div><?php endif; ?>
            <div class="sbm-manage-card">
                <h2><?php esc_html_e( 'Gestionar una reserva anterior', 'smart-booking-manager' ); ?></h2>
                <p><?php esc_html_e( 'Escribe el mismo correo y teléfono utilizados al reservar. Podrás abrir tu reserva aunque hayas cerrado el navegador.', 'smart-booking-manager' ); ?></p>
                <div class="sbm-last-booking" hidden><p><a class="sbm-button" href="#"><?php esc_html_e( 'Abrir mi última reserva guardada', 'smart-booking-manager' ); ?></a></p></div>
                <form class="sbm-recovery-form">
                    <div class="sbm-grid">
                        <label><span><?php esc_html_e( 'Correo electrónico', 'smart-booking-manager' ); ?> *</span><input type="email" name="customer_email" autocomplete="email" required></label>
                        <label><span><?php esc_html_e( 'Teléfono / WhatsApp', 'smart-booking-manager' ); ?> *</span><input type="tel" name="customer_phone" autocomplete="tel" required></label>
                    </div>
                    <div class="sbm-actions"><button type="submit" class="sbm-button"><?php esc_html_e( 'Buscar mi reserva', 'smart-booking-manager' ); ?></button></div>
                </form>
            </div>
            <div class="sbm-message" role="status" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function manage() {
        self::enqueue( false, true );
        $token = isset( $_GET['sbm_token'] ) ? sanitize_text_field( wp_unslash( $_GET['sbm_token'] ) ) : '';
        if ( ! $token ) { return self::recovery_form(); }
        $booking = SBM_REST::booking_by_token( $token );
        if ( ! $booking ) { return self::recovery_form( __( 'No encontramos ese enlace. Recupera la reserva con tus datos.', 'smart-booking-manager' ) ); }
        $vars = SBM_Utils::booking_vars( $booking );
        $notice = isset( $_GET['sbm_notice'] ) ? sanitize_key( $_GET['sbm_notice'] ) : '';
        $requested_action = isset( $_GET['sbm_action'] ) ? sanitize_key( $_GET['sbm_action'] ) : '';
        $requested_sig = isset( $_GET['sbm_sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sbm_sig'] ) ) : '';
        $show_action_prompt = in_array( $requested_action, array( 'confirm', 'cancel' ), true ) && SBM_Utils::valid_action_signature( $token, $requested_action, $requested_sig );
        ob_start();
        ?>
        <div class="sbm-manage" data-token="<?php echo esc_attr( $token ); ?>" data-service="<?php echo absint( $booking->service_id ); ?>" data-staff="<?php echo absint( $booking->staff_id ); ?>" data-location="<?php echo absint( $booking->location_id ); ?>">
            <?php if ( 'confirmed' === $notice ) : ?><div class="sbm-notice sbm-notice--success"><?php esc_html_e( 'La reserva fue confirmada.', 'smart-booking-manager' ); ?></div><?php endif; ?>
            <?php if ( 'cancelled' === $notice ) : ?><div class="sbm-notice sbm-notice--success"><?php esc_html_e( 'La reserva fue cancelada.', 'smart-booking-manager' ); ?></div><?php endif; ?>
            <?php if ( 'too_late' === $notice ) : ?><div class="sbm-notice sbm-notice--error"><?php esc_html_e( 'Ya no es posible realizar ese cambio.', 'smart-booking-manager' ); ?></div><?php endif; ?>
            <?php if ( $show_action_prompt ) : ?>
                <div class="sbm-action-prompt">
                    <h2><?php echo esc_html( 'confirm' === $requested_action ? __( 'Confirmar reserva', 'smart-booking-manager' ) : __( 'Cancelar reserva', 'smart-booking-manager' ) ); ?></h2>
                    <p><?php echo esc_html( 'confirm' === $requested_action ? __( 'Revisa los datos y confirma la reserva.', 'smart-booking-manager' ) : __( 'Esta acción cancelará la reserva y liberará el horario.', 'smart-booking-manager' ) ); ?></p>
                    <?php
                    if ( 'confirm' === $requested_action && 'pending' === $booking->status ) {
                        echo self::public_action_form( $booking, 'confirm', __( 'Sí, confirmar reserva', 'smart-booking-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } elseif ( 'cancel' === $requested_action && in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) {
                        echo self::public_action_form( $booking, 'cancel', __( 'Sí, cancelar reserva', 'smart-booking-manager' ), 'sbm-button--danger', __( '¿Seguro que deseas cancelar esta reserva?', 'smart-booking-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } else {
                        echo '<p>' . esc_html__( 'La acción ya no está disponible para esta reserva.', 'smart-booking-manager' ) . '</p>';
                    }
                    ?>
                </div>
            <?php endif; ?>
            <div class="sbm-manage-card">
                <h2><?php esc_html_e( 'Tu reserva', 'smart-booking-manager' ); ?></h2>
                <dl>
                    <div><dt><?php esc_html_e( 'Servicio', 'smart-booking-manager' ); ?></dt><dd><?php echo esc_html( $vars['{{service}}'] ); ?></dd></div>
                    <div><dt><?php esc_html_e( 'Fecha', 'smart-booking-manager' ); ?></dt><dd><?php echo esc_html( $vars['{{date}}'] . ' · ' . $vars['{{time}}'] ); ?></dd></div>
                    <div><dt><?php esc_html_e( 'Profesional', 'smart-booking-manager' ); ?></dt><dd><?php echo esc_html( $vars['{{staff}}'] ); ?></dd></div>
                    <div><dt><?php esc_html_e( 'Sede', 'smart-booking-manager' ); ?></dt><dd><?php echo esc_html( $vars['{{location}}'] ); ?></dd></div>
                    <div><dt><?php esc_html_e( 'Estado', 'smart-booking-manager' ); ?></dt><dd><span class="sbm-status sbm-status--<?php echo esc_attr( $booking->status ); ?>"><?php echo esc_html( SBM_Utils::status_label( $booking->status ) ); ?></span></dd></div>
                </dl>
                <div class="sbm-manage-actions">
                    <?php if ( 'pending' === $booking->status ) : ?><?php echo self::public_action_form( $booking, 'confirm', __( 'Confirmar reserva', 'smart-booking-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php endif; ?>
                    <?php if ( in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) : ?>
                        <button type="button" class="sbm-button sbm-button--light sbm-toggle-reschedule"><?php esc_html_e( 'Reprogramar', 'smart-booking-manager' ); ?></button>
                        <?php echo self::public_action_form( $booking, 'cancel', __( 'Cancelar', 'smart-booking-manager' ), 'sbm-button--danger', __( '¿Seguro que deseas cancelar esta reserva?', 'smart-booking-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </div>
                <?php if ( in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) : ?>
                    <div class="sbm-reschedule" hidden>
                        <h3><?php esc_html_e( 'Selecciona una nueva fecha', 'smart-booking-manager' ); ?></h3>
                        <input type="date" class="sbm-reschedule-date">
                        <div class="sbm-slots"></div>
                        <input type="hidden" class="sbm-reschedule-start">
                        <button type="button" class="sbm-button sbm-reschedule-submit"><?php esc_html_e( 'Guardar nueva fecha', 'smart-booking-manager' ); ?></button>
                    </div>
                <?php endif; ?>
            </div>
            <div class="sbm-message" role="status" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function handle_public_action() {
        if ( ! empty( $_GET['sbm_token'] ) || ! empty( $_POST['sbm_token'] ) ) { nocache_headers(); }
        if ( empty( $_POST['sbm_do_action'] ) ) { return; }
        $token = isset( $_POST['sbm_token'] ) ? sanitize_text_field( wp_unslash( $_POST['sbm_token'] ) ) : '';
        $action = isset( $_POST['sbm_action'] ) ? sanitize_key( wp_unslash( $_POST['sbm_action'] ) ) : '';
        $signature = isset( $_POST['sbm_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sbm_sig'] ) ) : '';
        if ( ! $token || ! in_array( $action, array( 'confirm', 'cancel' ), true ) || ! SBM_Utils::valid_action_signature( $token, $action, $signature ) ) { return; }
        $booking = SBM_REST::booking_by_token( $token );
        if ( ! $booking ) { return; }
        global $wpdb;
        $notice = '';
        if ( 'confirm' === $action && 'pending' === $booking->status ) {
            $wpdb->update( SBM_Utils::table( 'bookings' ), array( 'status' => 'confirmed', 'updated_at' => SBM_Utils::now_mysql() ), array( 'id' => $booking->id ), array( '%s','%s' ), array( '%d' ) );
            SBM_Utils::bump_availability_version();
            $booking = SBM_REST::booking_by_id( $booking->id );
            SBM_Notifications::dispatch( 'confirmed', $booking );
            do_action( 'sbm_booking_confirmed', $booking );
            $notice = 'confirmed';
        } elseif ( 'cancel' === $action && in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) {
            if ( SBM_REST::within_change_window( $booking, 'cancel_limit_hours' ) ) {
                $wpdb->update( SBM_Utils::table( 'bookings' ), array( 'status' => 'cancelled', 'updated_at' => SBM_Utils::now_mysql() ), array( 'id' => $booking->id ), array( '%s','%s' ), array( '%d' ) );
                SBM_Utils::bump_availability_version();
                $booking = SBM_REST::booking_by_id( $booking->id );
                SBM_Notifications::dispatch( 'cancelled', $booking );
                do_action( 'sbm_booking_cancelled', $booking );
                $notice = 'cancelled';
            } else { $notice = 'too_late'; }
        }
        if ( $notice ) {
            wp_safe_redirect( add_query_arg( array( 'sbm_token' => $token, 'sbm_notice' => $notice ), SBM_Utils::page_url( 'manage_page_id' ) ) );
            exit;
        }
    }
}
