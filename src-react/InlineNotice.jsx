/**
 * Admin notice that WordPress leaves where React rendered it.
 *
 * wp-admin/js/common.js moves every `div.notice` without the `inline` class
 * next to the page heading. Moving a node React owns makes the next update
 * throw NotFoundError and blanks the whole screen (measured 2026-12-23).
 * ui-core's Notice does not set the class (0.9.0 through 0.29.4) and takes no
 * className; replace this file with it once it does.
 *
 * Errors are announced through role="alert". Other tones are silent here: the
 * app's live region announces them.
 *
 * @param {Object} props
 * @param {string} [props.tone]   success | warning | error | info.
 * @param {*}      props.children Translated message.
 * @param {*}      [props.action] Optional button under the message.
 */
export default function InlineNotice( { tone = 'info', children, action } ) {
	return (
		<div
			className={ `notice notice-${ tone } inline mhmui-notice` }
			role={ 'error' === tone ? 'alert' : undefined }
		>
			<p>{ children }</p>
			{ action && <p>{ action }</p> }
		</div>
	);
}
