<template>
	<component
		:is="href ? Link : 'div'"
		:href="href || undefined"
		class="group relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition duration-200"
		:class="href ? 'hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-md' : ''"
	>
		<div class="absolute inset-x-0 top-0 h-1" :class="toneClasses.bar" />
		<div class="flex items-start justify-between gap-3 pt-1">
			<div class="min-w-0">
				<p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ label }}</p>
				<p class="mt-2 text-3xl font-semibold tabular-nums tracking-tight text-gray-900">{{ displayValue }}</p>
				<p v-if="hint" class="mt-1 text-xs leading-4 text-gray-500">{{ hint }}</p>
			</div>
			<span
				class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl shadow-sm"
				:class="toneClasses.icon"
			>
				<i :class="[icon, 'text-lg']" aria-hidden="true" />
			</span>
		</div>
	</component>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
	label: { type: String, required: true },
	value: { type: [String, Number], required: true },
	hint: { type: String, default: '' },
	icon: { type: String, default: 'pi pi-chart-bar' },
	href: { type: String, default: '' },
	tone: {
		type: String,
		default: 'primary',
		validator: (value) => ['primary', 'success', 'warning', 'danger', 'info', 'neutral', 'purple'].includes(value),
	},
});

const displayValue = computed(() => {
	if (typeof props.value === 'number') {
		return new Intl.NumberFormat().format(props.value);
	}

	return props.value;
});

const toneClasses = computed(() => {
	const map = {
		primary: { icon: 'bg-primary-50 text-primary-600', bar: 'bg-primary-500' },
		success: { icon: 'bg-green-50 text-green-600', bar: 'bg-green-500' },
		warning: { icon: 'bg-amber-50 text-amber-600', bar: 'bg-amber-500' },
		danger: { icon: 'bg-red-50 text-red-600', bar: 'bg-red-500' },
		info: { icon: 'bg-sky-50 text-sky-600', bar: 'bg-sky-500' },
		neutral: { icon: 'bg-gray-100 text-gray-600', bar: 'bg-gray-400' },
		purple: { icon: 'bg-violet-50 text-violet-600', bar: 'bg-violet-500' },
	};

	return map[props.tone] || map.primary;
});
</script>
