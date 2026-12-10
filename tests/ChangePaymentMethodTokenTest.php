<?php
/**
 * Tests for the customer-facing "change payment method" token handler.
 *
 * The handler runs on `woocommerce_subscription_change_payment_method_via_pay_shortcode`
 * and takes a token id from `wc-<gateway id>-payment-token`. Only a saved card that
 * belongs to the subscription's customer and to this gateway instance may be
 * attached to the subscription.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Subscription stub for the change-payment-method token tests.
 */
class Chip_Test_Change_Payment_Subscription {

	/**
	 * Subscription id.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Customer (user) id.
	 *
	 * @var int
	 */
	private $customer_id;

	/**
	 * Whether the payment method supports subscription features.
	 *
	 * @var bool
	 */
	private $supports;

	/**
	 * Value returned for get_time( 'next_payment' ).
	 *
	 * @var int
	 */
	private $next_payment;

	/**
	 * Whether has_status() reports an active/on-hold subscription.
	 *
	 * @var bool
	 */
	private $status_ok;

	/**
	 * Constructor.
	 *
	 * @param int   $id          Subscription id.
	 * @param int   $customer_id Customer (user) id.
	 * @param array $args        Optional behaviour overrides.
	 */
	public function __construct( $id, $customer_id, $args = array() ) {
		$args = array_merge(
			array(
				'supports'     => true,
				'next_payment' => 1790000000,
				'status_ok'    => true,
			),
			$args
		);

		$this->id           = $id;
		$this->customer_id  = $customer_id;
		$this->supports     = $args['supports'];
		$this->next_payment = $args['next_payment'];
		$this->status_ok    = $args['status_ok'];
	}

	/**
	 * Get the subscription id.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Stub for WC_Order::get_order_number(), used by log_order_info().
	 *
	 * @return int
	 */
	public function get_order_number() {
		return $this->id;
	}

	/**
	 * Get the subscription's customer id.
	 *
	 * @return int
	 */
	public function get_customer_id() {
		return $this->customer_id;
	}

	/**
	 * Stub for WC_Subscription::payment_method_supports().
	 *
	 * @param string $feature Feature.
	 * @return bool
	 */
	public function payment_method_supports( $feature ) {
		return $this->supports;
	}

	/**
	 * Stub for WC_Subscription::get_time().
	 *
	 * @param string $date_type Date type.
	 * @return int
	 */
	public function get_time( $date_type ) {
		return 'next_payment' === $date_type ? $this->next_payment : 0;
	}

	/**
	 * Stub for WC_Subscription::has_status().
	 *
	 * @param array|string $statuses Statuses.
	 * @return bool
	 */
	public function has_status( $statuses ) {
		return $this->status_ok;
	}
}

/**
 * Saved-card token stub.
 */
class Chip_Test_Change_Payment_Token {

	/**
	 * Token id.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Gateway id.
	 *
	 * @var string
	 */
	private $gateway_id;

	/**
	 * Owner user id.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Constructor.
	 *
	 * @param int    $id         Token id.
	 * @param int    $user_id    Owner user id.
	 * @param string $gateway_id Gateway id.
	 */
	public function __construct( $id, $user_id, $gateway_id = 'wc_gateway_chip' ) {
		$this->id         = $id;
		$this->user_id    = $user_id;
		$this->gateway_id = $gateway_id;
	}

	/**
	 * Get the token id.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get the owner user id.
	 *
	 * @return int
	 */
	public function get_user_id() {
		return $this->user_id;
	}

	/**
	 * Get the gateway id.
	 *
	 * @return string
	 */
	public function get_gateway_id() {
		return $this->gateway_id;
	}
}

/**
 * Gateway stub that records token attachments instead of writing them.
 */
class Chip_Test_Change_Payment_Gateway extends Chip_Woocommerce_Gateway {

	/**
	 * Recorded add_payment_token() calls.
	 *
	 * @var array
	 */
	public $attached = array();

