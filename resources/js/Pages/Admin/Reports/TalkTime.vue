<template>
	<div>
		<Head title="Talk Time Report" />

		<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
			<div>
				<h1 class="text-xl font-semibold text-gray-900">Talk Time Report</h1>
				<p class="mt-1 text-sm text-gray-500">
					Minutes on the phone for one user over a date range. Download a PDF when ready.
				</p>
			</div>
			<button
				type="button"
				class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"
				:disabled="!canDownload || downloading"
				@click="downloadPdf"
			>
				<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
					<path
						stroke-linecap="round"
						stroke-linejoin="round"
						stroke-width="2"
						d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
					/>
				</svg>
				{{ downloading ? 'Preparing…' : 'Download PDF' }}
			</button>
		</div>

		<div
			v-if="locked_reports?.length"
			class="mb-4 flex flex-wrap gap-2 rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-3"
		>
			<span class="text-xs font-medium uppercase tracking-wide text-gray-500 self-center">Coming soon</span>
			<span
				v-for="item in locked_reports"
				:key="item.key"
				class="inline-flex items-center gap-1.5 rounded-md border border-gray-200 bg-white px-2.5 py-1 text-xs text-gray-500"
				:title="`${item.label} — locked`"
			>
				<svg class="h-3.5 w-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
					<path
						stroke-linecap="round"
						stroke-linejoin="round"
						stroke-width="2"
						d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
					/>
				</svg>
				{{ item.label }}
			</span>
		</div>

		<div class="mb-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
				<div v-if="isMaster && tenants?.length">
					<label class="mb-1 block text-sm font-medium text-gray-700">Company</label>
					<select
						v-model="filters.tenant_id"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
						@change="onTenantChange"
					>
						<option v-for="tenant in tenants" :key="tenant.id" :value="String(tenant.id)">
							{{ tenant.company_name }}
						</option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">User</label>
					<select
						v-model="filters.user_id"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					>
						<option value="">Select a user…</option>
						<option v-for="user in users" :key="user.id" :value="String(user.id)">
							{{ user.name }}
						</option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Start date</label>
					<input
						v-model="filters.start_date"
						type="date"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					/>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">End date</label>
					<input
						v-model="filters.end_date"
						type="date"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					/>
				</div>

				<div class="flex items-end gap-2 md:col-span-2 lg:col-span-4">
					<button
						type="button"
						class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white hover:bg-primary-700"
						@click="applyFilters"
					>
						Apply
					</button>
					<button
						type="button"
						class="rounded-lg bg-gray-200 px-4 py-2 text-sm text-gray-700 hover:bg-gray-300"
						@click="resetFilters"
					>
						Reset
					</button>
				</div>
			</div>
		</div>

		<div
			v-if="!report"
			class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-sm text-gray-500"
		>
			Choose a user and a date range to preview this report.
		</div>

		<template v-else>
			<div v-if="subject || company_name" class="mb-4 text-sm text-gray-600">
				<span v-if="company_name" class="font-medium text-gray-900">{{ company_name }}</span>
				<span v-if="company_name && subject"> · </span>
				<span v-if="subject">{{ subject.name }} ({{ subject.email }})</span>
			</div>

			<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
				<StatCard
					label="Total talk time"
					:value="formatDuration(report.summary.total_talk_time_sec)"
					icon="pi pi-clock"
					tone="primary"
				/>
				<StatCard
					label="Average duration"
					:value="formatDuration(report.summary.avg_duration_sec)"
					icon="pi pi-chart-bar"
					tone="info"
				/>
				<StatCard
					label="Incoming talk time"
					:value="formatDuration(report.summary.incoming_talk_time_sec)"
					icon="pi pi-arrow-down-left"
					tone="success"
				/>
				<StatCard
					label="Outgoing talk time"
					:value="formatDuration(report.summary.outgoing_talk_time_sec)"
					icon="pi pi-arrow-up-right"
					tone="purple"
				/>
			</div>

			<div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
				<StatCard label="Total calls" :value="formatNumber(report.summary.total_calls)" icon="pi pi-phone" tone="primary" />
				<StatCard
					label="Incoming calls"
					:value="formatNumber(report.summary.incoming_calls)"
					icon="pi pi-inbox"
					tone="success"
				/>
				<StatCard
					label="Outgoing calls"
					:value="formatNumber(report.summary.outgoing_calls)"
					icon="pi pi-send"
					tone="info"
				/>
				<StatCard
					label="Missed calls"
					:value="formatNumber(report.summary.missed_calls)"
					icon="pi pi-times-circle"
					tone="danger"
				/>
			</div>

			<DashboardSection class="mt-4" title="Talk time by day">
				<div class="overflow-x-auto">
					<PDataTable :value="report.by_day" data-key="date" striped-rows size="small">
						<PColumn header="Date" field="label" />
						<PColumn header="Calls" field="calls" style="width: 90px" />
						<PColumn header="Talk time" style="width: 130px">
							<template #body="{ data }">{{ formatDuration(data.talk_time_sec) }}</template>
						</PColumn>
						<PColumn header="Incoming" style="width: 120px">
							<template #body="{ data }">{{ formatDuration(data.incoming_sec) }}</template>
						</PColumn>
						<PColumn header="Outgoing" style="width: 120px">
							<template #body="{ data }">{{ formatDuration(data.outgoing_sec) }}</template>
						</PColumn>
					</PDataTable>
				</div>
			</DashboardSection>

			<DashboardSection class="mt-4" title="Longest calls">
				<div v-if="!report.longest_calls?.length" class="text-sm text-gray-500">No timed calls in this period.</div>
				<div v-else class="overflow-x-auto">
					<PDataTable :value="report.longest_calls" data-key="started_at" striped-rows size="small">
						<PColumn header="Started" style="width: 180px">
							<template #body="{ data }">{{ formatDateTime(data.started_at) }}</template>
						</PColumn>
						<PColumn header="Direction" field="direction" style="width: 110px" />
						<PColumn header="Contact / number">
							<template #body="{ data }">{{ data.contact_name || data.phone }}</template>
						</PColumn>
						<PColumn header="Duration" style="width: 110px">
							<template #body="{ data }">{{ formatDuration(data.duration_sec) }}</template>
						</PColumn>
					</PDataTable>
				</div>
			</DashboardSection>
		</template>
	</div>
