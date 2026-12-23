<template>
	<div v-if="work" class="mb-4 space-y-4">
		<div class="overflow-hidden rounded-2xl border border-gray-200 bg-gradient-to-br from-white via-white to-slate-50 p-5 shadow-sm">
			<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
				<div>
					<p class="text-xs font-semibold uppercase tracking-wide text-primary-600">{{ eyebrow }}</p>
					<h2 class="mt-1 text-lg font-semibold text-gray-900">{{ title }}</h2>
					<p class="mt-1 text-sm text-gray-500">{{ description }}</p>
				</div>
				<span class="inline-flex items-center gap-2 rounded-full bg-primary-50 px-3 py-1 text-xs font-medium text-primary-700">
					<i class="pi pi-briefcase" aria-hidden="true" />
					{{ badge }}
				</span>
			</div>

			<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
				<WorkloadCard
					v-for="card in primaryCards"
					:key="card.label"
					:label="card.label"
					:value="card.value"
					:hint="card.hint"
					:icon="card.icon"
					:tone="card.tone"
					:href="card.href"
				/>
			</div>

			<div v-if="adminTaskCards.length" class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
				<WorkloadCard
					v-for="card in adminTaskCards"
					:key="card.label"
					:label="card.label"
					:value="card.value"
					:hint="card.hint"
					:icon="card.icon"
					:tone="card.tone"
					:href="card.href"
				/>
			</div>

			<div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
				<WorkloadCard
					v-for="card in secondaryCards"
					:key="card.label"
					:label="card.label"
					:value="card.value"
					:hint="card.hint"
					:icon="card.icon"
					:tone="card.tone"
					:href="card.href"
				/>
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-2">
				<TaskPipeline
					:open="tasks.open"
					:in-progress="tasks.in_progress"
					:completed="tasks.completed"
					:hint="pipelineHint"
				/>
				<div class="rounded-2xl border border-gray-100 bg-slate-50/80 p-4">
					<div class="mb-3 flex items-center gap-2">
						<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white text-violet-600 shadow-sm ring-1 ring-gray-100">
							<i class="pi pi-bell text-sm" aria-hidden="true" />
						</span>
						<div>
							<p class="text-sm font-semibold text-gray-800">Reminders</p>
							<p class="text-xs text-gray-500">{{ reminderHint }}</p>
						</div>
					</div>
					<div class="grid grid-cols-3 gap-2">
						<div
							v-for="item in reminderTiles"
							:key="item.label"
							class="rounded-xl bg-white p-3 text-center shadow-sm ring-1 ring-gray-100"
						>
							<span class="mx-auto mb-2 flex h-8 w-8 items-center justify-center rounded-lg" :class="item.iconWrap">
								<i :class="[item.icon, 'text-sm']" aria-hidden="true" />
							</span>
							<p class="text-lg font-semibold tabular-nums text-gray-900">{{ item.value }}</p>
							<p class="text-[11px] font-medium uppercase tracking-wide text-gray-500">{{ item.label }}</p>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div v-if="isAdmin && work.by_user?.length" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="mb-4 flex items-center gap-2">
				<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
					<i class="pi pi-users" aria-hidden="true" />
				</span>
				<div>
					<h3 class="text-base font-semibold text-gray-900">Workload by user</h3>
					<p class="text-sm text-gray-500">Contacts and tasks currently sitting with each person.</p>
				</div>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full text-sm">
					<thead>
						<tr class="border-b border-gray-100 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
							<th class="px-3 py-2">User</th>
							<th v-if="contacts" class="px-3 py-2">Contacts</th>
							<th class="px-3 py-2">Open</th>
							<th class="px-3 py-2">In progress</th>
							<th class="px-3 py-2">Completed</th>
							<th class="px-3 py-2">Overdue</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in work.by_user" :key="row.user_id" class="border-b border-gray-50 last:border-0">
							<td class="px-3 py-2.5">
								<div class="flex items-center gap-2">
									<span class="flex h-8 w-8 items-center justify-center rounded-full bg-slate-100 text-[11px] font-semibold text-slate-600">
										{{ initials(row.name) }}
									</span>
									<span class="font-medium text-gray-800">{{ row.name }}</span>
								</div>
							</td>
							<td v-if="contacts" class="px-3 py-2.5 tabular-nums text-gray-700">{{ row.contacts }}</td>
							<td class="px-3 py-2.5 tabular-nums text-gray-700">{{ row.open }}</td>
							<td class="px-3 py-2.5 tabular-nums text-gray-700">{{ row.in_progress }}</td>
							<td class="px-3 py-2.5 tabular-nums text-gray-700">{{ row.completed }}</td>
							<td class="px-3 py-2.5">
								<span
									class="inline-flex min-w-8 items-center justify-center rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
									:class="row.overdue ? 'bg-red-50 text-red-700' : 'bg-gray-100 text-gray-500'"
								>
									{{ row.overdue }}
								</span>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<div v-if="isAdmin" class="grid gap-4 lg:grid-cols-2">
			<div v-if="contacts" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
				<div class="mb-3 flex items-center gap-2">
					<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
						<i class="pi pi-user-minus" aria-hidden="true" />
					</span>
					<div>
						<h3 class="text-base font-semibold text-gray-900">Users with no contacts</h3>
						<p class="text-sm text-gray-500">Nobody is assigned to these people yet.</p>
					</div>
				</div>
				<p v-if="!work.users_without_contacts?.length" class="text-sm text-gray-500">Every user has at least one contact.</p>
				<ul v-else class="space-y-2">
					<li
						v-for="user in work.users_without_contacts"
						:key="user.user_id"
						class="flex items-center gap-2 rounded-xl bg-amber-50/70 px-3 py-2"
					>
						<i class="pi pi-user text-amber-600" aria-hidden="true" />
						<span class="text-sm font-medium text-gray-800">{{ user.name }}</span>
					</li>
				</ul>
			</div>
			<div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
				<div class="mb-3 flex items-center gap-2">
					<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-50 text-red-600">
						<i class="pi pi-exclamation-triangle" aria-hidden="true" />
					</span>
					<div>
						<h3 class="text-base font-semibold text-gray-900">Users with overdue tasks</h3>
						<p class="text-sm text-gray-500">Open or in-progress work past its due date.</p>
					</div>
				</div>
				<p v-if="!work.users_with_overdue?.length" class="text-sm text-gray-500">No overdue tasks assigned to a user right now.</p>
				<ul v-else class="space-y-2">
					<li
						v-for="user in work.users_with_overdue"
						:key="user.user_id"
						class="flex items-center justify-between gap-2 rounded-xl bg-red-50/70 px-3 py-2"
					>
						<span class="flex items-center gap-2 text-sm font-medium text-gray-800">
							<i class="pi pi-clock text-red-600" aria-hidden="true" />
							{{ user.name }}
						</span>
						<span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-red-700">{{ user.overdue }}</span>
					</li>
				</ul>
			</div>
		</div>
	</div>
