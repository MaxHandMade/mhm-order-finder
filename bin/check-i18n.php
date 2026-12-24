<?php
/**
 * Prove that languages/ says what the source says, in every bundled language.
 *
 * Usage (needs WP-CLI on the PATH):
 *   php bin/check-i18n.php
 *
 * Exit codes: 0 clean · 1 findings · 2 could not measure. 2 is a failure too.
 *
 * WHY THIS EXISTS
 *
 * No tool in the chain reports its own mistakes. make-pot skips a call it
 * cannot parse, update-po guesses and marks the guess fuzzy, make-json can keep
 * an old value - all of them print "Success". So the files are read here and
 * compared with each other:
 *
 *   source -> .pot       a fresh template holds the same strings, and every
 *                        gettext call found by a plain text search is in it
 *   src-react -> bundle  the .pot reads the compiled bundle; the JSX must hold
 *                        the same strings
 *   .pot -> .po          same strings; none empty, fuzzy, or with different
 *                        placeholders
 *   .po -> compiled      .mo and .l10n.php hold exactly the .po's PHP strings,
 *                        .json exactly its React strings (WP-CLI 3 splits them)
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

const MHMORDERFINDER_I18N_DOMAIN = 'mhm-order-finder';
const MHMORDERFINDER_I18N_BUNDLE = 'assets/admin/order-finder.js';

$root      = dirname( __DIR__ );
$languages = $root . '/languages';
$findings  = array();

/**
 * Stop: the comparison itself could not be made.
 *
 * @param string $message Text.
 * @return never
 */
function mhmorderfinder_i18n_unmeasured( string $message ) {
	fwrite( STDERR, 'NOT MEASURED: ' . $message . PHP_EOL );
	exit( 2 );
}

/**
 * Read a .po or .pot file.
 *
 * @param string $path File.
 * @return array<string, array{id: string, plural: string, str: array<int, string>, fuzzy: bool, files: list<string>, notes: list<string>}>
 *         Keyed the way gettext keys messages: context, EOT, msgid. The header is under ''.
 */
function mhmorderfinder_i18n_read_po( string $path ): array {
	$text = file_get_contents( $path );

	if ( false === $text ) {
		mhmorderfinder_i18n_unmeasured( "cannot read {$path}" );
	}

	$entries = array();

	foreach ( preg_split( "/\n\\s*\n/", str_replace( "\r\n", "\n", $text ) ) as $block ) {
		$raw   = array();
		$entry = array(
			'id'     => '',
			'plural' => '',
			'str'    => array(),
			'fuzzy'  => false,
			'files'  => array(),
			'notes'  => array(),
		);
		$field = '';

		foreach ( explode( "\n", $block ) as $line ) {
			$line = trim( $line );

			if ( str_starts_with( $line, '#~' ) ) {
				continue;
			}
			if ( str_starts_with( $line, '#,' ) ) {
				$entry['fuzzy'] = $entry['fuzzy'] || str_contains( $line, 'fuzzy' );
			} elseif ( str_starts_with( $line, '#:' ) ) {
				// Line numbers move with every edit; the file does not.
				foreach ( preg_split( '/\s+/', trim( substr( $line, 2 ) ) ) as $reference ) {
					$entry['files'][] = (string) preg_replace( '/:\d+$/', '', $reference );
				}
			} elseif ( str_starts_with( $line, '#.' ) ) {
				$entry['notes'][] = trim( substr( $line, 2 ) );
			} elseif ( preg_match( '/^(msgctxt|msgid|msgid_plural|msgstr(?:\[\d+\])?)\s+"(.*)"$/', $line, $match ) ) {
				$field         = $match[1];
				$raw[ $field ] = stripcslashes( $match[2] );
			} elseif ( '' !== $field && preg_match( '/^"(.*)"$/', $line, $match ) ) {
				$raw[ $field ] .= stripcslashes( $match[1] );
			}
		}

		if ( ! isset( $raw['msgid'] ) ) {
			continue;
		}

		$entry['id']     = $raw['msgid'];
		$entry['plural'] = $raw['msgid_plural'] ?? '';
		$entry['files']  = array_values( array_unique( $entry['files'] ) );
		sort( $entry['files'] );

		foreach ( $raw as $name => $value ) {
			if ( str_starts_with( $name, 'msgstr' ) ) {
				$entry['str'][] = $value;
			}
		}

		$key = ( isset( $raw['msgctxt'] ) ? $raw['msgctxt'] . "\4" : '' ) . $raw['msgid'];

		if ( isset( $entries[ $key ] ) ) {
			mhmorderfinder_i18n_unmeasured( "duplicate entry in {$path}: {$raw['msgid']}" );
		}

		$entries[ $key ] = $entry;
	}

	return $entries;
}

