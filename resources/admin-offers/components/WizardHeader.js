/**
 * Wizard chrome: title + actions.
 */

import { Button } from '@wordpress/components';
import { ArrowLeft } from 'lucide-react';
import { getOffersAdminConfig } from '../api';

/**
 * @param {Object}   props
 * @param {boolean}  props.editing     Whether editing an existing offer.
 * @param {boolean}  props.canPublish  Whether Publish / Apply is enabled.
 * @param {string}   props.status      Saved offer status (draft|published).
 * @param {Function} props.onSaveDraft Save draft handler.
 * @param {Function} props.onPublish   Publish / apply handler.
 * @param {Function} props.onBack      Back to overview.
 * @param {boolean}  props.saving      Whether a save is in flight.
 */
export default function WizardHeader( {
	editing = false,
	canPublish,
	status = 'draft',
	onSaveDraft,
	onPublish,
	onBack,
	saving = false,
} ) {
	const { strings } = getOffersAdminConfig();
	const title = editing
		? strings.editOffer || 'Edit offer'
		: strings.createOffer || 'Create offer';
	const backLabel = strings.backToList || 'Overview';
	// A draft offer must stay a draft when its changes are applied — only the
	// explicit Publish action may take it live.
	const isPublished = status === 'published';
	const eyebrow = editing
		? `Editing${ isPublished ? '' : ' draft' }`
		: 'New offer';

	return (
		<header className="bp-offers-wizard__header">
			<div className="bp-offers-wizard__header-left">
				{ onBack && (
					<button
						type="button"
						className="bp-offers-wizard__back"
						onClick={ onBack }
					>
						<ArrowLeft
							size={ 16 }
							strokeWidth={ 2.25 }
							aria-hidden="true"
						/>
						<span>{ backLabel }</span>
					</button>
				) }
				<div className="bp-offers-wizard__title-block">
					<p className="bp-offers-wizard__eyebrow">{ eyebrow }</p>
					<h1>{ title }</h1>
				</div>
			</div>
			<div className="bp-offers-wizard__header-actions">
				{ editing && isPublished ? (
					<Button
						variant="primary"
						className="bp-btn-save"
						onClick={ onPublish }
						disabled={ ! canPublish || saving }
						isBusy={ saving }
					>
						{ strings.applyChanges || 'Apply changes' }
					</Button>
				) : (
					<>
						<Button
							variant="secondary"
							onClick={ onSaveDraft }
							disabled={ saving }
							isBusy={ saving }
						>
							{ editing
								? strings.saveDraftChanges || 'Save draft'
								: strings.saveDraft || 'Save draft' }
						</Button>
						<Button
							variant="primary"
							className="bp-btn-save"
							onClick={ onPublish }
							disabled={ ! canPublish || saving }
							isBusy={ saving }
						>
							{ strings.publishOffer ||
								strings.publish ||
								'Publish' }
						</Button>
					</>
				) }
			</div>
		</header>
	);
}
