<?php
/**
 * Comparison forms for the searchable order fields.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Pure, and deliberately free of WordPress: these rules are the contract, and a
 * contract that needs a bootstrapped CMS to be checked gets checked less often.
 *
 * NOTHING HERE CHANGES STORED DATA. WooCommerce keeps the customer's own
 * spelling; these values exist only to compare against.
 */
final class Normalizer {

	/**
	 * Turkish case folding, applied before any generic lowercase.
	 *
	 * Calling mb_strtolower('ISIK') returns 'isik'. In Turkish the capital I lowers to
	 * the DOTLESS ı, and the dotted İ lowers to i. Folding without this mapping
	 * makes "ISIK" and "İŞİK" compare equal, and the search returns the wrong
	 * order - measured in Phase 0A.
	 *
	 * @var array<string, string>
	 */
	private const TURKISH_FOLD = array(
		'İ' => 'i',
		'I' => 'ı',
	);

	public static function order_number( string $raw ): string {
		return (string) preg_replace( '/\D+/u', '', $raw );
	}

	/**
	 * Tracking numbers: alphanumeric, upper case, no separators.
	 *
	 * Carriers print them grouped ("JD01 4600 0107 1234 5678") and nobody
	 * retypes the grouping the same way twice.
	 */
	public static function tracking( string $raw ): string {
		return strtoupper( (string) preg_replace( '/[^A-Za-z0-9]+/u', '', $raw ) );
	}

	/**
	 * E.164, with the Turkish trunk prefix resolved.
	 *
	 * Only the forms named in the search contract are rewritten: 00 -> + and
	 * leading 0 -> +90. A bare national number without a trunk or country
	 * prefix is not guessed at.
	 */
	public static function phone( string $raw ): string {
		$digits = (string) preg_replace( '/\D+/u', '', $raw );

		if ( '' === $digits ) {
			return '';
		}

		// 00 as an international prefix.
		if ( str_starts_with( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( str_starts_with( $digits, '0' ) ) {
			// Domestic trunk prefix: 0532... is +90 532...
			$digits = '90' . substr( $digits, 1 );
		}

		return '+' . $digits;
	}

	public static function email( string $raw ): string {
		return strtolower( trim( $raw ) );
	}

	public static function name( string $raw ): string {
		return self::fold( $raw );
	}

	public static function company( string $raw ): string {
		return self::fold( $raw );
	}

	public static function address( string $raw ): string {
		return self::fold( $raw );
	}

	/**
	 * Shared Unicode NFC + Turkish-aware case fold + whitespace collapse.
	 *
	 * Name, company and address all call this helper rather than duplicating
	 * the pipeline so the three fields can never silently drift apart.
	 */
	private static function fold( string $raw ): string {
		$value = trim( $raw );

		if ( function_exists( 'normalizer_normalize' ) && class_exists( \Normalizer::class ) ) {
			$normalized = normalizer_normalize( $value, \Normalizer::FORM_C );

			if ( is_string( $normalized ) ) {
				$value = $normalized;
			}
		}

		$value = strtr( $value, self::TURKISH_FOLD );
		$value = mb_strtolower( $value, 'UTF-8' );

		// Collapse internal whitespace so "Acme  Ltd" and "Acme Ltd" compare equal.
		return (string) preg_replace( '/\s+/u', ' ', $value );
	}
}