/**
 * Extract the strings of some paths into a throwaway template.
 *
 * @param string $root    Plugin root.
 * @param string $include Comma separated paths.
 * @return array<string, array<string, mixed>>
 */
function mhmorderfinder_i18n_extract( string $root, string $include ): array {
	$wp = trim( (string) shell_exec( 'command -v wp' ) );

	if ( '' === $wp ) {
		mhmorderfinder_i18n_unmeasured( 'WP-CLI is not on the PATH.' );
	}

	$target = (string) tempnam( sys_get_temp_dir(), 'i18n' );
	$output = array();
	$code   = 1;
	exec(
		sprintf(
			'php -d memory_limit=768M %s i18n make-pot %s %s --slug=%s --domain=%s --include=%s 2>&1',
			escapeshellarg( $wp ),
			escapeshellarg( $root ),
			escapeshellarg( $target ),
			MHMORDERFINDER_I18N_DOMAIN,
			MHMORDERFINDER_I18N_DOMAIN,
			escapeshellarg( $include )
		),
		$output,
		$code
	);

	if ( 0 !== $code ) {
		unlink( $target );
		mhmorderfinder_i18n_unmeasured( "make-pot failed:\n" . implode( "\n", $output ) );
	}

	$entries = mhmorderfinder_i18n_read_po( $target );
	unlink( $target );

	return $entries;
}

/**
 * Printf placeholders of a string, sorted.
 *
 * @param string $text Text.
 * @return list<string>
 */
function mhmorderfinder_i18n_placeholders( string $text ): array {
	preg_match_all( "/%(?:\\d+\\$)?[-+0#']*\\d*(?:\\.\\d+)?[bcdeEfFgGosuxX]/", str_replace( '%%', '', $text ), $match );
	sort( $match[0] );

	return $match[0];
}

/**
 * Read a .mo file.
 *
 * @param string $path File.
 * @return array<string, string> Key => translations joined by NUL.
 */
function mhmorderfinder_i18n_read_mo( string $path ): array {
	$data = (string) file_get_contents( $path );

	if ( strlen( $data ) < 28 || 0x950412de !== unpack( 'V', $data )[1] ) {
		mhmorderfinder_i18n_unmeasured( "{$path} is not a little-endian .mo file." );
	}

	list( , $count, $ids, $strings ) = unpack( 'V3', $data, 8 );
	$messages = array();

	for ( $i = 0; $i < $count; $i++ ) {
		$id     = unpack( 'V2', $data, $ids + 8 * $i );
		$string = unpack( 'V2', $data, $strings + 8 * $i );
		// A plural entry's key is "singular NUL plural"; WordPress looks up the singular.
		$key              = explode( "\0", substr( $data, $id[2], $id[1] ) )[0];
		$messages[ $key ] = substr( $data, $string[2], $string[1] );
	}

	return $messages;
}

/**
 * Compare compiled messages with what the .po says.
 *
 * @param string                $label    File name for the report.
 * @param array<string, string> $expected Key => text.
 * @param array<string, string> $actual   Key => text.
 * @return list<string>
 */
function mhmorderfinder_i18n_compare( string $label, array $expected, array $actual ): array {
	unset( $actual[''] );
	$found = array();

	foreach ( $expected as $key => $text ) {
		if ( ! array_key_exists( $key, $actual ) ) {
			$found[] = "{$label}: missing \"{$key}\"";
		} elseif ( $actual[ $key ] !== $text ) {
			$found[] = "{$label}: stale \"{$key}\"";
		}
	}
	foreach ( array_diff_key( $actual, $expected ) as $key => $unused ) {
		$found[] = "{$label}: unknown \"{$key}\"";
	}

	return $found;
}

