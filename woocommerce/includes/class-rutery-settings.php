<?php
defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce settings page and safe connection test action.
 */
final class Rutery_WC_Settings extends WC_Settings_Page {
	public function __construct() {
		$this->id    = 'rutery';
		$this->label = __( 'Rutery', 'rutery-woocommerce' );
		parent::__construct();
	}

	public static function init(): void {
		add_filter( 'woocommerce_get_settings_pages', static function ( array $pages ): array {
			$pages[] = new self();
			return $pages;
		} );

		add_action( 'admin_post_rutery_wc_test_connection', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_rutery_wc_register_webhook', array( __CLASS__, 'register_webhook' ) );
		add_action( 'admin_post_rutery_wc_delete_webhook', array( __CLASS__, 'delete_webhook' ) );
	}

	public function get_settings(): array {
		return array(
			array(
				'title' => __( 'Rutery delivery integration', 'rutery-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Connect this store to the Rutery merchant account. API credentials are stored server-side in WordPress options.', 'rutery-woocommerce' ),
				'id'    => 'rutery_settings_section',
			),
			array(
				'title'    => __( 'API URL', 'rutery-woocommerce' ),
				'id'       => 'woocommerce_rutery_api_url',
				'type'     => 'text',
				'default'  => 'https://rutery.com/api/v1',
				'desc_tip' => __( 'Use the official Rutery API base URL. HTTPS is required.', 'rutery-woocommerce' ),
			),
			array(
				'title'    => __( 'API key', 'rutery-woocommerce' ),
				'id'       => 'woocommerce_rutery_api_key',
				'type'     => 'password',
				'default'  => '',
				'desc_tip' => __( 'The API key belonging to this Rutery merchant account.', 'rutery-woocommerce' ),
			),
			array(
				'title'    => __( 'Webhook secret', 'rutery-woocommerce' ),
				'id'       => 'woocommerce_rutery_webhook_secret',
				'type'     => 'password',
				'default'  => '',
				'desc_tip' => __( 'Copy the merchant-specific secret from Commerce Portal → Profile → Webhook secret.', 'rutery-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'rutery_settings_section',
			),
		);
	}

	public function output(): void {
		parent::output();

		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=rutery_wc_test_connection' ),
			'rutery_wc_test_connection'
		);
		echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Test Rutery connection', 'rutery-woocommerce' ) . '</a></p>';

		if ( isset( $_GET['rutery_webhook'] ) ) {
			$webhook_result = sanitize_key( wp_unslash( $_GET['rutery_webhook'] ) );
			$registered = in_array( $webhook_result, array( 'success', 'deleted' ), true );
			echo '<div class="notice ' . ( $registered ? 'notice-success' : 'notice-error' ) . '"><p>';
			$message = 'deleted' === $webhook_result
				? __( 'Rutery webhook subscription disconnected.', 'rutery-woocommerce' )
				: ( $registered ? __( 'Rutery webhook subscription registered.', 'rutery-woocommerce' ) : __( 'Webhook operation failed. Check the API key and public HTTPS access.', 'rutery-woocommerce' ) );
			echo esc_html( $message );
			echo '</p></div>';
		}

		$webhook_url = wp_nonce_url( admin_url( 'admin-post.php?action=rutery_wc_register_webhook' ), 'rutery_wc_register_webhook' );
		echo '<p><a class="button button-secondary" href="' . esc_url( $webhook_url ) . '">' . esc_html__( 'Register / refresh Rutery webhooks', 'rutery-woocommerce' ) . '</a></p>';

		$subscription_id = absint( get_option( 'woocommerce_rutery_webhook_subscription_id', 0 ) );
		if ( $subscription_id ) {
			$delete_url = wp_nonce_url( admin_url( 'admin-post.php?action=rutery_wc_delete_webhook' ), 'rutery_wc_delete_webhook' );
			echo '<p>' . esc_html( sprintf( __( 'Active Rutery webhook subscription: #%d', 'rutery-woocommerce' ), $subscription_id ) ) . ' <a class="button button-link-delete" href="' . esc_url( $delete_url ) . '">' . esc_html__( 'Disconnect webhook', 'rutery-woocommerce' ) . '</a></p>';
		}

		if ( isset( $_GET['rutery_connection'] ) ) {
			$success = 'success' === sanitize_key( wp_unslash( $_GET['rutery_connection'] ) );
			echo '<div class="notice ' . ( $success ? 'notice-success' : 'notice-error' ) . '"><p>';
			echo esc_html( $success ? __( 'Rutery connection successful.', 'rutery-woocommerce' ) : __( 'Rutery connection failed. Check the API URL, API key and server connectivity.', 'rutery-woocommerce' ) );
			echo '</p></div>';
		}
	}

	public static function register_webhook(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce settings.', 'rutery-woocommerce' ) );
		}
		check_admin_referer( 'rutery_wc_register_webhook' );

		if ( '' === (string) get_option( 'woocommerce_rutery_webhook_secret', '' ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'wc-settings', 'tab' => 'rutery', 'rutery_webhook' => 'failed' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		$client = new Rutery_WC_API_Client();
		$result = $client->create_webhook_subscription(
			rest_url( 'rutery/v1/webhook' ),
			array( 'order.created', 'order.assigned', 'order.at_pickup', 'order.on_way', 'order.delivered', 'order.cancelled' )
		);
		if ( ! is_wp_error( $result ) && ! empty( $result['id'] ) ) {
			update_option( 'woocommerce_rutery_webhook_subscription_id', absint( $result['id'] ), false );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'wc-settings', 'tab' => 'rutery', 'rutery_webhook' => is_wp_error( $result ) ? 'failed' : 'success' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function delete_webhook(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce settings.', 'rutery-woocommerce' ) );
		}
		check_admin_referer( 'rutery_wc_delete_webhook' );

		$subscription_id = absint( get_option( 'woocommerce_rutery_webhook_subscription_id', 0 ) );
		$result = $subscription_id ? ( new Rutery_WC_API_Client() )->delete_webhook_subscription( $subscription_id ) : new WP_Error( 'rutery_missing_subscription', 'No webhook subscription is registered.' );
		if ( ! is_wp_error( $result ) ) {
			delete_option( 'woocommerce_rutery_webhook_subscription_id' );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'wc-settings', 'tab' => 'rutery', 'rutery_webhook' => is_wp_error( $result ) ? 'failed' : 'deleted' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function test_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce settings.', 'rutery-woocommerce' ) );
		}
		check_admin_referer( 'rutery_wc_test_connection' );

		$client = new Rutery_WC_API_Client();
		$result = $client->test_connection();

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
}
