<?php
/**
 * CHIP for WooCommerce Capture Payment
 *
 * Handles capture payment functionality for delayed capture orders.
 *
 * @package CHIP for WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CHIP Capture Payment class.
 */
class Chip_Woocommerce_Capture_Payment {

	/**
	 * Singleton instance.
	 *
	 * @var Chip_Woocommerce_Capture_Payment
	 */
	private static $instance;

	/**
	 * Get singleton instance.
	 *
	 * @return Chip_Woocommerce_Capture_Payment
	 */
	public static function get_instance() {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->add_actions();
	}

	/**
	 * Add actions.
	 *
	 * @return void
	 */
	public function add_actions() {
		add_action( 'woocommerce_order_item_add_action_buttons', array( $this, 'add_capture_button' ) );
		add_action( 'woocommerce_order_item_add_action_buttons', array( $this, 'add_accept_mismatch_button' ) );
		add_action( 'wp_ajax_chip_capture_payment', array( $this, 'ajax_capture_payment' ) );
		add_action( 'wp_ajax_chip_accept_mismatch_payment', array( $this, 'ajax_accept_mismatch_payment' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_auto_capture_on_status_change' ), 10, 4 );
	}

	/**
	 * Auto-capture payment when order status changes to a paid status.
	 *
	 * @param int       $order_id   Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order      Order object.
	 * @return void
	 * @throws \Throwable When the gateway call fails; the order lock is released first.
	 */
	public function maybe_auto_capture_on_status_change( $order_id, $old_status, $new_status, $order ) {
		// Only process if changing to a paid status.
		if ( ! in_array( $new_status, wc_get_is_paid_statuses(), true ) ) {
			return;
		}

		// Only apply to CHIP orders.
		if ( ! $this->is_chip_order( $order ) ) {
			return;
		}

		// Only capture if order can be captured.
		if ( 'yes' !== $order->get_meta( '_chip_can_void' ) ) {
			return;
		}

		// Don't capture if hold has expired.
		if ( $this->is_hold_expired( $order ) ) {
			$order->add_order_note( __( 'Auto-capture failed: Authorization has expired (older than 30 days).', 'chip-for-woocommerce' ) );
			return;
		}

		// Get the correct gateway instance.
		$payment_method = $order->get_payment_method();
		$gateway        = Chip_Woocommerce::get_chip_gateway_class( $payment_method );

		if ( ! $gateway ) {
			$order->add_order_note( __( 'Auto-capture failed: Payment gateway not found.', 'chip-for-woocommerce' ) );
			return;
		}

		// Serialize with the manual capture path and re-check under the lock:
		// the order may have completed while this hook waited.
		if ( ! $gateway->get_lock( $order_id ) ) {
			$order->add_order_note( __( 'Auto-capture skipped: another request is processing this order.', 'chip-for-woocommerce' ) );
			return;
		}

		// The object cache may still hold the status and _chip_can_void from
		// before the lock was acquired.
		clean_post_cache( $order_id );
		$order = wc_get_order( $order_id );

		if ( ! $order || 'yes' !== $order->get_meta( '_chip_can_void' ) ) {
			$gateway->release_lock( $order_id );
			return;
		}

		if ( $this->is_hold_expired( $order ) ) {
			$order->add_order_note( __( 'Auto-capture failed: Authorization has expired (older than 30 days).', 'chip-for-woocommerce' ) );
			$gateway->release_lock( $order_id );
			return;
		}

		$payment_method = $order->get_payment_method();

		// Get purchase ID.
		$purchase    = $order->get_meta( '_' . $payment_method . '_purchase' );
		$purchase_id = isset( $purchase['id'] ) ? $purchase['id'] : $order->get_transaction_id();

		if ( ! $purchase_id ) {
			$order->add_order_note( __( 'Auto-capture failed: Purchase ID not found.', 'chip-for-woocommerce' ) );
			$gateway->release_lock( $order_id );
			return;
		}

		// Get the latest order total in cents.
		$amount_in_cents = (int) round( $order->get_total() * 100 );

		// Call CHIP API to capture the payment.
		$chip = $gateway->api();
		try {
			$result = $chip->capture_payment( $purchase_id, array( 'amount' => $amount_in_cents ) );
		} catch ( \Throwable $e ) {
			$gateway->release_lock( $order_id );
			throw $e;
		}

		if ( is_array( $result ) && isset( $result['id'] ) && 'paid' === $result['status'] ) {
			// Mark the order as captured before completing it. The status
			// change below re-enters this hook, so leaving the flag at 'yes'
			// would capture twice. The money has already moved at this point:
			// never restore the flag if completion fails, or a retry would
			// capture again.
			$order->update_meta_data( '_chip_can_void', 'no' );
			$order->save();
			$gateway->release_lock( $order_id );

			// Use gateway's payment_complete method.
			try {
				$gateway->payment_complete( $order, $result );
			} catch ( \Throwable $e ) {
				$gateway->api()->log_error( 'auto-capture completion failed: ' . get_class( $e ) . ': ' . $e->getMessage() . ' Purchase ID: ' . $purchase_id );
				/* translators: 1: error message, 2: Purchase ID */
				$order->add_order_note( sprintf( __( 'Payment auto-captured at the gateway, but the order could not be marked paid: %1$s. Set the order status manually. Purchase ID: %2$s.', 'chip-for-woocommerce' ), $e->getMessage(), $purchase_id ) );
				$order->save();
				return;
			}

			/* translators: %s: Purchase ID */
			$order->add_order_note( sprintf( __( 'Payment auto-captured on status change. Purchase ID: %s.', 'chip-for-woocommerce' ), $purchase_id ) );
			$order->save();
		} else {
			$error_message = __( 'Auto-capture failed.', 'chip-for-woocommerce' );
			if ( is_array( $result ) && isset( $result['__all__'] ) ) {
				$messages = array();
				foreach ( $result['__all__'] as $error ) {
					if ( isset( $error['message'] ) ) {
						$messages[] = $error['message'];
					}
				}
				if ( ! empty( $messages ) ) {
					$error_message .= ' ' . implode( ' ', $messages );
				}
			}
			$gateway->release_lock( $order_id );
			$order->add_order_note( $error_message );
		}
	}

	/**
	 * Check if order uses a CHIP gateway.
	 *
	 * @param \WC_Order $order The order object.
	 * @return bool
	 */
	private function is_chip_order( $order ) {
		return Chip_Woocommerce_Payment_Blocks::is_chip_gateway_id( $order->get_payment_method() );
	}

	/**
	 * Check if the hold has expired (older than 30 days).
	 *
	 * Authorized payments can only be captured within 30 days.
	 *
	 * @param \WC_Order $order The order object.
	 * @return bool True if expired, false otherwise.
	 */
	private function is_hold_expired( $order ) {
		if ( 'yes' === (string) $order->get_meta( '_chip_hold_expired' ) ) {
			return true;
		}

		$hold_timestamp = $order->get_meta( '_chip_hold_timestamp' );

		if ( empty( $hold_timestamp ) ) {
			// If no timestamp, assume it's not expired (backward compatibility).
			return false;
		}

		$thirty_days_in_seconds = 30 * DAY_IN_SECONDS;
		$time_elapsed           = time() - (int) $hold_timestamp;

		return $time_elapsed > $thirty_days_in_seconds;
	}

	/**
	 * Add Capture button for on-hold orders using CHIP gateway.
	 *
	 * @param \WC_Order $order The order object.
	 * @return void
	 */
	public function add_capture_button( $order ) {
		// Only apply to orders using a CHIP gateway.
		if ( ! $this->is_chip_order( $order ) ) {
			return;
		}

		// Only show for orders that can be captured (payment status is 'hold').
		if ( 'yes' !== $order->get_meta( '_chip_can_void' ) ) {
			return;
		}

		// Check if hold has expired (older than 30 days).
		if ( $this->is_hold_expired( $order ) ) {
			?>
			<button type="button" class="button chip-capture-payment chip-capture-expired" disabled title="<?php esc_attr_e( 'Authorization expired after 30 days', 'chip-for-woocommerce' ); ?>">
				<?php esc_html_e( 'Capture Expired', 'chip-for-woocommerce' ); ?>
			</button>
			<p class="description"><?php esc_html_e( 'The authorization is older than 30 days and can no longer be captured. Ask the customer to pay again.', 'chip-for-woocommerce' ); ?></p>
			<?php
			return;
		}

		$order_id = $order->get_id();
		?>
		<button type="button" class="button button-primary chip-capture-payment" data-order-id="<?php echo esc_attr( $order_id ); ?>">
			<?php esc_html_e( 'Capture Payment', 'chip-for-woocommerce' ); ?>
		</button>
		<script type="text/javascript">
			jQuery( function( $ ) {
				$( '.chip-capture-payment' ).on( 'click', function( e ) {
					e.preventDefault();
					var orderId = $( this ).data( 'order-id' );
					var confirmMessage = '<?php echo esc_js( __( 'Are you sure you want to capture this payment? This will charge the authorized amount to the customer\'s card. This action cannot be undone.', 'chip-for-woocommerce' ) ); ?>';
					
					if ( ! confirm( confirmMessage ) ) {
						return;
					}

					var $button = $( this );
					$button.prop( 'disabled', true ).text( '<?php echo esc_js( __( 'Processing...', 'chip-for-woocommerce' ) ); ?>' );

					$.ajax( {
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'chip_capture_payment',
							order_id: orderId,
							security: '<?php echo esc_js( wp_create_nonce( 'chip_capture_payment_' . $order_id ) ); ?>'
						},
						success: function( response ) {
							if ( response.success ) {
								alert( response.data.message );
								location.reload();
							} else {
								alert( response.data.message );
								$button.prop( 'disabled', false ).text( '<?php echo esc_js( __( 'Capture Payment', 'chip-for-woocommerce' ) ); ?>' );
							}
						},
						error: function() {
							alert( '<?php echo esc_js( __( 'An error occurred. Please try again.', 'chip-for-woocommerce' ) ); ?>' );
							$button.prop( 'disabled', false ).text( '<?php echo esc_js( __( 'Capture Payment', 'chip-for-woocommerce' ) ); ?>' );
						}
					} );
				} );
			} );
		</script>
		<?php
	}

	/**
	 * Add an "Accept received amount" button for an amount-mismatch hold.
	 *
	 * The payment is already captured at the gateway; without this action the
	 * order stayed on hold with no button that could complete it.
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public function add_accept_mismatch_button( $order ) {
		if ( ! $this->is_chip_order( $order ) ) {
			return;
		}

		$mismatch_purchase_id = (string) $order->get_meta( '_chip_amount_mismatch_purchase' );

		if ( '' === $mismatch_purchase_id ) {
			return;
		}

		$order_id = $order->get_id();
		?>
		<button type="button" class="button chip-accept-mismatch-payment" data-order-id="<?php echo esc_attr( $order_id ); ?>">
			<?php esc_html_e( 'Accept Received Amount', 'chip-for-woocommerce' ); ?>
		</button>
		<script type="text/javascript">
			jQuery( function( $ ) {
				$( '.chip-accept-mismatch-payment' ).on( 'click', function( e ) {
					e.preventDefault();
					var orderId = $( this ).data( 'order-id' );
					var confirmMessage = '<?php echo esc_js( __( 'The gateway has already captured this payment. Mark the order as paid with the received amount? If the amount should not be accepted, refund it instead.', 'chip-for-woocommerce' ) ); ?>';

					if ( ! confirm( confirmMessage ) ) {
						return;
					}

					var $button = $( this );
					$button.prop( 'disabled', true ).text( '<?php echo esc_js( __( 'Processing...', 'chip-for-woocommerce' ) ); ?>' );

					$.ajax( {
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'chip_accept_mismatch_payment',
							order_id: orderId,
							security: '<?php echo esc_js( wp_create_nonce( 'chip_accept_mismatch_payment_' . $order_id ) ); ?>'
						},
						success: function( response ) {
							if ( response.success ) {
								alert( response.data.message );
								location.reload();
							} else {
								alert( response.data.message );
								$button.prop( 'disabled', false ).text( '<?php echo esc_js( __( 'Accept Received Amount', 'chip-for-woocommerce' ) ); ?>' );
							}
						},
						error: function() {
							alert( '<?php echo esc_js( __( 'An error occurred. Please try again.', 'chip-for-woocommerce' ) ); ?>' );
							$button.prop( 'disabled', false ).text( '<?php echo esc_js( __( 'Accept Received Amount', 'chip-for-woocommerce' ) ); ?>' );
						}
					} );
				} );
			} );
		</script>
		<?php
	}

	/**
	 * Handle the "Accept received amount" AJAX request.
	 *
	 * @return void
	 */
	public function ajax_accept_mismatch_payment() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified below.
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		if ( ! $order_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order ID.', 'chip-for-woocommerce' ) ) );
		}

		// Verify nonce.
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'chip_accept_mismatch_payment_' . $order_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'chip-for-woocommerce' ) ) );
		}

		// This marks an order paid for an amount the customer was not charged, so it
		// needs the capability that manages the store, not only order editing.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'chip-for-woocommerce' ) ) );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'chip-for-woocommerce' ) ) );
		}

		$payment_method = $order->get_payment_method();

		if ( ! Chip_Woocommerce_Payment_Blocks::is_chip_gateway_id( $payment_method ) ) {
			wp_send_json_error( array( 'message' => __( 'This order does not use CHIP payment gateway.', 'chip-for-woocommerce' ) ) );
		}

		$gateway = Chip_Woocommerce::get_chip_gateway_class( $payment_method );

		if ( ! $gateway ) {
			wp_send_json_error( array( 'message' => __( 'Payment gateway not found.', 'chip-for-woocommerce' ) ) );
		}

		$result = $gateway->accept_amount_mismatch( $order );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'The received amount has been accepted and the order is now paid.', 'chip-for-woocommerce' ) ) );
	}

	/**
	 * Handle Capture payment AJAX request.
	 *
	 * @return void
	 * @throws \Throwable When the gateway call fails; the order lock is released first.
	 */
	public function ajax_capture_payment() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified below.
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		if ( ! $order_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order ID.', 'chip-for-woocommerce' ) ) );
		}

		// Verify nonce.
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'chip_capture_payment_' . $order_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'chip-for-woocommerce' ) ) );
		}

		// Check user capability.
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'chip-for-woocommerce' ) ) );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'chip-for-woocommerce' ) ) );
		}

		// Get the payment method used for this order.
		$payment_method = $order->get_payment_method();

		// Verify this order uses a CHIP gateway (a standard block or one the
		// merchant created — "chip_block_*").
		if ( ! Chip_Woocommerce_Payment_Blocks::is_chip_gateway_id( $payment_method ) ) {
			wp_send_json_error( array( 'message' => __( 'This order does not use CHIP payment gateway.', 'chip-for-woocommerce' ) ) );
		}

		// Verify order can be captured (payment status is 'hold').
		if ( 'yes' !== $order->get_meta( '_chip_can_void' ) ) {
			wp_send_json_error( array( 'message' => __( 'This order cannot be captured.', 'chip-for-woocommerce' ) ) );
		}

		// Check if hold has expired (older than 30 days).
		if ( $this->is_hold_expired( $order ) ) {
			wp_send_json_error( array( 'message' => __( 'Authorization has expired. Payments can only be captured within 30 days of authorization.', 'chip-for-woocommerce' ) ) );
		}

		// Get the correct gateway instance for this order.
		$gateway = Chip_Woocommerce::get_chip_gateway_class( $payment_method );
		if ( ! $gateway ) {
			wp_send_json_error( array( 'message' => __( 'Payment gateway not found.', 'chip-for-woocommerce' ) ) );
		}

		// Serialize capture per order. Without the lock, two concurrent
		// requests both pass the _chip_can_void check before either clears it
		// and the customer's card can be captured twice.
		if ( ! $gateway->get_lock( $order_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Another capture request is already running for this order. Please try again.', 'chip-for-woocommerce' ) ) );
		}

		// The object cache may still hold the status and _chip_can_void from
		// before the lock was acquired.
		clean_post_cache( $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			$gateway->release_lock( $order_id );
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'chip-for-woocommerce' ) ) );
		}

		$payment_method = $order->get_payment_method();

		if ( ! Chip_Woocommerce_Payment_Blocks::is_chip_gateway_id( $payment_method ) ) {
			$gateway->release_lock( $order_id );
			wp_send_json_error( array( 'message' => __( 'This order does not use CHIP payment gateway.', 'chip-for-woocommerce' ) ) );
		}

		// Re-check under the lock: a payment completed while this request
		// waited must not be captured again.
		if ( 'yes' !== $order->get_meta( '_chip_can_void' ) || $order->is_paid() ) {
			$gateway->release_lock( $order_id );
			wp_send_json_error( array( 'message' => __( 'This order cannot be captured.', 'chip-for-woocommerce' ) ) );
		}

		if ( $this->is_hold_expired( $order ) ) {
			$gateway->release_lock( $order_id );
			wp_send_json_error( array( 'message' => __( 'Authorization has expired. Payments can only be captured within 30 days of authorization.', 'chip-for-woocommerce' ) ) );
		}

		// Get the purchase ID from order meta using the order's payment method.
		$purchase    = $order->get_meta( '_' . $payment_method . '_purchase' );
		$purchase_id = isset( $purchase['id'] ) ? $purchase['id'] : $order->get_transaction_id();

		if ( ! $purchase_id ) {
			$gateway->release_lock( $order_id );
			wp_send_json_error( array( 'message' => __( 'Purchase ID not found.', 'chip-for-woocommerce' ) ) );
		}

		// Get the latest order total in cents.
		$amount_in_cents = (int) round( $order->get_total() * 100 );

		// Call CHIP API to capture the payment using the correct gateway's API.
		$chip = $gateway->api();
		try {
			$result = $chip->capture_payment( $purchase_id, array( 'amount' => $amount_in_cents ) );
		} catch ( \Throwable $e ) {
			$gateway->release_lock( $order_id );
			throw $e;
		}

		if ( is_array( $result ) && isset( $result['id'] ) && 'paid' === $result['status'] ) {
			// Mark the order as captured before completing it. The status
			// change below re-enters this hook, so leaving the flag at 'yes'
			// would capture twice. The money has already moved at this point:
			// never restore the flag if completion fails, or a retry would
			// capture again.
			$order->update_meta_data( '_chip_can_void', 'no' );
			$order->save();
			$gateway->release_lock( $order_id );

			$order_marked_paid = true;

			// Use gateway's payment_complete method to ensure all logic is applied (including test mode note).
			try {
				$gateway->payment_complete( $order, $result );
			} catch ( \Throwable $e ) {
				$order_marked_paid = false;
				$gateway->api()->log_error( 'capture completion failed: ' . get_class( $e ) . ': ' . $e->getMessage() . ' Purchase ID: ' . $purchase_id );
				/* translators: 1: error message, 2: Purchase ID */
				$order->add_order_note( sprintf( __( 'Payment captured at the gateway, but the order could not be marked paid: %1$s. Set the order status manually. Purchase ID: %2$s.', 'chip-for-woocommerce' ), $e->getMessage(), $purchase_id ) );
				$order->save();
			}

			if ( $order_marked_paid ) {
				/* translators: %s: Purchase ID */
				$order->add_order_note( sprintf( __( 'Payment captured manually by admin. Purchase ID: %s.', 'chip-for-woocommerce' ), $purchase_id ) );
				$order->save();
			}

			wp_send_json_success(
				array(
					'message' => $order_marked_paid
						? __( 'Payment has been captured successfully.', 'chip-for-woocommerce' )
						: __( 'Payment captured, but the order could not be marked paid. Set the order status manually after checking the payment.', 'chip-for-woocommerce' ),
				)
			);
		} else {
			$error_message = __( 'Failed to capture payment.', 'chip-for-woocommerce' );
			if ( is_array( $result ) && isset( $result['__all__'] ) ) {
				$messages = array();
				foreach ( $result['__all__'] as $error ) {
					if ( isset( $error['message'] ) ) {
						$messages[] = $error['message'];
					}
				}
				if ( ! empty( $messages ) ) {
					$error_message .= ' ' . implode( ' ', $messages );
				}
			}
			$gateway->release_lock( $order_id );
			wp_send_json_error( array( 'message' => $error_message ) );
		}
	}
}

Chip_Woocommerce_Capture_Payment::get_instance();
