<?php
use PHPUnit\Framework\TestCase;

/**
 * Prueba la logica pura del motor de disponibilidad (metodos privados, via reflexion).
 */
final class AvailabilityTest extends TestCase {

	private function call( string $method, array $args ) {
		$ref = new ReflectionMethod( 'SBM_Availability', $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( null, $args );
	}

	private function row( string $type, int $id, array $extra = array() ): object {
		return (object) array_merge( array( 'entity_type' => $type, 'entity_id' => $id ), $extra );
	}

	public function test_horario_de_servicio_tiene_prioridad_sobre_el_global(): void {
		$rows   = array( $this->row( 'global', 0 ), $this->row( 'service', 7 ), $this->row( 'staff', 3 ) );
		$result = $this->call( 'ranges_for_staff', array( $rows, 7, 3, 0 ) );
		$this->assertCount( 1, $result );
		$this->assertSame( 'service', $result[0]->entity_type );
	}

	public function test_sin_horario_especifico_cae_al_global(): void {
		$rows   = array( $this->row( 'global', 0 ), $this->row( 'staff', 9 ) );
		$result = $this->call( 'ranges_for_staff', array( $rows, 7, 3, 0 ) );
		$this->assertSame( 'global', $result[0]->entity_type );
	}

	public function test_sin_filas_no_hay_horario(): void {
		$this->assertSame( array(), $this->call( 'ranges_for_staff', array( array(), 7, 3, 0 ) ) );
	}

	public function test_bloqueo_de_dia_completo(): void {
		$full = $this->row( 'global', 0, array( 'kind' => 'blocked', 'start_time' => null, 'end_time' => null ) );
		$part = $this->row( 'global', 0, array( 'kind' => 'blocked', 'start_time' => '12:00:00', 'end_time' => '13:00:00' ) );
		$this->assertTrue( $this->call( 'has_full_day_block', array( array( $full ) ) ) );
		$this->assertFalse( $this->call( 'has_full_day_block', array( array( $part ) ) ) );
	}

	public function test_excepciones_filtradas_por_entidad(): void {
		$rows = array(
			$this->row( 'global', 0, array( 'kind' => 'blocked' ) ),
			$this->row( 'staff', 3, array( 'kind' => 'blocked' ) ),
			$this->row( 'staff', 4, array( 'kind' => 'blocked' ) ),
		);
		$this->assertCount( 2, $this->call( 'exceptions_for_staff', array( $rows, 7, 3, 0 ) ) );
	}

	public function test_bloqueo_por_franja_detecta_solapamiento(): void {
		$tz    = new DateTimeZone( 'UTC' );
		$block = $this->row( 'global', 0, array( 'kind' => 'blocked', 'start_time' => '12:00:00', 'end_time' => '13:00:00' ) );
		$ts    = static function ( string $hm ) use ( $tz ): int {
			return ( new DateTimeImmutable( '2030-01-07 ' . $hm, $tz ) )->getTimestamp();
		};
		$this->assertTrue( $this->call( 'timestamp_overlaps_block', array( $ts( '12:30' ), $ts( '13:30' ), array( $block ), '2030-01-07', $tz ) ) );
		$this->assertFalse( $this->call( 'timestamp_overlaps_block', array( $ts( '13:00' ), $ts( '14:00' ), array( $block ), '2030-01-07', $tz ) ) );
		$this->assertFalse( $this->call( 'timestamp_overlaps_block', array( $ts( '11:00' ), $ts( '12:00' ), array( $block ), '2030-01-07', $tz ) ) );
	}

	public function test_conteo_de_reservas_solapadas(): void {
		$bookings = array(
			array( 'start' => 100, 'end' => 200 ),
			array( 'start' => 200, 'end' => 300 ),
			array( 'start' => 150, 'end' => 250 ),
		);
		$this->assertSame( 2, $this->call( 'overlapping_booking_count', array( 150, 200, $bookings ) ) );
		$this->assertSame( 0, $this->call( 'overlapping_booking_count', array( 300, 400, $bookings ) ) );
	}
}
