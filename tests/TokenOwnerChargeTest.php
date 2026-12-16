<?php
/**
 * Saved-card ownership on the charge paths, and a saved card that no longer
 * exists at checkout.
 *
 * auto_charge(), process_pre_order_payments() and change_failing_payment_method()
 * picked a token by gateway alone. A token left on an order by an older version
 * — or copied in by an import — can belong to a different customer, and charging
 * it takes the money off that customer's card. process_payment() posted a token
 * id that no longer resolved left $token null with $token_id still set, so
 * ->get_token() was called on null: a fatal error, not a refusal.
 *
 * @package CHIP_For_WooCommerce
 */

if ( ! class_exists( 'WC_Pre_Orders_Product' ) ) {
	/**
	 * Minimal WooCommerce Pre-Orders product stub.
	 */
	class WC_Pre_Orders_Product {

		/**
		 * Stub for get_pre_order_fee().
		 *
		 * @param mixed $product Product.
		 * @return int
		 */
		public static function get_pre_order_fee( $product ) {
			return 0;
		}
	}
}

/**
 * Order item double for the pre-order charge path.
 */
class Chip_Test_Charge_Item {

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
		return new stdClass();
	}
}

/**
 * Saved payment token double.
 */
class Chip_Test_Charge_Token {

	/** @var int Token id. */
	private $id;

	/** @var int Owner user id. */
	private $user;

	/** @var string Gateway id. */
	private $gateway;

	/** @var string Recurring token. */
	private $token;

	/**
	 * Constructor.
	 *
	 * @param int    $id      Token id.
	 * @param int    $user    Owner user id.
	 * @param string $gateway Gateway id.
	 * @param string $token   Recurring token.
	 */
	public function __construct( $id, $user, $gateway, $token = 'tok-abc' ) {
		$this->id      = $id;
		$this->user    = $user;
		$this->gateway = $gateway;
		$this->token   = $token;
	}

	/**
	 * Token id.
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
		return $this->user;
	}

	/**
	 * Gateway id.
	 *
	 * @return string
	 */
	public function get_gateway_id() {
		return $this->gateway;
	}

	/**
	 * Recurring token.
	 *
	 * @return string
	 */
	public function get_token() {
		return $this->token;
	}
}

/**
 * Order / subscription double for the charge paths.
 */
class Chip_Test_Charge_Order {

	/** @var int Order id. */
	public $id;

	/** @var int Customer id. */
	public $customer;

	/** @var string Status. */
	public $status = 'pending';

	/** @var array Order notes. */
	public $notes = array();

	/** @var array Tokens attached to the order. */
	public $tokens = array();

	/** @var array Added payment tokens. */
	public $attached = array();

	/** @var array Order items. */
	public $items = array();

	/** @var float Total. */
	private $total;

