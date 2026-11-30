<?php
defined( 'ABSPATH' ) || exit;

/**
 * Converts a national customer phone into an explicit international number.
 *
 * The country calling code comes from WooCommerce's country data. A leading
 * domestic trunk zero is removed for countries that use it; Italy, San Marino
 * and Vatican City retain their significant leading zero internationally.
 */
final class Rutery_WC_Phone_Normalizer {
	public static function normalize( string $phone, string $country ): string {
		$raw = trim( $phone );
		if ( '' === $raw ) {
			return '';
		}

		$digits = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '';
		}

		// Explicit international formats are authoritative and must not be
		// prefixed again with the checkout country.
		if ( str_starts_with( $raw, '+' ) ) {
			return '+' . $digits;
		}
		if ( str_starts_with( $digits, '00' ) ) {
			$international = substr( $digits, 2 );
			return '' === $international ? '' : '+' . $international;
		}

		$country      = strtoupper( trim( $country ) );
		$calling_code = self::get_calling_code( $country );
		$calling_digits = preg_replace( '/\D+/', '', $calling_code );

		if ( ! is_string( $calling_digits ) || '' === $calling_digits ) {
			// Do not guess a country code when WooCommerce has no country data.
			return $digits;
		}

		// Some customers already enter the country calling code without '+'.
		if ( str_starts_with( $digits, $calling_digits ) && strlen( $digits ) > strlen( $calling_digits ) ) {
			return '+' . $digits;
		}

		// Remove one national trunk prefix where it is not significant in
		// international notation. Italy, San Marino and Vatican City are
		// exceptions: their leading zero is part of the international number.
		if (
			'0' === $digits[0]
			&& ! in_array( $country, array( 'IT', 'SM', 'VA' ), true )
		) {
			$digits = substr( $digits, 1 );
		}

		return '' === $digits ? '' : '+' . $calling_digits . $digits;
	}

	private static function get_calling_code( string $country ): string {
		if ( '' === $country || ! function_exists( 'WC' ) ) {
			return '';
		}

		$woocommerce = WC();
		if (
			! is_object( $woocommerce )
			|| ! isset( $woocommerce->countries )
			|| ! is_object( $woocommerce->countries )
			|| ! method_exists( $woocommerce->countries, 'get_country_calling_code' )
		) {
			return '';
		}

		$calling_code = $woocommerce->countries->get_country_calling_code( $country );
		if ( is_array( $calling_code ) ) {
			$calling_code = reset( $calling_code );
		}

		return is_string( $calling_code ) ? $calling_code : '';
	}
}
