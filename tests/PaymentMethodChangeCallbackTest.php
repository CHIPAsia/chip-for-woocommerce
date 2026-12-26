<?php
/**
 * Payment-method-change callback: existence-oracle tests.
 *
 * handle_payment_method_change() answered a missing subscription with a
 * wp_die() error page and a real one with a redirect, so an outsider could tell
 * which ids are subscriptions by the response. Both must now answer the same.
 *
 * @package CHIP_For_WooCommerce
 */

if ( ! class_exists( 'WC_Subscription' ) ) {
	/**
	 * Minimal subscription stub: the handler only constructs it and asks for
	 * the view-order URL on paths these tests do not reach.
	 */
	class WC_Subscription {

		/** @var int Subscription id. */
		private $id;

		/**
		 * Constructor.
		 *
		 * @param int $id Subscription id.
		 */
		public function __construct( $id = 0 ) {
			$this->id = (int) $id;
		}

		/**
		 * Subscription id.
		 *
		 * @return int
		 */
		public function get_id() {
			return $this->id;
		}

		/**
		 * Owner user id.
		 *
		 * @return int
		 */
		public function get_user_id() {
			return 0;
		}

		/**
		 * Order number used in log lines.
		 *
		 * @return string
		 */
		public function get_order_number() {
			return (string) $this->id;
		}

		/**
		 * View-order URL.
		 *
		 * @return string
		 */
		public function get_view_order_url() {
			return 'http://example.com/my-account/view-subscription/' . $this->id . '/';
		}
	}
}

/**
 * Test gateway whose callback body, public key and lock are controllable.
 */
class Chip_Test_Pmc_Gateway extends Chip_Woocommerce_Gateway {

	/** @var string Body the handler will read instead of php://input. */
	public $callback_body = '';

