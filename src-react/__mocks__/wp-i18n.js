export function __( text ) {
	return text;
}

export function sprintf( format, ...args ) {
	let i = 0;
	return String( format ).replace( /%[sd]/g, () =>
		undefined !== args[ i ] ? String( args[ i++ ] ) : ''
	);
}

export function _n( single, plural, number ) {
	return 1 === number ? single : plural;
}
