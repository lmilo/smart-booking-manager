<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SBM_Entities {
    private static $public_items_cache = array();
    public static function register() {
        self::post_type( 'sbm_service', __( 'Servicios', 'smart-booking-manager' ), __( 'Servicio', 'smart-booking-manager' ), 'dashicons-calendar-alt' );
        self::post_type( 'sbm_staff', __( 'Profesionales', 'smart-booking-manager' ), __( 'Profesional', 'smart-booking-manager' ), 'dashicons-businessperson' );
        self::post_type( 'sbm_location', __( 'Sedes', 'smart-booking-manager' ), __( 'Sede', 'smart-booking-manager' ), 'dashicons-location-alt' );
    }

    private static function post_type( $type, $plural, $single, $icon ) {
        register_post_type( $type, array(
            'labels' => array(
                'name' => $plural, 'singular_name' => $single, 'add_new_item' => sprintf( __( 'Añadir %s', 'smart-booking-manager' ), strtolower( $single ) ),
                'edit_item' => sprintf( __( 'Editar %s', 'smart-booking-manager' ), strtolower( $single ) ),
            ),
            'public' => false, 'show_ui' => true, 'show_in_menu' => 'smart-booking-manager',
            'supports' => array( 'title', 'editor', 'thumbnail' ), 'menu_icon' => $icon,
            'show_in_rest' => false, 'capability_type' => array( 'sbm_entity', 'sbm_entities' ), 'map_meta_cap' => true,
        ) );
    }

    public static function meta_boxes() {
        add_meta_box( 'sbm_service_details', __( 'Configuración del servicio', 'smart-booking-manager' ), array( __CLASS__, 'service_box' ), 'sbm_service', 'normal', 'high' );
        add_meta_box( 'sbm_staff_details', __( 'Configuración del profesional', 'smart-booking-manager' ), array( __CLASS__, 'staff_box' ), 'sbm_staff', 'normal', 'high' );
        add_meta_box( 'sbm_location_details', __( 'Datos de la sede', 'smart-booking-manager' ), array( __CLASS__, 'location_box' ), 'sbm_location', 'normal', 'high' );
    }

    private static function field( $label, $name, $value, $type = 'text', $help = '' ) {
        echo '<p><label><strong>' . esc_html( $label ) . '</strong></label><br>';
        if ( 'textarea' === $type ) {
            echo '<textarea class="widefat" rows="3" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea>';
        } else {
            $extra = '';
            if ( 'number' === $type ) {
                $extra = ' min="0" step="' . ( 'sbm_price' === $name ? '0.01' : '1' ) . '"';
            }
            echo '<input class="widefat" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra son atributos literales construidos arriba.
        }
        if ( $help ) { echo '<small>' . esc_html( $help ) . '</small>'; }
        echo '</p>';
    }


    private static function multi_select( $label, $name, $selected, $post_type, $empty_help ) {
        $selected = array_values( array_filter( array_map( 'absint', (array) $selected ) ) );
        $items    = self::public_items( $post_type );
        $field_id = sanitize_html_class( 'sbm_relation_' . $name );

        echo '<div class="sbm-relation-field" id="' . esc_attr( $field_id ) . '">';
        echo '<div class="sbm-relation-field__head"><strong>' . esc_html( $label ) . '</strong>';
        if ( $items ) {
            echo '<span class="sbm-relation-field__actions">';
            echo '<button type="button" class="button-link sbm-relation-select-all">' . esc_html__( 'Seleccionar todas', 'smart-booking-manager' ) . '</button>';
            echo '<span aria-hidden="true"> · </span>';
            echo '<button type="button" class="button-link sbm-relation-clear">' . esc_html__( 'Limpiar', 'smart-booking-manager' ) . '</button>';
            echo '</span>';
        }
        echo '</div>';

        if ( $items ) {
            echo '<div class="sbm-relation-options">';
            foreach ( $items as $item ) {
                $item_id = (int) $item->ID;
                echo '<label class="sbm-relation-option">';
                echo '<input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . absint( $item_id ) . '" ' . checked( in_array( $item_id, $selected, true ), true, false ) . '> ';
                echo '<span>' . esc_html( get_the_title( $item ) ) . '</span>';
                echo '</label>';
            }
            echo '</div>';
        } else {
            echo '<p class="sbm-relation-empty">' . esc_html__( 'No hay elementos activos disponibles.', 'smart-booking-manager' ) . '</p>';
        }

        self::coverage_hint( $items, $selected, $post_type, $empty_help );
        echo '</div>';
    }

    /**
     * La regla «sin selección se permiten todas» es implícita: al crear una sede o un
     * profesional nuevo desaparece en silencio de los servicios que ya tenían una
     * selección concreta. El aviso hace visible ese efecto donde se decide.
     */
    private static function coverage_hint( $items, $selected, $post_type, $empty_help ) {
        $total = count( $items );
        if ( ! $total ) {
            echo '<small>' . esc_html( $empty_help ) . '</small>';
            return;
        }

        $marked = count( array_intersect( $selected, array_map( 'intval', wp_list_pluck( $items, 'ID' ) ) ) );
        $noun   = 'sbm_location' === $post_type
            ? __( 'sedes activas', 'smart-booking-manager' )
            : __( 'profesionales activos', 'smart-booking-manager' );

        // Las plantillas viajan en data-* para que el JS recalcule el aviso al marcar
        // casillas o usar «Seleccionar todas» sin esperar a guardar.
        $templates = array(
            'none'    => sprintf( __( 'Sin selección: se permiten todas las %s (%%total%%). Las que crees más adelante también se incluirán.', 'smart-booking-manager' ), $noun ),
            'partial' => sprintf( __( 'Aplican %%marked%% de %%total%% %s. Las que no estén marcadas no aparecen en el formulario de reserva.', 'smart-booking-manager' ), $noun ),
            'all'     => sprintf( __( 'Aplican las %%total%% %s de hoy. Si creas una nueva, no se incluirá aquí hasta que la marques.', 'smart-booking-manager' ), $noun ),
        );

        $state = ! $marked ? 'none' : ( $marked < $total ? 'partial' : 'all' );

        printf(
            '<small class="sbm-relation-coverage%1$s" data-none="%2$s" data-partial="%3$s" data-all="%4$s">%5$s</small>',
            'none' === $state ? '' : ' sbm-relation-coverage--warning',
            esc_attr( $templates['none'] ),
            esc_attr( $templates['partial'] ),
            esc_attr( $templates['all'] ),
            esc_html( str_replace( array( '%marked%', '%total%' ), array( $marked, $total ), $templates[ $state ] ) )
        );
    }

    private static function meta_ids( $post_id, $key ) {
        $raw = (string) get_post_meta( $post_id, $key, true );
        return $raw ? array_values( array_filter( array_map( 'absint', preg_split( '/\s*,\s*/', $raw ) ) ) ) : array();
    }

    public static function service_box( $post ) {
        wp_nonce_field( 'sbm_save_entity', 'sbm_entity_nonce' );
        self::field( __( 'Duración (minutos)', 'smart-booking-manager' ), 'sbm_duration', get_post_meta( $post->ID, '_sbm_duration', true ) ?: 60, 'number' );
        self::field( __( 'Precio', 'smart-booking-manager' ), 'sbm_price', get_post_meta( $post->ID, '_sbm_price', true ) ?: 0, 'number' );
        self::field( __( 'Descanso posterior (minutos)', 'smart-booking-manager' ), 'sbm_buffer_after', get_post_meta( $post->ID, '_sbm_buffer_after', true ) ?: 0, 'number' );
        self::field( __( 'Capacidad por horario', 'smart-booking-manager' ), 'sbm_capacity', get_post_meta( $post->ID, '_sbm_capacity', true ) ?: 1, 'number' );
        self::multi_select( __( 'Profesionales permitidos', 'smart-booking-manager' ), 'sbm_staff_ids', self::meta_ids( $post->ID, '_sbm_staff_ids' ), 'sbm_staff', __( 'Marca uno o varios profesionales. Sin selección se permiten todos los profesionales activos.', 'smart-booking-manager' ) );
        self::multi_select( __( 'Sedes permitidas', 'smart-booking-manager' ), 'sbm_location_ids', self::meta_ids( $post->ID, '_sbm_location_ids' ), 'sbm_location', __( 'Marca una o varias sedes. Sin selección se permiten todas las sedes activas.', 'smart-booking-manager' ) );
        echo '<p><label><input type="checkbox" name="sbm_active" value="1" ' . checked( '0' !== get_post_meta( $post->ID, '_sbm_active', true ), true, false ) . '> ' . esc_html__( 'Servicio activo', 'smart-booking-manager' ) . '</label></p>';
    }

    public static function staff_box( $post ) {
        wp_nonce_field( 'sbm_save_entity', 'sbm_entity_nonce' );
        self::field( __( 'Correo', 'smart-booking-manager' ), 'sbm_email', get_post_meta( $post->ID, '_sbm_email', true ), 'email' );
        self::field( __( 'Teléfono / WhatsApp', 'smart-booking-manager' ), 'sbm_phone', get_post_meta( $post->ID, '_sbm_phone', true ) );
        self::field( __( 'ID de usuario WordPress', 'smart-booking-manager' ), 'sbm_user_id', get_post_meta( $post->ID, '_sbm_user_id', true ), 'number' );
        self::field( __( 'Enlace de videollamada', 'smart-booking-manager' ), 'sbm_meeting_url', get_post_meta( $post->ID, '_sbm_meeting_url', true ), 'url' );
        echo '<p><label><input type="checkbox" name="sbm_active" value="1" ' . checked( '0' !== get_post_meta( $post->ID, '_sbm_active', true ), true, false ) . '> ' . esc_html__( 'Profesional activo', 'smart-booking-manager' ) . '</label></p>';
    }

    public static function location_box( $post ) {
        wp_nonce_field( 'sbm_save_entity', 'sbm_entity_nonce' );
        self::field( __( 'Dirección', 'smart-booking-manager' ), 'sbm_address', get_post_meta( $post->ID, '_sbm_address', true ), 'textarea' );
        self::field( __( 'Correo', 'smart-booking-manager' ), 'sbm_email', get_post_meta( $post->ID, '_sbm_email', true ), 'email' );
        self::field( __( 'Teléfono / WhatsApp', 'smart-booking-manager' ), 'sbm_phone', get_post_meta( $post->ID, '_sbm_phone', true ) );
        self::field( __( 'Enlace de mapa', 'smart-booking-manager' ), 'sbm_map_url', get_post_meta( $post->ID, '_sbm_map_url', true ), 'url' );
        echo '<p><label><input type="checkbox" name="sbm_active" value="1" ' . checked( '0' !== get_post_meta( $post->ID, '_sbm_active', true ), true, false ) . '> ' . esc_html__( 'Sede activa', 'smart-booking-manager' ) . '</label></p>';
    }

    public static function save_meta( $post_id, $post ) {
        if ( ! in_array( $post->post_type, array( 'sbm_service', 'sbm_staff', 'sbm_location' ), true ) ) { return; }
        if ( ! isset( $_POST['sbm_entity_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sbm_entity_nonce'] ) ), 'sbm_save_entity' ) ) { return; }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
        if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }

        $fields = array(
            'duration' => 'absint', 'price' => 'floatval', 'buffer_after' => 'absint', 'capacity' => 'absint',
            'email' => 'sanitize_email',
            'phone' => 'sanitize_text_field', 'user_id' => 'absint', 'meeting_url' => 'esc_url_raw',
            'address' => 'sanitize_textarea_field', 'map_url' => 'esc_url_raw',
        );
        foreach ( $fields as $key => $callback ) {
            if ( isset( $_POST[ 'sbm_' . $key ] ) ) {
                update_post_meta( $post_id, '_sbm_' . $key, call_user_func( $callback, wp_unslash( $_POST[ 'sbm_' . $key ] ) ) );
            }
        }
        if ( 'sbm_service' === $post->post_type ) {
            foreach ( array( 'staff_ids', 'location_ids' ) as $relation_key ) {
                $raw_ids = isset( $_POST[ 'sbm_' . $relation_key ] ) ? (array) wp_unslash( $_POST[ 'sbm_' . $relation_key ] ) : array();
                $ids     = array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) );
                update_post_meta( $post_id, '_sbm_' . $relation_key, implode( ',', $ids ) );
            }
        }
        update_post_meta( $post_id, '_sbm_active', isset( $_POST['sbm_active'] ) ? '1' : '0' );
        self::invalidate_cache( $post_id );
    }

    public static function public_items( $type ) {
        if ( isset( self::$public_items_cache[ $type ] ) ) { return self::$public_items_cache[ $type ]; }
        $posts = get_posts( array(
            'post_type' => $type,
            'post_status' => 'publish',
            'numberposts' => -1,
            'orderby' => 'menu_order title',
            'order' => 'ASC',
            'no_found_rows' => true,
            'update_post_term_cache' => false,
            'suppress_filters' => false,
        ) );
        if ( $posts ) { update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) ); }
        self::$public_items_cache[ $type ] = array_values( array_filter( $posts, function( $p ) {
            return '0' !== get_post_meta( $p->ID, '_sbm_active', true );
        } ) );
        return self::$public_items_cache[ $type ];
    }

    public static function invalidate_cache( $post_id = 0 ) {
        if ( $post_id ) {
            $type = get_post_type( $post_id );
            if ( ! in_array( $type, array( 'sbm_service', 'sbm_staff', 'sbm_location' ), true ) ) { return; }
        }
        self::$public_items_cache = array();
        SBM_Utils::bump_data_version();
        SBM_Utils::bump_availability_version();
    }
}
