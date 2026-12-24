<?php
/**
 * Central masking rules and visibility levels for sensitive order fields.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Security;

/**
 * Pure, WordPress-free masking contract.
 *
 * The list view is a scanning surface where full personal data (phone numbers,
 * email addresses, tracking numbers, street addresses) must never be exposed.
 * Full values are returned ONLY on the object-authorized detail endpoint.
 *
 * Decision record: docs/faz-1/07-visibility-and-masking-contract.md
 */
final class MaskingPolicy {

	public const VISIBILITY_ALLOW = 'ALLOW';

	public const VISIBILITY_MASK = 'MASK';

	public const VISIBILITY_MATCH_ONLY = 'MATCH_ONLY';

	public const VISIBILITY_DENY = 'DENY';

	/**
	 * Mask bullet sequence used uniformly across all masked values.
	 */
	private const MASK_FOUR = '••••';

	private const MASK_THREE = '•••';

	/**
	 * Valid visibility levels for the list surface.
	 *
	 * @var list<string>
	 */
	private const LIST_LEVELS = array(
		self::VISIBILITY_ALLOW,
		self::VISIBILITY_MASK,
		self::VISIBILITY_MATCH_ONLY,
		self::VISIBILITY_DENY,
	);

	/**
	 * Valid visibility levels for the detail surface.
	 *
	 * @var list<string>
	 */
	private const DETAIL_LEVELS = array(
		self::VISIBILITY_ALLOW,
		self::VISIBILITY_DENY,
	);

	public static function is_valid_list_visibility( string $level ): bool {
		return in_array( $level, self::LIST_LEVELS, true );
	}

	public static function is_valid_detail_visibility( string $level ): bool {
		return in_array( $level, self::DETAIL_LEVELS, true );
	}

	/**
	 * Mask a phone number down to its last 4 digits.
	 *
	 * Short numbers (4 or fewer digits) are fully masked so no complete number
	 * ever leaks through the list surface.
	 */
	public static function phone( string $raw ): string {
		$digits = (string) preg_replace( '/\D+/u', '', $raw );

		if ( '' === $digits ) {
			return '';
		}

		if ( strlen( $digits ) <= 4 ) {
			return self::MASK_FOUR;
		}

		return self::MASK_FOUR . ' ' . substr( $digits, -4 );
	}

	/**
	 * Mask an email address by shortening its local part while keeping the
	 * domain readable for recognition.
	 *
	 * Local parts of 1-2 characters are fully masked because showing the first
	 * letter of a 1-2 letter handle reveals half or all of it.
	 */
	public static function email( string $raw ): string {
		$trimmed = trim( $raw );

		if ( '' === $trimmed ) {
			return '';
		}

		// Only a single mailbox has a domain that is safe to show. The domain is an
		// allowlist (labels, dots, a last label starting with a letter) because
		// whatever else follows the "@" would be shown as is, a phone number included.
		if ( 1 !== preg_match( '/^[^@\s]+@(?:[\p{L}\p{N}-]+\.)+\p{L}[\p{L}\p{N}-]*$/Du', $trimmed ) ) {
			return self::MASK_FOUR;
		}

		list( $local, $domain ) = explode( '@', $trimmed );

		if ( mb_strlen( $local, 'UTF-8' ) <= 2 ) {
			return self::MASK_THREE . '@' . $domain;
		}

		return mb_substr( $local, 0, 1, 'UTF-8' ) . self::MASK_THREE . '@' . $domain;
	}

	/**
	 * Mask a tracking number down to its last 4 uppercase alphanumeric
	 * characters.
	 */
	public static function tracking( string $raw ): string {
		$clean = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]+/u', '', $raw ) );

		if ( '' === $clean ) {
			return '';
		}

		if ( strlen( $clean ) <= 4 ) {
			return self::MASK_FOUR;
		}

		return self::MASK_FOUR . ' ' . substr( $clean, -4 );
	}

	/**
	 * Addresses are MATCH_ONLY on the list surface: the UI reports that the
	 * address field matched without exposing any street or city text.
	 *
	 * @param string $raw Raw address value (intentionally unused).
	 */
	public static function address( string $raw ): string {
		unset( $raw );

		return '';
	}

	/**
	 * Mask a generic custom field value (for add-on registered MASK fields) by
	 * preserving at most the trailing 4 characters when the value is long enough.
	 */
	public static function generic( string $raw ): string {
		$trimmed = trim( $raw );

		if ( '' === $trimmed ) {
			return '';
		}

		$length = mb_strlen( $trimmed, 'UTF-8' );

		if ( $length <= 4 ) {
			return self::MASK_FOUR;
		}

		return self::MASK_FOUR . ' ' . mb_substr( $trimmed, -4, null, 'UTF-8' );
	}

	/**
	 * Apply a field's list visibility decision to a raw value.
	 */
	public static function apply_for_list( string $field_name, string $raw, string $visibility ): string {
		if ( self::VISIBILITY_ALLOW === $visibility ) {
			return trim( $raw );
		}

		if ( self::VISIBILITY_MASK !== $visibility ) {
			return '';
		}

		switch ( $field_name ) {
			case 'phone':
				return self::phone( $raw );
			case 'email':
				return self::email( $raw );
			case 'tracking':
				return self::tracking( $raw );
			case 'address':
				return self::address( $raw );
			default:
				return self::generic( $raw );
		}
	}
}
