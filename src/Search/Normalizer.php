<?php
/**
 * Comparison forms for the searchable order fields.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

/**
 * Pure, and deliberately free of WordPress: these rules are the contract, and a
 * contract that needs a bootstrapped CMS to be checked gets checked less often.
 *
 * NOTHING HERE CHANGES STORED DATA. WooCommerce keeps the customer's own
 * spelling; these values exist only to compare against.
 */
final class Normalizer {

	/**
	 * Turkish letters folded to their ASCII base before any generic lowercase.
	 *
	 * Decisions K-002 and K-003 (2026-12-19, product owner): customers and
	 * support staff often type Turkish without its letters. Measured: "IBRAHIM
	 * YILMAZ" was not found by "ibrahim yilmaz" (I folded to dotless ı), nor
	 * "Çağrı" by "cagri", nor "Şeker" by "seker". A wrong extra row is visible
	 * to support; a missing order is not. So I, ı, İ and i are one letter, and
	 * ç ğ ö ş ü â î û compare as c g o s u a i u.
	 *
	 * mb_strtolower() alone is still wrong here: it lowers İ to "i" plus a
	 * combining dot (U+0307), which would never match a plain "i".
	 *
	 * @var array<string, string>
	 */
	private const LETTER_FOLD = array(
		'İ' => 'i',
		'I' => 'i',
		'ı' => 'i',
		'Ç' => 'c',
		'ç' => 'c',
		'Ğ' => 'g',
		'ğ' => 'g',
		'Ö' => 'o',
		'ö' => 'o',
		'Ş' => 's',
		'ş' => 's',
		'Ü' => 'u',
		'ü' => 'u',
		'Â' => 'a',
		'â' => 'a',
		'Î' => 'i',
		'î' => 'i',
		'Û' => 'u',
		'û' => 'u',
	);

