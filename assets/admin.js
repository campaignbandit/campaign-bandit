/**
 * Campaign Bandit admin screens: ask before something that cannot be undone.
 */
( function () {
	// Any form that says what to ask (`data-cbandit-confirm`) asks it before it
	// submits. The question is the form's own text, so no script is printed with it.
	document.addEventListener( 'submit', function ( event ) {
		const asked = event.target;
		if (
			asked instanceof window.HTMLFormElement &&
			asked.dataset.cbanditConfirm &&
			! window.confirm( asked.dataset.cbanditConfirm )
		) {
			event.preventDefault();
		}
	} );

	// Deleting leads in bulk (S6): only when Delete is the chosen action and something
	// is ticked.
	const form = document.querySelector( '.cbandit-leads-list form' );
	if ( ! form ) {
		return;
	}
	form.addEventListener( 'submit', function ( event ) {
		const submitter = event.submitter;
		if ( ! submitter || ! /^doaction2?$/.test( submitter.id ) ) {
			return;
		}
		const select = form.querySelector(
			submitter.id === 'doaction2'
				? 'select[name="action2"]'
				: 'select[name="action"]'
		);
		const chosen = form.querySelectorAll(
			'input[name="lead_ids[]"]:checked'
		);
		if (
			select &&
			select.value === 'delete' &&
			chosen.length &&
			! window.confirm( form.dataset.confirmDelete )
		) {
			event.preventDefault();
		}
	} );
} )();
