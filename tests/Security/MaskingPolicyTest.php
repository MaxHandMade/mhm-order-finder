<?php
/**
 * Snapshot and non-leakage contract tests for MaskingPolicy.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Security;

use MHM\OrderFinder\Security\MaskingPolicy;
use PHPUnit\Framework\TestCase;

final class MaskingPolicyTest extends TestCase {

	/**
	 * Snapshot + negative leak proof for phone masking.
	 *
	 * Turns red if: MaskingPolicy::phone() returns the raw value or exposes
	 * more than the trailing 4 digits.
	 */
	public function test_phone_masking_reveals_only_last_four_digits_and_never_leaks_full_number(): void {
		self::assertSame( '•••• 4567', MaskingPolicy::phone( '0532 123 45 67' ) );
		self::assertSame( '•••• 4567', MaskingPolicy::phone( '+90 (532) 123-4567' ) );
		self::assertSame( '•••• 4567', MaskingPolicy::phone( '00905321234567' ) );
		self::assertSame( '••••', MaskingPolicy::phone( '1234' ) );
		self::assertSame( '••••', MaskingPolicy::phone( '12' ) );
		self::assertSame( '', MaskingPolicy::phone( '' ) );
		self::assertSame( '', MaskingPolicy::phone( '---' ) );

		$raw    = '0532 123 45 67';
		$masked = MaskingPolicy::phone( $raw );
		self::assertStringNotContainsString( '0532', $masked );
		self::assertStringNotContainsString( '532123', $masked );
		self::assertStringNotContainsString( $raw, $masked );
	}

	/**
	 * Snapshot + negative leak proof for email masking.
	 *
	 * Turns red if: MaskingPolicy::email() returns the full local part or leaks
	 * short 1-2 character handles.
	 */
	public function test_email_masking_shortens_local_part_and_preserves_domain(): void {
		self::assertSame( 'a•••@firma.com', MaskingPolicy::email( 'ahmet.yilmaz@firma.com' ) );
		self::assertSame( 'ö•••@ornek.test', MaskingPolicy::email( '  özgür@ornek.test ' ) );
		self::assertSame( '•••@firma.com', MaskingPolicy::email( 'ab@firma.com' ) );
		self::assertSame( '•••@firma.com', MaskingPolicy::email( 'a@firma.com' ) );
		self::assertSame( '••••', MaskingPolicy::email( 'not-an-email' ) );
		self::assertSame( '••••', MaskingPolicy::email( '@firma.com' ) );
		self::assertSame( '••••', MaskingPolicy::email( 'user@' ) );
		self::assertSame( '', MaskingPolicy::email( '   ' ) );

		$raw    = 'ahmet.yilmaz@firma.com';
		$masked = MaskingPolicy::email( $raw );
		self::assertStringNotContainsString( 'ahmet', $masked );
		self::assertStringNotContainsString( 'yilmaz', $masked );
		self::assertStringNotContainsString( $raw, $masked );
	}

	/**
	 * Snapshot + negative leak proof for tracking number masking.
	 */
	public function test_tracking_masking_reveals_only_last_four_alphanumerics(): void {
		self::assertSame( '•••• 5678', MaskingPolicy::tracking( 'JD01 4600 0107 1234 5678' ) );
		self::assertSame( '•••• 6784', MaskingPolicy::tracking( '1z999-aa101234-56784' ) );
		self::assertSame( '••••', MaskingPolicy::tracking( 'AB12' ) );
		self::assertSame( '', MaskingPolicy::tracking( '' ) );

		$raw    = 'JD014600010712345678';
		$masked = MaskingPolicy::tracking( $raw );
		self::assertStringNotContainsString( 'JD01', $masked );
		self::assertStringNotContainsString( $raw, $masked );
	}

	public function test_address_is_always_empty_on_list_surface(): void {
		self::assertSame( '', MaskingPolicy::address( 'İstiklal Cad. 10 İstanbul' ) );
		self::assertSame(
			'',
			MaskingPolicy::apply_for_list( 'address', 'İstiklal Cad. 10 İstanbul', MaskingPolicy::VISIBILITY_MATCH_ONLY )
		);
	}

	public function test_apply_for_list_honours_all_visibility_modes(): void {
		self::assertSame(
			'Acme Ltd',
			MaskingPolicy::apply_for_list( 'company', '  Acme Ltd  ', MaskingPolicy::VISIBILITY_ALLOW )
		);
		self::assertSame(
			'•••• 4567',
			MaskingPolicy::apply_for_list( 'phone', '0532 123 45 67', MaskingPolicy::VISIBILITY_MASK )
		);
		self::assertSame(
			'•••• 9999',
			MaskingPolicy::apply_for_list( 'custom_ref', 'INV-2026-9999', MaskingPolicy::VISIBILITY_MASK )
		);
		self::assertSame(
			'',
			MaskingPolicy::apply_for_list( 'tax', '1234567890', MaskingPolicy::VISIBILITY_DENY )
		);
	}
}
