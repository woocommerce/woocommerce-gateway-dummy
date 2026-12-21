/**
 * Searchable picker for the test instruments.
 *
 * Upgrades a native `<select>` (with `<optgroup>`s) into a combobox: a text
 * field that filters a list of options, each with a title, a one-line summary
 * and an outcome badge. The list opens in place, under the field, so nothing
 * around it can clip it and it fits a narrow column. The `<select>` stays in
 * the form as the value and fires `input` and `change` like a native one.
 */

import { BADGE_ICONS, createIcon } from './icons';
import { createMatcher, getSearchText } from './search';
import './picker.scss';

const BLOCK = 'wc-gateway-dummy-picker';

// Long enough for a typed word to end before its result count is announced.
const ANNOUNCEMENT_DELAY = 400;

const destroyers = new WeakMap();
let lastId = 0;

/**
 * Creates an element with a class and attributes.
 *
 * @param {Document} ownerDocument Document the element is created in.
 * @param {string}   tagName       Tag name.
 * @param {string}   className     Class attribute.
 * @param {Object}   attributes    Attribute name => value.
 * @return {HTMLElement} The element.
 */
function createElement( ownerDocument, tagName, className, attributes = {} ) {
	const element = ownerDocument.createElement( tagName );

	element.className = className;
	Object.keys( attributes ).forEach( ( name ) => {
		element.setAttribute( name, attributes[ name ] );
	} );

	return element;
}

/**
 * Puts an attribute back to what it was before the picker changed it.
 *
 * @param {Element}     element Element.
 * @param {string}      name    Attribute name.
 * @param {string|null} value   Earlier value, or null when there was none.
 */
function restoreAttribute( element, name, value ) {
	if ( null === value ) {
		element.removeAttribute( name );
	} else {
		element.setAttribute( name, value );
	}
}

/**
 * Calls back when a script assigns `value` or `selectedIndex` of a select.
 * Such an assignment fires no event, so the properties are wrapped on this one
 * element for as long as the picker is mounted.
 *
 * @param {HTMLSelectElement} select   The select.
 * @param {Function}          onAssign Called after each assignment.
 * @return {Function} Removes the wrappers.
 */
function observeAssignments( select, onAssign ) {
	const restorers = [ 'value', 'selectedIndex' ].map( ( property ) => {
		const own = Object.getOwnPropertyDescriptor( select, property );
		const descriptor =
			own ||
			Object.getOwnPropertyDescriptor(
				Object.getPrototypeOf( select ),
				property
			);

		if ( ! descriptor || ! descriptor.set || ! descriptor.configurable ) {
			return () => {};
		}

		Object.defineProperty( select, property, {
			configurable: true,
			enumerable: descriptor.enumerable,
			get() {
				return descriptor.get.call( this );
			},
			set( newValue ) {
				descriptor.set.call( this, newValue );
				onAssign();
			},
		} );

		return () => {
			if ( own ) {
				Object.defineProperty( select, property, own );
			} else {
				delete select[ property ];
			}
		};
	} );

	return () => restorers.forEach( ( restore ) => restore() );
}

/**
 * Builds the picker next to a select and hides the select.
 *
 * @param {HTMLSelectElement} select      The select to upgrade.
 * @param {Object[]}          instruments Display data per option value.
 * @param {Object}            i18n        Translated strings.
 * @return {Function} Removes the picker and restores the select.
 */