	/**
	 * Record the call instead of attaching the token.
	 *
	 * @param int                 $order_id Order or subscription id.
	 * @param WC_Payment_Token_CC $token    Payment token.
	 * @return void
	 */
	public function add_payment_token( $order_id, $token ) {
		$this->attached[] = array(
			'order_id' => $order_id,
			'token'    => $token,
		);
	}
}

/**
 * Change-payment-method token handler test case.
 */
class ChangePaymentMethodTokenTest extends PHPUnit\Framework\TestCase {

	/**
	 * Reset stub state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['__chip_test_nonce_valid']       = true;
		$GLOBALS['__chip_test_current_user_id']   = 3;
		$GLOBALS['__chip_test_customer_tokens']   = array();
		$GLOBALS['__chip_test_subscriptions']     = array();
		$GLOBALS['__chip_test_subscription_ids']  = array();
		$GLOBALS['__chip_test_notices']           = array();
		WCS_Customer_Store::$lookups              = 0;

		unset(
			$_POST['_wcsnonce'],
			$_POST['update_all_subscriptions_payment_method'],
			$_POST['wc-wc_gateway_chip-payment-token']
		);
	}

	/**
	 * Drop the globals the handler and its stubs read.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['__chip_test_nonce_valid'],
			$GLOBALS['__chip_test_current_user_id'],
			$GLOBALS['__chip_test_customer_tokens'],
			$GLOBALS['__chip_test_subscriptions'],
			$GLOBALS['__chip_test_subscription_ids'],
			$GLOBALS['__chip_test_notices']
		);

		parent::tearDown();
	}

	/**
	 * Build a gateway without running WC_Payment_Gateway::__construct().
	 *
	 * @return Chip_Test_Change_Payment_Gateway
	 */
	private function newGateway() {
		$reflection  = new ReflectionClass( 'Chip_Test_Change_Payment_Gateway' );
		$gateway     = $reflection->newInstanceWithoutConstructor();
		$gateway->id = 'wc_gateway_chip';

		return $gateway;
	}

	/**
	 * Post a token id through the gateway's form field.
	 *
	 * @param string $token_id Token id as posted.
	 * @return void
	 */
	private function postToken( $token_id ) {
		$_POST['_wcsnonce']                        = 'valid';
		$_POST['wc-wc_gateway_chip-payment-token'] = (string) $token_id;
	}

	/**
	 * Error notices recorded by wc_add_notice().
	 *
	 * @return array
	 */
	private function errorNotices() {
		$notices = isset( $GLOBALS['__chip_test_notices'] ) ? $GLOBALS['__chip_test_notices'] : array();

		return array_values(
			array_filter(
				$notices,
				static function ( $notice ) {
					return 'error' === $notice['type'];
				}
			)
		);
	}

