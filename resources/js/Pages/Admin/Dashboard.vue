<template>
	<div>
		<div class="mb-6">
			<h1 class="text-xl font-semibold text-gray-900">Dashboard</h1>
		</div>

		<!-- Master admin -->
		<template v-if="isMaster && analytics.scope === 'master'">
			<div class="grid gap-4 md:grid-cols-3">
				<StatCard label="Active tenants" :value="analytics.summary.tenants_active" icon="pi pi-building" tone="success" />
				<StatCard label="Suspended tenants" :value="analytics.summary.tenants_suspended" icon="pi pi-pause-circle" tone="danger" />
				<StatCard label="Total users" :value="analytics.summary.total_users" icon="pi pi-users" tone="info" />
			</div>

			<div class="mt-6 mb-4 flex flex-wrap items-center justify-between gap-4">
				<div>
					<h2 class="text-lg font-semibold text-gray-900">Calls</h2>
					<p class="text-sm text-gray-500">{{ analytics.period_label }}</p>
				</div>
				<div class="flex rounded-lg border border-gray-200 bg-white p-1 shadow-sm">
					<button
						v-for="option in periodOptions"
						:key="option.value"
						type="button"
						class="rounded-md px-3 py-1.5 text-sm font-medium transition"
						:class="period === option.value ? 'bg-primary-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
						@click="changePeriod(option.value)"
					>
						{{ option.label }}
					</button>
				</div>
			</div>

			<div class="grid gap-4 md:grid-cols-2">
				<StatCard label="Calls" :value="formatNumber(analytics.summary.total_calls)" icon="pi pi-phone" tone="primary" />
				<StatCard label="Recordings" :value="formatNumber(analytics.summary.total_recordings)" icon="pi pi-volume-up" tone="purple" />
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-2">
				<DashboardSection title="Platform call volume">
					<SimpleBarChart :items="sampledCallsOverTime(analytics.calls_over_time)" />
				</DashboardSection>
				<DashboardSection title="Call directions">
					<DirectionBreakdown :directions="analytics.directions" />
				</DashboardSection>
			</div>

			<div class="mt-4 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
				<StatCard
					label="Recording coverage"
					:value="formatPercent(analytics.recordings.coverage_pct)"
					hint="Calls with at least one recording"
					icon="pi pi-chart-pie"
					tone="info"
				/>
				<StatCard label="Transcriptions completed" :value="analytics.recordings.transcription_completed" icon="pi pi-check-circle" tone="success" />
				<StatCard label="Transcription failures" :value="analytics.recordings.transcription_failed" icon="pi pi-times-circle" tone="danger" />
				<StatCard
					label="Transcription failure rate"
					:value="formatPercent(analytics.recordings.transcription_failure_rate)"
					icon="pi pi-exclamation-triangle"
					tone="warning"
				/>
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-2">
				<DashboardSection title="Sentiment (recordings)">
					<SentimentBreakdown :sentiment="analytics.sentiment" />
				</DashboardSection>
				<DashboardSection title="Tenants by CRM">
					<KeyValueList :items="crmBreakdownItems(analytics.tenants_by_crm)" empty-text="No tenants yet." />
				</DashboardSection>
			</div>

			<DashboardSection class="mt-4" title="SalesCaller platform">
				<div class="grid gap-4 md:grid-cols-3">
					<StatCard label="SalesCaller tenants" :value="analytics.mycrmsync_platform.tenant_count" icon="pi pi-database" tone="primary" />
					<StatCard label="Total contacts" :value="formatNumber(analytics.mycrmsync_platform.total_contacts)" icon="pi pi-address-book" tone="info" />
					<StatCard
						label="Tenants with zero contacts"
						:value="analytics.mycrmsync_platform.tenants_with_zero_contacts"
						icon="pi pi-inbox"
						tone="warning"
					/>
				</div>
			</DashboardSection>

			<DashboardSection class="mt-4" title="Tenant scorecard" :description="`Calls and recordings ${analytics.period_label.toLowerCase()}`">
				<div class="overflow-x-auto">
					<PDataTable :value="analytics.tenant_scorecard" data-key="tenant_id" striped-rows size="small">
						<PColumn header="Company" field="company_name" />
						<PColumn header="CRM" style="width: 130px">
							<template #body="{ data }">{{ data.crm_label }}</template>
						</PColumn>
						<PColumn header="Users" field="users_count" style="width: 80px" />
						<PColumn header="Calls" field="calls_in_period" style="width: 80px" />
						<PColumn header="Recordings" field="recordings_in_period" style="width: 100px" />
						<PColumn header="Integration" style="width: 110px">
							<template #body="{ data }">
								<Badge :color="data.integration_status ? 'green' : 'red'">
									{{ data.integration_status ? 'Connected' : 'Issue' }}
								</Badge>
							</template>
						</PColumn>
						<PColumn header="Last activity" style="width: 170px">
							<template #body="{ data }">{{ formatDateTime(data.last_activity_at) }}</template>
						</PColumn>
					</PDataTable>
				</div>
			</DashboardSection>

			<DashboardSection v-if="analytics.integration_health?.length" class="mt-4" title="Integration health">
				<div class="overflow-x-auto">
					<PDataTable :value="analytics.integration_health" data-key="tenant_id" striped-rows size="small">
						<PColumn header="Company" field="company_name" />
						<PColumn header="CRM" field="crm_label" style="width: 140px" />
						<PColumn header="Status" style="width: 120px">
							<template #body="{ data }">
								<Badge :color="data.integration_status ? 'green' : 'yellow'">
									{{ data.integration_status ? 'OK' : 'Needs attention' }}
								</Badge>
							</template>
						</PColumn>
						<PColumn header="Account" style="width: 110px">
							<template #body="{ data }">
								<Badge :color="data.tenant_status === 'active' ? 'green' : 'red'">{{ data.tenant_status }}</Badge>
							</template>
						</PColumn>
					</PDataTable>
				</div>
			</DashboardSection>

			<DashboardSection v-if="analytics.activity_logs" class="mt-4" title="Activity logs (last 30 days)">
				<div class="grid gap-6 md:grid-cols-3">
					<StatCard label="Total events" :value="formatNumber(analytics.activity_logs.total)" icon="pi pi-history" tone="neutral" />
					<div>
						<h4 class="mb-2 text-sm font-medium text-gray-700">By module</h4>
						<KeyValueList :items="activityItems(analytics.activity_logs.by_module, 'module')" />
					</div>
					<div>
						<h4 class="mb-2 text-sm font-medium text-gray-700">By action</h4>
						<KeyValueList :items="activityItems(analytics.activity_logs.by_action, 'action')" />
					</div>
				</div>
			</DashboardSection>
		</template>

		<!-- Tenant admin -->
		<template v-else-if="analytics.scope === 'tenant'">
			<WorkStatsSection
				:work="analytics.work"
				:period-label="analytics.period_label"
				:current-user-id="currentUserId"
				:can-view-contacts="canViewContacts"
				:can-view-tasks="canViewTasks"
			/>

			<DashboardSection id="dashboard-reminders" class="mb-4" title="Reminders">
				<p v-if="reminderError" class="mb-3 text-sm text-red-600">{{ reminderError }}</p>
				<p v-if="!reminderRows.length" class="text-sm text-gray-500">No reminders due.</p>
				<div v-else class="grid gap-4 lg:grid-cols-2 xl:grid-cols-4">
					<div v-for="group in visibleReminderGroups" :key="group.key">
						<h4 class="mb-2 text-sm font-medium" :class="group.key === 'overdue' ? 'text-red-700' : 'text-gray-700'">
							{{ group.label }}
							<span class="text-gray-400">({{ group.items.length }})</span>
						</h4>
						<ul class="space-y-2">
							<li
								v-for="reminder in group.items"
								:key="reminder.id"
								class="rounded-lg border border-gray-100 bg-gray-50 p-3"
							>
								<div class="flex items-start justify-between gap-2">
									<div class="min-w-0">
										<Link
											v-if="analytics.integration?.is_mycrmsync && reminder.local_contact && reminder.contact_name"
											:href="route('admin.contacts.index', { search: reminder.contact_name })"
											class="text-sm font-medium text-primary-700 hover:underline"
										>
											{{ reminder.contact_name }}
										</Link>
										<p v-else class="text-sm font-medium text-gray-800">
											{{ reminder.contact_name || 'Contact' }}
										</p>
										<p v-if="Number(reminder.user_id) !== Number(currentUserId)" class="text-xs text-gray-500">{{ reminder.user_name }}</p>
									</div>
									<span class="shrink-0 text-xs text-gray-500">{{ formatDue(reminder.remind_at) }}</span>
								</div>
								<p v-if="reminder.note_excerpt" class="mt-1 text-sm text-gray-600">{{ reminder.note_excerpt }}</p>
								<div class="mt-2 flex flex-wrap gap-2">
									<button
										type="button"
										class="text-xs text-primary-700 hover:underline disabled:opacity-50"
										:disabled="reminderBusyId === reminder.id"
										@click="completeReminder(reminder)"
									>
										Done
									</button>
									<button
										type="button"
										class="text-xs text-gray-600 hover:underline disabled:opacity-50"
										:disabled="reminderBusyId === reminder.id"
										@click="snoozeReminder(reminder, 60)"
									>
										1 hour
									</button>
									<button
										type="button"
										class="text-xs text-gray-600 hover:underline disabled:opacity-50"
										:disabled="reminderBusyId === reminder.id"
										@click="snoozeReminder(reminder, 1440)"
									>
										Tomorrow
									</button>
									<button
										type="button"
										class="text-xs text-red-600 hover:underline disabled:opacity-50"
										:disabled="reminderBusyId === reminder.id"
										@click="dismissReminder(reminder)"
									>
										Dismiss
									</button>
								</div>
							</li>
						</ul>
					</div>
				</div>
			</DashboardSection>

			<div class="mb-4 flex flex-wrap items-center justify-between gap-4">
				<div>
					<h2 class="text-lg font-semibold text-gray-900">{{ isTenantUserViewer ? 'Your calls' : 'Calls' }}</h2>
					<p class="text-sm text-gray-500">{{ analytics.period_label }}</p>
				</div>
				<div class="flex rounded-lg border border-gray-200 bg-white p-1 shadow-sm">
					<button
						v-for="option in periodOptions"
						:key="option.value"
						type="button"
						class="rounded-md px-3 py-1.5 text-sm font-medium transition"
						:class="period === option.value ? 'bg-primary-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
						@click="changePeriod(option.value)"
					>
						{{ option.label }}
					</button>
				</div>
			</div>

			<div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
				<StatCard label="Calls" :value="formatNumber(analytics.summary.total_calls)" icon="pi pi-phone" tone="primary" />
				<StatCard label="Recordings" :value="formatNumber(analytics.recordings.total)" icon="pi pi-volume-up" tone="purple" />
				<StatCard label="Avg call duration" :value="formatDuration(analytics.summary.avg_duration_sec)" icon="pi pi-clock" tone="info" />
				<StatCard
					label="Recording coverage"
					:value="formatPercent(analytics.recordings.coverage_pct)"
					hint="Calls with at least one recording"
					icon="pi pi-chart-pie"
					tone="info"
				/>
			</div>

			<div class="mt-4 grid gap-4 md:grid-cols-3">
				<StatCard label="Calls linked to contacts" :value="formatNumber(analytics.summary.calls_linked_to_contacts)" icon="pi pi-link" tone="success" />
				<StatCard label="Unmatched calls" :value="formatNumber(analytics.summary.calls_unmatched)" icon="pi pi-question-circle" tone="warning" />
				<StatCard
					label="Missed call rate"
					:value="analytics.summary.missed_call_rate != null ? formatPercent(analytics.summary.missed_call_rate) : '—'"
					icon="pi pi-arrow-down-left"
					tone="danger"
				/>
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-2">
				<DashboardSection title="Calls over time">
					<SimpleBarChart :items="sampledCallsOverTime(analytics.calls_over_time)" />
				</DashboardSection>
				<DashboardSection title="Call directions">
					<DirectionBreakdown :directions="analytics.directions" />
				</DashboardSection>
			</div>

			<div class="mt-4 grid gap-4" :class="isTenantUserViewer ? '' : 'lg:grid-cols-2'">
				<DashboardSection v-if="!isTenantUserViewer" title="Top users by calls">
					<KeyValueList
						:items="analytics.top_users.map((u) => ({ label: u.name, count: u.count }))"
						empty-text="No calls in this period."
						show-initials
					/>
				</DashboardSection>
				<DashboardSection title="Top phone numbers">
					<KeyValueList
						:items="analytics.top_numbers.map((n) => ({ label: n.phone, count: n.count }))"
						empty-text="No phone data in this period."
						show-rank
						tone="info"
					/>
				</DashboardSection>
			</div>

			<div class="mt-4 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
				<StatCard label="Transcriptions completed" :value="analytics.recordings.transcription_completed" icon="pi pi-check-circle" tone="success" />
				<StatCard label="Transcription failures" :value="analytics.recordings.transcription_failed" icon="pi pi-times-circle" tone="danger" />
				<StatCard label="Transcription pending" :value="analytics.recordings.transcription_pending" icon="pi pi-hourglass" tone="warning" />
				<StatCard
					label="Recording duration"
					:value="formatDuration(analytics.recordings.total_duration_sec)"
					icon="pi pi-stopwatch"
					tone="neutral"
				/>
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-2">
				<DashboardSection title="Sentiment (recordings)">
					<SentimentBreakdown :sentiment="analytics.sentiment" />
				</DashboardSection>
				<DashboardSection title="Recent recordings">
					<div v-if="!analytics.recent_recordings.length" class="text-sm text-gray-500">No recordings in this period.</div>
					<ul v-else class="space-y-3">
						<li
							v-for="recording in analytics.recent_recordings"
							:key="recording.id"
							class="rounded-lg border border-gray-100 bg-gray-50 p-3"
						>
							<div class="flex flex-wrap items-center justify-between gap-2">
								<span class="text-sm font-medium text-gray-800">{{ recording.user_name || 'Unknown user' }}</span>
								<span class="text-xs text-gray-500">{{ formatDateTime(recording.created_at) }}</span>
							</div>
							<p v-if="recording.summary" class="mt-1 text-sm text-gray-600">{{ recording.summary }}</p>
							<div class="mt-2 flex flex-wrap gap-2">
								<Badge v-if="recording.sentiment" :color="sentimentColor(recording.sentiment)">{{ recording.sentiment }}</Badge>
								<Badge :color="recording.status === 'completed' ? 'green' : 'red'">{{ recording.status }}</Badge>
								<span v-if="recording.duration_sec" class="text-xs text-gray-500">{{ formatDuration(recording.duration_sec) }}</span>
							</div>
						</li>
					</ul>
				</DashboardSection>
			</div>

			<DashboardSection
				v-if="analytics.contacts && analytics.work?.viewer !== 'tenant_user'"
				class="mt-4"
				title="SalesCaller contacts"
				description="How contacts are assigned, tagged, and followed up."
			>
				<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
					<StatCard
						label="Total contacts"
						:value="formatNumber(analytics.contacts.total)"
						icon="pi pi-address-book"
						tone="info"
						hint="In this workspace"
					/>
					<StatCard
						label="New in period"
						:value="formatNumber(analytics.contacts.new_in_period)"
						icon="pi pi-user-plus"
						tone="success"
						:hint="analytics.period_label"
					/>
					<StatCard
						label="With notes"
						:value="formatNumber(analytics.contacts.with_notes)"
						icon="pi pi-file-edit"
						tone="primary"
						:hint="`${contactShare(analytics.contacts.with_notes)} of contacts`"
					/>
					<StatCard
						label="Linked calls"
						:value="formatNumber(analytics.contacts.calls_linked)"
						icon="pi pi-link"
						tone="success"
						hint="Matched this period"
					/>
				</div>
				<div class="mt-5 grid gap-4 lg:grid-cols-2">
					<BreakdownPanel title="By assigned user" subtitle="Who owns the contact" icon="pi pi-users">
						<KeyValueList
							:items="assignedContactItems(analytics.contacts.by_assigned)"
							:total="analytics.contacts.total"
							percent-mode="of-total"
							empty-text="No assignment data yet."
							show-initials
							tone="success"
						/>
					</BreakdownPanel>
					<BreakdownPanel title="Top tags" subtitle="Most used labels on contacts" icon="pi pi-bookmark">
						<KeyValueList
							:items="tagContactItems(analytics.contacts.top_tags)"
							:total="analytics.contacts.total"
							percent-mode="of-total"
							empty-text="No tags yet."
							show-rank
							tone="purple"
						/>
					</BreakdownPanel>
				</div>
				<div class="mt-5 grid gap-4 md:grid-cols-2">
					<CoverageCard
						label="Notes coverage"
						hint="At least one note"
						:value="analytics.contacts.with_notes"
						:total="analytics.contacts.total"
						:detail="`${formatNumber(analytics.contacts.without_notes)} still have no notes`"
						icon="pi pi-file-edit"
						tone="primary"
					/>
					<CoverageCard
						label="Recording coverage"
						hint="Recording in this period"
						:value="analytics.contacts.contacts_with_recordings"
						:total="analytics.contacts.total"
						icon="pi pi-microphone"
						tone="purple"
					/>
				</div>
			</DashboardSection>
		</template>
	</div>
