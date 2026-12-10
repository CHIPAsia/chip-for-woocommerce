<?php
/**
 * Callback purchase binding tests.
 *
 * The callback handler takes the purchase from the request body. These tests pin
 * down the checks that tie that purchase to the order whose callback URL was
 * called.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Callback purchase binding test case.
 */
class CallbackOrderBindingTest extends GatewayTestCase {

	/**
	 * Build a paid purchase payload.
	 *
	 * @param string   $id        Purchase id.
	 * @param string   $reference Reference sent on purchase create.
	 * @param int|null $total     Calculated-from-products total.
	 * @param int|null $override  Charged amount.
	 * @return array
	 */
	private function purchase( $id, $reference, $total = 10000, $override = null ) {
		return array(
			'id'        => $id,
			'status'    => 'paid',
			'reference' => $reference,
			'purchase'  => array(
				'total'          => $total,
				'total_override' => $override,
				'currency'       => 'MYR',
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

		parent::tearDown();
	}

	/**
	 * Call the binding validator.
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
	public function test_accepts_purchase_matching_stored_purchase() {
		$result = $this->validate( $this->purchase( 'purchase-aaa', '123' ), 123, 'purchase-aaa' );

		$this->assertTrue( $result );
	}

	/**
	 * A purchase that was attempted earlier on the same order stays valid, so a
	 * delayed callback for a superseded attempt still completes the order.
	 */
	public function test_accepts_purchase_from_order_attempt_history() {
		$result = $this->validate(
			$this->purchase( 'purchase-old', '123' ),
			123,
			'purchase-new',
			array( 'purchase-old', 'purchase-new' )
		);

		$this->assertTrue( $result );
	}

	/**
	 * A purchase that belongs to a different order must be rejected.
	 */
	public function test_rejects_purchase_belonging_to_another_order() {
		$result = $this->validate(
			$this->purchase( 'purchase-other', '999' ),
			123,
			'purchase-own',
			array( 'purchase-own' )
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Having a stored purchase id is not enough: the body's id must equal it.
	 */
	public function test_rejects_same_reference_with_different_purchase() {
		$result = $this->validate(
			$this->purchase( 'purchase-other', '123' ),
			123,
			'purchase-own',
			array( 'purchase-own' )
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * An order created before purchase meta was stored has no id to compare
	 * against; the reference (the order id at purchase create) carries the
	 * binding instead.
	 */
	public function test_accepts_legacy_order_without_meta_when_reference_matches() {
		$result = $this->validate( $this->purchase( 'purchase-aaa', '123' ), 123, '', array() );

		$this->assertTrue( $result );
	}

	/**
	 * Without meta, a payload that does not identify this order is rejected.
	 */
	public function test_rejects_legacy_order_when_reference_mismatches() {
		$result = $this->validate( $this->purchase( 'purchase-other', '999' ), 123, '', array() );

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * A payload without a purchase id cannot be bound to anything.
	 */
	public function test_rejects_purchase_without_id() {
		$payment = $this->purchase( '', '123' );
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
			$this->purchase( 'purchase-aaa', '123' ),
			123,
			'',
			array(),
			'cod'
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Merchant-created payment blocks are CHIP gateways too, so their orders keep the
	 * no-meta fallback.
	 */
	public function test_accepts_legacy_fallback_for_created_block_payment_method() {
		$result = $this->validate(
			$this->purchase( 'purchase-aaa', '123' ),
			123,
			'',
			array(),
			'chip_block_1'
		);

		$this->assertTrue( $result );
	}

	/**
	 * Amount check: paid total and currency agree with the order.
	 */
	public function test_amount_matches_order() {
		$GLOBALS['__chip_test_order_total']    = 100.0;
		$GLOBALS['__chip_test_order_currency'] = 'MYR';
		$order                                 = new WC_Order( 123 );

		$result = $this->amount_check( $this->purchase( 'purchase-aaa', '123' ), $order );

		$this->assertTrue( $result );
	}

	/**
	 * Amount check: shipping and fees make the products total differ from the charged
	 * amount, so the override is what has to match.
	 */
	public function test_amount_matches_on_total_override() {
		$GLOBALS['__chip_test_order_total']    = 105.0;
		$GLOBALS['__chip_test_order_currency'] = 'MYR';
		$order                                 = new WC_Order( 123 );

		$result = $this->amount_check( $this->purchase( 'purchase-aaa', '123', 9000, 10500 ), $order );

		$this->assertTrue( $result );
	}

	/**
	 * Amount check: an admin raised the order total after the purchase was created.
	 */
	public function test_amount_mismatch_when_order_total_changed() {
		$GLOBALS['__chip_test_order_total']    = 500.0;
		$GLOBALS['__chip_test_order_currency'] = 'MYR';
		$order                                 = new WC_Order( 123 );

		$result = $this->amount_check( $this->purchase( 'purchase-aaa', '123' ), $order );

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

		$result = $this->amount_check( $this->purchase( 'purchase-aaa', '123' ), $order );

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

		$payment = $this->purchase( 'purchase-aaa', '123' );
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

	/**
	 * The payment-method-change callback binds on the subscription id it names.
	 */
	public function test_reference_must_match_the_subscription() {
		$gateway = $this->newGateway();

		$method = new ReflectionMethod( 'Chip_Woocommerce_Gateway', 'validate_callback_reference' );
		$this->makeAccessible( $method );

		$this->assertTrue( $method->invoke( $gateway, $this->purchase( 'purchase-aaa', '77' ), 77 ) );
		$this->assertInstanceOf( WP_Error::class, $method->invoke( $gateway, $this->purchase( 'purchase-aaa', '78' ), 77 ) );
	}

	/**
	 * A token purchase is only accepted for the customer it was created for.
	 */
	public function test_token_purchase_must_be_the_one_started_for_that_customer() {
		$gateway = $this->newGateway();

		$method = new ReflectionMethod( 'Chip_Woocommerce_Gateway', 'validate_token_purchase_owner' );
		$this->makeAccessible( $method );

		$payment = $this->purchase( 'purchase-aaa', '42' );

		$this->assertInstanceOf( WP_Error::class, $method->invoke( $gateway, $payment ) );

		set_transient( 'chip_token_purchase_purchase-aaa', 42, 60 );
		$this->assertTrue( $method->invoke( $gateway, $payment ) );

		set_transient( 'chip_token_purchase_purchase-aaa', 7, 60 );
		$this->assertInstanceOf( WP_Error::class, $method->invoke( $gateway, $payment ) );

		delete_transient( 'chip_token_purchase_purchase-aaa' );
	}
}