</template>

<script setup>
import TaskPipeline from '@/Components/Dashboard/TaskPipeline.vue';
import WorkloadCard from '@/Components/Dashboard/WorkloadCard.vue';
import { computed } from 'vue';

const props = defineProps({
	work: { type: Object, default: null },
	periodLabel: { type: String, default: '' },
	currentUserId: { type: [Number, String], default: null },
	canViewContacts: { type: Boolean, default: false },
	canViewTasks: { type: Boolean, default: false },
});

const isAdmin = computed(() => props.work?.viewer === 'tenant_admin');
const contacts = computed(() => props.work?.contacts || null);
const tasks = computed(() => props.work?.tasks || {});
const reminders = computed(() => props.work?.reminders || {});

const eyebrow = computed(() => (isAdmin.value ? 'Company overview' : 'My work'));
const title = computed(() => (isAdmin.value ? 'Contacts, tasks, and follow-up' : 'Your contacts and tasks'));
const description = computed(() =>
	isAdmin.value
		? 'A live picture of assignment, progress, and anything that needs attention.'
		: 'What is assigned to you, what is moving, and what is waiting.',
);
const badge = computed(() => (isAdmin.value ? 'Tenant admin' : 'Assigned to you'));
const pipelineHint = computed(() =>
	isAdmin.value ? `Company tasks · completed ${props.periodLabel.toLowerCase()}` : `Your tasks · completed ${props.periodLabel.toLowerCase()}`,
);
const reminderHint = computed(() => (isAdmin.value ? 'Pending across the company' : 'Pending for you'));

const contactsHref = computed(() => {
	if (!props.canViewContacts || !contacts.value) return '';
	if (isAdmin.value) return route('admin.contacts.index');
	return route('admin.contacts.index', { assigned_to: props.currentUserId });
});

function tasksHref(status) {
	if (!props.canViewTasks) return '';
	return route('admin.tasks.index', { status, kind: 'tasks' });
}

