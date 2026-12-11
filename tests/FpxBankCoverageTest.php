<?php
/**
 * The bank lists must cover every bank the CHIP status API reports.
 *
 * The plugin offers a bank dropdown of its own (skip-payment-page) built from
 * the hard-coded lists in the gateway, while `api.chip-in.asia/health_check/
 * fpx_b2c` and `/fpx_b2b1` report which banks are live. When the two drift, a
 * merchant silently loses a bank: the API says it is up, the dropdown does not
 * list it. This pins the two against a captured payload.
 *
 * The fixtures are a snapshot of the API on 2026-12-11. Refresh them with:
 *   curl -s -A 'Mozilla/5.0' https://api.chip-in.asia/health_check/fpx_b2c  > tests/fixtures/fpx_b2c.json
 *   curl -s -A 'Mozilla/5.0' https://api.chip-in.asia/health_check/fpx_b2b1 > tests/fixtures/fpx_b2b1.json
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Coverage test for the FPX bank lists.
 */
class FpxBankCoverageTest extends GatewayTestCase {

	/**
	 * Codes the status API reports that the dropdown deliberately omits.
	 *
	 * @var array<string,string>
	 */
	const DELIBERATELY_OMITTED = array(
		// Empty: every code the status API reports is listed as of 2026-12-11.
		// If a code is ever left out on purpose, record it here with the reason
		// and the evidence.
	);

	/**
	 * Load a captured status payload.
	 *
	 * @param string $name Fixture name without extension.
	 * @return array
	 */
	private function fixture( $name ) {
		$path = __DIR__ . '/fixtures/' . $name . '.json';
		$this->assertFileExists( $path );

		$data = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.

		$this->assertIsArray( $data );

		return $data;
	}

	/**
	 * Seed the cached status the gateway reads, so no HTTP call is attempted.
	 *
	 * @param string $transient Transient key.
	 * @param array  $fpx       Status payload.
	 * @return void
	 */
	private function seed_status( $transient, array $fpx ) {
		$GLOBALS['__chip_test_transients'][ $transient ] = array(
			'timestamp' => time(),
			'fpx'       => $fpx,
		);
	}

	/**
	 * Every B2C bank the status API reports must be in the dropdown.
	 *
	 * @return void
	 */
	public function test_b2c_list_covers_the_status_api() {
		$fpx = $this->fixture( 'fpx_b2c' );
		$this->seed_status( 'chip_fpx_b2c_banks', $fpx );

		$gateway = $this->newGateway();
		$list    = $this->callGatewayMethod( $gateway, 'list_fpx_banks' );

		$missing = array_values( array_diff( array_keys( $fpx ), array_keys( $list ) ) );
		$missing = array_values( array_diff( $missing, array_keys( self::DELIBERATELY_OMITTED ) ) );

		$this->assertSame( array(), $missing, 'B2C banks reported by the status API but missing from the dropdown: ' . implode( ', ', $missing ) );
	}

	/**
	 * Every B2B1 bank the status API reports must be in the dropdown.
	 *
	 * @return void
	 */
	public function test_b2b1_list_covers_the_status_api() {
		$fpx = $this->fixture( 'fpx_b2b1' );
		$this->seed_status( 'chip_fpx_b2b1_banks', $fpx );

		$gateway = $this->newGateway();
		$list    = $this->callGatewayMethod( $gateway, 'list_fpx_b2b1_banks' );

		$missing = array_values( array_diff( array_keys( $fpx ), array_keys( $list ) ) );
		$missing = array_values( array_diff( $missing, array_keys( self::DELIBERATELY_OMITTED ) ) );

		$this->assertSame( array(), $missing, 'B2B1 banks reported by the status API but missing from the dropdown: ' . implode( ', ', $missing ) );
	}

	/**
	 * The lists must not carry a code the status API has never reported: that
	 * would be a typo or a bank that was removed at the gateway.
	 *
	 * @return void
	 */
	public function test_lists_do_not_carry_unknown_codes() {
		$b2c = $this->fixture( 'fpx_b2c' );
		$b2b = $this->fixture( 'fpx_b2b1' );

		$this->seed_status( 'chip_fpx_b2c_banks', $b2c );
		$this->seed_status( 'chip_fpx_b2b1_banks', $b2b );

		$gateway = $this->newGateway();

		// The lists start with an empty-string key for the "Choose your bank"
		// placeholder; it is not a bank code.
		$list_b2c = array_filter( array_keys( $this->callGatewayMethod( $gateway, 'list_fpx_banks' ) ), 'strlen' );
		$list_b2b = array_filter( array_keys( $this->callGatewayMethod( $gateway, 'list_fpx_b2b1_banks' ) ), 'strlen' );

		$extra_b2c = array_diff( $list_b2c, array_keys( $b2c ) );
		$extra_b2b = array_diff( $list_b2b, array_keys( $b2b ) );

		$this->assertSame( array(), array_values( $extra_b2c ), 'B2C codes not reported by the status API: ' . implode( ', ', $extra_b2c ) );
		$this->assertSame( array(), array_values( $extra_b2b ), 'B2B1 codes not reported by the status API: ' . implode( ', ', $extra_b2b ) );
	}

	/**
	 * Every bank listed in the dropdown must ship its logo.
	 *
	 * The classic checkout renders `assets/fpx_bank/<code>.png` beside each
	 * bank (see `includes/js/chip-unified-dropdown.js`) and hides the image
	 * when it 404s. A bank added to the list without its logo therefore shows
	 * a bare label while every other bank shows one — a gap that no text-level
	 * assertion catches. KAF (KAFB01) shipped in 2.2.6 without its logo, which
	 * is exactly the drift this pins.
	 *
	 * @return void
	 */
	public function test_every_listed_bank_has_a_logo() {
		$b2c = $this->fixture( 'fpx_b2c' );
		$b2b = $this->fixture( 'fpx_b2b1' );

		$this->seed_status( 'chip_fpx_b2c_banks', $b2c );
		$this->seed_status( 'chip_fpx_b2b1_banks', $b2b );

		$gateway = $this->newGateway();

		// The lists start with an empty-string key for the "Choose your bank"
		// placeholder; it is not a bank code.
		$codes = array_merge(
			array_filter( array_keys( $this->callGatewayMethod( $gateway, 'list_fpx_banks' ) ), 'strlen' ),
			array_filter( array_keys( $this->callGatewayMethod( $gateway, 'list_fpx_b2b1_banks' ) ), 'strlen' )
		);

		$logo_dir = dirname( __DIR__ ) . '/assets/fpx_bank/';
		$missing  = array();

		foreach ( array_unique( $codes ) as $code ) {
			if ( ! file_exists( $logo_dir . $code . '.png' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_exists -- Test assertion.
				$missing[] = $code;
			}
		}

		$this->assertSame(
			array(),
			$missing,
			'Banks in the dropdown with no logo in assets/fpx_bank: ' . implode( ', ', $missing )
		);
	}
}
