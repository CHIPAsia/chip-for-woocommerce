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
 * Order item double for the pre-order purchase payload.
 */
class Chip_Test_Sa_Item {

	/** @return string */
	public function get_name() {
		return 'Pre-order item';
	}

	/** @return float */
	public function get_total() {
		return 10.00;
	}

	/** @return int */
	public function get_quantity() {
		return 1;
	}

	/** @return \stdClass */
	public function get_product() {
		return new \stdClass();
	}
}

/**
 * Token double for the renewal / pre-order payloads.
 */
class Chip_Test_Sa_Token {

	/** @var int */
	private $user;

	/**
	 * Constructor.
	 *
	 * @param int $user Owner user id.
	 */
	public function __construct( $user ) {
		$this->user = $user;
	}

	/** @return int */
	public function get_id() {
		return 11;
	}

	/** @return int */
	public function get_user_id() {
		return $this->user;
	}

	/** @return string */
	public function get_gateway_id() {
		return 'wc_gateway_chip';
	}

	/** @return string */
	public function get_token() {
		return 'tok-abc';
	}
}

/**
 * Order double for auto_charge() and process_pre_order_payments().
 */
class Chip_Test_Sa_Order {

	/** @var int */
	public $id;

	/** @var int */
	public $customer;

	/** @var string */
	public $status = 'pending';

	/** @var array */
	public $notes = array();

	/** @var array */
	public $items = array();

	/**
	 * Constructor.
	 *
	 * @param int $id       Order id.
	 * @param int $customer Customer id.
	 */
	public function __construct( $id, $customer ) {
		$this->id       = $id;
		$this->customer = $customer;
	}

	/** @return int */
	public function get_id() {
		return $this->id;
	}

	/** @return int */
	public function get_customer_id() {
		return $this->customer;
	}

	/** @return int */
	public function get_user_id() {
		return $this->customer;
	}

	/** @return float */
	public function get_total() {
		return 10.00;
	}

	/** @return string */
	public function get_currency() {
		return 'MYR';
	}

	/** @return string */
	public function get_billing_email() {
		return 'buyer@example.com';
	}

	/** @return string */
	public function get_billing_first_name() {
		return 'Aisyah';
	}

	/** @return string */
	public function get_billing_last_name() {
		return 'Rahman';
	}

	/** @return string */
	public function get_order_number() {
		return (string) $this->id;
	}

	/** @return array */
	public function get_items() {
		return $this->items;
	}

	/** @return array */
	public function get_payment_tokens() {
		return array();
	}

	/**
	 * Update status.
	 *
	 * @param string $status Status.
	 * @return void
	 */
	public function update_status( $status ) {
		$this->status = $status;
	}

	/**
	 * Add note.
	 *
	 * @param string $note Note.
	 * @return void
	 */
	public function add_order_note( $note ) {
		$this->notes[] = $note;
	}

	/**
	 * Read meta.
	 *
	 * @param string $key    Key.
	 * @param bool   $single Single.
	 * @return string
	 */
	public function get_meta( $key, $single = true ) {
		return '';
	}

	/**
	 * Update meta.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function update_meta_data( $key, $value ) {}

	/**
	 * Delete meta.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	public function delete_meta_data( $key ) {}

	/**
	 * Save.
	 *
	 * @return void
	 */
	public function save() {}
}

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
	 * Clean up globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['__chip_test_order_tokens'] );

		parent::tearDown();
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

		// A filter that drops the purchase array must not raise
		// "Undefined array key" on PHP 8+.
		$no_purchase = array( 'reference' => 1 );
		$guarded     = $this->callGatewayMethod( $this->newGatewayWithSetting( 'yes' ), 'with_single_attempt', array( $no_purchase ) );
		$this->assertSame( $no_purchase, $guarded );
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
	 * Capture the purchase params a callable hands to create_payment().
	 *
	 * @param Chip_Woocommerce_Gateway $gateway Gateway.
	 * @param callable                 $run     Callable that runs the flow.
	 * @return array
	 */
	private function captureParams( $gateway, $run ) {
		$captured = null;

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'create_payment' )->willReturnCallback(
			static function ( $params ) use ( &$captured ) {
				$captured = $params;
				return array(
					'id'                       => 'purchase-1',
					'checkout_url'             => 'https://gate.example/p/purchase-1/',
					'direct_post_url'          => 'https://gate.example/direct-post',
					'payment_method_whitelist' => array( 'visa' ),
				);
			}
		);
		$api->method( 'log_info' )->willReturn( null );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$run();

		$this->assertIsArray( $captured, 'The flow should reach create_payment().' );

		return $captured;
	}

	/**
	 * auto_charge() carries the setting.
	 *
	 * @return void
	 */
	public function test_auto_charge_payload_carries_the_setting() {
		$on = $this->newGatewayWithSetting( 'yes' );
		$on->auto_charge( 10.00, new Chip_Test_Sa_Order( 501, 7 ) );

		$GLOBALS['__chip_test_order_tokens'] = array( new Chip_Test_Sa_Token( 7 ) );
		$params                               = $this->captureParams(
			$on,
			function () use ( $on ) {
				$on->auto_charge( 10.00, new Chip_Test_Sa_Order( 501, 7 ) );
			}
		);

		$this->assertTrue( $params['purchase']['single_attempt'] );

		$off = $this->newGatewayWithSetting( 'no' );
		$params_off = $this->captureParams(
			$off,
			function () use ( $off ) {
				$off->auto_charge( 10.00, new Chip_Test_Sa_Order( 501, 7 ) );
			}
		);

		$this->assertArrayNotHasKey( 'single_attempt', $params_off['purchase'] );
	}

	/**
	 * process_pre_order_payments() carries the setting.
	 *
	 * @return void
	 */
	public function test_pre_order_payload_carries_the_setting() {
		$GLOBALS['__chip_test_order_tokens'] = array( new Chip_Test_Sa_Token( 7 ) );

		$gateway = $this->newGatewayWithSetting( 'yes' );
		$params  = $this->captureParams(
			$gateway,
			function () use ( $gateway ) {
				$order          = new Chip_Test_Sa_Order( 601, 7 );
				$order->items[] = new Chip_Test_Sa_Item();
				$gateway->process_pre_order_payments( $order );
			}
		);

		$this->assertTrue( $params['purchase']['single_attempt'] );
	}

	/**
	 * add_payment_method() carries the setting.
	 *
	 * @return void
	 */
	public function test_add_payment_method_payload_carries_the_setting() {
		$gateway = $this->newGateway(
			array(
				'id'                       => 'wc_gateway_chip',
				'payment_method_whitelist' => array( 'visa' ),
				'single_attempt'           => 'yes',
			)
		);

		$params = $this->captureParams(
			$gateway,
			function () use ( $gateway ) {
				$gateway->add_payment_method();
			}
		);

		$this->assertTrue( $params['purchase']['single_attempt'] );
		$this->assertSame( array( 'visa' ), $params['payment_method_whitelist'] );
	}

	/**
	 * process_payment_method_change() carries the setting.
	 *
	 * @return void
	 */
	public function test_payment_method_change_payload_carries_the_setting() {
		$gateway = $this->newGateway(
			array(
				'id'                       => 'wc_gateway_chip',
				'payment_method_whitelist' => array( 'visa' ),
				'single_attempt'           => 'yes',
			)
		);

		$params = $this->captureParams(
			$gateway,
			function () use ( $gateway ) {
				$gateway->process_payment_method_change( 42 );
			}
		);

		$this->assertTrue( $params['purchase']['single_attempt'] );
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
