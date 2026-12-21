/**
 * The Dummy gateways on the Checkout block: Dummy Payment (test cards) and
 * Dummy Bank Debit (test bank accounts), registered from the payment fields
 * data each gateway prints.
 */

import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { registerPaymentMethod } from '@woocommerce/blocks-registry';
import { getSetting } from '@woocommerce/settings';

import { enhancePicker } from './picker';
import { BADGE_ICONS, ICON_VIEW_BOX, getIconPath } from './picker/icons';
import { getOptionText, getSentences } from './sentences';
import './fields.scss';

const GATEWAY_IDS = [ 'dummy', 'dummy_bank_debit' ];

// The shopper's selection per gateway. The Checkout block unmounts the fields
// of a payment method that is not selected, and the selection must outlive that.
const selections = {};

/**
 * Whether nothing is due now: the cart total is zero.
 *
 * @return {boolean} True for a zero total.
 */
function useIsNothingDue() {
	return useSelect( ( select ) => {
		const totals = select( 'wc/store/cart' ).getCartTotals();

		return 0 === parseInt( totals.total_price, 10 );
	}, [] );
}

/**
 * The line that says no real payment is taken.
 *
 * @param {Object} props      Props.
 * @param {Object} props.i18n Translated strings.
 * @return {Element} The line.
 */
function TestMode( { i18n } ) {
	return (
		<p className="wc-gateway-dummy-test-mode">
			<span className="wc-gateway-dummy-test-mode__pill">
				{ i18n.testMode }
			</span>
			{ i18n.testModeNote }
		</p>
	);
}

/**
 * What the selection does now and on renewals.
 *
 * @param {Object} props           Props.
 * @param {Object} props.i18n      Translated strings.
 * @param {Object} props.sentences The `now` and `renewals` sentences.
 * @return {Element} The block of sentences.
 */
function Outcome( { i18n, sentences } ) {
	return (
		<div className="wc-gateway-dummy-outcome" aria-live="polite">
			<p className="wc-gateway-dummy-outcome__row">
				<span className="wc-gateway-dummy-outcome__label">
					{ i18n.now }
				</span>
				<span className="wc-gateway-dummy-outcome__text">
					{ sentences.now }
				</span>
			</p>
			<p className="wc-gateway-dummy-outcome__row">
				<span className="wc-gateway-dummy-outcome__label">
					{ i18n.renewals }
				</span>
				<span className="wc-gateway-dummy-outcome__text">
					{ sentences.renewals }
				</span>
			</p>
		</div>
	);
}

/**
 * The outcome badge of an instrument, drawn as the picker draws it.
 *
 * @param {Object} props       Props.
 * @param {string} props.badge `succeeds`, `declined`, `needs_approval` or `pending`.
 * @param {Object} props.i18n  Translated strings.
 * @return {Element|null} The badge, or null for an unknown one.
 */
function Badge( { badge, i18n } ) {
	const label = ( i18n.badges || {} )[ badge ];

	if ( ! label ) {
		return null;
	}

	const modifier = badge.replace( /[^a-z0-9]+/g, '-' );
	const path = getIconPath( BADGE_ICONS[ badge ] );

	return (
		<span
			className={ `wc-gateway-dummy-picker__badge wc-gateway-dummy-picker__badge--${ modifier }` }
		>
			{ path && (
				<svg
					className="wc-gateway-dummy-picker__icon"
					viewBox={ ICON_VIEW_BOX }
					width="16"
					height="16"
					fill="none"
					stroke="currentColor"
					strokeWidth="2"
					strokeLinecap="round"
					strokeLinejoin="round"
					aria-hidden="true"
					focusable="false"
				>
					<path d={ path } />
				</svg>
			) }
			<span>{ label }</span>
		</span>
	);
}

/**
 * The fields of a new payment method: the test instrument picker, the outcome
 * of renewal payments and what the selection does.
 *
 * @param {Object}  props                   Props of the payment method interface, plus:
 * @param {string}  props.gatewayId         Gateway id.
 * @param {Object}  props.settings          Payment fields data of the gateway.
 * @param {Object}  props.eventRegistration Checkout event subscriptions.
 * @param {Object}  props.emitResponse      Response types of the checkout events.
 * @param {boolean} props.shouldSavePayment Whether the shopper asked to save the payment method.
 * @return {Element} The fields.
 */