	/**
	 * Read the callback body.
	 *
	 * @param int $order_id Order id (unused).
	 * @return string
	 */
	protected function read_callback_body( $order_id = 0 ) {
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
	 * API object.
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
	 * @return bool
	 */
	public function get_lock( $order_id ) {
		return true;
	}

	/**
	 * No database lock in tests.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function release_lock( $order_id ) {}
}

/**
 * Gateway that records the arguments of the purchase-binding check.
 */
class Chip_Test_Pmc_Binding_Gateway extends Chip_Test_Pmc_Gateway {

	/** @var array Captured arguments. */
	public $captured = array();

	/**
	 * Record the arguments and reject the purchase.
	 *
	 * @param array  $payment            Decoded purchase payload.
	 * @param int    $subscription_id    Subscription id.
	 * @param string $session_payment_id Session purchase id.
	 * @return WP_Error
	 */
	public function validate_payment_method_change_purchase( $payment, $subscription_id, $session_payment_id = '' ) {
		$this->captured = array(
			'payment_id'         => isset( $payment['id'] ) ? (string) $payment['id'] : '',
			'session_payment_id' => (string) $session_payment_id,
		);

		return new WP_Error( 'chip_callback_payment_mismatch', 'Rejected for the test.' );
	}
}

/**
 * Payment-method-change callback test case.
 */
class PaymentMethodChangeCallbackTest extends PHPUnit\Framework\TestCase {

	/** @var int Id under test. */
	const ID = 7777;

	/**
	 * Fresh keypair, request id and globals for every test.
	 */
	protected function setUp(): void {
		$GLOBALS['__chip_test_filters'] = array();

		$key = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		$details = openssl_pkey_get_details( $key );

		$GLOBALS['__chip_test_public_pem']     = $details['key'];
		$GLOBALS['__chip_test_notices']        = array();
		$GLOBALS['__chip_test_is_subscription'] = false;

		// Another test class may have left these behind: the session stub falls
		// back to __chip_test_chosen_payment_method, which would make the
		// handler think a payment id is in the session.
		unset( $GLOBALS['__chip_test_chosen_payment_method'], $GLOBALS['__chip_test_session_get'] );

		$_GET['id'] = self::ID;
	}

	/**
	 * Clean up globals.
	 */
	protected function tearDown(): void {
		unset(
			$_GET['id'],
			$_SERVER['HTTP_X_SIGNATURE'],
			$GLOBALS['__chip_test_public_pem'],
			$GLOBALS['__chip_test_notices'],
			$GLOBALS['__chip_test_is_subscription']
		);

		parent::tearDown();
	}

	/**
	 * Build the gateway under test.
	 *
	 * @return Chip_Test_Pmc_Gateway
	 */
	private function gateway() {
		$reflection = new ReflectionClass( 'Chip_Test_Pmc_Gateway' );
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
	 * Run the handler with an optional signature header.
	 *
	 * @param string $signature Signature header value, '' for none.
	 * @return void
	 */
	private function deliver( $signature = '' ) {
		if ( '' !== $signature ) {
			$_SERVER['HTTP_X_SIGNATURE'] = $signature;
		} else {
			unset( $_SERVER['HTTP_X_SIGNATURE'] );
		}

		$this->gateway()->handle_payment_method_change();
	}

	/**
	 * Sign a purchase body and deliver it.
	 *
	 * @param array $payment Purchase payload.
	 * @return void
	 */
	private function deliverSigned( array $payment ) {
		$key     = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		$details = openssl_pkey_get_details( $key );

		$GLOBALS['__chip_test_public_pem'] = $details['key'];

		$reflection = new ReflectionClass( 'Chip_Test_Pmc_Binding_Gateway' );
		$gateway    = $reflection->newInstanceWithoutConstructor();
		foreach ( array(
			'id'                => 'wc_gateway_chip',
			'cancel_order_flow' => '',
			'debug'             => '',
		) as $name => $value ) {
			$prop = new ReflectionProperty( 'Chip_Woocommerce_Gateway', $name );
			$prop->setValue( $gateway, $value );
		}

		$body                  = wp_json_encode( $payment );
		$gateway->callback_body = $body;

		openssl_sign( $body, $raw, $key, OPENSSL_ALGO_SHA256 );
		$_SERVER['HTTP_X_SIGNATURE'] = base64_encode( $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		try {
			$gateway->handle_payment_method_change();
		} catch ( Chip_Test_WpDie_Exception $e ) {
			// Expected: the binding check rejects the purchase.
		}

		$this->assertSame( 'purchase-from-body', $gateway->captured['payment_id'] );
		$this->assertSame( '', $gateway->captured['session_payment_id'] );
	}

	/**
	 * The binding check must receive the purchase id the session started, not
	 * the id from the signed body (which would compare the payment with
	 * itself and always pass).
	 *
	 * @return void
	 */
	public function test_signed_purchase_is_checked_against_session_not_body_id() {
		$GLOBALS['__chip_test_is_subscription'] = true;

		$this->deliverSigned(
			array(
				'id'        => 'purchase-from-body',
				'status'    => 'preauthorized',
				'reference' => (string) self::ID,
			)
		);
	}

	/**
	 * A missing subscription id must answer exactly like a real subscription
	 * with nothing to process — same redirect, same notice.
	 *
	 * @return void
	 */
	public function test_unsigned_non_subscription_answers_like_a_subscription_without_a_payment() {
		$GLOBALS['__chip_test_is_subscription'] = true;

		try {
			$this->deliver();
			$this->fail( 'A subscription without a payment did not redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$existing_url     = $e->url;
			$existing_notices = $GLOBALS['__chip_test_notices'];
		}

		$GLOBALS['__chip_test_is_subscription'] = false;
		$GLOBALS['__chip_test_notices']         = array();

		try {
			$this->deliver();
			$this->fail( 'A non-subscription id did not get the same refusal.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertSame( $existing_url, $e->url );
			$this->assertSame( $existing_notices, $GLOBALS['__chip_test_notices'] );
		}
	}

	/**
	 * A bogus signature must get the same answer on a missing subscription as
	 * on a real one, or the difference still names which ids exist.
	 *
	 * @return void
	 */
	public function test_bogus_signature_answers_the_same_for_a_missing_and_a_real_subscription() {
		$GLOBALS['__chip_test_is_subscription'] = true;

		try {
			$this->deliver( 'not-a-signature' );
			$this->fail( 'The handler accepted a bogus signature on a subscription.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$real_message = $e->getMessage();
		}

		$GLOBALS['__chip_test_is_subscription'] = false;

		try {
			$this->deliver( 'not-a-signature' );
			$this->fail( 'The handler accepted a bogus signature on a missing subscription.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertSame( $real_message, $e->getMessage() );
		}
	}
}