// ─── 1. Source -> template ───────────────────────────────────────────────────

$pot_path = $languages . '/' . MHMORDERFINDER_I18N_DOMAIN . '.pot';

if ( ! is_readable( $pot_path ) ) {
	mhmorderfinder_i18n_unmeasured( "{$pot_path} is missing." );
}

$pot   = mhmorderfinder_i18n_read_po( $pot_path );
$fresh = mhmorderfinder_i18n_extract( $root, 'src,assets/admin,mhm-order-finder.php,uninstall.php' );
unset( $pot[''], $fresh[''] );

if ( array() === $fresh ) {
	mhmorderfinder_i18n_unmeasured( 'the source has no strings, so there is nothing to compare.' );
}

foreach ( $fresh as $key => $entry ) {
	if ( ! isset( $pot[ $key ] ) ) {
		$findings[] = ".pot: missing \"{$key}\"";
	} elseif ( $entry !== $pot[ $key ] ) {
		$findings[] = ".pot: outdated plural, comment or file list for \"{$key}\"";
	}
}
foreach ( array_diff_key( $pot, $fresh ) as $key => $entry ) {
	$findings[] = ".pot: no longer in the source: \"{$key}\"";
}

// A second, dumber look at the source, for calls the extractor skips.
$sources = array( $root . '/mhm-order-finder.php', $root . '/uninstall.php' );

foreach ( array( 'src', 'src-react' ) as $dir ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( preg_match( '/(?<!\.test)\.(php|jsx?)$/', $file->getFilename() ) && ! str_contains( $file->getPathname(), '__mocks__' ) ) {
			$sources[] = $file->getPathname();
		}
	}
}

$calls = 0;

foreach ( $sources as $source ) {
	preg_match_all( '/\b_*(?:esc_html|esc_attr)?_[_enx]x?\(\s*(?:([\'"])((?:(?!\1)[^\\\\]|\\\\.)*)\1)?/', (string) file_get_contents( $source ), $matches, PREG_SET_ORDER );

	foreach ( $matches as $match ) {
		++$calls;
		$text = isset( $match[2] ) ? stripslashes( $match[2] ) : '';

		if ( '' === $text ) {
			$findings[] = basename( $source ) . ': a gettext call without a literal string: ' . trim( $match[0] );
		} elseif ( ! isset( $fresh[ $text ] ) ) {
			$findings[] = basename( $source ) . ": the extractor dropped \"{$text}\"";
		}
	}
}

// ─── 2. src-react -> bundle ──────────────────────────────────────────────────

$jsx     = mhmorderfinder_i18n_extract( $root, 'src-react' );
$bundled = array_filter( $fresh, static fn( array $entry ): bool => in_array( MHMORDERFINDER_I18N_BUNDLE, $entry['files'], true ) );
$jsx     = array_filter( $jsx, static fn( array $entry ): bool => (bool) preg_grep( '#^src-react/#', $entry['files'] ) );

foreach ( array_diff_key( $jsx, $bundled ) as $key => $entry ) {
	$findings[] = "bundle: \"{$key}\" is in src-react only - run npm run build";
}
foreach ( array_diff_key( $bundled, $jsx ) as $key => $entry ) {
	$findings[] = "bundle: \"{$key}\" is no longer in src-react - run npm run build";
}

// ─── 3. Template -> each language -> compiled files ──────────────────────────

$catalogs = glob( $languages . '/' . MHMORDERFINDER_I18N_DOMAIN . '-*.po' );

if ( ! is_array( $catalogs ) || array() === $catalogs ) {
	mhmorderfinder_i18n_unmeasured( 'no .po file in languages/.' );
}