</template>

<script setup>
import Badge from '@/Components/Badge.vue';
import BreakdownPanel from '@/Components/Dashboard/BreakdownPanel.vue';
import CoverageCard from '@/Components/Dashboard/CoverageCard.vue';
import DashboardSection from '@/Components/Dashboard/DashboardSection.vue';
import DirectionBreakdown from '@/Components/Dashboard/DirectionBreakdown.vue';
import KeyValueList from '@/Components/Dashboard/KeyValueList.vue';
import SentimentBreakdown from '@/Components/Dashboard/SentimentBreakdown.vue';
import SimpleBarChart from '@/Components/Dashboard/SimpleBarChart.vue';
import StatCard from '@/Components/Dashboard/StatCard.vue';
import WorkStatsSection from '@/Components/Dashboard/WorkStatsSection.vue';
import { axios } from '@/bootstrap';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const isMaster = computed(() => page.props.auth?.user?.is_master || false);
const canViewContacts = computed(() => Boolean(page.props.auth?.can?.contacts));
const canViewTasks = computed(() => Boolean(page.props.auth?.permissions?.includes('tasks.view')));

const props = defineProps({
	analytics: Object,
	period: { type: String, default: '30d' },
	reminders: { type: Array, default: () => [] },
});

const isTenantUserViewer = computed(() => (props.analytics?.viewer || props.analytics?.work?.viewer) === 'tenant_user');

