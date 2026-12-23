<template>
	<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="flex items-start justify-between gap-3">
			<div class="min-w-0">
				<div class="text-sm font-medium leading-5 text-gray-500">{{ label }}</div>
				<div class="mt-2 text-2xl font-semibold tabular-nums tracking-tight text-gray-900">{{ value }}</div>
				<div v-if="hint" class="mt-1 text-xs leading-4 text-gray-500">{{ hint }}</div>
			</div>
			<div
				v-if="icon"
				class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg"
				:class="toneClasses.icon"
			>
				<i :class="[icon, 'text-base']" aria-hidden="true" />
			</div>
		</div>
	</div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
	label: { type: String, required: true },
	value: { type: [String, Number], required: true },
	hint: { type: String, default: '' },
	icon: { type: String, default: '' },
	tone: {
		type: String,
		default: 'primary',
		validator: (value) => ['primary', 'success', 'warning', 'danger', 'info', 'neutral', 'purple'].includes(value),
	},
});

const toneClasses = computed(() => {
	const map = {
		primary: 'bg-primary-50 text-primary-600',
		success: 'bg-green-50 text-green-600',
		warning: 'bg-amber-50 text-amber-600',
		danger: 'bg-red-50 text-red-600',
		info: 'bg-sky-50 text-sky-600',
		neutral: 'bg-gray-100 text-gray-600',
		purple: 'bg-violet-50 text-violet-600',
	};

	return { icon: map[props.tone] || map.primary };
});
</script>