	/**
	 * Pure-PHP Unicode NFD -> NFC composition table for Latin-1, Latin
	 * Extended-A/B, Greek, and Cyrillic (U+0080..U+04FF).
	 *
	 * Used when ext-intl is not installed on the host so the NFC contract
	 * (notably decomposed Turkish dotted I, U+0049 + U+0307 -> İ, and Ş/Ç/Ğ/Ö/Ü)
	 * is never silently dropped.
	 *
	 * @var array<string, string>
	 */
	private const NFC_FALLBACK_MAP = array(
		"A\u{0300}"                => "\u{00C0}",
		"A\u{0301}"                => "\u{00C1}",
		"A\u{0302}"                => "\u{00C2}",
		"A\u{0303}"                => "\u{00C3}",
		"A\u{0308}"                => "\u{00C4}",
		"A\u{030A}"                => "\u{00C5}",
		"C\u{0327}"                => "\u{00C7}",
		"E\u{0300}"                => "\u{00C8}",
		"E\u{0301}"                => "\u{00C9}",
		"E\u{0302}"                => "\u{00CA}",
		"E\u{0308}"                => "\u{00CB}",
		"I\u{0300}"                => "\u{00CC}",
		"I\u{0301}"                => "\u{00CD}",
		"I\u{0302}"                => "\u{00CE}",
		"I\u{0308}"                => "\u{00CF}",
		"N\u{0303}"                => "\u{00D1}",
		"O\u{0300}"                => "\u{00D2}",
		"O\u{0301}"                => "\u{00D3}",
		"O\u{0302}"                => "\u{00D4}",
		"O\u{0303}"                => "\u{00D5}",
		"O\u{0308}"                => "\u{00D6}",
		"U\u{0300}"                => "\u{00D9}",
		"U\u{0301}"                => "\u{00DA}",
		"U\u{0302}"                => "\u{00DB}",
		"U\u{0308}"                => "\u{00DC}",
		"Y\u{0301}"                => "\u{00DD}",
		"a\u{0300}"                => "\u{00E0}",
		"a\u{0301}"                => "\u{00E1}",
		"a\u{0302}"                => "\u{00E2}",
		"a\u{0303}"                => "\u{00E3}",
		"a\u{0308}"                => "\u{00E4}",
		"a\u{030A}"                => "\u{00E5}",
		"c\u{0327}"                => "\u{00E7}",
		"e\u{0300}"                => "\u{00E8}",
		"e\u{0301}"                => "\u{00E9}",
		"e\u{0302}"                => "\u{00EA}",
		"e\u{0308}"                => "\u{00EB}",
		"i\u{0300}"                => "\u{00EC}",
		"i\u{0301}"                => "\u{00ED}",
		"i\u{0302}"                => "\u{00EE}",
		"i\u{0308}"                => "\u{00EF}",
		"n\u{0303}"                => "\u{00F1}",
		"o\u{0300}"                => "\u{00F2}",
		"o\u{0301}"                => "\u{00F3}",
		"o\u{0302}"                => "\u{00F4}",
		"o\u{0303}"                => "\u{00F5}",
		"o\u{0308}"                => "\u{00F6}",
		"u\u{0300}"                => "\u{00F9}",
		"u\u{0301}"                => "\u{00FA}",
		"u\u{0302}"                => "\u{00FB}",
		"u\u{0308}"                => "\u{00FC}",
		"y\u{0301}"                => "\u{00FD}",
		"y\u{0308}"                => "\u{00FF}",
		"A\u{0304}"                => "\u{0100}",
		"a\u{0304}"                => "\u{0101}",
		"A\u{0306}"                => "\u{0102}",
		"a\u{0306}"                => "\u{0103}",
		"A\u{0328}"                => "\u{0104}",
		"a\u{0328}"                => "\u{0105}",
		"C\u{0301}"                => "\u{0106}",
		"c\u{0301}"                => "\u{0107}",
		"C\u{0302}"                => "\u{0108}",
		"c\u{0302}"                => "\u{0109}",
		"C\u{0307}"                => "\u{010A}",
		"c\u{0307}"                => "\u{010B}",
		"C\u{030C}"                => "\u{010C}",
		"c\u{030C}"                => "\u{010D}",
		"D\u{030C}"                => "\u{010E}",
		"d\u{030C}"                => "\u{010F}",
		"E\u{0304}"                => "\u{0112}",
		"e\u{0304}"                => "\u{0113}",
		"E\u{0306}"                => "\u{0114}",
		"e\u{0306}"                => "\u{0115}",
		"E\u{0307}"                => "\u{0116}",
		"e\u{0307}"                => "\u{0117}",
		"E\u{0328}"                => "\u{0118}",
		"e\u{0328}"                => "\u{0119}",
		"E\u{030C}"                => "\u{011A}",
		"e\u{030C}"                => "\u{011B}",
		"G\u{0302}"                => "\u{011C}",
		"g\u{0302}"                => "\u{011D}",
		"G\u{0306}"                => "\u{011E}",
		"g\u{0306}"                => "\u{011F}",
		"G\u{0307}"                => "\u{0120}",
		"g\u{0307}"                => "\u{0121}",
		"G\u{0327}"                => "\u{0122}",
		"g\u{0327}"                => "\u{0123}",
		"H\u{0302}"                => "\u{0124}",
		"h\u{0302}"                => "\u{0125}",
		"I\u{0303}"                => "\u{0128}",
		"i\u{0303}"                => "\u{0129}",
		"I\u{0304}"                => "\u{012A}",
		"i\u{0304}"                => "\u{012B}",
		"I\u{0306}"                => "\u{012C}",
		"i\u{0306}"                => "\u{012D}",
		"I\u{0328}"                => "\u{012E}",
		"i\u{0328}"                => "\u{012F}",
		"I\u{0307}"                => "\u{0130}",
		"J\u{0302}"                => "\u{0134}",
		"j\u{0302}"                => "\u{0135}",
		"K\u{0327}"                => "\u{0136}",
		"k\u{0327}"                => "\u{0137}",
		"L\u{0301}"                => "\u{0139}",
		"l\u{0301}"                => "\u{013A}",
		"L\u{0327}"                => "\u{013B}",
		"l\u{0327}"                => "\u{013C}",
		"L\u{030C}"                => "\u{013D}",
		"l\u{030C}"                => "\u{013E}",
		"N\u{0301}"                => "\u{0143}",
		"n\u{0301}"                => "\u{0144}",
		"N\u{0327}"                => "\u{0145}",
		"n\u{0327}"                => "\u{0146}",
		"N\u{030C}"                => "\u{0147}",
		"n\u{030C}"                => "\u{0148}",
		"O\u{0304}"                => "\u{014C}",
		"o\u{0304}"                => "\u{014D}",
		"O\u{0306}"                => "\u{014E}",
		"o\u{0306}"                => "\u{014F}",
		"O\u{030B}"                => "\u{0150}",
		"o\u{030B}"                => "\u{0151}",
		"R\u{0301}"                => "\u{0154}",
		"r\u{0301}"                => "\u{0155}",
		"R\u{0327}"                => "\u{0156}",
		"r\u{0327}"                => "\u{0157}",
		"R\u{030C}"                => "\u{0158}",
		"r\u{030C}"                => "\u{0159}",
		"S\u{0301}"                => "\u{015A}",
		"s\u{0301}"                => "\u{015B}",
		"S\u{0302}"                => "\u{015C}",
		"s\u{0302}"                => "\u{015D}",
		"S\u{0327}"                => "\u{015E}",
		"s\u{0327}"                => "\u{015F}",
		"S\u{030C}"                => "\u{0160}",
		"s\u{030C}"                => "\u{0161}",
		"T\u{0327}"                => "\u{0162}",
		"t\u{0327}"                => "\u{0163}",
		"T\u{030C}"                => "\u{0164}",
		"t\u{030C}"                => "\u{0165}",
		"U\u{0303}"                => "\u{0168}",
		"u\u{0303}"                => "\u{0169}",
		"U\u{0304}"                => "\u{016A}",
		"u\u{0304}"                => "\u{016B}",
		"U\u{0306}"                => "\u{016C}",
		"u\u{0306}"                => "\u{016D}",
		"U\u{030A}"                => "\u{016E}",
		"u\u{030A}"                => "\u{016F}",
		"U\u{030B}"                => "\u{0170}",
		"u\u{030B}"                => "\u{0171}",
		"U\u{0328}"                => "\u{0172}",
		"u\u{0328}"                => "\u{0173}",
		"W\u{0302}"                => "\u{0174}",
		"w\u{0302}"                => "\u{0175}",
		"Y\u{0302}"                => "\u{0176}",
		"y\u{0302}"                => "\u{0177}",
		"Y\u{0308}"                => "\u{0178}",
		"Z\u{0301}"                => "\u{0179}",
		"z\u{0301}"                => "\u{017A}",
		"Z\u{0307}"                => "\u{017B}",
		"z\u{0307}"                => "\u{017C}",
		"Z\u{030C}"                => "\u{017D}",
		"z\u{030C}"                => "\u{017E}",
		"O\u{031B}"                => "\u{01A0}",
		"o\u{031B}"                => "\u{01A1}",
		"U\u{031B}"                => "\u{01AF}",
		"u\u{031B}"                => "\u{01B0}",
		"A\u{030C}"                => "\u{01CD}",
		"a\u{030C}"                => "\u{01CE}",
		"I\u{030C}"                => "\u{01CF}",
		"i\u{030C}"                => "\u{01D0}",
		"O\u{030C}"                => "\u{01D1}",
		"o\u{030C}"                => "\u{01D2}",
		"U\u{030C}"                => "\u{01D3}",
		"u\u{030C}"                => "\u{01D4}",
		"U\u{0308}\u{0304}"        => "\u{01D5}",
		"u\u{0308}\u{0304}"        => "\u{01D6}",
		"U\u{0308}\u{0301}"        => "\u{01D7}",
		"u\u{0308}\u{0301}"        => "\u{01D8}",
		"U\u{0308}\u{030C}"        => "\u{01D9}",
		"u\u{0308}\u{030C}"        => "\u{01DA}",
		"U\u{0308}\u{0300}"        => "\u{01DB}",
		"u\u{0308}\u{0300}"        => "\u{01DC}",
		"A\u{0308}\u{0304}"        => "\u{01DE}",
		"a\u{0308}\u{0304}"        => "\u{01DF}",
		"A\u{0307}\u{0304}"        => "\u{01E0}",
		"a\u{0307}\u{0304}"        => "\u{01E1}",
		"\u{00C6}\u{0304}"         => "\u{01E2}",
		"\u{00E6}\u{0304}"         => "\u{01E3}",
		"G\u{030C}"                => "\u{01E6}",
		"g\u{030C}"                => "\u{01E7}",
		"K\u{030C}"                => "\u{01E8}",
		"k\u{030C}"                => "\u{01E9}",
		"O\u{0328}"                => "\u{01EA}",
		"o\u{0328}"                => "\u{01EB}",
		"O\u{0328}\u{0304}"        => "\u{01EC}",
		"o\u{0328}\u{0304}"        => "\u{01ED}",
		"\u{01B7}\u{030C}"         => "\u{01EE}",
		"\u{0292}\u{030C}"         => "\u{01EF}",
		"j\u{030C}"                => "\u{01F0}",
		"G\u{0301}"                => "\u{01F4}",
		"g\u{0301}"                => "\u{01F5}",
		"N\u{0300}"                => "\u{01F8}",
		"n\u{0300}"                => "\u{01F9}",
		"A\u{030A}\u{0301}"        => "\u{01FA}",
		"a\u{030A}\u{0301}"        => "\u{01FB}",
		"\u{00C6}\u{0301}"         => "\u{01FC}",
		"\u{00E6}\u{0301}"         => "\u{01FD}",
		"\u{00D8}\u{0301}"         => "\u{01FE}",
		"\u{00F8}\u{0301}"         => "\u{01FF}",
		"A\u{030F}"                => "\u{0200}",
		"a\u{030F}"                => "\u{0201}",
		"A\u{0311}"                => "\u{0202}",
		"a\u{0311}"                => "\u{0203}",
		"E\u{030F}"                => "\u{0204}",
		"e\u{030F}"                => "\u{0205}",
		"E\u{0311}"                => "\u{0206}",
		"e\u{0311}"                => "\u{0207}",
		"I\u{030F}"                => "\u{0208}",
		"i\u{030F}"                => "\u{0209}",
		"I\u{0311}"                => "\u{020A}",
		"i\u{0311}"                => "\u{020B}",
		"O\u{030F}"                => "\u{020C}",
		"o\u{030F}"                => "\u{020D}",
		"O\u{0311}"                => "\u{020E}",
		"o\u{0311}"                => "\u{020F}",
		"R\u{030F}"                => "\u{0210}",
		"r\u{030F}"                => "\u{0211}",
		"R\u{0311}"                => "\u{0212}",
		"r\u{0311}"                => "\u{0213}",
		"U\u{030F}"                => "\u{0214}",
		"u\u{030F}"                => "\u{0215}",
		"U\u{0311}"                => "\u{0216}",
		"u\u{0311}"                => "\u{0217}",
		"S\u{0326}"                => "\u{0218}",
		"s\u{0326}"                => "\u{0219}",
		"T\u{0326}"                => "\u{021A}",
		"t\u{0326}"                => "\u{021B}",
		"H\u{030C}"                => "\u{021E}",
		"h\u{030C}"                => "\u{021F}",
		"A\u{0307}"                => "\u{0226}",
		"a\u{0307}"                => "\u{0227}",
		"E\u{0327}"                => "\u{0228}",
		"e\u{0327}"                => "\u{0229}",
		"O\u{0308}\u{0304}"        => "\u{022A}",
		"o\u{0308}\u{0304}"        => "\u{022B}",
		"O\u{0303}\u{0304}"        => "\u{022C}",
		"o\u{0303}\u{0304}"        => "\u{022D}",
		"O\u{0307}"                => "\u{022E}",
		"o\u{0307}"                => "\u{022F}",
		"O\u{0307}\u{0304}"        => "\u{0230}",
		"o\u{0307}\u{0304}"        => "\u{0231}",
		"Y\u{0304}"                => "\u{0232}",
		"y\u{0304}"                => "\u{0233}",
		"\u{00A8}\u{0301}"         => "\u{0385}",
		"\u{0391}\u{0301}"         => "\u{0386}",
		"\u{0395}\u{0301}"         => "\u{0388}",
		"\u{0397}\u{0301}"         => "\u{0389}",
		"\u{0399}\u{0301}"         => "\u{038A}",
		"\u{039F}\u{0301}"         => "\u{038C}",
		"\u{03A5}\u{0301}"         => "\u{038E}",
		"\u{03A9}\u{0301}"         => "\u{038F}",
		"\u{03B9}\u{0308}\u{0301}" => "\u{0390}",
		"\u{0399}\u{0308}"         => "\u{03AA}",
		"\u{03A5}\u{0308}"         => "\u{03AB}",
		"\u{03B1}\u{0301}"         => "\u{03AC}",
		"\u{03B5}\u{0301}"         => "\u{03AD}",
		"\u{03B7}\u{0301}"         => "\u{03AE}",
		"\u{03B9}\u{0301}"         => "\u{03AF}",
		"\u{03C5}\u{0308}\u{0301}" => "\u{03B0}",
		"\u{03B9}\u{0308}"         => "\u{03CA}",
		"\u{03C5}\u{0308}"         => "\u{03CB}",
		"\u{03BF}\u{0301}"         => "\u{03CC}",
		"\u{03C5}\u{0301}"         => "\u{03CD}",
		"\u{03C9}\u{0301}"         => "\u{03CE}",
		"\u{03D2}\u{0301}"         => "\u{03D3}",
		"\u{03D2}\u{0308}"         => "\u{03D4}",
		"\u{0415}\u{0300}"         => "\u{0400}",
		"\u{0415}\u{0308}"         => "\u{0401}",
		"\u{0413}\u{0301}"         => "\u{0403}",
		"\u{0406}\u{0308}"         => "\u{0407}",
		"\u{041A}\u{0301}"         => "\u{040C}",
		"\u{0418}\u{0300}"         => "\u{040D}",
		"\u{0423}\u{0306}"         => "\u{040E}",
		"\u{0418}\u{0306}"         => "\u{0419}",
		"\u{0438}\u{0306}"         => "\u{0439}",
		"\u{0435}\u{0300}"         => "\u{0450}",
		"\u{0435}\u{0308}"         => "\u{0451}",
		"\u{0433}\u{0301}"         => "\u{0453}",
		"\u{0456}\u{0308}"         => "\u{0457}",
		"\u{043A}\u{0301}"         => "\u{045C}",
		"\u{0438}\u{0300}"         => "\u{045D}",
		"\u{0443}\u{0306}"         => "\u{045E}",
		"\u{0474}\u{030F}"         => "\u{0476}",
		"\u{0475}\u{030F}"         => "\u{0477}",
		"\u{0416}\u{0306}"         => "\u{04C1}",
		"\u{0436}\u{0306}"         => "\u{04C2}",
		"\u{0410}\u{0306}"         => "\u{04D0}",
		"\u{0430}\u{0306}"         => "\u{04D1}",
		"\u{0410}\u{0308}"         => "\u{04D2}",
		"\u{0430}\u{0308}"         => "\u{04D3}",
		"\u{0415}\u{0306}"         => "\u{04D6}",
		"\u{0435}\u{0306}"         => "\u{04D7}",
		"\u{04D8}\u{0308}"         => "\u{04DA}",
		"\u{04D9}\u{0308}"         => "\u{04DB}",
		"\u{0416}\u{0308}"         => "\u{04DC}",
		"\u{0436}\u{0308}"         => "\u{04DD}",
		"\u{0417}\u{0308}"         => "\u{04DE}",
		"\u{0437}\u{0308}"         => "\u{04DF}",
		"\u{0418}\u{0304}"         => "\u{04E2}",
		"\u{0438}\u{0304}"         => "\u{04E3}",
		"\u{0418}\u{0308}"         => "\u{04E4}",
		"\u{0438}\u{0308}"         => "\u{04E5}",
		"\u{041E}\u{0308}"         => "\u{04E6}",
		"\u{043E}\u{0308}"         => "\u{04E7}",
		"\u{04E8}\u{0308}"         => "\u{04EA}",
		"\u{04E9}\u{0308}"         => "\u{04EB}",
		"\u{042D}\u{0308}"         => "\u{04EC}",
		"\u{044D}\u{0308}"         => "\u{04ED}",
		"\u{0423}\u{0304}"         => "\u{04EE}",
		"\u{0443}\u{0304}"         => "\u{04EF}",
		"\u{0423}\u{0308}"         => "\u{04F0}",
		"\u{0443}\u{0308}"         => "\u{04F1}",
		"\u{0423}\u{030B}"         => "\u{04F2}",
		"\u{0443}\u{030B}"         => "\u{04F3}",
		"\u{0427}\u{0308}"         => "\u{04F4}",
		"\u{0447}\u{0308}"         => "\u{04F5}",
		"\u{042B}\u{0308}"         => "\u{04F8}",
		"\u{044B}\u{0308}"         => "\u{04F9}",
	);

