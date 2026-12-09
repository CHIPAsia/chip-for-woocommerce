<?php
/**
 * Tests for the customer-facing "change payment method" token handler.
 *
 * The handler runs on `woocommerce_subscription_change_payment_method_via_pay_shortcode`
 * and trusts the token id posted in `wc-<gateway id>-payment-token`. A customer must
 * never be able to attach another customer's saved card to their own subscription.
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
	 * Constructor.
	 *
	 * @param int $id          Subscription id.
	 * @param int $customer_id Customer (user) id.
	 */
	public function __construct( $id, $customer_id ) {
		$this->id          = $id;
		$this->customer_id = $customer_id;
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
		return true;
	}

	/**
	 * Stub for WC_Subscription::get_time().
	 *
	 * @param string $date_type Date type.
	 * @return int
	 */
	public function get_time( $date_type ) {
		return 0;
	}

	/**
	 * Stub for WC_Subscription::has_status().
	 *
	 * @param array|string $statuses Statuses.
	 * @return bool
	 */
	public function has_status( $statuses ) {
		return true;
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

if ( ! class_exists( 'WCS_Customer_Store' ) ) {
	/**
	 * Minimal WCS_Customer_Store stub that records lookups.
	 */
	class WCS_Customer_Store {

		/**
		 * Number of get_users_subscription_ids() calls.
		 *
		 * @var int
		 */
		public static $lookups = 0;

		/**
		 * Stub for instance().
		 *
		 * @return self
		 */
		public static function instance() {
			return new self();
		}

		/**
		 * Stub for get_users_subscription_ids().
		 *
		 * @param int $customer_id Customer id.
		 * @return array
		 */
		public function get_users_subscription_ids( $customer_id ) {
			self::$lookups++;
			return array();
		}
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

		$GLOBALS['__chip_test_nonce_valid']     = true;
		$GLOBALS['__chip_test_current_user_id'] = 3;
		$GLOBALS['__chip_test_customer_tokens'] = array();
		WCS_Customer_Store::$lookups            = 0;

		unset(
			$_POST['_wcsnonce'],
			$_POST['update_all_subscriptions_payment_method'],
			$_POST['wc-wc_gateway_chip-payment-token']
		);
	}

	/**
	 * Build a gateway without running WC_Payment_Gateway::__construct().
	 *
	 * @return Chip_Test_Change_Payment_Gateway
	 */
	private function newGateway() {
		$reflection = new ReflectionClass( 'Chip_Test_Change_Payment_Gateway' );
		$gateway    = $reflection->newInstanceWithoutConstructor();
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
		$_POST['_wcsnonce'] = 'valid';
		$_POST['wc-wc_gateway_chip-payment-token'] = (string) $token_id;
	}

	/**
	 * Another customer's saved card must never be attached — and the
	 * update-all flag must not reach the customer's subscription list.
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
	}

	/**
	 * A foreign token is rejected even without the update-all flag.
	 */
	public function test_foreign_token_is_rejected_without_update_all() {
		$subscription = new Chip_Test_Change_Payment_Subscription( 12, 3 );

		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Change_Payment_Token( 1, 2 ),
		);

		$this->postToken( 1 );

		$gateway = $this->newGateway();
		$gateway->handle_change_payment_method_shortcode( $subscription );

		$this->assertCount( 0, $gateway->attached );
	}
}
