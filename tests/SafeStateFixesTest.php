<?php
/**
 * Tests for the implicit-state fixes: capture completion, amount-mismatch
 * resolution, expired holds and redirect URL building.
 *
 * @package CHIP_For_WooCommerce
 */

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! class_exists( 'Chip_Woocommerce_Void_Payment' ) ) {
	require_once dirname( __DIR__ ) . '/includes/class-chip-woocommerce-void-payment.php';
}

/**
 * Regression tests for states that previously had no explicit transition.
 */
class SafeStateFixesTest extends GatewayTestCase {

	/**
	 * Build a gateway with the given properties.
	 *
	 * @param array $options Properties.
	 * @return Chip_Woocommerce_Gateway
	 */
	private function gateway( array $options = array() ) {
		return $this->newGateway(
			array_merge(
				array(
					'id'                       => 'wc_gateway_chip',
					'payment_method_whitelist' => array(),
					'bypass_chip'              => 'yes',
				),
				$options
			)
		);
	}

	/**
	 * A capture answer has no checkout fields. Completing with it must not
	 * raise undefined-index warnings (PHPUnit turns them into exceptions).
	 *
	 * @return void
	 */
	public function test_payment_complete_accepts_capture_payload() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 42 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$gateway->payment_complete(
			$order,
			array(
				'id'     => 'purchase-capture',
				'status' => 'paid',
			)
		);

