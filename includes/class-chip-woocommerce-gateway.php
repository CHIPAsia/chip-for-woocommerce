<?php
/**
 * CHIP for WooCommerce Gateway
 *
 * Main payment gateway class for CHIP.
 *
 * @package CHIP for WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Enums\OrderInternalStatus;

/**
 * WooCommerce Payment Gateway for CHIP.
 */
class Chip_Woocommerce_Gateway extends WC_Payment_Gateway {

	/**
	 * DuitNow QR group: payment-method identifiers that are interchangeable
	 * for the merchant at runtime. dnqr is the modern identifier;
	 * duitnow_qr is the legacy identifier kept for backward compatibility.
	 *
	 * @var array
	 */
	const DUITNOW_GROUP = array( 'duitnow_qr', 'dnqr' );

	/**
	 * Shopee Pay group: payment-method identifiers that are interchangeable
	 * for the merchant at runtime. shopee_pay is the modern identifier;
	 * razer_shopeepay is the legacy Razer identifier kept as the single
	 * multiselect entry and as a fallback when the brand does not expose
	 * shopee_pay. Mirrors WHMCS helpers.php.
	 *
	 * @var array
	 */
	const SHOPEE_GROUP = array( 'razer_shopeepay', 'shopee_pay' );

	/**
	 * Card group: payment-method identifiers that are interchangeable
	 * for the merchant at runtime. Card is the user-selectable multiselect
	 * key; visa/mastercard/maestro are injected at load time by the
	 * constructor's group expansion.
	 *
	 * @var array
	 */
	const CARD_GROUP = array( 'visa', 'mastercard', 'maestro' );

	/**
	 * Gateway ID (wc_gateway_chip).
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Secret key for API authentication.
	 *
	 * @var string
	 */
	protected $secret_key;

	/**
	 * Brand ID for CHIP.
	 *
	 * @var string
	 */
	protected $brand_id;

	/**
	 * Due strict setting.
	 *
	 * @var string
	 */
	protected $due_strict;

	/**
	 * Due strict timing in minutes.
	 *
	 * @var int
	 */
	protected $due_strict_timing;

	/**
	 * Single payment attempt setting ('yes' sends purchase.single_attempt).
	 *
	 * @var string
	 */
	protected $single_attempt;

	/**
	 * Purchase timezone.
	 *
	 * @var string
	 */
	protected $purchase_time_zone;

	/**
	 * System URL scheme.
	 *
	 * @var string
	 */
	protected $system_url_scheme;

	/**
	 * Disable recurring support setting.
	 *
	 * @var string
	 */
	protected $disable_recurring_support;

	/**
	 * Whether the current change payment method request must leave the
	 * subscription on its current payment method because the saved card it
	 * posted was rejected.
	 *
	 * @var bool
	 */
	protected $rejected_payment_method_change = false;

	/**
	 * Payment method whitelist.
	 *
	 * @var array
	 */
	protected $payment_method_whitelist;

	/**
	 * Disable redirect setting.
	 *
	 * @var string
	 */
	protected $disable_redirect;

	/**
	 * Disable callback setting.
	 *
	 * @var string
	 */
	protected $disable_callback;

	/**
	 * Enable auto clear cart setting.
	 *
	 * @var string
	 */
	protected $enable_auto_clear_cart;

	/**
	 * Public key for verification.
	 *
	 * @var string
	 */
	protected $public_key;

	/**
	 * Available recurring payment method.
	 *
	 * @var string
	 */
	protected $available_recurring;

	/**
	 * Available payment methods list.
	 *
	 * @var array
	 */
	protected $available_payment_methods;

	/**
	 * Bypass CHIP payment page setting.
	 *
	 * @var string
	 */
	protected $bypass_chip;

	/**
	 * Debug mode setting.
	 *
	 * @var string
	 */
	protected $debug;

	/**
	 * Direct post URLs for current payments, keyed by gateway ID.
	 *
	 * Static property to persist across different gateway instances.
	 * Used to pass the URL from process_payment to process_payment_with_context
	 * to avoid database timing issues with order meta.
	 *
	 * @var array
	 */
	protected static $direct_post_urls = array();

	/**
	 * Enable additional charges setting.
	 *
	 * @var string
	 */
	protected $enable_additional_charges;

	/**
	 * Fixed charges amount in cents.
	 *
	 * @var int
	 */
	protected $fixed_charges;

	/**
	 * Percent charges amount.
	 *
	 * @var float
	 */
	protected $percent_charges;

	/**
	 * Cancel order flow setting.
	 *
	 * @var string
	 */
	protected $cancel_order_flow;

	/**
	 * Payment action setting (sale or authorize).
	 *
	 * @var string
	 */
	protected $payment_action;

	/**
	 * Email fallback setting.
	 *
	 * @var string
	 */
	protected $email_fallback;

	/**
	 * Cached API instance.
	 *
	 * @var Chip_Woocommerce_API
	 */
	protected $cached_api;

	/**
	 * Cached FPX API instance.
	 *
	 * @var Chip_Woocommerce_API_FPX
	 */
	protected $cached_fpx_api;

	/**
	 * Cached payment method.
	 *
	 * @var array
	 */
	protected $cached_payment_method;

	/**
	 * Unavailable FPX B2C bank codes.
	 *
	 * @var array
	 */
	protected $unavailable_fpx_banks = array();

	/**
	 * Whether the FPX B2C unavailable-bank list has been computed.
	 *
	 * @var bool
	 */
	protected $unavailable_fpx_banks_computed = false;

	/**
	 * Cached result of the dnqr resolver from the most recent resolve_duitnow_methods() call.
	 * Used by bypass_chip() to pick the correct ?preferred=dnqr|duitnow_qr without
	 * a second /payment_methods/ API call.
	 *
	 * @var array
	 */
	protected $resolved_dnqr_group = array();

	/**
	 * Cached result of the shopee resolver from the most recent
	 * resolve_payment_method_groups() call. Used to pick the correct
	 * ?preferred=shopee_pay|razer_shopeepay without a second
	 * /payment_methods/ API call.
	 *
	 * @var array
	 */
	protected $resolved_shopee_group = array();

	/**
	 * Unavailable FPX B2B1 bank codes.
	 *
	 * @var array
	 */
	protected $unavailable_fpx_b2b1_banks = array();

	/**
	 * Whether the FPX B2B1 unavailable-bank list has been computed.
	 *
	 * @var bool
	 */
	protected $unavailable_fpx_b2b1_banks_computed = false;

	/**
	 * Preferred payment type.
	 */
	const PREFERRED_TYPE = 'Online Banking';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_id();
		$this->init_icon();
		$this->init_title();
		$this->init_method_title();
		$this->init_method_description();
		$this->init_currency_check();
		$this->init_supports();
		$this->init_has_fields();

		// API credentials.
		$this->secret_key = $this->get_option( 'secret_key' );
		$this->brand_id   = $this->get_option( 'brand_id' );
		$this->public_key = $this->get_option( 'public_key' );

		// Payment behavior settings.
		$this->due_strict                = $this->get_option( 'due_strict', 'yes' );
		$this->due_strict_timing         = $this->get_option( 'due_strict_timing', 60 );
		$this->single_attempt            = $this->get_option( 'single_attempt', 'no' );
		$this->purchase_time_zone        = $this->get_option( 'purchase_time_zone', 'Asia/Kuala_Lumpur' );
		$this->system_url_scheme         = $this->get_option( 'system_url_scheme', 'https' );
		$this->disable_recurring_support = $this->get_option( 'disable_recurring_support' );
		$this->cancel_order_flow         = $this->get_option( 'cancel_order_flow' );
		$this->payment_action            = $this->get_option( 'payment_action', 'sale' );
		$this->enable_auto_clear_cart    = $this->get_option( 'enable_auto_clear_cart' );

		// Checkout experience settings.
		$this->description = $this->get_option( 'description' );
		$this->bypass_chip = $this->get_option( 'bypass_chip' );

		$whitelist = $this->get_option( 'payment_method_whitelist', array() );
		if ( ! is_array( $whitelist ) ) {
			$whitelist = array();
		}

		// Backward-compat migration: legacy saved values contained
		// 'visa', 'mastercard', 'maestro' (and 'razer_shopeepay') as
		// separate multiselect keys. Those keys no longer exist in the
		// admin options list (replaced by 'card' and 'shopee_pay'), so a
		// merchant with a legacy saved value would see nothing selected
		// in the admin multiselect. Collapse them to the modern keys
		// in-memory AND persist the migrated shape, so the admin renders
		// the correct selection immediately. The write only happens when
		// a legacy key is present, so it is a one-time migration
		// (idempotent). Runs before the group expansions below so the
		// single modern keys are then widened to their full groups.
		$migrated_whitelist = $this->migrate_legacy_payment_method_whitelist( $whitelist );
		if ( $migrated_whitelist !== $whitelist ) {
			$this->update_option( 'payment_method_whitelist', $migrated_whitelist );
			$whitelist = $migrated_whitelist;
		}

		// DuitNow QR group expansion: when the merchant selects 'duitnow_qr'
		// in the multiselect, that selection means "the DuitNow QR group" --
		// i.e. the plugin should pick whichever of {duitnow_qr, dnqr} the
		// merchant actually has at runtime, prioritizing dnqr. Expand the
		// single multiselect key into the full group at load time so the
		// resolver and bypass_chip see the group semantics. The expansion
		// is in-memory only and does not mutate the saved option.
		if ( in_array( 'duitnow_qr', $whitelist, true ) ) {
			$whitelist = array_values(
				array_unique( array_merge( $whitelist, self::DUITNOW_GROUP ) )
			);
		}

		// Shopee Pay group expansion: when the merchant selects
		// 'shopee_pay' in the multiselect, that selection means
		// "the Shopee Pay group" -- i.e. the plugin should pick whichever
		// of {razer_shopeepay, shopee_pay} the merchant actually has at
		// runtime, prioritizing shopee_pay. Expand the single multiselect
		// key into the full group at load time so the resolver, dropdown,
		// e-wallet list, and bypass_chip see the group semantics. The
		// expansion is in-memory only and does not mutate the saved option.
		if ( count( array_intersect( $whitelist, self::SHOPEE_GROUP ) ) > 0 ) {
			$whitelist = array_values(
				array_unique( array_merge( $whitelist, self::SHOPEE_GROUP ) )
			);
		}

		// Card group expansion: when the merchant selects 'card' in the
		// multiselect, that selection means "the Card group" -- i.e. the
		// plugin should accept visa, mastercard, and maestro. Expand the
		// single multiselect key into the full group at load time.
		if ( in_array( 'card', $whitelist, true ) ) {
			$whitelist = array_values(
				array_unique( array_merge( $whitelist, self::CARD_GROUP ) )
			);
		}

		$this->payment_method_whitelist = $whitelist;

		$this->email_fallback = $this->get_option( 'email_fallback' );

		// Payment method availability.
		$this->available_recurring       = $this->get_option( 'available_recurring_payment_method' );
		$this->available_payment_methods = $this->get_payment_method_list();

		// Additional charges settings.
		$this->enable_additional_charges = $this->get_option( 'enable_additional_charges' );
		$this->fixed_charges             = $this->get_option( 'fixed_charges', 100 );
		$this->percent_charges           = $this->get_option( 'percent_charges', 0 );

		// Troubleshooting settings.
		$this->disable_redirect = $this->get_option( 'disable_redirect' );
		$this->disable_callback = $this->get_option( 'disable_callback' );
		$this->debug            = $this->get_option( 'debug' );

		$this->init_form_fields();
		$this->init_settings();
		$this->init_one_time_gateway();

		if ( $this->get_option( 'title' ) ) {
			$this->title = $this->get_option( 'title' );
		}

		if ( $this->get_option( 'method_title' ) ) {
			$this->method_title = $this->get_option( 'method_title' );
		}

