<?php
/**
 * Callback handler tests: a signed request is driven through the real
 * handle_callback_order(), not only through the validator.
 *
 * The reporter's repro was "extract the code and post a genuinely signed body at
 * another order's callback URL". This is the same thing, in-process: a real RSA
 * keypair, a real signature, the real handler.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Test gateway whose request body, public key and locking are controllable.
 */
class Chip_Test_Callback_Gateway extends Chip_Woocommerce_Gateway {

	/** @var string Body the handler will read instead of php://input. */
	public $callback_body = '';

	/**
	 * Read the callback body.
	 *
	 * @return string
	 */
	protected function read_callback_body() {
		return $this->callback_body;
	}

	/**
	 * Public key used to verify the signature.
	 *
	 * @return string
	 */
	public function get_public_key() {
		return $GLOBALS['__chip_test_public_pem'];
	}

	/**
	 * API object; logging is a no-op because debug is empty.
	 *
	 * @return Chip_Woocommerce_API
	 */
	public function api() {
		return new Chip_Woocommerce_API( '', '', null, '' );
	}

	/**
	 * No database lock in tests.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function get_lock( $order_id ) {}

	/**
	 * No database lock in tests.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function release_lock( $order_id ) {}
}

/**
 * Callback handler test case.
 */
class CallbackHandlerTest extends PHPUnit\Framework\TestCase {

	/** @var int Order id under test. */
	const ORDER_ID = 500;

	/** @var resource|\OpenSSLAsymmetricKey Private key used to sign bodies. */
	private $private_key;

	/** @var WC_Order Order under test. */
	private $order;

	/**
	 * Fresh keypair, order and globals for every test.
	 */
	protected function setUp(): void {
		$this->private_key = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		$details = openssl_pkey_get_details( $this->private_key );

		$GLOBALS['__chip_test_public_pem']          = $details['key'];
		$GLOBALS['__chip_test_order_total']         = 100.00;
		$GLOBALS['__chip_test_order_currency']      = 'MYR';
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$this->order                   = new WC_Order( self::ORDER_ID );
		$GLOBALS['__chip_test_order'] = $this->order;

		$this->order->update_meta_data( '_wc_gateway_chip_purchase', $this->purchase( 'purchase-own', self::ORDER_ID, 10000 ) );
		$this->order->update_meta_data( '_wc_gateway_chip_purchase_ids', array( 'purchase-own' ) );

		$_GET['id']                    = self::ORDER_ID;
		$_SERVER['HTTP_X_SIGNATURE']   = '';
		unset( $_SERVER['HTTP_X_SIGNATURE'] );
	}

	/**
	 * Clean up globals.
	 */
	protected function tearDown(): void {
		unset( $_GET['id'], $_SERVER['HTTP_X_SIGNATURE'] );
		unset( $GLOBALS['__chip_test_order'], $GLOBALS['__chip_test_public_pem'], $GLOBALS['__chip_test_order_payment_method'] );
	}

	/**
	 * Build a purchase payload.
	 *
	 * @param string $id        Purchase id.
	 * @param int    $reference Reference sent on purchase create.
	 * @param int    $total     Total in cents.
	 * @param string $currency  Currency.
	 * @return array
	 */
	private function purchase( $id, $reference, $total = 10000, $currency = 'MYR' ) {
		return array(
			'id'                 => $id,
			'status'             => 'paid',
			'reference'          => (string) $reference,
			'is_test'            => true,
			'is_recurring_token' => false,
			'recurring_token'    => null,
			'purchase'           => array(
				'total'    => $total,
				'currency' => $currency,
			),
		);
	}

	/**
	 * Build the gateway under test.
	 *
	 * @return Chip_Test_Callback_Gateway
	 */
	private function gateway() {
		$reflection = new ReflectionClass( 'Chip_Test_Callback_Gateway' );
		$gateway    = $reflection->newInstanceWithoutConstructor();

		foreach ( array(
			'id'                => 'wc_gateway_chip',
			'cancel_order_flow' => '',
			'debug'             => '',
		) as $name => $value ) {
			$prop = new ReflectionProperty( 'Chip_Woocommerce_Gateway', $name );
			$prop->setValue( $gateway, $value );
		}

		return $gateway;
	}

	/**
	 * Deliver a signed body to the handler.
	 *
	 * @param string $body JSON body.
	 * @return void
	 */
	private function deliver( $body ) {
		$gateway               = $this->gateway();
		$gateway->callback_body = $body;

		openssl_sign( $body, $signature, $this->private_key, OPENSSL_ALGO_SHA256 );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test helper.
		$_SERVER['HTTP_X_SIGNATURE'] = base64_encode( $signature );

		$gateway->handle_callback_order();
	}

	/**
	 * A genuinely signed payload for another order must be refused before any
	 * state changes: this is the replay the researcher described.
	 */
	public function test_foreign_signed_payload_is_rejected_and_order_untouched() {
		$body = wp_json_encode( $this->purchase( 'purchase-foreign', 999 ) );

		try {
			$this->deliver( $body );
			$this->fail( 'The handler accepted a payload belonging to another order.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertStringContainsString( 'does not belong', $e->getMessage() );
			$this->assertSame( 400, $e->die_args['response'] );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
		$this->assertSame( '', $this->order->get_transaction_id() );
		$this->assertSame( 'purchase-own', $this->order->get_meta( '_wc_gateway_chip_purchase' )['id'] );
		$this->assertSame( array( 'purchase-own' ), $this->order->get_meta( '_wc_gateway_chip_purchase_ids' ) );
	}

	/**
	 * The order's own purchase still completes, with its own id as the transaction.
	 */
	public function test_own_signed_payload_completes_the_order() {
		$body = wp_json_encode( $this->purchase( 'purchase-own', self::ORDER_ID ) );

		try {
			$this->deliver( $body );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertStringContainsString( 'thank-you', $e->url );
		}

		$this->assertSame( 'processing', $this->order->get_status() );
		$this->assertSame( 'purchase-own', $this->order->get_transaction_id() );
	}

	/**
	 * A purchase on the attempt history whose amount no longer matches the order
	 * (an admin edited the total) must not complete it.
	 */
	public function test_amount_mismatch_leaves_order_on_hold_with_a_note() {
		$GLOBALS['__chip_test_order_total'] = 500.00;
		$body                               = wp_json_encode( $this->purchase( 'purchase-own', self::ORDER_ID, 10000 ) );

		try {
			$this->deliver( $body );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'on-hold', $this->order->get_status() );
		$this->assertSame( '', $this->order->get_transaction_id() );
		$this->assertStringContainsString( 'does not match the order', implode( ' ', $this->order->notes ) );
	}

	/**
	 * A tampered body still dies at the signature check, before the binding.
	 */
	public function test_tampered_body_is_rejected_by_the_signature() {
		$body = wp_json_encode( $this->purchase( 'purchase-own', self::ORDER_ID ) );

		$gateway                = $this->gateway();
		$gateway->callback_body = $body;
		$_SERVER['HTTP_X_SIGNATURE'] = base64_encode( 'not-a-signature' );

		try {
			$gateway->handle_callback_order();
			$this->fail( 'The handler accepted an unsigned body.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertStringContainsString( 'verification', $e->getMessage() );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
	}
}