</template>

<script setup>
import DashboardSection from '@/Components/Dashboard/DashboardSection.vue';
import StatCard from '@/Components/Dashboard/StatCard.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const page = usePage();
const isMaster = computed(() => page.props.auth?.user?.is_master || false);

const props = defineProps({
	filters: Object,
	tenants: Array,
	users: Array,
	report: Object,
	subject: Object,
	company_name: String,
	locked_reports: Array,
});

const filters = reactive({
	tenant_id: props.filters?.tenant_id ? String(props.filters.tenant_id) : '',
	user_id: props.filters?.user_id ? String(props.filters.user_id) : '',
	start_date: props.filters?.start_date || '',
	end_date: props.filters?.end_date || '',
});

const downloading = ref(false);

const canDownload = computed(
	() => Boolean(filters.user_id && filters.start_date && filters.end_date && props.report)
);

function filterPayload() {
	const payload = {
		user_id: filters.user_id || undefined,
		start_date: filters.start_date || undefined,
		end_date: filters.end_date || undefined,
	};
	if (isMaster.value && filters.tenant_id) {
		payload.tenant_id = filters.tenant_id;
	}
	return payload;
}

function applyFilters() {
	router.get(route('admin.reports.talk-time'), filterPayload(), {
		preserveState: true,
		preserveScroll: true,
	});
}

function resetFilters() {
	filters.user_id = '';
	filters.start_date = '';
	filters.end_date = '';
	applyFilters();
}

function onTenantChange() {
	filters.user_id = '';
	applyFilters();
}

function downloadPdf() {
	if (!canDownload.value) return;
	downloading.value = true;
	const params = new URLSearchParams(filterPayload());
	window.location.href = `${route('admin.reports.talk-time.pdf')}?${params.toString()}`;
	setTimeout(() => {
		downloading.value = false;
	}, 1500);
}

function formatNumber(value) {
	return Number(value || 0).toLocaleString();
}

function formatDuration(seconds) {
	const total = Math.max(0, Number(seconds) || 0);
	if (total === 0) return '0s';
	const h = Math.floor(total / 3600);
	const m = Math.floor((total % 3600) / 60);
	const s = total % 60;
	if (h > 0) return `${h}h ${m}m ${s}s`;
	if (m > 0) return `${m}m ${s}s`;
	return `${s}s`;
}

function formatDateTime(value) {
	if (!value) return '—';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return value;
	return date.toLocaleString();
}
</script>
