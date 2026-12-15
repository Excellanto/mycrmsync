<template>
	<span
		class="inline-flex max-w-full items-center truncate rounded border px-2 py-0.5 text-xs font-medium"
		:style="chipStyle"
	>
		{{ label }}
	</span>
</template>

<script setup>
import { tagChipStyle } from '@/utils/tagColor';
import { computed } from 'vue';

const props = defineProps({
	label: { type: String, default: '' },
	color: { type: String, default: '' },
});

const chipStyle = computed(() => tagChipStyle(props.color));
</script>
