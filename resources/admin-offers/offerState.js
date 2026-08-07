/**
 * Shared overview offer-state helpers.
 */

/**
 * Whether an inactive row must send the merchant back through setup.
 *
 * Already-enabled legacy rows stay unlockable so they can always be turned off.
 *
 * @param {Object} offer REST offer row.
 * @return {boolean}
 */
export function isActivationLocked( offer ) {
	return ! Boolean( offer?.enabled ) && offer?.canEnable === false;
}
