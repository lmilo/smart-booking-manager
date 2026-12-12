<?php
// Bootstrap minimo: carga la logica de disponibilidad sin WordPress, solo con lo que usan sus metodos puros.
define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( (int) $value );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-sbm-availability.php';
