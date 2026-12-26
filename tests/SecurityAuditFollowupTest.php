<?php
/**
 * Regression tests for the security-audit follow-up fixes.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Minimal order stub for callback-ownership tests.
 */
class Chip_Audit_Callback_Order {

	/**
	 * Order ID.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Customer ID.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Order key.
	 *
	 * @var string
	 */
	private $order_key;

	/**
	 * Constructor.
	 *
	 * @param int    $id        Order ID.
	 * @param int    $user_id   Customer ID.
	 * @param string $order_key Order key.
	 */
	public function __construct( $id, $user_id, $order_key ) {
		$this->id        = $id;
		$this->user_id   = $user_id;
		$this->order_key = $order_key;
	}

	/**
	 * Get order ID.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get customer ID.
	 *
	 * @return int
	 */
	public function get_user_id() {
		return $this->user_id;
	}

	/**
	 * Get order key.
	 *
	 * @return string
	 */
	public function get_order_key() {
		return $this->order_key;
	}
}

/**
 * Security-audit follow-up regression tests.
 */
class SecurityAuditFollowupTest extends GatewayTestCase {

	/**
	 * Reset request and stub state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		unset(
			$_SERVER['HTTP_X_SIGNATURE'],
			$_GET['key'],
			$GLOBALS['__chip_test_is_user_logged_in'],
			$GLOBALS['__chip_test_current_user_id'],
			$GLOBALS['__chip_test_session_get']
		);
	}

	/**
	 * Reset after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$_SERVER['HTTP_X_SIGNATURE'],
			$_GET['key'],
			$GLOBALS['__chip_test_is_user_logged_in'],
			$GLOBALS['__chip_test_current_user_id'],
			$GLOBALS['__chip_test_session_get']
		);
		parent::tearDown();
	}

	/**
	 * A signed callback is trusted without a customer session.
	 */
	public function test_signed_callback_owns_order() {
		$gateway = $this->newGateway();
		$order   = new Chip_Audit_Callback_Order( 10, 0, 'wc_order_key' );

		$_SERVER['HTTP_X_SIGNATURE'] = 'signature';

		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_request_owns_order', array( $order ) ) );
	}

	/**
	 * The logged-in customer owns the order.
	 */
	public function test_logged_in_customer_owns_order() {
		$gateway = $this->newGateway();
		$order   = new Chip_Audit_Callback_Order( 10, 7, 'wc_order_key' );

		$GLOBALS['__chip_test_is_user_logged_in'] = true;
		$GLOBALS['__chip_test_current_user_id']   = 7;

		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_request_owns_order', array( $order ) ) );
	}

	/**
	 * The checkout session's awaiting order proves ownership for a guest.
	 */
	public function test_session_order_owns_order() {
		$gateway = $this->newGateway();
		$order   = new Chip_Audit_Callback_Order( 10, 0, 'wc_order_key' );

		$GLOBALS['__chip_test_session_get']['order_awaiting_payment'] = 10;

		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_request_owns_order', array( $order ) ) );
	}

	/**
	 * A matching order key proves ownership.
	 */
	public function test_matching_order_key_owns_order() {
		$gateway = $this->newGateway();
		$order   = new Chip_Audit_Callback_Order( 10, 0, 'wc_order_key' );

		$_GET['key'] = 'wc_order_key';

		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_request_owns_order', array( $order ) ) );
	}

	/**
	 * An unsigned request without proof does not own the order.
	 */
	public function test_unsigned_request_without_proof_does_not_own_order() {
		$gateway = $this->newGateway();
		$order   = new Chip_Audit_Callback_Order( 10, 0, 'wc_order_key' );

		$this->assertFalse( $this->callGatewayMethod( $gateway, 'callback_request_owns_order', array( $order ) ) );
	}

