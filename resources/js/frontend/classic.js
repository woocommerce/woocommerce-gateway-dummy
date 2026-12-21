/**
 * The payment fields of the Dummy gateways on the classic checkout, the order
 * payment page and My account > Add payment method.
 *
 * Upgrades the test instrument select into the searchable picker and keeps the
 * "Now" and "On renewals" sentences in step with the fields. The classic
 * checkout replaces the payment box on every address change, so the fields are
 * set up again after each `updated_checkout` and get the shopper's selection back.
 */

import { enhancePicker } from './picker';
import { getSentences } from './sentences';
import './fields.scss';

const $ = window.jQuery;

// The shopper's selection, by select id. It outlives the payment box.
const selectedValues = new Map();

// The boxes that are set up: the handle of their picker and the function that
// refreshes their sentences.
const mountedBoxes = new Map();

/**
 * Selects a remembered value, when the select still has it.
 *
 * @param {HTMLSelectElement} select The select.
 */
function restoreValue( select ) {
	const value = selectedValues.get( select.id );
	const hasValue = Array.from( select.options ).some(
		( option ) => option.value === value
	);

	if ( hasValue ) {
		select.value = value;
	}
}

/**
 * Sets up the fields of one payment box.
 *
 * @param {HTMLElement} box The `.wc-gateway-dummy-box` element.
 */
function mountBox( box ) {
	let data;

	try {
		data = JSON.parse( box.getAttribute( 'data-fields' ) );
	} catch ( error ) {
		return;
	}

	const instrumentSelect = box.querySelector(
		'select.wc-gateway-dummy-instrument'
	);
	const offSessionSelect = box.querySelector(
		'select.wc-gateway-dummy-off-session-outcome'
	);

	if ( ! data || ! instrumentSelect || ! offSessionSelect ) {
		return;
	}

	const gatewayId = box.getAttribute( 'data-gateway' );

	const updateSentences = () => {
		const savedMethod = box.querySelector(
			'input.woocommerce-SavedPaymentMethods-tokenInput:checked'
		);
		const saveCheckbox = box.querySelector(
			`#wc-${ gatewayId }-new-payment-method`
		);
		const createAccount = document.querySelector( 'input#createaccount' );
		const sentences = getSentences( data, {
			instrumentId: instrumentSelect.value,
			offSession: offSessionSelect.value,
			savedMethodId:
				savedMethod && 'new' !== savedMethod.value
					? savedMethod.value
					: '',
			isNothingDue: data.isNothingDue,
			hasAccount:
				data.isLoggedIn ||
				data.isRegistrationRequired ||
				Boolean( createAccount && createAccount.checked ),
			isSaveAsked: Boolean( saveCheckbox && saveCheckbox.checked ),
			// The save checkbox is printed for a logged-in shopper only.
			canAskToSave: Boolean( saveCheckbox ),
		} );
		const outcome = box.querySelector( '.wc-gateway-dummy-outcome' );

		Object.keys( sentences ).forEach( ( name ) => {
			const element = box.querySelector( `[data-outcome="${ name }"]` );

			if ( element && element.textContent !== sentences[ name ] ) {
				element.textContent = sentences[ name ];
			}
		} );

		// Nothing is known about a saved payment method that is not in the data.
		if ( outcome ) {
			outcome.hidden = ! sentences.now;
		}
	};

	restoreValue( instrumentSelect );
	restoreValue( offSessionSelect );

	mountedBoxes.set( box, {
		picker: enhancePicker( instrumentSelect, {
			instruments: data.instruments,
			i18n: data.i18n,
		} ),
		updateSentences,
	} );

	// A jQuery handler hears the native events of the picker and of the shopper,
	// and the ones core triggers through jQuery when it restores the fields.
	$( box ).on( 'change', ( event ) => {
		if ( 'SELECT' === event.target.tagName ) {
			selectedValues.set( event.target.id, event.target.value );
		}

		updateSentences();
	} );

	updateSentences();
}

/**
 * Sets up every payment box in the page that is not set up yet, and lets go of
 * the ones the checkout has replaced.
 */
function mountAll() {
	mountedBoxes.forEach( ( { picker }, box ) => {
		if ( ! box.isConnected ) {
			picker.destroy();
			mountedBoxes.delete( box );
		}
	} );

	document.querySelectorAll( '.wc-gateway-dummy-box' ).forEach( ( box ) => {
		if ( ! mountedBoxes.has( box ) ) {
			mountBox( box );
		}
	} );
}

$( mountAll );
$( document.body )
	.on( 'updated_checkout', mountAll )
	// Creating an account at checkout decides whether a payment method can be saved.
	.on( 'change', 'input#createaccount', () => {
		mountedBoxes.forEach( ( { updateSentences } ) => updateSentences() );
	} );
