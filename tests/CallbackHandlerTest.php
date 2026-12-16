<?php
/**
 * Callback handler tests.
 *
 * The binding is driven through the real handle_callback_order(), with a real RSA
 * keypair and a real signature, so these cover the wiring and not only the helper.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * API stub that returns a fixed purchase.
 */
class Chip_Test_Callback_API extends Chip_Woocommerce_API {

	/** @var array Purchase returned by get_payment(). */
	public $payment = array();

	/**
	 * Constructor.
	 */
	public function __construct() {}

	/**
	 * Return the fixed purchase.
	 *
	 * @param string $id Purchase id.
	 * @return array
	 */
	public function get_payment( $id ) {
		return $this->payment;
	}
}

/**
 * Test gateway whose request body, public key and locking are controllable.
 */
class Chip_Test_Callback_Gateway extends Chip_Woocommerce_Gateway {

	/** @var string Body the handler will read instead of php://input. */
	public $callback_body = '';

	/**
	 * Read the callback body.
	 *
	 * @param int $order_id Order ID (unused).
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
	 * API object, stubbed by the test.
	 *
	 * @return Chip_Woocommerce_API
	 */
	public function api() {
		if ( isset( $GLOBALS['__chip_test_api'] ) ) {
			return $GLOBALS['__chip_test_api'];
		}

		return new Chip_Woocommerce_API( '', '', null, '' );
	}

	/**
	 * No database lock in tests.
	 *
	 * @param int $order_id Order id.
	 * @return void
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
		// This class does not call parent::setUp(), so the filter registry has to be
		// reset here or one test's filter leaks into the next.
		$GLOBALS['__chip_test_filters'] = array();

		$this->private_key = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		$details = openssl_pkey_get_details( $this->private_key );

		$GLOBALS['__chip_test_public_pem']           = $details['key'];
		$GLOBALS['__chip_test_order_total']          = 100.00;
		$GLOBALS['__chip_test_order_currency']       = 'MYR';
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$this->order                  = new WC_Order( self::ORDER_ID );
		$GLOBALS['__chip_test_order'] = $this->order;

		$this->order->update_meta_data( '_wc_gateway_chip_purchase', $this->purchase( 'purchase-own' ) );
		$this->order->update_meta_data( '_wc_gateway_chip_purchase_ids', array( 'purchase-own' ) );

		$_GET['id'] = self::ORDER_ID;
	}

	/**
	 * Clean up globals.
	 */
	protected function tearDown(): void {
		unset(
			$_GET['id'],
			$_GET['key'],
			$_SERVER['HTTP_X_SIGNATURE'],
			$GLOBALS['__chip_test_order'],
			$GLOBALS['__chip_test_public_pem'],
			$GLOBALS['__chip_test_order_payment_method'],
			$GLOBALS['__chip_test_api'],
			$GLOBALS['__chip_test_is_pre_order'],
			$GLOBALS['__chip_test_pre_order_needs_token'],
			$GLOBALS['__chip_test_session_data'],
			$GLOBALS['__chip_test_session_get'],
			$GLOBALS['__chip_test_chosen_payment_method'],
			$GLOBALS['__chip_test_is_user_logged_in'],
			$GLOBALS['__chip_test_current_user_id'],
			$GLOBALS['__chip_test_order_total'],
			$GLOBALS['__chip_test_order_currency']
		);

		parent::tearDown();
	}

