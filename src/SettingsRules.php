<?php
namespace Logillo\Marketplace;

/**
 * The rules a plugin's settings must meet before they are saved, the same in
 * every plugin: which collection fields a shop must fill, and what each
 * value may be. A value that breaks its rule is not saved; the plugin words
 * the error in its own language from its code. Numbers take a comma or a
 * point. The postcode's format depends on the country's, which only the
 * shop platform knows: a plugin checks it itself.
 */
final class SettingsRules {
	/** The collection fields every price inquiry and booking needs. */
	const REQUIRED = array( 'pickup_company', 'pickup_contact_name', 'pickup_phone', 'pickup_street1', 'pickup_city', 'pickup_postcode', 'pickup_country' );

	/** Times as HH:MM. */
	const TIMES = array( 'cutoff_time', 'pickup_from', 'pickup_to' );

	/** Numbers: field => lowest, highest, whether whole. */
	const NUMBERS = array(
		'handling_days'          => array( 0, 14, true ),
		'quote_timeout'          => array( 3, 60, true ),
		'markup_percent'         => array( 0, 500, false ),
		'markup_fixed'           => array( 0, 1000, false ),
		'terminal_default_price' => array( 0, 1000, false ),
		'box_length'             => array( 1, 300, false ),
		'box_width'              => array( 1, 300, false ),
		'box_height'             => array( 1, 300, false ),
		'packaging_weight'       => array( 0, 100, false ),
		'default_weight'         => array( 0.01, 1000, false ),
		'max_parcel_weight'      => array( 1, 1000, false ),
	);

	/** The required collection fields the settings leave blank, in REQUIRED's order. */
	public static function missing_collection( array $settings ) {
		$missing = array();
		foreach ( self::REQUIRED as $field ) {
			if ( ! isset( $settings[ $field ] ) || '' === trim( (string) $settings[ $field ] ) ) {
				$missing[] = $field;
			}
		}
		return $missing;
	}

	/**
	 * Checks the values a settings page sends — only those it showed — and
	 * returns them as they would be saved (trimmed, numbers and times
	 * normalised) with the errors of those that cannot be: field => array(
	 * code, params ). Codes: required, phone, email, country, time, later
	 * (params: time), whole, number, range (params: low, high), choice.
	 *
	 * @param array $countries The country codes the shop may collect in.
	 * @param array $choices   Field => the values it may take.
	 * @return array array( values, errors )
	 */
	public static function check( array $values, array $countries, array $choices = array() ) {
		$errors = array();
		$error  = static function ( $field, $code, array $params = array() ) use ( &$errors ) {
			if ( ! isset( $errors[ $field ] ) ) {
				$errors[ $field ] = array( $code, $params );
			}
		};
		foreach ( $values as $field => $value ) {
			$values[ $field ] = is_string( $value ) ? trim( $value ) : $value;
		}

		foreach ( array_merge( array( 'api_key' ), self::REQUIRED ) as $field ) {
			if ( array_key_exists( $field, $values ) && '' === (string) $values[ $field ] ) {
				$error( $field, 'required' );
			}
		}
		if ( ! empty( $values['pickup_phone'] ) && ! preg_match( '/^\+?[0-9][0-9 ().\/-]{4,22}[0-9]$/', (string) $values['pickup_phone'] ) ) {
			$error( 'pickup_phone', 'phone' );
		}
		if ( ! empty( $values['pickup_email'] ) && ! filter_var( $values['pickup_email'], FILTER_VALIDATE_EMAIL ) ) {
			$error( 'pickup_email', 'email' );
		}
		if ( ! empty( $values['pickup_country'] ) ) {
			$values['pickup_country'] = strtoupper( (string) $values['pickup_country'] );
			if ( ! in_array( $values['pickup_country'], array_map( 'strtoupper', $countries ), true ) ) {
				$error( 'pickup_country', 'country' );
			}
		}

		foreach ( self::TIMES as $field ) {
			if ( ! array_key_exists( $field, $values ) ) {
				continue;
			}
			if ( preg_match( '/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', (string) $values[ $field ], $m ) ) {
				$values[ $field ] = sprintf( '%02d:%s', (int) $m[1], $m[2] );
			} else {
				$error( $field, 'time' );
			}
		}
		if ( ! isset( $errors['pickup_from'] ) && ! isset( $errors['pickup_to'] ) && isset( $values['pickup_from'], $values['pickup_to'] ) && $values['pickup_to'] <= $values['pickup_from'] ) {
			$error( 'pickup_to', 'later', array( 'time' => $values['pickup_from'] ) );
		}

		foreach ( self::NUMBERS as $field => $rule ) {
			if ( ! array_key_exists( $field, $values ) ) {
				continue;
			}
			list( $low, $high, $whole ) = $rule;
			$number = str_replace( array( ',', ' ' ), array( '.', '' ), (string) $values[ $field ] );
			if ( ! is_numeric( $number ) ) {
				$error( $field, $whole ? 'whole' : 'number' );
				continue;
			}
			if ( $whole && (float) $number !== floor( (float) $number ) ) {
				$error( $field, 'whole' );
				continue;
			}
			if ( (float) $number < $low || (float) $number > $high ) {
				$error( $field, 'range', array( 'low' => $low, 'high' => $high ) );
				continue;
			}
			$values[ $field ] = (string) ( $whole ? (int) $number : (float) $number );
		}

		foreach ( $choices as $field => $allowed ) {
			if ( array_key_exists( $field, $values ) && ! in_array( (string) $values[ $field ], array_map( 'strval', $allowed ), true ) ) {
				$error( $field, 'choice' );
			}
		}

		return array( array_diff_key( $values, $errors ), $errors );
	}
}
