<template>
	<div class="h-full rounded-xl border border-gray-100 bg-slate-50/80 p-4">
		<div class="mb-4 flex items-start gap-3">
			<span
				v-if="icon"
				class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-gray-600 shadow-sm ring-1 ring-gray-100"
			>
				<i :class="[icon, 'text-sm']" aria-hidden="true" />
			</span>
			<div class="min-w-0">
				<h4 class="text-sm font-semibold text-gray-800">{{ title }}</h4>
				<p v-if="subtitle" class="mt-0.5 text-xs text-gray-500">{{ subtitle }}</p>
			</div>
		</div>
		<slot />
	</div>
</template>

<script setup>
defineProps({
	title: { type: String, required: true },
	subtitle: { type: String, default: '' },
	icon: { type: String, default: '' },
});
</script>