	/**
	 * Build a purchase payload.
	 *
	 * Mirrors the gateway's shape: products carry what the order items sum to, while
	 * total_override carries the amount actually charged.
	 *
	 * @param string   $id        Purchase id.
	 * @param int|null $reference Reference sent on purchase create.
	 * @param int      $override  Charged amount in cents.
	 * @param int|null $total     Calculated-from-products total, when different.
	 * @param string   $currency  Currency.
	 * @return array
	 */
	private function purchase( $id, $reference = null, $override = 10000, $total = null, $currency = 'MYR' ) {
		return array(
			'id'                 => $id,
			'status'             => 'paid',
			'reference'          => (string) ( null === $reference ? self::ORDER_ID : $reference ),
			'is_test'            => true,
			'is_recurring_token' => false,
			'recurring_token'    => null,
			'purchase'           => array(
				'total'          => null === $total ? $override : $total,
				'total_override' => $override,
				'currency'       => $currency,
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
	 * Deliver a body to the handler.
	 *
	 * @param array  $payment   Purchase payload.
	 * @param bool   $sign      Whether to send a valid signature.
	 * @param string $signature Explicit signature value.
	 * @return void
	 */
	private function deliver( $payment, $sign = true, $signature = '' ) {
		$gateway               = $this->gateway();
		$gateway->callback_body = wp_json_encode( $payment );

		if ( $sign ) {
			openssl_sign( $gateway->callback_body, $raw, $this->private_key, OPENSSL_ALGO_SHA256 );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test helper.
			$signature = base64_encode( $raw );
		}

		if ( '' !== $signature ) {
			$_SERVER['HTTP_X_SIGNATURE'] = $signature;
		} else {
			unset( $_SERVER['HTTP_X_SIGNATURE'] );
		}

		$gateway->handle_callback_order();
	}

	/**
	 * A signed payload for another order is refused before any state changes.
	 */
	public function test_payload_for_another_order_is_rejected_and_order_untouched() {
		try {
			$this->deliver( $this->purchase( 'purchase-other', 999 ) );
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
	 * The same refusal applies to a failure payload: it must not fail the order.
	 */
	public function test_failure_payload_for_another_order_is_rejected() {
		$payment           = $this->purchase( 'purchase-other', 999 );
		$payment['status'] = 'error';

		try {
			$this->deliver( $payment );
			$this->fail( 'The handler accepted a failure payload belonging to another order.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertStringContainsString( 'does not belong', $e->getMessage() );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
	}

	/**
	 * The order's own purchase completes, with its own id as the transaction.
	 */
	public function test_own_payload_completes_the_order() {
		try {
			$this->deliver( $this->purchase( 'purchase-own' ) );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertStringContainsString( 'thank-you', $e->url );
		}

		$this->assertSame( 'processing', $this->order->get_status() );
		$this->assertSame( 'purchase-own', $this->order->get_transaction_id() );
	}

	/**
	 * A purchase that is only on the attempt history (a superseded attempt whose
	 * callback arrived late) still completes the order.
	 */
	public function test_purchase_from_the_attempt_history_completes_the_order() {
		$this->order->update_meta_data( '_wc_gateway_chip_purchase', $this->purchase( 'purchase-latest' ) );
		$this->order->update_meta_data( '_wc_gateway_chip_purchase_ids', array( 'purchase-earlier', 'purchase-latest' ) );

		try {
			$this->deliver( $this->purchase( 'purchase-earlier' ) );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'processing', $this->order->get_status() );
		$this->assertSame( 'purchase-earlier', $this->order->get_transaction_id() );
	}

	/**
	 * An unsigned return for an order that never recorded a purchase is a retry,
	 * not a WordPress error page: the customer goes back to the pay page and the
	 * order is left alone.
	 *
	 * @return void
	 */
	public function test_unsigned_return_without_a_purchase_sends_the_customer_back_to_pay() {
		$this->order->delete_meta_data( '_wc_gateway_chip_purchase' );
		$this->order->delete_meta_data( '_wc_gateway_chip_purchase_ids' );
		$_GET['key'] = 'wc_order_' . self::ORDER_ID;

		try {
			$this->deliver( array(), false );
			$this->fail( 'The handler did not redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertStringContainsString( 'order-pay', $e->url );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
		$this->assertFalse( $this->order->is_paid() );
	}

	/**
	 * The same return for an order that is already paid goes to the thank-you
	 * page instead of asking the customer to pay again.
	 *
	 * @return void
	 */
	public function test_unsigned_return_for_a_paid_order_goes_to_the_thank_you_page() {
		$this->order->delete_meta_data( '_wc_gateway_chip_purchase' );
		$this->order->delete_meta_data( '_wc_gateway_chip_purchase_ids' );
		$this->order->update_status( 'processing' );
		$_GET['key'] = 'wc_order_' . self::ORDER_ID;

		try {
			$this->deliver( array(), false );
			$this->fail( 'The handler did not redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertStringNotContainsString( 'order-pay', $e->url );
		}
	}

	/**
	 * A purchase whose charged amount no longer matches the order must not complete
	 * it, and a repeat delivery must not stack notes.
	 */
	public function test_amount_mismatch_holds_the_order_once() {
		$GLOBALS['__chip_test_order_total'] = 500.00;

		foreach ( array( 1, 2 ) as $delivery ) {
			try {
				$this->deliver( $this->purchase( 'purchase-own' ) );
			} catch ( Chip_Test_Redirect_Exception $e ) {
				$this->assertNotEmpty( $e->url );
			}
		}

		$this->assertSame( 'on-hold', $this->order->get_status() );
		$this->assertSame( '', $this->order->get_transaction_id() );
		$this->assertCount(
			1,
			array_filter(
				$this->order->notes,
				static function ( $note ) {
					return false !== strpos( $note, 'Paid amount does not match' );
				}
			)
		);
	}

	/**
	 * An integration that charges a converted amount and currency can vouch for the
	 * figures, so a converted order completes instead of going on hold.
	 */
	public function test_a_converter_can_vouch_for_a_converted_amount() {
		$GLOBALS['__chip_test_order_total']    = 100.00;
		$GLOBALS['__chip_test_order_currency'] = 'USD';

		$seen = array();

		add_filter(
			'chip_wc_gateway_chip_payment_matches_order_amount',
			static function ( $check, $payment, $order, $gateway ) use ( &$seen ) {
				$seen = array(
					'check_is_error' => is_wp_error( $check ),
					'total'          => $payment['purchase']['total_override'],
					'currency'       => $payment['purchase']['currency'],
					'order_currency' => $order->get_currency(),
					'gateway'        => $gateway->id,
				);

				return true;
			},
			10,
			4
		);

		try {
			$this->deliver( $this->purchase( 'purchase-own', null, 45000, null, 'MYR' ) );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertTrue( $seen['check_is_error'] );
		$this->assertSame( 45000, $seen['total'] );
		$this->assertSame( 'MYR', $seen['currency'] );
		$this->assertSame( 'USD', $seen['order_currency'] );
		$this->assertSame( 'wc_gateway_chip', $seen['gateway'] );

		$this->assertSame( 'processing', $this->order->get_status() );
		$this->assertSame( 'purchase-own', $this->order->get_transaction_id() );
	}

	/**
	 * A converter that cannot vouch for the figures keeps the order on hold, with
	 * its own message in the note.
	 */
	public function test_a_converter_can_keep_the_order_on_hold() {
		$GLOBALS['__chip_test_order_total']    = 100.00;
		$GLOBALS['__chip_test_order_currency'] = 'USD';

		add_filter(
			'chip_wc_gateway_chip_payment_matches_order_amount',
			static function () {
				return new WP_Error( 'chip_convert_amount_unknown', 'Converted amount could not be verified.' );
			},
			10,
			4
		);

		try {
			$this->deliver( $this->purchase( 'purchase-own', null, 45000, null, 'MYR' ) );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'on-hold', $this->order->get_status() );
		$this->assertNotEmpty(
			array_filter(
				$this->order->notes,
				static function ( $note ) {
					return false !== strpos( $note, 'Converted amount could not be verified.' );
				}
			)
		);
	}

	/**
	 * Shipping and fees make the products total differ from the charged amount; the
	 * override is what the order total is compared against.
	 */
	public function test_products_total_differing_from_the_override_still_completes() {
		$GLOBALS['__chip_test_order_total'] = 105.00;

		try {
			$this->deliver( $this->purchase( 'purchase-own', null, 10500, 9000 ) );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'processing', $this->order->get_status() );
	}

	/**
	 * Pre-orders are charged a fee rather than the order total, so the amount check
	 * is skipped for them.
	 */
	public function test_pre_order_skips_the_amount_check() {
		$GLOBALS['__chip_test_is_pre_order'] = true;
		$GLOBALS['__chip_test_order_total']  = 500.00;

		try {
			$this->deliver( $this->purchase( 'purchase-own' ) );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'processing', $this->order->get_status() );
	}

	/**
	 * The unsigned redirect path (no X-Signature, purchase id from the session) still
	 * works through the API fetch.
	 */
	public function test_unsigned_redirect_path_completes_the_order() {
		$api          = new Chip_Test_Callback_API();
		$api->payment = $this->purchase( 'purchase-own' );

		$GLOBALS['__chip_test_api']                   = $api;
		$GLOBALS['__chip_test_chosen_payment_method'] = 'purchase-own';
		// The browser returning from the payment page still owns the order
		// through the checkout session.
		$GLOBALS['__chip_test_session_get']['order_awaiting_payment'] = self::ORDER_ID;

		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'processing', $this->order->get_status() );
	}

	/**
	 * An unsigned return without the session or order key is redirected to
	 * the shop and changes nothing.
	 */
	public function test_unsigned_callback_without_ownership_is_rejected() {
		$api          = new Chip_Test_Callback_API();
		$api->payment = $this->purchase( 'purchase-own' );

		$GLOBALS['__chip_test_api'] = $api;

		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false );
			$this->fail( 'The handler accepted an unsigned callback without ownership.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertSame( 'http://example.com/shop/', $e->url );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
		$this->assertSame( '', $this->order->get_transaction_id() );
		$this->assertNotEmpty( $GLOBALS['__chip_test_notices'] );
	}

	/**
	 * A still-unpaid return goes back to the order-pay page, not the
	 * "thank you" page.
	 */
	public function test_unpaid_return_redirects_to_the_pay_page() {
		$payment           = $this->purchase( 'purchase-own' );
		$payment['status'] = 'due';

		$api          = new Chip_Test_Callback_API();
		$api->payment = $payment;

		$GLOBALS['__chip_test_api']                   = $api;
		$GLOBALS['__chip_test_session_get']['order_awaiting_payment'] = self::ORDER_ID;

		try {
			$this->deliver( $payment, false );
			$this->fail( 'The handler did not redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertStringContainsString( '/order-pay/', $e->url );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
	}

	/**
	 * A hold status moves the order on hold and records the transaction.
	 */
	public function test_hold_status_puts_the_order_on_hold() {
		$payment           = $this->purchase( 'purchase-own' );
		$payment['status'] = 'hold';

		try {
			$this->deliver( $payment );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( 'on-hold', $this->order->get_status() );
		$this->assertSame( 'purchase-own', $this->order->get_transaction_id() );
	}

	/**
	 * A fresh authorization clears the expired-hold marker even when the order is
	 * already on-hold, so a re-authorized order stops reading as expired.
	 *
	 * @return void
	 */
	public function test_a_fresh_hold_clears_the_expired_marker() {
		$this->order->update_meta_data( '_chip_hold_expired', 'yes' );
		$this->order->update_status( 'on-hold' );

		$payment           = $this->purchase( 'purchase-own' );
		$payment['status'] = 'hold';

		try {
			$this->deliver( $payment );
			$this->fail( 'The handler did not reach the redirect.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertNotEmpty( $e->url );
		}

		$this->assertSame( '', $this->order->get_meta( '_chip_hold_expired' ) );
	}

	/**
	 * The scheduled status re-check must not bypass the amount check.
	 */
	public function test_status_recheck_does_not_complete_an_amount_mismatch() {
		$GLOBALS['__chip_test_order_total'] = 500.00;

		$api          = new Chip_Test_Callback_API();
		$api->payment = $this->purchase( 'purchase-own' );

		$GLOBALS['__chip_test_api'] = $api;

		$this->gateway()->check_order_status( 'purchase-own', self::ORDER_ID, 1 );

		$this->assertSame( 'on-hold', $this->order->get_status() );
		$this->assertSame( '', $this->order->get_transaction_id() );
	}

	/**
	 * A tampered body dies at the signature check, before the binding.
	 */
	public function test_tampered_body_is_rejected_by_the_signature() {
		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false, 'not-a-signature' );
			$this->fail( 'The handler accepted an unsigned body.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertStringContainsString( 'verification', $e->getMessage() );
		}

		$this->assertSame( 'pending', $this->order->get_status() );
	}

	/**
	 * A missing order id must answer exactly like an order the caller does not
	 * own — same redirect, same notice. Anything else turns the endpoint into a
	 * way to enumerate order ids.
	 *
	 * @return void
	 */
	public function test_unsigned_callback_for_a_missing_order_answers_like_a_foreign_one() {
		$api          = new Chip_Test_Callback_API();
		$api->payment = $this->purchase( 'purchase-own' );

		$GLOBALS['__chip_test_api']     = $api;
		$GLOBALS['__chip_test_notices'] = array();

		// What a foreign order gets: no session, no order key, no signature.
		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false );
			$this->fail( 'The handler accepted an unsigned callback without ownership.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$foreign_url     = $e->url;
			$foreign_notices = $GLOBALS['__chip_test_notices'];
		}

		$GLOBALS['__chip_test_notices'] = array();
		$_GET['id']                     = self::ORDER_ID + 9999;

		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false );
			$this->fail( 'A missing order did not get the ownership refusal.' );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			$this->assertSame( $foreign_url, $e->url );
			$this->assertSame( $foreign_notices, $GLOBALS['__chip_test_notices'] );
		}
	}

	/**
	 * The gateway's own signed callback for an order this site does not have
	 * still gets the order-not-found answer (it retries a non-2xx).
	 *
	 * @return void
	 */
	public function test_signed_callback_for_a_missing_order_still_reports_it_to_the_gateway() {
		$_GET['id'] = self::ORDER_ID + 9999;

		try {
			$this->deliver( $this->purchase( 'purchase-own' ), true );
			$this->fail( 'The handler accepted a signed callback for a missing order.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertStringContainsString( 'Order not found', $e->getMessage() );
		}
	}

	/**
	 * A bogus signature is what a probe sends to look like the gateway. It must
	 * get the same answer on a missing order as on a real one, or the difference
	 * still says which ids exist.
	 *
	 * @return void
	 */
	public function test_a_bogus_signature_answers_the_same_for_a_missing_order_and_a_real_one() {
		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false, 'not-a-signature' );
			$this->fail( 'The handler accepted a bogus signature.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$real_message = $e->getMessage();
		}

		$_GET['id'] = self::ORDER_ID + 9999;

		try {
			$this->deliver( $this->purchase( 'purchase-own' ), false, 'not-a-signature' );
			$this->fail( 'The handler accepted a bogus signature for a missing order.' );
		} catch ( Chip_Test_WpDie_Exception $e ) {
			$this->assertSame( $real_message, $e->getMessage() );
		}
	}
}