	/**
	 * A card that belongs to another customer must not be attached, the card
	 * holder must be told, and the subscription must stay on its current
	 * payment method.
	 */
	public function test_foreign_token_is_rejected() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		// Token 1 belongs to user 2; the viewer and the subscription are user 3.
		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 2 ),
		);

		$this->postToken( 1 );
		$_POST['update_all_subscriptions_payment_method'] = '1';

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 0, $gateway->attached );
		$this->assertSame( 0, WCS_Customer_Store::$lookups );
		$this->assertCount( 1, $this->errorNotices() );
		$this->assertFalse( $gateway->skip_payment_method_change_for_rejected_token( true ) );
	}

	/**
	 * A token saved under a different CHIP gateway instance cannot be charged
	 * by this one, so it must be rejected as well.
	 */
	public function test_token_from_another_gateway_is_rejected() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 3, 'wc_gateway_chip_3' ),
		);

		$this->postToken( 1 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 0, $gateway->attached );
		$this->assertCount( 1, $this->errorNotices() );
	}

	/**
	 * A token id that does not resolve must not be attached (and must not
	 * reach add_payment_token() as null).
	 */
	public function test_unknown_token_id_is_rejected() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		$this->postToken( 99 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 0, $gateway->attached );
		$this->assertCount( 1, $this->errorNotices() );
	}

	/**
	 * Someone who is not the subscription's customer cannot drive the
	 * handler even with a token that belongs to that customer.
	 */
	public function test_token_is_rejected_when_viewer_is_not_the_customer() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		// Viewer is user 2; the subscription belongs to user 3.
		$GLOBALS['__chip_test_current_user_id'] = 2;
		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 3 ),
		);

		$this->postToken( 1 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 0, $gateway->attached );
	}

	/**
	 * A subscription without a customer cannot carry a saved card.
	 */
	public function test_subscription_without_customer_is_rejected() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 0 );

		$GLOBALS['__chip_test_current_user_id'] = 0;
		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 0 ),
		);

		$this->postToken( 1 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 0, $gateway->attached );
		$this->assertCount( 1, $this->errorNotices() );
	}

	/**
	 * A false subscription (what wcs_get_subscription() returns for a bad id)
	 * must not be dereferenced.
	 */
	public function test_false_subscription_is_ignored() {
		$this->postToken( 1 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( false );

		$this->assertCount( 0, $gateway->attached );
		$this->assertCount( 0, $this->errorNotices() );
	}

	/**
	 * No token posted, or the "add new card" choice: nothing to attach, and no
	 * error notice so the new-card flow continues normally.
	 */
	public function test_new_or_missing_token_is_a_no_op() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		$gateway = $this->newGateway();

		$gateway->handle_change_payment_method_shortcode( $subscription );
		$this->assertCount( 0, $gateway->attached );

		$this->postToken( 'new' );
		$gateway->handle_change_payment_method_shortcode( $subscription );
		$this->assertCount( 0, $gateway->attached );

		$this->assertCount( 0, $this->errorNotices() );
		$this->assertTrue( $gateway->skip_payment_method_change_for_rejected_token( true ) );
	}

	/**
	 * The customer's own token still switches normally.
	 */
	public function test_own_token_is_attached() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 3 ),
		);

		$this->postToken( 1 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 1, $gateway->attached );
		$this->assertSame( 12, $gateway->attached[0]['order_id'] );
		$this->assertSame( 1, $gateway->attached[0]['token']->get_id() );
		$this->assertCount( 0, $this->errorNotices() );
		$this->assertTrue( $gateway->skip_payment_method_change_for_rejected_token( true ) );
	}

	/**
	 * The update-all loop reuses the validated token for the customer's other
	 * eligible subscriptions and skips the ones that cannot be updated.
	 */
	public function test_update_all_attaches_the_validated_token_to_eligible_subscriptions() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 3 ),
		);

		$GLOBALS['__chip_test_subscriptions'] = array(
			// Eligible.
			13 => new Chip_Test_Change_Payment_Subscription( 13, 3 ),
			// No remaining payment.
			14 => new Chip_Test_Change_Payment_Subscription( 14, 3, array( 'next_payment' => 0 ) ),
			// Not active/on-hold.
			15 => new Chip_Test_Change_Payment_Subscription( 15, 3, array( 'status_ok' => false ) ),
			// Gateway does not support a subscription change.
			16 => new Chip_Test_Change_Payment_Subscription( 16, 3, array( 'supports' => false ) ),
		);

		$GLOBALS['__chip_test_subscription_ids'] = array( 12, 13, 14, 15, 16 );

		$this->postToken( 1 );
		$_POST['update_all_subscriptions_payment_method'] = '1';

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$order_ids = array_column( $gateway->attached, 'order_id' );

		$this->assertSame( array( 12, 13 ), $order_ids );
		$this->assertSame( 1, $gateway->attached[1]['token']->get_id() );
	}
}
