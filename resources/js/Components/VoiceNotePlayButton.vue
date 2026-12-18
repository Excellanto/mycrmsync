<template>
	<div v-if="src" class="inline-flex items-center gap-2" @mousedown.stop @dragstart.prevent>
		<button
			type="button"
			class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50"
			:aria-label="playing ? 'Pause voice note' : 'Play voice note'"
			:disabled="!src"
			draggable="false"
			@click.stop="toggle"
		>
			<svg v-if="!playing" class="h-3.5 w-3.5 translate-x-px" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
				<path d="M4.5 2.8v10.4c0 .6.7 1 1.2.6l8-5.2c.5-.3.5-1 0-1.3l-8-5.2c-.5-.3-1.2 0-1.2.7z" />
			</svg>
			<svg v-else class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
				<path d="M4 3h2.5v10H4V3zm5.5 0H12v10H9.5V3z" />
			</svg>
		</button>
		<span v-if="durationLabel" class="text-xs tabular-nums text-gray-500">{{ durationLabel }}</span>
	</div>
	<span v-else class="text-gray-400">—</span>
</template>

<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
	note: { type: Object, default: null },
});

const playing = ref(false);
const currentTime = ref(0);
let audio = null;

const src = computed(() => {
	const note = props.note;
	return note?.fileslongurl || note?.recording_url_long || note?.fileshorturl || note?.recording_url || '';
});

const durationLabel = computed(() => {
	const total = Number(props.note?.duration_sec);
	if (!Number.isFinite(total) || total <= 0) {
		if (playing.value && currentTime.value > 0) {
			return formatClock(currentTime.value);
		}
		return '';
	}
	return playing.value ? `${formatClock(currentTime.value)} / ${formatClock(total)}` : formatClock(total);
});

function formatClock(total) {
	const seconds = Math.max(0, Math.floor(Number(total) || 0));
	const minutes = Math.floor(seconds / 60);
	return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}

function stopAudio() {
	if (!audio) return;
	audio.pause();
	audio.src = '';
	audio = null;
	playing.value = false;
	currentTime.value = 0;
}

function ensureAudio() {
	if (audio) return audio;
	audio = new Audio(src.value);
	audio.preload = 'none';
	audio.addEventListener('timeupdate', () => {
		currentTime.value = audio?.currentTime || 0;
	});
	audio.addEventListener('ended', () => {
		playing.value = false;
		currentTime.value = 0;
		if (audio) audio.currentTime = 0;
	});
	audio.addEventListener('pause', () => {
		if (audio && !audio.ended) {
			playing.value = false;
		}
	});
	audio.addEventListener('play', () => {
		playing.value = true;
	});
	return audio;
}

async function toggle() {
	if (!src.value) return;

	const player = ensureAudio();
	if (!player.paused) {
		player.pause();
		return;
	}

	window.dispatchEvent(new CustomEvent('voice-note-play', { detail: { src: src.value, owner: player } }));
	try {
		await player.play();
	} catch {
		playing.value = false;
	}
}

function onOtherPlay(event) {
	if (!audio) return;
	if (event.detail?.owner === audio) return;
	audio.pause();
}

watch(src, () => {
	stopAudio();
});

window.addEventListener('voice-note-play', onOtherPlay);

onUnmounted(() => {
	window.removeEventListener('voice-note-play', onOtherPlay);
	stopAudio();
});
</script>
