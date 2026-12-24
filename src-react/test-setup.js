/*
 * A test that makes the screen write to the console fails, even when every
 * assertion in it passes. React reports missing keys, updates outside act()
 * and unknown DOM attributes only there. @wordpress/scripts used to bring this
 * check with its Jest preset; without this file it would be lost silently.
 */
const METHODS = [ 'error', 'warn', 'info', 'log' ];

let calls = [];

beforeEach( () => {
	calls = [];
	METHODS.forEach( ( method ) => {
		jest.spyOn( console, method ).mockImplementation( ( ...args ) => {
			calls.push( `console.${ method }: ${ args.map( String ).join( ' ' ) }` );
		} );
	} );
} );

afterEach( () => {
	METHODS.forEach( ( method ) => console[ method ].mockRestore?.() );
	expect( calls ).toEqual( [] );
} );
