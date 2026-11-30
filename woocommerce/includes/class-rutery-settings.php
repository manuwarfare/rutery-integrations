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
				'id'       => 'woocommerce_rutery_settings[api_url]',
				'type'     => 'text',
				'default'  => 'https://rutery.com/api/v1',
				'desc_tip' => __( 'Use the official Rutery API base URL. HTTPS is required.', 'rutery-woocommerce' ),
			),
			array(
				'title'    => __( 'API key', 'rutery-woocommerce' ),
				'id'       => 'woocommerce_rutery_settings[api_key]',
				'type'     => 'password',
				'default'  => '',
				'desc_tip' => __( 'The API key belonging to this Rutery merchant account.', 'rutery-woocommerce' ),
			),
			array(
				'title'    => __( 'Webhook secret', 'rutery-woocommerce' ),
				'id'       => 'woocommerce_rutery_settings[webhook_secret]',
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

		if ( isset( $_GET['rutery_connection'] ) ) {
			$success = 'success' === sanitize_key( wp_unslash( $_GET['rutery_connection'] ) );
			echo '<div class="notice ' . ( $success ? 'notice-success' : 'notice-error' ) . '"><p>';
			echo esc_html( $success ? __( 'Rutery connection successful.', 'rutery-woocommerce' ) : __( 'Rutery connection failed. Check the API URL, API key and server connectivity.', 'rutery-woocommerce' ) );
			echo '</p></div>';
		}
	}

	public static function test_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce settings.', 'rutery-woocommerce' ) );
		}
		check_admin_referer( 'rutery_wc_test_connection' );

		$settings = get_option( 'woocommerce_rutery_settings', array() );
		$client   = new Rutery_WC_API_Client(
			isset( $settings['api_url'] ) ? (string) $settings['api_url'] : null,
			isset( $settings['api_key'] ) ? (string) $settings['api_key'] : null
		);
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
