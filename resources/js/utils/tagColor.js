export const TAG_COLOR_PRESETS = [
	'#b91c1c',
	'#c2410c',
	'#a16207',
	'#15803d',
	'#0f766e',
	'#1d4ed8',
	'#6d28d9',
	'#be185d',
	'#fecaca',
	'#fed7aa',
	'#fef08a',
	'#bbf7d0',
	'#99f6e4',
	'#bfdbfe',
	'#ddd6fe',
	'#fbcfe8',
];

export function normalizeHex(value) {
	const raw = String(value || '').trim();
	if (/^#[0-9a-fA-F]{6}$/.test(raw)) {
		return raw.toLowerCase();
	}

	return '';
}

function hexToRgb(hex) {
	return {
		r: parseInt(hex.slice(1, 3), 16),
		g: parseInt(hex.slice(3, 5), 16),
		b: parseInt(hex.slice(5, 7), 16),
	};
}

function rgbToHsl(r, g, b) {
	const red = r / 255;
	const green = g / 255;
	const blue = b / 255;
	const max = Math.max(red, green, blue);
	const min = Math.min(red, green, blue);
	const lightness = (max + min) / 2;
	let hue = 0;
	let saturation = 0;

	if (max !== min) {
		const delta = max - min;
		saturation = lightness > 0.5 ? delta / (2 - max - min) : delta / (max + min);

		if (max === red) {
			hue = (green - blue) / delta + (green < blue ? 6 : 0);
		} else if (max === green) {
			hue = (blue - red) / delta + 2;
		} else {
			hue = (red - green) / delta + 4;
		}

		hue /= 6;
	}

	return { h: hue * 360, s: saturation, l: lightness };
}

function hslToHex(h, s, l) {
	const hue = ((h % 360) + 360) % 360;
	const chroma = (1 - Math.abs(2 * l - 1)) * s;
	const section = hue / 60;
	const x = chroma * (1 - Math.abs((section % 2) - 1));
	let red = 0;
	let green = 0;
	let blue = 0;

	if (section < 1) {
		red = chroma;
		green = x;
	} else if (section < 2) {
		red = x;
		green = chroma;
	} else if (section < 3) {
		green = chroma;
		blue = x;
	} else if (section < 4) {
		green = x;
		blue = chroma;
	} else if (section < 5) {
		red = x;
		blue = chroma;
	} else {
		red = chroma;
		blue = x;
	}

	const match = l - chroma / 2;
	const channel = (value) =>
		Math.min(255, Math.max(0, Math.round((value + match) * 255)))
			.toString(16)
			.padStart(2, '0');

	return `#${channel(red)}${channel(green)}${channel(blue)}`;
}

function relativeLuminance(hex) {
	const { r, g, b } = hexToRgb(hex);
	const channel = (value) => {
		const scaled = value / 255;
		return scaled <= 0.03928 ? scaled / 12.92 : ((scaled + 0.055) / 1.055) ** 2.4;
	};

	return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

function contrastRatio(background, foreground) {
	const lighter = Math.max(relativeLuminance(background), relativeLuminance(foreground));
	const darker = Math.min(relativeLuminance(background), relativeLuminance(foreground));

	return (lighter + 0.05) / (darker + 0.05);
}

export function textColorForBackground(value) {
	const background = normalizeHex(value);
	if (!background) {
		return '#334155';
	}

	const { r, g, b } = hexToRgb(background);
	const { h, s } = rgbToHsl(r, g, b);
	const neutral = s < 0.08;
	const darkSame = hslToHex(h, neutral ? 0 : Math.min(0.85, Math.max(s, 0.55)), 0.16);
	const lightSame = hslToHex(h, neutral ? 0 : Math.min(0.4, Math.max(s * 0.35, 0.18)), 0.96);
	const dark = contrastRatio(background, darkSame) >= 4.5 ? darkSame : '#111827';
	const light = contrastRatio(background, lightSame) >= 4.5 ? lightSame : '#ffffff';

	return contrastRatio(background, dark) >= contrastRatio(background, light) ? dark : light;
}

export function tagChipStyle(value) {
	const background = normalizeHex(value);
	if (!background) {
		return {
			backgroundColor: '#f1f5f9',
			color: '#334155',
			borderColor: 'rgba(15, 23, 42, 0.08)',
		};
	}

	return {
		backgroundColor: background,
		color: textColorForBackground(background),
		borderColor: 'rgba(15, 23, 42, 0.14)',
	};
}
