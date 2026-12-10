<?php
/**
 * Regression tests for refund reporting and for the ownership gate on a
 * subscription payment method change.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Refund reporting and subscription payment method authorization tests.
 */
class RefundAndSubscriptionAuthTest extends GatewayTestCase {

	/**
	 * Reset request and stub state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		unset( $_GET['change_payment_method'] );

		unset( $GLOBALS['__chip_test_order'] );
		unset( $GLOBALS['__chip_test_is_subscription'] );
		unset( $GLOBALS['__chip_test_can_edit_orders'] );
		unset( $GLOBALS['__chip_test_customer_tokens'] );
		unset( $GLOBALS['__chip_test_nonce_valid'] );

		$GLOBALS['__chip_test_current_user_can_calls'] = array();
		$GLOBALS['__chip_test_order_total']            = 10.0;
		$GLOBALS['__chip_test_order_currency']         = 'MYR';
	}

	/**
	 * Reset request and stub state after each test.
	 *
	 * `backupGlobals` is off in phpunit.xml.dist, so every global a test sets
	 * has to be reset here or it leaks into the next case.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_GET['change_payment_method'] );

		unset( $GLOBALS['__chip_test_order'] );
		unset( $GLOBALS['__chip_test_is_subscription'] );
		unset( $GLOBALS['__chip_test_can_edit_orders'] );
		unset( $GLOBALS['__chip_test_customer_tokens'] );
		unset( $GLOBALS['__chip_test_nonce_valid'] );
		unset( $GLOBALS['__chip_test_current_user_can_calls'] );
		unset( $GLOBALS['__chip_test_order_total'] );
		unset( $GLOBALS['__chip_test_order_currency'] );

		parent::tearDown();
	}

	/**
	 * Build a gateway that is allowed to refund.
	 *
	 * @param array $api_stubs Map of API method => return value.
	 * @return Chip_Woocommerce_Gateway
	 */
	private function newRefundGateway( array $api_stubs ) {
		$gateway = $this->newGateway(
			array(
				'secret_key' => 'sk_test',
				'enabled'    => 'yes',
			)
		);
		$this->setGatewayProperty( $gateway, 'id', 'wc_gateway_chip' );
		$this->mockApi( $gateway, $api_stubs );

		return $gateway;
	}

	/**
	 * Register an order stub that wc_get_order() will answer for.
	 *
	 * @param string $transaction_id Transaction id stored on the order.
	 * @return WC_Order
	 */
	private function registerOrder( $transaction_id = 'purch_test' ) {
		$order = new WC_Order( 10 );
		$order->set_transaction_id( $transaction_id );

		$GLOBALS['__chip_test_order'] = $order;

		return $order;
	}

	/**
	 * A gateway that never answered must not be reported as a completed refund.
	 *
	 * Chip_Woocommerce_API::call() returns null on a timeout, a connection
	 * failure or an unreadable body, so process_refund() has to treat a
	 * non-array result as a failure.
	 *
	 * @return void
	 */
	public function test_refund_fails_when_the_gateway_returns_no_response() {
		$gateway = $this->newRefundGateway( array( 'refund_payment' => null ) );
		$order   = $this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_refund_unconfirmed', $result->get_error_code() );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( 'Refund not confirmed', $order->notes[0] );
	}