const reminderRows = ref([...(props.reminders || [])]);
const reminderError = ref('');
const reminderBusyId = ref(null);
const currentUserId = computed(() => page.props.auth?.user?.id);

watch(
	() => props.reminders,
	(value) => {
		reminderRows.value = value ? [...value] : [];
	},
);

const visibleReminderGroups = computed(() => {
	const now = new Date();
	const startOfTomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
	const upcomingLimit = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 8);
	const groups = {
		overdue: [],
		today: [],
		upcoming: [],
		later: [],
	};

	for (const reminder of reminderRows.value) {
		const at = new Date(reminder.remind_at);
		if (Number.isNaN(at.getTime()) || at < now) {
			groups.overdue.push(reminder);
		} else if (at < startOfTomorrow) {
			groups.today.push(reminder);
		} else if (at < upcomingLimit) {
			groups.upcoming.push(reminder);
		} else {
			groups.later.push(reminder);
		}
	}

	return [
		{ key: 'overdue', label: 'Overdue', items: groups.overdue },
		{ key: 'today', label: 'Today', items: groups.today },
		{ key: 'upcoming', label: 'Upcoming', items: groups.upcoming },
		{ key: 'later', label: 'Later', items: groups.later },
	].filter((group) => group.items.length > 0);
});

async function completeReminder(reminder) {
	await runReminderAction(reminder, route('admin.reminders.complete', reminder.id), (data) => {
		reminderRows.value = reminderRows.value.filter((row) => row.id !== reminder.id);
		return data;
	});
}

