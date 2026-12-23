<template>
	<div class="rounded-xl border border-gray-100 bg-slate-50/80 p-4">
		<div class="flex items-start justify-between gap-3">
			<div class="flex min-w-0 items-start gap-3">
				<span
					class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg"
					:class="toneClasses.icon"
				>
					<i :class="[icon, 'text-base']" aria-hidden="true" />
				</span>
				<div class="min-w-0">
					<p class="text-sm font-semibold text-gray-800">{{ label }}</p>
					<p v-if="hint" class="mt-0.5 text-xs leading-4 text-gray-500">{{ hint }}</p>
				</div>
			</div>
			<p class="shrink-0 text-2xl font-semibold tabular-nums text-gray-900">{{ pct }}%</p>
		</div>
		<div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200/80">
			<div class="h-full rounded-full" :class="toneClasses.bar" :style="{ width: barWidth }" />
		</div>
		<p class="mt-2 text-xs text-gray-500">
			<span class="font-medium text-gray-700">{{ formatCount(value) }}</span>
			of {{ formatCount(total) }} {{ unit }}
			<span v-if="detail"> · {{ detail }}</span>
		</p>
	</div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
	label: { type: String, required: true },
	hint: { type: String, default: '' },
	value: { type: Number, default: 0 },
	total: { type: Number, default: 0 },
	unit: { type: String, default: 'contacts' },
	detail: { type: String, default: '' },
	icon: { type: String, default: 'pi pi-chart-pie' },
	tone: {
		type: String,
		default: 'primary',
		validator: (value) => ['primary', 'success', 'warning', 'info', 'purple', 'neutral'].includes(value),
	},
});

const pct = computed(() => {
	if (!props.total) return 0;
	return Math.round((Number(props.value) / Number(props.total)) * 100);
});

const barWidth = computed(() => `${Math.min(Math.max(pct.value, props.value > 0 ? 4 : 0), 100)}%`);

const toneClasses = computed(() => {
	const map = {
		primary: { icon: 'bg-primary-50 text-primary-600', bar: 'bg-primary-500' },
		success: { icon: 'bg-green-50 text-green-600', bar: 'bg-green-500' },
		warning: { icon: 'bg-amber-50 text-amber-600', bar: 'bg-amber-500' },
		info: { icon: 'bg-sky-50 text-sky-600', bar: 'bg-sky-500' },
		purple: { icon: 'bg-violet-50 text-violet-600', bar: 'bg-violet-500' },
		neutral: { icon: 'bg-gray-100 text-gray-600', bar: 'bg-gray-400' },
	};

	return map[props.tone] || map.primary;
});

function formatCount(value) {
	return new Intl.NumberFormat().format(value ?? 0);
}
</script>