	/**
	 * A still-payable gateway status does not fail the order.
	 */
	public function test_due_status_does_not_fail_order() {
		$gateway = $this->newGateway();

		$this->assertFalse( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'due' ) ) );
		$this->assertFalse( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'pending' ) ) );
	}

	/**
	 * A final gateway status fails the order.
	 */
	public function test_final_status_fails_order() {
		$gateway = $this->newGateway();

		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'expired' ) ) );
		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'cancelled' ) ) );
		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'blocked' ) ) );
		$this->assertTrue( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'overdue' ) ) );
		$this->assertFalse( $this->callGatewayMethod( $gateway, 'callback_status_fails_order', array( 'failed' ) ) );
	}

	/**
	 * A token written to an order note keeps only its last four characters.
	 */
	public function test_payment_token_is_masked() {
		$gateway = $this->newGateway();

		$masked = $this->callGatewayMethod( $gateway, 'mask_payment_token', array( 'purch_1234567890abcd' ) );

		$this->assertStringEndsWith( 'abcd', $masked );
		$this->assertStringNotContainsString( '1234567890', $masked );
		$this->assertStringStartsWith( '*', $masked );
	}

	/**
	 * JSON responses are redacted before logging.
	 */
	public function test_json_log_is_redacted() {
		$api = new Chip_Woocommerce_API( 'secret', 'brand', $this->createMock( 'Chip_Woocommerce_Logger' ), 'yes' );

		$method = new ReflectionMethod( 'Chip_Woocommerce_API', 'redact_sensitive' );
		$method->setAccessible( true );

		$json = '{"cardholder_name":"Jane \"JJ\" Doe","masked_pan":"411111******1111",'
			. '"recurring_token":"tok_abc","email":"jane@example.com","phone":60123,'
			. '"street_address":"1 Main Street","personal_code":"900101-01-1234",'
			. '"client":{"full_name":"Jane Doe","bank_account":"1234567890"},"amount":100}';

		$out = $method->invoke( $api, $json );

		$this->assertStringNotContainsString( 'JJ', $out );
		$this->assertStringNotContainsString( '411111******1111', $out );
		$this->assertStringNotContainsString( 'tok_abc', $out );
		$this->assertStringNotContainsString( 'jane@example.com', $out );
		$this->assertStringNotContainsString( 'Main Street', $out );
		$this->assertStringNotContainsString( '900101', $out );
		$this->assertStringNotContainsString( '1234567890', $out );
		$this->assertStringContainsString( '"amount":100', $out );
	}

	/**
	 * wc_print_r() arrays are still redacted.
	 */
	public function test_print_r_log_is_redacted() {
		$api = new Chip_Woocommerce_API( 'secret', 'brand', $this->createMock( 'Chip_Woocommerce_Logger' ), 'yes' );

		$method = new ReflectionMethod( 'Chip_Woocommerce_API', 'redact_sensitive' );
		$method->setAccessible( true );

		$text = "[cardholder_name] => Jane Doe\n[masked_pan] => 411111******1111\n[amount] => 100";

		$out = $method->invoke( $api, $text );

		$this->assertStringNotContainsString( 'Jane Doe', $out );
		$this->assertStringNotContainsString( '411111******1111', $out );
		$this->assertStringContainsString( '[amount] => 100', $out );
	}

	/**
	 * FPX attempt data carries its own buyer identifiers beside the generic
	 * client fields; they must be redacted too.
	 */
	public function test_fpx_buyer_pii_is_redacted() {
		$api = new Chip_Woocommerce_API( 'secret', 'brand', $this->createMock( 'Chip_Woocommerce_Logger' ), 'yes' );

		$method = new ReflectionMethod( 'Chip_Woocommerce_API', 'redact_sensitive' );
		$method->setAccessible( true );

		$json = '{"transaction_data":{"attempts":[{"extra":{"fpx_buyerName":"Jane Doe",'
			. '"fpx_buyerId":"900101-01-1234","fpx_buyerIban":"1234567890",'
			. '"fpx_buyerEmail":"jane@example.com","fpx_buyerBankBranch":"Maybank",'
			. '"notes":"First line\nSecond line"}}]}}';

		$out = $method->invoke( $api, $json );

		$this->assertStringNotContainsString( 'Jane Doe', $out );
		$this->assertStringNotContainsString( '900101', $out );
		$this->assertStringNotContainsString( '1234567890', $out );
		$this->assertStringNotContainsString( 'jane@example.com', $out );
		$this->assertStringNotContainsString( 'First line', $out );
		$this->assertStringNotContainsString( 'Second line', $out );
		$this->assertStringContainsString( 'Maybank', $out );

		$text = "[fpx_buyerName] => Array\n    (\n        [0] => Jane Doe\n    )\n"
			. "[fpx_buyerIban] => 1234567890\n"
			. "[notes] => First line\nSecond line\n"
			. "[fpx_buyerBankBranch] => Maybank";
		$out  = $method->invoke( $api, $text );

		$this->assertStringNotContainsString( 'Jane Doe', $out );
		$this->assertStringNotContainsString( '1234567890', $out );
		$this->assertStringNotContainsString( 'First line', $out );
		$this->assertStringNotContainsString( 'Second line', $out );
		$this->assertStringContainsString( 'Maybank', $out );
	}

	/**
	 * Array data is redacted before wc_print_r() so multiline notes and
	 * array-valued FPX fields cannot leak from the array-dump log path.
	 */
	public function test_array_log_redacts_multiline_notes_and_fpx_arrays() {
		$api = new Chip_Woocommerce_API( 'secret', 'brand', $this->createMock( 'Chip_Woocommerce_Logger' ), 'yes' );

		$method = new ReflectionMethod( 'Chip_Woocommerce_API', 'redact_for_log' );
		$method->setAccessible( true );

		$data = array(
			'purchase' => array(
				'notes'                => "First line\nSecond line",
				'fpx_buyerName'        => array( 'Jane Doe' ),
				'fpx_buyerIban'        => array( '1234567890' ),
				'fpx_buyerBankBranch'  => 'Maybank',
			),
			'amount'   => 100,
		);

		$out = $method->invoke( $api, $data );

		$this->assertStringNotContainsString( 'First line', $out );
		$this->assertStringNotContainsString( 'Second line', $out );
		$this->assertStringNotContainsString( 'Jane Doe', $out );
		$this->assertStringNotContainsString( '1234567890', $out );
		$this->assertStringContainsString( 'Maybank', $out );
		$this->assertStringContainsString( '[amount] => 100', $out );
	}

	/**
	 * The three browser redirects carry the order key; the server-to-server
	 * callback does not.
	 */
	public function test_browser_redirects_carry_the_order_key() {
		$gateway = $this->newGateway(
			array(
				'id'                       => 'wc_gateway_chip',
				'payment_method_whitelist' => array(),
				'disable_redirect'         => 'no',
			)
		);

		$captured = null;
		$api      = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'create_payment' )->willReturnCallback(
			static function ( $params ) use ( &$captured ) {
				$captured = $params;
				return array();
			}
		);
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$gateway->process_payment( 101 );

		$this->assertIsArray( $captured );

		parse_str( (string) parse_url( $captured['success_callback'], PHP_URL_QUERY ), $callback_args );
		$this->assertArrayNotHasKey( 'key', $callback_args );

		foreach ( array( 'success_redirect', 'failure_redirect', 'cancel_redirect' ) as $field ) {
			parse_str( (string) parse_url( $captured[ $field ], PHP_URL_QUERY ), $args );
			$this->assertArrayHasKey( 'key', $args, $field );
			$this->assertSame( 'wc_order_101', $args['key'], $field );
		}
	}

	/**
	 * A callback body above 1 MB is rejected before it is buffered.
	 */
	public function test_callback_body_over_one_megabyte_is_rejected() {
		$gateway = $this->newGateway();

		$_SERVER['CONTENT_LENGTH'] = 2 * 1024 * 1024;

		try {
			$this->callGatewayMethod( $gateway, 'read_callback_body', array( 0 ) );
			$this->fail( 'The reader accepted an oversized body.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertSame( 413, $e->die_args['response'] );
		} finally {
			unset( $_SERVER['CONTENT_LENGTH'] );
		}
	}

	/**
	 * The bank-list throttle counts only requests that would refresh the
	 * cache, and stops one caller after the fixed-window limit.
	 */
	public function test_bank_fetch_is_throttled_only_on_cache_miss() {
		$loader = Chip_Woocommerce::get_instance();
		$method = new ReflectionMethod( 'Chip_Woocommerce', 'maybe_throttle_bank_fetch' );
		$method->setAccessible( true );

		set_transient( 'chip_fpx_b2c_banks', array( 'timestamp' => time() ), 3600 );

		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertTrue( $method->invoke( $loader, 'fpx_b2c' ) );
		}

		delete_transient( 'chip_fpx_b2c_banks' );

		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertTrue( $method->invoke( $loader, 'fpx_b2c' ) );
		}

		$result = $method->invoke( $loader, 'fpx_b2c' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 429, $result->error_data['rest_too_many_requests']['status'] );
	}

	/**
	 * Completing a payment clears the capture grant and hold markers.
	 */
	public function test_payment_complete_clears_the_capture_grant() {
		$order = new WC_Order( 500 );
		$order->update_meta_data( '_chip_can_void', 'yes' );
		$order->update_meta_data( '_chip_hold_timestamp', 123 );

		$gateway = $this->newGateway();
		$gateway->payment_complete(
			$order,
			array(
				'id'                 => 'purch_1',
				'is_recurring_token' => false,
				'recurring_token'    => null,
				'is_test'            => false,
			)
		);

		$this->assertSame( '', $order->get_meta( '_chip_can_void' ) );
		$this->assertSame( '', $order->get_meta( '_chip_hold_timestamp' ) );
	}
}