		$this->assertTrue( $order->is_paid() );
		$this->assertSame( 'purchase-capture', $order->get_transaction_id() );
		$this->assertSame( 'purchase-capture', $order->get_meta( '_wc_gateway_chip_purchase' )['id'] );
		$this->assertNotEmpty( $order->notes );
	}

	/**
	 * Build the payload the gateway returns for a paid purchase.
	 *
	 * @param string $id        Purchase id.
	 * @param int    $amount    Paid amount in minor units.
	 * @param string $reference Reference (order id).
	 * @return array
	 */
	private function paid_payment( $id, $amount = 10000, $reference = '43' ) {
		return array(
			'id'        => $id,
			'status'    => 'paid',
			'reference' => $reference,
			'payment'   => array(
				'amount'   => $amount,
				'currency' => 'MYR',
			),
			'purchase'  => array(
				'total_override' => $amount,
				'currency'       => 'MYR',
			),
		);
	}

	/**
	 * A mismatched payment can be accepted, and the marker is cleared.
	 *
	 * The purchase is read back from the gateway, not from the order: the stored
	 * payload is the creation response and says nothing about whether the money
	 * arrived.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_completes_and_clears_marker() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 43 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';
		$GLOBALS['__chip_test_order_total']          = 100.0;
		$GLOBALS['__chip_test_order_currency']       = 'MYR';

		$payment = $this->paid_payment( 'purchase-mismatch' );

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'get_payment' )->willReturn( $payment );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		// The creation response is what the order stores; it carries no card data.
		$order->update_meta_data(
			'_wc_gateway_chip_purchase',
			array(
				'id'     => 'purchase-mismatch',
				'status' => 'created',
			)
		);
		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-mismatch' );
		$order->update_status( 'on-hold' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertTrue( $result );
		$this->assertTrue( $order->is_paid() );
		$this->assertSame( 'purchase-mismatch', $order->get_transaction_id() );
		$this->assertSame( '', $order->get_meta( '_chip_amount_mismatch_purchase' ) );

		$notes = implode( "\n", $order->notes );
		$this->assertStringContainsString( 'accepted by', $notes );
		$this->assertStringContainsString( 'Received 100.00 MYR', $notes );
		$this->assertStringContainsString( 'order total of 100.00 MYR', $notes );
	}

	/**
	 * An order that moved on (refunded, cancelled, already paid) is not resolved
	 * by this action.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_refuses_an_order_that_is_not_on_hold() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 46 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-mismatch' );
		$order->update_status( 'cancelled' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'chip_mismatch_order_moved', $result->get_error_code() );
		$this->assertFalse( $order->is_paid() );
	}

	/**
	 * A payment the gateway says is not paid cannot be accepted, even with the
	 * marker set.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_refuses_a_payment_the_gateway_has_not_paid() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 47 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$payment         = $this->paid_payment( 'purchase-refunded', 10000, '47' );
		$payment['status'] = 'refunded';

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'get_payment' )->willReturn( $payment );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-refunded' );
		$order->update_status( 'on-hold' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'chip_mismatch_not_paid', $result->get_error_code() );
		$this->assertFalse( $order->is_paid() );
	}

	/**
	 * The marker names the purchase that raised the hold, which may be an earlier
	 * attempt than the one the order has stored, so looking it up by the marker is
	 * what makes it resolvable.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_resolves_a_hold_from_an_earlier_attempt() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 48 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';
		$GLOBALS['__chip_test_order_total']          = 50.0;
		$GLOBALS['__chip_test_order_currency']       = 'MYR';

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'get_payment' )->willReturn( $this->paid_payment( 'purchase-earlier', 5000, '48' ) );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		// The order's stored purchase is a later attempt.
		$order->update_meta_data(
			'_wc_gateway_chip_purchase',
			array(
				'id'     => 'purchase-later',
				'status' => 'created',
			)
		);
		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-earlier' );
		$order->update_status( 'on-hold' );

		$this->assertTrue( $gateway->accept_amount_mismatch( $order ) );
		$this->assertSame( 'purchase-earlier', $order->get_transaction_id() );
	}

	/**
	 * A payment the gateway cannot return, or returns for another order, leaves
	 * the order alone.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_refuses_when_purchase_is_missing() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 44 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'get_payment' )->willReturn( null );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-gone' );
		$order->update_status( 'on-hold' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertFalse( $order->is_paid() );
		$this->assertSame( 'purchase-gone', $order->get_meta( '_chip_amount_mismatch_purchase' ) );
	}

	/**
	 * The gateway's answer must belong to this order.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_refuses_a_payment_for_another_order() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 49 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$api = $this->createMock( 'Chip_Woocommerce_API' );
		$api->method( 'get_payment' )->willReturn( $this->paid_payment( 'purchase-other', 10000, '999' ) );
		$this->setGatewayProperty( $gateway, 'cached_api', $api );

		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-other' );
		$order->update_status( 'on-hold' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertFalse( $order->is_paid() );
	}

	/**
	 * A payload without the card fields must not become an empty saved card.
	 *
	 * @return void
	 */
	public function test_store_recurring_token_refuses_a_payload_without_card_data() {
		$gateway = $this->gateway();
		$this->setGatewayProperty( $gateway, 'cached_api', $this->createMock( 'Chip_Woocommerce_API' ) );

		$complete = array(
			'id'                => 'purchase-token',
			'is_recurring_token' => true,
			'transaction_data'  => array(
				'extra' => array(
					'masked_pan' => '444433******1111',
					'card_brand' => 'visa',
				),
			),
		);

		$without_pan = $complete;
		unset( $without_pan['transaction_data']['extra']['masked_pan'] );

		$without_brand = $complete;
		unset( $without_brand['transaction_data']['extra']['card_brand'] );

		$without_id = $complete;
		unset( $without_id['id'] );
		$without_id['is_recurring_token'] = false;

		$this->assertFalse( $gateway->store_recurring_token( $without_pan, 7 ), 'A payload with no masked pan must not create a token.' );
		$this->assertFalse( $gateway->store_recurring_token( $without_brand, 7 ), 'A payload with no card brand must not create a token.' );
		$this->assertFalse( $gateway->store_recurring_token( $without_id, 7 ), 'A payload with no purchase id must not create a token.' );
	}

	/**
	 * Cancelling an order whose hold is past the 30-day window records the
	 * stuck authorization explicitly instead of failing silently.
	 *
	 * @return void
	 */
	public function test_expired_hold_on_cancel_is_recorded() {
		$void  = new Chip_Woocommerce_Void_Payment();
		$order = new WC_Order( 45 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$order->update_meta_data( '_chip_can_void', 'yes' );
		$order->update_meta_data( '_chip_hold_timestamp', time() - ( 31 * DAY_IN_SECONDS ) );
		$order->update_status( 'on-hold' );

		$void->maybe_auto_void_on_status_change( 45, 'on-hold', 'cancelled', $order );

		$this->assertSame( 'yes', $order->get_meta( '_chip_hold_expired' ) );

		$notes = implode( "\n", $order->notes );
		$this->assertStringContainsString( 'older than 30 days', $notes );
	}

	/**
	 * Redirect query strings must survive a URL that already has parameters.
	 *
	 * @return void
	 */
	public function test_bypass_chip_appends_preferred_with_ampersand() {
		$gateway = $this->gateway( array( 'payment_method_whitelist' => array( 'fpx' ) ) );

		$_POST['chip_payment_method'] = 'fpx:MB2U0227';

		$result = $gateway->bypass_chip( 'https://example.com/checkout?order=1', array() );

		unset( $_POST['chip_payment_method'] );

		$this->assertSame( 'https://example.com/checkout?order=1&preferred=fpx&fpx_bank_code=MB2U0227', $result );
	}
}