function Fields( {
	gatewayId,
	settings,
	eventRegistration,
	emitResponse,
	shouldSavePayment,
} ) {
	const { i18n } = settings;
	const selection = selections[ gatewayId ];
	const instrumentFieldId = `wc-${ gatewayId }-instrument`;
	const offSessionFieldId = `wc-${ gatewayId }-off-session-outcome`;
	const selectRef = useRef();
	const [ instrumentId, setInstrumentId ] = useState(
		selection.instrumentId
	);
	const [ offSession, setOffSession ] = useState( selection.offSession );
	const isNothingDue = useIsNothingDue();
	const hasAccount = useSelect( ( select ) => {
		const store = select( 'wc/store/checkout' );

		return (
			store.getCustomerId() > 0 ||
			store.getShouldCreateAccount() ||
			! getSetting( 'checkoutAllowsGuest', false )
		);
	}, [] );
	const { onPaymentSetup } = eventRegistration;

	// The picker builds its own elements next to the select and reports a choice
	// with native events on the select.
	useEffect( () => {
		const select = selectRef.current;
		const onChange = () => {
			selections[ gatewayId ].instrumentId = select.value;
			setInstrumentId( select.value );
		};
		const picker = enhancePicker( select, {
			instruments: settings.instruments,
			i18n,
		} );

		select.addEventListener( 'change', onChange );

		return () => {
			select.removeEventListener( 'change', onChange );
			picker.destroy();
		};
	}, [ gatewayId, settings, i18n ] );

	useEffect(
		() =>
			onPaymentSetup( () => ( {
				type: emitResponse.responseTypes.SUCCESS,
				meta: {
					paymentMethodData: {
						[ instrumentFieldId ]:
							selections[ gatewayId ].instrumentId,
						[ offSessionFieldId ]:
							selections[ gatewayId ].offSession,
					},
				},
			} ) ),
		[
			onPaymentSetup,
			emitResponse.responseTypes.SUCCESS,
			gatewayId,
			instrumentFieldId,
			offSessionFieldId,
		]
	);

	const sentences = getSentences( settings, {
		instrumentId,
		offSession,
		savedMethodId: '',
		isNothingDue,
		hasAccount,
		isSaveAsked: shouldSavePayment,
		// The Checkout block offers its save checkbox whenever the order has an account.
		canAskToSave: true,
	} );

	return (
		<div className="wc-gateway-dummy-box">
			<Description settings={ settings } />
			<TestMode i18n={ i18n } />
			<div className="wc-gateway-dummy-fields">
				<div className="wc-gateway-dummy-field">
					<label htmlFor={ instrumentFieldId }>
						{ i18n.instrumentLabel }
					</label>
					{ /* The picker adds its elements after the select, so the select is the only child React knows of. */ }
					<div className="wc-gateway-dummy-field__picker">
						<select
							ref={ selectRef }
							id={ instrumentFieldId }
							className="wc-gateway-dummy-instrument"
							defaultValue={ selection.instrumentId }
						>
							{ settings.groups.map( ( group ) => (
								<optgroup
									key={ group.id }
									label={ group.label }
								>
									{ settings.instruments
										.filter(
											( instrument ) =>
												instrument.group === group.id
										)
										.map( ( instrument ) => (
											<option
												key={ instrument.id }
												value={ instrument.id }
											>
												{ getOptionText(
													instrument,
													i18n
												) }
											</option>
										) ) }
								</optgroup>
							) ) }
						</select>
					</div>
				</div>
				<div className="wc-gateway-dummy-field wc-gateway-dummy-field--secondary">
					<label htmlFor={ offSessionFieldId }>
						{ i18n.offSessionLabel }
					</label>
					<span className="wc-gateway-dummy-select">
						<select
							id={ offSessionFieldId }
							className="wc-gateway-dummy-off-session-outcome"
							value={ offSession }
							onChange={ ( event ) => {
								selections[ gatewayId ].offSession =
									event.target.value;
								setOffSession( event.target.value );
							} }
						>
							{ settings.offSessionOutcomes.map( ( outcome ) => (
								<option
									key={ outcome.value }
									value={ outcome.value }
								>
									{ outcome.label }
								</option>
							) ) }
						</select>
					</span>
				</div>
			</div>
			<Outcome i18n={ i18n } sentences={ sentences } />
		</div>
	);
}

