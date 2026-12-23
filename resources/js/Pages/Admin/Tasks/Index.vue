<template>
	<div>
		<div class="mb-4 flex flex-wrap items-start justify-between gap-4">
			<div>
				<h1 class="text-xl font-semibold text-gray-900">{{ isTenantAdmin ? 'Company tasks' : 'My tasks' }}</h1>
				<p class="mt-1 max-w-2xl text-sm text-gray-500">
					A task you add here is not a reminder. Reminders set on a contact note also show up in this list. Assigning a contact creates an open task for that user.
				</p>
			</div>
			<div class="flex shrink-0 flex-wrap items-center gap-2">
				<div class="inline-flex rounded-lg border border-gray-200 bg-white p-0.5 shadow-sm" role="group" aria-label="Task view">
					<button
						type="button"
						class="rounded-md px-3 py-1.5 text-sm font-medium"
						:class="viewMode === 'table' ? 'bg-primary-600 text-white' : 'text-gray-600 hover:bg-gray-50'"
						@click="setView('table')"
					>
						Table
					</button>
					<button
						type="button"
						class="rounded-md px-3 py-1.5 text-sm font-medium"
						:class="viewMode === 'kanban' ? 'bg-primary-600 text-white' : 'text-gray-600 hover:bg-gray-50'"
						@click="setView('kanban')"
					>
						Kanban
					</button>
				</div>
				<button
					v-if="canCreate"
					type="button"
					class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white"
					@click="openCreate"
				>
					Add task
				</button>
			</div>
		</div>

		<div class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="grid gap-4 md:grid-cols-3">
				<div v-if="isMaster">
					<label class="mb-1 block text-sm font-medium text-gray-700">Company</label>
					<select v-model="localFilters.tenant_id" class="w-full rounded-lg border-gray-300 text-sm" @change="applyFilters">
						<option value="">Choose a company</option>
						<option v-for="tenant in tenants" :key="tenant.id" :value="String(tenant.id)">
							{{ tenant.company_name }}
						</option>
					</select>
				</div>
				<div v-if="viewMode === 'table'">
					<label class="mb-1 block text-sm font-medium text-gray-700">Status</label>
					<select v-model="localFilters.status" class="w-full rounded-lg border-gray-300 text-sm" @change="applyFilters">
						<option v-for="option in statusOptions" :key="option.value" :value="option.value">
							{{ option.label }}
						</option>
						<option value="all">All</option>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Show</label>
					<select v-model="localFilters.kind" class="w-full rounded-lg border-gray-300 text-sm" @change="applyFilters">
						<option value="all">Tasks and reminders</option>
						<option value="tasks">Tasks only</option>
						<option value="reminders">Reminders only</option>
					</select>
				</div>
			</div>
		</div>

		<p v-if="isMaster && !filters.tenant_id" class="mb-4 text-sm text-gray-500">Choose a company to see its tasks.</p>

		<div v-if="viewMode === 'table'" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div v-if="!tasks.data?.length" class="p-6 text-sm text-gray-500">You have no tasks in this view.</div>
			<div v-else class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
						<tr>
							<th class="px-4 py-3">Task</th>
							<th class="px-4 py-3">Type</th>
							<th class="px-4 py-3">Contact</th>
							<th class="px-4 py-3">Due</th>
							<th class="px-4 py-3">Assigned To</th>
							<th class="px-4 py-3">Status</th>
							<th class="px-4 py-3">Voice Note</th>
							<th class="px-4 py-3"></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<tr v-for="task in tasks.data" :key="task.id">
							<td class="max-w-xs px-4 py-3">
								<div class="font-medium text-gray-900">{{ task.title }}</div>
								<p v-if="task.body" class="mt-1 line-clamp-2 text-gray-500">{{ task.body }}</p>
								<p v-if="task.sync_error" class="mt-1 text-xs text-red-600">{{ task.sync_error }}</p>
								<p v-else-if="task.external_id" class="mt-1 text-xs text-gray-400">Synced to {{ crmLabel }}</p>
							</td>
							<td class="px-4 py-3">
								<span
									class="rounded-full px-2 py-0.5 text-xs font-medium"
									:class="task.is_reminder ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'"
								>
									{{ task.is_reminder ? 'Reminder' : 'Task' }}
								</span>
							</td>
							<td class="px-4 py-3 text-gray-700">{{ task.contact_name || '—' }}</td>
							<td class="whitespace-nowrap px-4 py-3 text-gray-700">{{ formatDue(task.due_at) }}</td>
							<td class="px-4 py-3 text-gray-700">{{ assigneeLabel(task) }}</td>
							<td class="px-4 py-3">
								<select
									v-if="canUpdate"
									:value="task.status"
									class="rounded-lg border-gray-300 text-sm"
									:disabled="busyId === task.id"
									@change="changeStatus(task, $event.target.value)"
								>
									<option v-for="option in statusOptions" :key="option.value" :value="option.value">
										{{ option.label }}
									</option>
								</select>
								<span v-else class="text-gray-700">{{ statusLabel(task.status) }}</span>
							</td>
							<td class="px-4 py-3">
								<VoiceNotePlayButton :note="task.voice_note" />
							</td>
							<td class="px-4 py-3 text-right whitespace-nowrap">
								<button
									v-if="!task.is_reminder && canUpdate"
									type="button"
									class="text-xs text-primary-700 hover:underline"
									@click="openEdit(task)"
								>
									Edit
								</button>
								<button
									v-if="task.can_delete"
									type="button"
									class="ml-3 text-xs text-red-600 hover:underline disabled:opacity-50"
									:disabled="busyId === task.id"
									@click="deleteTask(task)"
								>
									Delete
								</button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div v-if="tasks.links?.length" class="border-t border-gray-100 px-4 py-3">
				<Pagination :links="tasks.links" />
			</div>
		</div>

		<div v-else-if="!(isMaster && !filters.tenant_id)" class="overflow-x-auto pb-2">
			<div class="grid min-w-[64rem] grid-cols-4 gap-3">
				<section
					v-for="column in kanbanColumns"
					:key="column.value"
					class="flex min-h-[24rem] flex-col rounded-xl border border-gray-200 bg-gray-50 shadow-sm"
					:class="dropTarget === column.value ? 'ring-2 ring-primary-400' : ''"
					@dragover.prevent="onKanbanDragOver(column.value)"
					@dragleave="onKanbanDragLeave(column.value)"
					@drop.prevent="onKanbanDrop(column.value)"
				>
					<header class="flex items-center justify-between border-b border-gray-200 px-3 py-2.5">
						<h2 class="text-sm font-semibold text-gray-800">{{ column.label }}</h2>
						<span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-gray-600">
							{{ column.tasks.length }}
						</span>
					</header>
					<div class="flex flex-1 flex-col gap-2 p-2">
						<p v-if="!column.tasks.length" class="px-1 py-4 text-center text-xs text-gray-400">No tasks</p>
						<article
							v-for="task in column.tasks"
							:key="task.id"
							class="rounded-lg border border-gray-200 bg-white p-3 shadow-sm"
							:class="canUpdate ? 'cursor-grab active:cursor-grabbing' : ''"
							:draggable="canUpdate"
							@dragstart="onKanbanDragStart(task, $event)"
							@dragend="onKanbanDragEnd"
						>
							<div class="flex items-start justify-between gap-2">
								<div class="font-medium text-gray-900">{{ task.title }}</div>
								<span
									class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium"
									:class="task.is_reminder ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'"
								>
									{{ task.is_reminder ? 'Reminder' : 'Task' }}
								</span>
							</div>
							<p v-if="task.body" class="mt-1 line-clamp-2 text-xs text-gray-500">{{ task.body }}</p>
							<p v-if="task.contact_name" class="mt-2 text-xs text-gray-600">{{ task.contact_name }}</p>
							<p class="mt-1 text-xs text-gray-500">Due {{ formatDue(task.due_at) }}</p>
							<p class="mt-1 text-xs text-gray-500">Assigned to {{ assigneeLabel(task) }}</p>
							<p v-if="task.sync_error" class="mt-1 text-xs text-red-600">{{ task.sync_error }}</p>
							<div class="mt-3 flex items-center justify-between gap-2">
								<VoiceNotePlayButton :note="task.voice_note" />
								<div class="flex items-center gap-2">
									<button
										v-if="!task.is_reminder && canUpdate"
										type="button"
										class="text-xs text-primary-700 hover:underline"
										@click="openEdit(task)"
									>
										Edit
									</button>
									<button
										v-if="task.can_delete"
										type="button"
										class="text-xs text-red-600 hover:underline disabled:opacity-50"
										:disabled="busyId === task.id"
										@click="deleteTask(task)"
									>
										Delete
									</button>
								</div>
							</div>
						</article>
					</div>
				</section>
			</div>
		</div>

		<p v-if="formError" class="mt-3 text-sm text-red-600">{{ formError }}</p>

		<PDialog v-model:visible="formOpen" modal :header="editingId ? 'Edit task' : 'Add task'" :style="{ width: '32rem' }">
			<div class="space-y-3">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Title</label>
					<input v-model="form.title" type="text" class="w-full rounded-lg border-gray-300 text-sm" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Details</label>
					<textarea v-model="form.body" rows="3" class="w-full rounded-lg border-gray-300 text-sm" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Due</label>
					<input v-model="form.due_at" type="datetime-local" class="w-full rounded-lg border-gray-300 text-sm" />
					<p v-if="editingAssignment" class="mt-1 text-xs text-gray-500">Assignment tasks can stay without a due date.</p>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Status</label>
					<select v-model="form.status" class="w-full rounded-lg border-gray-300 text-sm">
						<option v-for="option in statusOptions" :key="option.value" :value="option.value">
							{{ option.label }}
						</option>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Assign to</label>
					<PMultiSelect
						v-model="form.assignee_ids"
						:options="users"
						option-label="name"
						option-value="id"
						placeholder="All users"
						display="chip"
						filter
						append-to="body"
						class="w-full"
					/>
					<p class="mt-1 text-xs text-gray-500">Leave this empty to show the task to everyone in the company.</p>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Voice note</label>
					<div v-if="recording" class="flex items-center gap-3">
						<span class="inline-flex h-2.5 w-2.5 rounded-full bg-red-500"></span>
						<span class="text-sm text-gray-700">Recording {{ formatClock(recordSeconds) }}</span>
						<button type="button" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm" @click="stopRecording(false)">
							Stop
						</button>
					</div>
					<div v-else-if="voicePreviewUrl" class="space-y-2">
						<audio controls class="w-full" :src="voicePreviewUrl" />
						<div class="flex flex-wrap gap-3 text-sm">
							<button
								type="button"
								class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-50"
								:disabled="transcribing || saving"
								@click="getTranscript"
							>
								{{ transcribing ? 'Getting transcript…' : 'Get the Transcript' }}
							</button>
							<button type="button" class="text-primary-700 hover:underline" @click="startRecording">Record again</button>
							<button type="button" class="text-red-600 hover:underline" @click="discardRecording">Remove</button>
						</div>
					</div>
					<div v-else-if="existingVoiceNote && !removeVoiceNote" class="space-y-2">
						<audio controls class="w-full" :src="voiceNoteUrl(existingVoiceNote)" preload="metadata" />
						<div class="flex flex-wrap gap-3 text-sm">
							<button
								type="button"
								class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-50"
								:disabled="transcribing || saving"
								@click="getTranscript"
							>
								{{ transcribing ? 'Getting transcript…' : 'Get the Transcript' }}
							</button>
							<button type="button" class="text-primary-700 hover:underline" @click="startRecording">Replace</button>
							<button type="button" class="text-red-600 hover:underline" @click="markVoiceNoteRemoved">Remove</button>
						</div>
					</div>
					<div v-else class="space-y-2">
						<button type="button" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm" @click="startRecording">
							Record voice note
						</button>
						<p v-if="removeVoiceNote" class="text-xs text-gray-500">The saved voice note will be removed when you save.</p>
					</div>
					<p class="mt-1 text-xs text-gray-500">Leave a recording for the people assigned to this task.</p>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">
						Contact
						<span v-if="contactRequired" class="text-red-600">*</span>
					</label>
					<input
						v-model="contactQuery"
						type="text"
						class="w-full rounded-lg border-gray-300 text-sm"
						placeholder="Search by name or phone"
						@input="onContactQuery"
					/>
					<p v-if="form.contact_name" class="mt-1 text-xs text-gray-500">Selected: {{ form.contact_name }}</p>
					<ul v-if="contactResults.length" class="mt-2 max-h-40 overflow-y-auto rounded-lg border border-gray-200">
						<li v-for="contact in contactResults" :key="contact.id">
							<button type="button" class="w-full px-3 py-2 text-left text-sm hover:bg-gray-50" @click="selectContact(contact)">
								{{ contact.name }}
							</button>
						</li>
					</ul>
				</div>
				<p v-if="formError" class="text-sm text-red-600">{{ formError }}</p>
				<p v-if="form.sync_error" class="text-sm text-red-600">{{ form.sync_error }}</p>
			</div>
			<template #footer>
				<button type="button" class="mr-2 rounded-lg px-3 py-2 text-sm text-gray-600" @click="formOpen = false">Cancel</button>
				<button
					type="button"
					class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white disabled:opacity-50"
					:disabled="saving || recording || transcribing"
					@click="saveTask"
				>
					Save task
				</button>
			</template>
		</PDialog>
	</div>
