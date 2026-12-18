<?php
/**
 * Single Payment Attempt setting.
 *
 * With the setting on, every purchase carries `purchase.single_attempt = true`
 * (only one payment attempt is allowed). With it off the key is left out and
 * the gateway keeps its default.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Single-attempt option tests.
 */
class SingleAttemptOptionTest extends GatewayTestCase {

	/**
	 * Reset posted payment-method fields before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		unset( $_POST['chip_payment_method'], $_POST['chip_payment_method_wc_gateway_chip'] );
	}

	/**
	 * Gateway with the setting at the given value.
	 *
	 * @param string $value 'yes', 'no', or '' for default.
	 * @return Chip_Woocommerce_Gateway
	 */
	private function newGatewayWithSetting( $value ) {
		$options = array(
			'id'                       => 'wc_gateway_chip',
			'payment_method_whitelist' => array( 'fpx' ),
			'due_strict'               => 'no',
			'due_strict_timing'        => '',
			'purchase_time_zone'       => 'Asia/Kuala_Lumpur',
			'enable_auto_clear_cart'   => 'no',
		);

		if ( '' !== $value ) {
			$options['single_attempt'] = $value;
		}

		return $this->newGateway( $options );
	}

	/**
	 * Capture the purchase params process_payment() hands to create_payment().
	 *
	 * @param Chip_Woocommerce_Gateway $gateway Gateway.
	 * @return array
	 */
	private function captureProcessPaymentParams( $gateway ) {
		$captured = null;

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'create_payment' )->willReturnCallback(
			static function ( $params ) use ( &$captured ) {
				$captured = $params;
				return array();
			}
		);
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$gateway->process_payment( 101 );

		$this->assertIsArray( $captured, 'process_payment() should reach create_payment().' );

		return $captured;
	}

	/**
	 * Off (the default) leaves purchase.single_attempt out of the payload.
	 *
	 * @return void
	 */
	public function test_setting_off_does_not_send_single_attempt() {
		$params = $this->captureProcessPaymentParams( $this->newGatewayWithSetting( '' ) );

		$this->assertArrayNotHasKey( 'single_attempt', $params['purchase'] );

		$params = $this->captureProcessPaymentParams( $this->newGatewayWithSetting( 'no' ) );

		$this->assertArrayNotHasKey( 'single_attempt', $params['purchase'] );
	}

	/**
	 * On sends purchase.single_attempt = true.
	 *
	 * @return void
	 */
	public function test_setting_on_sends_single_attempt() {
		$params = $this->captureProcessPaymentParams( $this->newGatewayWithSetting( 'yes' ) );

		$this->assertArrayHasKey( 'single_attempt', $params['purchase'] );
		$this->assertTrue( $params['purchase']['single_attempt'] );
	}

	/**
	 * The helper only adds the key when the setting is on.
	 *
	 * @return void
	 */
	public function test_with_single_attempt_helper() {
		$params = array( 'purchase' => array( 'total_override' => 100 ) );

		$off = $this->callGatewayMethod( $this->newGatewayWithSetting( 'no' ), 'with_single_attempt', array( $params ) );
		$this->assertSame( $params, $off );

		$on = $this->callGatewayMethod( $this->newGatewayWithSetting( 'yes' ), 'with_single_attempt', array( $params ) );
		$this->assertTrue( $on['purchase']['single_attempt'] );
		$this->assertSame( 100, $on['purchase']['total_override'] );
	}

	/**
	 * Every purchase path applies the helper, so a new create_payment() call
	 * site cannot silently skip the setting.
	 *
	 * @return void
	 */
	public function test_every_purchase_path_applies_the_setting() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-chip-woocommerce-gateway.php' );

		$this->assertSame(
			substr_count( $source, '$chip->create_payment( $params )' ),
			substr_count( $source, '$this->with_single_attempt( $params )' ),
			'Each create_payment() call site must be preceded by with_single_attempt().'
		);
		$this->assertSame( 5, substr_count( $source, '$this->with_single_attempt( $params )' ) );
	}

	/**
	 * The setting is a registered gateway form field, defaulting to off.
	 *
	 * @return void
	 */
	public function test_setting_is_a_gateway_form_field() {
		$gateway = $this->newGatewayWithSetting( '' );
		$gateway->init_form_fields();

		$fields = $gateway->form_fields;

		$this->assertArrayHasKey( 'single_attempt', $fields );
		$this->assertSame( 'checkbox', $fields['single_attempt']['type'] );
		$this->assertSame( 'no', $fields['single_attempt']['default'] );
	}
}
