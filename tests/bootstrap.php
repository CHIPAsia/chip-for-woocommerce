<?php
/**
 * PHPUnit bootstrap file for CHIP for WooCommerce tests.
 *
 * @package CHIP_For_WooCommerce
 */

// Define WordPress constants if not already defined.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// Stub WordPress functions used by the plugin at load time.
if ( ! function_exists( 'plugin_basename' ) ) {
	/**
	 * Stub for plugin_basename().
	 *
	 * @param string $file Plugin file path.
	 * @return string
	 */
	function plugin_basename( $file ) {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	/**
	 * Stub for plugin_dir_url().
	 *
	 * @param string $file Plugin file path.
	 * @return string
	 */
	function plugin_dir_url( $file ) {
		return 'http://example.com/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
	}
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	/**
	 * Stub for plugin_dir_path().
	 *
	 * @param string $file Plugin file path.
	 * @return string
	 */
	function plugin_dir_path( $file ) {
		return dirname( $file ) . '/';
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	/**
	 * Stub for trailingslashit().
	 *
	 * @param string $string String to ensure trailing slash.
	 * @return string
	 */
	function trailingslashit( $string ) {
		return rtrim( $string, '/' ) . '/';
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Stub for add_action().
	 *
	 * @param string   $tag      Action hook name.
	 * @param callable $callback Callback function.
	 * @param int      $priority Priority of the action.
	 * @param int      $accepted_args Number of accepted arguments.
	 * @return true
	 */
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Stub for do_action(). No actions are registered in tests.
	 *
	 * @param string $tag   Action hook name.
	 * @param mixed  ...$args Additional arguments.
	 * @return void
	 */
	function do_action( $tag, ...$args ) {}
}

if ( ! function_exists( 'is_admin' ) ) {
	/**
	 * Stub for is_admin().
	 *
	 * @return bool
	 */
	function is_admin() {
		return false;
	}
}

if ( ! function_exists( 'wp_doing_ajax' ) ) {
	/**
	 * Stub for wp_doing_ajax().
	 *
	 * @return bool
	 */
	function wp_doing_ajax() {
		return false;
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	/**
	 * Stub for wp_enqueue_script().
	 *
	 * @return void
	 */
	function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * Stub for add_query_arg().
	 *
	 * @param string|array $key   Query key or array of key => value.
	 * @param mixed        $value Query value.
	 * @param string       $url   Base URL.
	 * @return string
	 */
	function add_query_arg( $key, $value = false, $url = '' ) {
		if ( is_array( $key ) ) {
			$args = $key;
		} else {
			$args = array( $key => $value );
		}
		$separator = ( false === strpos( $url, '?' ) ) ? '?' : '&';
		return $url . $separator . http_build_query( $args );
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Stub for add_filter().
	 *
	 * @param string   $tag      Filter hook name.
	 * @param callable $callback Callback function.
	 * @param int      $priority Priority of the filter.
	 * @param int      $accepted_args Number of accepted arguments.
	 * @return true
	 */
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['__chip_test_filters'][ $tag ][ $priority ][] = $callback;

		return true;
	}
}

if ( ! function_exists( 'has_action' ) ) {
	/**
	 * Stub for has_action(). No actions are registered in tests.
	 *
	 * @param string        $tag               Action hook name.
	 * @param callable|bool $function_to_check Optional callback to check.
	 * @return bool|int
	 */
	function has_action( $tag, $function_to_check = false ) {
		return false;
	}
}

if ( ! class_exists( 'WC_Order' ) ) {
	/**
	 * Minimal WC_Order stub so gateway tests can mock it.
	 */
	class WC_Order {

		/** @var int Order id. */
		private $id = 0;

		/** @var array Order meta. */
		private $meta = array();

		/** @var string Order status. */
		private $status = 'pending';

		/** @var string Transaction id. */
		private $transaction_id = '';

		/** @var array Order notes. */
		public $notes = array();

		/** @var array Status transitions, in order. */
		public $status_log = array();

		/**
		 * Constructor.
		 *
		 * @param int $order_id Order id.
		 */
		public function __construct( $order_id = 0 ) {
			$this->id = (int) $order_id;
		}

		public function get_id() { return $this->id; }
		public function get_total() { return $GLOBALS['__chip_test_order_total'] ?? 0.0; }
		public function get_currency() { return $GLOBALS['__chip_test_order_currency'] ?? 'MYR'; }
		public function get_billing_email() { return $GLOBALS['__chip_test_order_billing']['email'] ?? ''; }
		public function get_billing_phone() { return $GLOBALS['__chip_test_order_billing']['phone'] ?? ''; }
		public function get_billing_first_name() { return $GLOBALS['__chip_test_order_billing']['first_name'] ?? ''; }
		public function get_billing_last_name() { return $GLOBALS['__chip_test_order_billing']['last_name'] ?? ''; }
		public function get_billing_address_1() { return ''; }
		public function get_billing_address_2() { return ''; }
		public function get_billing_country() { return ''; }
		public function get_billing_city() { return ''; }
		public function get_billing_postcode() { return ''; }
		public function get_billing_state() { return ''; }
		public function get_shipping_address_1() { return ''; }
		public function get_shipping_address_2() { return ''; }
		public function get_shipping_country() { return ''; }
		public function get_shipping_city() { return ''; }
		public function get_shipping_postcode() { return ''; }
		public function get_shipping_state() { return ''; }
		public function get_customer_note() { return ''; }
		public function get_user_id() { return $GLOBALS['__chip_test_order_user_id'] ?? 0; }
		public function get_customer_id() { return $GLOBALS['__chip_test_order_user_id'] ?? 0; }
		public function get_items() { return array(); }
		public function get_payment_method() { return $GLOBALS['__chip_test_order_payment_method'] ?? ''; }
		public function get_payment_method_title() { return ''; }
		public function get_order_number() { return $this->id; }

		/**
		 * Read order meta.
		 *
		 * @param string $key    Meta key.
		 * @param bool   $single Unused; the stub never stores arrays of values.
		 * @return mixed
		 */
		public function get_meta( $key, $single = true ) {
			return array_key_exists( $key, $this->meta ) ? $this->meta[ $key ] : '';
		}

		/**
		 * Write order meta.
		 *
		 * @param string $key   Meta key.
		 * @param mixed  $value Value.
		 * @return void
		 */
		public function update_meta_data( $key, $value ) {
			$this->meta[ $key ] = $value;
		}

		public function delete_meta_data( $key ) {
			unset( $this->meta[ $key ] );
		}

		/**
		 * Store the order (no-op; the stub is already in memory).
		 *
		 * @return void
		 */
		public function save() {}

		public function get_status() { return $this->status; }

		/**
		 * Status check.
		 *
		 * @param string|array $status Single status or list.
		 * @return bool
		 */
		public function has_status( $status ) {
			return in_array( $this->status, (array) $status, true );
		}

		/**
		 * Change status.
		 *
		 * @param string $status New status.
		 * @param string $note   Optional note.
		 * @return void
		 */
		public function update_status( $status, $note = '' ) {
			$this->status       = $status;
			$this->status_log[] = $status;
			if ( '' !== $note ) {
				$this->add_order_note( $note );
			}
		}

		/**
		 * Add an order note.
		 *
		 * @param string $note Note text.
		 * @return void
		 */
		public function add_order_note( $note ) {
			$this->notes[] = $note;
		}

		/**
		 * Complete payment.
		 *
		 * @param string $transaction_id Transaction id.
		 * @return void
		 */
		public function payment_complete( $transaction_id = '' ) {
			$this->transaction_id = $transaction_id;
			$this->status         = 'processing';
			$this->status_log[]   = 'processing';
		}

		public function set_transaction_id( $transaction_id ) { $this->transaction_id = $transaction_id; }
		public function get_transaction_id() { return $this->transaction_id; }
		public function is_paid() { return in_array( $this->status, array( 'processing', 'completed' ), true ); }
		public function get_checkout_order_received_url() { return 'http://example.com/order-received/' . $this->id . '/'; }
		public function get_order_key() { return $GLOBALS['__chip_test_order_key'] ?? ( 'wc_order_' . $this->id ); }
		public function get_checkout_payment_url( $on_checkout = false ) { return 'http://example.com/checkout/order-pay/' . $this->id . '/?pay_for_order=true&key=' . $this->get_order_key(); }
		public function get_cancel_order_url_raw() { return 'http://example.com/cancel/' . $this->id . '/'; }
	}
}

if ( ! class_exists( 'WC_HTTPS' ) ) {
	/**
	 * Minimal stub for WC_HTTPS.
	 */
	class WC_HTTPS {
		/**
		 * Stub for WC_HTTPS::force_https_url().
		 *
		 * @param string $url URL.
		 * @return string
		 */
		public static function force_https_url( $url ) {
			return $url;
		}
	}
}

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	/**
	 * Minimal stub for WC_Payment_Gateway so gateway class can be loaded.
	 */
	class WC_Payment_Gateway {

		/** @var string Gateway id. */
		public $id = '';

		/** @var string Gateway icon URL or HTML. */
		public $icon = '';

		/** @var array Features the gateway supports. */
		public $supports = array();

		/** @var bool Whether the gateway renders its own fields. */
		public $has_fields = false;

		/** @var string Checkout title. */
		public $title = '';

		/** @var string Admin method title. */
		public $method_title = '';

		/** @var string Admin method description. */
		public $method_description = '';

		/** @var string Checkout description shown under the payment method. */
		public $description = '';

		/** @var string Whether the gateway is enabled ('yes'/'no'). */
		public $enabled = 'no';

		/** @var array Saved settings. */
		public $settings = array();

		/** @var array Settings form fields. */
		public $form_fields = array();

		/** @var string Settings field name prefix. */
		public $plugin_id = 'woocommerce_';

		/**
		 * Stub for WC_Settings_API::get_field_key().
		 *
		 * @param string $key Field key.
		 * @return string
		 */
		public function get_field_key( $key ) {
			return $this->plugin_id . $this->id . '_' . $key;
		}

		/**
		 * Stub for WC_Settings_API::get_tooltip_html(). Settings screens are not
		 * rendered in tests, so a tooltip is just an empty string.
		 *
		 * @param array $data Field data.
		 * @return string
		 */
		public function get_tooltip_html( $data ) {
			return '';
		}

		/**
		 * Stub for WC_Settings_API::get_custom_attribute_html().
		 *
		 * @param array $data Field data.
		 * @return string
		 */
		public function get_custom_attribute_html( $data ) {
			$attributes = array();
			if ( ! empty( $data['custom_attributes'] ) && is_array( $data['custom_attributes'] ) ) {
				foreach ( $data['custom_attributes'] as $name => $value ) {
					$attributes[] = esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
				}
			}
			return implode( ' ', $attributes );
		}

		/**
		 * Stub for WC_Settings_API::get_description_html().
		 *
		 * @param array $data Field data.
		 * @return string
		 */
		public function get_description_html( $data ) {
			if ( empty( $data['description'] ) ) {
				return '';
			}
			return '<p class="description">' . wp_kses_post( $data['description'] ) . '</p>';
		}

		/**
		 * Stub for WC_Settings_API::init_settings().
		 *
		 * @return void
		 */
		public function init_settings() {
			$settings       = get_option( $this->get_option_key(), array() );
			$this->settings = is_array( $settings ) ? $settings : array();
		}

		/**
		 * Stub for WC_Settings_API::get_option_key().
		 *
		 * @return string
		 */
		public function get_option_key() {
			return 'woocommerce_' . $this->id . '_settings';
		}

		/**
		 * Stub for WC_Settings_API::get_option().
		 *
		 * Mirrors WooCommerce: stored value first, then the form-field default
		 * when one is non-empty, then the caller's fallback.
		 *
		 * @param string $key         Setting name.
		 * @param mixed  $empty_value Fallback.
		 * @return mixed
		 */
		public function get_option( $key, $empty_value = null ) {
			if ( empty( $this->settings ) ) {
				$this->init_settings();
			}

			if ( ! isset( $this->settings[ $key ] ) ) {
				$form_fields = isset( $this->form_fields ) ? $this->form_fields : array();
				if ( isset( $form_fields[ $key ]['default'] ) && ! empty( $form_fields[ $key ]['default'] ) ) {
					return $form_fields[ $key ]['default'];
				}
				return $empty_value;
			}

			return $this->settings[ $key ];
		}

		/**
		 * Stub for WC_Settings_API::update_option().
		 *
		 * @param string $key   Setting name.
		 * @param mixed  $value Value.
		 * @return bool
		 */
		public function update_option( $key, $value ) {
			$this->settings[ $key ] = $value;
			return update_option( $this->get_option_key(), $this->settings );
		}

		/**
		 * Stub for WC_Payment_Gateway::get_title().
		 *
		 * @return string
		 */
		public function get_title() {
			return isset( $this->title ) ? $this->title : '';
		}

		/**
		 * Stub for WC_Payment_Gateway::get_method_title().
		 *
		 * @return string
		 */
		public function get_method_title() {
			return isset( $this->method_title ) ? $this->method_title : '';
		}

		/**
		 * Stub for WC_Payment_Gateway::get_method_description().
		 *
		 * @return string
		 */
		public function get_method_description() {
			return isset( $this->method_description ) ? $this->method_description : '';
		}

		/**
		 * Stub for WC_Payment_Gateway::is_available().
		 *
		 * @return bool
		 */
		public function is_available() {
			return isset( $this->enabled ) && 'yes' === $this->enabled;
		}

		/**
		 * Stub for WC_Payment_Gateway::supports().
		 *
		 * @param string $feature Feature name.
		 * @return bool
		 */
		public function supports( $feature ) {
			return in_array( $feature, $this->supports ?? array(), true );
		}

		/**
		 * Stub for WC_Payment_Gateway::get_description().
		 *
		 * @return string
		 */
		public function get_description() {
			return isset( $this->description ) ? $this->description : '';
		}

		/**
		 * Stub for WC_Payment_Gateway::tokenization_script().
		 *
		 * @return void
		 */
		public function tokenization_script() {}

		/**
		 * Stub for WC_Payment_Gateway::saved_payment_methods().
		 *
		 * @return void
		 */
		public function saved_payment_methods() {}

		/**
		 * Stub for WC_Payment_Gateway::get_tokens().
		 *
		 * @return array
		 */
		public function get_tokens() {
			return array();
		}

		/**
		 * Stub for WC_Payment_Gateway::save_payment_method_checkbox().
		 *
		 * @return void
		 */
		public function save_payment_method_checkbox() {}

		/**
		 * Stub for WC_Payment_Gateway::get_return_url().
		 *
		 * @param WC_Order|null $order Order.
		 * @return string
		 */
		public function get_return_url( $order = null ) {
			return 'http://example.com/thank-you/';
		}
	}
}

// Minimal stub for the WooCommerce Blocks payment method type so the
// blocks-support class can be loaded by the test suite.
if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
	eval( <<<'PHP'
	namespace Automattic\WooCommerce\Blocks\Payments\Integrations {
		abstract class AbstractPaymentMethodType {
			protected $name     = '';
			protected $settings = array();
			protected function get_setting( $name, $default = '' ) {
				return isset( $this->settings[ $name ] ) ? $this->settings[ $name ] : $default;
			}
			public function get_name() { return $this->name; }
			public function is_active() { return true; }
			public function get_payment_method_script_handles() { return array(); }
			public function get_payment_method_script_handles_for_admin() { return $this->get_payment_method_script_handles(); }
			public function get_supported_features() { return array( 'products' ); }
			public function get_payment_method_data() { return array(); }
			public function get_script_handles() { return $this->get_payment_method_script_handles(); }
			public function get_editor_script_handles() { return $this->get_payment_method_script_handles_for_admin(); }
			public function get_script_data() { return $this->get_payment_method_data(); }
		}
	}
PHP
	);
}

if ( ! class_exists( 'WC_Logger' ) ) {
	/**
	 * Minimal stub for WC_Logger so logger class can be loaded.
	 */
	class WC_Logger {
		public function notice( $message, $context = array() ) {}
		public function info( $message, $context = array() ) {}
		public function error( $message, $context = array() ) {}
		public function debug( $message, $context = array() ) {}
	}
}

// In-memory transient storage for tests.
if ( ! isset( $GLOBALS['__chip_test_transients'] ) ) {
	$GLOBALS['__chip_test_transients'] = array();
}

// WordPress time constants used by the gateway at test time.
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		return $GLOBALS['__chip_test_transients'][ $key ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiry = 0 ) {
		$GLOBALS['__chip_test_transients'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) {
		unset( $GLOBALS['__chip_test_transients'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'get_woocommerce_currency' ) ) {
	function get_woocommerce_currency() {
		return $GLOBALS['__chip_test_currency'] ?? 'MYR';
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return $GLOBALS['__chip_test_options'][ $key ] ?? $default;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Stub for the WordPress __() translation function.
	 *
	 * @param string $text   Text to translate.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function __( $text, $domain = '' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Stub for the WordPress esc_html__() translation function.
	 *
	 * @param string $text   Text to translate.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function esc_html__( $text, $domain = '' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * Stub for the WordPress esc_attr__() translation function.
	 *
	 * @param string $text   Text to translate.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function esc_attr__( $text, $domain = '' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Stub for the WordPress esc_attr() function.
	 *
	 * @param string $text Text to escape.
	 * @return string
	 */
	function esc_attr( $text ) {
		return $text;
	}
}

if ( ! function_exists( 'WC' ) ) {
	/**
	 * Minimal WC() stub object with an api_request_url() method.
	 */
	if ( ! class_exists( 'Chip_Test_WC' ) ) {
		class Chip_Test_WC {
			public $session;
			public $cart;

			public function __construct() {
				$this->session = new Chip_Test_Session();
				$this->cart    = new Chip_Test_Cart();
			}

			public function api_request_url( $id ) {
				return 'http://example.com/wc-api/' . $id . '/';
			}

			public function payment_gateways() {
				return new Chip_Test_Payment_Gateways();
			}

			public function queue() {
				return new Chip_Test_Queue();
			}
		}

		/**
		 * Minimal Action Scheduler queue stub.
		 */
		if ( ! class_exists( 'Chip_Test_Queue' ) ) {
			class Chip_Test_Queue {
				public function schedule_single( $time, $hook, $args = array(), $group = '' ) {
					return 1;
				}
			}
		}
	}

	/**
	 * Minimal session stub with get()/set() methods.
	 */
	if ( ! class_exists( 'Chip_Test_Session' ) ) {
		class Chip_Test_Session {
			public function get( $key, $default = null ) {
				if ( isset( $GLOBALS['__chip_test_session_get'][ $key ] ) ) {
					return $GLOBALS['__chip_test_session_get'][ $key ];
				}
				return $GLOBALS['__chip_test_chosen_payment_method'] ?? $default;
			}

			public function set( $key, $value ) {
				$GLOBALS['__chip_test_session_data'][ $key ] = $value;
			}
		}
	}

	/**
	 * Minimal payment gateways stub exposing payment_gateways().
	 */
	if ( ! class_exists( 'Chip_Test_Payment_Gateways' ) ) {
		class Chip_Test_Payment_Gateways {
			public function payment_gateways() {
				return $GLOBALS['__chip_test_payment_gateways'] ?? array();
			}
		}
	}

	/**
	 * Minimal cart stub with add_fee() and get_total().
	 */
	if ( ! class_exists( 'Chip_Test_Cart' ) ) {
		class Chip_Test_Cart {
			public $fees = array();
			public $total = 0;
			public $cart_contents_total = 0;

			public function add_fee( $name, $amount ) {
				$this->fees[] = array( 'name' => $name, 'amount' => $amount );
			}

			public function get_total() {
				return $this->total;
			}

			public function get_cart_contents_total() {
				return $this->cart_contents_total;
			}

			public function empty_cart() {
				$this->fees = array();
			}
		}
	}

	/**
	 * Stub for the WC() helper.
	 *
	 * @return Chip_Test_WC
	 */
	function WC() {
		return new Chip_Test_WC();
	}
}

if ( ! function_exists( 'is_checkout' ) ) {
	/**
	 * Stub for is_checkout(). Defaults to true (payment_fields tests
	 * exercise the checkout context); individual tests can flip the
	 * global to simulate other pages.
	 *
	 * @return bool
	 */
	function is_checkout() {
		return $GLOBALS['__chip_test_is_checkout'] ?? true;
	}
}

if ( ! function_exists( 'is_add_payment_method_page' ) ) {
	/**
	 * Stub for is_add_payment_method_page().
	 *
	 * @return bool
	 */
	function is_add_payment_method_page() {
		return $GLOBALS['__chip_test_is_add_payment_method_page'] ?? false;
	}
}

if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
	/**
	 * Stub for is_wc_endpoint_url().
	 *
	 * @param string|false $endpoint Endpoint to check.
	 * @return bool
	 */
	function is_wc_endpoint_url( $endpoint = false ) {
		$order_pay = $GLOBALS['__chip_test_is_order_pay'] ?? false;
		if ( false === $endpoint ) {
			return $order_pay;
		}
		return 'order-pay' === $endpoint && $order_pay;
	}
}

if ( ! function_exists( 'woocommerce_form_field' ) ) {
	/**
	 * Stub for woocommerce_form_field(). Records the emitted field so
	 * tests can assert the unified dropdown was rendered.
	 *
	 * @param string $key    Field key.
	 * @param array  $args   Field arguments.
	 * @param mixed  $value  Field value.
	 * @return string
	 */
	function woocommerce_form_field( $key, $args, $value = null ) {
		if ( ! isset( $GLOBALS['__chip_test_form_fields'] ) ) {
			$GLOBALS['__chip_test_form_fields'] = array();
		}
		$GLOBALS['__chip_test_form_fields'][ $key ] = $args;
		return '';
	}
}

if ( ! function_exists( 'wc_add_notice' ) ) {
	/**
	 * Stub for wc_add_notice(). Records notices so tests can assert them.
	 *
	 * @param string $message Notice message.
	 * @param string $type    Notice type.
	 * @return void
	 */
	function wc_add_notice( $message, $type = 'success' ) {
		if ( ! isset( $GLOBALS['__chip_test_notices'] ) ) {
			$GLOBALS['__chip_test_notices'] = array();
		}
		$GLOBALS['__chip_test_notices'][] = array(
			'message' => $message,
			'type'    => $type,
		);
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * Stub for home_url().
	 *
	 * @param string $path Path.
	 * @return string
	 */
	function home_url( $path = '' ) {
		return 'http://example.com' . $path;
	}
}

if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	/**
	 * Stub for wc_get_page_permalink().
	 *
	 * @param string $page Page slug.
	 * @return string
	 */
	function wc_get_page_permalink( $page = 'shop' ) {
		return 'http://example.com/' . $page . '/';
	}
}

if ( ! function_exists( 'wc_notice_count' ) ) {
	/**
	 * Stub for wc_notice_count().
	 *
	 * @param string $type Notice type to count.
	 * @return int
	 */
	function wc_notice_count( $type = '' ) {
		$notices = isset( $GLOBALS['__chip_test_notices'] ) ? $GLOBALS['__chip_test_notices'] : array();
		if ( '' === $type ) {
			return count( $notices );
		}
		return count(
			array_filter(
				$notices,
				static function ( $notice ) use ( $type ) {
					return $notice['type'] === $type;
				}
			)
		);
	}
}

if ( ! function_exists( 'has_filter' ) ) {
	/**
	 * Stub for has_filter(). No filters are registered in tests.
	 *
	 * @param string   $tag     Filter hook name.
	 * @param callable $function_to_check Optional callback to check.
	 * @return bool
	 */
	function has_filter( $tag, $function_to_check = false ) {
		return false;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Stub for apply_filters(). Returns the value unchanged.
	 *
	 * @param string $tag    Filter hook name.
	 * @param mixed  $value  Value to filter.
	 * @param mixed  ...$args Additional arguments.
	 * @return mixed
	 */
	function apply_filters( $tag, $value, ...$args ) {
		if ( empty( $GLOBALS['__chip_test_filters'][ $tag ] ) ) {
			return $value;
		}

		$hooks = $GLOBALS['__chip_test_filters'][ $tag ];
		ksort( $hooks );

		foreach ( $hooks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$value = call_user_func_array( $callback, array_merge( array( $value ), $args ) );
			}
		}

		return $value;
	}
}

if ( ! function_exists( 'wc_print_r' ) ) {
	/**
	 * Stub for wc_print_r(). Returns a string representation of the value.
	 *
	 * @param mixed $value Value to print.
	 * @param bool  $return Whether to return the string.
	 * @return string
	 */
	function wc_print_r( $value, $return = false ) {
		return print_r( $value, true );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Stub for sanitize_text_field(). Returns the input unchanged.
	 *
	 * @param string $str String to sanitize.
	 * @return string
	 */
	function sanitize_text_field( $str ) {
		return is_string( $str ) ? trim( $str ) : '';
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * Stub for wp_unslash(). Returns the input unchanged.
	 *
	 * @param mixed $value Value to unslash.
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return $value;
	}
}

if ( ! function_exists( 'wp_remote_request' ) ) {
	/**
	 * Stub for wp_remote_request(). Returns a WP_Error so callers see a
	 * failed request without actually hitting the network.
	 *
	 * @param string $url  URL.
	 * @param array  $args Args.
	 * @return WP_Error
	 */
	function wp_remote_request( $url, $args = array() ) {
		return new WP_Error( 'http_request_failed', 'Stub: no network in tests.' );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/**
	 * Stub for wp_remote_retrieve_body(). Returns empty string.
	 *
	 * @param mixed $response Response.
	 * @return string
	 */
	function wp_remote_retrieve_body( $response ) {
		return '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/**
	 * Stub for wp_remote_retrieve_response_code(). Returns 0.
	 *
	 * @param mixed $response Response.
	 * @return int
	 */
	function wp_remote_retrieve_response_code( $response ) {
		return 0;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error stub for tests.
	 */
	class WP_Error {
		public $errors = array();
		public $error_data = array();
		public function __construct( $code = '', $message = '', $data = null ) {
			$this->errors[ $code ][] = $message;
			if ( null !== $data ) {
				$this->error_data[ $code ] = $data;
			}
		}
		public function get_error_message() {
			foreach ( $this->errors as $code => $messages ) {
				return $messages[0];
			}
			return '';
		}

		/**
		 * Stub for WP_Error::get_error_code().
		 *
		 * @return string
		 */
		public function get_error_code() {
			$codes = array_keys( $this->errors );

			return $codes ? $codes[0] : '';
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Stub for is_wp_error(). Returns true for WP_Error instances.
	 *
	 * @param mixed $thing Thing to check.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_register_script' ) ) {
	/**
	 * Stub for wp_register_script() in tests. Records the registration
	 * but does not enqueue anything.
	 *
	 * @return void
	 */
	function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = false ) {
		if ( ! isset( $GLOBALS['__chip_test_scripts'] ) ) {
			$GLOBALS['__chip_test_scripts'] = array();
		}
		$GLOBALS['__chip_test_scripts'][ $handle ] = array(
			'src'  => $src,
			'deps' => $deps,
			'ver'  => $ver,
		);
	}
}

if ( ! function_exists( 'wp_localize_script' ) ) {
	/**
	 * Stub for wp_localize_script() in tests.
	 *
	 * @return void
	 */
	function wp_localize_script( $handle, $object_name, $data ) {
		if ( ! isset( $GLOBALS['__chip_test_localized'] ) ) {
			$GLOBALS['__chip_test_localized'] = array();
		}
		$GLOBALS['__chip_test_localized'][ $handle ][ $object_name ] = $data;
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	/**
	 * Stub for wp_parse_args(). Merges defaults into args.
	 *
	 * @param array|object $args     Arguments to parse.
	 * @param array        $defaults Default values.
	 * @return array
	 */
	function wp_parse_args( $args, $defaults = array() ) {
		$args = (array) $args;
		return array_merge( $defaults, $args );
	}
}

if ( ! function_exists( 'wp_kses' ) ) {
	/**
	 * Stub for wp_kses(). Returns the input unchanged.
	 *
	 * @param string $html  HTML to sanitize.
	 * @param array  $allowed Allowed HTML tags.
	 * @return string
	 */
	function wp_kses( $html, $allowed = array() ) {
		return $html;
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	/**
	 * Stub for wp_kses_post(). Returns the input unchanged.
	 *
	 * @param string $html HTML to sanitize.
	 * @return string
	 */
	function wp_kses_post( $html ) {
		return $html;
	}
}

if ( ! function_exists( 'rest_url' ) ) {
	/**
	 * Stub for rest_url() in tests.
	 *
	 * @param string $path Optional REST path.
	 * @return string
	 */
	function rest_url( $path = '' ) {
		return 'http://example.com/wp-json/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	/**
	 * Stub for wp_create_nonce() in tests. Returns a fixed string.
	 *
	 * @return string
	 */
	function wp_create_nonce( $action = '' ) {
		return 'test_nonce';
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	/**
	 * Stub for is_user_logged_in() in tests. Returns false by default.
	 *
	 * @return bool
	 */
	function is_user_logged_in() {
		return $GLOBALS['__chip_test_is_user_logged_in'] ?? false;
	}
}

// ---- Stubs for the admin saved-card metabox (class-chip-woocommerce-admin-token.php) ----

if ( ! function_exists( 'get_current_screen' ) ) {
	/**
	 * Stub for get_current_screen(). Returns an object with an id property
	 * driven by a test global so metabox registration can be asserted.
	 *
	 * @return object|null
	 */
	function get_current_screen() {
		if ( isset( $GLOBALS['__chip_test_screen_id'] ) ) {
			return (object) array( 'id' => $GLOBALS['__chip_test_screen_id'] );
		}
		return null;
	}
}

if ( ! function_exists( 'wc_get_page_screen_id' ) ) {
	/**
	 * Stub for wc_get_page_screen_id(). Returns the raw type (legacy path).
	 *
	 * @param string $object_type Object type.
	 * @return string
	 */
	function wc_get_page_screen_id( $object_type ) {
		return $object_type;
	}
}

if ( ! function_exists( 'add_meta_box' ) ) {
	/**
	 * Stub for add_meta_box(). Records the registration for assertions.
	 *
	 * @return void
	 */
	function add_meta_box( $id, $title, $callback, $screen, $context = 'advanced', $priority = 'default' ) {
		$GLOBALS['__chip_test_meta_boxes'][ $id ] = array(
			'title'    => $title,
			'screen'   => $screen,
			'context'  => $context,
			'priority' => $priority,
		);
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	/**
	 * Stub for wp_nonce_field().
	 *
	 * @return void
	 */
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {}
}

if ( ! function_exists( 'selected' ) ) {
	/**
	 * Stub for selected().
	 *
	 * @return string
	 */
	function selected( $selected, $current = true, $echo = true ) {
		return (string) $selected === (string) $current ? ' selected="selected"' : '';
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Stub for esc_html().
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_html( $text ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	/**
	 * Stub for esc_html_e().
	 *
	 * @return void
	 */
	function esc_html_e( $text, $domain = '' ) {}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	/**
	 * Stub for wp_verify_nonce(). Driven by a test global.
	 *
	 * @param string $nonce  Nonce.
	 * @param string $action Action.
	 * @return bool
	 */
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return $GLOBALS['__chip_test_nonce_valid'] ?? false;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Stub for current_user_can(). Driven by a test global.
	 *
	 * The calls are recorded in `__chip_test_current_user_can_calls` so a test
	 * can assert which capability and object were asked about; answering from a
	 * single global for every capability would let a wrong capability pass.
	 *
	 * @param string $capability Capability.
	 * @param mixed  $object_id  Optional object the capability is checked against.
	 * @return bool
	 */
	function current_user_can( $capability, $object_id = null ) {
		$GLOBALS['__chip_test_current_user_can_calls'][] = array( $capability, $object_id );

		return $GLOBALS['__chip_test_can_edit_orders'] ?? false;
	}
}

if ( ! function_exists( 'wcs_is_subscription' ) ) {
	/**
	 * Stub for wcs_is_subscription(). Driven by a test global.
	 *
	 * @param int $id Object ID.
	 * @return bool
	 */
	function wcs_is_subscription( $id ) {
		return $GLOBALS['__chip_test_is_subscription'] ?? false;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Stub for absint().
	 *
	 * @param mixed $maybeint Value.
	 * @return int
	 */
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	/**
	 * Stub for wp_get_current_user(). Returns an object with display_name.
	 *
	 * @return object
	 */
	function wp_get_current_user() {
		return (object) array(
			'display_name' => 'admin',
			'user_email'   => 'admin@example.com',
		);
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Stub for get_current_user_id(). Defaults to user 7; tests that need
	 * another viewer set $GLOBALS['__chip_test_current_user_id'].
	 *
	 * @return int
	 */
	function get_current_user_id() {
		return (int) ( $GLOBALS['__chip_test_current_user_id'] ?? 7 );
	}
}

if ( ! function_exists( 'wc_clean' ) ) {
	/**
	 * Stub for wc_clean().
	 *
	 * @param mixed $var Value to clean.
	 * @return mixed
	 */
	function wc_clean( $var ) {
		if ( is_array( $var ) ) {
			return array_map( 'wc_clean', $var );
		}

		return is_scalar( $var ) ? sanitize_text_field( $var ) : $var;
	}
}

if ( ! class_exists( 'WC_Customer' ) ) {
	/**
	 * Minimal WC_Customer stub for the subscription payment-method flows.
	 */
	class WC_Customer {
		public function __construct( $customer_id = 0 ) {}
		public function get_first_name() { return 'Test'; }
		public function get_last_name() { return 'Customer'; }
	}
}

if ( ! function_exists( 'wcs_get_subscription' ) ) {
	/**
	 * Stub for wcs_get_subscription(). Driven by `__chip_test_subscription`
	 * (single subscription) or `__chip_test_subscriptions` (id => subscription
	 * map), and null when neither holds the id.
	 *
	 * @param int $id Subscription ID.
	 * @return object|null
	 */
	function wcs_get_subscription( $id ) {
		if ( isset( $GLOBALS['__chip_test_subscriptions'][ $id ] ) ) {
			return $GLOBALS['__chip_test_subscriptions'][ $id ];
		}

		return $GLOBALS['__chip_test_subscription'] ?? null;
	}
}

if ( ! class_exists( 'WCS_Customer_Store' ) ) {
	/**
	 * Minimal WCS_Customer_Store stub. Returns the ids in
	 * `__chip_test_subscription_ids` and counts the lookups.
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

			return $GLOBALS['__chip_test_subscription_ids'] ?? array();
		}
	}
}

if ( ! class_exists( 'WC_Payment_Token_CC' ) ) {
	/**
	 * Minimal saved-card token stub for the charge paths.
	 */
	class WC_Payment_Token_CC {

		/**
		 * Stub for get_token().
		 *
		 * @return string
		 */
		public function get_token() {
			return '';
		}
	}
}

if ( ! class_exists( 'WC_Payment_Tokens' ) ) {
	/**
	 * Minimal WC_Payment_Tokens stub for the admin metabox tests.
	 */
	class WC_Payment_Tokens {
		/**
		 * Stub for get_customer_tokens().
		 *
		 * @param int    $customer_id Customer ID.
		 * @param string $gateway_id  Gateway ID.
		 * @return array
		 */
		public static function get_customer_tokens( $customer_id, $gateway_id = '' ) {
			$tokens = $GLOBALS['__chip_test_customer_tokens'] ?? array();
			if ( '' === $gateway_id ) {
				return $tokens;
			}
			return array_values(
				array_filter(
					$tokens,
					static function ( $token ) use ( $gateway_id ) {
						return $token->get_gateway_id() === $gateway_id;
					}
				)
			);
		}

		/**
		 * Stub for get_order_tokens().
		 *
		 * @param int $order_id Order ID.
		 * @return array
		 */
		public static function get_order_tokens( $order_id ) {
			return $GLOBALS['__chip_test_order_tokens'] ?? array();
		}

		/**
		 * Stub for get().
		 *
		 * @param int $token_id Token ID.
		 * @return object|null
		 */
		public static function get( $token_id ) {
			$tokens = $GLOBALS['__chip_test_customer_tokens'] ?? array();
			foreach ( $tokens as $token ) {
				if ( (string) $token->get_id() === (string) $token_id ) {
					return $token;
				}
			}
			return null;
		}
	}
}

if ( ! class_exists( 'WC_Data_Store' ) ) {
	/**
	 * Minimal WC_Data_Store stub for the admin metabox tests.
	 */
	class WC_Data_Store {
		/**
		 * Stub for load().
		 *
		 * @param string $type Data store type.
		 * @return object
		 */
		public static function load( $type ) {
			return new class() {
				/**
				 * Stub for update_payment_token_ids().
				 *
				 * @return void
				 */
				public function update_payment_token_ids( $order, $ids ) {}
			};
		}
	}
}

/**
 * Stub for update_option(). Options are kept in the in-memory store the
 * get_option() stub reads, so a test can seed and assert real option writes.
 *
 * @param string $key   Option name.
 * @param mixed  $value Option value.
 * @return bool
 */
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value ) {
		// Tests can simulate a storage failure for one option key or prefix.
		if ( isset( $GLOBALS['__chip_test_fail_option_update'] ) && $GLOBALS['__chip_test_fail_option_update'] === $key ) {
			return false;
		}

		if ( isset( $GLOBALS['__chip_test_fail_option_update_prefix'] ) && 0 === strpos( $key, $GLOBALS['__chip_test_fail_option_update_prefix'] ) ) {
			return false;
		}

		$GLOBALS['__chip_test_options'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	/**
	 * Stub for delete_option().
	 *
	 * @param string $key Option name.
	 * @return bool
	 */
	function delete_option( $key ) {
		unset( $GLOBALS['__chip_test_options'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Stub for sanitize_key().
	 *
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Stub for esc_url().
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url( $url ) {
		return $url;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Stub for esc_url_raw().
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url_raw( $url ) {
		return trim( (string) $url );
	}
}

if ( ! function_exists( 'disabled' ) ) {
	/**
	 * Stub for disabled().
	 *
	 * @param mixed $helper        Whether the control is disabled.
	 * @param mixed $current       Value to compare against (unused).
	 * @param bool  $display       Whether to echo.
	 * @return string
	 */
	function disabled( $helper, $current = true, $display = true ) {
		$result = (string) $helper === (string) $current ? " disabled='disabled'" : '';
		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
		}
		return $result;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Stub for absint().
	 *
	 * @param mixed $maybeint Value to convert.
	 * @return int
	 */
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'wp_attachment_is_image' ) ) {
	/**
	 * Stub for wp_attachment_is_image().
	 *
	 * Media-library attachments are registered in
	 * $GLOBALS['__chip_test_attachments'][ id ] = array( 'url' => ..., 'is_image' => bool ).
	 *
	 * @param int|string $post Attachment id.
	 * @return bool
	 */
	function wp_attachment_is_image( $post = null ) {
		$attachments = isset( $GLOBALS['__chip_test_attachments'] ) ? $GLOBALS['__chip_test_attachments'] : array();
		$id          = absint( $post );

		return isset( $attachments[ $id ] ) && ! empty( $attachments[ $id ]['image'] );
	}
}

if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	/**
	 * Stub for wp_get_attachment_image_url().
	 *
	 * @param int    $attachment_id Attachment id.
	 * @param string $size          Image size (unused).
	 * @param bool   $icon          Icon fallback (unused).
	 * @return string|false
	 */
	function wp_get_attachment_image_url( $attachment_id, $size = 'thumbnail', $icon = false ) {
		$attachments = isset( $GLOBALS['__chip_test_attachments'] ) ? $GLOBALS['__chip_test_attachments'] : array();
		$id          = absint( $attachment_id );

		return isset( $attachments[ $id ] ) ? $attachments[ $id ]['url'] : false;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * Stub for wp_strip_all_tags().
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * Stub for wp_json_encode().
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

if ( ! function_exists( 'wp_add_inline_script' ) ) {
	/**
	 * Stub for wp_add_inline_script().
	 *
	 * Records the inline payload so a test can assert what is printed before a
	 * script handle runs.
	 *
	 * @param string $handle   Script handle.
	 * @param string $data     Inline script.
	 * @param string $position 'before' or 'after'.
	 * @return bool
	 */
	function wp_add_inline_script( $handle, $data, $position = 'after' ) {
		$GLOBALS['__chip_test_inline_scripts'][ $handle ][ $position ][] = $data;
		return true;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	/**
	 * Stub for admin_url().
	 *
	 * @param string $path Path relative to wp-admin.
	 * @return string
	 */
	function admin_url( $path = '' ) {
		return 'http://example.com/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'plugins_url' ) ) {
	/**
	 * Stub for plugins_url().
	 *
	 * @param string $path Path relative to the plugin.
	 * @return string
	 */
	function plugins_url( $path = '' ) {
		return 'http://example.com/wp-content/plugins/chip-for-woocommerce/' . ltrim( (string) $path, '/' );
	}
}

/**
 * Thrown by the wp_die() stub so a handler test can assert on a refusal.
 */
class Chip_Test_WpDie_Exception extends Exception {

	/** @var array wp_die() arguments. */
	public $die_args = array();

	/**
	 * Constructor.
	 *
	 * @param string $message Message passed to wp_die().
	 * @param array  $args    wp_die() arguments.
	 */
	public function __construct( $message, $args = array() ) {
		parent::__construct( (string) $message );
		$this->die_args = (array) $args;
	}
}

/**
 * Thrown by the wp_safe_redirect() stub so a handler test can stop cleanly
 * where the real code would redirect and exit.
 */
class Chip_Test_Redirect_Exception extends Exception {

	/** @var string Redirect target. */
	public $url = '';

	/**
	 * Constructor.
	 *
	 * @param string $url Redirect target.
	 */
	public function __construct( $url ) {
		parent::__construct( 'redirect: ' . $url );
		$this->url = $url;
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	/**
	 * Stub for wp_die(): always throws instead of terminating the test process.
	 *
	 * @param string $message Message.
	 * @param string $title   Title.
	 * @param array  $args    Arguments, including the HTTP status.
	 * @return void
	 * @throws Chip_Test_WpDie_Exception Always.
	 */
	function wp_die( $message = '', $title = '', $args = array() ) {
		throw new Chip_Test_WpDie_Exception( $message, $args );
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	/**
	 * Stub for wp_safe_redirect().
	 *
	 * @param string $url Redirect target.
	 * @return void
	 * @throws Chip_Test_Redirect_Exception Always.
	 */
	function wp_safe_redirect( $url = '' ) {
		throw new Chip_Test_Redirect_Exception( $url );
	}
}

if ( ! function_exists( 'clean_post_cache' ) ) {
	/**
	 * Stub for clean_post_cache().
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	function clean_post_cache( $post_id ) {}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	/**
	 * Stub for wc_get_order(): returns the order registered by the test.
	 *
	 * @param int $order_id Order id.
	 * @return WC_Order|false
	 */
	function wc_get_order( $order_id ) {
		$order = $GLOBALS['__chip_test_order'] ?? false;

		if ( $order && (int) $order->get_id() === (int) $order_id ) {
			return $order;
		}

		return false;
	}
}

/**
 * Stub for the WooCommerce Pre-Orders helper, driven by test globals.
 */
if ( ! class_exists( 'WC_Pre_Orders_Order' ) ) {
	class WC_Pre_Orders_Order {

		/**
		 * Whether the order contains a pre-order.
		 *
		 * @param WC_Order $order Order.
		 * @return bool
		 */
		public static function order_contains_pre_order( $order ) {
			return $GLOBALS['__chip_test_is_pre_order'] ?? false;
		}

		/**
		 * Whether the pre-order needs a payment token.
		 *
		 * @param WC_Order $order Order.
		 * @return bool
		 */
		public static function order_requires_payment_tokenization( $order ) {
			return $GLOBALS['__chip_test_pre_order_needs_token'] ?? false;
		}

		/**
		 * Mark the order as pre-ordered.
		 *
		 * @param WC_Order $order Order.
		 * @return void
		 */
		public static function mark_order_as_pre_ordered( $order ) {
			$order->update_status( 'pre-ordered' );
		}
	}
}

/**
 * Minimal stand-in for WooCommerce's OrderInternalStatus enum in the test env.
 */
class Chip_Test_Order_Internal_Status {

	const PENDING    = 'pending';
	const ON_HOLD    = 'on-hold';
	const PROCESSING = 'processing';
	const COMPLETED  = 'completed';
	const CANCELLED  = 'cancelled';
	const FAILED     = 'failed';
}

if ( ! class_exists( 'Automattic\WooCommerce\Enums\OrderInternalStatus' ) ) {
	class_alias( 'Chip_Test_Order_Internal_Status', 'Automattic\WooCommerce\Enums\OrderInternalStatus' );
}

if ( ! class_exists( 'wpdb' ) ) {
	/**
	 * Minimal $wpdb stub. Only the calls the gateway makes outside a request
	 * (the per-order named lock) are needed.
	 */
	class wpdb {

		/** @var string Table prefix. */
		public $prefix = 'wp_';

		/** @var string Posts table. */
		public $posts = 'wp_posts';

		/**
		 * Stub for prepare().
		 *
		 * @param string $query Query with placeholders.
		 * @param mixed  ...$args Values.
		 * @return string
		 */
		public function prepare( $query, ...$args ) {
			return $query;
		}

		/**
		 * Stub for query().
		 *
		 * @param string $query Query.
		 * @return int
		 */
		public function query( $query ) {
			return 1;
		}

		/**
		 * Stub for get_var().
		 *
		 * @param string $query Query.
		 * @return int
		 */
		public function get_var( $query ) {
			if ( false !== stripos( (string) $query, 'GET_LOCK' ) ) {
				return 1;
			}
			return 0;
		}

		/**
		 * Stub for get_results().
		 *
		 * @param string $query Query.
		 * @return array
		 */
		public function get_results( $query ) {
			return array();
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new wpdb();
}

if ( ! function_exists( 'get_user_by' ) ) {
	/**
	 * Stub for get_user_by(). Any positive id resolves to a user object.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Value.
	 * @return object|false
	 */
	function get_user_by( $field, $value ) {
		if ( 'id' === $field && (int) $value > 0 ) {
			return (object) array(
				'ID'           => (int) $value,
				'display_name' => 'admin',
			);
		}

		return false;
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	/**
	 * Stub for get_user_meta(). Backed by `__chip_test_user_meta`.
	 *
	 * @param int    $user_id User id.
	 * @param string $key     Meta key.
	 * @param bool   $single  Whether to return a single value.
	 * @return mixed
	 */
	function get_user_meta( $user_id, $key = '', $single = false ) {
		$store = $GLOBALS['__chip_test_user_meta'] ?? array();

		if ( '' === $key ) {
			return $store[ $user_id ] ?? array();
		}

		return $store[ $user_id ][ $key ] ?? '';
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * Stub for update_user_meta(). Backed by `__chip_test_user_meta`.
	 *
	 * @param int    $user_id User id.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @return bool
	 */
	function update_user_meta( $user_id, $key, $value ) {
		$GLOBALS['__chip_test_user_meta'][ $user_id ][ $key ] = $value;

		return true;
	}
}

// Load Composer autoloader if available.
$autoloader = dirname( __DIR__ ) . '/vendor/autoload.php';
if ( file_exists( $autoloader ) ) {
	require_once $autoloader;
}

// Load the GatewayTestCase helper so child test classes can resolve the parent.
require_once __DIR__ . '/GatewayTestCase.php';

/**
 * Load the main plugin file so classes are available for testing.
 */
require_once dirname( __DIR__ ) . '/chip-for-woocommerce.php';

// Trigger includes so all plugin classes are loaded.
Chip_Woocommerce::get_instance();
