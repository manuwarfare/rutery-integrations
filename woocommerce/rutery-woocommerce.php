<?php
/**
 * Plugin Name: Rutery Delivery for WooCommerce
 * Description: Native WooCommerce delivery quotes and order handoff to Rutery.
 * Version: 0.1.3
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * Text Domain: rutery-delivery-for-woocommerce
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'RUTERY_WC_VERSION', '0.1.3' );
define( 'RUTERY_WC_FILE', __FILE__ );
define( 'RUTERY_WC_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUTERY_WC_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', RUTERY_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', RUTERY_WC_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Rutery Delivery requires WooCommerce to be installed and active.', 'rutery-delivery-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		require_once RUTERY_WC_PATH . 'includes/class-rutery-api-client.php';
		require_once RUTERY_WC_PATH . 'includes/class-rutery-phone-normalizer.php';
		require_once RUTERY_WC_PATH . 'includes/class-rutery-delivery-status.php';
		if ( is_admin() ) {
			require_once RUTERY_WC_PATH . 'includes/class-rutery-admin-actions.php';
			Rutery_WC_Admin_Actions::init();
		}
		require_once RUTERY_WC_PATH . 'includes/class-rutery-webhooks.php';
		require_once RUTERY_WC_PATH . 'includes/class-rutery-order-integration.php';

		add_action(
			'woocommerce_shipping_init',
			static function (): void {
				require_once RUTERY_WC_PATH . 'includes/class-rutery-shipping-method.php';
			}
		);

		add_filter(
			'woocommerce_shipping_methods',
			static function ( array $methods ): array {
				$methods['rutery_delivery'] = Rutery_WC_Shipping_Method::class;
				return $methods;
			}
		);

		Rutery_WC_Webhooks::init();
		Rutery_WC_Order_Integration::init();

		if ( is_admin() ) {
			add_filter(
				'woocommerce_get_settings_pages',
				static function ( array $pages ): array {
					require_once RUTERY_WC_PATH . 'includes/class-rutery-settings.php';
					$pages[] = new Rutery_WC_Settings();
					return $pages;
				}
			);
		}
	},
	20
);