/**
 * The test instrument behind a saved payment method and what it does, shown
 * under the saved payment methods while one of this gateway is selected. The
 * Checkout block prints it after the whole list, so it names the instrument.
 *
 * @param {Object} props          Props of the payment method interface, plus:
 * @param {Object} props.settings Payment fields data of the gateway.
 * @param {string} props.token    Id of the selected saved payment method.
 * @return {Element|null} The panel, or null for an unknown token.
 */
function SavedMethod( { settings, token } ) {
	const isNothingDue = useIsNothingDue();
	const savedMethod = settings.savedMethods.find(
		( { id } ) => id === String( token )
	);
	const instrument = savedMethod
		? settings.instruments.find(
				( { id } ) => id === savedMethod.instrument
		  )
		: undefined;
	const sentences = getSentences( settings, {
		instrumentId: '',
		offSession: '',
		savedMethodId: String( token ),
		isNothingDue,
		hasAccount: true,
		isSaveAsked: false,
		canAskToSave: true,
	} );

	if ( ! instrument || ! sentences.now ) {
		return null;
	}

	return (
		<div className="wc-gateway-dummy-box wc-gateway-dummy-box--saved">
			<TestMode i18n={ settings.i18n } />
			<div className="wc-gateway-dummy-field">
				<span className="wc-gateway-dummy-field__label">
					{ settings.i18n.instrumentLabel }
				</span>
				<div className="wc-gateway-dummy-saved">
					<span className="wc-gateway-dummy-saved__text">
						<span className="wc-gateway-dummy-saved__title">
							{ instrument.title }
						</span>
						{ instrument.summary && (
							<span className="wc-gateway-dummy-saved__summary">
								{ instrument.summary }
							</span>
						) }
					</span>
					<Badge badge={ instrument.badge } i18n={ settings.i18n } />
				</div>
			</div>
			<Outcome i18n={ settings.i18n } sentences={ sentences } />
		</div>
	);
}

/**
 * The description of the payment method from its settings.
 *
 * @param {Object} props          Props.
 * @param {Object} props.settings Payment fields data of the gateway.
 * @return {Element|null} The description, or null when there is none.
 */
function Description( { settings } ) {
	const description = decodeEntities( settings.description || '' );

	if ( ! description ) {
		return null;
	}

	return <p className="wc-gateway-dummy-description">{ description }</p>;
}

/**
 * The static preview shown in the editor: no picker, the default instrument.
 *
 * @param {Object} props          Props.
 * @param {Object} props.settings Payment fields data of the gateway.
 * @return {Element} The preview.
 */
function Preview( { settings } ) {
	const instrument = settings.instruments.find(
		( { id } ) => id === settings.defaultInstrument
	);

	return (
		<div className="wc-gateway-dummy-box">
			<Description settings={ settings } />
			<TestMode i18n={ settings.i18n } />
			<div className="wc-gateway-dummy-field">
				<span className="wc-gateway-dummy-field__label">
					{ settings.i18n.instrumentLabel }
				</span>
				<span className="wc-gateway-dummy-preview">
					{ instrument ? instrument.title : '' }
				</span>
			</div>
		</div>
	);
}

/**
 * The name of the payment method in the list of payment methods.
 *
 * @param {Object} props            Props.
 * @param {string} props.text       The name.
 * @param {Object} props.components Components of the payment method interface.
 * @return {Element} The label.
 */
function Label( { text, components } ) {
	const { PaymentMethodLabel } = components;

	return <PaymentMethodLabel text={ text } />;
}

GATEWAY_IDS.forEach( ( gatewayId ) => {
	// A gateway that is disabled, or hidden for this visitor, prints no data.
	const settings = getSetting( `${ gatewayId }_data`, null );

	if ( ! settings || ! settings.instruments ) {
		return;
	}

	const title =
		decodeEntities( settings.title || '' ) ||
		__( 'Dummy Payment', 'woocommerce-gateway-dummy' );

	selections[ gatewayId ] = {
		instrumentId: settings.defaultInstrument,
		offSession: '',
	};

	registerPaymentMethod( {
		name: gatewayId,
		label: <Label text={ title } />,
		ariaLabel: title,
		content: <Fields gatewayId={ gatewayId } settings={ settings } />,
		edit: <Preview settings={ settings } />,
		savedTokenComponent: <SavedMethod settings={ settings } />,
		canMakePayment: () => true,
		supports: {
			showSavedCards: true,
			showSaveOption: ! settings.isSavingRequired,
			features: settings.supports,
		},
	} );
} );
