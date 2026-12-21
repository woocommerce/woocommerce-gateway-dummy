/**
 * Text matching for the picker's filter. Pure functions, no DOM.
 */

/**
 * Lowercases a text and removes accents, so a filter typed without them still
 * finds a translated label.
 *
 * @param {string} text Any text.
 * @return {string} The text in the form both sides of a match are compared in.
 */
function normalize( text ) {
	return String( text )
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.toLowerCase()
		.trim();
}

// Words are runs of letters and digits; anything else separates them.
const SEPARATORS = /[^\p{L}\p{N}]+/u;

/**
 * Builds what an option is searched by.
 *
 * @param {Array<string|undefined>} parts Everything the option can be found by.
 * @return {{ words: string[], compact: string }} The words of the option, and
 *                                               its whole text without any white space.
 */
export function getSearchText( parts ) {
	const text = normalize( parts.filter( Boolean ).join( ' ' ) );

	return {
		words: text.split( SEPARATORS ).filter( Boolean ),
		compact: text.replace( /\s+/g, '' ),
	};
}

/**
 * Creates the test for one typed filter. Every typed word must start a word of
 * the option, so "then" does not find "authentication". A filter with a digit
 * is also tried as one run of characters, so a card number or an IBAN matches
 * however its digits are spaced.
 *
 * @param {string} query What the shopper typed.
 * @return {function({ words: string[], compact: string }): boolean} Whether a search text matches.
 */
export function createMatcher( query ) {
	const text = normalize( query );
	const words = text.split( SEPARATORS ).filter( Boolean );
	const compact = text.replace( /\s+/g, '' );
	const hasDigit = /\d/.test( compact );

	return ( searchText ) =>
		words.every( ( word ) =>
			searchText.words.some( ( candidate ) =>
				candidate.startsWith( word )
			)
		) ||
		( hasDigit && searchText.compact.includes( compact ) );
}
