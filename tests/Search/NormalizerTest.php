<?php
/**
 * Two-way contract tests for comparison-form normalization.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use MHMOrderFinder\Search\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * Every rule here is tested BOTH ways: equivalent inputs must collapse, and
 * genuinely different inputs must stay apart. Without the second half, a
 * normalizer that turned everything into the same string would score 100%.
 */
final class NormalizerTest extends TestCase {

	/**
	 * Decision K-001 (2026-12-19, product owner): I, ı, İ and i are ONE letter
	 * for comparison. Measured: "IBRAHIM YILMAZ" stored in ASCII capitals was
	 * not found by "ibrahim yilmaz", because I folded to dotless ı. A missing
	 * order is invisible to support; an extra row is not.
	 *
	 * Turns red if: the fold maps I to ı again, or ı is left unfolded.
	 */
	public function test_dotted_and_dotless_i_compare_as_one_letter(): void {
		self::assertSame( Normalizer::name( 'ibrahim yilmaz' ), Normalizer::name( 'IBRAHIM YILMAZ' ) );
		self::assertSame( Normalizer::name( 'ibrahim yilmaz' ), Normalizer::name( 'İbrahim Yılmaz' ) );
		self::assertSame( Normalizer::company( 'ikea' ), Normalizer::company( 'IKEA' ) );
		self::assertSame( Normalizer::address( 'istiklal' ), Normalizer::address( 'ISTIKLAL' ) );
		self::assertSame( 'isik', Normalizer::company( 'ISIK' ) );
		self::assertSame( 'isik', Normalizer::company( 'IŞIK' ) );
		self::assertSame( 'isik', Normalizer::company( 'İŞİK' ) );
		self::assertSame( 'isik', Normalizer::company( 'ışık' ) );
	}

	/**
	 * Decision K-003 (2026-12-19): Turkish letters compare as their ASCII base.
	 * Measured: "Çağrı" was not found by "cagri", "Şeker" not by "seker".
	 *
	 * Turns red if: any of ç ğ ö ş ü â î û is left out of the fold.
	 */
	public function test_turkish_letters_compare_as_their_ascii_base(): void {
		self::assertSame( Normalizer::name( 'cagri' ), Normalizer::name( 'Çağrı' ) );
		self::assertSame( Normalizer::company( 'seker' ), Normalizer::company( 'ŞEKER' ) );
		self::assertSame( Normalizer::name( 'Ozgur Gul' ), Normalizer::name( 'Özgür Gül' ) );
		self::assertSame( Normalizer::name( 'kazim' ), Normalizer::name( 'Kâzım' ) );
		self::assertSame( 'cgosuaiu', Normalizer::company( 'ÇĞÖŞÜÂÎÛ' ) );
	}

	/**
	 * Non-Turkish letters are not folded: the decision is about Turkish.
	 */
	public function test_other_letters_keep_their_marks(): void {
		self::assertNotSame( Normalizer::company( 'café' ), Normalizer::company( 'cafe' ) );
	}

	/**
	 * Hangul conjoining jamo carry no combining mark, yet NFC composes them.
	 *
	 * Turns red if: a combining-mark pre-check returns early again.
	 */
	public function test_text_without_combining_marks_is_still_composed(): void {
		if ( ! function_exists( 'normalizer_normalize' ) ) {
			self::markTestSkipped( 'ext-intl not loaded; the fallback covers U+0080..U+04FF only.' );
		}

		self::assertSame( Normalizer::company( "\u{AC00}bc" ), Normalizer::company( "\u{1100}\u{1161}BC" ) );
	}