const primaryCards = computed(() => {
	const cards = [];

	if (contacts.value) {
		if (isAdmin.value) {
			cards.push(
				{ label: 'Total contacts', value: contacts.value.total, hint: 'In this workspace', icon: 'pi pi-address-book', tone: 'info', href: contactsHref.value },
				{ label: 'Assigned contacts', value: contacts.value.assigned, hint: 'Owned by a user', icon: 'pi pi-user', tone: 'success', href: contactsHref.value },
				{ label: 'Unassigned contacts', value: contacts.value.unassigned, hint: 'Need an owner', icon: 'pi pi-user-plus', tone: 'warning', href: props.canViewContacts ? route('admin.contacts.index', { assigned_to: 'unassigned' }) : '' },
			);
		} else {
			cards.push({
				label: 'Contacts assigned to me',
				value: contacts.value.assigned_to_me,
				hint: 'Your current book',
				icon: 'pi pi-address-book',
				tone: 'info',
				href: contactsHref.value,
			});
		}
	}

	if (!isAdmin.value) {
		cards.push(
			{ label: 'Open tasks', value: tasks.value.open ?? 0, hint: 'Waiting on you', icon: 'pi pi-inbox', tone: 'primary', href: tasksHref('open') },
			{ label: 'In progress', value: tasks.value.in_progress ?? 0, hint: 'Currently moving', icon: 'pi pi-spinner', tone: 'warning', href: tasksHref('in_progress') },
			{ label: 'Completed', value: tasks.value.completed ?? 0, hint: props.periodLabel, icon: 'pi pi-check-circle', tone: 'success', href: tasksHref('completed') },
		);
	}

	return cards;
});

const adminTaskCards = computed(() => {
	if (!isAdmin.value) return [];

	return [
		{ label: 'Open tasks', value: tasks.value.open ?? 0, hint: 'Company backlog', icon: 'pi pi-inbox', tone: 'primary', href: tasksHref('open') },
		{ label: 'In progress', value: tasks.value.in_progress ?? 0, hint: 'Currently moving', icon: 'pi pi-spinner', tone: 'warning', href: tasksHref('in_progress') },
		{ label: 'Completed', value: tasks.value.completed ?? 0, hint: props.periodLabel, icon: 'pi pi-check-circle', tone: 'success', href: tasksHref('completed') },
	];
});

const secondaryCards = computed(() => {
	const cards = [
		{ label: 'Overdue tasks', value: tasks.value.overdue ?? 0, hint: 'Past due and still open', icon: 'pi pi-exclamation-circle', tone: 'danger', href: tasksHref('open') },
		{ label: 'Due today', value: tasks.value.due_today ?? 0, hint: 'Need attention today', icon: 'pi pi-calendar', tone: 'warning', href: tasksHref('open') },
		{ label: 'Common Task', value: tasks.value.unassigned ?? 0, hint: 'Available to everyone', icon: 'pi pi-share-alt', tone: 'neutral', href: tasksHref('open') },
		{ label: 'Pending reminders', value: reminders.value.pending ?? 0, hint: isAdmin.value ? 'Company reminders' : 'Your reminders', icon: 'pi pi-bell', tone: 'purple', href: '' },
	];

	if (contacts.value) {
		cards.push(
			{ label: 'No notes yet', value: contacts.value.without_notes ?? 0, hint: isAdmin.value ? 'Contacts with no notes' : 'Your contacts with no notes', icon: 'pi pi-file-edit', tone: 'info', href: contactsHref.value },
			{ label: 'No recent call', value: contacts.value.without_recent_call ?? 0, hint: props.periodLabel, icon: 'pi pi-phone', tone: 'neutral', href: contactsHref.value },
		);
	}

	if (isAdmin.value) {
		cards.push({
			label: 'Task sync failures',
			value: tasks.value.sync_failed ?? 0,
			hint: 'CRM sync needs a retry',
			icon: 'pi pi-sync',
			tone: 'danger',
			href: tasksHref('all'),
		});
	}

	return cards;
});

const reminderTiles = computed(() => [
	{ label: 'Overdue', value: reminders.value.overdue ?? 0, icon: 'pi pi-exclamation-triangle', iconWrap: 'bg-red-50 text-red-600' },
	{ label: 'Today', value: reminders.value.today ?? 0, icon: 'pi pi-clock', iconWrap: 'bg-amber-50 text-amber-600' },
	{ label: isAdmin.value ? 'Later' : 'Pending', value: isAdmin.value ? (reminders.value.later ?? 0) : (reminders.value.pending ?? 0), icon: 'pi pi-calendar-plus', iconWrap: 'bg-violet-50 text-violet-600' },
]);

function initials(label) {
	const parts = String(label || '')
		.trim()
		.split(/\s+/)
		.filter(Boolean);
	if (!parts.length) return '?';
	if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
	return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
}
</script>
