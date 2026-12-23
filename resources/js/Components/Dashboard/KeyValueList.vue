<template>
	<div
		v-if="!normalized.length"
		class="rounded-lg border border-dashed border-gray-200 bg-white px-3 py-8 text-center text-sm text-gray-500"
	>
		{{ emptyText }}
	</div>
	<ul v-else class="space-y-3">
		<li v-for="(item, index) in normalized" :key="item.key">
			<div class="mb-1.5 flex items-center justify-between gap-3">
				<div class="flex min-w-0 items-center gap-2">
					<span
						v-if="showRank"
						class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gray-100 text-[10px] font-semibold text-gray-500"
					>
						{{ index + 1 }}
					</span>
					<span
						v-else-if="showInitials"
						class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-[10px] font-semibold text-gray-600"
					>
						{{ initials(item.label) }}
					</span>
					<Link
						v-if="item.href"
						:href="item.href"
						class="truncate text-sm font-medium text-primary-700 hover:underline"
					>
						{{ item.label }}
					</Link>
					<span v-else class="truncate text-sm font-medium text-gray-700">{{ item.label }}</span>
				</div>
				<div class="flex shrink-0 items-baseline gap-2">
					<span class="text-sm font-semibold tabular-nums text-gray-900">{{ formatCount(item.count) }}</span>
					<span v-if="showPercent" class="w-10 text-right text-xs tabular-nums text-gray-500">{{ item.pct }}%</span>
				</div>
			</div>
			<div class="h-1.5 overflow-hidden rounded-full bg-gray-200/80">
				<div
					class="h-full rounded-full transition-[width] duration-300"
					:class="barClass"
					:style="{ width: item.bar + '%' }"
				/>
			</div>
		</li>
	</ul>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
	items: { type: Array, default: () => [] },
	emptyText: { type: String, default: 'No data.' },
	total: { type: Number, default: null },
	percentMode: {
		type: String,
		default: 'share',
		validator: (value) => ['share', 'relative', 'of-total'].includes(value),
	},
	showPercent: { type: Boolean, default: true },
	showRank: { type: Boolean, default: false },
	showInitials: { type: Boolean, default: false },
	tone: {
		type: String,
		default: 'primary',
		validator: (value) => ['primary', 'info', 'success', 'warning', 'purple'].includes(value),
	},
});

const barClass = computed(() => {
	const map = {
		primary: 'bg-primary-500',
		info: 'bg-sky-500',
		success: 'bg-green-500',
		warning: 'bg-amber-500',
		purple: 'bg-violet-500',
	};

	return map[props.tone] || map.primary;
});

const normalized = computed(() => {
	const rows = (props.items || [])
		.map((item, index) => ({
			label: String(item.label ?? ''),
			count: Number(item.count) || 0,
			href: item.href ? String(item.href) : '',
			key: String(item.key ?? item.href ?? item.label ?? index),
		}))
		.filter((item) => item.label);

	const sum = rows.reduce((total, item) => total + item.count, 0);
	const max = Math.max(...rows.map((item) => item.count), 1);
	const basis = props.percentMode === 'of-total' && props.total ? props.total : sum;

	return rows.map((item) => {
		const pctBase = props.percentMode === 'relative' ? max : basis;
		const pct = pctBase ? Math.round((item.count / pctBase) * 100) : 0;
		const barBase = props.percentMode === 'share' || props.percentMode === 'of-total' ? basis || max : max;
		const rawBar = barBase ? (item.count / barBase) * 100 : 0;

		return {
			...item,
			pct,
			bar: item.count > 0 ? Math.max(rawBar, 4) : 0,
		};
	});
});

function formatCount(value) {
	return new Intl.NumberFormat().format(value ?? 0);
}

function initials(label) {
	const parts = String(label)
		.trim()
		.split(/\s+/)
		.filter(Boolean);

	if (!parts.length) return '?';
	if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
	return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
}
</script>