		$this->add_actions();
		$this->add_filters();
	}

	/**
	 * Initialize gateway ID.
	 *
	 * @return void
	 */
	protected function init_id() {
		$this->id = 'wc_gateway_chip';
	}

	/**
	 * Initialize gateway icon.
	 *
	 * @return void
	 */
	protected function init_icon() {
		$this->icon = $this->resolve_display_logo_url( $this->get_option( 'display_logo', 'logo' ) );
		if ( has_filter( 'wc_' . $this->id . '_load_icon' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_load_icon', '2.0.0', 'chip_' . $this->id . '_load_icon' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$this->icon = apply_filters( 'wc_' . $this->id . '_load_icon', $this->icon );
		}
		$this->icon = apply_filters( 'chip_' . $this->id . '_load_icon', $this->icon );
	}

	/**
	 * Resolve the checkout icon URL for a Display Logo selection.
	 *
	 * Bundled logos resolve to assets/<key>.png (or .svg). The 'custom'
	 * selection resolves to the image the merchant uploaded, and falls back to
	 * the CHIP logo when nothing has been uploaded yet — an unresolved custom
	 * key would otherwise point at a file that does not exist and render as a
	 * broken image on checkout.
	 *
	 * @param string $logo Display Logo key.
	 * @return string Icon URL.
	 */
	protected function resolve_display_logo_url( $logo ) {
		$logo = sanitize_key( (string) $logo );

		if ( 'custom' === $logo ) {
			$custom = $this->custom_logo_url();
			if ( '' !== $custom ) {
				return $custom;
			}
			$logo = 'logo';
		}

		$file_extension = 'png';
		$file_path      = plugin_dir_path( CHIP_WOOCOMMERCE_FILE ) . 'assets/' . $logo . '.png';
		if ( ! file_exists( $file_path ) ) {
			$file_extension = 'svg';
		}

		return plugins_url( "assets/{$logo}.{$file_extension}", CHIP_WOOCOMMERCE_FILE );
	}

	/**
	 * Initialize gateway title.
	 *
	 * @return void
	 */
	protected function init_title() {
		$this->title = __( 'Online Banking (FPX)', 'chip-for-woocommerce' );
	}

	/**
	 * Initialize method title.
	 *
	 * @return void
	 */
	protected function init_method_title() {
		/* translators: %1$s: Payment type name */
		$this->method_title = sprintf( __( 'CHIP %1$s', 'chip-for-woocommerce' ), static::PREFERRED_TYPE );
	}

	/**
	 * Initialize method description.
	 *
	 * @return void
	 */
	protected function init_method_description() {
		/* translators: %1$s: Gateway title */
		$this->method_description = sprintf( __( 'CHIP %1$s', 'chip-for-woocommerce' ), $this->title );
	}

	/**
	 * Initialize currency check.
	 *
	 * @return void
	 */
	protected function init_currency_check() {
		$woocommerce_currency = get_woocommerce_currency();
		$supported_currencies = array( 'MYR' );
		if ( has_filter( 'wc_' . $this->id . '_supported_currencies' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_supported_currencies', '2.0.0', 'chip_' . $this->id . '_supported_currencies' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$supported_currencies = apply_filters( 'wc_' . $this->id . '_supported_currencies', $supported_currencies, $this );
		}
		$supported_currencies = apply_filters( 'chip_' . $this->id . '_supported_currencies', $supported_currencies, $this );

		if ( ! in_array( $woocommerce_currency, $supported_currencies, true ) ) {
			$this->enabled = 'no';
		}
	}

	/**
	 * Initialize gateway supports.
	 *
	 * @return void
	 */
	protected function init_supports() {
		$supports       = array( 'refunds', 'tokenization', 'subscriptions', 'subscription_cancellation', 'subscription_suspension', 'subscription_reactivation', 'subscription_amount_changes', 'subscription_date_changes', 'subscription_payment_method_change', 'subscription_payment_method_delayed_change', 'subscription_payment_method_change_customer', 'subscription_payment_method_change_admin', 'multiple_subscriptions', 'pre-orders' );
		$this->supports = array_merge( $this->supports, $supports );
	}

	/**
	 * Initialize has fields.
	 *
	 * @return void
	 */
	protected function init_has_fields() {
		$this->has_fields = true;
	}

	/**
	 * Initialize one-time gateway settings.
	 *
	 * @return void
	 */
	protected function init_one_time_gateway() {
		$one_time_gateway = false;

		if ( is_array( $this->payment_method_whitelist ) && ! empty( $this->payment_method_whitelist ) ) {
			foreach ( array( 'visa', 'mastercard', 'maestro' ) as $card_network ) {
				if ( in_array( $card_network, $this->payment_method_whitelist, true ) ) {
					$one_time_gateway = false;
					break;
				}
				$one_time_gateway = true;
			}
		}

		if ( $one_time_gateway || 'yes' === $this->disable_recurring_support ) {
			$this->supports = array( 'products', 'refunds' );
		}
	}

	/**
	 * Add action hooks.
	 *
	 * @return void
	 */
	public function add_actions() {
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_scheduled_subscription_payment_' . $this->id, array( $this, 'auto_charge' ), 10, 2 );
		add_action( 'woocommerce_api_' . $this->id, array( $this, 'handle_callback' ) );
		add_action( 'woocommerce_subscription_failing_payment_method_updated_' . $this->id, array( $this, 'change_failing_payment_method' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'wc_pre_orders_process_pre_order_completion_payment_' . $this->id, array( $this, 'process_pre_order_payments' ) );

		add_action( 'woocommerce_subscription_change_payment_method_via_pay_shortcode', array( $this, 'handle_change_payment_method_shortcode' ), 10, 1 );

		add_action( 'init', array( $this, 'register_script' ) );

		// Admin scripts for logo preview.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// WooCommerce Blocks payment processing.
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( $this, 'process_payment_with_context' ), 10, 2 );
	}

	/**
	 * Process payment with context for WooCommerce Blocks.
	 *
	 * This hook allows us to modify the payment result for blocks checkout,
	 * specifically to add direct_post_url for card payments.
	 *
	 * Setting a status on PaymentResult will skip legacy payment processing,
	 * preventing the default GET redirect behavior.
	 *
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentContext $context Payment context.
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentResult  $result  Payment result.
	 * @return void
	 */
	public function process_payment_with_context( $context, &$result ) {
		// Only process for this gateway.
		if ( $context->payment_method !== $this->id ) {
			return;
		}

		// Check if bypass_chip is enabled and payment methods are card-only.
		if ( 'yes' !== $this->bypass_chip ) {
			return;
		}

		// Capture the Blocks dropdown selection while $context->payment_data is
		// still populated. Blocks can swap payment_data into $_POST and empty the
		// context object by the time later checks read it, so snap the card
		// selection here (and from $_POST as a fallback) to decide the direct-post
		// path consistently.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce checkout.
		$context_payment_data = is_array( $context->payment_data ) ? $context->payment_data : array();
		$card_selected        = isset( $context_payment_data['chip_payment_method'] ) && 'card' === $context_payment_data['chip_payment_method'];
		if ( ! $card_selected ) {
			$card_selected = isset( $_POST['chip_payment_method'] ) && 'card' === sanitize_text_field( wp_unslash( $_POST['chip_payment_method'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Check if payment methods include card methods that support direct post.
		// The constructor expands a saved ['card'] to ['card', 'visa', 'mastercard',
		// 'maestro'] in memory, so the whitelist can contain the 'card' aggregator
		// as well as the legacy card-network keys and the MPGS keys.
		$pm_whitelist = $this->get_payment_method_whitelist();

		if ( ! is_array( $pm_whitelist ) || empty( $pm_whitelist ) ) {
			return;
		}

		// Whitelist is card-only iff it contains no methods outside the union of
		// the legacy CARD_GROUP, the MPGS keys, and the 'card' aggregator.
		$allowed_for_card_only = array_merge( self::CARD_GROUP, array( 'mpgs_google_pay', 'mpgs_apple_pay', 'card' ) );
		$is_card_only          = empty( array_diff( $pm_whitelist, $allowed_for_card_only ) );

		if ( ! $is_card_only ) {
			// Mixed whitelists (e.g. card + FPX) render the unified dropdown.
			// When the customer selects Card there, process_payment() narrows
			// the whitelist to card-only and CHIP returns direct_post_url.
			// Let this handler run so the Blocks JS can POST the card data
			// directly to CHIP instead of discarding it and redirecting.
			if ( ! $card_selected ) {
				return;
			}
		}

		// Check if a saved token is being used.
		// In Blocks checkout, payment_data contains the token selection.
		$payment_data   = $context->payment_data;
		$token_key      = 'wc-' . $this->id . '-payment-token';
		$using_new_card = true;

		if ( isset( $payment_data[ $token_key ] ) && ! empty( $payment_data[ $token_key ] ) && 'new' !== $payment_data[ $token_key ] ) {
			$using_new_card = false;
		}

		// Also check the 'token' key used by some WooCommerce versions.
		if ( isset( $payment_data['token'] ) && ! empty( $payment_data['token'] ) && 'new' !== $payment_data['token'] ) {
			$using_new_card = false;
		}

		// If using saved token, let legacy process_payment handle everything.
		// WooCommerce Blocks will redirect to the checkout_url returned.
		if ( ! $using_new_card ) {
			return;
		}

		// Blocks submits the dropdown selection via payment_data, not $_POST.
		// process_payment() consults $_POST['chip_payment_method'] to decide
		// whether to narrow the whitelist to card-only; inject the selection
		// for the duration of the call so the direct-post path is taken.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by WooCommerce checkout.
		$posted_method = null;
		if ( isset( $_POST['chip_payment_method'] ) ) {
			$posted_method = sanitize_text_field( wp_unslash( $_POST['chip_payment_method'] ) );
		}
		if ( isset( $payment_data['chip_payment_method'] ) && 'card' === $payment_data['chip_payment_method'] ) {
			$_POST['chip_payment_method'] = 'card';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Call process_payment to create the CHIP payment.
		// This hook fires BEFORE legacy process_payment, so we need to call it ourselves.
		$order_id       = $context->order->get_id();
		$payment_result = $this->process_payment( $order_id );

		// Restore the original $_POST value (Legacy::process_legacy_payment
		// swaps $_POST with payment_data on its own).
		if ( null === $posted_method ) {
			unset( $_POST['chip_payment_method'] );
		} else {
			$_POST['chip_payment_method'] = $posted_method;
		}

		if ( 'success' !== $payment_result['result'] ) {
			return;
		}

		// Get the direct_post_url from the static property (set during process_payment).
		$direct_post_url = isset( self::$direct_post_urls[ $this->id ] ) ? self::$direct_post_urls[ $this->id ] : '';

		if ( ! empty( $direct_post_url ) ) {
			// IMPORTANT: Setting status will skip legacy payment processing.
			$result->set_status( 'success' );

			// New card entry - redirect to CHIP direct post URL via JS.
			$result->set_payment_details(
				array( 'chip_direct_post_url' => esc_url_raw( $direct_post_url ) )
			);

			// Clear redirect URL so WooCommerce Blocks doesn't redirect.
			// JS will handle the POST to direct_post_url.
			$result->set_redirect_url( '' );

			// Clear the property after use.
			unset( self::$direct_post_urls[ $this->id ] );
		}
		// If no direct_post_url (shouldn't happen for new card), let legacy processing handle it.
	}

	/**
	 * Add filter hooks.
	 *
	 * @return void
	 */
	public function add_filters() {
		add_filter( 'woocommerce_subscriptions_update_payment_via_pay_shortcode', array( $this, 'maybe_dont_update_payment_method' ), 10, 3 );
		add_filter( 'woocommerce_payment_gateway_get_new_payment_method_option_html', array( $this, 'maybe_hide_add_new_payment_method' ), 10, 2 );
	}

	/**
	 * Get gateway icon HTML.
	 *
	 * @return string
	 */
	public function get_icon() {
		$style = 'max-height: 25px; width: auto';

		if ( in_array( $this->get_option( 'display_logo', 'logo' ), array( 'paywithchip_all', 'paywithchip_fpx' ), true ) ) {
			$style = '';
		}

		if ( has_filter( 'wc_' . $this->id . '_get_icon_style' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_get_icon_style', '2.0.0', 'chip_' . $this->id . '_get_icon_style' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$style = apply_filters( 'wc_' . $this->id . '_get_icon_style', $style, $this );
		}
		$style = apply_filters( 'chip_' . $this->id . '_get_icon_style', $style, $this );

		$icon = '<img class="chip-for-woocommerce-' . esc_attr( $this->id ) . '" src="' . esc_url( WC_HTTPS::force_https_url( $this->icon ) ) . '" alt="' . esc_attr( $this->get_title() ) . '" style="' . esc_attr( $style ) . '" />';

		if ( has_filter( 'woocommerce_gateway_icon' ) ) {
			_deprecated_hook( 'woocommerce_gateway_icon', '2.0.0', 'chip_gateway_icon' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$icon = apply_filters( 'woocommerce_gateway_icon', $icon, $this->id );
		}
		return apply_filters( 'chip_gateway_icon', $icon, $this->id );
	}

	/**
	 * Get CHIP API instance.
	 *
	 * @return Chip_Woocommerce_API
	 */
	public function api() {
		if ( ! $this->cached_api ) {
			$this->cached_api = new Chip_Woocommerce_API(
				$this->secret_key,
				$this->brand_id,
				new Chip_Woocommerce_Logger(),
				$this->debug
			);
		}

		return $this->cached_api;
	}

	/**
	 * Get FPX API instance.
	 *
	 * @return Chip_Woocommerce_API_FPX
	 */
	public function fpx_api() {
		if ( ! $this->cached_fpx_api ) {
			$this->cached_fpx_api = new Chip_Woocommerce_API_FPX(
				new Chip_Woocommerce_Logger(),
				$this->debug
			);
		}

		return $this->cached_fpx_api;
	}

	/**
	 * Log order info message.
	 *
	 * @param string   $msg   Message to log.
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	private function log_order_info( $msg, $order ) {
		$this->api()->log_info( $msg . ': ' . $order->get_order_number() );
	}

	/**
	 * Turn a CHIP validation payload into a message a shopper can actually read.
	 *
	 * The API answers validation problems with a field => list of
	 * `array( 'message' => '...' )` entries. Printing that array straight into a
	 * checkout notice shows the shopper a raw `Array ( ... )` dump, so flatten it
	 * to plain sentences instead. The untouched payload stays in the order log.
	 *
	 * @param mixed $payload Error payload returned by the API.
	 * @return string
	 */
	private function describe_payment_error( $payload ) {
		$messages = array();

		if ( is_array( $payload ) ) {
			foreach ( $payload as $field => $entries ) {
				if ( ! is_array( $entries ) ) {
					if ( is_string( $entries ) && '' !== trim( $entries ) ) {
						$messages[] = trim( $entries );
					}
					continue;
				}

				foreach ( $entries as $entry ) {
					$message = '';
					if ( is_array( $entry ) && isset( $entry['message'] ) ) {
						$message = (string) $entry['message'];
					} elseif ( is_string( $entry ) ) {
						$message = $entry;
					}

					$message = trim( $message );
					if ( '' === $message ) {
						continue;
					}

					// '__all__' is not a real field: show the sentence alone.
					$messages[] = '__all__' === $field ? $message : sprintf( '%s: %s', $field, $message );
				}
			}
		}

		if ( empty( $messages ) ) {
			return __( 'Your payment could not be created. Please try again or contact the store owner.', 'chip-for-woocommerce' );
		}

		return sprintf(
			/* translators: %s: one or more messages from the payment gateway. */
			__( 'Your payment could not be created. %s', 'chip-for-woocommerce' ),
			implode( ' ', array_unique( $messages ) )
		);
	}

	/**
	 * Handle callback from CHIP.
	 *
	 * @return void
	 */
	public function handle_callback() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tokenization'] ) && 'yes' === sanitize_text_field( wp_unslash( $_GET['tokenization'] ) ) ) {
			$this->handle_callback_token();
		} elseif ( isset( $_GET['process_payment_method_change'] ) && 'yes' === sanitize_text_field( wp_unslash( $_GET['process_payment_method_change'] ) ) ) {
			$this->handle_payment_method_change();
		} else {
			$this->handle_callback_order();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Handle tokenization callback.
	 *
	 * @return void
	 */
	public function handle_callback_token() {
		$payment_id = WC()->session->get( 'chip_preauthorize' );

		if ( ! $payment_id && isset( $_SERVER['HTTP_X_SIGNATURE'] ) ) {
			$content   = $this->read_callback_body();
			$signature = isset( $_SERVER['HTTP_X_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ) ) : '';

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( 1 !== openssl_verify( $content, base64_decode( $signature ), $this->get_public_key(), 'sha256WithRSAEncryption' ) ) {
				$message = __( 'Success callback failed to be processed due to failure in verification.', 'chip-for-woocommerce' );
				wp_die( esc_html( $message ) );
			}

			$payment    = json_decode( $content, true );
			$payment_id = array_key_exists( 'id', $payment ) ? sanitize_key( $payment['id'] ) : '';
		} elseif ( $payment_id ) {
			$payment = $this->api()->get_payment( $payment_id );
		} else {
			// The customer came back without a payment to finish: send them to
			// the saved-cards screen with a notice instead of an error page.
			wc_add_notice( __( 'We could not find the payment for this request. Please try again.', 'chip-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_account_endpoint_url( 'payment-methods' ) );
			exit;
		}

		$owner_check = $this->validate_token_purchase_owner( $payment );

		if ( is_wp_error( $owner_check ) ) {
			wp_die( esc_html( $owner_check->get_error_message() ), '', array( 'response' => 400 ) );
		}

		if ( 'preauthorized' !== $payment['status'] ) {
			wc_add_notice( sprintf( '%1$s %2$s', __( 'Unable to add payment method to your account.', 'chip-for-woocommerce' ), wc_print_r( $payment['transaction_data']['attempts'][0]['error'], true ) ), 'error' );
			wp_safe_redirect( wc_get_account_endpoint_url( 'payment-methods' ) );
			exit;
		}

		$lock_id = absint( isset( $payment['reference'] ) ? $payment['reference'] : 0 );

		if ( 0 === $lock_id ) {
			$lock_id = absint( crc32( (string) $payment_id ) );
		}

		if ( ! $this->get_lock( $lock_id ) ) {
			wp_die(
				esc_html__( 'Another request is processing this payment method. Please try again.', 'chip-for-woocommerce' ),
				'',
				array( 'response' => 503 )
			);
		}

		if ( $this->store_recurring_token( $payment, $payment['reference'] ) ) {
			wc_add_notice( __( 'Payment method successfully added.', 'chip-for-woocommerce' ) );
			delete_transient( 'chip_token_purchase_' . $payment_id );
		} else {
			wc_add_notice( __( 'Unable to add payment method to your account.', 'chip-for-woocommerce' ), 'error' );
		}

		$this->release_lock( $lock_id );

		wp_safe_redirect( wc_get_account_endpoint_url( 'payment-methods' ) );
		exit;
	}

	/**
	 * Handle order callback from CHIP payment gateway.
	 *
	 * This is an external callback endpoint called by CHIP servers after payment.
	 * Nonce verification is not possible as requests originate from external service.
	 * Security is handled via X-Signature header verification using RSA public key.
	 *
	 * @return void
	 */
	public function handle_callback_order() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback from external payment gateway, verified via X-Signature.
		if ( ! isset( $_GET['id'] ) ) {
			wp_die( esc_html__( 'Missing order ID', 'chip-for-woocommerce' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback from external payment gateway, verified via X-Signature.
		$order_id = intval( $_GET['id'] );

		$this->api()->log_info( 'received callback for Order ID: ' . $order_id );

		if ( ! $this->get_lock( $order_id ) ) {
			wp_die(
				esc_html__( 'Another request is processing this order. Please retry.', 'chip-for-woocommerce' ),
				'',
				array( 'response' => 503 )
			);
		}

		// Clear post cache to ensure fresh data is retrieved when object cache is configured.
		// Note: This covers legacy order storage (posts table). For HPOS (High-Performance Order
		// Storage), there is no equivalent cache clearing function available at this moment.
		// HPOS may use its own caching mechanism that is not publicly accessible for clearing.
		clean_post_cache( $order_id );

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			$this->release_lock( $order_id );

			// An unsigned request is a browser, not the gateway. Answer it
			// exactly like the failed ownership check below: a different body
			// or status here would let an outsider tell which order ids exist.
			if ( ! isset( $_SERVER['HTTP_X_SIGNATURE'] ) ) {
				$this->refuse_callback_visitor();
			}

			// A signature that does not verify is a probe wearing the
			// gateway's header. Answer it the way the real signature check
			// answers the same header on an existing order.
			$content   = $this->read_callback_body( $order_id );
			$signature = isset( $_SERVER['HTTP_X_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ) ) : '';

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required to decode RSA signature from payment gateway for verification.
			if ( openssl_verify( $content, base64_decode( $signature ), $this->get_public_key(), 'sha256WithRSAEncryption' ) !== 1 ) {
				wp_die( esc_html__( 'Success callback failed to be processed due to failure in verification.', 'chip-for-woocommerce' ) );
			}

			// Signed by the gateway for an order this site does not have.
			wp_die( esc_html__( 'Order not found', 'chip-for-woocommerce' ) );
		}

		// An unsigned callback is the customer's browser returning from the
		// payment page. It changes order state and redirects to the keyed
		// order-received URL, so the caller must prove it owns the order.
		// Signed callbacks come from the gateway and are exempt.
		if ( ! $this->callback_request_owns_order( $order ) ) {
			$this->release_lock( $order_id );
			$this->refuse_callback_visitor();
		}

		$this->log_order_info( 'received success callback', $order );

		// Use the order's payment method to get the correct meta key (handles legacy callbacks).
		$order_payment_method = $order->get_payment_method();
		$payment              = $order->get_meta( '_' . $order_payment_method . '_purchase', true );
		$stored_payment_id    = isset( $payment['id'] ) ? (string) $payment['id'] : '';
		$payment_id           = $stored_payment_id;

		if ( isset( $_SERVER['HTTP_X_SIGNATURE'] ) ) {
			$content = $this->read_callback_body( $order_id );

			$signature = isset( $_SERVER['HTTP_X_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ) ) : '';
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required to decode RSA signature from payment gateway for verification.
			if ( openssl_verify( $content, base64_decode( $signature ), $this->get_public_key(), 'sha256WithRSAEncryption' ) !== 1 ) {
				$message = __( 'Success callback failed to be processed due to failure in verification.', 'chip-for-woocommerce' );
				$this->log_order_info( $message, $order );
				$this->release_lock( $order_id );
				wp_die( esc_html( $message ) );
			}

			$payment    = json_decode( $content, true );
			$payment_id = array_key_exists( 'id', $payment ) ? sanitize_key( $payment['id'] ) : '';
		} elseif ( $payment_id ) {
			$payment = $this->api()->get_payment( $payment_id );
		} else {
			// Unsigned return for an order that never recorded a payment: the
			// browser came back (or was reloaded) after the purchase call failed,
			// so there is nothing to complete. Answer like a shop, not with a
			// WordPress error page.
			$this->release_lock( $order_id );

			if ( $order->is_paid() ) {
				wp_safe_redirect( $this->get_return_url( $order ) );
				exit;
			}

			$this->log_order_info( 'callback without a payment to process', $order );
			wc_add_notice( __( 'We could not find a payment for this order. Please try again.', 'chip-for-woocommerce' ), 'error' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		if ( has_action( 'wc_' . $this->id . '_before_handle_callback_order' ) || has_action( 'chip_' . $this->id . '_before_handle_callback_order' ) ) {
			if ( has_action( 'wc_' . $this->id . '_before_handle_callback_order' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
				_deprecated_hook( 'wc_' . $this->id . '_before_handle_callback_order', '2.0.0', 'chip_' . $this->id . '_before_handle_callback_order' );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
				do_action( 'wc_' . $this->id . '_before_handle_callback_order', $order, $payment, $this );
			}
			do_action( 'chip_' . $this->id . '_before_handle_callback_order', $order, $payment, $this );

			$payment = $this->api()->get_payment( $payment_id );
		}

		// Validate payment data structure.
		if ( ! is_array( $payment ) || ! isset( $payment['status'] ) || ! isset( $payment['id'] ) ) {
			$message = __( 'Invalid payment data received from callback.', 'chip-for-woocommerce' );
			$this->log_order_info( $message . ' Purchase ID: ' . $payment_id, $order );
			$this->release_lock( $order_id );
			wp_die( esc_html( $message ) );
		}

		// Bind the purchase in the callback body to the order that received it.
		// A saved-card checkout charges before the purchase meta is saved, so a very
		// fast callback for a new attempt can arrive while the order still records the
		// previous one. It is refused here and accepted on the gateway's retry.
		$purchase_id_history = $order->get_meta( '_' . $order_payment_method . '_purchase_ids', true );
		$binding             = $this->validate_callback_payment( $payment, $order_id, $stored_payment_id, $purchase_id_history, $order_payment_method );

		if ( is_wp_error( $binding ) ) {
			$this->log_order_info( 'callback rejected: ' . $binding->get_error_message() . ' Purchase ID: ' . $payment_id, $order );
			$this->release_lock( $order_id );
			// 4xx: the request is wrong for this order, not a transient error. The
			// gateway retries every non-2xx response; this only keeps the answer honest.
			wp_die( esc_html( $binding->get_error_message() ), '', array( 'response' => 400 ) );
		}

		if ( 'paid' === $payment['status'] ) {
			if ( $this->order_contains_pre_order( $order ) && $this->order_requires_payment_tokenization( $order ) ) {
				if ( $payment['is_recurring_token'] || ! empty( $payment['recurring_token'] ) ) {
					$token = $this->store_recurring_token( $payment, $order->get_user_id() );
					if ( $token ) {
						$this->add_payment_token( $order->get_id(), $token );
					}
				}

				WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );
			} elseif ( ! $order->is_paid() ) {
				$this->complete_payment_if_amount_matches( $order, $payment );
			}

			WC()->cart->empty_cart();

			$this->log_order_info( 'payment processed. Purchase ID: ' . $payment['id'], $order );
		} elseif ( 'preauthorized' === $payment['status'] ) {
			// Handle preauthorized payments (RM0 authorization for pre-orders or card verification).
			if ( $payment['is_recurring_token'] || ! empty( $payment['recurring_token'] ) ) {
				$token = $this->store_recurring_token( $payment, $order->get_user_id() );
				if ( $token ) {
					$this->add_payment_token( $order->get_id(), $token );
				}
			}

			// This is a pre-order with RM0 authorization.
			if ( $this->order_contains_pre_order( $order ) && $this->order_requires_payment_tokenization( $order ) ) {
				WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );
			}

			WC()->cart->empty_cart();

			$this->log_order_info( 'payment preauthorized (RM0 authorization). Purchase ID: ' . $payment['id'], $order );
		} elseif ( 'hold' === $payment['status'] ) {
			// Handle hold payments (delayed capture with actual payment amount).

			// A fresh authorization means the hold is valid again, even when the order
			// is already on-hold, so the expired marker must not survive it.
			$order->delete_meta_data( '_chip_hold_expired' );

			if ( $payment['is_recurring_token'] || ! empty( $payment['recurring_token'] ) ) {
				$token = $this->store_recurring_token( $payment, $order->get_user_id() );
				if ( $token ) {
					$this->add_payment_token( $order->get_id(), $token );
				}
			}

			// Check if this is a pre-order with delayed capture.
			if ( $this->order_contains_pre_order( $order ) ) {
				$this->store_purchase_meta( $order, $payment, $order_payment_method );
				$order->update_meta_data( '_chip_can_void', 'yes' );
				$order->delete_meta_data( '_chip_hold_expired' );
				$order->update_meta_data( '_chip_hold_timestamp', time() );
				$order->set_transaction_id( $payment['id'] );
				$order->save();
				WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );
			} elseif ( ! $order->has_status( 'on-hold' ) && ! $order->is_paid() ) {
				// Set order to On Hold for hold payments awaiting capture.
				$this->store_purchase_meta( $order, $payment, $order_payment_method );
				$order->update_meta_data( '_chip_can_void', 'yes' );
				$order->delete_meta_data( '_chip_hold_expired' );
				$order->update_meta_data( '_chip_hold_timestamp', time() );
				$order->set_transaction_id( $payment['id'] );
				/* translators: %s: Transaction ID */
				$order->add_order_note( sprintf( __( 'Payment authorized. Transaction ID: %s. Awaiting capture.', 'chip-for-woocommerce' ), $payment['id'] ) );
				$order->update_status( OrderInternalStatus::ON_HOLD, __( 'Payment authorized, awaiting capture.', 'chip-for-woocommerce' ) );
				$order->save();
			}

			WC()->cart->empty_cart();

			$this->log_order_info( 'payment on hold, awaiting capture. Purchase ID: ' . $payment['id'], $order );
		} elseif ( ! $order->is_paid() ) {
			// Only a final gateway status fails a pending order, so a status
			// that can still be paid leaves the order open.
			if ( $order->has_status( 'pending' ) && $this->callback_status_fails_order( $payment['status'] ) ) {
				$order->update_status( 'failed' );
			}
			$this->log_order_info( 'payment not successful. Purchase ID: ' . $payment['id'], $order );
		}

		$this->release_lock( $order_id );

		if ( has_action( 'wc_' . $this->id . '_after_handle_callback_order' ) || has_action( 'chip_' . $this->id . '_after_handle_callback_order' ) ) {
			if ( has_action( 'wc_' . $this->id . '_after_handle_callback_order' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
				_deprecated_hook( 'wc_' . $this->id . '_after_handle_callback_order', '2.0.0', 'chip_' . $this->id . '_after_handle_callback_order' );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
				do_action( 'wc_' . $this->id . '_after_handle_callback_order', $order, $payment, $this );
			}
			do_action( 'chip_' . $this->id . '_after_handle_callback_order', $order, $payment, $this );
		}

		$redirect_url = $this->get_return_url( $order );

		// A return with an unpaid order must not show the "thank you" page.
		// Send the customer back to the order-pay page to retry.
		if ( ! $order->is_paid() && ! $order->has_status( array( 'pre-ordered', 'on-hold' ) ) ) {
			wc_add_notice( __( 'Your payment was not completed. Please try again.', 'chip-for-woocommerce' ), 'error' );
			$redirect_url = $order->get_checkout_payment_url();
		}

		if ( 'yes' === $this->cancel_order_flow && ! $order->is_paid() && ! $order->has_status( array( 'pre-ordered', 'on-hold' ) ) ) {
			$redirect_url = esc_url_raw( $order->get_cancel_order_url_raw() );
		}

		if ( has_filter( 'wc_' . $this->id . '_order_redirect_url' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_order_redirect_url', '2.0.0', 'chip_' . $this->id . '_order_redirect_url' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$redirect_url = apply_filters( 'wc_' . $this->id . '_order_redirect_url', $redirect_url, $this );
		}
		$redirect_url = apply_filters( 'chip_' . $this->id . '_order_redirect_url', $redirect_url, $this );

		wp_safe_redirect( $redirect_url );

		exit;
	}

	/**
	 * Whether the current request is allowed to act on this order's callback.
	 *
	 * Signed callbacks come from the gateway. An unsigned request is the
	 * customer's browser returning from the payment page; it must prove it owns
	 * the order before the handler changes state or returns the keyed
	 * order-received URL.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	protected function callback_request_owns_order( $order ) {
		if ( isset( $_SERVER['HTTP_X_SIGNATURE'] ) ) {
			return true;
		}

		if ( is_user_logged_in() && (int) get_current_user_id() === (int) $order->get_user_id() ) {
			return true;
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$awaiting = absint( WC()->session->get( 'order_awaiting_payment' ) );
			if ( $awaiting > 0 && $awaiting === (int) $order->get_id() ) {
				return true;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback from the payment gateway; the key is the customer's proof of ownership.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		if ( '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Send an unsigned callback visitor back to the shop with a notice.
	 *
	 * Shared by the "no such order" and the "not your order" paths: when the two
	 * answers differ, an outsider can tell a real order id from an invented one
	 * by the response alone. Ends the request.
	 *
	 * @return void
	 */
	protected function refuse_callback_visitor() {
		// The visitor may not have a session cookie yet; set it so the
		// notice survives the redirect and the message is actually shown.
		if ( function_exists( 'WC' ) && WC()->session && method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}

		wc_add_notice(
			__( 'Please use the order link from your confirmation email to view this order.', 'chip-for-woocommerce' ),
			'error'
		);
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		wp_safe_redirect( $shop_url ? $shop_url : home_url( '/' ) );
		exit;
	}

	/**
	 * Send an unsigned payment-method-change visitor back to the shop.
	 *
	 * Both the "no such subscription" and the "no payment to process" paths end
	 * here, so the reply cannot be used to tell a subscription id from an
	 * invented one. Ends the request.
	 *
	 * @return void
	 */
	protected function refuse_subscription_visitor() {
		if ( function_exists( 'WC' ) && WC()->session && method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}

		wc_add_notice( __( 'We could not find the payment for this request. Please try again.', 'chip-for-woocommerce' ), 'error' );
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		wp_safe_redirect( $shop_url ? $shop_url : home_url( '/' ) );
		exit;
	}

	/**
	 * Whether a non-paid gateway status ends the order.
	 *
	 * CHIP purchase statuses that end a purchase are expired, cancelled,
	 * blocked and overdue. A status such as due, created or viewed can still
	 * become paid, so it must not fail the order.
	 *
	 * @param string $status Gateway payment status.
	 * @return bool
	 */
	protected function callback_status_fails_order( $status ) {
		return in_array( strtolower( (string) $status ), array( 'expired', 'cancelled', 'blocked', 'overdue' ), true );
	}

	/**
	 * Read the raw callback request body.
	 *
	 * Isolated in a method so the callback handler can be driven by tests, which
	 * cannot populate php://input.
	 *
	 * @param int $order_id Order whose lock this request holds, if any.
	 * @return string
	 */
	protected function read_callback_body( $order_id = 0 ) {
		$max_bytes = 1024 * 1024;
		$length    = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;

		if ( $length > $max_bytes ) {
			$this->release_callback_lock( $order_id );
			wp_die(
				esc_html__( 'Callback body is too large.', 'chip-for-woocommerce' ),
				esc_html__( 'Payload Too Large', 'chip-for-woocommerce' ),
				array( 'response' => 413 )
			);
		}

		$handle = fopen( 'php://input', 'rb' );
		if ( false === $handle ) {
			return '';
		}

		$body = stream_get_contents( $handle, $max_bytes + 1 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the php://input stream, not a local file.
		fclose( $handle );

		if ( false === $body || strlen( $body ) > $max_bytes ) {
			$this->release_callback_lock( $order_id );
			wp_die(
				esc_html__( 'Callback body is too large.', 'chip-for-woocommerce' ),
				esc_html__( 'Payload Too Large', 'chip-for-woocommerce' ),
				array( 'response' => 413 )
			);
		}

		return $body;
	}

	/**
	 * Release an order lock held by the callback reader, when there is one.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function release_callback_lock( $order_id ) {
		if ( $order_id > 0 ) {
			$this->release_lock( $order_id );
		}
	}

	/**
	 * Check that a token purchase is the one this site started for that customer.
	 *
	 * The add-payment-method purchase is created with the customer's user id as its
	 * reference, and the id is remembered in a transient at create time. Without
	 * that record any signed purchase could be used to attach a token to an account.
	 *
	 * @param array $payment Decoded purchase payload.
	 * @return true|WP_Error
	 */
	public function validate_token_purchase_owner( $payment ) {
		$payment_id = isset( $payment['id'] ) ? (string) $payment['id'] : '';
		$reference  = isset( $payment['reference'] ) ? (string) $payment['reference'] : '';

		if ( '' === $payment_id || '' === $reference ) {
			return new WP_Error(
				'chip_callback_payment_id_missing',
				__( 'Success callback rejected: the payment has no purchase ID.', 'chip-for-woocommerce' )
			);
		}

		$owner = get_transient( 'chip_token_purchase_' . $payment_id );

		if ( false === $owner || (string) $owner !== $reference ) {
			return new WP_Error(
				'chip_callback_payment_mismatch',
				__( 'Success callback rejected: the payment does not belong to this customer.', 'chip-for-woocommerce' )
			);
		}

		return true;
	}

	/**
	 * Check that the purchase in a callback belongs to the order the request names.
	 *
	 * The callback handler takes the purchase from the request body; this is what
	 * ties it to the order whose callback URL was called.
	 *
	 * @param array       $payment          Decoded purchase payload.
	 * @param int         $order_id         Order the callback was delivered for.
	 * @param string      $stored_payment_id Purchase id stored on the order, if any.
	 * @param array|mixed $history          Purchase ids previously attempted on the order.
	 * @param string      $payment_method   Payment method the order was placed with.
	 * @return true|WP_Error True when the payload belongs to this order.
	 */
	public function validate_callback_payment( $payment, $order_id, $stored_payment_id, $history = array(), $payment_method = '' ) {
		$payment_id = isset( $payment['id'] ) ? (string) $payment['id'] : '';

		if ( '' === $payment_id ) {
			return new WP_Error(
				'chip_callback_payment_id_missing',
				__( 'Success callback rejected: the payment has no purchase ID.', 'chip-for-woocommerce' )
			);
		}

		$stored_payment_id = (string) $stored_payment_id;

		if ( '' !== $stored_payment_id && $payment_id === $stored_payment_id ) {
			return true;
		}

		// A customer who retried payment leaves earlier purchases behind; a delayed
		// callback for one of those attempts still belongs to this order.
		if ( is_array( $history ) ) {
			foreach ( $history as $attempt_id ) {
				if ( (string) $attempt_id === $payment_id ) {
					return true;
				}
			}
		}

		// Orders created before purchase meta was stored have nothing to compare
		// against, so fall back to the reference, which is the order id at purchase
		// create. Only for orders placed through a CHIP gateway: on a cash on delivery
		// or bank transfer order a numeric reference would otherwise pass.
		if ( '' === $stored_payment_id && empty( $history ) && $this->is_chip_order_payment_method( $payment_method ) && $this->payment_brand_matches( $payment ) ) {
			$reference = isset( $payment['reference'] ) ? (string) $payment['reference'] : '';

			if ( '' !== $reference && (string) $order_id === $reference ) {
				return true;
			}
		}

		return new WP_Error(
			'chip_callback_payment_mismatch',
			__( 'Success callback rejected: the payment does not belong to this order.', 'chip-for-woocommerce' )
		);
	}

	/**
	 * Whether an order's stored payment method is one of this plugin's gateways.
	 *
	 * Covers the standard gateway ids and the merchant-created payment blocks.
	 *
	 * @param string $payment_method Payment method stored on the order.
	 * @return bool
	 */
	public function is_chip_order_payment_method( $payment_method ) {
		if ( class_exists( 'Chip_Woocommerce_Payment_Blocks' ) ) {
			return Chip_Woocommerce_Payment_Blocks::is_chip_gateway_id( $payment_method );
		}

		return 0 === strpos( (string) $payment_method, 'wc_gateway_chip' );
	}

	/**
	 * Whether a purchase payload's brand is this gateway's brand.
	 *
	 * The verification key is scoped to the credentials that fetched it, but a
	 * payload does carry the brand it was created under, so a purchase created for
	 * one brand can be refused by another brand's gateway before anything else is
	 * compared. A payload with no brand, or a gateway with no brand configured, is
	 * not judged here.
	 *
	 * @param array $payment Decoded purchase payload.
	 * @return bool
	 */
	public function payment_brand_matches( $payment ) {
		$payload_brand = isset( $payment['brand_id'] ) && is_scalar( $payment['brand_id'] ) ? strtolower( (string) $payment['brand_id'] ) : '';
		$own_brand     = strtolower( (string) $this->brand_id );

		if ( '' === $payload_brand || '' === $own_brand ) {
			return true;
		}

		return $payload_brand === $own_brand;
	}

	/**
	 * Remember the purchase created for a subscription payment-method change.
	 *
	 * The callback has to know which purchases this site created for the
	 * subscription, not just which subscription the request names: the reference
	 * alone is guessable, and a session can be lost while the payer is on the
	 * payment page. The last few attempts are kept so a retry does not invalidate
	 * an earlier purchase that is still payable.
	 *
	 * @param int   $subscription_id Subscription id.
	 * @param array $payment         Purchase payload returned by the gateway.
	 * @return void
	 */
	protected function remember_payment_method_change_purchase( $subscription_id, $payment ) {
		if ( empty( $payment['id'] ) || ! function_exists( 'wcs_get_subscription' ) ) {
			return;
		}

		$subscription = wcs_get_subscription( $subscription_id );

		if ( ! $subscription ) {
			return;
		}

		$history = $subscription->get_meta( '_chip_payment_method_change_purchases' );
		$history = is_array( $history ) ? $history : array();

		$purchase_id = (string) $payment['id'];

		if ( ! in_array( $purchase_id, $history, true ) ) {
			$history[] = $purchase_id;
		}

		$subscription->update_meta_data( '_chip_payment_method_change_purchases', array_slice( $history, -5 ) );
		$subscription->save();
	}

	/**
	 * Check that a payment-method-change callback carries a purchase this site made.
	 *
	 * Accepts the purchase recorded for the session that started the change, or one
	 * this site stored on the subscription. A subscription with no record at all
	 * (an upgrade in the middle of a change) falls through to the reference check.
	 * The purchase's brand must be this gateway's brand when both are known.
	 *
	 * @param array  $payment         Decoded purchase payload.
	 * @param int    $subscription_id Subscription id.
	 * @param string $session_payment_id Purchase id the session started, if any.
	 * @return true|WP_Error
	 */
	public function validate_payment_method_change_purchase( $payment, $subscription_id, $session_payment_id = '' ) {
		$payment_id = isset( $payment['id'] ) && is_scalar( $payment['id'] ) ? (string) $payment['id'] : '';

		if ( '' === $payment_id ) {
			return new WP_Error(
				'chip_callback_payment_id_missing',
				__( 'Success callback rejected: the payment has no purchase ID.', 'chip-for-woocommerce' )
			);
		}

		if ( ! $this->payment_brand_matches( $payment ) ) {
			return new WP_Error(
				'chip_callback_brand_mismatch',
				__( 'Success callback rejected: the payment belongs to another account.', 'chip-for-woocommerce' )
			);
		}

		$known = array();

		if ( '' !== (string) $session_payment_id ) {
			$known[] = (string) $session_payment_id;
		}

		if ( function_exists( 'wcs_get_subscription' ) ) {
			$subscription = wcs_get_subscription( $subscription_id );

			if ( $subscription ) {
				$history = $subscription->get_meta( '_chip_payment_method_change_purchases' );
				$history = is_array( $history ) ? $history : array();

				foreach ( $history as $attempt_id ) {
					$known[] = (string) $attempt_id;
				}
			}
		}

		if ( empty( $known ) ) {
			// Nothing recorded: the reference check that follows still gates this.
			return true;
		}

		if ( in_array( $payment_id, $known, true ) ) {
			return true;
		}

		return new WP_Error(
			'chip_callback_payment_mismatch',
			__( 'Success callback rejected: the payment was not started for this subscription.', 'chip-for-woocommerce' )
		);
	}

	/**
	 * Check that a callback purchase references the object its URL names.
	 *
	 * Used by the subscription payment-method-change callback, whose purchases are
	 * created with the subscription id as their reference.
	 *
	 * @param array $payment            Decoded purchase payload.
	 * @param int   $expected_reference Reference the purchase must carry.
	 * @return true|WP_Error
	 */
	public function validate_callback_reference( $payment, $expected_reference ) {
		$reference = isset( $payment['reference'] ) ? (string) $payment['reference'] : '';

		if ( '' !== $reference && (string) $expected_reference === $reference ) {
			return true;
		}

		return new WP_Error(
			'chip_callback_reference_mismatch',
			__( 'Success callback rejected: the payment does not belong to this request.', 'chip-for-woocommerce' )
		);
	}

	/**
	 * Compare a paid purchase total and currency with the order it is completing.
	 *
	 * `purchase.total` is documented as calculated from the products, while the order
	 * total sent to the gateway is `purchase.total_override`, and the two can differ
	 * once shipping, fees or discounts are involved. Either value matching the order
	 * total is accepted; a purchase created at a different amount matches neither.
	 *
	 * Renewals are charged from the `$total_amount` argument of `auto_charge()`, so a
	 * subscriptions filter that changes the charged amount can put a renewal on hold.
	 *
	 * @param array    $payment Decoded purchase payload.
	 * @param WC_Order $order   Order about to be completed.
	 * @return true|WP_Error True when the paid amount matches, or cannot be compared.
	 */
	public function payment_matches_order_amount( $payment, $order ) {
		$currency = isset( $payment['purchase']['currency'] ) ? $payment['purchase']['currency'] : null;

		$candidates = array();
		foreach ( array( 'total_override', 'total' ) as $field ) {
			if ( isset( $payment['purchase'][ $field ] ) && null !== $payment['purchase'][ $field ] ) {
				$candidates[] = (int) $payment['purchase'][ $field ];
			}
		}

		if ( empty( $candidates ) || null === $currency ) {
			// Nothing to compare against: say so rather than silently skipping.
			$this->log_order_info( 'callback amount not compared: the purchase payload carries no total or currency', $order );
			return true;
		}

		// Same expression the purchase was created with.
		$order_total    = (int) round( (float) $order->get_total() * 100 );
		$order_currency = (string) $order->get_currency();

		if ( in_array( $order_total, $candidates, true )
			&& strtoupper( (string) $currency ) === strtoupper( $order_currency ) ) {
			return true;
		}

		return new WP_Error(
			'chip_callback_amount_mismatch',
			sprintf(
				/* translators: 1: paid amount, 2: paid currency, 3: order amount, 4: order currency */
				__( 'Paid amount does not match the order: received %1$s %2$s, order is %3$s %4$s.', 'chip-for-woocommerce' ),
				number_format( (int) $candidates[0] / 100, 2, '.', '' ),
				strtoupper( (string) $currency ),
				number_format( $order_total / 100, 2, '.', '' ),
				strtoupper( $order_currency )
			)
		);
	}

	/**
	 * Complete the payment, unless the paid amount does not match the order.
	 *
	 * Shared by the callback and the scheduled status re-check so a completion cannot
	 * bypass the amount comparison.
	 *
	 * @param WC_Order $order   Order to complete.
	 * @param array    $payment Decoded purchase payload.
	 * @return bool True when the order was completed.
	 */
	public function complete_payment_if_amount_matches( $order, $payment ) {
		if ( ! $this->order_contains_pre_order( $order ) ) {
			$check = $this->payment_matches_order_amount( $payment, $order );

			/**
			 * Filter whether a paid purchase matches the order it is completing.
			 *
			 * An integration that changes the amount or the currency of a purchase
			 * (a currency converter, for example) sends figures the order does not
			 * carry, so the comparison above fails for every order it converts. That
			 * integration can vouch for the figures here, against what it recorded
			 * when it created the purchase, instead of the order going on hold.
			 *
			 * Return true to complete the order, or a WP_Error to keep the order on
			 * hold with that message.
			 *
			 * @param true|WP_Error            $check   Result of the amount comparison.
			 * @param array                    $payment Decoded purchase payload.
			 * @param WC_Order                 $order   Order about to be completed.
			 * @param Chip_Woocommerce_Gateway $gateway Gateway instance.
			 */
			$check = apply_filters( 'chip_' . $this->id . '_payment_matches_order_amount', $check, $payment, $order, $this );

			if ( is_wp_error( $check ) ) {
				$this->hold_for_amount_mismatch( $order, $payment, $check );
				return false;
			}
		}

		$this->payment_complete( $order, $payment );

		return true;
	}

	/**
	 * Put an order on hold because the paid amount differs from its total.
	 *
	 * Idempotent: repeat deliveries of the same purchase do not stack notes or
	 * re-run the status change.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $payment Decoded purchase payload.
	 * @param WP_Error $error   Mismatch error.
	 * @return void
	 */
	public function hold_for_amount_mismatch( $order, $payment, $error ) {
		$purchase_id = isset( $payment['id'] ) ? (string) $payment['id'] : '';

		if ( '' !== $purchase_id && $purchase_id === (string) $order->get_meta( '_chip_amount_mismatch_purchase' ) ) {
			return;
		}

		$this->log_order_info( 'callback amount mismatch. ' . $error->get_error_message() . ' Purchase ID: ' . $purchase_id, $order );

		/* translators: %s: Purchase ID */
		$order->add_order_note( $error->get_error_message() . ' ' . sprintf( __( 'Purchase ID: %s.', 'chip-for-woocommerce' ), $purchase_id ) );
		$order->add_order_note( __( 'The money was received but the order is on hold. Review the payment, then either accept the received amount from this order or refund it.', 'chip-for-woocommerce' ) );
		$order->update_meta_data( '_chip_amount_mismatch_purchase', $purchase_id );
		$order->update_status( OrderInternalStatus::ON_HOLD, __( 'Payment received but the amount does not match the order.', 'chip-for-woocommerce' ) );
		$order->save();
	}

	/**
	 * Accept a payment that was held because its amount did not match the order.
	 *
	 * The purchase is already paid at the gateway. This marks the order paid with
	 * the stored purchase and clears the mismatch marker, so the order stops
	 * being stuck in a state that no admin action could resolve.
	 *
	 * @param WC_Order $order Order to resolve.
	 * @return true|WP_Error True when the order was completed.
	 */
	public function accept_amount_mismatch( $order ) {
		$mismatch_purchase_id = (string) $order->get_meta( '_chip_amount_mismatch_purchase' );

		if ( '' === $mismatch_purchase_id ) {
			return new WP_Error( 'chip_no_amount_mismatch', __( 'This order is not waiting for a mismatched payment to be reviewed.', 'chip-for-woocommerce' ) );
		}

		// The hold is the only state this resolves; anything else means the order
		// moved on after the screen was opened.
		// has_status() compares the stored slug; OrderInternalStatus carries the
		// 'wc-' prefix that update_status() strips, so it cannot be used here.
		if ( ! $order->has_status( 'on-hold' ) ) {
			return new WP_Error( 'chip_mismatch_order_moved', __( 'This order is no longer on hold, so there is no mismatched payment to accept.', 'chip-for-woocommerce' ) );
		}

		$order_id = (int) $order->get_id();

		// The same per-order lock the callback takes, so a double click cannot
		// complete the order twice.
		if ( ! $this->get_lock( $order_id ) ) {
			return new WP_Error( 'chip_lock_busy', __( 'Another request is processing this order. Please try again.', 'chip-for-woocommerce' ) );
		}

		try {
			// Read the payment from the gateway. The stored payload is the purchase
			// as created: it says nothing about whether the money arrived, it may
			// belong to an earlier attempt than the one that was held, and it carries
			// no card data, so a token could not be stored from it.
			$payment = $this->api()->get_payment( $mismatch_purchase_id );

			if ( ! is_array( $payment ) || empty( $payment['id'] ) ) {
				return new WP_Error( 'chip_mismatch_purchase_missing', __( 'The payment could not be read from the payment gateway. Check the payment in the gateway before trying again.', 'chip-for-woocommerce' ) );
			}

			if ( (string) $payment['id'] !== $mismatch_purchase_id || ( isset( $payment['reference'] ) && (string) $payment['reference'] !== (string) $order_id ) ) {
				return new WP_Error( 'chip_mismatch_purchase_missing', __( 'The payment the gateway returned does not belong to this order.', 'chip-for-woocommerce' ) );
			}

			$status = isset( $payment['status'] ) && is_scalar( $payment['status'] ) ? strtolower( (string) $payment['status'] ) : '';

			if ( 'paid' !== $status ) {
				return new WP_Error(
					'chip_mismatch_not_paid',
					sprintf(
						/* translators: %s: status the gateway reported */
						__( 'The payment is not paid at the gateway (status: %s), so it cannot be accepted.', 'chip-for-woocommerce' ),
						'' !== $status ? $status : 'unknown'
					)
				);
			}

			$received = $this->paid_amount_from_payment( $payment, $order );

			$this->payment_complete( $order, $payment );

			$order->delete_meta_data( '_chip_amount_mismatch_purchase' );

			$order->add_order_note(
				sprintf(
					/* translators: 1: administrator, 2: paid amount, 3: paid currency, 4: order amount, 5: order currency, 6: Purchase ID */
					__( 'Mismatched payment accepted by %1$s. Received %2$s %3$s against an order total of %4$s %5$s. Purchase ID: %6$s.', 'chip-for-woocommerce' ),
					$this->current_admin_name(),
					number_format( $received['amount'] / 100, 2, '.', '' ),
					$received['currency'],
					number_format( (float) $order->get_total(), 2, '.', '' ),
					strtoupper( (string) $order->get_currency() ),
					$mismatch_purchase_id
				)
			);
			$order->save();

			return true;
		} finally {
			$this->release_lock( $order_id );
		}
	}

	/**
	 * The amount and currency the gateway says it received.
	 *
	 * @param array    $payment Decoded purchase payload.
	 * @param WC_Order $order   Order being completed.
	 * @return array{amount:int,currency:string}
	 */
	private function paid_amount_from_payment( $payment, $order ) {
		$amount   = null;
		$currency = null;

		if ( isset( $payment['payment']['amount'] ) && is_numeric( $payment['payment']['amount'] ) ) {
			$amount   = (int) $payment['payment']['amount'];
			$currency = isset( $payment['payment']['currency'] ) ? (string) $payment['payment']['currency'] : null;
		}

		if ( null === $amount ) {
			foreach ( array( 'total_override', 'total' ) as $field ) {
				if ( isset( $payment['purchase'][ $field ] ) && is_numeric( $payment['purchase'][ $field ] ) ) {
					$amount   = (int) $payment['purchase'][ $field ];
					$currency = isset( $payment['purchase']['currency'] ) ? (string) $payment['purchase']['currency'] : null;
					break;
				}
			}
		}

		return array(
			'amount'   => null === $amount ? (int) round( (float) $order->get_total() * 100 ) : $amount,
			'currency' => strtoupper( null === $currency || '' === $currency ? (string) $order->get_currency() : $currency ),
		);
	}

	/**
	 * Display name of the administrator performing the action.
	 *
	 * @return string
	 */
	private function current_admin_name() {
		$admin = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;

		if ( $admin && isset( $admin->display_name ) && '' !== $admin->display_name ) {
			return (string) $admin->display_name;
		}

		return __( 'an administrator', 'chip-for-woocommerce' );
	}

	/**
	 * Initialize form fields for gateway settings.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		// ══════════════════════════════════════════════════════════════════════
		// SECTION 1: GENERAL
		// Basic gateway setup and display settings.
		// ══════════════════════════════════════════════════════════════════════
		$this->form_fields['enabled'] = array(
			'title'   => __( 'Enable/Disable', 'chip-for-woocommerce' ),
			'label'   => sprintf( '%1$s %2$s', __( 'Enable', 'chip-for-woocommerce' ), $this->method_title ),
			'type'    => 'checkbox',
			'default' => 'no',
		);

		$this->form_fields['title'] = array(
			'title'       => __( 'Title', 'chip-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'This controls the title which the user sees during checkout.', 'chip-for-woocommerce' ),
			'default'     => $this->title,
		);

		$this->form_fields['method_title'] = array(
			'title'       => __( 'Method Title', 'chip-for-woocommerce' ),
			'type'        => 'text',
			'description' => __( 'This controls the title in WooCommerce Admin.', 'chip-for-woocommerce' ),
			'default'     => $this->method_title,
		);

		$this->form_fields['description'] = array(
			'title'       => __( 'Description', 'chip-for-woocommerce' ),
			'type'        => 'textarea',
			'description' => __( 'This controls the description which the user sees during checkout.', 'chip-for-woocommerce' ),
			'default'     => __( 'Pay with Online Banking (FPX)', 'chip-for-woocommerce' ),
		);

		// ══════════════════════════════════════════════════════════════════════
		// SECTION 2: API CONFIGURATION
		// CHIP API credentials and public key.
		// ══════════════════════════════════════════════════════════════════════
		$this->form_fields['api_configuration'] = array(
			'title'       => __( 'API Configuration', 'chip-for-woocommerce' ),
			'type'        => 'title',
			'description' => __( 'Enter your CHIP API credentials to connect with your account.', 'chip-for-woocommerce' ),
		);

		// Get existing configurations from other gateways.
		$existing_configs = $this->get_existing_api_configurations();
		if ( ! empty( $existing_configs ) ) {
			$config_options  = array( '' => __( '— Select existing configuration —', 'chip-for-woocommerce' ) );
			$config_options += $existing_configs;

			$this->form_fields['copy_configuration'] = array(
				'title'       => __( 'Copy from Existing', 'chip-for-woocommerce' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select chip-copy-config-select',
				'description' => __( 'Select an existing gateway configuration to copy the API credentials. This will populate the Brand ID and Secret Key fields below.', 'chip-for-woocommerce' ),
				'options'     => $config_options,
				'default'     => '',
			);
		}

		// Check if Brand ID is valid (stored on save).
		$brand_id_valid       = $this->get_option( 'brand_id_valid' );
		$current_brand_id     = $this->get_option( 'brand_id' );
		$brand_id_description = __( 'Brand ID can be obtained from CHIP Collect Dashboard >> Developers >> Brands.', 'chip-for-woocommerce' );

		if ( 'yes' === $brand_id_valid && ! empty( $current_brand_id ) ) {
			$brand_id_description .= '<br><span class="chip-validation-status chip-validation-success" style="color: #46b450; font-weight: bold;">&#10004; ' . esc_html__( 'Brand ID verified', 'chip-for-woocommerce' ) . '</span>';
		} elseif ( 'no' === $brand_id_valid && ! empty( $current_brand_id ) ) {
			$brand_id_description .= '<br><span class="chip-validation-status chip-validation-error" style="color: #dc3232; font-weight: bold;">&#10006; ' . esc_html__( 'Brand ID invalid - please check your Brand ID', 'chip-for-woocommerce' ) . '</span>';
		}

		$this->form_fields['brand_id'] = array(
			'title'             => __( 'Brand ID', 'chip-for-woocommerce' ),
			'type'              => 'text',
			'description'       => $brand_id_description,
			'sanitize_callback' => function ( $value ) {
				$value = trim( $value );
				$value = str_replace( ' ', '', $value );
				return $value;
			},
		);

		// Check if API credentials are valid.
		$current_public_key = $this->get_option( 'public_key' );
		$is_api_valid       = $this->is_valid_public_key( $current_public_key );

		$secret_key_description = __( 'Secret Key can be obtained from CHIP Collect Dashboard >> Developers >> Keys.', 'chip-for-woocommerce' );
		if ( $is_api_valid ) {
			$secret_key_description .= '<br><span class="chip-validation-status chip-validation-success" style="color: #46b450; font-weight: bold;">&#10004; ' . esc_html__( 'API credentials verified', 'chip-for-woocommerce' ) . '</span>';
		} elseif ( ! empty( $this->get_option( 'secret_key' ) ) && ! empty( $this->get_option( 'brand_id' ) ) ) {
			$secret_key_description .= '<br><span class="chip-validation-status chip-validation-error" style="color: #dc3232; font-weight: bold;">&#10006; ' . esc_html__( 'API credentials invalid - please check your Secret Key', 'chip-for-woocommerce' ) . '</span>';
		}

		$this->form_fields['secret_key'] = array(
			'title'             => __( 'Secret Key', 'chip-for-woocommerce' ),
			'type'              => 'text',
			'description'       => $secret_key_description,
			'sanitize_callback' => function ( $value ) {
				$value = trim( $value );
				$value = str_replace( ' ', '', $value );
				return $value;
			},
		);

		$this->form_fields['public_key'] = array(
			'title'       => __( 'Public Key', 'chip-for-woocommerce' ),
			'type'        => 'textarea',
			'description' => __( 'Public key for validating callback will be auto-filled upon successful configuration.', 'chip-for-woocommerce' ),
			'disabled'    => true,
		);

		// ══════════════════════════════════════════════════════════════════════
		// SECTION 3: CHECKOUT EXPERIENCE
		// Settings that affect the customer checkout experience.
		// ══════════════════════════════════════════════════════════════════════
		$this->form_fields['checkout_experience'] = array(
			'title'       => __( 'Checkout Experience', 'chip-for-woocommerce' ),
			'type'        => 'title',
			'description' => __( 'Configure how the payment gateway appears and behaves during checkout.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['display_logo'] = array(
			'title'       => __( 'Display Logo', 'chip-for-woocommerce' ),
			'type'        => 'select',
			'class'       => 'wc-enhanced-select chip-display-logo-select',
			'description' => __( 'Select which logo appears on the checkout page.', 'chip-for-woocommerce' )
				. '<div id="chip-logo-preview-' . esc_attr( $this->id ) . '" class="chip-logo-preview" style="margin-top: 10px; padding: 15px; background: #f8f8f8; border: 1px solid #ddd; border-radius: 4px; text-align: center; min-height: 60px;">'
				. '<img id="chip-logo-preview-img-' . esc_attr( $this->id ) . '" src="" alt="' . esc_attr__( 'Logo Preview', 'chip-for-woocommerce' ) . '" style="height: 50px; width: auto; max-width: 100%;" />'
				. '</div>',
			'default'     => 'fpx_only',
			'options'     => array(
				// Combined Logos (Shows CHIP branding with payment method).
				__( 'Combined Logos', 'chip-for-woocommerce' ) => array(
					'logo'               => __( 'CHIP Logo — CHIP branding only', 'chip-for-woocommerce' ),
					'fpx'                => __( 'FPX B2C — FPX logo with CHIP branding', 'chip-for-woocommerce' ),
					'fpx_b2b1'           => __( 'FPX B2B1 — Corporate FPX with CHIP branding', 'chip-for-woocommerce' ),
					'ewallet'            => __( 'E-Wallet — E-Wallet logos with CHIP branding', 'chip-for-woocommerce' ),
					'card'               => __( 'Card — Card logos with CHIP branding', 'chip-for-woocommerce' ),
					'card_international' => __( 'Card with Maestro — Includes Maestro with CHIP branding', 'chip-for-woocommerce' ),
					'duitnow'            => __( 'DuitNow QR — DuitNow logo with CHIP branding', 'chip-for-woocommerce' ),
					'paywithchip_all'    => __( 'Pay with CHIP (All) — All methods with CHIP branding', 'chip-for-woocommerce' ),
					'paywithchip_fpx'    => __( 'Pay with CHIP (FPX) — FPX with CHIP branding', 'chip-for-woocommerce' ),
				),
				// Standalone Logos (Payment method logo only, no CHIP branding).
				__( 'Standalone Logos (No CHIP Branding)', 'chip-for-woocommerce' ) => array(
					'fpx_only'                => __( 'FPX Only — FPX logo without CHIP branding', 'chip-for-woocommerce' ),
					'fpx_b2b1_only'           => __( 'FPX B2B1 Only — Corporate FPX logo without CHIP branding', 'chip-for-woocommerce' ),
					'ewallet_only'            => __( 'E-Wallet Only — E-Wallet logo without CHIP branding', 'chip-for-woocommerce' ),
					'shopee_pay_only'         => __( 'ShopeePay Only — ShopeePay logo without CHIP branding', 'chip-for-woocommerce' ),
					'card_only'               => __( 'Card Only — Card logo without CHIP branding', 'chip-for-woocommerce' ),
					'card_international_only' => __( 'Card with Maestro Only — Includes Maestro, no CHIP branding', 'chip-for-woocommerce' ),
					'duitnow_only'            => __( 'DuitNow QR Only — DuitNow logo without CHIP branding', 'chip-for-woocommerce' ),
				),
				// Custom Logo (Merchant-supplied image).
				__( 'Custom Logo', 'chip-for-woocommerce' ) => array(
					'custom' => __( 'Custom — use the image uploaded below', 'chip-for-woocommerce' ),
				),
			),
		);

		$this->form_fields['custom_logo'] = array(
			'title'             => __( 'Custom Logo Image', 'chip-for-woocommerce' ),
			'type'              => 'chip_custom_logo',
			'description'       => __( 'Used when <strong>Display Logo</strong> is set to <em>Custom</em>. Choose an image from the media library: PNG, JPG, GIF, WebP or SVG, with a transparent background and a wide image (about 3:1) looking best. Leaving it empty falls back to the CHIP logo. The checkout page shows it at a maximum height of about 50px.', 'chip-for-woocommerce' ),
			'sanitize_callback' => 'absint',
			'default'           => 0,
		);

		$this->form_fields['bypass_chip'] = array(
			'title'       => __( 'Bypass CHIP Payment Page', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Enable to skip the CHIP payment page and show payment options directly on checkout.', 'chip-for-woocommerce' ),
			'default'     => 'yes',
		);

		$this->form_fields['payment_method_whitelist'] = array(
			'title'       => __( 'Payment Method Whitelist', 'chip-for-woocommerce' ),
			'type'        => 'multiselect',
			'class'       => 'wc-enhanced-select',
			'description' => __( 'Select which payment methods to allow. Leave empty to allow all available methods.', 'chip-for-woocommerce' ),
			'default'     => array( 'fpx' ),
			'options'     => $this->available_payment_methods,
			'disabled'    => empty( $this->available_payment_methods ),
		);

		$this->form_fields['email_fallback'] = array(
			'title'       => __( 'Email Fallback', 'chip-for-woocommerce' ),
			'type'        => 'email',
			'description' => __( 'Fallback email address used when customer email is not available. <strong>Not required</strong> if default WooCommerce checkout behavior is preserved (email field is mandatory).', 'chip-for-woocommerce' ),
			'placeholder' => 'merchant@gmail.com',
		);

		// ══════════════════════════════════════════════════════════════════════
		// SECTION 4: PAYMENT BEHAVIOR
		// Settings that control payment processing behavior.
		// ══════════════════════════════════════════════════════════════════════
		$this->form_fields['payment_behavior'] = array(
			'title'       => __( 'Payment Behavior', 'chip-for-woocommerce' ),
			'type'        => 'title',
			'description' => __( 'Configure payment timing, redirects, and order handling.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['due_strict'] = array(
			'title'       => __( 'Due Strict', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Block payments after the due time has passed.', 'chip-for-woocommerce' ),
			'default'     => 'yes',
		);

		$this->form_fields['due_strict_timing'] = array(
			'title'       => __( 'Due Strict Timing (minutes)', 'chip-for-woocommerce' ),
			'type'        => 'number',
			/* translators: %1$s: Default hold stock minutes value */
			'description' => sprintf( __( 'Payment expiry time in minutes. Defaults to WooCommerce hold stock setting: <code>%1$s</code>. Only applies when Due Strict is enabled. Leave blank to disable the due parameter entirely.', 'chip-for-woocommerce' ), get_option( 'woocommerce_hold_stock_minutes', '60' ) ),
			'default'     => '',
			'placeholder' => get_option( 'woocommerce_hold_stock_minutes', '60' ),
		);

		$this->form_fields['single_attempt'] = array(
			'title'       => __( 'Single Payment Attempt', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Allow only one payment attempt per purchase. When a payment fails, the customer cannot retry the same purchase; a new checkout is needed. Leave off to keep the gateway default.', 'chip-for-woocommerce' ),
			'default'     => 'no',
		);

		$this->form_fields['purchase_time_zone'] = array(
			'title'       => __( 'Purchase Time Zone', 'chip-for-woocommerce' ),
			'type'        => 'select',
			'class'       => 'wc-enhanced-select',
			'description' => __( 'Time zone displayed on the receipt page.', 'chip-for-woocommerce' ),
			'default'     => 'Asia/Kuala_Lumpur',
			'options'     => $this->get_timezone_list(),
		);

		$this->form_fields['system_url_scheme'] = array(
			'title'       => __( 'System URL Scheme', 'chip-for-woocommerce' ),
			'type'        => 'select',
			'class'       => 'wc-enhanced-select',
			'description' => __( 'Choose HTTPS if you experience payment status update issues due to HTTP to HTTPS redirection.', 'chip-for-woocommerce' ),
			'default'     => 'https',
			'options'     => array(
				'https'   => __( 'HTTPS', 'chip-for-woocommerce' ),
				'default' => __( 'System Default', 'chip-for-woocommerce' ),
			),
		);

		$this->form_fields['cancel_order_flow'] = array(
			'title'       => __( 'Cancel Order Flow', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Redirect customers to the cancel order page for failed or cancelled payments.', 'chip-for-woocommerce' ),
			'default'     => 'no',
		);

		$this->form_fields['disable_recurring_support'] = array(
			'title'       => __( 'Disable Card Recurring Support', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Disable saved card functionality. Applies to <code>Visa</code>, <code>Mastercard</code>, and <code>Maestro</code>.', 'chip-for-woocommerce' ),
			'default'     => 'no',
		);

		// Payment action field - only available for card-only whitelists.
		$card_only_whitelist    = $this->is_card_only_whitelist();
		$payment_action_options = array(
			'sale'      => __( 'Sale (Immediate Capture)', 'chip-for-woocommerce' ),
			'authorize' => __( 'Authorize (Delayed Capture)', 'chip-for-woocommerce' ),
		);

		$this->form_fields['payment_action'] = array(
			'title'       => __( 'Payment Action', 'chip-for-woocommerce' ),
			'type'        => 'select',
			'class'       => 'wc-enhanced-select',
			'description' => $card_only_whitelist
				? __( 'Choose whether to capture payment immediately (Sale) or authorize first and capture later (Authorize). Authorize allows you to capture or void the payment from the order page.', 'chip-for-woocommerce' )
					. '<br><br><strong style="color: #d63638;">' . esc_html__( 'Important Notes for Authorize:', 'chip-for-woocommerce' ) . '</strong>'
					. '<ul class="chip-payment-action-warnings" style="margin-top: 5px; margin-bottom: 0;">'
					. '<li>' . esc_html__( 'You will NOT receive settlement until you complete the order (update status to Completed) or manually capture the payment from the order page.', 'chip-for-woocommerce' ) . '</li>'
					. '<li>' . esc_html__( 'Authorized payments must be captured within 30 days. After 30 days, the authorization expires and cannot be captured.', 'chip-for-woocommerce' ) . '</li>'
					. '</ul>'
				: __( 'Payment Action is only supported when Payment Method Whitelist is set to card methods only. Supported cards: <code>Visa</code>, <code>Mastercard</code>, <code>Maestro</code>.', 'chip-for-woocommerce' ),
			'default'     => 'sale',
			'options'     => $payment_action_options,
			'disabled'    => ! $card_only_whitelist,
		);

		$this->form_fields['enable_auto_clear_cart'] = array(
			'title'   => __( 'Auto Clear Cart', 'chip-for-woocommerce' ),
			'type'    => 'checkbox',
			'label'   => __( 'Clear cart when customer proceeds to checkout', 'chip-for-woocommerce' ),
			'default' => 'no',
		);

		// ══════════════════════════════════════════════════════════════════════
		// SECTION 5: ADDITIONAL CHARGES
		// Configure additional fees applied at checkout.
		// ══════════════════════════════════════════════════════════════════════
		$this->form_fields['additional_charges'] = array(
			'title'       => __( 'Additional Charges', 'chip-for-woocommerce' ),
			'type'        => 'title',
			'description' => __( 'Add extra fees to orders at checkout. Does not apply to WooCommerce Pre-order fees.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['enable_additional_charges'] = array(
			'title'       => __( 'Enable Additional Charges', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Enable to apply additional charges to orders.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['fixed_charges'] = array(
			'title'       => __( 'Fixed Charges (cents)', 'chip-for-woocommerce' ),
			'type'        => 'number',
			'description' => __( 'Fixed amount in cents to add to each order. Default: <code>100</code> (RM 1.00).', 'chip-for-woocommerce' ),
			'default'     => '100',
		);

		$this->form_fields['percent_charges'] = array(
			'title'       => __( 'Percentage Charges (%)', 'chip-for-woocommerce' ),
			'type'        => 'number',
			'description' => __( 'Percentage of order total to add as a fee. Enter <code>100</code> for 1%. Default: <code>0</code>.', 'chip-for-woocommerce' ),
			'default'     => '0',
		);

		// ══════════════════════════════════════════════════════════════════════
		// SECTION 6: TROUBLESHOOTING
		// Debug and diagnostic options.
		// ══════════════════════════════════════════════════════════════════════
		$this->form_fields['troubleshooting'] = array(
			'title'       => __( 'Troubleshooting', 'chip-for-woocommerce' ),
			'type'        => 'title',
			'description' => __( 'Diagnostic options for debugging payment issues.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['disable_redirect'] = array(
			'title'       => __( 'Disable Redirect', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Disable automatic redirect after payment. Use for testing only.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['disable_callback'] = array(
			'title'       => __( 'Disable Callback', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'description' => __( 'Disable payment callback processing. Use for testing only.', 'chip-for-woocommerce' ),
		);

		$this->form_fields['debug'] = array(
			'title'       => __( 'Debug Log', 'chip-for-woocommerce' ),
			'type'        => 'checkbox',
			'label'       => __( 'Enable logging', 'chip-for-woocommerce' ),
			'default'     => 'no',
			/* translators: %s: Log file URL */
			'description' => sprintf( __( 'Log payment events to <code>%s</code>.', 'chip-for-woocommerce' ), esc_url( admin_url( 'admin.php?page=wc-status&tab=logs&source=chip-for-woocommerce' ) ) ),
		);
	}

	/**
	 * Get list of timezones.
	 *
	 * @return array
	 */
	private function get_timezone_list() {
		$list_time_zones = DateTimeZone::listIdentifiers( DateTimeZone::ALL );

		$formatted_time_zones = array();
		foreach ( $list_time_zones as $mtz ) {
			$formatted_time_zones[ $mtz ] = str_replace( '_', ' ', $mtz );
		}

		return $formatted_time_zones;
	}

	/**
	 * Check if payment method whitelist contains only card methods.
	 *
	 * Payment action (authorize/sale) is only available when the whitelist
	 * contains only Visa, Mastercard, and/or Maestro.
	 *
	 * @return bool True if whitelist contains only card methods.
	 */
	private function is_card_only_whitelist() {
		$whitelist = $this->payment_method_whitelist;

		// If whitelist is empty or not an array, return false.
		if ( empty( $whitelist ) || ! is_array( $whitelist ) ) {
			return false;
		}

		// Whitelist is card-only iff it contains no methods outside the
		// card group (which includes the 'card' aggregator key plus the
		// three card-network identifiers). The constructor expands a saved
		// ['card'] to ['card', 'visa', 'mastercard', 'maestro'] in memory.
		$card_group_with_aggregator = array_merge( array( 'card' ), self::CARD_GROUP );
		return empty( array_diff( $whitelist, $card_group_with_aggregator ) );
	}

	/**
	 * Get logo URLs for display logo preview.
	 *
	 * @return array Associative array of logo key => URL.
	 */
	private function get_logo_urls() {
		$base_url = CHIP_WOOCOMMERCE_URL . 'assets/';

		return array(
			'logo'                    => $base_url . 'logo.png',
			'fpx'                     => $base_url . 'fpx.png',
			'fpx_b2b1'                => $base_url . 'fpx_b2b1.png',
			'fpx_b2b1_only'           => $base_url . 'fpx_b2b1_only.png',
			'ewallet'                 => $base_url . 'ewallet.png',
			'card'                    => $base_url . 'card.png',
			'fpx_only'                => $base_url . 'fpx_only.png',
			'ewallet_only'            => $base_url . 'ewallet_only.png',
			'card_only'               => $base_url . 'card_only.png',
			'card_international'      => $base_url . 'card_international.png',
			'card_international_only' => $base_url . 'card_international_only.png',
			'paywithchip_all'         => $base_url . 'paywithchip_all.png',
			'paywithchip_fpx'         => $base_url . 'paywithchip_fpx.png',
			'duitnow'                 => $base_url . 'duitnow.svg',
			'duitnow_only'            => $base_url . 'duitnow_only.svg',
			'shopee_pay_only'         => $base_url . 'shopee_pay_only.png',
			// The uploaded image is stored as a media-library attachment id, so
			// its URL is resolved here. The picker refreshes the preview as soon
			// as the merchant chooses a different image.
			'custom'                  => $this->custom_logo_url(),
		);
	}

	/**
	 * Resolve the uploaded custom logo to an image URL.
	 *
	 * The image is stored as a media-library attachment id, so a merchant can
	 * only use an image that is actually in the store's media library. An id that
	 * no longer resolves (the attachment was deleted, or the value is not an
	 * image) yields an empty string, which makes callers fall back to a bundled
	 * logo instead of rendering a broken image on checkout.
	 *
	 * @return string Image URL, or '' when nothing usable is stored.
	 */
	protected function custom_logo_url() {
		$attachment_id = absint( $this->get_option( 'custom_logo' ) );

		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $attachment_id, 'full' );

		return $url ? (string) $url : '';
	}

	/**
	 * Render the Custom Logo Image field.
	 *
	 * A media-library image picker: the stored value is an attachment id, and the
	 * screen shows the image that id resolves to. There is no free-text URL, so
	 * the logo used at checkout is always an image the merchant uploaded to this
	 * store.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_chip_custom_logo_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$defaults  = array(
			'title'             => '',
			'disabled'          => false,
			'class'             => '',
			'css'               => '',
			'placeholder'       => '',
			'desc_tip'          => false,
			'description'       => '',
			'custom_attributes' => array(),
		);

		$data     = wp_parse_args( $data, $defaults );
		$image_id = absint( $this->get_option( $key ) );
		$image    = $this->custom_logo_url();
		$state    = '' !== $image ? '' : ' hidden';

		ob_start();
		?>
	<tr valign="top">
		<th scope="row" class="titledesc">
			<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?> <?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_tooltip_html() escapes its own output. ?></label>
		</th>
		<td class="forminp">
			<fieldset class="chip-custom-logo">
				<legend class="screen-reader-text"><span><?php echo wp_kses_post( $data['title'] ); ?></span></legend>
				<input class="chip-custom-logo__value <?php echo esc_attr( $data['class'] ); ?>" type="hidden" name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" value="<?php echo esc_attr( $image_id > 0 ? (string) $image_id : '' ); ?>" <?php echo $this->get_custom_attribute_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_custom_attribute_html() escapes each attribute. ?> />
				<p class="chip-custom-logo__row" style="margin: 0 0 8px;">
					<button type="button" class="button chip-custom-logo__upload"<?php disabled( $data['disabled'], true ); ?>><?php esc_html_e( 'Choose image', 'chip-for-woocommerce' ); ?></button>
					<button type="button" class="button-link button-link-delete chip-custom-logo__remove"<?php echo esc_attr( $state ); ?>><?php esc_html_e( 'Remove', 'chip-for-woocommerce' ); ?></button>
				</p>
				<p class="chip-custom-logo__preview" style="margin: 0 0 8px; padding: 15px; background: #f8f8f8; border: 1px solid #ddd; border-radius: 4px; text-align: center; min-height: 60px;">
					<img class="chip-custom-logo__img" src="<?php echo esc_url( $image ); ?>" alt="" style="height: 50px; width: auto; max-width: 100%;"<?php echo esc_attr( $state ); ?> />
					<span class="chip-custom-logo__empty"<?php echo esc_attr( '' !== $image ? ' hidden' : '' ); ?>><?php esc_html_e( 'No image chosen yet.', 'chip-for-woocommerce' ); ?></span>
				</p>
				<?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_description_html() sanitizes the description with wp_kses_post(). ?>
			</fieldset>
		</td>
	</tr>
		<?php

		return ob_get_clean();
	}

	/**
	 * Whether the gateway should render the unified dropdown in classic checkout.
	 *
	 * True when at least one dropdown-eligible method (FPX, Razer, or DuitNow QR)
	 * is in the whitelist and bypass_chip is enabled.
	 *
	 * @return bool
	 */
	private function has_unified_dropdown(): bool {
		if ( 'yes' !== $this->bypass_chip ) {
			return false;
		}
		$dropdown_methods = array( 'fpx', 'fpx_b2b1', 'razer_atome', 'razer_grabpay', 'razer_maybankqr', 'razer_shopeepay', 'shopee_pay', 'razer_tng', 'duitnow_qr', 'dnqr', 'crypto_coin', 'mpgs_google_pay', 'mpgs_apple_pay' );
		return count( array_intersect( $this->payment_method_whitelist, $dropdown_methods ) ) > 0;
	}

	/**
	 * Whether the unified dropdown actually renders in the current context.
	 *
	 * The dropdown is skipped on the add-payment-method page and on
	 * subscription payment-method changes, where a method picker does not
	 * make sense. validate_fields() and payment_fields() both consult this
	 * so the required-field validation is only enforced when the dropdown
	 * is present. (On order-pay the dropdown still renders, but the 'card'
	 * option is excluded there because the card form is not available.)
	 *
	 * @return bool
	 */
	private function should_render_unified_dropdown(): bool {
		if ( ! $this->has_unified_dropdown() ) {
			return false;
		}
		if ( is_add_payment_method_page() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page context check.
		if ( isset( $_GET['change_payment_method'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Render the unified payment-method picker.
	 *
	 * Emits a single <select name="chip_payment_method"> whose values are
	 * tag-encoded (e.g. 'fpx:MB2U0227', 'dnqr', 'card'). The 'card' option
	 * is omitted on order-pay, where the card form is not rendered.
	 *
	 * When the merchant has a DuitNow QR-only whitelist (e.g. Gateway 6),
	 * a dropdown with a single option adds friction and invites support
	 * tickets; a hidden pre-selected input keeps the previous zero-click
	 * behavior while still feeding validate_fields()/bypass_chip().
	 *
	 * @return void
	 */
	private function render_unified_dropdown() {
		$unified = $this->list_unified_payment_methods();
		// list_unified_payment_methods() calls list_fpx_banks()/list_fpx_b2b1_banks(),
		// which populate the unavailable-bank properties. register_script() ran
		// earlier (on init) and localized empty unavailable lists, so re-localize
		// now that the offline banks are known.
		$this->localize_unified_dropdown();
		if ( 1 === count( $unified ) ) {
			$value = (string) array_key_first( $unified );
			// Single-method whitelists (DuitNow QR-only, Crypto-only) keep
			// the zero-click UX: a hidden pre-selected input instead of a
			// dropdown with a single option.
			echo '<input type="hidden" name="' . esc_attr( $this->chip_payment_method_field() ) . '" value="' . esc_attr( $value ) . '" />';
			return;
		}
		wp_enqueue_script( "wc-{$this->id}-unified-dropdown" );
		$options = array( '' => __( 'Choose a payment method', 'chip-for-woocommerce' ) );
		foreach ( $unified as $value => $label ) {
			$options[ $value ] = $label;
		}
		woocommerce_form_field(
			$this->chip_payment_method_field(),
			array(
				'type'     => 'select',
				'class'    => array( 'chip-unified-payment-method' ),
				'label'    => __( 'Payment Method', 'chip-for-woocommerce' ),
				'options'  => $options,
				'required' => true,
			)
		);
	}

	/**
	 * The POST field name for this gateway's unified dropdown selection.
	 *
	 * Scoped per gateway ID so that on order-pay (and any page rendering
	 * multiple CHIP gateway clones in one form) each gateway's <select> or
	 * hidden input submits a distinct key. A shared 'chip_payment_method'
	 * name collides — PHP keeps the last field in DOM order, so a
	 * DuitNow QR-only clone's hidden 'dnqr' input would clobber another
	 * gateway's FPX selection.
	 *
	 * @return string
	 */
	private function chip_payment_method_field() {
		return 'chip_payment_method_' . $this->id;
	}

	/**
	 * Read the posted dropdown selection for this gateway.
	 *
	 * Prefers the gateway-scoped field (classic checkout/order-pay submit
	 * 'chip_payment_method_<id>'), then the scoped hidden mirror field, then
	 * falls back to the unscoped 'chip_payment_method' key that the Blocks
	 * checkout submits via payment_data (Legacy.php swaps payment_data into
	 * $_POST, so the unscoped key is what blocks uses).
	 *
	 * @return string
	 */
	private function get_posted_payment_method() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by WooCommerce checkout.
		$scoped        = $this->chip_payment_method_field();
		$scoped_hidden = $scoped . '_hidden';
		foreach ( array( $scoped, $scoped_hidden, 'chip_payment_method' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && ! empty( $_POST[ $key ] ) ) {
				return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return '';
	}

	/**
	 * Output payment fields on checkout.
	 *
	 * @return void
	 */
	public function payment_fields() {
		if ( has_action( 'wc_' . $this->id . '_payment_fields' ) || has_action( 'chip_' . $this->id . '_payment_fields' ) ) {
			if ( has_action( 'wc_' . $this->id . '_payment_fields' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
				_deprecated_hook( 'wc_' . $this->id . '_payment_fields', '2.0.0', 'chip_' . $this->id . '_payment_fields' );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
				do_action( 'wc_' . $this->id . '_payment_fields', $this );
			}
			do_action( 'chip_' . $this->id . '_payment_fields', $this );
		} elseif ( $this->supports( 'tokenization' ) && is_checkout() ) {
			$description = $this->get_description();
			if ( ! empty( $description ) ) {
				echo wp_kses_post( wpautop( wptexturize( $description ) ) );
			}
			$this->tokenization_script();
			$this->saved_payment_methods();

			// The unified dropdown is skipped on add-payment-method and
			// change-payment-method pages; render it here so mixed
			// whitelists keep working even when tokenization is enabled.
			if ( $this->should_render_unified_dropdown() ) {
				$this->render_unified_dropdown();
			}

			// Note: selectWoo initialization, bank/e-wallet logos, and
			// offline-bank disabling for the unified dropdown are handled
			// in includes/js/chip-unified-dropdown.js.

		} else {
			parent::payment_fields();

			if ( 'yes' === $this->bypass_chip && $this->should_render_unified_dropdown() ) {
				$this->render_unified_dropdown();
			}

			// Note: selectWoo initialization, bank/e-wallet logos, and
			// offline-bank disabling for the unified dropdown are handled
			// in includes/js/chip-unified-dropdown.js.
			// Note: wc_gateway_chip_5 requires no additional fields.
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verification handled by WooCommerce checkout.
		if ( ! is_wc_endpoint_url( 'order-pay' ) && ! is_add_payment_method_page() && is_array( $this->payment_method_whitelist ) && count( $this->payment_method_whitelist ) >= 2 && 'yes' === $this->bypass_chip && ! isset( $_GET['change_payment_method'] ) ) {
			foreach ( $this->payment_method_whitelist as $pm ) {
				if ( in_array( $pm, array( 'visa', 'mastercard', 'maestro' ), true ) ) {
					wp_enqueue_script( "wc-{$this->id}-direct-post" );
					$this->form();
					break;
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// In mixed mode (card + redirect methods) the card form renders
		// alongside the unified dropdown. WooCommerce's checkout.js flags any
		// visible empty required field, so the card fields must be hidden
		// unless the customer actually selected Card. Also hide them for
		// saved-token charges, which never use the card form.
		//
		// Scoped to $this->id because several CHIP gateway clones can be
		// active at once and the last wp_localize_script() call wins for the
		// global 'gateway_option' — relying on that global made us toggle a
		// different clone's card form. A card-only whitelist renders no
		// unified dropdown, so this block (and the toggle) never applies
		// there: the card form simply stays visible.
		if ( $this->should_render_unified_dropdown() ) {
			$card_in_whitelist = count( array_intersect( $this->payment_method_whitelist, array( 'visa', 'mastercard', 'maestro' ) ) ) > 0;
			?>
			<script type="text/javascript">
				jQuery( function( $ ) {
					var gatewayId = '<?php echo esc_attr( $this->id ); ?>';
					var pmField = 'chip_payment_method_' + gatewayId;
					var cardInWhitelist = <?php echo $card_in_whitelist ? 'true' : 'false'; ?>;
					var syncCardFormVisibility = function() {
						var $box = $( 'li.payment_method_' + gatewayId );
						if ( $box.length === 0 ) {
							return;
						}
						var $unified  = $box.find( 'select[name="' + pmField + '"]' );
						var $wrapper  = $unified.closest( '.chip-unified-payment-method' );
						var $cardForm = $box.find( '#wc-' + gatewayId + '-cc-form' );
						// The "Save to account" checkbox is rendered by WC's
						// save_payment_method_checkbox() OUTSIDE the card-form
						// fieldset (a sibling <p class="...-saveNew">), so toggling
						// $cardForm alone would leave it visible before Card is
						// selected. Toggle it with the same visibility rule.
						var $saveNew  = $box.find( '.woocommerce-SavedPaymentMethods-saveNew' );
						// A saved token charge never uses the dropdown or the
						// card form: hide both. Only when the customer picks
						// "new" (or there are no saved tokens) does the
						// dropdown show.
						var $checked  = $box.find( 'input.woocommerce-SavedPaymentMethods-tokenInput:checked' );
						var savedTokenChosen = $checked.length > 0 && $checked.val() !== 'new';
						if ( $wrapper.length ) {
							$wrapper.toggle( ! savedTokenChosen );
						}
						var cardVisible = ! savedTokenChosen && cardInWhitelist && $unified.length && $unified.val() === 'card';
						if ( $cardForm.length ) {
							// The card form only shows for a new (non-saved)
							// charge when 'card' is actually selected in the
							// dropdown AND card is in this gateway's whitelist.
							$cardForm.toggle( cardVisible );
						}
						if ( $saveNew.length ) {
							$saveNew.toggle( cardVisible );
						}
					};
					$( document.body ).on( 'change', 'input.woocommerce-SavedPaymentMethods-tokenInput, select[name="' + pmField + '"]', syncCardFormVisibility );
					$( document.body ).on( 'updated_checkout', syncCardFormVisibility );
					syncCardFormVisibility();
				} );
			</script>
			<?php
		}
	}

	/**
	 * Get current language code.
	 *
	 * Currently, CHIP only supports English ('en'). When CHIP adds support for
	 * more languages, uncomment the code below to enable automatic language
	 * detection based on WordPress locale or WPML.
	 *
	 * @return string ISO 639-1 language code.
	 */
	public function get_language() {
		// TODO: Uncomment the code below when CHIP supports more languages.
		return 'en';

		/*
		 * Multi-language support (disabled - CHIP only supports 'en' currently).
		 *
		 * if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
		 *     $language = ICL_LANGUAGE_CODE;
		 * } else {
		 *     // Get WordPress locale (e.g., 'en_US', 'ms_MY') and extract ISO 639-1 two-letter code.
		 *     $locale   = get_locale();
		 *     $language = substr( $locale, 0, 2 );
		 * }
		 *
		 * // Filters the language code used for the CHIP payment page.
		 * // The language code should be a valid ISO 639-1 two-letter code.
		 * // @see https://en.wikipedia.org/wiki/List_of_ISO_639_language_codes
		 * return apply_filters( 'chip_payment_page_language', $language, $this );
		 */
	}

	/**
	 * Validate payment fields.
	 *
	 * @return bool
	 * @throws \Exception When the unified dropdown is rendered and the customer
	 *                   did not select a payment method.
	 */
	public function validate_fields() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by WooCommerce checkout.
		// Only enforce the required dropdown when it is actually rendered:
		// it is skipped on add-payment-method and change-payment-method
		// pages, where POSTing chip_payment_method would fail validation.
		// A saved-token charge never uses the dropdown either (Blocks
		// submits only the token key in payment_data), so skip it there too.
		$token_key            = 'wc-' . $this->id . '-payment-token';
		$saved_token_selected = ( isset( $_POST[ $token_key ] ) && ! empty( $_POST[ $token_key ] ) && 'new' !== $_POST[ $token_key ] )
			|| ( isset( $_POST['token'] ) && ! empty( $_POST['token'] ) && 'new' !== $_POST['token'] );
		$has_method           = ! empty( $this->get_posted_payment_method() );
		if ( $this->should_render_unified_dropdown() && ! $saved_token_selected && ! $has_method ) {
			throw new \Exception( esc_html__( 'Please choose a payment method.', 'chip-for-woocommerce' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// Card form validation is handled client-side by direct-post.js (existing).
		return true;
	}

	/**
	 * Process the payment for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		if ( has_action( 'wc_' . $this->id . '_before_process_payment' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_before_process_payment', '2.0.0', 'chip_' . $this->id . '_before_process_payment' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_before_process_payment', $order_id, $this );
		}
		do_action( 'chip_' . $this->id . '_before_process_payment', $order_id, $this );

		// Start of logic for subscription_payment_method_change_customer supports.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only flow selector, sanitized with absint below.
		if ( isset( $_GET['change_payment_method'] ) ) {
			$subscription_id = absint( $_GET['change_payment_method'] );
			if ( $subscription_id > 0 && function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $subscription_id ) ) {
				// The subscription id comes from the query string and the order
				// being paid is a different object, so the customer has to be
				// allowed to change that subscription's payment method.
				if ( ! current_user_can( 'edit_shop_subscription_payment_method', $subscription_id ) ) {
					wc_add_notice( __( 'You are not allowed to change the payment method of this subscription.', 'chip-for-woocommerce' ), 'error' );
					$this->api()->log_error( 'payment method change refused, the current user may not edit subscription ' . $subscription_id );

					return array( 'result' => 'failure' );
				}

				return $this->process_payment_method_change( $subscription_id );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		// End of logic for subscription_payment_method_change_customer supports.

		$order   = new WC_Order( $order_id );
		$user_id = $order->get_user_id();

		$token_id = '';

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by WooCommerce checkout.
		$payment_token_key   = "wc-{$this->id}-payment-token";
		$payment_token_value = isset( $_POST[ $payment_token_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $payment_token_key ] ) ) : '';

		if ( ! empty( $payment_token_value ) && 'new' !== $payment_token_value ) {
			$token_id = wc_clean( $payment_token_value );
			$token    = WC_Payment_Tokens::get( $token_id );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			if ( ! $token ) {
				// The saved card no longer exists (removed in another tab, or a
				// stale id). Fall back to the CHIP payment page: charging with
				// a null token was a fatal error, and the order is still payable.
				//
				// Clear the posted id as well. bypass_chip() and the card-only
				// handling read the POST key directly, so a stale key left
				// behind would make one part of the flow treat this request as
				// a saved-card charge and another as a new card.
				$token_id = '';
				unset( $_POST[ $payment_token_key ], $_POST['token'] );

				// The dropdown says "card" next to a saved card. Left in place,
				// the card-only narrowing below would treat this as a card
				// selection and the gateway would hand back a direct_post_url
				// for a form the customer never filled. Clear the selection so
				// the payer lands on the CHIP payment page instead.
				unset(
					$_POST[ $this->chip_payment_method_field() ],
					$_POST[ $this->chip_payment_method_field() . '_hidden' ],
					$_POST['chip_payment_method']
				);

				wc_add_notice( __( 'The saved card is no longer available. Please choose another payment method.', 'chip-for-woocommerce' ), 'notice' );
			} elseif ( ! $this->token_belongs_to_customer( $token, $user_id ) ) {
				wc_add_notice( __( 'The saved card selected cannot be used for this payment method. Please choose another card or add a new card.', 'chip-for-woocommerce' ), 'error' );
				return array( 'result' => 'failure' );
			} elseif ( $token->get_gateway_id() !== $this->id ) {
				// A token issued by another gateway instance (another CHIP clone
				// or another payment plugin) is not a CHIP recurring token.
				wc_add_notice( __( 'The saved card selected cannot be used for this payment method. Please choose another card or add a new card.', 'chip-for-woocommerce' ), 'error' );
				return array( 'result' => 'failure' );
			} else {
				$this->add_payment_token( $order->get_id(), $token );
			}
		}

		// Note: additional charges are applied at the cart level via
		// add_checkout_fee() and copied to the order by WooCommerce's
		// create_order_fee_lines(). Calling add_item_order_fee() here would
		// double-count the fee. It is only needed for renewals (auto_charge),
		// which do not go through the cart.

		$callback_url = add_query_arg( array( 'id' => $order_id ), WC()->api_request_url( $this->id ) );
		if ( defined( 'CHIP_WOOCOMMERCE_OLD_URL_SCHEME' ) && CHIP_WOOCOMMERCE_OLD_URL_SCHEME === true ) {
			$callback_url = home_url( '/?wc-api=' . get_class( $this ) . '&id=' . $order_id );
		}

		$due_timestamp = $this->get_due_timestamp();

		$browser_return_url = add_query_arg( 'key', $order->get_order_key(), $callback_url );

		$params = array(
			'success_callback' => $callback_url,
			'success_redirect' => $browser_return_url,
			'failure_redirect' => $browser_return_url,
			'cancel_redirect'  => $browser_return_url,
			'force_recurring'  => false,
			'send_receipt'     => false,
			'creator_agent'    => 'WooCommerce: ' . CHIP_WOOCOMMERCE_MODULE_VERSION,
			'reference'        => $order->get_id(),
			'platform'         => 'woocommerce',
			'purchase'         => array(
				'total_override' => (int) round( $order->get_total() * 100 ),
				'due_strict'     => 'yes' === $this->due_strict,
				'timezone'       => $this->purchase_time_zone,
				'currency'       => $order->get_currency(),
				'language'       => $this->get_language(),
				'products'       => array(),
			),
			'brand_id'         => $this->brand_id,
			'client'           => array(
				'email'                   => $order->get_billing_email(),
				'phone'                   => substr( $order->get_billing_phone(), 0, 32 ),
				'full_name'               => $this->filter_customer_full_name( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ),
				'street_address'          => substr( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2(), 0, 128 ),
				'country'                 => substr( $order->get_billing_country(), 0, 2 ),
				'city'                    => substr( $order->get_billing_city(), 0, 128 ),
				'zip_code'                => substr( $order->get_billing_postcode(), 0, 32 ),
				'state'                   => substr( $order->get_billing_state(), 0, 128 ),
				'shipping_street_address' => substr( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2(), 0, 128 ),
				'shipping_country'        => substr( $order->get_shipping_country(), 0, 2 ),
				'shipping_city'           => substr( $order->get_shipping_city(), 0, 128 ),
				'shipping_zip_code'       => substr( $order->get_shipping_postcode(), 0, 32 ),
				'shipping_state'          => substr( $order->get_shipping_state(), 0, 128 ),
			),
		);

		$items = $order->get_items();

		if ( is_countable( $items ) && count( $items ) > 100 ) {
			$params['purchase']['products'] = array(
				array(
					'name'  => 'Order #' . $order->get_id(),
					'price' => round( $order->get_total() * 100 ),
				),
			);
		} else {
			$use_total_override = false;
			foreach ( $items as $item ) {
				$price = round( $item->get_total() * 100 );
				$qty   = $item->get_quantity();

				if ( $price < 0 ) {
					$price = 0;
				}

				$qty_safe   = ( is_numeric( $qty ) && $qty > 0 ) ? (float) $qty : 1;
				$unit_price = (int) round( $price / $qty_safe );
				$qty_int    = max( 1, (int) $qty );

				if ( 0 === $unit_price ) {
					$use_total_override = true;
					break;
				}

				$params['purchase']['products'][] = array(
					'name'     => substr( $item->get_name(), 0, 256 ),
					'price'    => $unit_price,
					'quantity' => $qty_int,
				);
			}

			if ( $use_total_override ) {
				$params['purchase']['products'] = array(
					array(
						'name'  => 'Order #' . $order->get_id(),
						'price' => (int) round( $order->get_total() * 100 ),
					),
				);
			}
		}

		/**
		 * Ensure product is not empty as some WooCommerce installation doesn't have any product
		 */

		if ( empty( $params['purchase']['products'] ) ) {
			$params['purchase']['products'] = array(
				array(
					'name'  => 'Product',
					'price' => round( $order->get_total() * 100 ),
				),
			);
		}

		// Only set 'due' if a valid timestamp is returned.
		if ( null !== $due_timestamp ) {
			$params['due'] = $due_timestamp;
		}

		foreach ( $params['client'] as $key => $value ) {
			if ( empty( $value ) ) {
				unset( $params['client'][ $key ] );
			}
		}

		$chip = $this->api();

		if ( is_array( $this->payment_method_whitelist ) && ! empty( $this->payment_method_whitelist ) ) {
			$woocommerce_currency               = $order->get_currency();
			$order_total                        = $order->get_total();
			$amount                             = (int) round( $order_total * 100 ); // sen.
			$params['payment_method_whitelist'] = $this->resolve_payment_method_groups(
				$this->payment_method_whitelist,
				$woocommerce_currency,
				$amount
			);
		}

		// Set skip_capture for authorize (delayed capture) payment action.
		if ( 'authorize' === $this->payment_action && $this->is_card_only_whitelist() ) {
			$params['skip_capture'] = true;
		}

		// Note: When customer ticks "save card" checkbox, remember_card parameter is
		// passed via direct-post.js instead of setting force_recurring here.

		if ( function_exists( 'wcs_order_contains_subscription' ) ) {
			if ( $this->supports( 'tokenization' ) && wcs_order_contains_subscription( $order ) ) {
				$params['payment_method_whitelist'] = $this->get_payment_method_for_recurring();

				// Only set force_recurring if Accept Manual Renewals is not enabled.
				// If Accept Manual Renewals is enabled, payments should be processed manually.
				$accept_manual_renewals = get_option( 'woocommerce_subscriptions_accept_manual_renewals', 'no' );
				if ( 'yes' !== $accept_manual_renewals ) {
					$params['force_recurring'] = true;
				}

				if ( 0 === $params['purchase']['total_override'] ) {
					$params['skip_capture'] = true;
				}
			}
		}

		if ( 'https' === $this->system_url_scheme ) {
			$params['success_callback'] = preg_replace( '/^http:/i', 'https:', $params['success_callback'] );
		}

		if ( 'yes' === $this->disable_callback ) {
			unset( $params['success_callback'] );
		}

		if ( 'yes' === $this->disable_redirect ) {
			unset( $params['success_redirect'] );
		}

		// Narrow to card-only when the customer selected Card in the unified
		// dropdown. The gateway only exposes direct_post_url for card-only
		// payments; without this the card form data would be discarded and
		// the customer redirected to the CHIP payment page. A saved-token
		// charge never posts card data, so the narrowing is skipped there
		// (the payment keeps its redirect URL). On order-pay the card form
		// is not rendered and direct-post is unsupported, so the narrowing
		// is skipped too — the customer is redirected to the CHIP payment
		// page with ?preferred=card instead.
		if ( $this->bypass_chip_is_card_selection() && empty( $token_id ) && isset( $params['payment_method_whitelist'] ) && ! is_wc_endpoint_url( 'order-pay' ) ) {
			$params['payment_method_whitelist'] = $this->card_only_whitelist( $params['payment_method_whitelist'] );
		}

		if ( ! empty( $order->get_customer_note() ) ) {
			$params['purchase']['notes'] = substr( $order->get_customer_note(), 0, 10000 );
		}

		if ( ( ! isset( $params['client']['email'] ) || empty( $params['client']['email'] ) ) ) {
			$params['client']['email'] = $this->email_fallback;
		}

		// A Buy Now Pay Later purchase carries the buyer's full name and mobile
		// number to the provider, and the provider requires both. Ask the CHIP
		// payment page to collect whichever of the two this order leaves empty,
		// so the payer supplies their mobile number instead of the purchase
		// being created without it. Scoped to BNPL on purpose: a non-empty
		// request_client_details makes CHIP return a null direct_post_url, which
		// breaks the card direct-post flow.
		$request_client_details = $this->request_client_details_for_bnpl( $order );
		if ( ! empty( $request_client_details ) ) {
			// This is a Purchase field, not a top-level one: sent at the root
			// the API ignores it silently and the purchase is created without
			// ever asking the payer for their mobile number.
			$params['purchase']['request_client_details'] = $request_client_details;
		}

		// Start of logic for WooCommerce Pre-orders.
		if ( $this->order_contains_pre_order( $order ) && $this->order_requires_payment_tokenization( $order ) ) {

			// WooCommerce Pre-orders only accept 1 single item in cart.
			foreach ( $order->get_items() as $item_id => $item ) {
				$product = $item->get_product();
			}

			$params['purchase']['total_override'] = (int) round( absint( WC_Pre_Orders_Product::get_pre_order_fee( $product ) ) * 100 );

			if ( ! empty( $token_id ) && 0 === $params['purchase']['total_override'] ) {

				WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );

				return array(
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				);
			}

			$params['force_recurring'] = true;

			if ( $params['purchase']['total_override'] > 0 && 'authorize' !== $this->payment_action ) {
				$params['skip_capture'] = false;
			} else {
				$params['skip_capture'] = true;
			}
		}
		// End of logic for WooCommerce Pre-orders.

		// Filter payment_method_whitelist when force_recurring is true.
		// Only visa, mastercard, and maestro are allowed for recurring payments.
		if ( isset( $params['force_recurring'] ) && true === $params['force_recurring'] ) {
			if ( isset( $params['payment_method_whitelist'] ) && is_array( $params['payment_method_whitelist'] ) ) {
				$allowed_recurring_methods          = array( 'visa', 'mastercard', 'maestro' );
				$params['payment_method_whitelist'] = array_values( array_intersect( $params['payment_method_whitelist'], $allowed_recurring_methods ) );
				// If no valid methods remain, set default to visa, mastercard, and maestro.
				if ( empty( $params['payment_method_whitelist'] ) ) {
					$params['payment_method_whitelist'] = array( 'visa', 'mastercard', 'maestro' );
				}
			} elseif ( ! isset( $params['payment_method_whitelist'] ) ) {
				// If payment_method_whitelist is not set, set default for recurring.
				$params['payment_method_whitelist'] = array( 'visa', 'mastercard', 'maestro' );
			}
		}

		if ( has_filter( 'wc_' . $this->id . '_purchase_params' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_purchase_params', '2.0.0', 'chip_' . $this->id . '_purchase_params' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$params = apply_filters( 'wc_' . $this->id . '_purchase_params', $params, $this );
		}
		$params = apply_filters( 'chip_' . $this->id . '_purchase_params', $params, $this );

		$params  = $this->with_single_attempt( $params );
		$payment = $chip->create_payment( $params );

		if ( ! is_array( $payment ) || ! array_key_exists( 'id', $payment ) ) {
			if ( is_array( $payment ) && array_key_exists( '__all__', $payment ) ) {
				foreach ( $payment['__all__'] as $all_error ) {
					wc_add_notice( $all_error['message'], 'error' );
					wc_add_notice( 'Brand ID: ' . $params['brand_id'], 'error' );
					wc_add_notice( 'Payment Method: ' . implode( ', ', $params['payment_method_whitelist'] ), 'error' );
					wc_add_notice( 'Amount: ' . $params['purchase']['currency'] . ' ' . number_format( $params['purchase']['total_override'] / 100, 2 ), 'error' );
				}
			} else {
				wc_add_notice( $this->describe_payment_error( $payment ), 'error' );
			}
			$this->log_order_info( 'create payment failed. message: ' . wc_print_r( $payment, true ), $order );
			return array(
				'result' => 'failure',
			);
		}

		if ( 'yes' === $this->enable_auto_clear_cart ) {
			WC()->cart->empty_cart();
		}

		$this->log_order_info( 'got checkout url, redirecting. Purchase ID: ' . $payment['id'], $order );

		$payment_requery_status = 'due';

		if ( ! empty( $token_id ) ) {

			$charge_payment = $chip->charge_payment( $payment['id'], array( 'recurring_token' => $token->get_token() ) );
			/* translators: %1$s: Payment token ID */
			$order->add_order_note( sprintf( __( 'Token ID: %1$s', 'chip-for-woocommerce' ), $this->mask_payment_token( $token->get_token() ) ) );

			$get_payment            = $chip->get_payment( $payment['id'] );
			$payment_requery_status = $get_payment['status'];
		}

		$order->add_order_note(
			/* translators: %1$s: CHIP Purchase ID */
			sprintf( __( 'Payment attempt with CHIP. Purchase ID: %1$s', 'chip-for-woocommerce' ), $payment['id'] )
		);

		$this->store_purchase_meta( $order, $payment );
		$order->save();

		if ( has_action( 'wc_' . $this->id . '_chip_purchase' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_chip_purchase', '2.0.0', 'chip_' . $this->id . '_chip_purchase' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_chip_purchase', $payment, $order->get_id() );
		}
		do_action( 'chip_' . $this->id . '_chip_purchase', $payment, $order->get_id() );

		if ( 'paid' !== $payment_requery_status ) {
			$this->schedule_requery( $payment['id'], $order_id );
		}

		$redirect_url    = $payment['checkout_url'];
		$direct_post_url = '';

		if ( is_array( $payment['payment_method_whitelist'] ) && ! empty( $payment['payment_method_whitelist'] ) ) {
			foreach ( $payment['payment_method_whitelist'] as $pm ) {
				if ( ! in_array( $pm, array( 'visa', 'mastercard', 'maestro', 'mpgs_google_pay', 'mpgs_apple_pay' ), true ) ) {
					$redirect_url = $payment['checkout_url'];
					break;
				}

				$redirect_url    = $payment['direct_post_url'];
				$direct_post_url = $payment['direct_post_url'];
			}
		}

		// Store direct_post_url for blocks checkout (only for new card, not saved tokens).
		// Use static property to persist across different gateway instances.
		// When using a saved token, payment is charged directly - no redirect needed.
		if ( ! empty( $direct_post_url ) && 'yes' === $this->bypass_chip && empty( $token_id ) ) {
			self::$direct_post_urls[ $this->id ] = $direct_post_url;
		}

		if ( has_action( 'wc_' . $this->id . '_after_process_payment' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_after_process_payment', '2.0.0', 'chip_' . $this->id . '_after_process_payment' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_after_process_payment', $order_id, $this );
		}
		do_action( 'chip_' . $this->id . '_after_process_payment', $order_id, $this );

		return array(
			'result'   => 'success',
			'redirect' => esc_url_raw( $this->bypass_chip( $redirect_url, $payment ) ),
			'messages' => '<div class="woocommerce-info chip-checkout-message"><a href="' . esc_url_raw( $this->bypass_chip( $redirect_url, $payment ) ) . '">' . __( 'Click here to pay', 'chip-for-woocommerce' ) . '</a></div>',
		);
	}

	/**
	 * Get due timestamp for payment.
	 *
	 * Returns null if due_strict_timing is empty (disabled).
	 *
	 * @return int|null Due timestamp or null if disabled.
	 */
	public function get_due_timestamp() {
		// If due_strict_timing is empty, return null to disable the due parameter.
		if ( '' === $this->due_strict_timing || null === $this->due_strict_timing ) {
			return null;
		}

		$due_strict_timing = absint( $this->due_strict_timing );
		if ( 0 === $due_strict_timing ) {
			return null;
		}

		return time() + ( $due_strict_timing * 60 );
	}

	/**
	 * Check if order can be refunded.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public function can_refund_order( $order ) {
		$has_api_creds    = $this->enabled && $this->secret_key && $this->brand_id;
		$can_refund_order = $order && $order->get_transaction_id() && $has_api_creds;

		if ( has_filter( 'wc_' . $this->id . '_can_refund_order' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_can_refund_order', '2.0.0', 'chip_' . $this->id . '_can_refund_order' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$can_refund_order = apply_filters( 'wc_' . $this->id . '_can_refund_order', $can_refund_order, $order, $this );
		}
		return apply_filters( 'chip_' . $this->id . '_can_refund_order', $can_refund_order, $order, $this );
	}

	/**
	 * Process a refund.
	 *
	 * @param int    $order_id Order ID.
	 * @param float  $amount   Refund amount.
	 * @param string $reason   Refund reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		if ( ! $this->can_refund_order( $order ) ) {
			$this->log_order_info( 'cannot refund order', $order );
			return new WP_Error( 'error', __( 'Refund failed.', 'chip-for-woocommerce' ) );
		}

		$chip   = $this->api();
		$params = array( 'amount' => round( $amount * 100 ) );

		$result = $chip->refund_payment( $order->get_transaction_id(), $params );

		if ( is_wp_error( $result ) ) {
			$chip->log_error( 'refund request failed: ' . $result->get_error_message() . ': ' . $order->get_order_number() );

			return new WP_Error( 'chip_refund_failed', $result->get_error_message() );
		}

		// Chip_Woocommerce_API::call() returns null, not WP_Error, when the
		// request produced no readable body: a timeout, a connection failure or
		// a response that is not JSON. The refund may still have been executed,
		// so the order says so instead of reporting a completed refund.
		if ( ! is_array( $result ) ) {
			$order->add_order_note( __( 'Refund not confirmed: the payment gateway did not answer. Check the payment in the gateway before retrying.', 'chip-for-woocommerce' ) );
			$chip->log_error( 'refund not confirmed, no usable response: ' . $order->get_order_number() );

			return new WP_Error( 'chip_refund_unconfirmed', __( 'Refund not confirmed. The payment gateway did not answer; check the payment before retrying.', 'chip-for-woocommerce' ) );
		}

		if ( isset( $result['__all__'] ) ) {
			$error_details = $this->refund_error_details( $result['__all__'] );
			$chip->log_error( $error_details . ': ' . $order->get_order_number() );

			if ( '' === $error_details ) {
				$error_details = __( 'Refund failed.', 'chip-for-woocommerce' );
			}

			return new WP_Error( 'chip_refund_rejected', $error_details );
		}

		$this->log_order_info( 'refund result: ' . wc_print_r( $result, true ), $order );

		$status    = isset( $result['status'] ) && is_scalar( $result['status'] ) ? strtolower( (string) $result['status'] ) : '';
		$refund_id = isset( $result['id'] ) && is_scalar( $result['id'] ) ? (string) $result['id'] : '';

		switch ( $status ) {
			case 'success':
			case 'refunded':
				// The gateway answers with the refund Payment: amount and
				// currency describe the refund, not the purchase.
				$refunded_amount   = isset( $result['payment']['amount'] ) ? round( (float) $result['payment']['amount'] / 100, 2 ) : round( (float) $amount, 2 );
				$refunded_currency = isset( $result['payment']['currency'] ) ? (string) $result['payment']['currency'] : $order->get_currency();

				$order->add_order_note(
					/* translators: %1$s: Refund amount with currency, %2$s: Refund ID */
					sprintf( __( 'Refunded %1$s - Refund ID: %2$s', 'chip-for-woocommerce' ), $refunded_amount . ' ' . $refunded_currency, $refund_id )
				);

				return true;

			case 'pending_refund':
				// The gateway accepted the refund and is still settling it. Reporting
				// a failure here invites a second refund, so the note carries the
				// refund id and says not to retry.
				$order->add_order_note(
					/* translators: %s: Refund ID */
					sprintf( __( 'Refund pending at the gateway - Refund ID: %s. Do not retry this refund.', 'chip-for-woocommerce' ), $refund_id )
				);

				return true;
		}

		$chip->log_error( 'refund status ' . ( '' !== $status ? $status : 'unknown' ) . ': ' . $order->get_order_number() );
		$order->add_order_note(
			sprintf(
				/* translators: 1: status the gateway answered with, 2: Refund ID */
				__( 'Refund failed: the payment gateway answered with status "%1$s". Refund ID: %2$s', 'chip-for-woocommerce' ),
				'' !== $status ? $status : 'unknown',
				'' !== $refund_id ? $refund_id : __( 'none', 'chip-for-woocommerce' )
			)
		);

		return new WP_Error(
			'chip_refund_failed',
			sprintf(
				/* translators: %s: status the gateway answered with */
				__( 'Refund failed. The payment gateway answered with status "%s".', 'chip-for-woocommerce' ),
				'' !== $status ? $status : 'unknown'
			)
		);
	}

	/**
	 * Flatten the gateway's error payload into one line.
	 *
	 * The API answers validation problems with `__all__` holding entries shaped
	 * like `array( 'message' => '...' )`. Anything else in there is skipped
	 * rather than mapped, so a non-array payload cannot raise a warning while a
	 * refund is being reported.
	 *
	 * @param mixed $errors Error payload from the gateway.
	 * @return string Messages joined with '; ', or '' when none could be read.
	 */
	private function refund_error_details( $errors ) {
		if ( is_scalar( $errors ) ) {
			return (string) $errors;
		}

		if ( ! is_array( $errors ) ) {
			return '';
		}

		$messages = array();

		foreach ( $errors as $error ) {
			if ( is_array( $error ) && isset( $error['message'] ) && is_scalar( $error['message'] ) ) {
				$messages[] = (string) $error['message'];
				continue;
			}

			if ( is_scalar( $error ) ) {
				$messages[] = (string) $error;
			}
		}

		return implode( '; ', array_filter( $messages ) );
	}

	/**
	 * Get the public key from CHIP API.
	 *
	 * @return string
	 */
	public function get_public_key() {
		if ( empty( $this->public_key ) ) {
			$this->public_key = str_replace( '\n', "\n", $this->api()->public_key() );
			$this->update_option( 'public_key', $this->public_key );
		}

		return $this->public_key;
	}

	/**
	 * Process admin options and validate settings.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		parent::process_admin_options();
		$post = $this->get_post_data();

		$brand_id   = wc_clean( $post[ "woocommerce_{$this->id}_brand_id" ] );
		$secret_key = wc_clean( $post[ "woocommerce_{$this->id}_secret_key" ] );

		$chip = $this->api();
		$chip->set_key( $secret_key, $brand_id );
		$public_key = $chip->public_key();

		if ( is_array( $public_key ) ) {
			/* translators: %1$s: Error message */
			$this->add_error( sprintf( __( 'Configuration error: %1$s', 'chip-for-woocommerce' ), current( $public_key['__all__'] )['message'] ) );
			$this->update_option( 'public_key', '' );
			$this->update_option( 'available_recurring_payment_method', array() );
			$this->update_option( 'brand_id_valid', 'no' );
			return false;
		}

		$public_key = str_replace( '\n', "\n", $public_key );

		$woocommerce_currency = get_woocommerce_currency();
		if ( has_filter( 'wc_' . $this->id . '_purchase_currency' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_purchase_currency', '2.0.0', 'chip_' . $this->id . '_purchase_currency' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$woocommerce_currency = apply_filters( 'wc_' . $this->id . '_purchase_currency', $woocommerce_currency, $this );
		}
		$woocommerce_currency = apply_filters( 'chip_' . $this->id . '_purchase_currency', $woocommerce_currency, $this );

		$available_recurring_payment_method = array();

		$get_available_recurring_payment_method = $chip->payment_recurring_methods( $woocommerce_currency, $this->get_language(), 200 );

		if ( isset( $get_available_recurring_payment_method['available_payment_methods'] ) ) {
			foreach ( $get_available_recurring_payment_method['available_payment_methods'] as $apm ) {
				$available_recurring_payment_method[ $apm ] = ucwords( str_replace( '_', ' ', $apm ) );
			}
		}

		$this->update_option( 'public_key', $public_key );
		$this->update_option( 'available_recurring_payment_method', $available_recurring_payment_method );

		// Validate Brand ID based on payment_recurring_methods response.
		$brand_id_valid = isset( $get_available_recurring_payment_method['available_payment_methods'] );
		$this->update_option( 'brand_id_valid', $brand_id_valid ? 'yes' : 'no' );

		return true;
	}

	/**
	 * Auto charge for subscription renewals.
	 *
	 * @param float    $total_amount  Total amount to charge.
	 * @param WC_Order $renewal_order Renewal order object.
	 * @return void
	 */
	public function auto_charge( $total_amount, $renewal_order ) {

		if ( 'yes' === $this->enable_additional_charges ) {
			$this->add_item_order_fee( $renewal_order );
		}

		$renewal_order_id = $renewal_order->get_id();
		$tokens           = WC_Payment_Tokens::get_order_tokens( $renewal_order_id );
		if ( empty( $tokens ) ) {
			$renewal_order->update_status( 'failed' );
			$renewal_order->add_order_note( __( 'No card token available to charge.', 'chip-for-woocommerce' ) );
			return;
		}

		// Pick the card this order may be charged with: it has to come from
		// this gateway and belong to the order's customer. A token left on an
		// order by an older version — or copied in by an import — can belong to
		// a different customer, and charging it takes the money off their card.
		// Selecting here (before create_payment(), which needs no token) keeps
		// a refused charge from leaving an unused purchase on the order.
		$token       = null;
		$other_owner = false;
		foreach ( $tokens as $t ) {
			if ( $t->get_gateway_id() !== $this->id ) {
				continue;
			}
			if ( $this->token_belongs_to_customer( $t, $renewal_order->get_customer_id() ) ) {
				$token = $t;
				break;
			}
			$other_owner = true;
		}

		if ( ! $token || empty( $token->get_token() ) ) {
			$renewal_order->update_status( 'failed' );
			$renewal_order->add_order_note(
				$other_owner
					? __( 'Automatic charge skipped: the saved card belongs to a different customer.', 'chip-for-woocommerce' )
					: __( 'No card token matching this gateway is available to charge.', 'chip-for-woocommerce' )
			);
			return;
		}

		$callback_url = add_query_arg( array( 'id' => $renewal_order_id ), WC()->api_request_url( $this->id ) );
		if ( defined( 'CHIP_WOOCOMMERCE_OLD_URL_SCHEME' ) && CHIP_WOOCOMMERCE_OLD_URL_SCHEME === true ) {
			$callback_url = home_url( '/?wc-api=' . get_class( $this ) . '&id=' . $renewal_order_id );
		}

		$due_timestamp = $this->get_due_timestamp();

		$params = array(
			'success_callback' => $callback_url,
			'send_receipt'     => false,
			'creator_agent'    => 'WooCommerce: ' . CHIP_WOOCOMMERCE_MODULE_VERSION,
			'reference'        => $renewal_order_id,
			'platform'         => 'woocommerce_subscriptions',
			'brand_id'         => $this->brand_id,
			'client'           => array(
				'email'     => $renewal_order->get_billing_email(),
				'full_name' => $this->filter_customer_full_name( trim( $renewal_order->get_billing_first_name() . ' ' . $renewal_order->get_billing_last_name() ) ),
			),
			'purchase'         => array(
				'timezone'       => $this->purchase_time_zone,
				'currency'       => $renewal_order->get_currency(),
				'language'       => $this->get_language(),
				'due_strict'     => 'yes' === $this->due_strict,
				'total_override' => (int) round( $total_amount * 100 ),
				'products'       => array(),
			),
		);

		// Only set 'due' if a valid timestamp is returned.
		if ( null !== $due_timestamp ) {
			$params['due'] = $due_timestamp;
		}

		$items = $renewal_order->get_items();

		$use_total_override = false;
		foreach ( $items as $item ) {
			$price = round( $item->get_total() * 100 );
			$qty   = $item->get_quantity();

			if ( $price < 0 ) {
				$price = 0;
			}

			$qty_safe   = ( is_numeric( $qty ) && $qty > 0 ) ? (float) $qty : 1;
			$unit_price = (int) round( $price / $qty_safe );
			$qty_int    = max( 1, (int) $qty );

			if ( 0 === $unit_price ) {
				$use_total_override = true;
				break;
			}

			$params['purchase']['products'][] = array(
				'name'     => substr( $item->get_name(), 0, 256 ),
				'price'    => $unit_price,
				'quantity' => $qty_int,
			);
		}

		if ( $use_total_override ) {
			$params['purchase']['products'] = array(
				array(
					'name'  => 'Order #' . $renewal_order->get_id(),
					'price' => (int) round( $total_amount * 100 ),
				),
			);
		}

		if ( has_filter( 'wc_' . $this->id . '_purchase_params' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_purchase_params', '2.0.0', 'chip_' . $this->id . '_purchase_params' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$params = apply_filters( 'wc_' . $this->id . '_purchase_params', $params, $this );
		}
		$params = apply_filters( 'chip_' . $this->id . '_purchase_params', $params, $this );

		$chip    = $this->api();
		$params  = $this->with_single_attempt( $params );
		$payment = $chip->create_payment( $params );

		$this->store_purchase_meta( $renewal_order, $payment );
		$renewal_order->save();

		if ( has_action( 'wc_' . $this->id . '_chip_purchase' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_chip_purchase', '2.0.0', 'chip_' . $this->id . '_chip_purchase' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_chip_purchase', $payment, $renewal_order_id );
		}
		do_action( 'chip_' . $this->id . '_chip_purchase', $payment, $renewal_order_id );

		if ( ! $this->get_lock( $renewal_order_id ) ) {
			$renewal_order->update_status( 'failed' );
			$renewal_order->add_order_note( __( 'Automatic charge skipped: another request is processing this order.', 'chip-for-woocommerce' ) );
			return;
		}

		$charge_payment = $chip->charge_payment( $payment['id'], array( 'recurring_token' => $token->get_token() ) );

		if ( is_array( $charge_payment ) && array_key_exists( '__all__', $charge_payment ) ) {
			$renewal_order->update_status( 'failed' );
			$error_messages = array_map(
				function ( $error ) {
					return isset( $error['message'] ) ? $error['message'] : '';
				},
				$charge_payment['__all__']
			);
			$error_details  = implode( '; ', array_filter( $error_messages ) );
			/* translators: %1$s: Error message details */
			$renewal_order->add_order_note( sprintf( __( 'Automatic charge attempt failed. Details: %1$s', 'chip-for-woocommerce' ), $error_details ) );
		} elseif ( is_array( $charge_payment ) && 'paid' === $charge_payment['status'] ) {
			$this->payment_complete( $renewal_order, $charge_payment );
			/* translators: %s: Transaction ID */
			$renewal_order->add_order_note( sprintf( __( 'Payment Successful by tokenization. Transaction ID: %s', 'chip-for-woocommerce' ), $payment['id'] ) );
		} elseif ( is_array( $charge_payment ) && 'pending_charge' === $charge_payment['status'] ) {
			$renewal_order->update_status( OrderInternalStatus::ON_HOLD );
		} else {
			$renewal_order->update_status( 'failed' );
			$renewal_order->add_order_note( __( 'Automatic charge attempt failed.', 'chip-for-woocommerce' ) );
		}

		/* translators: %1$s: Payment token ID */
		$renewal_order->add_order_note( sprintf( __( 'Token ID: %1$s', 'chip-for-woocommerce' ), $this->mask_payment_token( $token->get_token() ) ) );

		$this->release_lock( $renewal_order_id );
	}

	/**
	 * Get database lock for order processing.
	 *
	 * Supports both MySQL (GET_LOCK) and PostgreSQL (pg_advisory_lock).
	 *
	 * @param int $order_id Order ID.
	 * @return bool True when the lock is held.
	 */
	public function get_lock( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );

		if ( $this->is_postgresql() ) {
			// PostgreSQL advisory lock using order_id as key.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT pg_advisory_lock(%d)', $order_id ) );
			return true;
		}

		// MySQL named lock with 15 second timeout. A timeout returns 0; the
		// caller must not change the order while another request holds it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 15)', 'chip_payment_' . $order_id ) );

		return '1' === (string) $result;
	}

	/**
	 * Release database lock for order processing.
	 *
	 * Supports both MySQL (RELEASE_LOCK) and PostgreSQL (pg_advisory_unlock).
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function release_lock( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );

		if ( $this->is_postgresql() ) {
			// PostgreSQL advisory unlock.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT pg_advisory_unlock(%d)', $order_id ) );
		} else {
			// MySQL release named lock.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'chip_payment_' . $order_id ) );
		}
	}

	/**
	 * Check if the database is PostgreSQL.
	 *
	 * @return bool True if PostgreSQL, false otherwise.
	 */
	private function is_postgresql() {
		global $wpdb;

		// Check if using PostgreSQL by examining the db_version or connection.
		if ( isset( $wpdb->is_mysql ) && false === $wpdb->is_mysql ) {
			return true;
		}

		// Alternative detection via SQL query.
		static $is_pgsql = null;

		if ( null === $is_pgsql ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$result   = $wpdb->get_var( 'SELECT VERSION()' );
			$is_pgsql = ( false !== stripos( $result, 'PostgreSQL' ) );
		}

		return $is_pgsql;
	}

	/**
	 * Mask a reusable payment token before writing it to an order note.
	 *
	 * Order notes are readable by roles that should not receive a token that
	 * can be charged again.
	 *
	 * @param string $token Token value.
	 * @return string
	 */
	protected function mask_payment_token( $token ) {
		$token  = (string) $token;
		$length = strlen( $token );

		if ( $length <= 4 ) {
			return '****';
		}

		return str_repeat( '*', $length - 4 ) . substr( $token, -4 );
	}

	/**
	 * Store recurring token for user.
	 *
	 * @param array $payment Payment data from CHIP.
	 * @param int   $user_id User ID.
	 * @return WC_Payment_Token_CC|false
	 */
	public function store_recurring_token( $payment, $user_id ) {
		if ( ! get_user_by( 'id', $user_id ) ) {
			return false;
		}

		$chip_token_ids = get_user_meta( $user_id, '_' . $this->id . '_client_token_ids', true );

		if ( is_string( $chip_token_ids ) ) {
			$chip_token_ids = array();
		}

		// A capture answer does not carry the token fields a checkout purchase
		// carries. Read them defensively and refuse to build a card token with
		// no card data instead of saving an empty one.
		$chip_tokenized_purchase_id = isset( $payment['id'] ) ? (string) $payment['id'] : '';

		if ( empty( $payment['is_recurring_token'] ) ) {
			$chip_tokenized_purchase_id = isset( $payment['recurring_token'] ) ? (string) $payment['recurring_token'] : '';
		}

		$extra = isset( $payment['transaction_data']['extra'] ) && is_array( $payment['transaction_data']['extra'] )
			? $payment['transaction_data']['extra']
			: array();

		if ( '' === $chip_tokenized_purchase_id || empty( $extra['masked_pan'] ) || empty( $extra['card_brand'] ) ) {
			$this->api()->log_info( 'recurring token not stored: the payment carries no card data.' );
			return false;
		}

		foreach ( $chip_token_ids as $purchase_id => $token_id ) {
			if ( $purchase_id === $chip_tokenized_purchase_id ) {
				$wc_payment_token = WC_Payment_Tokens::get( $token_id );
				if ( $wc_payment_token ) {
					return $wc_payment_token;
				}
			}
		}

		$token = new WC_Payment_Token_CC();
		$token->set_token( $chip_tokenized_purchase_id );
		$token->set_gateway_id( $this->id );
		$token->set_card_type( $extra['card_brand'] );
		$token->set_last4( substr( $extra['masked_pan'], -4 ) );
		$token->set_expiry_month( isset( $extra['expiry_month'] ) ? $extra['expiry_month'] : '' );
		$token->set_expiry_year( '20' . ( isset( $extra['expiry_year'] ) ? $extra['expiry_year'] : '' ) );
		$token->set_user_id( $user_id );

		/**
		 * Store optional card data for later use-case
		 */
		$token->add_meta_data( 'cardholder_name', isset( $extra['cardholder_name'] ) ? $extra['cardholder_name'] : '' );
		$token->add_meta_data( 'card_issuer_country', isset( $extra['card_issuer_country'] ) ? $extra['card_issuer_country'] : '' );
		$token->add_meta_data( 'masked_pan', $extra['masked_pan'] );
		$token->add_meta_data( 'card_type', isset( $extra['card_type'] ) ? $extra['card_type'] : '' );
		if ( $token->save() ) {
			$chip_token_ids[ $chip_tokenized_purchase_id ] = $token->get_id();
			update_user_meta( $user_id, '_' . $this->id . '_client_token_ids', $chip_token_ids );
			return $token;
		}
		return false;
	}

	/**
	 * Add a new payment method for the customer.
	 *
	 * @return array
	 */
	public function add_payment_method() {
		$customer = new WC_Customer( get_current_user_id() );

		$url = add_query_arg(
			array(
				'tokenization' => 'yes',
			),
			WC()->api_request_url( $this->id )
		);

		$params = array(
			'creator_agent'    => 'WooCommerce: ' . CHIP_WOOCOMMERCE_MODULE_VERSION,
			'platform'         => 'woocommerce_subscriptions',
			'success_redirect' => $url,
			'failure_redirect' => $url,
			'force_recurring'  => true,
			'reference'        => get_current_user_id(),
			'brand_id'         => $this->brand_id,
			'skip_capture'     => true,
			'client'           => array(
				'email'     => wp_get_current_user()->user_email,
				'full_name' => $this->filter_customer_full_name( $customer->get_first_name() . ' ' . $customer->get_last_name() ),
			),
			'purchase'         => array(
				'currency' => 'MYR',
				'products' => array(
					array(
						'name'  => 'Add payment method',
						'price' => 0,
					),
				),
			),
		);

		// A recurring payment needs a recurring-capable method. When the merchant
		// has no card network configured and the gateway has no tokenization
		// support, get_payment_method_for_recurring() returns null: the account
		// cannot do recurring at all. Stop here rather than let the customer pay
		// with a non-recurring method on a subscription.
		$recurring_whitelist = $this->get_payment_method_for_recurring();
		if ( empty( $recurring_whitelist ) ) {
			wc_add_notice(
				__( 'Recurring payments are not available for this payment method. Cards must be enabled on your CHIP account to continue.', 'chip-for-woocommerce' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}
		$params['payment_method_whitelist'] = $recurring_whitelist;

		$chip = $this->api();

		if ( 'yes' === $this->disable_redirect ) {
			unset( $params['success_redirect'] );
		}

		$params  = $this->with_single_attempt( $params );
		$payment = $chip->create_payment( $params );

		WC()->session->set( 'chip_preauthorize', $payment['id'] );

		// Remember which customer this token purchase was created for, so the callback
		// can check that the purchase it carries is the one this site started.
		set_transient( 'chip_token_purchase_' . $payment['id'], get_current_user_id(), 604800 );

		return array(
			'result'   => 'redirect',
			'redirect' => $payment['checkout_url'],
		);
	}

	/**
	 * Add payment token to order.
	 *
	 * @param int                 $order_id Order ID.
	 * @param WC_Payment_Token_CC $token    Payment token.
	 * @return void
	 */
	public function add_payment_token( $order_id, $token ) {
		$data_store = WC_Data_Store::load( 'order' );

		$order = new WC_Order( $order_id );
		$data_store->update_payment_token_ids( $order, array() );
		$order->add_payment_token( $token );

		if ( class_exists( 'WC_Subscriptions' ) ) {
			$subscriptions = wcs_get_subscriptions_for_order( $order_id );

			if ( empty( $subscriptions ) ) {
				return;
			}

			foreach ( $subscriptions as $subscription ) {
				$data_store->update_payment_token_ids( $subscription, array() );

				$subscription->add_payment_token( $token );
			}
		}
	}

	/**
	 * Change failing payment method for subscription.
	 *
	 * @param WC_Subscription $subscription  Subscription object.
	 * @param WC_Order        $renewal_order Renewal order object.
	 * @return void
	 */
	public function change_failing_payment_method( $subscription, $renewal_order ) {
		$token_ids = $renewal_order->get_payment_tokens();

		if ( empty( $token_ids ) ) {
			return;
		}

		$token = WC_Payment_Tokens::get( current( $token_ids ) );

		if ( empty( $token ) ) {
			return;
		}

		// The renewal order handed here can still hold a token from an older
		// version — one that belongs to another customer, or to another gateway.
		// It must not become the subscription's card. Leave a note so support
		// can tell a refused card from a hook that never fired.
		if ( $token->get_gateway_id() !== $this->id || ! $this->token_belongs_to_customer( $token, $subscription->get_customer_id() ) ) {
			$renewal_order->add_order_note( __( 'The saved card on this renewal order was not moved to the subscription: it belongs to a different customer or gateway.', 'chip-for-woocommerce' ) );
			return;
		}

		$data_store = WC_Data_Store::load( 'order' );
		$data_store->update_payment_token_ids( $subscription, array() );
		$subscription->add_payment_token( $token );
	}

	/**
	 * Complete payment and store token if applicable.
	 *
	 * @param WC_Order $order   Order object.
	 * @param array    $payment Payment data from CHIP.
	 * @return void
	 */
	public function payment_complete( $order, $payment ) {
		// Not every payload that reaches this method comes from the checkout
		// purchase: a capture answer only carries the fields the capture
		// endpoint returns, and an old stored payload may predate a field.
		// Read every flag defensively so completion cannot fail after the
		// gateway has already moved the money.
		if ( ! empty( $payment['is_recurring_token'] ) || ! empty( $payment['recurring_token'] ) ) {
			$token = $this->store_recurring_token( $payment, $order->get_user_id() );
			if ( $token ) {
				$this->add_payment_token( $order->get_id(), $token );
			}
		}

		// Use the order's payment method to get the correct meta key (handles legacy orders).
		$order_payment_method = $order->get_payment_method();

		/* translators: %s: Transaction ID */
		$order->add_order_note( sprintf( __( 'Payment Successful. Transaction ID: %s', 'chip-for-woocommerce' ), $payment['id'] ) );
		// The payment is captured or charged, so a hold-expired marker from an
		// earlier authorization no longer describes this order. Clear the
		// capture grant too: a paid order must not offer a second capture.
		$order->delete_meta_data( '_chip_hold_expired' );
		$order->delete_meta_data( '_chip_can_void' );
		$order->delete_meta_data( '_chip_hold_timestamp' );

		// Pre-orders with a delayed capture reach this method only after the
		// capture succeeds; the hold path stores the grant instead, so clearing
		// it here does not remove a release that still has to be actioned.
		$this->store_purchase_meta( $order, $payment, $order_payment_method );
		$order->payment_complete( $payment['id'] );
		$order->save();

		if ( ! empty( $payment['is_test'] ) ) {
			/* translators: %s: Purchase ID */
			$order->add_order_note( sprintf( __( 'The payment (%s) made in test mode where it does not involve real payment.', 'chip-for-woocommerce' ), $payment['id'] ) );
		}
	}

	/**
	 * Schedule a requery for order status.
	 *
	 * @param string $purchase_id Purchase ID.
	 * @param int    $order_id    Order ID.
	 * @param int    $attempt     Attempt number.
	 * @return void
	 */
	public function schedule_requery( $purchase_id, $order_id, $attempt = 1 ) {
		WC()->queue()->schedule_single( time() + $attempt * HOUR_IN_SECONDS, 'wc_chip_check_order_status', array( $purchase_id, $order_id, $attempt, $this->id ), "{$this->id}_single_requery" );
	}

	/**
	 * Handle payment token deletion.
	 *
	 * @param int              $token_id Token ID.
	 * @param WC_Payment_Token $token    Payment token object.
	 * @return void
	 */
	public function payment_token_deleted( $token_id, $token ) {
		$user_id    = $token->get_user_id();
		$token_id   = $token->get_id();
		$payment_id = $token->get_token();

		$chip_token_ids = get_user_meta( $user_id, '_' . $this->id . '_client_token_ids', true );

		if ( is_string( $chip_token_ids ) ) {
			$chip_token_ids = array();
		}

		foreach ( $chip_token_ids as $purchase_id => $c_token_id ) {
			if ( $token_id === $c_token_id ) {
				unset( $chip_token_ids[ $payment_id ] );
				update_user_meta( $user_id, '_' . $this->id . '_client_token_ids', $chip_token_ids );
				break;
			}
		}

		WC()->queue()->schedule_single( time(), 'wc_chip_delete_payment_token', array( $token->get_token(), $this->id ), "{$this->id}_delete_token" );
	}

	/**
	 * Delete payment token from CHIP.
	 *
	 * @param string $purchase_id Purchase ID.
	 * @return void
	 */
	public function delete_payment_token( $purchase_id ) {
		$this->api()->delete_token( $purchase_id );
	}

	/**
	 * Check order status from CHIP.
	 *
	 * @param string $purchase_id Purchase ID.
	 * @param int    $order_id    Order ID.
	 * @param int    $attempt     Attempt number.
	 * @return void
	 */
	public function check_order_status( $purchase_id, $order_id, $attempt ) {
		if ( ! $this->get_lock( $order_id ) ) {
			return;
		}

		// Clear post cache to ensure fresh data is retrieved when object cache is configured.
		// Note: This covers legacy order storage (posts table). For HPOS (High-Performance Order
		// Storage), there is no equivalent cache clearing function available at this moment.
		// HPOS may use its own caching mechanism that is not publicly accessible for clearing.
		clean_post_cache( $order_id );

		try {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				$this->release_lock( $order_id );
				return;
			}
		} catch ( Exception $e ) {
			$this->release_lock( $order_id );
			return;
		}

		if ( $order->is_paid() ) {
			$this->release_lock( $order_id );
			return;
		}

		$chip = $this->api();

		$payment = $chip->get_payment( $purchase_id );

		if ( array_key_exists( '__all__', $payment ) ) {
			$order->add_order_note( __( 'Order status check failed and no further reattempt will be made.', 'chip-for-woocommerce' ) );
			$this->release_lock( $order_id );
			return;
		}

		if ( 'paid' === $payment['status'] ) {
			$this->complete_payment_if_amount_matches( $order, $payment );
			$this->release_lock( $order_id );
			return;
		}

		if ( 'preauthorized' === $payment['status'] ) {
			// Handle preauthorized payments (RM0 authorization for pre-orders or card verification).
			if ( $this->order_contains_pre_order( $order ) && $this->order_requires_payment_tokenization( $order ) ) {
				WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );
			}
			$this->release_lock( $order_id );
			return;
		}

		if ( 'hold' === $payment['status'] ) {
			// Handle hold payments (delayed capture with actual payment amount).
			// Use the order's payment method to get the correct meta key (handles legacy orders).
			$order_payment_method = $order->get_payment_method();

			// A fresh authorization means the hold is valid again, whether or not the
			// order was already on-hold when it arrived, so the expired marker must
			// not survive it. The branches below record the new hold itself.
			$order->delete_meta_data( '_chip_hold_expired' );

			// Check if this is a pre-order with delayed capture.
			if ( $this->order_contains_pre_order( $order ) ) {
				$this->store_purchase_meta( $order, $payment, $order_payment_method );
				$order->update_meta_data( '_chip_can_void', 'yes' );
				$order->delete_meta_data( '_chip_hold_expired' );
				$order->update_meta_data( '_chip_hold_timestamp', time() );
				$order->set_transaction_id( $payment['id'] );
				$order->save();
				WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );
			} elseif ( ! $order->has_status( 'on-hold' ) ) {
				$this->store_purchase_meta( $order, $payment, $order_payment_method );
				$order->update_meta_data( '_chip_can_void', 'yes' );
				$order->delete_meta_data( '_chip_hold_expired' );
				$order->update_meta_data( '_chip_hold_timestamp', time() );
				$order->set_transaction_id( $payment['id'] );
				/* translators: %s: Transaction ID */
				$order->add_order_note( sprintf( __( 'Payment authorized. Transaction ID: %s. Awaiting capture.', 'chip-for-woocommerce' ), $payment['id'] ) );
				$order->update_status( OrderInternalStatus::ON_HOLD, __( 'Payment authorized, awaiting capture.', 'chip-for-woocommerce' ) );
				$order->save();
			}
			$this->release_lock( $order_id );
			return;
		}

		/* translators: %1$s: Payment status from CHIP API. */
		$order->add_order_note( sprintf( __( 'Order status checked and the status is %1$s.', 'chip-for-woocommerce' ), $payment['status'] ) );

		$this->release_lock( $order_id );

		if ( 'expired' === $payment['status'] ) {
			return;
		}

		if ( $attempt < 8 ) {
			$this->schedule_requery( $purchase_id, $order_id, ++$attempt );
		}
	}

	/**
	 * Display admin notices for errors.
	 *
	 * @return void
	 */
	public function admin_notices() {
		foreach ( $this->errors as $error ) {
			?>
		<div class="notice notice-error chip-admin-notice chip-error-notice">
			<p><?php echo esc_html( $error ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * Get list of FPX banks.
	 *
	 * @return array
	 */
	public function list_fpx_banks() {
		$default_fpx = array(
			''         => __( 'Choose your bank', 'chip-for-woocommerce' ),
			'ABB0233'  => __( 'Affin Bank', 'chip-for-woocommerce' ),
			'ABMB0212' => __( 'Alliance Bank (Personal)', 'chip-for-woocommerce' ),
			'AGRO01'   => __( 'AGRONet', 'chip-for-woocommerce' ),
			'AMBB0209' => __( 'AmBank', 'chip-for-woocommerce' ),
			'BIMB0340' => __( 'Bank Islam', 'chip-for-woocommerce' ),
			'BMMB0341' => __( 'Bank Muamalat', 'chip-for-woocommerce' ),
			'BKRM0602' => __( 'Bank Rakyat', 'chip-for-woocommerce' ),
			'BOCM01'   => __( 'Bank Of China', 'chip-for-woocommerce' ),
			'BSN0601'  => __( 'BSN', 'chip-for-woocommerce' ),
			'BCBB0235' => __( 'CIMB Bank', 'chip-for-woocommerce' ),
			'HLB0224'  => __( 'Hong Leong Bank', 'chip-for-woocommerce' ),
			'HSBC0223' => __( 'HSBC Bank', 'chip-for-woocommerce' ),
			'KAFB01'   => __( 'KAF', 'chip-for-woocommerce' ),
			'KFH0346'  => __( 'KFH', 'chip-for-woocommerce' ),
			'MBB0228'  => __( 'Maybank2E', 'chip-for-woocommerce' ),
			'MB2U0227' => __( 'Maybank2u', 'chip-for-woocommerce' ),
			'MBSB001'  => __( 'MBSB Bank', 'chip-for-woocommerce' ),
			'OCBC0229' => __( 'OCBC Bank', 'chip-for-woocommerce' ),
			'PBB0233'  => __( 'Public Bank', 'chip-for-woocommerce' ),
			'RHB0218'  => __( 'RHB Bank', 'chip-for-woocommerce' ),
			'SCB0216'  => __( 'Standard Chartered', 'chip-for-woocommerce' ),
			'UOB0226'  => __( 'UOB Bank', 'chip-for-woocommerce' ),
		);

		$data_chip_fpx_b2c_banks = $this->get_fpx_banks_data( 'chip_fpx_b2c_banks' );

		$fpx = $data_chip_fpx_b2c_banks['fpx'];

		$this->filter_non_available_fpx( $default_fpx, $fpx );

		if ( has_filter( 'wc_' . $this->id . '_list_fpx_banks' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_list_fpx_banks', '2.0.0', 'chip_' . $this->id . '_list_fpx_banks' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$default_fpx = apply_filters( 'wc_' . $this->id . '_list_fpx_banks', $default_fpx );
		}
		return apply_filters( 'chip_' . $this->id . '_list_fpx_banks', $default_fpx );
	}

	/**
	 * Get FPX banks data from transient or API.
	 *
	 * @param string $transient_key Transient key.
	 * @return array
	 */
	protected function get_fpx_banks_data( $transient_key ) {
		$expiration = HOUR_IN_SECONDS; // 1 hour

		$data = get_transient( $transient_key );

		if ( false === $data || $this->is_fpx_data_expired( $data ) ) {
			$data = array(
				'timestamp' => time(),
			);

			if ( 'chip_fpx_b2c_banks' === $transient_key ) {
				$data['fpx'] = $this->fpx_api()->get_fpx();
			} else {
				$data['fpx'] = $this->fpx_api()->get_fpx_b2b1();
			}

			set_transient( $transient_key, $data, $expiration );
		}

		return $data;
	}

	/**
	 * Check if FPX data is expired.
	 *
	 * @param array $data FPX data.
	 * @return bool
	 */
	protected function is_fpx_data_expired( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['timestamp'] ) ) {
			return true;
		}

		$expiration = 60 * 3; // 3 minutes.
		return ( time() - $data['timestamp'] ) > $expiration;
	}

	/**
	 * Get list of FPX B2B1 banks.
	 *
	 * @return array
	 */
	public function list_fpx_b2b1_banks() {
		$default_fpx = array(
			''         => __( 'Choose your bank', 'chip-for-woocommerce' ),
			'ABB0235'  => __( 'AFFINMAX', 'chip-for-woocommerce' ),
			'ABMB0213' => __( 'Alliance Bank (Business)', 'chip-for-woocommerce' ),
			'AGRO02'   => __( 'AGRONetBIZ', 'chip-for-woocommerce' ),
			'AMBB0208' => __( 'AmBank', 'chip-for-woocommerce' ),
			'BIMB0340' => __( 'Bank Islam', 'chip-for-woocommerce' ),
			'BMMB0342' => __( 'Bank Muamalat', 'chip-for-woocommerce' ),
			'BNP003'   => __( 'BNP Paribas', 'chip-for-woocommerce' ),
			'BCBB0235' => __( 'CIMB Bank', 'chip-for-woocommerce' ),
			'CIT0218'  => __( 'Citibank Corporate Banking', 'chip-for-woocommerce' ),
			'DBB0199'  => __( 'Deutsche Bank', 'chip-for-woocommerce' ),
			'HLB0224'  => __( 'Hong Leong Bank', 'chip-for-woocommerce' ),
			'HSBC0223' => __( 'HSBC Bank', 'chip-for-woocommerce' ),
			'BKRM0602' => __( 'Bank Rakyat', 'chip-for-woocommerce' ),
			'KFH0346'  => __( 'KFH', 'chip-for-woocommerce' ),
			'MBB0228'  => __( 'Maybank2E', 'chip-for-woocommerce' ),
			'MBSB001'  => __( 'MBSB Bank', 'chip-for-woocommerce' ),
			'OCBC0229' => __( 'OCBC Bank', 'chip-for-woocommerce' ),
			'PBB0233'  => __( 'Public Bank', 'chip-for-woocommerce' ),
			'PBB0234'  => __( 'Public Bank PB enterprise', 'chip-for-woocommerce' ),
			'RHB0218'  => __( 'RHB Bank', 'chip-for-woocommerce' ),
			'SCB0215'  => __( 'Standard Chartered', 'chip-for-woocommerce' ),
			'UOB0228'  => __( 'UOB Regional', 'chip-for-woocommerce' ),
		);

		$data_chip_fpx_b2b1_banks = $this->get_fpx_banks_data( 'chip_fpx_b2b1_banks' );

		$fpx = $data_chip_fpx_b2b1_banks['fpx'];

		$this->filter_non_available_fpx( $default_fpx, $fpx, 'b2b1' );

		if ( has_filter( 'wc_' . $this->id . '_list_fpx_b2b1_banks' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_list_fpx_b2b1_banks', '2.0.0', 'chip_' . $this->id . '_list_fpx_b2b1_banks' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$default_fpx = apply_filters( 'wc_' . $this->id . '_list_fpx_b2b1_banks', $default_fpx );
		}
		return apply_filters( 'chip_' . $this->id . '_list_fpx_b2b1_banks', $default_fpx );
	}

	/**
	 * Filter out non-available FPX banks.
	 *
	 * @param array  $default_fpx Default FPX banks array.
	 * @param array  $fpx         FPX banks data from API.
	 * @param string $type        Bank type: 'b2c' or 'b2b1'.
	 * @return void
	 */
	public function filter_non_available_fpx( &$default_fpx, $fpx, $type = 'b2c' ) {
		$unavailable = array();

		if ( is_array( $fpx ) ) {
			foreach ( $default_fpx as $key => $value ) {
				if ( '' === $key ) {
					continue;
				}
				if ( isset( $fpx[ $key ] ) && 'A' !== $fpx[ $key ] ) {
					// Mark bank as offline instead of removing it.
					/* translators: %s: Bank name. */
					$default_fpx[ $key ] = sprintf( __( '%s (Offline)', 'chip-for-woocommerce' ), $value );
					$unavailable[]       = $key;
				}
			}
		}

		if ( 'b2b1' === $type ) {
			$this->unavailable_fpx_b2b1_banks = $unavailable;
		} else {
			$this->unavailable_fpx_banks = $unavailable;
		}
	}

	/**
	 * Get unavailable FPX B2C bank codes.
	 *
	 * Lazily computes the list on first access so it is correct regardless
	 * of when the gateway instance is queried (register_script() runs on
	 * init, before payment_fields() has called list_fpx_banks()).
	 *
	 * @return array
	 */
	public function get_unavailable_fpx_banks() {
		if ( ! $this->unavailable_fpx_banks_computed ) {
			$this->list_fpx_banks();
			$this->unavailable_fpx_banks_computed = true;
		}
		return $this->unavailable_fpx_banks;
	}

	/**
	 * Get unavailable FPX B2B1 bank codes.
	 *
	 * Lazily computes the list on first access so it is correct regardless
	 * of when the gateway instance is queried (register_script() runs on
	 * init, before payment_fields() has called list_fpx_b2b1_banks()).
	 *
	 * @return array
	 */
	public function get_unavailable_fpx_b2b1_banks() {
		if ( ! $this->unavailable_fpx_b2b1_banks_computed ) {
			$this->list_fpx_b2b1_banks();
			$this->unavailable_fpx_b2b1_banks_computed = true;
		}
		return $this->unavailable_fpx_b2b1_banks;
	}

	/**
	 * Get list of available Razer e-wallets.
	 *
	 * @return array
	 */
	public function list_razer_ewallets() {
		$ewallet_list = array(
			'' => __( 'Choose your e-wallet', 'chip-for-woocommerce' ),
		);

		if ( in_array( 'razer_atome', $this->payment_method_whitelist, true ) ) {
			$ewallet_list['Atome'] = __( 'Atome', 'chip-for-woocommerce' );
		}

		if ( in_array( 'razer_grabpay', $this->payment_method_whitelist, true ) ) {
			$ewallet_list['GrabPay'] = __( 'GrabPay', 'chip-for-woocommerce' );
		}
		if ( in_array( 'razer_maybankqr', $this->payment_method_whitelist, true ) ) {
			$ewallet_list['MB2U_QRPay-Push'] = __( 'Maybank QRPay', 'chip-for-woocommerce' );
		}

		if ( count( array_intersect( $this->payment_method_whitelist, self::SHOPEE_GROUP ) ) > 0 ) {
			$ewallet_list['ShopeePay'] = __( 'ShopeePay', 'chip-for-woocommerce' );
		}

		if ( in_array( 'razer_tng', $this->payment_method_whitelist, true ) ) {
			$ewallet_list['TNG-EWALLET'] = __( 'Touch \'n Go eWallet', 'chip-for-woocommerce' );
		}

		if ( count( array_intersect( $this->payment_method_whitelist, self::DUITNOW_GROUP ) ) > 0 ) {
			$ewallet_list['duitnow-qr'] = __( 'DuitNow QR', 'chip-for-woocommerce' );
		}

		if ( has_filter( 'wc_' . $this->id . '_list_razer_ewallets' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_list_razer_ewallets', '2.0.0', 'chip_' . $this->id . '_list_razer_ewallets' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$ewallet_list = apply_filters( 'wc_' . $this->id . '_list_razer_ewallets', $ewallet_list );
		}
		return apply_filters( 'chip_' . $this->id . '_list_razer_ewallets', $ewallet_list );
	}

	/**
	 * Get the unified list of payment methods for the unified dropdown.
	 *
	 * Returns a flat array keyed by tag-encoded values (e.g. 'fpx:MB2U0227',
	 * 'fpx_b2b1:PBB0234', 'razer:GrabPay', 'dnqr', 'card'). Each entry's value
	 * is the customer-facing display label. Used by the REST endpoint type
	 * 'unified' and by classic checkout's payment_fields().
	 *
	 * @return array
	 */
	public function list_unified_payment_methods(): array {
		$list = array();

		// FPX B2C banks (only if 'fpx' is in the whitelist).
		if ( in_array( 'fpx', $this->payment_method_whitelist, true ) ) {
			foreach ( $this->list_fpx_banks() as $code => $label ) {
				if ( '' === $code ) {
					continue;
				}
				$list[ 'fpx:' . $code ] = $label;
			}
		}

		// FPX B2B1 banks (only if 'fpx_b2b1' is in the whitelist).
		if ( in_array( 'fpx_b2b1', $this->payment_method_whitelist, true ) ) {
			foreach ( $this->list_fpx_b2b1_banks() as $code => $label ) {
				if ( '' === $code ) {
					continue;
				}
				$list[ 'fpx_b2b1:' . $code ] = $label;
			}
		}

		// Razer e-wallets (only for keys the merchant has enabled in the whitelist).
		foreach ( $this->list_razer_ewallets() as $code => $label ) {
			if ( '' === $code || 'duitnow-qr' === $code || __( 'Choose your e-wallet', 'chip-for-woocommerce' ) === $label ) {
				continue;
			}
			// Map display code to whitelist key. Use an explicit map (mirroring
			// build_razer_url) because a naive slugify of the display code does
			// not match the whitelist keys for Maybank QRPay and Touch 'n Go.
			$display_to_key = array(
				'Atome'           => 'razer_atome',
				'GrabPay'         => 'razer_grabpay',
				'MB2U_QRPay-Push' => 'razer_maybankqr',
				'ShopeePay'       => 'razer_shopeepay',
				'TNG-EWALLET'     => 'razer_tng',
			);
			if ( ! isset( $display_to_key[ $code ] ) ) {
				continue;
			}
			$whitelist_key = $display_to_key[ $code ];
			if ( ! in_array( $whitelist_key, $this->payment_method_whitelist, true ) ) {
				continue;
			}
			$list[ 'razer:' . $code ] = $label;
		}

		// DuitNow QR (only if the dnqr group is enabled in the whitelist).
		if ( count( array_intersect( $this->payment_method_whitelist, self::DUITNOW_GROUP ) ) > 0 ) {
			$list['dnqr'] = __( 'DuitNow QR', 'chip-for-woocommerce' );
		}

		// Card (only if the card group is enabled in the whitelist).
		if ( count( array_intersect( $this->payment_method_whitelist, self::CARD_GROUP ) ) > 0 ) {
			$list['card'] = __( 'Card (Visa/Mastercard/Maestro)', 'chip-for-woocommerce' );
		}

		// Stablecoin (only if enabled in the whitelist).
		if ( in_array( 'crypto_coin', $this->payment_method_whitelist, true ) ) {
			$list['crypto_coin'] = __( 'Stablecoin', 'chip-for-woocommerce' );
		}

		// Google Pay / Apple Pay (only if enabled in the whitelist).
		if ( in_array( 'mpgs_google_pay', $this->payment_method_whitelist, true ) ) {
			$list['mpgs_google_pay'] = __( 'Google Pay', 'chip-for-woocommerce' );
		}
		if ( in_array( 'mpgs_apple_pay', $this->payment_method_whitelist, true ) ) {
			$list['mpgs_apple_pay'] = __( 'Apple Pay', 'chip-for-woocommerce' );
		}

		return $list;
	}

	/**
	 * Bypass CHIP payment page if configured.
	 *
	 * @param string $url     Checkout URL.
	 * @param array  $payment Payment data from CHIP.
	 * @return string
	 */
	public function bypass_chip( $url, $payment ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		// When the merchant enables "skip payment page" (bypass_chip), the
		// ?preferred= parameter is always sent — regardless of whether the
		// purchase is a test-mode payment. A merchant who configures skip
		// expects the auto-redirect in every environment; gatekeeping on
		// $payment['is_test'] silently broke that for test-mode purchases.
		if ( 'yes' !== $this->bypass_chip ) {
			return $this->maybe_atome_redirect( $url );
		}
		// Read the payment method. Prefer this gateway's scoped field (classic
		// checkout/order-pay submit 'chip_payment_method_<id>'), then the
		// unscoped key used by Blocks payment_data.
		$chip_pm = $this->get_posted_payment_method();
		if ( empty( $chip_pm ) ) {
			return $this->maybe_atome_redirect( $url );
		}
		// A saved-token charge never uses the dropdown: the token is charged
		// server-side and the redirect URL must be left untouched (appending
		// ?preferred= would corrupt the direct-post URL for card-only tokens).
		$token_key = 'wc-' . $this->id . '-payment-token';
		if ( ( isset( $_POST[ $token_key ] ) && ! empty( $_POST[ $token_key ] ) && 'new' !== $_POST[ $token_key ] )
			|| ( isset( $_POST['token'] ) && ! empty( $_POST['token'] ) && 'new' !== $_POST['token'] ) ) {
			return $this->maybe_atome_redirect( $url );
		}
		$value = $chip_pm;
		if ( false === strpos( $value, ':' ) ) {
			if ( 'dnqr' === $value ) {
				return $this->build_explicit_dnqr_url( $url );
			}
			if ( 'crypto_coin' === $value ) {
				return $this->append_query( $url, 'preferred=crypto_coin' );
			}
			if ( 'mpgs_google_pay' === $value || 'mpgs_apple_pay' === $value ) {
				// Google Pay / Apple Pay are wallet methods handled on the
				// CHIP payment page. Use the checkout URL (the redirect URL
				// may be a direct_post_url for card-only whitelists, which
				// cannot carry a ?preferred= parameter).
				$base = isset( $payment['checkout_url'] ) && ! empty( $payment['checkout_url'] ) ? $payment['checkout_url'] : $url;
				return $this->append_query( $base, 'preferred=' . rawurlencode( $value ) );
			}
			if ( 'card' === $value ) {
				// On order-pay the card form is not rendered and direct-post is
				// not supported, so redirect to the CHIP payment page with the
				// card method pre-selected instead of the direct_post_url. The
				// customer enters their card details on CHIP's page.
				if ( is_wc_endpoint_url( 'order-pay' ) ) {
					$base = isset( $payment['checkout_url'] ) && ! empty( $payment['checkout_url'] ) ? $payment['checkout_url'] : $url;
					return $this->append_query( $base, 'preferred=card' );
				}
				return $url;
			}
			// Any other unrecognised single-method tag: no redirect; the
			// direct-post flow or default gateway behavior applies. When
			// the customer selected Card, process_payment() has already
			// narrowed the whitelist to card-only, so the payment carries
			// direct_post_url and the URL returned here is that URL.
			return $url;
		}
		[ $type, $code ] = explode( ':', $value, 2 );
		switch ( $type ) {
			case 'fpx':
				return $this->append_query( $url, 'preferred=fpx&fpx_bank_code=' . rawurlencode( $code ) );
			case 'fpx_b2b1':
				return $this->append_query( $url, 'preferred=fpx_b2b1&fpx_bank_code=' . rawurlencode( $code ) );
			case 'razer':
				return $this->build_razer_url( $url, $code );
		}
		return $url;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Append a query string to a URL without creating a second '?'.
	 *
	 * Redirect URLs can already carry query parameters (the gateway adds its
	 * own, and order-pay URLs often do), so a blind $url . '?…' produces a
	 * broken URL with two question marks.
	 *
	 * @param string $url   Base URL.
	 * @param string $query Query string without the leading separator.
	 * @return string URL with the query appended.
	 */
	private function append_query( $url, $query ) {
		if ( '' === (string) $query ) {
			return $url;
		}

		$separator = ( false === strpos( $url, '?' ) ) ? '?' : '&';

		return $url . $separator . $query;
	}

	/**
	 * Whether the customer selected Card in the unified dropdown.
	 *
	 * @return bool
	 */
	private function bypass_chip_is_card_selection(): bool {
		if ( 'yes' !== $this->bypass_chip ) {
			return false;
		}
		return 'card' === $this->get_posted_payment_method();
	}

	/**
	 * Whether the customer selected Card in the unified dropdown during
	 * WooCommerce Blocks checkout.
	 *
	 * Blocks submits the dropdown selection via payment_data (Store API),
	 * not $_POST.
	 *
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentContext $context Payment context.
	 * @return bool
	 */
	private function context_is_card_selection( $context ): bool {
		if ( 'yes' !== $this->bypass_chip ) {
			return false;
		}
		// Blocks submits the dropdown selection via payment_data (Store API).
		// In some flows payment_data is empty by the time this runs (Blocks
		// can swap payment_data into $_POST), so fall back to $_POST.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce checkout.
		$payment_data = isset( $context->payment_data ) ? $context->payment_data : array();
		if ( is_array( $payment_data ) && isset( $payment_data['chip_payment_method'] ) && 'card' === $payment_data['chip_payment_method'] ) {
			return true;
		}
		$posted = isset( $_POST['chip_payment_method'] ) ? sanitize_text_field( wp_unslash( $_POST['chip_payment_method'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return 'card' === $posted;
	}

	/**
	 * Reduce a payment-method whitelist to card-only identifiers.
	 *
	 * Card networks are resolved here (the gateway only knows the
	 * visa/mastercard/maestro identifiers and the MPGS keys, not the 'card'
	 * aggregator). When no card method is present the whitelist is returned
	 * unchanged so redirect methods keep working.
	 *
	 * @param array $whitelist Payment-method whitelist.
	 * @return array Card-only whitelist (or the input unchanged).
	 */
	private function card_only_whitelist( $whitelist ): array {
		if ( ! is_array( $whitelist ) ) {
			return is_array( $this->payment_method_whitelist ) ? $this->payment_method_whitelist : array();
		}

		$card_only = array_values(
			array_intersect(
				$whitelist,
				array_merge( self::CARD_GROUP, array( 'mpgs_google_pay', 'mpgs_apple_pay' ) )
			)
		);

		if ( empty( $card_only ) ) {
			return $whitelist;
		}

		return $card_only;
	}

	/**
	 * Build the redirect URL for a Razer e-wallet selection.
	 *
	 * @param string $url          Base redirect URL.
	 * @param string $display_name Display name of the selected e-wallet (e.g. 'GrabPay').
	 * @return string URL with the appropriate ?preferred=razer_<x>&razer_bank_code=... suffix.
	 */
	private function build_razer_url( $url, $display_name ) {
		$map = array(
			'Atome'           => 'razer_atome',
			'GrabPay'         => 'razer_grabpay',
			'ShopeePay'       => $this->get_shopee_pay_preferred(),
			'TNG-EWALLET'     => 'razer_tng',
			'MB2U_QRPay-Push' => 'razer_maybankqr',
		);
		if ( ! isset( $map[ $display_name ] ) || '' === $map[ $display_name ] ) {
			return $url;
		}
		return $this->append_query( $url, 'preferred=' . rawurlencode( $map[ $display_name ] ) . '&razer_bank_code=' . rawurlencode( $display_name ) );
	}

	/**
	 * Get the ?preferred= value for Shopee Pay when it is configured.
	 *
	 * Returns 'shopee_pay' (modern, priority) or 'razer_shopeepay' (legacy
	 * fallback) when the configured whitelist intersects SHOPEE_GROUP and
	 * the resolver has populated $this->resolved_shopee_group. When the
	 * resolver has not run, prefer the modern identifier: the legacy
	 * 'razer_shopeepay' value is only a fallback the resolver chooses when
	 * the brand does not expose 'shopee_pay'.
	 *
	 * @return string 'shopee_pay' | 'razer_shopeepay' | ''
	 */
	private function get_shopee_pay_preferred(): string {
		$whitelist = is_array( $this->payment_method_whitelist ) ? $this->payment_method_whitelist : array();
		if ( count( array_intersect( $whitelist, self::SHOPEE_GROUP ) ) === 0 ) {
			return '';
		}
		if ( ! empty( $this->resolved_shopee_group ) ) {
			return (string) $this->resolved_shopee_group[0];
		}

		// Deliberately not the same policy as build_explicit_dnqr_url(): the gateway
		// honours ?preferred=shopee_pay on every brand, so naming the modern
		// identifier is safe without a resolver result. DuitNow QR has no such
		// guarantee - 'dnqr' and 'duitnow_qr' are not interchangeable on every
		// brand - so that path leaves the URL untouched instead.
		return 'shopee_pay';
	}

	/**
	 * Build the redirect URL for a DuitNow QR selection.
	 *
	 * @param string $url Base redirect URL.
	 * @return string URL with the appropriate ?preferred=dnqr (or duitnow_qr) suffix.
	 */
	private function build_dnqr_url( $url ) {
		$preferred = $this->get_duitnow_qr_preferred();
		return '' === $preferred ? $url : $this->append_query( $url, 'preferred=' . rawurlencode( $preferred ) );
	}

	/**
	 * Build the redirect URL when the customer explicitly picks DuitNow QR
	 * from the unified dropdown.
	 *
	 * Unlike get_duitnow_qr_preferred(), this must always append
	 * ?preferred= even when the merchant's whitelist mixes other payment
	 * methods. The group-count rule in get_duitnow_qr_preferred() only
	 * applies to the zero-click DuitNow QR-only flow (Gateway 6); a customer
	 * who actively chooses DuitNow QR expects to be sent straight to it.
	 *
	 * When the resolver has not run there is no safe identifier to name: the
	 * legacy 'duitnow_qr' and the modern 'dnqr' are not interchangeable on
	 * every brand. Return the URL untouched in that case instead of guessing
	 * one and sending the payer to a method the brand may not have.
	 *
	 * @param string $url Base redirect URL.
	 * @return string URL with the ?preferred=dnqr|duitnow_qr suffix.
	 */
	private function build_explicit_dnqr_url( $url ) {
		if ( empty( $this->resolved_dnqr_group ) ) {
			// No resolver result means there is no safe identifier to name:
			// the legacy 'duitnow_qr' and the modern 'dnqr' are not
			// interchangeable on every brand. Leave the URL untouched instead
			// of sending the payer to a method the brand may not have.
			return $url;
		}

		$resolved  = $this->resolved_dnqr_group;
		$preferred = in_array( 'dnqr', $resolved, true ) ? 'dnqr' : (string) ( $resolved[0] ?? '' );

		return '' === $preferred ? $url : $this->append_query( $url, 'preferred=' . rawurlencode( $preferred ) );
	}

	/**
	 * If this is the Atome clone (wc_gateway_chip_5), force a redirect to
	 * ?preferred=razer_atome&razer_bank_code=Atome regardless of any POST data.
	 *
	 * @param string $url Base redirect URL.
	 * @return string URL with the Atome redirect suffix, or the input URL unchanged.
	 */
	protected function maybe_atome_redirect( $url ) {
		if ( $this->is_atome_gateway() ) {
			return $this->append_query( $url, 'preferred=razer_atome&razer_bank_code=Atome' );
		}
		return $url;
	}

	/**
	 * Whether this gateway is an Atome (Buy Now Pay Later) block.
	 *
	 * Keyed on the behaviour rather than the gateway id: a clone created from the
	 * Buy Now Pay Later family must force the same redirect as the standard one.
	 *
	 * @return bool
	 */
	protected function is_atome_gateway() {
		return 'wc_gateway_chip_5' === $this->id;
	}

	/**
	 * Payment methods that belong to the Buy Now Pay Later family.
	 *
	 * Taken from the family registry rather than hardcoded, so a second BNPL
	 * provider added to the family is covered without touching this guard.
	 *
	 * @return array
	 */
	protected function bnpl_payment_methods() {
		$family = Chip_Woocommerce_Payment_Blocks::payment_family( 'bnpl' );

		return isset( $family['methods'] ) && is_array( $family['methods'] )
			? $family['methods']
			: array( 'razer_atome' );
	}

	/**
	 * Whether a unified-dropdown selection resolves to a Buy Now Pay Later method.
	 *
	 * The dropdown posts tag-encoded values ('razer:Atome', 'fpx:MB2U0227',
	 * 'dnqr'), so compare both the raw method key and its user-facing label.
	 *
	 * @param string $selection    Posted selection.
	 * @param array  $bnpl_methods BNPL method keys.
	 * @return bool
	 */
	protected function selection_is_bnpl( $selection, array $bnpl_methods ) {
		$parts  = explode( ':', (string) $selection );
		$value  = end( $parts );
		$labels = self::payment_method_labels();

		foreach ( $bnpl_methods as $method ) {
			if ( $value === $method ) {
				return true;
			}
			if ( isset( $labels[ $method ] ) && $value === $labels[ $method ] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether this checkout is about to submit a Buy Now Pay Later payment.
	 *
	 * True when the gateway itself is the BNPL block (the standard one or a
	 * merchant-created one), when the shopper picked a BNPL method from the
	 * unified dropdown, or when the whitelist leaves nothing but BNPL methods
	 * to submit. A whitelist that also offers other methods is not BNPL
	 * unless the shopper selected one.
	 *
	 * @return bool
	 */
	protected function is_bnpl_payment() {
		if ( $this->is_atome_gateway() ) {
			return true;
		}

		$bnpl_methods = $this->bnpl_payment_methods();
		$selection    = $this->get_posted_payment_method();

		if ( '' !== $selection ) {
			return $this->selection_is_bnpl( $selection, $bnpl_methods );
		}

		$whitelist = is_array( $this->payment_method_whitelist ) ? $this->payment_method_whitelist : array();

		// An empty whitelist means "let CHIP offer everything": the shopper
		// picks a method on the CHIP payment page, so what this checkout will
		// submit is not known here and must not be blocked.
		if ( empty( $whitelist ) ) {
			return false;
		}

		return empty( array_diff( $whitelist, $bnpl_methods ) );
	}

	/**
	 * Buyer details the CHIP payment page must collect for a Buy Now Pay Later
	 * purchase, or an empty list when the order already has them all.
	 *
	 * A BNPL purchase carries the buyer's full name and mobile number to the
	 * provider, and the provider requires both. WooCommerce
	 * does not require a billing phone, so an order without one sent an empty
	 * mobile number and the provider could never complete the purchase: the
	 * payer reached a payment page that never moved on and the purchase expired
	 * hours later, with no money moved.
	 *
	 * `purchase.request_client_details` asks the CHIP payment page to collect
	 * exactly the fields that are missing from `client` before the payment
	 * runs, so the payer can supply their mobile number instead of the purchase
	 * being created without it.
	 *
	 * Only fields the payload actually leaves empty are requested: CHIP removes
	 * every value it was given from the list itself, and asking for a value the
	 * payer already entered is friction for no reason.
	 *
	 * @param WC_Order $order Order being paid.
	 * @return array Field names from the ClientDetails enum, possibly empty.
	 */
	protected function request_client_details_for_bnpl( $order ) {
		// Never on a non-BNPL purchase: a non-empty request_client_details
		// makes CHIP return a null direct_post_url, which would break the card
		// direct-post flow.
		if ( ! $this->is_bnpl_payment() ) {
			return array();
		}

		$details = array();

		// Full name and mobile number only. Email is not requested: a purchase
		// has to carry a buyer email before it can be created at all, so by the
		// time this runs it is never the missing field.
		if ( '' === trim( $this->filter_customer_full_name( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ) ) ) {
			$details[] = 'full_name';
		}

		if ( '' === trim( (string) $order->get_billing_phone() ) ) {
			$details[] = 'phone';
		}

		return $details;
	}

	/**
	 * Process payment method change for subscriptions.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment_method_change( $order_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by WooCommerce Subscriptions.
		$payment_token = isset( $_POST[ "wc-{$this->id}-payment-token" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "wc-{$this->id}-payment-token" ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' !== $payment_token && 'new' !== $payment_token ) {
			return array(
				'result'   => 'success',
				'redirect' => wc_get_page_permalink( 'myaccount' ),
			);
		}

		$customer = new WC_Customer( get_current_user_id() );

		$url = add_query_arg(
			array(
				'id'                            => $order_id,
				'process_payment_method_change' => 'yes',
			),
			WC()->api_request_url( $this->id )
		);
		if ( defined( 'CHIP_WOOCOMMERCE_OLD_URL_SCHEME' ) && CHIP_WOOCOMMERCE_OLD_URL_SCHEME === true ) {
			$url = home_url( '/?wc-api=' . get_class( $this ) . '&id=' . $order_id );
		}

		$params = array(
			'creator_agent'    => 'WooCommerce: ' . CHIP_WOOCOMMERCE_MODULE_VERSION,
			'platform'         => 'woocommerce_subscriptions',
			'success_redirect' => $url,
			'failure_redirect' => $url,
			'force_recurring'  => true,
			'reference'        => $order_id,
			'brand_id'         => $this->brand_id,
			'skip_capture'     => true,
			'client'           => array(
				'email'     => wp_get_current_user()->user_email,
				'full_name' => $this->filter_customer_full_name( $customer->get_first_name() . ' ' . $customer->get_last_name() ),
			),
			'purchase'         => array(
				'currency' => 'MYR',
				'products' => array(
					array(
						'name'  => 'Add payment method',
						'price' => 0,
					),
				),
			),
		);

		// A recurring payment needs a recurring-capable method. When the merchant
		// has no card network configured and the gateway has no tokenization
		// support, get_payment_method_for_recurring() returns null: the account
		// cannot do recurring at all. Stop here rather than let the customer pay
		// with a non-recurring method on a subscription.
		$recurring_whitelist = $this->get_payment_method_for_recurring();
		if ( empty( $recurring_whitelist ) ) {
			wc_add_notice(
				__( 'Recurring payments are not available for this payment method. Cards must be enabled on your CHIP account to continue.', 'chip-for-woocommerce' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}
		$params['payment_method_whitelist'] = $recurring_whitelist;

		$chip = $this->api();

		if ( 'yes' === $this->disable_redirect ) {
			unset( $params['success_redirect'] );
		}

		$params  = $this->with_single_attempt( $params );
		$payment = $chip->create_payment( $params );

		WC()->session->set( 'chip_payment_method_change_' . $order_id, $payment['id'] );

		$this->remember_payment_method_change_purchase( $order_id, $payment );

		$redirect_url = $payment['checkout_url'];

		if ( is_array( $payment['payment_method_whitelist'] ) && ! empty( $payment['payment_method_whitelist'] ) ) {
			foreach ( $payment['payment_method_whitelist'] as $pm ) {
				if ( ! in_array( $pm, array( 'visa', 'mastercard', 'maestro', 'mpgs_google_pay', 'mpgs_apple_pay' ), true ) ) {
					$redirect_url = $payment['checkout_url'];
					break;
				}

				$redirect_url = $payment['direct_post_url'];
			}
		}

		return array(
			'result'   => 'success',
			'redirect' => $redirect_url,
		);
	}

	/**
	 * Maybe don't update payment method for subscription.
	 *
	 * @param bool            $update             Whether to update.
	 * @param string          $new_payment_method New payment method.
	 * @param WC_Subscription $subscription       Subscription object.
	 * @return bool
	 */
	public function maybe_dont_update_payment_method( $update, $new_payment_method, $subscription ) {
		if ( $this->id !== $new_payment_method ) {
			return $update;
		}

		$nonce = isset( $_POST['_wcsnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wcsnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wcs_change_payment_method' ) ) {
			return $update;
		}

		$payment_token_key   = "wc-{$this->id}-payment-token";
		$payment_token_value = isset( $_POST[ $payment_token_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $payment_token_key ] ) ) : '';

		/**
		 * If customer chooses to create new card token:
		 *   - Do not immediately call ::update_payment_method
		 *   - Do flag _delayed_update_payment_method_all if any
		 *
		 * If customer chooses existing card token, the default $update value is used.
		 */
		if ( empty( $payment_token_value ) || 'new' === $payment_token_value ) {
			$update = false;
		}

		return $update;
	}

	/**
	 * Handle payment method change callback.
	 *
	 * @return void
	 */
	public function handle_payment_method_change() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback from external payment gateway, verified via X-Signature.
		if ( ! isset( $_GET['id'] ) ) {
			wp_die( esc_html__( 'Missing subscription ID', 'chip-for-woocommerce' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback from external payment gateway, verified via X-Signature.
		$subscription_id = intval( $_GET['id'] );
		$payment_id      = WC()->session->get( 'chip_payment_method_change_' . $subscription_id );
		// Keep the purchase id the session actually started. In the signed
		// branch below $payment_id is replaced by the id from the request
		// body; passing that back to the purchase-binding check would compare
		// the payment with itself and always pass.
		$session_payment_id = is_scalar( $payment_id ) ? (string) $payment_id : '';

		if ( ! wcs_is_subscription( $subscription_id ) ) {
			// Unsigned: a browser. Answer it like the "no payment" branch
			// below so the reply cannot be used to probe which ids are
			// subscriptions. A signature that does not verify gets the same
			// answer the verification check gives on a real subscription.
			if ( ! isset( $_SERVER['HTTP_X_SIGNATURE'] ) ) {
				$this->refuse_subscription_visitor();
			}

			$content   = $this->read_callback_body();
			$signature = isset( $_SERVER['HTTP_X_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ) ) : '';

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required to decode RSA signature from payment gateway for verification.
			if ( openssl_verify( $content, base64_decode( $signature ), $this->get_public_key(), 'sha256WithRSAEncryption' ) !== 1 ) {
				wp_die( esc_html__( 'Success callback failed to be processed due to failure in verification.', 'chip-for-woocommerce' ) );
			}

			wp_die( esc_html__( 'Order is not subscription', 'chip-for-woocommerce' ) );
		}

		$subscription = new WC_Subscription( $subscription_id );

		if ( ! $payment_id && isset( $_SERVER['HTTP_X_SIGNATURE'] ) ) {
			$content   = $this->read_callback_body();
			$signature = isset( $_SERVER['HTTP_X_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ) ) : '';

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required to decode RSA signature from payment gateway for verification.
			if ( openssl_verify( $content, base64_decode( $signature ), $this->get_public_key(), 'sha256WithRSAEncryption' ) !== 1 ) {
				$message = __( 'Success callback failed to be processed due to failure in verification.', 'chip-for-woocommerce' );
				$this->log_order_info( $message, $subscription );
				wp_die( esc_html( $message ) );
			}

			$payment    = json_decode( $content, true );
			$payment_id = array_key_exists( 'id', $payment ) ? sanitize_key( $payment['id'] ) : '';
		} elseif ( $payment_id ) {
			$payment = $this->api()->get_payment( $payment_id );
		} else {
			// Same as above: a return with nothing to process is a retry, not an
			// error page — and it is the answer a missing subscription gets too,
			// so neither reply tells a visitor which subscription ids exist.
			$this->refuse_subscription_visitor();
		}

		if ( 'preauthorized' !== $payment['status'] ) {
			wc_clear_notices();
			wc_add_notice( sprintf( '%1$s %2$s', __( 'Unable to change payment method.', 'chip-for-woocommerce' ), wc_print_r( $payment['transaction_data']['attempts'][0]['error'], true ) ), 'error' );
			wp_safe_redirect( $subscription->get_view_order_url() );
			exit;
		}

		$lock_id = $subscription_id;

		if ( ! $this->get_lock( $lock_id ) ) {
			wp_die(
				esc_html__( 'Another request is processing this subscription. Please try again.', 'chip-for-woocommerce' ),
				'',
				array( 'response' => 503 )
			);
		}

		$purchase_check = $this->validate_payment_method_change_purchase( $payment, $subscription_id, $session_payment_id );

		if ( is_wp_error( $purchase_check ) ) {
			$this->log_order_info( 'payment method change rejected: ' . $purchase_check->get_error_message(), $subscription );
			$this->release_lock( $lock_id );
			wp_die( esc_html( $purchase_check->get_error_message() ), '', array( 'response' => 400 ) );
		}

		$reference_check = $this->validate_callback_reference( $payment, $subscription_id );

		if ( is_wp_error( $reference_check ) ) {
			$this->log_order_info( 'payment method change rejected: ' . $reference_check->get_error_message(), $subscription );
			$this->release_lock( $lock_id );
			wp_die( esc_html( $reference_check->get_error_message() ), '', array( 'response' => 400 ) );
		}

		$token = $this->store_recurring_token( $payment, $subscription->get_user_id() );
		if ( $token ) {
			$this->add_payment_token( $subscription_id, $token );

			WC_Subscriptions_Change_Payment_Gateway::update_payment_method( $subscription, $this->id );

			if ( WC_Subscriptions_Change_Payment_Gateway::will_subscription_update_all_payment_methods( $subscription ) ) {
				WC_Subscriptions_Change_Payment_Gateway::update_all_payment_methods_from_subscription( $subscription, $this->id );

				$subscription_ids = WCS_Customer_Store::instance()->get_users_subscription_ids( $subscription->get_customer_id() );
				foreach ( $subscription_ids as $subscription_id ) {
					// Skip the subscription providing the new payment meta.
					if ( $subscription->get_id() === $subscription_id ) {
						continue;
					}

					$user_subscription = wcs_get_subscription( $subscription_id );
					// Skip if subscription's current payment method is not supported.
					if ( ! $user_subscription->payment_method_supports( 'subscription_cancellation' ) ) {
						continue;
					}

					// Skip if there are no remaining payments || the subscription is not current.
					if ( $user_subscription->get_time( 'next_payment' ) <= 0 || ! $user_subscription->has_status( array( 'active', 'on-hold' ) ) ) {
							continue;
					}

					$this->add_payment_token( $user_subscription->get_id(), $token );
				}
			}
		}

		$this->release_lock( $lock_id );

		wp_safe_redirect( $subscription->get_view_order_url() );
		exit;
	}

	/**
	 * Handle change payment method from shortcode.
	 *
	 * @param WC_Subscription $subscription Subscription object.
	 * @return void
	 */
	public function handle_change_payment_method_shortcode( $subscription ) {
		$nonce = isset( $_POST['_wcsnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wcsnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wcs_change_payment_method' ) ) {
			return;
		}

		if ( ! $subscription ) {
			return;
		}

		$payment_token_key   = "wc-{$this->id}-payment-token";
		$payment_token_value = isset( $_POST[ $payment_token_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $payment_token_key ] ) ) : '';

		if ( empty( $payment_token_value ) || 'new' === $payment_token_value ) {
			return;
		}

		$token = WC_Payment_Tokens::get( absint( $payment_token_value ) );

		// The posted token id is untrusted input, so the card has to belong to
		// this subscription's customer and to this gateway instance.
		if ( ! $this->is_token_attachable_to_subscription( $subscription, $token ) ) {
			// Leave the subscription on its current payment method: it must not
			// move to this gateway without a card to charge.
			$this->rejected_payment_method_change = true;
			add_filter( 'woocommerce_subscriptions_update_payment_via_pay_shortcode', array( $this, 'skip_payment_method_change_for_rejected_token' ), 10, 3 );
			wc_add_notice( __( 'The saved card selected cannot be used for this subscription. Please choose another card or add a new card.', 'chip-for-woocommerce' ), 'error' );
			$this->log_order_info( 'change payment method refused: the selected saved card is not available for this subscription', $subscription );
			return;
		}

		$this->add_payment_token( $subscription->get_id(), $token );

		$update_all = isset( $_POST['update_all_subscriptions_payment_method'] ) ? sanitize_text_field( wp_unslash( $_POST['update_all_subscriptions_payment_method'] ) ) : '';
		if ( $update_all ) {
			$subscription_ids = WCS_Customer_Store::instance()->get_users_subscription_ids( $subscription->get_customer_id() );
			foreach ( $subscription_ids as $subscription_id ) {
				// Skip the subscription providing the new payment meta.
				if ( $subscription->get_id() === $subscription_id ) {
					continue;
				}

				$user_subscription = wcs_get_subscription( $subscription_id );
				// Skip if subscription's current payment method is not supported.
				if ( ! $user_subscription->payment_method_supports( 'subscription_cancellation' ) ) {
					continue;
				}

				// Skip if there are no remaining payments || the subscription is not current.
				if ( $user_subscription->get_time( 'next_payment' ) <= 0 || ! $user_subscription->has_status( array( 'active', 'on-hold' ) ) ) {
					continue;
				}

				$this->add_payment_token( $user_subscription->get_id(), $token );
			}
		}
	}

	/**
	 * Keep WooCommerce Subscriptions from moving the subscription to this
	 * gateway when the saved card posted with the request was rejected.
	 *
	 * @param bool            $allow              Whether to update the payment method.
	 * @param string          $new_payment_method New payment method id.
	 * @param WC_Subscription $subscription       Subscription object.
	 * @return bool
	 */
	public function skip_payment_method_change_for_rejected_token( $allow, $new_payment_method = '', $subscription = null ) {
		if ( $this->rejected_payment_method_change ) {
			return false;
		}

		return $allow;
	}

	/**
	 * Add purchase.single_attempt when the merchant turned on Single Payment
	 * Attempt.
	 *
	 * Only a single payment attempt is then allowed per purchase: a failed
	 * attempt cannot be retried on the same purchase. The key is left out
	 * entirely when the setting is off, so the gateway keeps its default.
	 *
	 * @param array $params Purchase request params.
	 * @return array
	 */
	protected function with_single_attempt( array $params ) {
		if ( 'yes' !== $this->single_attempt ) {
			return $params;
		}

		// A site filter can hand back params with no purchase array at all;
		// writing into it blindly raises "Undefined array key" on PHP 8+.
		if ( ! isset( $params['purchase'] ) || ! is_array( $params['purchase'] ) ) {
			return $params;
		}

		$params['purchase']['single_attempt'] = true;

		return $params;
	}

	/**
	 * Whether a saved card belongs to the customer an order or subscription is
	 * for.
	 *
	 * A token can stay attached to an order from an older version, or arrive by
	 * an import or a copy: charging it — or moving it onto a subscription —
	 * without this check would take money off someone else's card.
	 *
	 * @param WC_Payment_Token|null $token    Saved payment token.
	 * @param int|string            $owner_id Customer id of the order or subscription.
	 * @return bool
	 */
	protected function token_belongs_to_customer( $token, $owner_id ) {
		if ( ! $token || ! is_callable( array( $token, 'get_user_id' ) ) ) {
			return false;
		}

		$owner_id = absint( $owner_id );

		// Saved cards belong to registered customers: a guest order (0) and a
		// token with user id 0 would otherwise match each other.
		if ( $owner_id <= 0 ) {
			return false;
		}

		return absint( $token->get_user_id() ) === $owner_id;
	}

	/**
	 * Whether a saved payment token may be attached to a subscription through
	 * the customer-facing change payment method form.
	 *
	 * @param WC_Subscription       $subscription Subscription object.
	 * @param WC_Payment_Token|null $token      Saved payment token, or null when the posted id did not resolve.
	 * @return bool
	 */
	protected function is_token_attachable_to_subscription( $subscription, $token ) {
		if ( ! $token ) {
			return false;
		}

		$customer_id = absint( $subscription->get_customer_id() );

		// Saved payment tokens always belong to a registered user, so a
		// subscription without a customer can never legitimately carry one.
		if ( $customer_id <= 0 ) {
			return false;
		}

		// Only the subscription's own customer may drive this form; the nonce
		// WooCommerce Subscriptions verifies covers the customer, not the card.
		if ( get_current_user_id() !== $customer_id ) {
			return false;
		}

		// The card must belong to the subscription's customer.
		if ( absint( $token->get_user_id() ) !== $customer_id ) {
			return false;
		}

		// auto_charge() matches the subscription's token by exact gateway id, so
		// a token issued by another CHIP gateway instance (base gateway or a
		// clone) cannot be charged here. $this->id is this instance's id.
		return $token->get_gateway_id() === $this->id;
	}

	/**
	 * Maybe hide add new payment method option.
	 *
	 * @param string             $html    HTML content.
	 * @param WC_Payment_Gateway $gateway Payment gateway.
	 * @return string
	 */
	public function maybe_hide_add_new_payment_method( $html, $gateway ) {
		if ( count( $gateway->get_tokens() ) === 0 ) {
			return '';
		}

		return $html;
	}

	/**
	 * Filter customer full name to valid characters.
	 *
	 * @param string $name Customer name.
	 * @return string
	 */
	public function filter_customer_full_name( $name ) {
		$name = str_replace( "\u{2019}", "'", $name );

		$name = preg_replace( '/[^A-Za-z0-9\@\/\\\(\)\.\-\_\,\&\']\ /', '', $name );

		return substr( $name, 0, 128 );
	}

	/**
	 * Register frontend scripts.
	 *
	 * @return void
	 */
	public function register_script() {
		// Use file modification time as the cache-busting version for the two
		// frontend JS assets. The module version constant stays constant across
		// commits, so a CDN (e.g. Cloudflare) would keep serving the OLD file
		// under the same ?ver= URL after an update. filemtime changes the query
		// string whenever the file is edited, guaranteeing fresh copies.
		$direct_post_path = plugin_dir_path( CHIP_WOOCOMMERCE_FILE ) . 'includes/js/direct-post.js';
		$dropdown_path    = plugin_dir_path( CHIP_WOOCOMMERCE_FILE ) . 'includes/js/chip-unified-dropdown.js';
		$direct_post_ver  = file_exists( $direct_post_path ) ? (string) filemtime( $direct_post_path ) : CHIP_WOOCOMMERCE_MODULE_VERSION;
		$dropdown_ver     = file_exists( $dropdown_path ) ? (string) filemtime( $dropdown_path ) : CHIP_WOOCOMMERCE_MODULE_VERSION;

		wp_register_script(
			"wc-{$this->id}-direct-post",
			trailingslashit( CHIP_WOOCOMMERCE_URL ) . 'includes/js/direct-post.js',
			array( 'jquery' ),
			$direct_post_ver,
			true
		);

		wp_localize_script(
			"wc-{$this->id}-direct-post",
			'gateway_option',
			array(
				'id'             => $this->id,
				'card_logos_url' => CHIP_WOOCOMMERCE_URL . 'assets/',
			)
		);

		wp_register_script(
			"wc-{$this->id}-unified-dropdown",
			trailingslashit( CHIP_WOOCOMMERCE_URL ) . 'includes/js/chip-unified-dropdown.js',
			array( 'jquery' ),
			$dropdown_ver,
			true
		);

		// NOTE: do NOT call localize_unified_dropdown() here. register_script()
		// runs on `init` for EVERY request (frontend and admin), and the
		// localization reads the unavailable-bank lists via the lazy getters,
		// which would trigger a curl to api.chip-in.asia/health_check on every
		// page load (3s timeout, 3-minute cache). The script is only enqueued
		// from render_unified_dropdown() on the checkout page, which localizes
		// the data (with the correct offline-bank lists) right before enqueue.
	}

	/**
	 * Localize the unified-dropdown script data.
	 *
	 * Called from render_unified_dropdown() (on the checkout page) after
	 * list_fpx_banks()/list_fpx_b2b1_banks() have populated the
	 * unavailable-bank properties. It is deliberately NOT called from
	 * register_script(): that hook runs on `init` for every request, and
	 * localizing there would read the unavailable-bank lists via the lazy
	 * getters, triggering a curl to api.chip-in.asia/health_check on every
	 * page load.
	 *
	 * @return void
	 */
	private function localize_unified_dropdown() {
		wp_localize_script(
			"wc-{$this->id}-unified-dropdown",
			'gateway_unified_option',
			array(
				'id'             => $this->id,
				'card_logos_url' => CHIP_WOOCOMMERCE_URL . 'assets/',
				'unified'        => array(
					'fpx_logo_base'    => CHIP_WOOCOMMERCE_URL . 'assets/fpx_bank/',
					'razer_logo_base'  => CHIP_WOOCOMMERCE_URL . 'assets/razer_ewallet/',
					'dnqr_logo_url'    => CHIP_WOOCOMMERCE_URL . 'assets/duitnow_qr.png',
					'card_logo_url'    => CHIP_WOOCOMMERCE_URL . 'assets/card_only.png',
					'crypto_logo_url'  => CHIP_WOOCOMMERCE_URL . 'assets/crypto_coin.svg',
					'unavailable_fpx'  => $this->get_unavailable_fpx_banks(),
					'unavailable_b2b1' => $this->get_unavailable_fpx_b2b1_banks(),
				),
			)
		);
	}

	/**
	 * Enqueue admin scripts for gateway settings page.
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only load on WooCommerce settings pages.
		if ( 'woocommerce_page_wc-settings' !== $hook ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Just checking page context.
		$section = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

		// Only load for this gateway's settings page.
		if ( $section !== $this->id ) {
			return;
		}

		wp_enqueue_script(
			'chip-admin-logo-preview',
			trailingslashit( CHIP_WOOCOMMERCE_URL ) . 'includes/js/admin-logo-preview.js',
			array( 'jquery' ),
			CHIP_WOOCOMMERCE_MODULE_VERSION,
			true
		);

		// The Custom Logo field picks its image from the media library.
		wp_enqueue_media();

		// Pass logo URLs to JavaScript.
		wp_localize_script(
			'chip-admin-logo-preview',
			'chipLogoUrls_' . $this->id,
			$this->get_logo_urls()
		);

		wp_localize_script(
			'chip-admin-logo-preview',
			'chipLogoAdmin',
			array(
				'i18n' => array(
					'title'  => __( 'Choose a logo image', 'chip-for-woocommerce' ),
					'button' => __( 'Use this image', 'chip-for-woocommerce' ),
				),
			)
		);

		// Add copy configuration script if there are existing configurations.
		$config_data = $this->get_api_configuration_data();
		if ( ! empty( $config_data ) ) {
			$script = '
				jQuery(function($) {
					var configData = ' . wp_json_encode( $config_data ) . ';
					$("#woocommerce_' . esc_js( $this->id ) . '_copy_configuration").on("change", function() {
						var selected = $(this).val();
						if (selected && configData[selected]) {
							$("#woocommerce_' . esc_js( $this->id ) . '_brand_id").val(configData[selected].brand_id).trigger("change");
							$("#woocommerce_' . esc_js( $this->id ) . '_secret_key").val(configData[selected].secret_key).trigger("change");
							$(this).val("").trigger("change.select2");
						}
					});
				});
			';
			wp_add_inline_script( 'chip-admin-logo-preview', $script );
		}
	}

	/**
	 * Output the payment form fields.
	 *
	 * @return void
	 */
	public function form() {
		wp_enqueue_script( 'wc-credit-card-form' );
		wp_enqueue_script( "wc-{$this->id}-direct-post" );

		$fields = array();

		$cvc_placeholder = esc_attr__( 'CVC', 'chip-for-woocommerce' );
		$cvc_field       = '<p class="form-row form-row-last validate-required" id="' . esc_attr( $this->id ) . '-card-cvc_field">
			<label for="' . esc_attr( $this->id ) . '-card-cvc" class="required_field">' . esc_html__( 'CVC', 'chip-for-woocommerce' ) . '&nbsp;<span class="required" aria-hidden="true">*</span></label>
			<span class="woocommerce-input-wrapper">
				<input type="password" class="input-text" id="' . esc_attr( $this->id ) . '-card-cvc" placeholder="' . $cvc_placeholder . '" aria-required="true" autocomplete="off" inputmode="numeric" maxlength="4" data-placeholder="' . $cvc_placeholder . '" />
			</span>
		</p>';

		$name_placeholder   = esc_attr__( 'Name', 'chip-for-woocommerce' );
		$number_placeholder = esc_attr__( '1234 1234 1234 1234', 'chip-for-woocommerce' );
		$expiry_placeholder = esc_attr__( 'MM / YY', 'chip-for-woocommerce' );

		$default_fields = array(
			'card-name-field'   => '<p class="form-row form-row-wide validate-required" id="' . esc_attr( $this->id ) . '-card-name_field">
				<label for="' . esc_attr( $this->id ) . '-card-name" class="required_field">' . esc_html__( 'Cardholder Name', 'chip-for-woocommerce' ) . '&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<span class="woocommerce-input-wrapper">
					<input type="text" class="input-text" id="' . esc_attr( $this->id ) . '-card-name" placeholder="' . $name_placeholder . '" aria-required="true" autocomplete="cc-name" inputmode="text" maxlength="30" data-placeholder="' . $name_placeholder . '" />
				</span>
			</p>',
			'card-number-field' => '<p class="form-row form-row-wide validate-required" id="' . esc_attr( $this->id ) . '-card-number_field">
				<label for="' . esc_attr( $this->id ) . '-card-number" class="required_field">' . esc_html__( 'Card number', 'chip-for-woocommerce' ) . '&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<span class="woocommerce-input-wrapper chip-card-number-wrapper">
					<input type="tel" class="input-text" id="' . esc_attr( $this->id ) . '-card-number" placeholder="' . $number_placeholder . '" aria-required="true" autocomplete="cc-number" inputmode="numeric" data-placeholder="' . $number_placeholder . '" />
					<img class="chip-card-brand-icon chip-hidden" src="" alt="" />
				</span>
			</p>',
			'card-expiry-field' => '<p class="form-row form-row-first validate-required" id="' . esc_attr( $this->id ) . '-card-expiry_field">
				<label for="' . esc_attr( $this->id ) . '-card-expiry" class="required_field">' . esc_html__( 'Expiry (MM/YY)', 'chip-for-woocommerce' ) . '&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<span class="woocommerce-input-wrapper">
					<input type="tel" class="input-text" id="' . esc_attr( $this->id ) . '-card-expiry" placeholder="' . $expiry_placeholder . '" aria-required="true" autocomplete="cc-exp" inputmode="numeric" maxlength="7" data-placeholder="' . $expiry_placeholder . '" />
				</span>
			</p>',
		);

		if ( ! $this->supports( 'credit_card_form_cvc_on_saved_method' ) ) {
			$default_fields['card-cvc-field'] = $cvc_field;
		}

		$filtered_fields = $default_fields;
		if ( has_filter( 'woocommerce_credit_card_form_fields' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$filtered_fields = apply_filters( 'woocommerce_credit_card_form_fields', $filtered_fields, $this->id );
		}
		$filtered_fields = apply_filters( 'chip_credit_card_form_fields', $filtered_fields, $this->id );
		$fields          = wp_parse_args( $fields, $filtered_fields );
		?>

		<fieldset id="wc-<?php echo esc_attr( $this->id ); ?>-cc-form" class='wc-credit-card-form wc-payment-form chip-credit-card-form'>
		<?php
		if ( has_action( 'woocommerce_credit_card_form_start' ) ) {
			_deprecated_hook( 'woocommerce_credit_card_form_start', '2.0.0', 'chip_credit_card_form_start' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'woocommerce_credit_card_form_start', $this->id );
		}
		do_action( 'chip_credit_card_form_start', $this->id );
		?>
		<?php
		$allowed_html = array(
			'p'     => array(
				'class' => array(),
				'id'    => array(),
			),
			'label' => array(
				'for'   => array(),
				'class' => array(),
			),
			'span'  => array(
				'class'       => array(),
				'aria-hidden' => array(),
			),
			'input' => array(
				'id'               => array(),
				'class'            => array(),
				'type'             => array(),
				'inputmode'        => array(),
				'autocomplete'     => array(),
				'maxlength'        => array(),
				'placeholder'      => array(),
				'style'            => array(),
				'name'             => array(),
				'value'            => array(),
				'aria-required'    => array(),
				'data-placeholder' => array(),
			),
			'img'   => array(
				'class' => array(),
				'src'   => array(),
				'alt'   => array(),
				'style' => array(),
			),
		);
		foreach ( $fields as $field ) {
			echo wp_kses( $field, $allowed_html );
		}
		?>
		<?php
		if ( has_action( 'woocommerce_credit_card_form_end' ) ) {
			_deprecated_hook( 'woocommerce_credit_card_form_end', '2.0.0', 'chip_credit_card_form_end' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'woocommerce_credit_card_form_end', $this->id );
		}
		do_action( 'chip_credit_card_form_end', $this->id );
		?>
			<div class="clear"></div>
		</fieldset>
		<?php

		$this->save_payment_method_checkbox();

		if ( $this->supports( 'credit_card_form_cvc_on_saved_method' ) ) {
			echo '<fieldset class="chip-cvc-form">' . wp_kses( $cvc_field, $allowed_html ) . '</fieldset>';
		}
	}

	/**
	 * Get list of available payment methods.
	 *
	 * @return array
	 */
	public function get_payment_method_list() {
		return self::payment_method_labels();
	}

	/**
	 * Payment method key => user-facing label.
	 *
	 * Static so configuration screens (the payment-block page) can render the
	 * same labels the gateway uses, without constructing a gateway instance.
	 * Labels must match the shared string list: "DuitNow QR", "Stablecoin",
	 * "Touch 'n Go eWallet", "ShopeePay".
	 *
	 * @return array
	 */
	public static function payment_method_labels() {
		return array(
			'fpx'             => 'FPX',
			'fpx_b2b1'        => 'FPX B2B1',
			'card'            => 'Card (Visa, Mastercard, Maestro)',
			'mpgs_google_pay' => 'Google Pay',
			'mpgs_apple_pay'  => 'Apple Pay',
			'razer_atome'     => 'Atome',
			'razer_grabpay'   => 'GrabPay',
			'razer_maybankqr' => 'Maybank QRPay',
			'shopee_pay'      => 'ShopeePay',
			'razer_tng'       => "Touch 'n Go eWallet",
			'duitnow_qr'      => 'DuitNow QR',
			'crypto_coin'     => 'Stablecoin',
		);
	}

	/**
	 * Resolve the configured payment_method_whitelist against the merchant's
	 * actual /payment_methods/ response. Resolves every "preferred" runtime
	 * group (DuitNow QR and Shopee Pay) with a single /payment_methods/ call:
	 *
	 *   - DuitNow QR group: dnqr wins when both {duitnow_qr, dnqr} are present.
	 *   - Shopee Pay group: shopee_pay wins when both {razer_shopeepay, shopee_pay}
	 *     are present; razer_shopeepay is the fallback.
	 *
	 * Steps:
	 *   1. Group detection: which of DUITNOW_GROUP / SHOPEE_GROUP intersect the whitelist.
	 *   2. Expand each configured group to its full member list (in-memory only).
	 *   3. Cache key: brand + currency + amount-bucket (round to 100-sen steps).
	 *   4. Try cache. On miss, call /payment_methods/.
	 *   5. Fallback: return the expanded whitelist unchanged if the API fails.
	 *   6. Intersect each configured group with the merchant's available methods.
	 *   7. Apply per-group priority.
	 *   8. Cache each resolved group on $this->resolved_dnqr_group /
	 *      $this->resolved_shopee_group for bypass_chip().
	 *   9. Build the final whitelist (original non-group entries + resolved groups).
	 *
	 * @param array  $whitelist Configured payment_method_whitelist.
	 * @param string $currency  Order currency code (e.g. 'MYR').
	 * @param int    $amount    Order total in sen (e.g. 12345 = RM 123.45).
	 * @return array            Final whitelist to send to CHIP.
	 */
	protected function resolve_payment_method_groups( array $whitelist, string $currency, int $amount ): array {
		// Strip the 'card' aggregator key before sending the whitelist to
		// CHIP. CHIP's API expects only the resolved card-network
		// identifiers (visa/mastercard/maestro); the 'card' key is the
		// in-memory aggregator set up by the constructor's group
		// expansion and is not a value CHIP recognises. The runtime
		// continues to use the expanded list locally.
		$whitelist = array_values( array_diff( $whitelist, array( 'card' ) ) );

		// 1. Group detection.
		$groups = array();
		if ( count( array_intersect( $whitelist, self::DUITNOW_GROUP ) ) > 0 ) {
			$groups['dnqr'] = self::DUITNOW_GROUP;
		}
		if ( count( array_intersect( $whitelist, self::SHOPEE_GROUP ) ) > 0 ) {
			$groups['shopee'] = self::SHOPEE_GROUP;
		}

		// Short-circuit: a whitelist that does not intersect any preferred
		// group must be returned untouched (no API call, no group injection).
		// This guarantees that group members can never appear in the final
		// whitelist unless the merchant configured one of them.
		if ( empty( $groups ) ) {
			$this->resolved_dnqr_group   = array();
			$this->resolved_shopee_group = array();
			return $whitelist;
		}

		// 2. Expanded whitelist: original entries + every configured group member.
		$expanded = $whitelist;
		foreach ( $groups as $members ) {
			$expanded = array_values( array_unique( array_merge( $expanded, $members ) ) );
		}

		// 3. Cache key: brand + currency + amount-bucket (round to 100-sen steps).
		$cache_key = 'chip_pm_' . md5( $this->brand_id . '|' . $currency . '|' . intval( $amount / 100 ) );

		// 4. Try cache. If hit, use it. If miss, call /payment_methods/.
		$available = get_transient( $cache_key );
		if ( false === $available ) {
			$chip     = $this->api();
			$response = $chip->payment_methods( $currency, '', $amount ); // No language param.
			if ( ! is_array( $response ) || ! isset( $response['available_payment_methods'] ) ) {
				// 5a. Fallback: return expanded whitelist unchanged.
				foreach ( $groups as $key => $members ) {
					if ( 'dnqr' === $key ) {
						$this->resolved_dnqr_group = $members;
					} else {
						$this->resolved_shopee_group = $members;
					}
				}
				$this->api()->log_info( sprintf( 'payment_method_groups resolver: API failed, fallback to expanded whitelist=%s', implode( ',', $expanded ) ) );
				return $expanded;
			}
			$available = $response['available_payment_methods']; // Example shape: list of method ids the merchant has.
			set_transient( $cache_key, $available, HOUR_IN_SECONDS );
		}

		$resolved = array();
		foreach ( $groups as $key => $members ) {
			// 6. Intersect: keep only group members the merchant actually has.
			$resolved_group = array_values( array_intersect( $members, $available ) );

			// 7. Priority: dnqr wins when both are present; shopee_pay wins when both are present.
			$preferred = 'dnqr' === $key ? 'dnqr' : 'shopee_pay';
			$dropped   = 'dnqr' === $key ? 'duitnow_qr' : 'razer_shopeepay';
			if ( in_array( $preferred, $resolved_group, true ) ) {
				$resolved_group = array_values( array_diff( $resolved_group, array( $dropped ) ) );
			}

			// 8. Cache for bypass_chip() to read.
			if ( 'dnqr' === $key ) {
				$this->resolved_dnqr_group = $resolved_group;
			} else {
				$this->resolved_shopee_group = $resolved_group;
			}
			$resolved[ $key ] = $resolved_group;
		}

		// 9. Build final whitelist: original entries (with group members stripped) + resolved groups.
		$all_group_members = array();
		foreach ( $groups as $members ) {
			$all_group_members = array_merge( $all_group_members, $members );
		}
		$final = array_values( array_diff( $expanded, $all_group_members ) );
		foreach ( $resolved as $resolved_group ) {
			$final = array_merge( $final, $resolved_group );
		}

		$this->api()->log_info(
			sprintf(
				'payment_method_groups resolver: configured=%s expanded=%s available=%s sent=%s dnqr=%s shopee=%s',
				implode( ',', $whitelist ),
				implode( ',', $expanded ),
				implode( ',', (array) $available ),
				implode( ',', $final ),
				implode( ',', $resolved['dnqr'] ?? array() ),
				implode( ',', $resolved['shopee'] ?? array() )
			)
		);

		return $final;
	}

	/**
	 * Resolve the DuitNow QR group against the merchant's available methods.
	 *
	 * Backward-compatible wrapper around resolve_payment_method_groups() for
	 * the DuitNow QR group. Retained so existing callers/tests keep working;
	 * new code should call resolve_payment_method_groups().
	 *
	 * @param array  $whitelist Configured payment_method_whitelist.
	 * @param string $currency  Order currency code (e.g. 'MYR').
	 * @param int    $amount    Order total in sen (e.g. 12345 = RM 123.45).
	 * @return array            Final whitelist to send to CHIP.
	 */
	protected function resolve_duitnow_methods( array $whitelist, string $currency, int $amount ): array {
		return $this->resolve_payment_method_groups( $whitelist, $currency, $amount );
	}

	/**
	 * Get the ?preferred= value when the configured whitelist is a pure DuitNow QR group.
	 *
	 * Returns 'dnqr' (priority) or 'duitnow_qr' (fallback) when:
	 *   - the configured whitelist intersects the dnqr group, AND
	 *   - the configured whitelist has no other payment-method groups.
	 *
	 * Returns '' otherwise. Used by the single-method branch in bypass_chip().
	 *
	 * @return string 'dnqr' | 'duitnow_qr' | ''
	 */
	public function get_duitnow_qr_preferred(): string {
		$whitelist = is_array( $this->payment_method_whitelist ) ? $this->payment_method_whitelist : array();
		$has_dnqr  = count( array_intersect( $whitelist, self::DUITNOW_GROUP ) ) > 0;
		if ( ! $has_dnqr ) {
			return '';
		}
		// Group-count rule: only DuitNow QR, no other groups.
		$other_groups = array_diff( $whitelist, self::DUITNOW_GROUP );
		if ( ! empty( $other_groups ) ) {
			return '';
		}
		$resolved = ! empty( $this->resolved_dnqr_group ) ? $this->resolved_dnqr_group : self::DUITNOW_GROUP;
		return ! empty( $resolved ) ? $resolved[0] : '';
	}

	/**
	 * Add processing fee items to order.
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public function add_item_order_fee( &$order ) {
		foreach ( $order->get_items( 'fee' ) as $item_id => $item_value ) {
			if ( in_array( $item_value->get_name( 'chip_view' ), array( 'Fixed Processing Fee', 'Variable Processing Fee' ), true ) ) {
				$order->remove_item( $item_id );
			}
		}

		if ( has_action( 'wc_' . $this->id . '_before_add_item_order_fee' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_before_add_item_order_fee', '2.0.0', 'chip_' . $this->id . '_before_add_item_order_fee' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_before_add_item_order_fee', $order, $this );
		}
		do_action( 'chip_' . $this->id . '_before_add_item_order_fee', $order, $this );
		if ( $this->fixed_charges > 0 ) {
			$item_fee = new WC_Order_Item_Fee();

			$item_fee->set_name( 'Fixed Processing Fee' );
			$item_fee->set_amount( $this->fixed_charges / 100 );
			$item_fee->set_total( $this->fixed_charges / 100 );
			$item_fee->set_order_id( $order->get_id() );
			$item_fee->save();
			$order->add_item( $item_fee );

			$order->update_meta_data( '_chip_fixed_processing_fee', $item_fee->get_id() );
		}

		if ( $this->percent_charges > 0 ) {
			$item_fee = new WC_Order_Item_Fee();

			$item_fee->set_name( 'Variable Processing Fee' );
			$item_fee->set_amount( $order->get_total() * ( $this->percent_charges / 100 ) / 100 );
			$item_fee->set_total( $order->get_total() * ( $this->percent_charges / 100 ) / 100 );
			$item_fee->set_order_id( $order->get_id() );
			$item_fee->save();
			$order->add_item( $item_fee );

			$order->update_meta_data( '_chip_variable_processing_fee', $item_fee->get_id() );
		}

		$order->calculate_totals();
		$order->save();

		if ( has_action( 'wc_' . $this->id . '_after_add_item_order_fee' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_after_add_item_order_fee', '2.0.0', 'chip_' . $this->id . '_after_add_item_order_fee' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_after_add_item_order_fee', $order, $this );
		}
		do_action( 'chip_' . $this->id . '_after_add_item_order_fee', $order, $this );
	}

	/**
	 * Get the payment method whitelist.
	 *
	 * @return array
	 */
	public function get_payment_method_whitelist() {
		return $this->payment_method_whitelist;
	}

	/**
	 * Migrate a legacy saved payment_method_whitelist to the modern shape.
	 *
	 * The unified dropdown redesign removed 'visa', 'mastercard', 'maestro'
	 * and 'razer_shopeepay' from the admin multiselect options, replacing
	 * them with the 'card' and 'shopee_pay' group keys. Merchants who saved
	 * a legacy value would otherwise see nothing selected in the admin
	 * multiselect (the saved keys are no longer options). This method:
	 *
	 *   1. Collapses any 'visa' / 'mastercard' / 'maestro' entries to the
	 *      single 'card' key (added if missing).
	 *   2. Renames a lone legacy 'razer_shopeepay' to 'shopee_pay' (only
	 *      when 'shopee_pay' is not already present, so it is idempotent).
	 *
	 * Returns the input array unchanged when no legacy key is present, so
	 * callers can detect "changed" by strict comparison and persist the
	 * migrated shape exactly once.
	 *
	 * @param array $whitelist Saved payment_method_whitelist.
	 * @return array Migrated whitelist (identical to input when no change).
	 */
	public function migrate_legacy_payment_method_whitelist( array $whitelist ) {
		// 1. Collapse legacy card-network keys to the 'card' group key.
		if ( count( array_intersect( $whitelist, self::CARD_GROUP ) ) > 0 ) {
			$whitelist = array_values( array_diff( $whitelist, self::CARD_GROUP ) );
			if ( ! in_array( 'card', $whitelist, true ) ) {
				$whitelist[] = 'card';
			}
		}

		// 2. Rename a lone legacy 'razer_shopeepay' to 'shopee_pay'.
		if ( in_array( 'razer_shopeepay', $whitelist, true ) && ! in_array( 'shopee_pay', $whitelist, true ) ) {
			$whitelist = array_map(
				static function ( $method ) {
					return 'razer_shopeepay' === $method ? 'shopee_pay' : $method;
				},
				$whitelist
			);
		}

		return $whitelist;
	}

	/**
	 * Get bypass chip setting.
	 *
	 * @return string
	 */
	public function get_bypass_chip() {
		return $this->bypass_chip;
	}

	/**
	 * Get payment method for recurring payments.
	 *
	 * @return array|null
	 */
	public function get_payment_method_for_recurring() {

		$pmw = $this->get_payment_method_whitelist();
		if ( is_countable( $pmw ) && count( $pmw ) >= 1 ) {
			// Filter to only allow visa, mastercard, and maestro for recurring payments.
			$allowed_recurring_methods = array( 'visa', 'mastercard', 'maestro' );
			$filtered_pmw              = array_intersect( $pmw, $allowed_recurring_methods );
			// If no valid methods remain after filtering, return default.
			if ( ! empty( $filtered_pmw ) ) {
				// array_intersect() preserves the keys of the first array, so a
				// whitelist that was group-expanded (e.g. ['card','visa',...])
				// yields a non-zero-indexed result like [1=>'visa', 2=>...].
				// json_encode() would then serialize that as a JSON object
				// ("dict") instead of a list, and CHIP rejects it with
				// "Expected a list of items but got type dict". Re-index.
				return array_values( $filtered_pmw );
			}
		}
		if ( $this->supports( 'tokenization' ) ) {
			return array( 'visa', 'mastercard', 'maestro' ); // Return the allowed recurring card payment methods.
		}

		return null;
	}

	/**
	 * Check if order contains pre-order.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public function order_contains_pre_order( $order ) {
		if ( class_exists( 'WC_Pre_Orders_Order' ) ) {
			if ( WC_Pre_Orders_Order::order_contains_pre_order( $order ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if order requires payment tokenization.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public function order_requires_payment_tokenization( $order ) {
		if ( class_exists( 'WC_Pre_Orders_Order' ) ) {
			if ( WC_Pre_Orders_Order::order_requires_payment_tokenization( $order ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Process pre-order payments.
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public function process_pre_order_payments( $order ) {
		$tokens = WC_Payment_Tokens::get_order_tokens( $order->get_id() );
		if ( empty( $tokens ) ) {
			$order->update_status( 'failed' );
			$order->add_order_note( __( 'No card token available to charge.', 'chip-for-woocommerce' ) );
			return;
		}

		// Same selection as auto_charge(): the card must come from this gateway
		// and belong to the order's customer, and the check runs before
		// create_payment() so a refused charge leaves no unused purchase.
		$token       = null;
		$other_owner = false;
		foreach ( $tokens as $t ) {
			if ( $t->get_gateway_id() !== $this->id ) {
				continue;
			}
			if ( $this->token_belongs_to_customer( $t, $order->get_customer_id() ) ) {
				$token = $t;
				break;
			}
			$other_owner = true;
		}

		if ( ! $token || empty( $token->get_token() ) ) {
			$order->update_status( 'failed' );
			$order->add_order_note(
				$other_owner
					? __( 'Pre-order charge skipped: the saved card belongs to a different customer.', 'chip-for-woocommerce' )
					: __( 'No card token matching this gateway is available to charge.', 'chip-for-woocommerce' )
			);
			return;
		}

		$callback_url = add_query_arg( array( 'id' => $order->get_id() ), WC()->api_request_url( $this->id ) );
		if ( defined( 'CHIP_WOOCOMMERCE_OLD_URL_SCHEME' ) && CHIP_WOOCOMMERCE_OLD_URL_SCHEME ) {
			$callback_url = home_url( '/?wc-api=' . get_class( $this ) . '&id=' . $order->get_id() );
		}

		foreach ( $order->get_items() as $item_id => $item ) {
			$product = $item->get_product();
		}
		$total_pre_order_fee = WC_Pre_Orders_Product::get_pre_order_fee( $product );

		// TODO: Check if still require to minus total_pre_order_fee.
		$total = absint( $order->get_total() ) - absint( $total_pre_order_fee );

		$due_timestamp = $this->get_due_timestamp();

		$params = array(
			'success_callback' => $callback_url,
			'send_receipt'     => false,
			'creator_agent'    => 'WooCommerce: ' . CHIP_WOOCOMMERCE_MODULE_VERSION,
			'reference'        => $order->get_id(),
			'platform'         => 'woocommerce',
			'brand_id'         => $this->brand_id,
			'client'           => array(
				'email'     => $order->get_billing_email(),
				'full_name' => $this->filter_customer_full_name( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ),
			),
			'purchase'         => array(
				'timezone'       => $this->purchase_time_zone,
				'currency'       => $order->get_currency(),
				'language'       => $this->get_language(),
				'due_strict'     => 'yes' === $this->due_strict,
				'total_override' => (int) round( $total * 100 ),
				'products'       => array(),
			),
		);

		// Only set 'due' if a valid timestamp is returned.
		if ( null !== $due_timestamp ) {
			$params['due'] = $due_timestamp;
		}

		$items = $order->get_items();

		$use_total_override = false;
		foreach ( $items as $item ) {
			$price = round( $item->get_total() * 100 );
			$qty   = $item->get_quantity();

			if ( $price < 0 ) {
				$price = 0;
			}

			$qty_safe   = ( is_numeric( $qty ) && $qty > 0 ) ? (float) $qty : 1;
			$unit_price = (int) round( $price / $qty_safe );
			$qty_int    = max( 1, (int) $qty );

			if ( 0 === $unit_price ) {
				$use_total_override = true;
				break;
			}

			$params['purchase']['products'][] = array(
				'name'     => substr( $item->get_name(), 0, 256 ),
				'price'    => $unit_price,
				'quantity' => $qty_int,
			);
		}

		if ( $use_total_override ) {
			$params['purchase']['products'] = array(
				array(
					'name'  => 'Order #' . $order->get_id(),
					'price' => (int) round( $total * 100 ),
				),
			);
		}

		if ( has_filter( 'wc_' . $this->id . '_purchase_params' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_purchase_params', '2.0.0', 'chip_' . $this->id . '_purchase_params' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			$params = apply_filters( 'wc_' . $this->id . '_purchase_params', $params, $this );
		}
		$params = apply_filters( 'chip_' . $this->id . '_purchase_params', $params, $this );

		$chip    = $this->api();
		$params  = $this->with_single_attempt( $params );
		$payment = $chip->create_payment( $params );

		$order->add_order_note(
			/* translators: %1$s: CHIP Purchase ID */
			sprintf( __( 'Payment attempt with CHIP. Purchase ID: %1$s', 'chip-for-woocommerce' ), $payment['id'] )
		);

		$this->store_purchase_meta( $order, $payment );
		$order->save();

		if ( has_action( 'wc_' . $this->id . '_chip_purchase' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->id is not output.
			_deprecated_hook( 'wc_' . $this->id . '_chip_purchase', '2.0.0', 'chip_' . $this->id . '_chip_purchase' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Deprecated hook for backward compatibility.
			do_action( 'wc_' . $this->id . '_chip_purchase', $payment, $order->get_id() );
		}
		do_action( 'chip_' . $this->id . '_chip_purchase', $payment, $order->get_id() );

		if ( ! $this->get_lock( $order->get_id() ) ) {
			$order->update_status( 'failed' );
			$order->add_order_note( __( 'Pre-order charge skipped: another request is processing this order.', 'chip-for-woocommerce' ) );
			return;
		}

		$charge_payment = $chip->charge_payment( $payment['id'], array( 'recurring_token' => $token->get_token() ) );

		if ( is_array( $charge_payment ) && array_key_exists( '__all__', $charge_payment ) ) {
			$order->update_status( 'failed' );
			$error_messages = array_map(
				function ( $error ) {
					return isset( $error['message'] ) ? $error['message'] : '';
				},
				$charge_payment['__all__']
			);
			$error_details  = implode( '; ', array_filter( $error_messages ) );
			/* translators: %1$s: Error message details */
			$order->add_order_note( sprintf( __( 'Automatic charge attempt failed. Details: %1$s', 'chip-for-woocommerce' ), $error_details ) );
		} elseif ( is_array( $charge_payment ) && 'paid' === $charge_payment['status'] ) {
			$this->payment_complete( $order, $charge_payment );
			/* translators: %s: Transaction ID */
			$order->add_order_note( sprintf( __( 'Payment Successful by tokenization. Transaction ID: %s', 'chip-for-woocommerce' ), $payment['id'] ) );
		} else {
			$order->update_status( 'failed' );
			$order->add_order_note( __( 'Automatic charge attempt failed.', 'chip-for-woocommerce' ) );
		}

		/* translators: %1$s: Token ID */
		$order->add_order_note( sprintf( __( 'Token ID: %1$s', 'chip-for-woocommerce' ), $this->mask_payment_token( $token->get_token() ) ) );

		$this->release_lock( $order->get_id() );
	}

	/**
	 * Check if a public key is valid by attempting to parse it.
	 *
	 * @param string $public_key The public key to validate.
	 * @return bool True if the public key is valid, false otherwise.
	 */
	protected function is_valid_public_key( $public_key ) {
		if ( empty( $public_key ) ) {
			return false;
		}

		// Attempt to parse the public key.
		$key = openssl_pkey_get_public( $public_key );

		if ( false === $key ) {
			return false;
		}

		return true;
	}

	/**
	 * Get existing API configurations from other gateway instances.
	 *
	 * Returns an array of gateway IDs and their method titles for gateways
	 * that have both brand_id and secret_key configured.
	 *
	 * @return array Array of gateway_id => method_title pairs.
	 */
	protected function get_existing_api_configurations() {
		// Standard blocks plus any block the merchant created, so "Copy from
		// Existing" offers every configured CHIP gateway.
		$gateway_ids = Chip_Woocommerce_Payment_Blocks::gateway_ids();

		$configurations = array();

		foreach ( $gateway_ids as $gateway_id ) {
			// Skip current gateway.
			if ( $gateway_id === $this->id ) {
				continue;
			}

			$settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );

			// Check if this gateway has valid API credentials.
			// - Must have brand_id and secret_key.
			// - Public key must be parseable.
			// - Brand ID must be validated as valid.
			$has_credentials = ! empty( $settings['brand_id'] ) && ! empty( $settings['secret_key'] );
			$has_valid_key   = isset( $settings['public_key'] ) && $this->is_valid_public_key( $settings['public_key'] );
			$has_valid_brand = isset( $settings['brand_id_valid'] ) && 'yes' === $settings['brand_id_valid'];

			if ( $has_credentials && $has_valid_key && $has_valid_brand ) {
				$title                         = ! empty( $settings['title'] ) ? $settings['title'] : $gateway_id;
				$configurations[ $gateway_id ] = $title;
			}
		}

		return $configurations;
	}

	/**
	 * Get API configuration data (brand_id and secret_key) for all configured gateways.
	 *
	 * @return array Array of gateway_id => array('brand_id' => '', 'secret_key' => '') pairs.
	 */
	protected function get_api_configuration_data() {
		$gateway_ids = Chip_Woocommerce_Payment_Blocks::gateway_ids();

		$data = array();

		foreach ( $gateway_ids as $gateway_id ) {
			// Skip current gateway.
			if ( $gateway_id === $this->id ) {
				continue;
			}

			$settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );

			// Check if this gateway has valid API credentials.
			// - Must have brand_id and secret_key.
			// - Public key must be parseable.
			// - Brand ID must be validated as valid.
			$has_credentials = ! empty( $settings['brand_id'] ) && ! empty( $settings['secret_key'] );
			$has_valid_key   = isset( $settings['public_key'] ) && $this->is_valid_public_key( $settings['public_key'] );
			$has_valid_brand = isset( $settings['brand_id_valid'] ) && 'yes' === $settings['brand_id_valid'];

			if ( $has_credentials && $has_valid_key && $has_valid_brand ) {
				$data[ $gateway_id ] = array(
					'brand_id'   => $settings['brand_id'],
					'secret_key' => $settings['secret_key'],
				);
			}
		}

		return $data;
	}

	/**
	 * Store purchase meta data for an order.
	 *
	 * Stores the current payment payload and appends the purchase ID to history.
	 * This allows tracking multiple payment attempts for the same order.
	 *
	 * @param WC_Order $order   The order object.
	 * @param array    $payment The payment data from CHIP API.
	 * @param string   $meta_key_prefix Optional. The meta key prefix (gateway ID). Defaults to $this->id.
	 * @return void
	 */
	public function store_purchase_meta( $order, $payment, $meta_key_prefix = '' ) {
		if ( empty( $meta_key_prefix ) ) {
			$meta_key_prefix = $this->id;
		}

		// Store as current/latest purchase (backwards compatible).
		$order->update_meta_data( '_' . $meta_key_prefix . '_purchase', $payment );

		// Append purchase ID to history (only store IDs, not full payload).
		if ( isset( $payment['id'] ) ) {
			$history = $order->get_meta( '_' . $meta_key_prefix . '_purchase_ids', true );
			if ( ! is_array( $history ) ) {
				$history = array();
			}
			$history[] = $payment['id'];
			$order->update_meta_data( '_' . $meta_key_prefix . '_purchase_ids', array_unique( $history ) );
		}
	}
}
