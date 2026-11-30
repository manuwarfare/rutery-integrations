<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin-post handlers are kept separate from WC_Settings_Page because these
 * endpoints also run on admin-post.php, where WooCommerce does not load tabs.
 */
final class Rutery_WC_Admin_Actions {
	public static function init(): void {
		add_action( 'admin_post_rutery_wc_test_connection', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_rutery_wc_register_webhook', array( __CLASS__, 'register_webhook' ) );
		add_action( 'admin_post_rutery_wc_delete_webhook', array( __CLASS__, 'delete_webhook' ) );
	}

	public static function test_connection(): void {
		self::authorize( 'rutery_wc_test_connection' );
		$result = ( new Rutery_WC_API_Client() )->test_connection();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'              => 'wc-settings',
					'tab'               => 'rutery',
					'rutery_connection' => is_wp_error( $result ) ? 'failed' : 'success',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function register_webhook(): void {
		self::authorize( 'rutery_wc_register_webhook' );

		if ( '' === (string) get_option( 'woocommerce_rutery_webhook_secret', '' ) ) {
			self::redirect_webhook_result( 'failed' );
		}

		$result = ( new Rutery_WC_API_Client() )->create_webhook_subscription(
			rest_url( 'rutery/v1/webhook' ),
			array( 'order.created', 'order.assigned', 'order.at_pickup', 'order.on_way', 'order.delivered', 'order.cancelled' )
		);

		if ( ! is_wp_error( $result ) && ! empty( $result['id'] ) ) {
			update_option( 'woocommerce_rutery_webhook_subscription_id', absint( $result['id'] ), false );
		}

		self::redirect_webhook_result( is_wp_error( $result ) || empty( $result['id'] ) ? 'failed' : 'success' );
	}

	public static function delete_webhook(): void {
		self::authorize( 'rutery_wc_delete_webhook' );

		$subscription_id = absint( get_option( 'woocommerce_rutery_webhook_subscription_id', 0 ) );
		$result = $subscription_id
			? ( new Rutery_WC_API_Client() )->delete_webhook_subscription( $subscription_id )
			: new WP_Error( 'rutery_missing_subscription', 'No webhook subscription is registered.' );

		if ( ! is_wp_error( $result ) ) {
			delete_option( 'woocommerce_rutery_webhook_subscription_id' );
		}

		self::redirect_webhook_result( is_wp_error( $result ) ? 'failed' : 'deleted' );
	}

	private static function authorize( string $nonce_action ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce settings.', 'rutery-woocommerce' ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function redirect_webhook_result( string $result ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'wc-settings',
					'tab'           => 'rutery',
					'rutery_webhook' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
