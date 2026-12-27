/**
 * The field tokens the Success screen offers to copy (S4, BR-89, decision 0077): one for
 * each field of the campaign's form whose answer can be shown.
 */

/** Fields whose answer is not shown: a token that names one is an error at publish. */
const NO_ANSWER = [ 'consent', 'hidden' ];

/**
 * The rows, in form order.
 *
 * @param {Array<Object>} fields The form's fields, as formFields() gives them.
 * @return {Array<{key: string, label: string, token: string}>} Rows.
 */
export const tokenRows = ( fields ) =>
	fields
		.filter( ( { key, type } ) => key && ! NO_ANSWER.includes( type ) )
		.map( ( { key, label } ) => ( {
			key,
			// A label can hold inline formatting.
			label: label.replace( /<[^>]*>/g, '' ).trim() || key,
			token: `{{field:${ key }}}`,
		} ) );