</template>

<script setup>
import Pagination from '@/Components/Pagination.vue';
import VoiceNotePlayButton from '@/Components/VoiceNotePlayButton.vue';
import { axios } from '@/bootstrap';
import { router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';

const page = usePage();
const isMaster = computed(() => page.props.auth?.user?.is_master || false);
const isTenantAdmin = computed(() => (page.props.auth?.user?.role_slugs || []).includes('tenant_admin'));

const props = defineProps({
	tasks: { type: Object, default: () => ({ data: [], links: [] }) },
	filters: { type: Object, default: () => ({}) },
	tenants: { type: Array, default: () => [] },
	contactRequired: { type: Boolean, default: false },
	crmLabel: { type: String, default: '' },
	canCreate: { type: Boolean, default: false },
	canUpdate: { type: Boolean, default: false },
	users: { type: Array, default: () => [] },
});

const statusOptions = [
	{ value: 'open', label: 'Open' },
	{ value: 'in_progress', label: 'In progress' },
	{ value: 'completed', label: 'Completed' },
	{ value: 'cancelled', label: 'Cancelled' },
];

function statusLabel(status) {
	return statusOptions.find((option) => option.value === status)?.label || status;
}

const VIEW_STORAGE_KEY = 'mysimconnect.tasks.view';

function storedView() {
	try {
		const value = window.localStorage.getItem(VIEW_STORAGE_KEY);
		return value === 'kanban' || value === 'table' ? value : 'table';
	} catch {
		return 'table';
	}
}

const viewMode = ref(props.filters.view === 'kanban' || props.filters.view === 'table' ? props.filters.view : storedView());
const tableStatus = ref(props.filters.view === 'kanban' ? 'open' : props.filters.status || 'open');
const dropTarget = ref('');
const draggingTask = ref(null);

const localFilters = reactive({
	status: props.filters.status || 'open',
	kind: props.filters.kind || 'all',
	tenant_id: props.filters.tenant_id ? String(props.filters.tenant_id) : '',
	view: viewMode.value,
});

watch(
	() => props.filters,
	(value) => {
		localFilters.status = value?.status || 'open';
		localFilters.kind = value?.kind || 'all';
		localFilters.tenant_id = value?.tenant_id ? String(value.tenant_id) : '';
		localFilters.view = value?.view === 'kanban' ? 'kanban' : 'table';
		viewMode.value = localFilters.view;
		if (localFilters.view === 'table') {
			tableStatus.value = localFilters.status || 'open';
		}
	},
);

const kanbanColumns = computed(() =>
	statusOptions.map((option) => ({
		...option,
		tasks: (props.tasks.data || []).filter((task) => task.status === option.value),
	})),
);

const formOpen = ref(false);
const saving = ref(false);
const formError = ref('');
const editingId = ref(null);
const editingAssignment = ref(false);
const busyId = ref(null);
const contactQuery = ref('');
const contactResults = ref([]);
let contactTimer = null;

const form = reactive({
	title: '',
	body: '',
	due_at: '',
	status: 'open',
	contact_id: '',
	contact_name: '',
	assignee_ids: [],
	sync_error: '',
});

const recording = ref(false);
const transcribing = ref(false);
const recordSeconds = ref(0);
const voiceBlob = ref(null);
const voicePreviewUrl = ref('');
const voiceMime = ref('');
const voiceDurationSec = ref(null);
const existingVoiceNote = ref(null);
const removeVoiceNote = ref(false);
let mediaRecorder = null;
let recordStream = null;
let recordTimer = null;
let discardOnStop = false;

onMounted(() => {
	const params = new URLSearchParams(window.location.search);
	if (!params.has('view') && storedView() === 'kanban' && viewMode.value !== 'kanban') {
		viewMode.value = 'kanban';
		localFilters.view = 'kanban';
		applyFilters();
	}
});

function persistView(view) {
	try {
		window.localStorage.setItem(VIEW_STORAGE_KEY, view);
	} catch {
		// Ignore storage failures in private browsing.
	}
}

function applyFilters() {
	router.get(
		route('admin.tasks.index'),
		{
			status: viewMode.value === 'kanban' ? 'all' : localFilters.status,
			kind: localFilters.kind,
			tenant_id: localFilters.tenant_id || undefined,
			view: viewMode.value,
		},
		{ preserveState: true, preserveScroll: true },
	);
}

function setView(view) {
	if (view !== 'table' && view !== 'kanban') return;
	if (viewMode.value === view) return;
	if (viewMode.value === 'table') {
		tableStatus.value = localFilters.status || 'open';
	}
	viewMode.value = view;
	localFilters.view = view;
	if (view === 'table') {
		localFilters.status = tableStatus.value || 'open';
	}
	persistView(view);
	applyFilters();
}

function onKanbanDragStart(task, event) {
	if (!props.canUpdate) return;
	draggingTask.value = task;
	event.dataTransfer.effectAllowed = 'move';
	event.dataTransfer.setData('text/plain', String(task.id));
}

function onKanbanDragOver(status) {
	if (!props.canUpdate || !draggingTask.value) return;
	dropTarget.value = status;
}

function onKanbanDragLeave(status) {
	if (dropTarget.value === status) {
		dropTarget.value = '';
	}
}

function onKanbanDragEnd() {
	draggingTask.value = null;
	dropTarget.value = '';
}

function onKanbanDrop(status) {
	const task = draggingTask.value;
	onKanbanDragEnd();
	if (!task || task.status === status) return;
	changeStatus(task, status);
}

function openCreate() {
	if (isMaster.value && !localFilters.tenant_id) {
		formError.value = 'Choose a company before adding a task.';
		return;
	}

	editingId.value = null;
	editingAssignment.value = false;
	form.title = '';
	form.body = '';
	form.due_at = toDatetimeLocal(new Date());
	form.status = 'open';
	form.contact_id = '';
	form.contact_name = '';
	form.assignee_ids = [];
	form.sync_error = '';
	contactQuery.value = '';
	contactResults.value = [];
	formError.value = '';
	resetVoice();
	formOpen.value = true;
}

function openEdit(task) {
	editingId.value = task.id;
	editingAssignment.value = Boolean(task.is_assignment);
	form.title = task.title;
	form.body = task.body || '';
	form.due_at = toDatetimeLocal(task.due_at);
	form.status = task.status || 'open';
	form.contact_id = task.contact_id || '';
	form.contact_name = task.contact_name || '';
	form.assignee_ids = Array.isArray(task.assignee_ids) ? [...task.assignee_ids] : [];
	form.sync_error = '';
	contactQuery.value = task.contact_name || '';
	contactResults.value = [];
	formError.value = '';
	resetVoice();
	existingVoiceNote.value = task.voice_note || null;
	formOpen.value = true;
}

function onContactQuery() {
	form.contact_id = '';
	window.clearTimeout(contactTimer);
	contactTimer = window.setTimeout(searchContacts, 250);
}

async function searchContacts() {
	const q = contactQuery.value.trim();
	if (q.length < 2) {
		contactResults.value = [];
		return;
	}

	try {
		const { data } = await axios.get(route('admin.tasks.contacts'), {
			params: {
				q,
				tenant_id: localFilters.tenant_id || undefined,
			},
		});
		contactResults.value = Array.isArray(data.contacts) ? data.contacts : [];
	} catch {
		contactResults.value = [];
	}
}

function selectContact(contact) {
	form.contact_id = contact.id;
	form.contact_name = contact.name;
	contactQuery.value = contact.name;
	contactResults.value = [];
}

async function saveTask() {
	formError.value = '';
	form.sync_error = '';
	if (!form.title.trim()) {
		formError.value = 'A title is required.';
		return;
	}
	const dueAt = fromDatetimeLocal(form.due_at);
	if (!dueAt && !editingAssignment.value) {
		formError.value = 'Pick a due date and time.';
		return;
	}
	if (props.contactRequired && !form.contact_id) {
		formError.value = 'Choose a GoHighLevel contact for this task.';
		return;
	}

	if (recording.value) {
		formError.value = 'Stop the recording before saving.';
		return;
	}
	if (transcribing.value) {
		formError.value = 'Wait for the transcript before saving.';
		return;
	}

	saving.value = true;
	const payload = new FormData();
	payload.append('title', form.title.trim());
	payload.append('body', form.body.trim());
	if (dueAt) {
		payload.append('due_at', dueAt);
	} else if (editingAssignment.value) {
		payload.append('due_at', '');
	}
	payload.append('status', form.status || 'open');
	payload.append('contact_id', form.contact_id || '');
	payload.append('contact_name', form.contact_name || '');
	if (localFilters.tenant_id) {
		payload.append('tenant_id', localFilters.tenant_id);
	}
	if (form.assignee_ids.length) {
		form.assignee_ids.forEach((id) => payload.append('assignee_ids[]', String(id)));
	} else {
		payload.append('assignee_ids[]', '');
	}
	if (voiceBlob.value) {
		payload.append('voice_note', voiceBlob.value, `task-voice-note.${voiceExtension(voiceMime.value)}`);
		if (voiceDurationSec.value != null) {
			payload.append('voice_note_duration_sec', String(voiceDurationSec.value));
		}
	} else if (removeVoiceNote.value) {
		payload.append('remove_voice_note', '1');
	}
	if (editingId.value) {
		payload.append('_method', 'PUT');
	}

	try {
		const url = editingId.value ? route('admin.tasks.update', editingId.value) : route('admin.tasks.store');
		const { data } = await axios.post(url, payload);
		if (data.task?.sync_error) {
			form.sync_error = data.task.sync_error;
			router.reload({ preserveScroll: true });
			return;
		}
		formOpen.value = false;
		router.reload({ preserveScroll: true });
	} catch (err) {
		formError.value = err?.response?.data?.message || err?.message || 'Could not save the task.';
	} finally {
		saving.value = false;
	}
}

function assigneeLabel(task) {
	if (!task.assignee_names?.length) return 'all';
	return task.assignee_names.join(', ');
}

async function deleteTask(task) {
	if (!window.confirm(`Delete "${task.title}"? This cannot be undone.`)) return;
	busyId.value = task.id;
	formError.value = '';
	try {
		await axios.delete(route('admin.tasks.destroy', task.id));
		router.reload({ preserveScroll: true });
	} catch (err) {
		formError.value = err?.response?.data?.message || err?.message || 'Could not delete the task.';
	} finally {
		busyId.value = null;
	}
}

async function changeStatus(task, status) {
	if (status === task.status) return;
	busyId.value = task.id;
	formError.value = '';
	try {
		await axios.post(route('admin.tasks.status', task.id), { status });
		router.reload({ preserveScroll: true });
	} catch (err) {
		formError.value = err?.response?.data?.message || err?.message || 'Could not change the status.';
	} finally {
		busyId.value = null;
	}
}

function voiceNoteUrl(note) {
	return note?.fileslongurl || note?.recording_url_long || note?.fileshorturl || note?.recording_url || '';
}

function putTranscriptInDetails(transcript) {
	const text = String(transcript || '').trim();
	if (!text) return;
	const current = form.body.trim();
	if (!current) {
		form.body = text;
		return;
	}
	if (current.includes(text)) return;
	form.body = `${current}\n\n${text}`;
}

function transcriptErrorMessage(err) {
	const data = err?.response?.data;
	const fromField = data?.errors?.voice_note?.[0] || data?.errors?.tenant_id?.[0] || data?.errors?.task_id?.[0];
	return fromField || data?.message || err?.message || 'Could not get the transcript.';
}

async function getTranscript() {
	formError.value = '';
	if (recording.value) {
		formError.value = 'Stop the recording before getting the transcript.';
		return;
	}
	if (!voiceBlob.value && !(editingId.value && existingVoiceNote.value && !removeVoiceNote.value)) {
		formError.value = 'Record or keep a voice note before getting the transcript.';
		return;
	}

	transcribing.value = true;
	const payload = new FormData();
	if (voiceBlob.value) {
		payload.append('voice_note', voiceBlob.value, `task-voice-note.${voiceExtension(voiceMime.value)}`);
	} else if (editingId.value) {
		payload.append('task_id', String(editingId.value));
	}
	if (localFilters.tenant_id) {
		payload.append('tenant_id', localFilters.tenant_id);
	}

	try {
		const { data } = await axios.post(route('admin.tasks.voice-note.transcript'), payload, { timeout: 120000 });
		putTranscriptInDetails(data.transcription);
	} catch (err) {
		formError.value = transcriptErrorMessage(err);
	} finally {
		transcribing.value = false;
	}
}

function formatClock(total) {
	const seconds = Math.max(0, Number(total) || 0);
	const minutes = Math.floor(seconds / 60);
	return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}

function voiceExtension(mime) {
	const type = String(mime || '').toLowerCase();
	if (type.includes('mp4') || type.includes('m4a') || type.includes('aac')) return 'm4a';
	if (type.includes('mpeg') || type.includes('mp3')) return 'mp3';
	if (type.includes('ogg')) return 'ogg';
	if (type.includes('wav')) return 'wav';
	return 'webm';
}

function stopTracks() {
	recordStream?.getTracks?.().forEach((track) => track.stop());
	recordStream = null;
}

function resetVoice() {
	stopRecording(true);
	discardRecording();
	existingVoiceNote.value = null;
	removeVoiceNote.value = false;
}

function discardRecording() {
	if (voicePreviewUrl.value) {
		URL.revokeObjectURL(voicePreviewUrl.value);
	}
	voiceBlob.value = null;
	voicePreviewUrl.value = '';
	voiceMime.value = '';
	voiceDurationSec.value = null;
}

function markVoiceNoteRemoved() {
	discardRecording();
	existingVoiceNote.value = null;
	removeVoiceNote.value = true;
}

function preferredMime() {
	const types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
	return types.find((type) => window.MediaRecorder?.isTypeSupported?.(type)) || '';
}

async function startRecording() {
	formError.value = '';
	if (recording.value) return;
	if (!navigator.mediaDevices?.getUserMedia || typeof window.MediaRecorder === 'undefined') {
		formError.value = 'This browser cannot record audio.';
		return;
	}

	try {
		const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
		recordStream = stream;
		const mime = preferredMime();
		const recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
		const chunks = [];
		recorder.ondataavailable = (event) => {
			if (event.data?.size > 0) chunks.push(event.data);
		};
		recorder.onstop = () => {
			const type = recorder.mimeType || mime || 'audio/webm';
			stopTracks();
			window.clearInterval(recordTimer);
			recordTimer = null;
			recording.value = false;
			if (discardOnStop) {
				discardOnStop = false;
				return;
			}
			const blob = new Blob(chunks, { type });
			if (!blob.size) {
				formError.value = 'The recording was empty. Try again.';
				return;
			}
			discardRecording();
			voiceBlob.value = blob;
			voiceMime.value = type.split(';')[0];
			voicePreviewUrl.value = URL.createObjectURL(blob);
			voiceDurationSec.value = recordSeconds.value;
			removeVoiceNote.value = false;
		};
		mediaRecorder = recorder;
		recordSeconds.value = 0;
		recording.value = true;
		recorder.start();
		window.clearInterval(recordTimer);
		recordTimer = window.setInterval(() => {
			recordSeconds.value += 1;
		}, 1000);
	} catch {
		recording.value = false;
		stopTracks();
		formError.value = 'Allow microphone access to record a voice note.';
	}
}

function stopRecording(discard = false) {
	if (!recording.value && (!mediaRecorder || mediaRecorder.state === 'inactive')) {
		if (discard) discardOnStop = false;
		return;
	}
	discardOnStop = discard;
	recording.value = false;
	window.clearInterval(recordTimer);
	recordTimer = null;
	if (mediaRecorder && mediaRecorder.state !== 'inactive') {
		mediaRecorder.stop();
		return;
	}
	stopTracks();
}

watch(formOpen, (open) => {
	if (!open) stopRecording(true);
});

onUnmounted(() => {
	stopRecording(true);
	discardRecording();
});

function formatDue(value) {
	if (!value) return '—';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return value;
	const day = date.getDate();
	const month = date.toLocaleString('en-GB', { month: 'short' }).toUpperCase();
	const time = date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
	return `${ordinal(day)} ${month} ${date.getFullYear()}, ${time}`;
}

function ordinal(day) {
	const mod100 = day % 100;
	if (mod100 >= 11 && mod100 <= 13) return `${day}th`;
	switch (day % 10) {
		case 1:
			return `${day}st`;
		case 2:
			return `${day}nd`;
		case 3:
			return `${day}rd`;
		default:
			return `${day}th`;
	}
}

function toDatetimeLocal(value) {
	if (!value) return '';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return '';
	const pad = (part) => String(part).padStart(2, '0');
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function fromDatetimeLocal(value) {
	if (!value) return null;
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return null;
	return date.toISOString();
}
</script>
