<?php
/**
 * Two-way contract tests for comparison-form normalization.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use MHM\OrderFinder\Search\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * Every rule here is tested BOTH ways: equivalent inputs must collapse, and
 * genuinely different inputs must stay apart. Without the second half, a
 * normalizer that turned everything into the same string would score 100%.
 */
final class NormalizerTest extends TestCase {

	/**
	 * Turns red if: the Turkish case-fold mapping is removed and mb_strtolower
	 * runs alone.
	 */
	public function test_turkish_dotted_and_dotless_i_do_not_collide(): void {
		self::assertSame( 'ısık', Normalizer::company( 'ISIK' ) );
		self::assertSame( 'işik', Normalizer::company( 'İŞİK' ) );

		self::assertNotSame(
			Normalizer::company( 'MHMTEST-Isik' ),
			Normalizer::company( 'MHMTEST-İşik' ),
			'Two different companies folded together; search would return the wrong one.'
		);
	}

	/**
	 * Decomposed NFD dotted I (U+0049 + U+0307) must compose to NFC before the
	 * Turkish mapping runs, otherwise "I" turns into dotless ı followed by a
	 * stray combining dot. This MUST pass even on hosts without ext-intl.
	 */
	public function test_decomposed_turkish_dotted_i_folds_cleanly(): void {
		$decomposed = "I\u{0307}S\u{0327}IK"; // NFD "İŞIK".

		self::assertSame( 'işık', Normalizer::company( $decomposed ) );
		self::assertSame( 'işık', Normalizer::name( $decomposed ) );
		self::assertSame( 'işık', Normalizer::address( $decomposed ) );
		self::assertSame(
			Normalizer::company( 'İŞIK ÖZGÜR ÇELİK ĞÜL' ),
			Normalizer::company( "I\u{0307}S\u{0327}IK O\u{0308}ZGU\u{0308}R C\u{0327}ELI\u{0307}K G\u{0306}U\u{0308}L" )
		);
	}

	/**
	 * Directly exercises the pure-PHP NFC fallback even when ext-intl is loaded
	 * on the test host, ensuring both paths produce identical NFC output.
	 */
	public function test_nfc_fallback_composes_decomposed_turkish_and_european_text(): void {
		$cases = array(
			"I\u{0307}S\u{0327}IK"                                     => 'İŞIK',
			"Ays\u{0327}e I\u{0307}stanbul"                            => 'Ayşe İstanbul',
			"O\u{0308}zgu\u{0308}r C\u{0327}elik G\u{0306}u\u{0308}l"  => 'Özgür Çelik Ğül',
			"u\u{0308}ber cafe\u{0301} pin\u{0303}ata"                 => 'über café piñata',
		);

		foreach ( $cases as $decomposed => $expected_nfc ) {
			self::assertSame( $expected_nfc, Normalizer::compose_nfc_fallback( $decomposed ) );

			if ( function_exists( 'normalizer_normalize' ) && class_exists( \Normalizer::class ) ) {
				self::assertSame(
					normalizer_normalize( $decomposed, \Normalizer::FORM_C ),
					Normalizer::compose_nfc_fallback( $decomposed )
				);
			}
		}
	}

	public function test_equivalent_company_spellings_collapse(): void {
		self::assertSame( Normalizer::company( '  Acme  Ltd ' ), Normalizer::company( 'acme ltd' ) );
	}

	public function test_name_and_address_share_the_turkish_folding_contract(): void {
		self::assertSame( 'ayşe ışık', Normalizer::name( '  AYŞE  IŞIK ' ) );
		self::assertNotSame( Normalizer::name( 'ISIK' ), Normalizer::name( 'İŞİK' ) );

		self::assertSame( 'istiklal cad. istanbul', Normalizer::address( '  İSTİKLAL  CAD.   İSTANBUL ' ) );
		self::assertNotSame( Normalizer::address( 'ISIK SK' ), Normalizer::address( 'İŞİK SK' ) );
	}

	/**
	 * Only the forms the contract names: local trunk 0, +90, and 0090.
	 */
	public function test_turkish_phone_forms_collapse(): void {
		$expected = '+905321234567';

		foreach ( array( '0532 123 45 67', '+90 532 123 45 67', '0090 532 123 45 67' ) as $form ) {
			self::assertSame( $expected, Normalizer::phone( $form ), "Failed on: {$form}" );
		}
	}

	/**
	 * A bare national number without a trunk prefix is NOT guessed at.
	 *
	 * Turns red if: someone adds "10 digits starting with 5 means +90". That is
	 * a contract change - guessing a country code mismatches real numbers.
	 */
	public function test_a_number_without_a_country_or_trunk_prefix_is_left_alone(): void {
		self::assertSame( '+5321234567', Normalizer::phone( '532-123-4567' ) );
	}

	public function test_empty_or_non_digit_phone_returns_empty_string(): void {
		self::assertSame( '', Normalizer::phone( '' ) );
		self::assertSame( '', Normalizer::phone( '---' ) );
	}

	public function test_different_phone_numbers_stay_apart(): void {
		self::assertNotSame( Normalizer::phone( '0532 123 45 67' ), Normalizer::phone( '0532 123 45 68' ) );
	}

	public function test_email_case_and_padding_collapse(): void {
		self::assertSame( 'a@b.com', Normalizer::email( '  A@B.CoM ' ) );
	}

	public function test_order_number_keeps_only_digits(): void {
		self::assertSame( '1234', Normalizer::order_number( '#1234' ) );
		self::assertSame( '', Normalizer::order_number( '---' ) );
	}

	/**
	 * Tracking numbers are alphanumeric and carriers print them with spaces and
	 * hyphens that nobody retypes consistently.
	 */
	public function test_tracking_numbers_lose_their_separators_and_case(): void {
		$expected = 'JD014600010712345678';

		foreach ( array( 'JD01 4600 0107 1234 5678', 'jd01-4600-0107-1234-5678', 'JD014600010712345678' ) as $form ) {
			self::assertSame( $expected, Normalizer::tracking( $form ), "Failed on: {$form}" );
		}
	}

	public function test_different_tracking_numbers_stay_apart(): void {
		self::assertNotSame( Normalizer::tracking( '1Z999AA1' ), Normalizer::tracking( '1Z999AA2' ) );
	}
}