	/**
	 * Decomposed NFD dotted I (U+0049 + U+0307) must compose to NFC before the
	 * Turkish mapping runs, otherwise "I" turns into dotless ı followed by a
	 * stray combining dot. This MUST pass even on hosts without ext-intl.
	 */
	public function test_decomposed_turkish_dotted_i_folds_cleanly(): void {
		$decomposed = "I\u{0307}S\u{0327}IK"; // NFD "İŞIK".

		self::assertSame( 'isik', Normalizer::company( $decomposed ) );
		self::assertSame( 'isik', Normalizer::name( $decomposed ) );
		self::assertSame( 'isik', Normalizer::address( $decomposed ) );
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

	public function test_a_trunk_zero_in_brackets_after_the_country_code_is_dropped(): void {
		self::assertSame( '+905321234567', Normalizer::phone( '+90 (0)532 123 45 67', '+90' ) );
		self::assertSame( '+905321234567', Normalizer::phone( '0090 (0) 532 123 45 67', '+1' ) );
	}

	public function test_name_and_address_share_the_turkish_folding_contract(): void {
		self::assertSame( 'ayse isik', Normalizer::name( '  AYŞE  IŞIK ' ) );
		self::assertSame( Normalizer::name( 'ISIK' ), Normalizer::name( 'İSİK' ) );

		self::assertSame( 'istiklal cad. istanbul', Normalizer::address( '  İSTİKLAL  CAD.   İSTANBUL ' ) );
		self::assertSame( Normalizer::address( 'ISTIKLAL CAD' ), Normalizer::address( 'İSTİKLAL CAD' ) );
	}

	/**
	 * Explicit international forms win over the country: +90 and 0090.
	 */
	public function test_turkish_phone_forms_collapse(): void {
		$expected = '+905321234567';

		foreach ( array( '0532 123 45 67', '+90 532 123 45 67', '0090 532 123 45 67', '532 123 45 67', '905321234567' ) as $form ) {
			self::assertSame( $expected, Normalizer::phone( $form, '+90' ), "Failed on: {$form}" );
		}

		self::assertSame( $expected, Normalizer::phone( '+90 532 123 45 67', '+44' ), 'An explicit + must not be re-prefixed.' );
		self::assertSame( $expected, Normalizer::phone( '0090 532 123 45 67', '+1' ) );
	}

	/**
	 * Decision K-001 (2026-12-19): a number without a prefix belongs to the
	 * country it was given in - the order's billing country when stored, the
	 * store's country when searched. Measured before: "5329871234" stored was
	 * not found by "0532 987 12 34", and the reverse.
	 *
	 * Turns red if: the country calling code is ignored for bare or trunk-0 numbers.
	 */
	public function test_a_bare_or_trunk_number_takes_the_given_country_code(): void {
		self::assertSame( '+905321234567', Normalizer::phone( '532-123-4567', '+90' ) );
		self::assertSame( '+447700900123', Normalizer::phone( '07700 900123', '+44' ) );
		self::assertSame( '+12125551234', Normalizer::phone( '(212) 555-1234', '+1' ) );
		self::assertSame( '+12125551234', Normalizer::phone( '1 212 555 1234', '+1' ) );
	}

	/**
	 * With no known country nothing is guessed: digits are kept as typed.
	 */
	public function test_without_a_country_a_number_is_left_alone(): void {
		self::assertSame( '+5321234567', Normalizer::phone( '532-123-4567', '' ) );
		self::assertSame( '+05321234567', Normalizer::phone( '0532-123-4567', '' ) );
	}

	public function test_empty_or_non_digit_phone_returns_empty_string(): void {
		self::assertSame( '', Normalizer::phone( '', '+90' ) );
		self::assertSame( '', Normalizer::phone( '---', '+90' ) );
	}

	/**
	 * The spellings one search may query: the canonical form first, then the
	 * same subscriber written with or without the trunk zero or the code.
	 *
	 * Turns red if: a rule is dropped, repeats a value, or invents a spelling
	 * for a number of another country.
	 */
	public function test_phone_variants_are_bounded_and_start_with_the_canonical_form(): void {
		$expected = array(
			array( '0532 123 45 67', '+90', array( '+905321234567', '+9005321234567' ) ),
			array( '+90 0532 123 45 67', '+90', array( '+9005321234567', '+905321234567' ) ),
			array( '9123456789', '+91', array( '+9123456789', '+91023456789', '+919123456789' ) ),
			array( '+91 91234 56789', '+91', array( '+919123456789', '+9109123456789', '+9123456789' ) ),
			array( '+49 30 123456', '+90', array( '+4930123456' ) ),
			array( '0532 123 45 67', '', array( '+05321234567' ) ),
			array( '---', '+90', array() ),
		);

		foreach ( $expected as list( $raw, $code, $variants ) ) {
			self::assertSame( $variants, Normalizer::phone_variants( $raw, $code ), "{$raw} [{$code}]" );
		}

		foreach ( array( '9191919191919191', '91091919191919', '+91 0 91 91919191' ) as $raw ) {
			$variants = Normalizer::phone_variants( $raw, '+91' );

			self::assertLessThanOrEqual( 4, count( $variants ) );
			self::assertSame( Normalizer::phone( $raw, '+91' ), $variants[0] );
			self::assertSame( array_values( array_unique( $variants ) ), $variants );
		}
	}

	public function test_different_phone_numbers_stay_apart(): void {
		self::assertNotSame( Normalizer::phone( '0532 123 45 67', '+90' ), Normalizer::phone( '0532 123 45 68', '+90' ) );
	}

	public function test_email_case_and_padding_collapse(): void {
		self::assertSame( 'a@b.com', Normalizer::email( '  A@B.CoM ' ) );
	}

	public function test_order_number_keeps_only_digits(): void {
		self::assertSame( '1234', Normalizer::order_number( '#1234' ) );
		self::assertSame( '1234', Normalizer::order_number( ' # 1234 ' ) );
		self::assertSame( '', Normalizer::order_number( '---' ) );
	}

	/**
	 * Phase 1B audit S04: an order number is read only from a term that IS a
	 * number. "ali42@example.com" put unrelated order #42 at the top, above
	 * the real e-mail match, because priority 1 outranks priority 4.
	 *
	 * Turns red if: digits are pulled out of any text again.
	 */
	public function test_digits_inside_other_text_are_not_an_order_number(): void {
		foreach ( array( 'ali42@example.com', 'Ayşe 2', 'Atatürk Cad. 15', 'JD0146' ) as $term ) {
			self::assertSame( '', Normalizer::order_number( $term ), "Failed on: {$term}" );
		}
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