async function dismissReminder(reminder) {
	await runReminderAction(reminder, route('admin.reminders.dismiss', reminder.id), () => {
		reminderRows.value = reminderRows.value.filter((row) => row.id !== reminder.id);
	});
}

async function snoozeReminder(reminder, minutes) {
	await runReminderAction(reminder, route('admin.reminders.snooze', reminder.id), (data) => {
		if (data?.reminder) {
			reminderRows.value = reminderRows.value.map((row) => (row.id === reminder.id ? data.reminder : row));
		}
	}, { minutes });
}

async function runReminderAction(reminder, url, apply, body) {
	reminderBusyId.value = reminder.id;
	reminderError.value = '';

	try {
		const { data } = await axios.post(url, body);
		apply(data);
	} catch (err) {
		reminderError.value = err?.response?.data?.message || err?.message || 'Could not update the reminder.';
	} finally {
		reminderBusyId.value = null;
	}
}

const periodOptions = [
	{ value: '7d', label: '7 days' },
	{ value: '30d', label: '30 days' },
	{ value: '90d', label: '90 days' },
];

function changePeriod(value) {
	router.get(route('admin.dashboard'), { period: value }, { preserveState: true, preserveScroll: true });
}

function formatNumber(value) {
	return new Intl.NumberFormat().format(value ?? 0);
}

