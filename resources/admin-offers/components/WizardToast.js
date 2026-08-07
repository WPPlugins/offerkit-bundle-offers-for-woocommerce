/**
 * Floating success / error toast (wizard + settings).
 */

import { useEffect } from '@wordpress/element';
import { AlertCircle, CheckCircle2, X } from 'lucide-react';

const AUTO_DISMISS_MS = 5600;

/**
 * @param {Object}            props
 * @param {'success'|'error'} props.status
 * @param {string}            props.message
 * @param {string}            [props.title]
 * @param {Function}          props.onDismiss
 */
export default function WizardToast( {
	status = 'success',
	message,
	title,
	onDismiss,
} ) {
	useEffect( () => {
		if ( ! message || ! onDismiss ) {
			return undefined;
		}
		const timer = window.setTimeout( () => {
			onDismiss();
		}, AUTO_DISMISS_MS );
		return () => {
			window.clearTimeout( timer );
		};
	}, [ message, status, onDismiss ] );

	if ( ! message ) {
		return null;
	}

	const isError = status === 'error';
	const Icon = isError ? AlertCircle : CheckCircle2;
	const heading =
		title || ( isError ? 'Something went wrong' : 'Changes saved' );

	return (
		<div
			className="bp-wizard-toast-viewport"
			aria-live={ isError ? 'assertive' : 'polite' }
			aria-atomic="true"
		>
			<div
				className={
					'bp-wizard-toast' +
					( isError
						? ' bp-wizard-toast--error'
						: ' bp-wizard-toast--success' )
				}
				role={ isError ? 'alert' : 'status' }
			>
				<span className="bp-wizard-toast__icon" aria-hidden="true">
					<Icon size={ 24 } strokeWidth={ 2.25 } />
				</span>
				<div className="bp-wizard-toast__body">
					<strong className="bp-wizard-toast__title">
						{ heading }
					</strong>
					<p className="bp-wizard-toast__message">{ message }</p>
				</div>
				<button
					type="button"
					className="bp-wizard-toast__close"
					onClick={ onDismiss }
					aria-label="Dismiss notification"
				>
					<X size={ 19 } strokeWidth={ 2.25 } aria-hidden="true" />
				</button>
			</div>
		</div>
	);
}
