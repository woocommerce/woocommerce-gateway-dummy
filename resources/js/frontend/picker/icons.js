/**
 * The picker's icons: small line drawings that take the colour of their text.
 */

const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

// The icon of each outcome badge.
export const BADGE_ICONS = {
	succeeds: 'check',
	declined: 'cross',
	needs_approval: 'lock',
	pending: 'clock',
};

export const ICON_VIEW_BOX = '0 0 16 16';

const PATHS = {
	check: 'M3 8.6l3.2 3.2L13 4.7',
	cross: 'M4.2 4.2l7.6 7.6m0-7.6l-7.6 7.6',
	lock: 'M4 7.5h8v6H4zM5.8 7.5V5.3a2.2 2.2 0 014.4 0v2.2',
	clock: 'M8 2.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM8 5v3.2l2.1 1.3',
	chevron: 'M3.5 6l4.5 4.5L12.5 6',
};

/**
 * The path of an icon, for a caller that draws the icon itself.
 *
 * @param {string} name `check`, `cross`, `lock`, `clock` or `chevron`.
 * @return {string} The path data, or an empty string for an unknown name.
 */
export function getIconPath( name ) {
	return PATHS[ name ] || '';
}

/**
 * Creates a decorative icon, hidden from assistive technology.
 *
 * @param {string}   name          `check`, `cross`, `lock`, `clock` or `chevron`.
 * @param {Document} ownerDocument Document the icon is created in.
 * @return {SVGElement|null} The icon, or null for an unknown name.
 */
export function createIcon( name, ownerDocument ) {
	if ( ! PATHS[ name ] ) {
		return null;
	}

	const icon = ownerDocument.createElementNS( SVG_NAMESPACE, 'svg' );
	const path = ownerDocument.createElementNS( SVG_NAMESPACE, 'path' );

	icon.setAttribute( 'class', 'wc-gateway-dummy-picker__icon' );
	icon.setAttribute( 'viewBox', ICON_VIEW_BOX );
	icon.setAttribute( 'width', '16' );
	icon.setAttribute( 'height', '16' );
	icon.setAttribute( 'fill', 'none' );
	icon.setAttribute( 'stroke', 'currentColor' );
	icon.setAttribute( 'stroke-width', '2' );
	icon.setAttribute( 'stroke-linecap', 'round' );
	icon.setAttribute( 'stroke-linejoin', 'round' );
	icon.setAttribute( 'aria-hidden', 'true' );
	icon.setAttribute( 'focusable', 'false' );
	path.setAttribute( 'd', PATHS[ name ] );
	icon.append( path );

	return icon;
}
