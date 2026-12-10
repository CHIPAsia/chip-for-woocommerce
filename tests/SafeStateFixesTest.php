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
	 * A mismatched payment can be accepted, and the marker is cleared.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_completes_and_clears_marker() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 43 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$order->update_meta_data(
			'_wc_gateway_chip_purchase',
			array(
				'id'     => 'purchase-mismatch',
				'status' => 'paid',
			)
		);
		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-mismatch' );
		$order->update_status( 'on-hold' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertTrue( $result );
		$this->assertTrue( $order->is_paid() );
		$this->assertSame( '', $order->get_meta( '_chip_amount_mismatch_purchase' ) );

		$notes = implode( "\n", $order->notes );
		$this->assertStringContainsString( 'accepted by admin', $notes );
	}

	/**
	 * The marker cannot be used to complete an order that no longer stores
	 * the matching purchase.
	 *
	 * @return void
	 */
	public function test_accept_amount_mismatch_refuses_when_purchase_is_missing() {
		$gateway = $this->gateway();
		$order   = new WC_Order( 44 );
		$GLOBALS['__chip_test_order_payment_method'] = 'wc_gateway_chip';

		$order->update_meta_data( '_chip_amount_mismatch_purchase', 'purchase-gone' );

		$result = $gateway->accept_amount_mismatch( $order );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertFalse( $order->is_paid() );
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
