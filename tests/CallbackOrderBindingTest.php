<?php
/**
 * Callback payment binding tests.
 *
 * A callback body is signed, but the signature only proves it came from the
 * gateway: it does not say which order it belongs to. These tests pin down the
 * binding between the purchase in the callback body and the order that
 * received it.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Callback payment binding test case.
 */
class CallbackOrderBindingTest extends GatewayTestCase {

	/**
	 * Build a paid purchase payload.
	 *
	 * @param string $id        Purchase id.
	 * @param string $reference Reference sent on purchase create.
	 * @return array
	 */
	private function payment( $id, $reference ) {
		return array(
			'id'        => $id,
			'status'    => 'paid',
			'reference' => $reference,
			'purchase'  => array(
				'total'    => 10000,
				'currency' => 'MYR',
			),
		);
	}

	/**
	 * Reset the order globals these tests poke at.
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['__chip_test_order_total'],
			$GLOBALS['__chip_test_order_currency']
		);
	}

	/**
	 * Call the validator.
	 *
	 * @param array  $payment        Callback payload.
	 * @param int    $order_id       Order the callback was delivered for.
	 * @param string $stored_id      Purchase id stored on the order.
	 * @param array  $history        Purchase ids previously attempted on the order.
	 * @param string $payment_method Payment method the order was placed with.
	 * @return true|WP_Error
	 */
	private function validate( $payment, $order_id, $stored_id, $history = array(), $payment_method = 'wc_gateway_chip' ) {
		$gateway = $this->newGateway();

		$method = new ReflectionMethod( 'Chip_Woocommerce_Gateway', 'validate_callback_payment' );
		$this->makeAccessible( $method );

		return $method->invoke( $gateway, $payment, $order_id, $stored_id, $history, $payment_method );
	}

	/**
	 * The order's own purchase must be accepted.
	 */
	public function test_accepts_payment_matching_stored_purchase() {
		$result = $this->validate( $this->payment( 'purchase-aaa', '123' ), 123, 'purchase-aaa' );

		$this->assertTrue( $result );
	}

	/**
	 * A purchase that was attempted earlier on the same order stays valid, so a
	 * delayed callback for a superseded attempt still completes the order.
	 */
	public function test_accepts_purchase_from_order_attempt_history() {
		$result = $this->validate(
			$this->payment( 'purchase-old', '123' ),
			123,
			'purchase-new',
			array( 'purchase-old', 'purchase-new' )
		);

		$this->assertTrue( $result );
	}

	/**
	 * A genuine signed payload for another order's purchase must be rejected —
	 * this is the replay case: same store, different order.
	 */
	public function test_rejects_payment_belonging_to_another_order() {
		$result = $this->validate(
			$this->payment( 'purchase-attacker', '999' ),
			123,
			'purchase-victim',
			array( 'purchase-victim' )
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Having a stored purchase id is not enough: the body's id must equal it.
	 */
	public function test_rejects_same_reference_with_different_purchase() {
		$result = $this->validate(
			$this->payment( 'purchase-attacker', '123' ),
			123,
			'purchase-victim',
			array( 'purchase-victim' )
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * An order created before purchase meta was stored has no id to compare
	 * against; the reference (the order id at purchase create) carries the
	 * binding instead.
	 */
	public function test_accepts_legacy_order_without_meta_when_reference_matches() {
		$result = $this->validate( $this->payment( 'purchase-aaa', '123' ), 123, '', array() );

		$this->assertTrue( $result );
	}

	/**
	 * Without meta, a payload that does not identify this order is rejected.
	 */
	public function test_rejects_legacy_order_when_reference_mismatches() {
		$result = $this->validate( $this->payment( 'purchase-attacker', '999' ), 123, '', array() );

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * A payload without a purchase id cannot be bound to anything.
	 */
	public function test_rejects_payment_without_id() {
		$payment = $this->payment( '', '123' );
		unset( $payment['id'] );

		$result = $this->validate( $payment, 123, 'purchase-aaa' );

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * The no-meta fallback must not apply to orders that were never placed through
	 * a CHIP gateway (cash on delivery, bank transfer), where the reference is not
	 * something the gateway generated for that order.
	 */
	public function test_rejects_legacy_fallback_for_non_chip_payment_method() {
		$result = $this->validate(
			$this->payment( 'purchase-aaa', '123' ),
			123,
			'',
			array(),
			'cod'
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Amount check: paid total and currency agree with the order.
	 */
	public function test_amount_matches_order() {
		$GLOBALS['__chip_test_order_total']    = 100.0;
		$GLOBALS['__chip_test_order_currency'] = 'MYR';
		$order                                 = new WC_Order( 123 );

		$result = $this->amount_check( $this->payment( 'purchase-aaa', '123' ), $order );

		$this->assertTrue( $result );
	}

	/**
	 * Amount check: an admin raised the order total after the purchase was created.
	 */
	public function test_amount_mismatch_when_order_total_changed() {
		$GLOBALS['__chip_test_order_total']    = 500.0;
		$GLOBALS['__chip_test_order_currency'] = 'MYR';
		$order                                 = new WC_Order( 123 );

		$result = $this->amount_check( $this->payment( 'purchase-aaa', '123' ), $order );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( 'does not match the order', $result->get_error_message() );
	}

	/**
	 * Amount check: currency changed between purchase and callback.
	 */
	public function test_amount_mismatch_on_currency() {
		$GLOBALS['__chip_test_order_total']    = 100.0;
		$GLOBALS['__chip_test_order_currency'] = 'USD';
		$order                                 = new WC_Order( 123 );

		$result = $this->amount_check( $this->payment( 'purchase-aaa', '123' ), $order );

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Amount check: a payload that carries no purchase details cannot be compared,
	 * so it must not block a completion.
	 */
	public function test_amount_check_is_skipped_without_purchase_details() {
		$GLOBALS['__chip_test_order_total']    = 500.0;
		$GLOBALS['__chip_test_order_currency'] = 'MYR';
		$order                                 = new WC_Order( 123 );

		$payment = $this->payment( 'purchase-aaa', '123' );
		unset( $payment['purchase'] );

		$this->assertTrue( $this->amount_check( $payment, $order ) );
	}

	/**
	 * Call the amount comparison.
	 *
	 * @param array    $payment Purchase payload.
	 * @param WC_Order $order   Order.
	 * @return true|WP_Error
	 */
	private function amount_check( $payment, $order ) {
		$gateway = $this->newGateway();

		$method = new ReflectionMethod( 'Chip_Woocommerce_Gateway', 'payment_matches_order_amount' );
		$this->makeAccessible( $method );

		return $method->invoke( $gateway, $payment, $order );
	}
}