	/**
	 * Constructor.
	 *
	 * @param int   $id       Order id.
	 * @param int   $customer Customer id.
	 * @param float $total    Order total.
	 */
	public function __construct( $id, $customer, $total = 10.00 ) {
		$this->id       = $id;
		$this->customer = $customer;
		$this->total    = $total;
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
		return $this->total;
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
	public function get_billing_phone() {
		return '+60123456789';
	}

	/** @return string */
	public function get_order_number() {
		return (string) $this->id;
	}

	/** @return string */
	public function get_payment_method() {
		return 'wc_gateway_chip';
	}

	/** @return array */
	public function get_items() {
		return $this->items;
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

	/** @return array */
	public function get_payment_tokens() {
		return $this->tokens;
	}

	/**
	 * Add a payment token to the order / subscription.
	 *
	 * @param mixed $token Token.
	 * @return void
	 */
	public function add_payment_token( $token ) {
		$this->attached[] = $token;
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
	 * Add a note.
	 *
	 * @param string $note Note.
	 * @return void
	 */
	public function add_order_note( $note ) {
		$this->notes[] = $note;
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
 * Charge-path token ownership tests.
 */
class TokenOwnerChargeTest extends GatewayTestCase {

	/**
	 * Reset stubs and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['__chip_test_order_tokens']   = array();
		$GLOBALS['__chip_test_customer_tokens'] = array();
	}

	/**
	 * Clean up globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['__chip_test_order_tokens'],
			$GLOBALS['__chip_test_customer_tokens'],
			$GLOBALS['__chip_test_order_user_id']
		);

		parent::tearDown();
	}

	/**
	 * Gateway configured for the charge paths.
	 *
	 * @return Chip_Woocommerce_Gateway
	 */
	private function chargeGateway() {
		return $this->newGateway(
			array(
				'id'                       => 'wc_gateway_chip',
				'due_strict'               => 'no',
				'due_strict_timing'        => '',
				'purchase_time_zone'       => 'Asia/Kuala_Lumpur',
				'enable_additional_charges' => 'no',
				'enable_auto_clear_cart'   => 'no',
			)
		);
	}

	/**
	 * An API mock whose create_payment() answers a purchase and which records
	 * whether charge_payment() was called.
	 *
	 * @param Chip_Woocommerce_Gateway $gateway Gateway.
	 * @param bool                     $expect_charge Whether a charge is expected.
	 * @return void
	 */
	private function mockChargeApi( $gateway, $expect_charge, $expected_token = '' ) {
		$api = $this->createMock( 'Chip_Woocommerce_API' );

		if ( $expect_charge ) {
			$api->method( 'create_payment' )->willReturn(
				array(
					'id'                       => 'purchase-1',
					'status'                   => 'due',
					'checkout_url'             => 'https://gate.example/p/purchase-1/',
					'payment_method_whitelist' => array( 'fpx' ),
				)
			);
			$api->expects( $this->once() )->method( 'charge_payment' )->with(
				'purchase-1',
				array( 'recurring_token' => $expected_token )
			)->willReturn( array( 'status' => 'failed' ) );
		} else {
			// The guards run before create_payment(), so a refused charge
			// leaves no unused purchase behind.
			$api->expects( $this->never() )->method( 'create_payment' );
			$api->expects( $this->never() )->method( 'charge_payment' );
		}

		$this->setGatewayProperty( $gateway, 'cached_api', $api );
	}

	/**
	 * The helper compares the token's owner with the order's customer.
	 *
	 * @return void
	 */
	public function test_token_belongs_to_customer_helper() {
		$gateway = $this->chargeGateway();
		$token   = new Chip_Test_Charge_Token( 1, 7, 'wc_gateway_chip' );

		$this->assertTrue( $this->callGatewayMethod( $gateway, 'token_belongs_to_customer', array( $token, 7 ) ) );
		$this->assertFalse( $this->callGatewayMethod( $gateway, 'token_belongs_to_customer', array( $token, 8 ) ) );
		$this->assertFalse( $this->callGatewayMethod( $gateway, 'token_belongs_to_customer', array( null, 7 ) ) );
		// A guest order (customer 0) and a token with user id 0 must not match.
		$this->assertFalse( $this->callGatewayMethod( $gateway, 'token_belongs_to_customer', array( new Chip_Test_Charge_Token( 2, 0, 'wc_gateway_chip' ), 0 ) ) );
	}

	/**
	 * auto_charge() must not charge a token owned by another customer.
	 *
	 * @return void
	 */
	public function test_auto_charge_skips_a_token_belonging_to_another_customer() {
		$gateway = $this->chargeGateway();
		$this->mockChargeApi( $gateway, false );

		$GLOBALS['__chip_test_order_tokens'] = array(
			new Chip_Test_Charge_Token( 11, 8, 'wc_gateway_chip' ),
		);

		$order = new Chip_Test_Charge_Order( 501, 7 );

		$gateway->auto_charge( 10.00, $order );

		$this->assertSame( 'failed', $order->status );
		$this->assertStringContainsString( 'belongs to a different customer', implode( "\n", $order->notes ) );
	}

	/**
	 * auto_charge() still charges the customer's own card.
	 *
	 * @return void
	 */
	public function test_auto_charge_charges_the_customers_own_token() {
		$gateway = $this->chargeGateway();
		$this->mockChargeApi( $gateway, true, 'tok-abc' );

		$GLOBALS['__chip_test_order_tokens'] = array(
			new Chip_Test_Charge_Token( 11, 7, 'wc_gateway_chip' ),
		);

		$order = new Chip_Test_Charge_Order( 501, 7 );

		$gateway->auto_charge( 10.00, $order );

		$this->assertStringNotContainsString( 'belongs to a different customer', implode( "\n", $order->notes ) );
		// The mock asserted the charge ran once with the customer's own token.
		$this->assertStringContainsString( 'Token ID:', implode( "\n", $order->notes ) );
	}

	/**
	 * The pre-order charge path applies the same owner check.
	 *
	 * @return void
	 */
	public function test_pre_order_charge_skips_a_token_belonging_to_another_customer() {
		$gateway = $this->chargeGateway();
		$this->mockChargeApi( $gateway, false );

		$GLOBALS['__chip_test_order_tokens'] = array(
			new Chip_Test_Charge_Token( 11, 8, 'wc_gateway_chip' ),
		);

		$order          = new Chip_Test_Charge_Order( 601, 7 );
		$order->items[] = new Chip_Test_Charge_Item();

		$gateway->process_pre_order_payments( $order );

		$this->assertSame( 'failed', $order->status );
		$this->assertStringContainsString( 'belongs to a different customer', implode( "\n", $order->notes ) );
	}

	/**
	 * change_failing_payment_method() must not move another customer's card
	 * onto the subscription.
	 *
	 * @return void
	 */
	public function test_change_failing_payment_method_ignores_another_customers_token() {
		$gateway = $this->chargeGateway();

		$foreign = new Chip_Test_Charge_Token( 11, 8, 'wc_gateway_chip' );
		$GLOBALS['__chip_test_customer_tokens'] = array( $foreign );

		$subscription              = new Chip_Test_Charge_Order( 701, 7 );
		$renewal                   = new Chip_Test_Charge_Order( 702, 7 );
		$renewal->tokens           = array( 11 );

		$gateway->change_failing_payment_method( $subscription, $renewal );

		$this->assertSame( array(), $subscription->attached );
	}

	/**
	 * change_failing_payment_method() still moves the customer's own card.
	 *
	 * @return void
	 */
	public function test_change_failing_payment_method_moves_the_customers_own_token() {
		$gateway = $this->chargeGateway();

		$own = new Chip_Test_Charge_Token( 11, 7, 'wc_gateway_chip' );
		$GLOBALS['__chip_test_customer_tokens'] = array( $own );

		$subscription    = new Chip_Test_Charge_Order( 701, 7 );
		$renewal         = new Chip_Test_Charge_Order( 702, 7 );
		$renewal->tokens = array( 11 );

		$gateway->change_failing_payment_method( $subscription, $renewal );

		$this->assertSame( array( $own ), $subscription->attached );
	}

	/**
	 * A posted saved card that no longer exists must fall back to the payment
	 * page instead of calling ->get_token() on null.
	 *
	 * @return void
	 */
	public function test_process_payment_falls_back_when_the_saved_card_is_gone() {
		$gateway = $this->chargeGateway();

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'create_payment' )->willReturn(
			array(
				'id'                       => 'purchase-1',
				'status'                   => 'due',
				'checkout_url'             => 'https://gate.example/p/purchase-1/',
				'payment_method_whitelist' => array( 'fpx' ),
			)
		);
		$api->expects( $this->never() )->method( 'charge_payment' );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$_POST['wc-wc_gateway_chip-payment-token'] = '999';

		$result = $this->runProcessPayment( $gateway );

		// The order is still payable: the customer is sent to the CHIP page.
		$this->assertSame( 'success', $result['result'] );
		$this->assertArrayNotHasKey( 'wc-wc_gateway_chip-payment-token', $_POST );
		$this->assertStringContainsString( 'no longer available', $GLOBALS['__chip_test_notices'][0]['message'] );
	}

	/**
	 * A saved card issued by another gateway is refused with a notice.
	 *
	 * @return void
	 */
	public function test_process_payment_refuses_a_card_from_another_gateway() {
		$gateway = $this->chargeGateway();
		$this->mockChargeApi( $gateway, false );

		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Charge_Token( 21, 0, 'wc_gateway_chip_2' ),
		);

		$_POST['wc-wc_gateway_chip-payment-token'] = '21';

		$result = $this->runProcessPayment( $gateway );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertStringContainsString( 'cannot be used', $GLOBALS['__chip_test_notices'][0]['message'] );
	}


	/**
	 * The pre-order charge path charges the customer's own card.
	 *
	 * @return void
	 */
	public function test_pre_order_charges_the_customers_own_token() {
		$gateway = $this->chargeGateway();
		$this->mockChargeApi( $gateway, true, 'tok-abc' );

		$GLOBALS['__chip_test_order_tokens'] = array(
			new Chip_Test_Charge_Token( 11, 7, 'wc_gateway_chip' ),
		);

		$order          = new Chip_Test_Charge_Order( 601, 7 );
		$order->items[] = new Chip_Test_Charge_Item();

		$gateway->process_pre_order_payments( $order );

		$this->assertStringNotContainsString( 'belongs to a different customer', implode( "\n", $order->notes ) );
		$this->assertStringContainsString( 'Token ID:', implode( "\n", $order->notes ) );
	}

	/**
	 * change_failing_payment_method() must not move a card issued by another
	 * gateway onto the subscription.
	 *
	 * @return void
	 */
	public function test_change_failing_payment_method_ignores_a_token_from_another_gateway() {
		$gateway = $this->chargeGateway();

		$foreign = new Chip_Test_Charge_Token( 11, 7, 'wc_gateway_chip_2' );
		$GLOBALS['__chip_test_customer_tokens'] = array( $foreign );

		$subscription    = new Chip_Test_Charge_Order( 701, 7 );
		$renewal         = new Chip_Test_Charge_Order( 702, 7 );
		$renewal->tokens = array( 11 );

		$gateway->change_failing_payment_method( $subscription, $renewal );

		$this->assertSame( array(), $subscription->attached );
		$this->assertStringContainsString( 'not moved to the subscription', implode( "\n", $renewal->notes ) );
	}

	/**
	 * Another customer's card posted at checkout is refused with a notice.
	 *
	 * @return void
	 */
	public function test_process_payment_refuses_another_customers_card() {
		$gateway = $this->chargeGateway();
		$this->mockChargeApi( $gateway, false );

		$GLOBALS['__chip_test_order_user_id'] = 7;
		$GLOBALS['__chip_test_customer_tokens'] = array(
			new Chip_Test_Charge_Token( 31, 8, 'wc_gateway_chip' ),
		);

		$_POST['wc-wc_gateway_chip-payment-token'] = '31';

		$result = $this->runProcessPayment( $gateway );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertStringContainsString( 'cannot be used', $GLOBALS['__chip_test_notices'][0]['message'] );
	}

	/**
	 * With "skip payment page" on and the dropdown on Card, a stale saved-card
	 * id must not be read as a card selection: the card-only narrowing would
	 * send the customer to a direct_post_url for a form they never filled.
	 *
	 * @return void
	 */
	public function test_stale_card_falls_back_to_the_checkout_url_in_bypass_mode() {
		$gateway = $this->newGateway(
			array(
				'id'                        => 'wc_gateway_chip',
				'bypass_chip'               => 'yes',
				'payment_method_whitelist'  => array( 'visa', 'fpx' ),
				'due_strict'                => 'no',
				'due_strict_timing'         => '',
				'purchase_time_zone'        => 'Asia/Kuala_Lumpur',
				'enable_additional_charges' => 'no',
				'enable_auto_clear_cart'    => 'no',
			)
		);

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'create_payment' )->willReturnCallback(
			static function ( $params ) {
				$wl = isset( $params['payment_method_whitelist'] ) ? (array) $params['payment_method_whitelist'] : array();
				if ( in_array( 'fpx', $wl, true ) ) {
					return array(
						'id'                       => 'purchase-1',
						'status'                   => 'due',
						'checkout_url'             => 'https://gate.example/p/purchase-1/',
						'payment_method_whitelist' => array( 'fpx' ),
					);
				}
				return array(
					'id'                       => 'purchase-1',
					'status'                   => 'due',
					'checkout_url'             => 'https://gate.example/p/purchase-1/',
					'direct_post_url'          => 'https://gate.example/direct-post',
					'payment_method_whitelist' => array( 'visa' ),
				);
			}
		);
		$api->expects( $this->never() )->method( 'charge_payment' );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$_POST['wc-wc_gateway_chip-payment-token']    = '999';
		$_POST['chip_payment_method_wc_gateway_chip'] = 'card';

		$result = $gateway->process_payment( 101 );

		$this->assertSame( 'success', $result['result'] );
		$this->assertStringContainsString( 'https://gate.example/p/purchase-1/', $result['redirect'] );
		$this->assertStringNotContainsString( 'direct-post', $result['redirect'] );
		$this->assertArrayNotHasKey( 'wc-wc_gateway_chip-payment-token', $_POST );
	}

	/**
	 * Run process_payment() and return its answer.
	 *
	 * The handler redirects (throws in tests) once the purchase exists, so the
	 * redirect is treated as the end of a successful path.
	 *
	 * @param Chip_Woocommerce_Gateway $gateway Gateway.
	 * @return array
	 */
	private function runProcessPayment( $gateway ) {
		try {
			return $gateway->process_payment( 101 );
		} catch ( Chip_Test_Redirect_Exception $e ) {
			return array( 'result' => 'success' );
		}
	}
}
