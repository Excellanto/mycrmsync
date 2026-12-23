<template>
	<div class="rounded-2xl border border-gray-100 bg-slate-50/80 p-4">
		<div class="mb-3 flex items-center justify-between gap-3">
			<div class="flex items-center gap-2">
				<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white text-primary-600 shadow-sm ring-1 ring-gray-100">
					<i class="pi pi-sitemap text-sm" aria-hidden="true" />
				</span>
				<div>
					<p class="text-sm font-semibold text-gray-800">Task pipeline</p>
					<p class="text-xs text-gray-500">{{ hint }}</p>
				</div>
			</div>
			<p class="text-sm font-semibold tabular-nums text-gray-900">{{ total }}</p>
		</div>
		<div class="flex h-3 overflow-hidden rounded-full bg-gray-200">
			<div
				v-for="segment in segments"
				:key="segment.key"
				class="h-full transition-[width] duration-300"
				:class="segment.bar"
				:style="{ width: segment.width }"
			/>
		</div>
		<div class="mt-3 grid gap-2 sm:grid-cols-3">
			<div v-for="segment in segments" :key="`${segment.key}-legend`" class="flex items-center gap-2 text-xs text-gray-600">
				<span class="flex h-6 w-6 items-center justify-center rounded-md" :class="segment.iconWrap">
					<i :class="[segment.icon, 'text-[11px]']" aria-hidden="true" />
				</span>
				<span class="min-w-0 truncate">{{ segment.label }}</span>
				<span class="ml-auto font-semibold tabular-nums text-gray-900">{{ segment.count }}</span>
			</div>
		</div>
	</div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
	open: { type: Number, default: 0 },
	inProgress: { type: Number, default: 0 },
	completed: { type: Number, default: 0 },
	hint: { type: String, default: 'Open, in progress, and completed' },
});

const total = computed(() => Number(props.open) + Number(props.inProgress) + Number(props.completed));

const segments = computed(() => {
	const rows = [
		{ key: 'open', label: 'Open', count: Number(props.open) || 0, icon: 'pi pi-inbox', bar: 'bg-sky-500', iconWrap: 'bg-sky-50 text-sky-600' },
		{ key: 'progress', label: 'In progress', count: Number(props.inProgress) || 0, icon: 'pi pi-spinner', bar: 'bg-amber-500', iconWrap: 'bg-amber-50 text-amber-600' },
		{ key: 'done', label: 'Completed', count: Number(props.completed) || 0, icon: 'pi pi-check-circle', bar: 'bg-green-500', iconWrap: 'bg-green-50 text-green-600' },
	];
	const basis = Math.max(total.value, 1);

	return rows.map((row) => ({
		...row,
		width: `${row.count > 0 ? Math.max((row.count / basis) * 100, 6) : 0}%`,
	}));
});
</script>