	/**
	 * An API that answers with a WP_Error keeps its own message.
	 *
	 * @return void
	 */
	public function test_refund_fails_when_the_gateway_returns_a_wp_error() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => new WP_Error( 'timeout', 'Connection timed out' ),
			)
		);
		$order   = $this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_refund_failed', $result->get_error_code() );
		$this->assertSame( 'Connection timed out', $result->get_error_message() );
		$this->assertCount( 0, $order->notes );
	}

	/**
	 * A rejection from the gateway is reported with the gateway's own message.
	 *
	 * @return void
	 */
	public function test_refund_reports_the_gateway_rejection_message() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'__all__' => array(
						array(
							'message' => 'You can only refund this Purchase for 9800.',
							'code'    => 'purchase_refund_error',
						),
					),
				),
			)
		);
		$order   = $this->registerOrder();

		$result = $gateway->process_refund( 10, 200.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_refund_rejected', $result->get_error_code() );
		$this->assertSame( 'You can only refund this Purchase for 9800.', $result->get_error_message() );
		$this->assertCount( 0, $order->notes );
	}

	/**
	 * An error payload without any message still produces a readable failure.
	 *
	 * @return void
	 */
	public function test_refund_falls_back_when_the_error_has_no_message() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'__all__' => array( array( 'code' => 'purchase_refund_error' ) ),
				),
			)
		);
		$this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_refund_rejected', $result->get_error_code() );
		$this->assertSame( 'Refund failed.', $result->get_error_message() );
	}

	/**
	 * A non-array `__all__` payload must not raise a warning while the refund is
	 * being reported (phpunit turns notices into test failures).
	 *
	 * @return void
	 */
	public function test_refund_handles_an_unexpected_error_shape() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'__all__' => array( 'plain message', 123, array( 'not' => 'a message' ) ),
				),
			)
		);
		$this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'plain message; 123', $result->get_error_message() );
	}

	/**
	 * The confirmed path records the refund id and the refunded amount.
	 *
	 * @return void
	 */
	public function test_refund_records_the_refund_id_on_success() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'id'      => 'refund_1',
					'status'  => 'success',
					'payment' => array(
						'amount'   => 1000,
						'currency' => 'MYR',
					),
				),
			)
		);
		$order   = $this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertTrue( $result );
		$this->assertCount( 1, $order->notes );
		$this->assertSame( 'Refunded 10 MYR - Refund ID: refund_1', $order->notes[0] );
	}

	/**
	 * A purchase that the gateway already holds as refunded answers "refunded".
	 *
	 * @return void
	 */
	public function test_refund_accepts_a_refunded_status() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'id'      => 'refund_2',
					'status'  => 'refunded',
					'payment' => array(
						'amount'   => 250,
						'currency' => 'MYR',
					),
				),
			)
		);
		$order   = $this->registerOrder();

		$this->assertTrue( $gateway->process_refund( 10, 2.50, 'test' ) );
		$this->assertSame( 'Refunded 2.5 MYR - Refund ID: refund_2', $order->notes[0] );
	}

	/**
	 * A success payload without payment details falls back to the requested
	 * amount instead of raising a notice after the money has moved.
	 *
	 * @return void
	 */
	public function test_refund_survives_a_success_payload_without_payment_details() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'id'     => 'refund_3',
					'status' => 'success',
				),
			)
		);
		$order   = $this->registerOrder();

		$this->assertTrue( $gateway->process_refund( 10, 7.50, 'test' ) );
		$this->assertSame( 'Refunded 7.5 MYR - Refund ID: refund_3', $order->notes[0] );
	}

	/**
	 * A refund the gateway is still settling is accepted and marked as pending,
	 * so the merchant is not pushed into a second refund.
	 *
	 * @return void
	 */
	public function test_refund_marks_a_pending_refund_without_inviting_a_retry() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'id'     => 'refund_4',
					'status' => 'pending_refund',
				),
			)
		);
		$order   = $this->registerOrder();

		$this->assertTrue( $gateway->process_refund( 10, 10.00, 'test' ) );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( 'Refund pending', $order->notes[0] );
		$this->assertStringContainsString( 'refund_4', $order->notes[0] );
		$this->assertStringContainsString( 'Do not retry', $order->notes[0] );
	}

	/**
	 * Any other status is a failure, and the order records what the gateway
	 * answered plus the refund id.
	 *
	 * @return void
	 */
	public function test_refund_fails_on_an_unexpected_status() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array(
					'id'     => 'refund_5',
					'status' => 'failed',
				),
			)
		);
		$order   = $this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_refund_failed', $result->get_error_code() );
		$this->assertStringContainsString( 'failed', $result->get_error_message() );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( 'status "failed"', $order->notes[0] );
		$this->assertStringContainsString( 'refund_5', $order->notes[0] );
	}

	/**
	 * A response with no status cannot be read as a success either.
	 *
	 * @return void
	 */
	public function test_refund_fails_when_the_response_has_no_status() {
		$gateway = $this->newRefundGateway(
			array(
				'refund_payment' => array( 'id' => 'refund_6' ),
			)
		);
		$order   = $this->registerOrder();

		$result = $gateway->process_refund( 10, 10.00, 'test' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_refund_failed', $result->get_error_code() );
		$this->assertStringContainsString( 'unknown', $result->get_error_message() );
		$this->assertCount( 1, $order->notes );
	}

	/**
	 * A customer who may not edit the subscription cannot start a payment
	 * method change for it, and is told why.
	 *
	 * @return void
	 */
	public function test_process_payment_refuses_a_subscription_the_customer_may_not_edit() {
		$gateway = $this->getMockBuilder( 'Chip_Woocommerce_Gateway' )
			->disableOriginalConstructor()
			->onlyMethods( array( 'process_payment_method_change' ) )
			->getMock();
		$gateway->id = 'wc_gateway_chip';
		$gateway->expects( $this->never() )->method( 'process_payment_method_change' );

		$GLOBALS['__chip_test_is_subscription'] = true;
		$GLOBALS['__chip_test_can_edit_orders']  = false;
		$_GET['change_payment_method']           = '42';

		$result = $gateway->process_payment( 1 );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertSame(
			array( array( 'edit_shop_subscription_payment_method', 42 ) ),
			$GLOBALS['__chip_test_current_user_can_calls']
		);
		$this->assertSame( 'error', $GLOBALS['__chip_test_notices'][0]['type'] );
		$this->assertStringContainsString( 'not allowed', $GLOBALS['__chip_test_notices'][0]['message'] );
	}

	/**
	 * The subscription's own customer still reaches the change flow.
	 *
	 * @return void
	 */
	public function test_process_payment_starts_the_change_for_the_subscription_owner() {
		$gateway = $this->getMockBuilder( 'Chip_Woocommerce_Gateway' )
			->disableOriginalConstructor()
			->onlyMethods( array( 'process_payment_method_change' ) )
			->getMock();
		$gateway->id = 'wc_gateway_chip';
		$gateway->expects( $this->once() )
			->method( 'process_payment_method_change' )
			->with( 42 )
			->willReturn(
				array(
					'result'   => 'success',
					'redirect' => 'https://example.test/chip',
				)
			);

		$GLOBALS['__chip_test_is_subscription'] = true;
		$GLOBALS['__chip_test_can_edit_orders']  = true;
		$_GET['change_payment_method']           = '42';

		$result = $gateway->process_payment( 1 );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame(
			array( array( 'edit_shop_subscription_payment_method', 42 ) ),
			$GLOBALS['__chip_test_current_user_can_calls']
		);
	}
}
