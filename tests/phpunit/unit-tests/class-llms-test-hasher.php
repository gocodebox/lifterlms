<?php
/**
 * Tests for LLMS_Hasher
 *
 * @group hasher
 *
 * @version 3.16.10
 */
class LLMS_Test_Hasher extends LLMS_UnitTestCase {

	private $ids = array();
	private $hashes = array();

	private function get_random_id( $max = 99999999 ) {

		$id = rand( 1, $max );
		while ( ! in_array( $id, $this->ids ) ) {
			array_push( $this->ids, $id );
			return $id;
		}
		return $max + 1;

	}

	/**
	 * Test the hashing/unhashing functions
	 *
	 * @since 3.16.10
	 *
	 * @return void
	 */
	public function test_hash_unhash() {

		foreach ( range( 1, 10000 ) as $i ) {
			$id = $this->get_random_id();
			$hash = LLMS_Hasher::hash( $id );
			$this->assertFalse( in_array( $hash, $this->hashes ) );
			$this->assertEquals( $id, LLMS_Hasher::unhash( $hash ) );
		}

	}

	/**
	 * Test unhash() returns 0 for strings longer than any hash created by hash().
	 *
	 * @since [version]
	 *
	 * @dataProvider provider_long_strings
	 *
	 * @param string $string String to decode.
	 * @return void
	 */
	public function test_unhash_long_strings( $string ) {
		$this->assertSame( 0, LLMS_Hasher::unhash( $string ) );
	}

	/**
	 * Data provider: strings that are too long to be a hash.
	 *
	 * @since [version]
	 *
	 * @return array[]
	 */
	public function provider_long_strings() {
		return array(
			'one character too long'     => array( 'zzzzzz' ),
			'longer than the prime list' => array( 'zzzzzzzzzzz' ),
			'modulo by zero'             => array( '999999999999999999999' ),
		);
	}

}
