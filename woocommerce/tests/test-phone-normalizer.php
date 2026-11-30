<?php
/**
 * Dependency-free tests for country-aware phone normalization.
 *
 * Run: php woocommerce/tests/test-phone-normalizer.php
 */
define( 'ABSPATH', __DIR__ );

final class Rutery_Test_Countries {
	private array $codes = array(
		'VE' => '+58',
		'GB' => '+44',
		'IT' => '+39',
		'US' => '+1',
	);

	public function get_country_calling_code( string $country ) {
		return $this->codes[ $country ] ?? '';
	}
}

function WC() {
	static $woocommerce = null;
	if ( null === $woocommerce ) {
		$woocommerce          = new stdClass();
		$woocommerce->countries = new Rutery_Test_Countries();
	}
	return $woocommerce;
}

require_once dirname( __DIR__ ) . '/includes/class-rutery-phone-normalizer.php';

function rutery_phone_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$cases = array(
	array( '04142300408', 'VE', '+584142300408', 'Venezuela national mobile with trunk zero' ),
	array( '4142300408', 'VE', '+584142300408', 'Venezuela national mobile without trunk zero' ),
	array( '+58 414-230-0408', 'VE', '+584142300408', 'already international Venezuelan mobile' ),
	array( '0058 414 230 0408', 'VE', '+584142300408', '00-prefixed international number' ),
	array( '584142300408', 'VE', '+584142300408', 'country code supplied without plus' ),
	array( '020 7946 0018', 'GB', '+442079460018', 'United Kingdom national trunk zero' ),
	array( '02 1234 5678', 'IT', '+390212345678', 'Italy significant leading zero' ),
	array( '202-555-0147', 'US', '+12025550147', 'United States national number' ),
	array( '+1 (202) 555-0147', 'VE', '+12025550147', 'explicit international number overrides checkout country' ),
);

foreach ( $cases as $case ) {
	$actual = Rutery_WC_Phone_Normalizer::normalize( $case[0], $case[1] );
	rutery_phone_assert( $case[2] === $actual, $case[3] . ' (expected ' . $case[2] . ', got ' . $actual . ')' );
}

echo 'PASS: ' . count( $cases ) . " country-aware phone normalization checks\n";
