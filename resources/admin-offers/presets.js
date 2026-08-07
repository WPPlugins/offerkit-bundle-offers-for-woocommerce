/**
 * Style presets for the offer wizard.
 */

/** @type {Object.<string, string>} */
export const DEFAULT_COLORS = {
	offerBg: '#ffffff',
	selectedBg: '#f0f6fc',
	border: '#dcdcde',
	selectedBorder: '#2271b1',
	buttonBg: '#2271b1',
	buttonHover: '#135e96',
	buttonText: '#ffffff',
	text: '#1d2327',
	badgeBg: '#2271b1',
	badgeText: '#ffffff',
};

/** @type {Array} */
export const PRESETS = [
	{
		id: 'clean',
		title: 'Clean',
		description: 'Light, minimal, store-native.',
		borderRadius: 8,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#ffffff',
			selectedBg: '#f0f6fc',
			border: '#dcdcde',
			selectedBorder: '#2271b1',
			buttonBg: '#2271b1',
			buttonHover: '#135e96',
			buttonText: '#ffffff',
			text: '#1d2327',
			badgeBg: '#2271b1',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'premium',
		title: 'Premium',
		description: 'Dark button, refined borders, quiet luxury.',
		borderRadius: 12,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#ffffff',
			selectedBg: '#f7f5f0',
			border: '#e8e4dc',
			selectedBorder: '#3e422d',
			buttonBg: '#3e422d',
			buttonHover: '#2f3322',
			buttonText: '#ffffff',
			text: '#1a1a1a',
			badgeBg: '#3e422d',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'contrast',
		title: 'Contrast',
		description: 'High-visibility offer blocks.',
		borderRadius: 4,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#ffffff',
			selectedBg: '#f4f4f5',
			border: '#111111',
			selectedBorder: '#111111',
			buttonBg: '#111111',
			buttonHover: '#000000',
			buttonText: '#ffffff',
			text: '#111111',
			badgeBg: '#111111',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'bloom',
		title: 'Bloom',
		description: 'Soft retail colour with a berry accent.',
		borderRadius: 16,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#fff8f6',
			selectedBg: '#fde8e4',
			border: '#f0c4bc',
			selectedBorder: '#c2185b',
			buttonBg: '#c2185b',
			buttonHover: '#ad1457',
			buttonText: '#ffffff',
			text: '#3c434a',
			badgeBg: '#c2185b',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'ocean',
		title: 'Ocean',
		description: 'Cool teal accents for modern brands.',
		borderRadius: 10,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#ffffff',
			selectedBg: '#e6f7f5',
			border: '#cde8e4',
			selectedBorder: '#0d9488',
			buttonBg: '#0d9488',
			buttonHover: '#0f766e',
			buttonText: '#ffffff',
			text: '#134e4a',
			badgeBg: '#0d9488',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'slate',
		title: 'Slate',
		description: 'Neutral gray system for B2B stores.',
		borderRadius: 6,
		buttonStyle: 'outline',
		colors: {
			offerBg: '#f8fafc',
			selectedBg: '#e2e8f0',
			border: '#cbd5e1',
			selectedBorder: '#334155',
			buttonBg: '#334155',
			buttonHover: '#1e293b',
			buttonText: '#ffffff',
			text: '#0f172a',
			badgeBg: '#475569',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'sunset',
		title: 'Sunset',
		description: 'Warm amber CTA with cream surfaces.',
		borderRadius: 14,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#fffbeb',
			selectedBg: '#fef3c7',
			border: '#fde68a',
			selectedBorder: '#d97706',
			buttonBg: '#d97706',
			buttonHover: '#b45309',
			buttonText: '#ffffff',
			text: '#78350f',
			badgeBg: '#f59e0b',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'forest',
		title: 'Forest',
		description: 'Earthy green for natural product lines.',
		borderRadius: 8,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#f7faf7',
			selectedBg: '#e8f5e9',
			border: '#c8e6c9',
			selectedBorder: '#2e7d32',
			buttonBg: '#2e7d32',
			buttonHover: '#1b5e20',
			buttonText: '#ffffff',
			text: '#1b5e20',
			badgeBg: '#43a047',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'midnight',
		title: 'Midnight',
		description: 'Dark surfaces with electric blue accents.',
		borderRadius: 10,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#0f172a',
			selectedBg: '#1e293b',
			border: '#334155',
			selectedBorder: '#3b82f6',
			buttonBg: '#3b82f6',
			buttonHover: '#2563eb',
			buttonText: '#ffffff',
			text: '#f1f5f9',
			badgeBg: '#3b82f6',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'minimal',
		title: 'Minimal',
		description: 'Quiet borders and soft outline actions.',
		borderRadius: 2,
		buttonStyle: 'minimal',
		colors: {
			offerBg: '#ffffff',
			selectedBg: '#fafafa',
			border: '#e5e5e5',
			selectedBorder: '#171717',
			buttonBg: '#171717',
			buttonHover: '#000000',
			buttonText: '#ffffff',
			text: '#262626',
			badgeBg: '#525252',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'coral',
		title: 'Coral',
		description: 'Friendly coral accent for lifestyle shops.',
		borderRadius: 12,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#fff7f5',
			selectedBg: '#ffe4de',
			border: '#ffc4b8',
			selectedBorder: '#ff6b4a',
			buttonBg: '#ff6b4a',
			buttonHover: '#e85a3c',
			buttonText: '#ffffff',
			text: '#3f2a25',
			badgeBg: '#ff6b4a',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'indigo',
		title: 'Indigo',
		description: 'Deep indigo for tech and digital goods.',
		borderRadius: 8,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#ffffff',
			selectedBg: '#eef2ff',
			border: '#c7d2fe',
			selectedBorder: '#4f46e5',
			buttonBg: '#4f46e5',
			buttonHover: '#4338ca',
			buttonText: '#ffffff',
			text: '#1e1b4b',
			badgeBg: '#6366f1',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'lavender',
		title: 'Lavender',
		description: 'Soft violet tones for beauty and wellness.',
		borderRadius: 18,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#faf7ff',
			selectedBg: '#f1e8ff',
			border: '#ddd0f5',
			selectedBorder: '#7c3aed',
			buttonBg: '#7c3aed',
			buttonHover: '#6d28d9',
			buttonText: '#ffffff',
			text: '#3b1f5f',
			badgeBg: '#8b5cf6',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'citrus',
		title: 'Citrus',
		description: 'Bright lime and charcoal for energetic brands.',
		borderRadius: 10,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#fbffe8',
			selectedBg: '#efffc2',
			border: '#d5ef83',
			selectedBorder: '#4d7c0f',
			buttonBg: '#4d7c0f',
			buttonHover: '#3f6212',
			buttonText: '#ffffff',
			text: '#26330d',
			badgeBg: '#65a30d',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'rosewood',
		title: 'Rosewood',
		description: 'Rich wine accents with warm blush surfaces.',
		borderRadius: 12,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#fff8f8',
			selectedBg: '#fce8ea',
			border: '#ecc8cd',
			selectedBorder: '#881337',
			buttonBg: '#881337',
			buttonHover: '#701a35',
			buttonText: '#ffffff',
			text: '#4c1726',
			badgeBg: '#9f1239',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'arctic',
		title: 'Arctic',
		description: 'Crisp ice-blue surfaces and clean navy actions.',
		borderRadius: 8,
		buttonStyle: 'outline',
		colors: {
			offerBg: '#f5fbff',
			selectedBg: '#e0f2fe',
			border: '#bae6fd',
			selectedBorder: '#0369a1',
			buttonBg: '#0369a1',
			buttonHover: '#075985',
			buttonText: '#ffffff',
			text: '#0c4a6e',
			badgeBg: '#0284c7',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'espresso',
		title: 'Espresso',
		description: 'Coffee neutrals for artisanal and premium stores.',
		borderRadius: 6,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#fcfaf7',
			selectedBg: '#eee7df',
			border: '#d7c8b8',
			selectedBorder: '#5c3d2e',
			buttonBg: '#5c3d2e',
			buttonHover: '#422a20',
			buttonText: '#ffffff',
			text: '#35251d',
			badgeBg: '#7c5745',
			badgeText: '#ffffff',
		},
	},
	{
		id: 'neon',
		title: 'Neon',
		description: 'Electric green on deep ink for bold campaigns.',
		borderRadius: 14,
		buttonStyle: 'solid',
		colors: {
			offerBg: '#111827',
			selectedBg: '#1f2937',
			border: '#374151',
			selectedBorder: '#a3e635',
			buttonBg: '#a3e635',
			buttonHover: '#84cc16',
			buttonText: '#17200a',
			text: '#f9fafb',
			badgeBg: '#a3e635',
			badgeText: '#17200a',
		},
	},
];

/**
 * @param {string} id
 * @return {Object|null}
 */
export function getPresetById( id ) {
	return PRESETS.find( ( p ) => p.id === id ) || null;
}

/**
 * @param {Object} preset
 * @return {string[]}
 */
export function getPresetSwatches( preset ) {
	const colors = preset?.colors || {};
	return [
		colors.buttonBg || DEFAULT_COLORS.buttonBg,
		colors.offerBg || DEFAULT_COLORS.offerBg,
		colors.badgeBg || DEFAULT_COLORS.badgeBg,
	];
}

/**
 * @param {Object} [settings]
 * @return {Object}
 */
export function styleFromSettings( settings = {} ) {
	const accent =
		typeof settings.accent_colour === 'string' && settings.accent_colour
			? settings.accent_colour
			: DEFAULT_COLORS.buttonBg;
	const radiusRaw = parseInt( settings.border_radius, 10 );
	const borderRadius = Number.isFinite( radiusRaw )
		? Math.min( 32, Math.max( 0, radiusRaw ) )
		: 8;
	const buttonStyle =
		typeof settings.button_style === 'string' && settings.button_style
			? settings.button_style
			: 'solid';

	return {
		preset: 'clean',
		buttonText: 'Add Bundle to Cart',
		borderRadius,
		buttonStyle,
		colors: {
			...DEFAULT_COLORS,
			buttonBg: accent,
			buttonHover: accent,
			selectedBorder: accent,
			badgeBg: accent,
		},
	};
}