function mount( select, instruments, i18n ) {
	const ownerDocument = select.ownerDocument;
	const view = ownerDocument.defaultView;
	const id = `${ BLOCK }-${ ++lastId }`;
	const badgeLabels = i18n.badges || {};
	const instrumentsById = new Map(
		instruments.map( ( instrument ) => [
			String( instrument.id ),
			instrument,
		] )
	);
	const create = ( tagName, element, attributes ) =>
		createElement(
			ownerDocument,
			tagName,
			element ? `${ BLOCK }__${ element }` : BLOCK,
			attributes
		);

	const entries = [];
	const groups = [];
	let visible = entries;
	let activeEntry = null;
	let shownEntry = null;
	let isOpen = false;
	let isFiltering = false;
	let isDestroyed = false;
	let announcementTimer = 0;
	let lastPointerPosition = '';
	let lastPointerType = '';

	/*
	 * Markup.
	 */

	const root = create( 'div', '' );
	const control = create( 'div', 'control' );
	const value = create( 'div', 'value' );
	const input = create( 'input', 'input', {
		id: `${ id }-input`,
		type: 'text',
		role: 'combobox',
		'aria-expanded': 'false',
		'aria-controls': `${ id }-list`,
		'aria-autocomplete': 'list',
		'aria-describedby': `${ id }-summary ${ id }-badge`,
		autocomplete: 'off',
		autocapitalize: 'none',
		autocorrect: 'off',
		spellcheck: 'false',
		placeholder: i18n.searchPlaceholder || '',
	} );
	const summary = create( 'span', 'summary', { id: `${ id }-summary` } );
	const currentBadge = create( 'span', 'current-badge', {
		id: `${ id }-badge`,
	} );
	const toggle = create( 'span', 'toggle', { 'aria-hidden': 'true' } );
	const popup = create( 'div', 'popup', { hidden: '' } );
	const list = create( 'div', 'list', {
		id: `${ id }-list`,
		role: 'listbox',
		tabindex: '-1',
	} );
	const empty = create( 'div', 'empty', { hidden: '' } );
	const live = create( 'div', 'live', {
		role: 'status',
		'aria-live': 'polite',
		'aria-atomic': 'true',
	} );

	const createBadge = ( badge ) => {
		if ( ! badge || ! badgeLabels[ badge ] ) {
			return null;
		}

		const modifier = String( badge )
			.toLowerCase()
			.replace( /[^a-z0-9]+/g, '-' );
		const element = create(
			'span',
			`badge ${ BLOCK }__badge--${ modifier }`
		);
		const icon = createIcon( BADGE_ICONS[ badge ], ownerDocument );
		const label = create( 'span', 'badge-label' );

		label.textContent = badgeLabels[ badge ];
		if ( icon ) {
			element.append( icon );
		}
		element.append( label );

		return element;
	};

	const addEntry = ( option, parent, groupLabel ) => {
		const instrument = instrumentsById.get( option.value ) || {};
		const title = instrument.title || option.textContent.trim();
		const element = create( 'div', 'option', {
			id: `${ id }-option-${ entries.length }`,
			role: 'option',
			'aria-selected': 'false',
		} );
		const check = create( 'span', 'check', { 'aria-hidden': 'true' } );
		const text = create( 'span', 'option-text' );
		const titleElement = create( 'span', 'option-title' );
		const badge = createBadge( instrument.badge );
		const entry = {
			option,
			element,
			title,
			summary: instrument.summary || '',
			badge: instrument.badge || '',
			searchText: getSearchText( [
				title,
				instrument.summary,
				badgeLabels[ instrument.badge ],
				instrument.keywords,
				option.value,
				groupLabel,
			] ),
		};

		check.append( createIcon( 'check', ownerDocument ) );
		titleElement.textContent = title;
		text.append( titleElement );
		if ( entry.summary ) {
			const summaryElement = create( 'span', 'option-summary' );

			summaryElement.textContent = entry.summary;
			text.append( summaryElement );
		}
		element.append( check, text );
		if ( badge ) {
			element.append( badge );
		}

		parent.append( element );
		entries.push( entry );

		return entry;
	};

	Array.from( select.children ).forEach( ( child ) => {
		if ( 'OPTION' === child.tagName ) {
			addEntry( child, list, '' );
		} else if ( 'OPTGROUP' === child.tagName ) {
			const labelId = `${ id }-group-${ groups.length }`;
			const element = create( 'div', 'group', {
				role: 'group',
				'aria-labelledby': labelId,
			} );
			const label = create( 'div', 'group-label', { id: labelId } );

			label.textContent = child.label;
			element.append( label );
			list.append( element );
			groups.push( {
				element,
				entries: Array.from( child.children ).map( ( option ) =>
					addEntry( option, element, child.label )
				),
			} );
		}
	} );

	empty.textContent = i18n.noMatches || '';
	toggle.append( createIcon( 'chevron', ownerDocument ) );
	value.append( input, summary );
	control.append( value, currentBadge, toggle );
	popup.append( list, empty );
	root.append( control, popup, live );

	/*
	 * State.
	 */

	const getSelected = () =>
		entries.find( ( entry ) => entry.option.selected ) || null;

	const getEntry = ( event ) => {
		const element = event.target.closest( '[role="option"]' );

		return entries.find( ( entry ) => entry.element === element ) || null;
	};

	// Shows the select's current option in the closed field and in the list.
	const sync = () => {
		const selected = getSelected();
		const title = selected ? selected.title : '';

		if ( selected !== shownEntry ) {
			const badge = selected ? createBadge( selected.badge ) : null;

			shownEntry = selected;
			entries.forEach( ( entry ) => {
				entry.element.classList.toggle(
					'is-selected',
					entry === selected
				);
			} );
			summary.textContent = selected ? selected.summary : '';
			currentBadge.replaceChildren( ...( badge ? [ badge ] : [] ) );
		}

		if ( ! isFiltering && input.value !== title ) {
			input.value = title;
		}
	};

	// Scrolls the list, never the page, and keeps a group's heading in sight.
	const scrollToEntry = ( entry ) => {
		const group = groups.find( ( { entries: groupEntries } ) =>
			groupEntries.includes( entry )
		);
		const isFirstOfGroup =
			group &&
			entry ===
				group.entries.find( ( groupEntry ) =>
					visible.includes( groupEntry )
				);
		const frame = list.getBoundingClientRect();
		const top = (
			isFirstOfGroup ? group : entry
		).element.getBoundingClientRect().top;
		const bottom = entry.element.getBoundingClientRect().bottom;

		if ( entry === visible[ 0 ] ) {
			list.scrollTop = 0;
		} else if ( top < frame.top ) {
			list.scrollTop -= frame.top - top;
		} else if ( bottom > frame.bottom ) {
			list.scrollTop += bottom - frame.bottom;
		}
	};

	// Shows the options around the current one when the list opens.
	const centerEntry = ( entry ) => {
		const frame = list.getBoundingClientRect();
		const box = entry.element.getBoundingClientRect();

		list.scrollTop +=
			box.top + box.height / 2 - ( frame.top + frame.height / 2 );
	};

	const setActive = ( entry, shouldScroll = true ) => {
		if ( activeEntry ) {
			activeEntry.element.classList.remove( 'is-active' );
			activeEntry.element.setAttribute( 'aria-selected', 'false' );
		}

		activeEntry = entry;

		if ( ! entry ) {
			input.removeAttribute( 'aria-activedescendant' );
			return;
		}

		entry.element.classList.add( 'is-active' );
		entry.element.setAttribute( 'aria-selected', 'true' );
		input.setAttribute( 'aria-activedescendant', entry.element.id );
		if ( shouldScroll ) {
			scrollToEntry( entry );
		}
	};

	const applyFilter = ( query ) => {
		const matches = createMatcher( query );
		const selected = getSelected();

		visible = entries.filter( ( entry ) => {
			const isMatch = matches( entry.searchText );

			entry.element.hidden = ! isMatch;

			return isMatch;
		} );
		groups.forEach( ( group ) => {
			group.element.hidden = ! group.entries.some( ( entry ) =>
				visible.includes( entry )
			);
		} );
		list.hidden = 0 === visible.length;
		empty.hidden = 0 !== visible.length;

		setActive(
			'' === query.trim() && selected ? selected : visible[ 0 ] || null
		);
	};

	const announce = () => {
		const message = visible.length
			? String( i18n.resultsCount || '' ).replace( '%d', visible.length )
			: i18n.noMatches || '';

		view.clearTimeout( announcementTimer );
		announcementTimer = view.setTimeout( () => {
			live.textContent = message;
		}, ANNOUNCEMENT_DELAY );
	};

	const close = () => {
		if ( ! isOpen ) {
			return;
		}

		isOpen = false;
		isFiltering = false;
		root.classList.remove( 'is-open' );
		popup.hidden = true;
		input.setAttribute( 'aria-expanded', 'false' );
		setActive( null );
		view.clearTimeout( announcementTimer );
		live.textContent = '';
		ownerDocument.removeEventListener(
			'pointerdown',
			onDocumentPointerDown,
			true
		);
		sync();
	};

	const open = ( query ) => {
		const wasOpen = isOpen;

		if ( ! wasOpen ) {
			isOpen = true;
			root.classList.add( 'is-open' );
			popup.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			ownerDocument.addEventListener(
				'pointerdown',
				onDocumentPointerDown,
				true
			);
		}

		applyFilter( query );

		if ( ! wasOpen ) {
			if ( activeEntry ) {
				centerEntry( activeEntry );
			}
			// The list opens in the page flow: bring its end into the viewport.
			root.scrollIntoView( { block: 'nearest' } );
		}
	};

	const choose = ( entry ) => {
		const isChange = ! entry.option.selected;

		entry.option.selected = true;
		close();

		if ( isChange ) {
			select.dispatchEvent(
				new view.Event( 'input', { bubbles: true } )
			);
			select.dispatchEvent(
				new view.Event( 'change', { bubbles: true } )
			);
		}
	};

	const moveActive = ( step ) => {
		const index = visible.indexOf( activeEntry );
		let next = step > 0 ? 0 : visible.length - 1;

		if ( -1 !== index ) {
			next = ( index + step + visible.length ) % visible.length;
		}

		setActive( visible[ next ] || null );
	};

	/*
	 * Events.
	 */

	const labels = Array.from( select.labels || [] );

	function onDocumentPointerDown( event ) {
		if ( ! root.isConnected ) {
			destroy();
		} else if (
			! root.contains( event.target ) &&
			! labels.some( ( label ) => label.contains( event.target ) )
		) {
			close();
		}
	}

	const onFocus = () => {
		if ( ! isOpen ) {
			sync();
			// Typing replaces the title of the current option.
			input.select();
		}
	};

	const onFocusOut = ( event ) => {
		if ( ! root.contains( event.relatedTarget ) ) {
			close();
		}
	};

	const onInput = () => {
		isFiltering = true;
		open( input.value );
		announce();
	};

	// The filter text is not a form value: its events stay inside the picker.
	const onOwnFieldEvent = ( event ) => {
		event.stopPropagation();
	};

	const onKeyDown = ( event ) => {
		if ( event.isComposing ) {
			return;
		}

		switch ( event.key ) {
			case 'ArrowDown':
			case 'ArrowUp':
				event.preventDefault();
				if ( ! isOpen ) {
					sync();
					open( '' );
				} else if ( event.altKey && 'ArrowUp' === event.key ) {
					close();
					input.select();
				} else {
					moveActive( 'ArrowDown' === event.key ? 1 : -1 );
				}
				break;

			case 'Home':
			case 'End':
				if ( isOpen && visible.length ) {
					event.preventDefault();
					setActive(
						visible[ 'Home' === event.key ? 0 : visible.length - 1 ]
					);
				}
				break;

			case 'Enter':
				// The picker takes Enter, open or closed, so choosing a test
				// instrument never submits the form around it.
				event.preventDefault();
				if ( ! isOpen ) {
					sync();
					open( '' );
				} else if ( activeEntry ) {
					choose( activeEntry );
					input.select();
				}
				break;

			case 'Escape':
				if ( isOpen ) {
					event.preventDefault();
					event.stopPropagation();
					close();
					input.select();
				}
				break;

			case 'Tab':
				close();
				break;
		}
	};

	const onControlMouseDown = ( event ) => {
		// Keeps the focus in the field when its padding or the arrow is pressed.
		if ( event.target !== input ) {
			event.preventDefault();
			input.focus();
		}
	};

	const onControlClick = ( event ) => {
		if ( isOpen && toggle.contains( event.target ) ) {
			close();
			input.select();
		} else if ( ! isOpen ) {
			sync();
			open( '' );
			input.focus();
			input.select();
		}
	};

	const onPopupPointerDown = ( event ) => {
		lastPointerType = event.pointerType;
	};

	const onPopupMouseDown = ( event ) => {
		// The focus stays in the field while an option is pressed.
		event.preventDefault();
	};

	const onListMouseMove = ( event ) => {
		const position = `${ event.clientX },${ event.clientY }`;

		// A list scrolling under a resting pointer is not a pointer move.
		if ( position === lastPointerPosition ) {
			return;
		}

		const entry = getEntry( event );

		lastPointerPosition = position;
		if ( entry && entry !== activeEntry ) {
			setActive( entry, false );
		}
	};

	const onListClick = ( event ) => {
		const entry = getEntry( event );

		if ( ! entry ) {
			return;
		}

		choose( entry );

		if ( 'touch' === lastPointerType ) {
			// Puts the on-screen keyboard away after a tap.
			input.blur();
		} else {
			input.focus();
			input.select();
		}
	};

	input.addEventListener( 'focus', onFocus );
	input.addEventListener( 'input', onInput );
	input.addEventListener( 'keydown', onKeyDown );
	root.addEventListener( 'focusout', onFocusOut );
	root.addEventListener( 'input', onOwnFieldEvent );
	root.addEventListener( 'change', onOwnFieldEvent );
	control.addEventListener( 'mousedown', onControlMouseDown );
	control.addEventListener( 'click', onControlClick );
	popup.addEventListener( 'pointerdown', onPopupPointerDown );
	popup.addEventListener( 'mousedown', onPopupMouseDown );
	list.addEventListener( 'mousemove', onListMouseMove );
	list.addEventListener( 'click', onListClick );

	/*
	 * Mounting: nothing outside the picker's own nodes changes before this point.
	 */

	const hadFocus = ownerDocument.activeElement === select;
	const previousTabIndex = select.getAttribute( 'tabindex' );
	const previousAriaHidden = select.getAttribute( 'aria-hidden' );

	( select.closest( 'label' ) || select ).after( root );

	const restoreLabels = labels.map( ( label, index ) => {
		const previousFor = label.getAttribute( 'for' );
		const hadId = '' !== label.id;

		if ( ! hadId ) {
			label.id = `${ id }-label-${ index }`;
		}
		label.setAttribute( 'for', input.id );

		return () => {
			restoreAttribute( label, 'for', previousFor );
			if ( ! hadId ) {
				label.removeAttribute( 'id' );
			}
		};
	} );

	if ( labels.length ) {
		// The field is named by its labels' `for` alone: one name, read once.
		list.setAttribute(
			'aria-labelledby',
			labels.map( ( label ) => label.id ).join( ' ' )
		);
	} else {
		[ 'aria-label', 'aria-labelledby' ].forEach( ( name ) => {
			if ( select.hasAttribute( name ) ) {
				input.setAttribute( name, select.getAttribute( name ) );
				list.setAttribute( name, select.getAttribute( name ) );
			}
		} );
	}

	select.classList.add( `${ BLOCK }__native` );
	select.setAttribute( 'tabindex', '-1' );
	select.setAttribute( 'aria-hidden', 'true' );
	select.addEventListener( 'input', sync );
	select.addEventListener( 'change', sync );
	// A browser can restore the select's value after a reload without an event.
	if ( 'complete' !== ownerDocument.readyState ) {
		view.addEventListener( 'pageshow', sync, { once: true } );
	}

	const stopObserving = observeAssignments( select, sync );

	sync();
	if ( hadFocus ) {
		input.focus();
	}

	function destroy() {
		if ( isDestroyed ) {
			return;
		}

		const hasFocus = root.contains( ownerDocument.activeElement );

		isDestroyed = true;
		view.clearTimeout( announcementTimer );
		ownerDocument.removeEventListener(
			'pointerdown',
			onDocumentPointerDown,
			true
		);
		view.removeEventListener( 'pageshow', sync );
		select.removeEventListener( 'input', sync );
		select.removeEventListener( 'change', sync );
		stopObserving();
		root.remove();
		restoreLabels.forEach( ( restore ) => restore() );
		select.classList.remove( `${ BLOCK }__native` );
		restoreAttribute( select, 'tabindex', previousTabIndex );
		restoreAttribute( select, 'aria-hidden', previousAriaHidden );
		destroyers.delete( select );

		if ( hasFocus ) {
			select.focus();
		}
	}

	return destroy;
}

