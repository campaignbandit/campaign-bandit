/**
 * Countdown blocks inside a shown campaign (BR-78).
 *
 * The server already drew the time left, so this only keeps it moving. Two rules shape
 * it, both from 05 §6:
 *
 * The digits are `aria-hidden`, and a separate live region carries the time left in
 * words. A screen reader hearing "47" every second tells nobody anything and makes the
 * rest of the campaign unreadable, so the spoken text is coarse — days and hours, then
 * hours and minutes, then minutes — and is only written when those words change, which
 * is at most once a minute.
 *
 * There is no flip animation and no per-digit transition. The numbers change; that is
 * all. Anyone who has asked for less motion has asked for less of exactly this.
 */

const SECOND = 1000;

/**
 * Days, hours, minutes and seconds left. The same split as `Countdown::units()` in PHP,
 * so the first paint and every tick after it agree.
 *
 * @param {number} seconds Seconds left.
 * @return {{days: number, hours: number, minutes: number, seconds: number}} Units.
 */
export function units( seconds ) {
	const left = Math.max( 0, Math.floor( seconds ) );
	return {
		days: Math.floor( left / 86400 ),
		hours: Math.floor( ( left % 86400 ) / 3600 ),
		minutes: Math.floor( ( left % 3600 ) / 60 ),
		seconds: left % 60,
	};
}

/**
 * The time left in words, matching `Countdown::spoken()`.
 *
 * The sentences come from the element, where the server printed them already
 * translated; `%1` and `%2` stand for the two numbers.
 *
 * @param {number}                 seconds Seconds left.
 * @param {Object<string, string>} words   Sentences, by key: days, hours, minutes,
 *                                         soon, ended.
 * @return {string} Sentence.
 */
export function spoken( seconds, words = {} ) {
	if ( seconds <= 0 ) {
		return words.ended || 'This offer has ended.';
	}
	const u = units( seconds );
	// The leading number picks the form: a countdown passes through one day, one hour
	// and one minute on its way down, and "1 days left" is not something to say.
	const fill = ( key, fallback, values ) => {
		const form =
			values[ 0 ] === 1 && words[ key + 'One' ]
				? words[ key + 'One' ]
				: words[ key ] || fallback;
		return form.replace( /%(\d)/g, ( _, i ) => values[ i - 1 ] );
	};
	if ( u.days > 0 ) {
		return fill( 'days', '%1 days and %2 hours left.', [
			u.days,
			u.hours,
		] );
	}
	if ( u.hours > 0 ) {
		return fill( 'hours', '%1 hours and %2 minutes left.', [
			u.hours,
			u.minutes,
		] );
	}
	if ( u.minutes > 0 ) {
		return fill( 'minutes', '%1 minutes left.', [ u.minutes ] );
	}
	return words.soon || 'Less than a minute left.';
}

/**
 * Start every countdown inside an element.
 *
 * @param {Element}                                element            The campaign's element.
 * @param {Object}                                 [options]          Options.
 * @param {() => number}                           [options.now]      Current time in ms, for tests.
 * @param {(fn: () => void, ms: number) => number} [options.schedule] setInterval, for tests.
 * @param {(id: number) => void}                   [options.cancel]   clearInterval, for tests.
 * @param {() => void}                             [options.onEnded]  Called when a countdown set to
 *                                                                    "end" reaches zero.
 * @return {() => void} Stops every countdown started here.
 */
export function startCountdowns( element, options = {} ) {
	const {
		now = () => Date.now(),
		schedule = ( fn, ms ) => setInterval( fn, ms ),
		cancel = ( id ) => clearInterval( id ),
		onEnded = () => {},
	} = options;

	const stops = [];
	const nodes = element?.querySelectorAll?.( '.cbandit-countdown' ) || [];

	for ( const node of nodes ) {
		const deadline = Number( node.getAttribute( 'data-deadline' ) ) * 1000;
		if ( ! deadline ) {
			continue;
		}
		const ends = node.getAttribute( 'data-at-zero' ) === 'end';
		const values = {};
		for ( const value of node.querySelectorAll(
			'.cbandit-countdown__value'
		) ) {
			values[ value.getAttribute( 'data-unit' ) ] = value;
		}
		const live = node.querySelector( '.cbandit-countdown__spoken' );
		// Already translated by the server, which is the only place that knows the
		// site's language.
		const words = {
			days: node.getAttribute( 'data-words-days' ) || '',
			daysOne: node.getAttribute( 'data-words-days-one' ) || '',
			hours: node.getAttribute( 'data-words-hours' ) || '',
			hoursOne: node.getAttribute( 'data-words-hours-one' ) || '',
			minutes: node.getAttribute( 'data-words-minutes' ) || '',
			minutesOne: node.getAttribute( 'data-words-minutes-one' ) || '',
			soon: node.getAttribute( 'data-words-soon' ) || '',
			ended: node.getAttribute( 'data-words-ended' ) || '',
		};
		let said = live?.textContent || '';
		let id = null;
		let ended = false;

		const stop = () => {
			if ( id !== null ) {
				cancel( id );
				id = null;
			}
		};

		const paint = () => {
			const left = Math.max( 0, ( deadline - now() ) / 1000 );
			const u = units( left );
			for ( const [ unit, node_ ] of Object.entries( values ) ) {
				const text = String( u[ unit ] ).padStart( 2, '0' );
				// Only touch the DOM when the digits actually change: a screen reader
				// can notice a rewritten node even inside aria-hidden.
				if ( node_.textContent !== text ) {
					node_.textContent = text;
				}
			}
			// Written only when the words change, so the announcement is at most once
			// a minute rather than once a second.
			const sentence = spoken( left, words );
			if ( live && sentence !== said ) {
				live.textContent = sentence;
				said = sentence;
			}
			if ( left <= 0 && ! ended ) {
				// Once. Stopping the timer is usually enough, but a countdown that is
				// painted again for any reason must not close the campaign twice.
				ended = true;
				stop();
				node.classList.add( 'cbandit-countdown--ended' );
				if ( ends ) {
					onEnded();
				}
			}
		};

		paint();
		if ( now() < deadline ) {
			id = schedule( paint, SECOND );
		}
		stops.push( stop );
	}

	return () => stops.forEach( ( fn ) => fn() );
}
