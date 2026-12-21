/**
 * The two sentences under the payment fields: what the selection does now and
 * what it does on renewals. Pure functions over the payment fields data the
 * gateway prints; the classic fields and the Checkout block share them.
 */

/**
 * Finds an entry of a list by one of its values.
 *
 * @param {Object[]} list  List of entries.
 * @param {string}   key   Key to compare.
 * @param {string}   value Value to find.
 * @return {Object|undefined} The entry.
 */
function findBy( list, key, value ) {
	return ( list || [] ).find(
		( entry ) => String( entry[ key ] ) === String( value )
	);
}

/**
 * What the selected payment method does.
 *
 * A saved payment method is described by its own instrument and its stored
 * renewal behaviour. A new one is charged on renewals only when it ends up
 * saved: the payment is not declined, the order has a customer account, and
 * saving is required or asked for.
 *
 * @param {Object}  data                    Payment fields data.
 * @param {Object}  selection               What the shopper selected.
 * @param {string}  selection.instrumentId  Instrument of a new payment method.
 * @param {string}  selection.offSession    Renewal outcome of a new payment method, or an empty string.
 * @param {string}  selection.savedMethodId Saved payment method that pays, or an empty string.
 * @param {boolean} selection.isNothingDue  Whether the total to pay is zero.
 * @param {boolean} selection.hasAccount    Whether the order has, or creates, a customer account.
 * @param {boolean} selection.isSaveAsked   Whether the shopper asked to save the payment method.
 * @param {boolean} selection.canAskToSave  Whether the page gives the shopper a way to ask for that.
 * @return {{ now: string, renewals: string }} The sentences. Empty for an unknown selection.
 */
export function getSentences( data, selection ) {
	let situation = selection.isNothingDue ? 'setup' : 'on_session';

	if ( data.isAddingPaymentMethod ) {
		situation = 'add';
	}

	const savedMethod = selection.savedMethodId
		? findBy( data.savedMethods, 'id', selection.savedMethodId )
		: undefined;

	// A saved payment method the data does not know is not described by the
	// fields of a new one.
	if ( selection.savedMethodId && ! savedMethod ) {
		return { now: '', renewals: '' };
	}

	const instrument = findBy(
		data.instruments,
		'id',
		savedMethod ? savedMethod.instrument : selection.instrumentId
	);

	if ( ! instrument ) {
		return { now: '', renewals: '' };
	}

	const now = instrument.sentences[ situation ];

	if ( savedMethod ) {
		return { now, renewals: savedMethod.renewals };
	}

	if ( ! instrument.isSaved[ situation ] ) {
		return { now, renewals: data.i18n.notSavedDeclined };
	}

	if ( ! selection.hasAccount ) {
		return { now, renewals: data.i18n.notSavedNoAccount };
	}

	if (
		! data.isAddingPaymentMethod &&
		! data.isSavingRequired &&
		! selection.isSaveAsked
	) {
		return {
			now,
			renewals: selection.canAskToSave
				? data.i18n.notSavedNotAsked
				: data.i18n.notSavedLoggedOut,
		};
	}

	const outcome = findBy(
		data.offSessionOutcomes,
		'value',
		selection.offSession
	);

	// The instrument's own sentence is the exact one for its own outcome: only
	// it knows how a bank account settles.
	if (
		! outcome ||
		'' === outcome.value ||
		outcome.value === instrument.offSession
	) {
		return { now, renewals: instrument.sentences.off_session };
	}

	return { now, renewals: outcome.sentence };
}

/**
 * The text of an instrument's native `<option>`: its title, with its summary
 * when it has one.
 *
 * @param {Object} instrument Instrument of the payment fields data.
 * @param {Object} i18n       Translated strings.
 * @return {string} The option text.
 */
export function getOptionText( instrument, i18n ) {
	if ( ! instrument.summary ) {
		return instrument.title;
	}

	return i18n.optionText
		.replace( '%1$s', instrument.title )
		.replace( '%2$s', instrument.summary );
}