/**
 * Upgrades a native select into the searchable picker.
 *
 * The options and their groups are read from the select (`<option>` values and
 * `<optgroup>` labels). `instruments` adds what a select cannot show; an option
 * with no entry keeps its own text as the title. Calling this again on the same
 * select replaces the earlier picker.
 *
 * @param {HTMLSelectElement} select              The select to upgrade. It stays the form value.
 * @param {Object}            options             Display data.
 * @param {Object[]}          options.instruments One entry per option: `id` (the option value),
 *                                                `title`, `summary`, `badge` (`succeeds`,
 *                                                `declined`, `needs_approval` or `pending`) and
 *                                                `keywords` (extra text the filter searches).
 * @param {Object}            options.i18n        Translated strings: `searchPlaceholder`,
 *                                                `noMatches`, `resultsCount` (with `%d` for
 *                                                the number) and `badges` (badge => label).
 * @return {{ destroy: Function }} `destroy()` removes the picker and restores the select.
 */
export function enhancePicker( select, { instruments = [], i18n = {} } = {} ) {
	if (
		! select ||
		'SELECT' !== select.tagName ||
		select.multiple ||
		! select.options.length
	) {
		return { destroy() {} };
	}

	const destroyPrevious = destroyers.get( select );

	if ( destroyPrevious ) {
		destroyPrevious();
	}

	const destroy = mount( select, instruments, i18n );

	destroyers.set( select, destroy );

	return { destroy };
}