foreach ( $catalogs as $catalog ) {
	$name   = basename( $catalog, '.po' );
	$po     = mhmorderfinder_i18n_read_po( $catalog );
	$header = $po['']['str'][0] ?? '';
	unset( $po[''] );

	if ( ! preg_match( '/nplurals=(\d+)/', $header, $nplurals ) ) {
		mhmorderfinder_i18n_unmeasured( "{$name}.po has no Plural-Forms header." );
	}

	foreach ( array_diff_key( $pot, $po ) as $key => $entry ) {
		$findings[] = "{$name}.po: missing \"{$key}\"";
	}
	foreach ( array_diff_key( $po, $pot ) as $key => $entry ) {
		$findings[] = "{$name}.po: not in the template: \"{$key}\"";
	}
	// The file list decides which compiled file a string goes into.
	foreach ( array_intersect_key( $po, $pot ) as $key => $entry ) {
		if ( $entry['files'] !== $pot[ $key ]['files'] || $entry['plural'] !== $pot[ $key ]['plural'] ) {
			$findings[] = "{$name}.po: outdated plural or file list for \"{$key}\"";
		}
	}

	$expected_php  = array();
	$expected_json = array();

	foreach ( $po as $key => $entry ) {
		$forms = '' === $entry['plural'] ? 1 : (int) $nplurals[1];

		if ( $entry['fuzzy'] ) {
			$findings[] = "{$name}.po: fuzzy \"{$key}\"";
		}
		if ( count( $entry['str'] ) !== $forms || in_array( '', array_map( 'trim', $entry['str'] ), true ) ) {
			$findings[] = "{$name}.po: untranslated \"{$key}\"";
			continue;
		}

		$wanted = mhmorderfinder_i18n_placeholders( '' === $entry['plural'] ? $entry['id'] : $entry['plural'] );

		foreach ( $entry['str'] as $text ) {
			if ( mhmorderfinder_i18n_placeholders( $text ) !== $wanted ) {
				$findings[] = "{$name}.po: different placeholders in \"{$key}\"";
				break;
			}
		}

		if ( array() !== array_diff( $entry['files'], array( MHMORDERFINDER_I18N_BUNDLE ) ) ) {
			$expected_php[ $key ] = implode( "\0", $entry['str'] );
		}
		if ( in_array( MHMORDERFINDER_I18N_BUNDLE, $entry['files'], true ) ) {
			$expected_json[ $key ] = implode( "\0", $entry['str'] );
		}
	}

	// WordPress asks for this exact name: domain, locale, md5 of the script path.
	$json_name = $name . '-' . md5( MHMORDERFINDER_I18N_BUNDLE ) . '.json';

	foreach ( array( $name . '.mo', $name . '.l10n.php', $json_name ) as $file ) {
		if ( ! is_readable( $languages . '/' . $file ) ) {
			$findings[] = "{$file} is missing.";
			continue;
		}

		$path   = $languages . '/' . $file;
		$actual = array();

		if ( str_ends_with( $file, '.mo' ) ) {
			$actual = mhmorderfinder_i18n_read_mo( $path );
		} elseif ( str_ends_with( $file, '.php' ) ) {
			$actual = ( include $path )['messages'] ?? array();
		} else {
			$json = json_decode( (string) file_get_contents( $path ), true );

			foreach ( $json['locale_data']['messages'] ?? array() as $key => $forms ) {
				$actual[ $key ] = '' === $key ? '' : implode( "\0", $forms );
			}
		}

		array_push( $findings, ...mhmorderfinder_i18n_compare( $file, str_ends_with( $file, '.json' ) ? $expected_json : $expected_php, $actual ) );
	}

	foreach ( (array) glob( $languages . '/' . $name . '-*.json' ) as $json_path ) {
		if ( basename( (string) $json_path ) !== $json_name ) {
			$findings[] = basename( (string) $json_path ) . ' belongs to no script; WordPress never loads it.';
		}
	}

	printf( "%s: %d strings (%d in PHP, %d on the React screen).\n", $name, count( $po ), count( $expected_php ), count( $expected_json ) );
}

if ( array() !== $findings ) {
	fwrite( STDERR, implode( "\n", $findings ) . "\n" . count( $findings ) . " finding(s).\n" );
	exit( 1 );
}

printf( "OK: %d strings, %d gettext calls, %d language(s).\n", count( $fresh ), $calls, count( $catalogs ) );
