/**
 * Group a count the way the admin language does it (1,284 or 1.284).
 *
 * WordPress puts its locale into <html lang>, and a few of them are not valid
 * language tags ("pt-PT-ao90"). Intl throws on those, and a throw while
 * rendering takes the whole screen down.
 *
 * @param {number} count
 * @return {string} Formatted count.
 */
export default function formatCount( count ) {
	try {
		return new Intl.NumberFormat( document.documentElement.lang || undefined ).format( count );
	} catch ( _err ) {
		return new Intl.NumberFormat().format( count );
	}
}