function formatPercent(value) {
	if (value == null) return '—';
	return `${value}%`;
}

function formatDuration(seconds) {
	const total = Number(seconds) || 0;
	if (total < 60) return `${total}s`;
	const mins = Math.floor(total / 60);
	const secs = total % 60;
	if (mins < 60) return secs ? `${mins}m ${secs}s` : `${mins}m`;
	const hours = Math.floor(mins / 60);
	const remMins = mins % 60;
	return remMins ? `${hours}h ${remMins}m` : `${hours}h`;
}

function formatDateTime(value) {
	if (!value) return '—';
	return new Date(value).toLocaleString();
}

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

function sentimentColor(value) {
	const map = { positive: 'green', neutral: 'gray', negative: 'red' };
	return map[String(value).toLowerCase()] || 'yellow';
}

function objectToItems(obj, formatLabel) {
	return Object.entries(obj || {}).map(([label, count]) => ({
		label: formatLabel ? formatLabel(label) : label,
		count,
	}));
}

function contactsFilterHref(params) {
	if (!canViewContacts.value) return '';
	return route('admin.contacts.index', params);
}

function assignedContactItems(byAssigned) {
	if (Array.isArray(byAssigned)) {
		return byAssigned.map((row) => {
			const label = String(row.name || row.label || '');
			const userId = row.user_id != null && row.user_id !== '' ? String(row.user_id) : '';

			return {
				label,
				count: row.count,
				key: userId || label,
				href: userId
					? contactsFilterHref({ assigned_to: userId })
					: label === 'Unassigned'
						? contactsFilterHref({ assigned_to: 'unassigned' })
						: '',
			};
		});
	}

	return objectToItems(byAssigned).map((item) => ({
		...item,
		href: item.label === 'Unassigned' ? contactsFilterHref({ assigned_to: 'unassigned' }) : '',
	}));
}

function tagContactItems(tags) {
	return (tags || []).map((tag) => ({
		label: tag.tag,
		count: tag.count,
		key: tag.tag,
		href: tag.tag ? contactsFilterHref({ tag: tag.tag }) : '',
	}));
}

function contactShare(count) {
	const total = Number(props.analytics?.contacts?.total) || 0;
	if (!total) return '0%';
	return `${Math.round((Number(count) / total) * 100)}%`;
}

function crmBreakdownItems(rows) {
	return (rows || []).map((row) => ({ label: row.label, count: row.count }));
}

function activityItems(rows, key) {
	return (rows || []).map((row) => ({ label: row[key], count: row.count }));
}

function sampledCallsOverTime(items) {
	const data = items || [];
	if (data.length <= 31) return data;
	const step = Math.ceil(data.length / 31);
	return data.filter((_, index) => index % step === 0 || index === data.length - 1);
}
</script>
