<?php
/**
 * Binding tests for the subscription payment-method-change callback.
 *
 * The callback has to prove the purchase it carries was started by this site for
 * that subscription, so the reference alone is not what decides it.
 *
 * @package CHIP_For_WooCommerce
 */

/**
 * Minimal subscription stub that stores meta.
 */
class Chip_Test_Bind_Subscription {

	/** @var int Subscription id. */
	private $id;

	/** @var array Subscription meta. */
	private $meta = array();

	/**
	 * Constructor.
	 *
	 * @param int   $id   Subscription id.
	 * @param array $meta Initial meta.
	 */
	public function __construct( $id, array $meta = array() ) {
		$this->id   = $id;
		$this->meta = $meta;
	}

	/**
	 * Get subscription id.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get subscription meta.
	 *
	 * @param string $key Meta key.
	 * @return mixed
	 */
	public function get_meta( $key ) {
		return array_key_exists( $key, $this->meta ) ? $this->meta[ $key ] : '';
	}

	/**
	 * Set subscription meta.
	 *
	 * @param string $key   Meta key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function update_meta_data( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	/**
	 * Persist (no-op).
	 *
	 * @return void
	 */
	public function save() {}
}

/**
 * Payment-method-change binding test case.
 */
class PaymentMethodChangeBindingTest extends GatewayTestCase {

	/**
	 * Clean up the subscription global between tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['__chip_test_subscription'] );

		parent::tearDown();
	}

	/**
	 * Build a gateway with a known brand.
	 *
	 * @return Chip_Woocommerce_Gateway
	 */
	private function gateway() {
		$gateway = $this->newGateway( array( 'brand_id' => 'brand-own' ) );
		$this->setGatewayProperty( $gateway, 'id', 'wc_gateway_chip' );

		return $gateway;
	}

	/**
	 * Register a subscription that WCS lookups will answer for.
	 *
	 * @param int   $id   Subscription id.
	 * @param array $meta Meta stored on it.
	 * @return Chip_Test_Bind_Subscription
	 */
	private function subscription( $id, array $meta = array() ) {
		$subscription                 = new Chip_Test_Bind_Subscription( $id, $meta );
		$GLOBALS['__chip_test_subscription'] = $subscription;

		return $subscription;
	}

	/**
	 * The purchase the session started is accepted.
	 *
	 * @return void
	 */
	public function test_accepts_the_purchase_recorded_for_the_session() {
		$this->subscription( 42 );

		$this->assertTrue(
			$this->gateway()->validate_payment_method_change_purchase(
				array(
					'id'       => 'purchase-session',
					'brand_id' => 'brand-own',
				),
				42,
				'purchase-session'
			)
		);
	}

	/**
	 * A purchase stored on the subscription is accepted, so losing the session
	 * mid-payment does not lose the change.
	 *
	 * @return void
	 */
	public function test_accepts_a_purchase_recorded_on_the_subscription() {
		$this->subscription( 42, array( '_chip_payment_method_change_purchases' => array( 'purchase-stored' ) ) );

		$this->assertTrue(
			$this->gateway()->validate_payment_method_change_purchase(
				array(
					'id'       => 'purchase-stored',
					'brand_id' => 'brand-own',
				),
				42
			)
		);
	}

	/**
	 * A purchase this site never started for the subscription is refused.
	 *
	 * @return void
	 */
	public function test_rejects_a_purchase_that_was_not_recorded() {
		$this->subscription( 42, array( '_chip_payment_method_change_purchases' => array( 'purchase-stored' ) ) );

		$result = $this->gateway()->validate_payment_method_change_purchase(
			array(
				'id'       => 'purchase-other',
				'brand_id' => 'brand-own',
			),
			42,
			'purchase-session'
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_callback_payment_mismatch', $result->get_error_code() );
	}

	/**
	 * With nothing recorded (an upgrade mid-flow) the reference check decides, so
	 * this step does not block a change that was already in progress.
	 *
	 * @return void
	 */
	public function test_allows_the_reference_check_when_nothing_was_recorded() {
		$this->subscription( 42 );

		$this->assertTrue(
			$this->gateway()->validate_payment_method_change_purchase(
				array(
					'id'       => 'purchase-anything',
					'brand_id' => 'brand-own',
				),
				42
			)
		);
	}

	/**
	 * A purchase created under another brand is refused.
	 *
	 * @return void
	 */
	public function test_rejects_a_purchase_for_another_brand() {
		$this->subscription( 42 );

		$result = $this->gateway()->validate_payment_method_change_purchase(
			array(
				'id'       => 'purchase-session',
				'brand_id' => 'brand-theirs',
			),
			42,
			'purchase-session'
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_callback_brand_mismatch', $result->get_error_code() );
	}

	/**
	 * A payload without a purchase id cannot be matched to anything.
	 *
	 * @return void
	 */
	public function test_rejects_a_payload_without_a_purchase_id() {
		$this->subscription( 42 );

		$result = $this->gateway()->validate_payment_method_change_purchase( array( 'reference' => '42' ), 42 );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'chip_callback_payment_id_missing', $result->get_error_code() );
	}

	/**
	 * A payload that carries no brand is not judged on brand.
	 *
	 * @return void
	 */
	public function test_brand_check_ignores_a_payload_without_a_brand() {
		$this->subscription( 42 );

		$this->assertTrue( $this->gateway()->payment_brand_matches( array( 'id' => 'x' ) ) );
	}

	/**
	 * The legacy order fallback (no stored purchase, reference only) now also
	 * requires the purchase to belong to this gateway's brand.
	 *
	 * @return void
	 */
	public function test_legacy_callback_fallback_requires_a_matching_brand() {
		$gateway = $this->gateway();
		$method  = new ReflectionMethod( 'Chip_Woocommerce_Gateway', 'validate_callback_payment' );
		$this->makeAccessible( $method );

		$accepted = $method->invoke(
			$gateway,
			array(
				'id'        => 'purchase-1',
				'reference' => '99',
				'brand_id'  => 'brand-own',
			),
			99,
			'',
			array(),
			'wc_gateway_chip'
		);

		$refused = $method->invoke(
			$gateway,
			array(
				'id'        => 'purchase-1',
				'reference' => '99',
				'brand_id'  => 'brand-theirs',
			),
			99,
			'',
			array(),
			'wc_gateway_chip'
		);

		$this->assertTrue( $accepted );
		$this->assertInstanceOf( 'WP_Error', $refused );
	}
}
