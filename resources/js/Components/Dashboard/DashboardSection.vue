<template>
	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div v-if="title || description" class="mb-4">
			<h3 v-if="title" class="text-lg font-semibold text-gray-900">{{ title }}</h3>
			<p v-if="description" class="mt-1 text-sm text-gray-500">{{ description }}</p>
		</div>
		<slot />
	</div>
</template>

<script setup>
defineProps({
	title: { type: String, default: '' },
	description: { type: String, default: '' },
});
</script>