	/**
	 * An order number only from a term that IS one: digits, optionally after
	 * "#". Digits inside other text ("ali42@example.com") are not an order
	 * number - they would outrank the real match (Phase 1B audit, S04).
	 */
	public static function order_number( string $raw ): string {
		if ( 1 !== preg_match( '/^\s*#?\s*\d+\s*$/u', $raw ) ) {
			return '';
		}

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
	 * E.164 comparison form.
	 *
	 * Decision K-001 (2026-12-19, product owner): a number written without an
	 * international prefix belongs to $calling_code's country - the order's
	 * billing country when stored, the store's country when searched. Measured
	 * before: "5329871234" stored was not found by "0532 987 12 34".
	 *
	 *   +90 532... / 0090 532...  -> international as written; $calling_code ignored
	 *   0532...                   -> trunk 0 dropped, calling code added
	 *   532...                    -> calling code added
	 *   90532... (code, no +)     -> already international
	 *   +90 (0)532...             -> bracketed trunk zero dropped
	 *
	 * With an empty $calling_code nothing is guessed: digits are kept as typed.
	 *
	 * @param string $raw          The number as typed.
	 * @param string $calling_code Country calling code, e.g. "+90"; "" when unknown.
	 */
	public static function phone( string $raw, string $calling_code = '' ): string {
		// "+90 (0)532..." - the bracketed trunk zero is a print convention, not a digit.
		$raw    = (string) preg_replace( '/\(\s*0\s*\)/', '', $raw );
		$digits = (string) preg_replace( '/\D+/u', '', $raw );

		if ( '' === $digits ) {
			return '';
		}

		if ( str_starts_with( ltrim( $raw ), '+' ) ) {
			return '+' . $digits;
		}

		if ( str_starts_with( $digits, '00' ) ) {
			return '+' . substr( $digits, 2 );
		}

		$code = (string) preg_replace( '/\D+/', '', $calling_code );

		if ( '' === $code ) {
			return '+' . $digits;
		}

		if ( str_starts_with( $digits, '0' ) ) {
			return '+' . $code . substr( $digits, 1 );
		}

		/*
		 * The calling code typed without "+": the remainder must still look
		 * like a subscriber number, so a short national number that merely
		 * begins with the same digits is not mistaken for one.
		 */
		if ( str_starts_with( $digits, $code ) && strlen( $digits ) - strlen( $code ) >= 8 ) {
			return '+' . $digits;
		}

		return '+' . $code . $digits;
	}

	/**
	 * Every stored form the typed number may have, canonical form first.
	 *
	 * K-001 gives a number ONE comparison form, but three spellings of the same
	 * subscriber still end in different ones: the trunk zero kept after the
	 * code ("+90 0532..."), a zero that is part of the number (Italian
	 * landlines, "+39 06...") and a national number that begins with its own
	 * country code (Indian "91234 56789"). The stored index stays as it is; the
	 * SEARCH asks for the equivalents. At most four values.
	 *
	 * Only $calling_code's own numbers get equivalents. A number written for
	 * another country, or with no known code, is searched as typed.
	 *
	 * @param string $raw          The number as typed.
	 * @param string $calling_code Country calling code, e.g. "+90"; "" when unknown.
	 * @return list<string>
	 */
	public static function phone_variants( string $raw, string $calling_code = '' ): array {
		$canonical = self::phone( $raw, $calling_code );

		if ( '' === $canonical ) {
			return array();
		}

		$variants = array( $canonical );
		$code     = (string) preg_replace( '/\D+/', '', $calling_code );

		if ( '' === $code || ! str_starts_with( $canonical, '+' . $code ) ) {
			return $variants;
		}

		$national = substr( $canonical, 1 + strlen( $code ) );

		// The zero after the code: drop the one that is there, or add it.
		$variants[] = str_starts_with( $national, '0' )
			? '+' . $code . substr( $national, 1 )
			: '+' . $code . '0' . $national;

		// "+91 91234 56789": stored without a prefix, phone() read its first
		// digits as the code. The same 8-digit floor as there.
		if ( str_starts_with( $national, $code ) && strlen( $national ) - strlen( $code ) >= 8 ) {
			$variants[] = '+' . $national;
		}

		// "9123456789" typed bare: phone() took "91" for the code; the whole
		// term may be the national number.
		$digits   = (string) preg_replace( '/\D+/u', '', $raw );
		$prefixed = str_starts_with( ltrim( $raw ), '+' ) || str_starts_with( $digits, '00' );

		if ( ! $prefixed && '+' . $digits === $canonical ) {
			$variants[] = '+' . $code . $digits;
		}

		return array_values( array_unique( $variants ) );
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
	 * Pure-PHP Unicode NFC composition fallback used when ext-intl is absent.
	 *
	 * Exposed as a static helper so the fallback path is exercised directly in
	 * test suites even on hosts where ext-intl IS loaded.
	 */
	public static function compose_nfc_fallback( string $value ): string {
		if ( 1 !== preg_match( '/\p{Mn}/u', $value ) ) {
			return $value;
		}

		return strtr( $value, self::NFC_FALLBACK_MAP );
	}

	/**
	 * Compose Unicode text to NFC.
	 *
	 * With ext-intl every non-ASCII value is normalized: a combining-mark
	 * pre-check is NOT a valid shortcut, because some decomposed text has no
	 * combining mark at all (Hangul conjoining jamo, U+1100 + U+1161 -> U+AC00).
	 * Without ext-intl the pure-PHP table covers U+0080..U+04FF only.
	 */
	private static function to_nfc( string $value ): string {
		if ( 1 !== preg_match( '/[^\x00-\x7F]/', $value ) ) {
			return $value;
		}

		if ( function_exists( 'normalizer_normalize' ) && class_exists( \Normalizer::class ) ) {
			$normalized = normalizer_normalize( $value, \Normalizer::FORM_C );

			if ( is_string( $normalized ) ) {
				return $normalized;
			}
		}

		return self::compose_nfc_fallback( $value );
	}

	/**
	 * Shared Unicode NFC + Turkish letter fold + lowercase + whitespace collapse.
	 *
	 * Name, company and address all call this helper rather than duplicating
	 * the pipeline so the three fields can never silently drift apart.
	 */
	private static function fold( string $raw ): string {
		$value = self::to_nfc( trim( $raw ) );
		$value = strtr( $value, self::LETTER_FOLD );
		$value = mb_strtolower( $value, 'UTF-8' );

		// Collapse internal whitespace so "Acme  Ltd" and "Acme Ltd" compare equal.
		return (string) preg_replace( '/\s+/u', ' ', $value );
	}
}
