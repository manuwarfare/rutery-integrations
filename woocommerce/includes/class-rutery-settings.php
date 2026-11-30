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


}
