<template>
	<div>
		<div class="mb-4">
			<h1 class="text-xl font-semibold text-gray-900">Access rules</h1>
			<p class="mt-1 text-sm text-gray-600">
				These rules sit above the Roles permission matrix. Company toggles apply only to the selected company.
				User overrides apply only to that person.
			</p>
		</div>

		<div class="mb-4 flex flex-wrap items-end gap-3">
			<div v-if="isMaster" class="min-w-[16rem]">
				<label class="mb-1 block text-sm font-medium text-gray-700">Company</label>
				<select
					v-model="tenantId"
					class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					@change="reload"
				>
					<option v-for="item in tenants" :key="item.id" :value="String(item.id)">
						{{ item.company_name }}
					</option>
				</select>
			</div>
			<div v-else-if="tenant" class="text-sm text-gray-700">
				Company: <span class="font-medium">{{ tenant.company_name }}</span>
			</div>
		</div>

		<div v-if="!tenant" class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-600 shadow-sm">
			No company is available for access rules.
		</div>

		<div v-else class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<nav class="mb-4 flex gap-2">
				<button
					type="button"
					class="rounded-md px-3 py-2 text-sm"
					:class="tab === 'tenant' ? 'bg-primary-600 text-white' : 'text-gray-700'"
					@click="tab = 'tenant'"
				>
					Company defaults
				</button>
				<button
					type="button"
					class="rounded-md px-3 py-2 text-sm"
					:class="tab === 'user' ? 'bg-primary-600 text-white' : 'text-gray-700'"
					@click="tab = 'user'"
				>
					User overrides
				</button>
			</nav>

			<section v-show="tab === 'tenant'">
				<div class="mb-4 flex flex-wrap gap-2">
					<button
						v-for="item in roles"
						:key="item.slug"
						type="button"
						class="rounded-md px-3 py-2 text-sm"
						:class="role === item.slug ? 'bg-slate-800 text-white' : 'bg-slate-100 text-gray-700'"
						@click="changeRole(item.slug)"
					>
						{{ item.name }}
					</button>
				</div>

				<form @submit.prevent="saveTenant">
					<div v-for="group in groupedTenantRules" :key="group.name" class="mb-5 last:mb-0">
						<h2 class="mb-2 text-sm font-semibold text-gray-800">{{ group.name }}</h2>
						<div class="space-y-2">
							<label
								v-for="rule in group.rules"
								:key="rule.key"
								class="flex items-start justify-between gap-4 rounded-lg border border-gray-200 px-3 py-3"
							>
								<span>
									<span class="block text-sm font-medium text-gray-900">{{ rule.title }}</span>
									<span class="mt-1 block text-xs text-gray-500">{{ rule.description }}</span>
									<span v-if="rule.locked" class="mt-1 block text-xs text-amber-700">Locked</span>
									<span v-else-if="rule.overridden" class="mt-1 block text-xs text-primary-700">Company override</span>
								</span>
								<input
									type="checkbox"
									class="mt-1 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
									:checked="tenantForm[rule.key]"
									:disabled="rule.locked || !rule.tenant_editable"
									@change="tenantForm[rule.key] = $event.target.checked"
								/>
							</label>
						</div>
					</div>
					<div class="mt-4">
						<button
							type="submit"
							class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white hover:bg-primary-700 disabled:opacity-60"
							:disabled="saving"
						>
							Save company rules
						</button>
					</div>
				</form>
			</section>

			<section v-show="tab === 'user'">
				<div class="mb-4 max-w-md">
					<label class="mb-1 block text-sm font-medium text-gray-700">User</label>
					<select
						v-model="userId"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
						@change="reload"
					>
						<option value="">Select a user</option>
						<option v-for="item in users" :key="item.id" :value="String(item.id)">
							{{ item.name }} ({{ item.email }})
						</option>
					</select>
				</div>

				<p v-if="!selectedUser" class="text-sm text-gray-500">
					Choose a user to set exceptions for this company.
				</p>

				<form v-else @submit.prevent="saveUser">
					<div v-for="group in groupedUserRules" :key="group.name" class="mb-5 last:mb-0">
						<h2 class="mb-2 text-sm font-semibold text-gray-800">{{ group.name }}</h2>
						<div class="space-y-2">
							<div
								v-for="rule in group.rules"
								:key="rule.key"
								class="flex items-start justify-between gap-4 rounded-lg border border-gray-200 px-3 py-3"
							>
								<span>
									<span class="block text-sm font-medium text-gray-900">{{ rule.title }}</span>
									<span class="mt-1 block text-xs text-gray-500">{{ rule.description }}</span>
									<span class="mt-1 block text-xs text-gray-500">
										Inherited: {{ rule.inherited ? 'On' : 'Off' }}
									</span>
								</span>
								<select
									v-if="rule.user_overridable && !rule.locked"
									v-model="userForm[rule.key]"
									class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"
								>
									<option value="inherit">Inherit</option>
									<option value="on">On</option>
									<option value="off">Off</option>
								</select>
								<span v-else class="text-xs text-amber-700">Locked</span>
							</div>
						</div>
					</div>
					<div class="mt-4">
						<button
							type="submit"
							class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white hover:bg-primary-700 disabled:opacity-60"
							:disabled="saving"
						>
							Save user overrides
						</button>
					</div>
				</form>
			</section>
		</div>
	</div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({
	isMaster: Boolean,
	tenants: { type: Array, default: () => [] },
	tenant: { type: Object, default: null },
	role: { type: String, default: 'tenant_user' },
	roles: { type: Array, default: () => [] },
	tenantRules: { type: Array, default: () => [] },
	users: { type: Array, default: () => [] },
	selectedUser: { type: Object, default: null },
	userRules: { type: Array, default: () => [] },
	tab: { type: String, default: 'tenant' },
});

const tab = ref(props.tab || 'tenant');
const tenantId = ref(props.tenant?.id ? String(props.tenant.id) : '');
const role = ref(props.role || 'tenant_user');
const userId = ref(props.selectedUser?.id ? String(props.selectedUser.id) : '');
const saving = ref(false);
const tenantForm = reactive({});
const userForm = reactive({});

function groupRules(rules) {
	const groups = [];
	const index = {};
	for (const rule of rules) {
		if (!index[rule.group]) {
			index[rule.group] = { name: rule.group, rules: [] };
			groups.push(index[rule.group]);
		}
		index[rule.group].rules.push(rule);
	}
	return groups;
}

const groupedTenantRules = computed(() => groupRules(props.tenantRules));
const groupedUserRules = computed(() => groupRules(props.userRules));

function syncForms() {
	for (const key of Object.keys(tenantForm)) {
		delete tenantForm[key];
	}
	for (const rule of props.tenantRules) {
		tenantForm[rule.key] = Boolean(rule.enabled);
	}

	for (const key of Object.keys(userForm)) {
		delete userForm[key];
	}
	for (const rule of props.userRules) {
		if (rule.override === true) userForm[rule.key] = 'on';
		else if (rule.override === false) userForm[rule.key] = 'off';
		else userForm[rule.key] = 'inherit';
	}
}

watch(() => [props.tenantRules, props.userRules], syncForms, { immediate: true, deep: true });

function query(extra = {}) {
	return {
		tenant_id: props.isMaster ? tenantId.value || undefined : undefined,
		role: role.value,
		user_id: userId.value || undefined,
		tab: tab.value,
		...extra,
	};
}

function reload() {
	router.get(route('admin.access-rules.index'), query(), { preserveState: false, preserveScroll: true });
}

function changeRole(slug) {
	role.value = slug;
	reload();
}

function saveTenant() {
	saving.value = true;
	router.put(
		route('admin.access-rules.tenant'),
		{
			tenant_id: props.isMaster ? Number(tenantId.value) : undefined,
			role: role.value,
			rules: { ...tenantForm },
		},
		{
			preserveScroll: true,
			onFinish: () => {
				saving.value = false;
			},
		}
	);
}

function saveUser() {
	const rules = {};
	for (const rule of props.userRules) {
		if (!rule.user_overridable || rule.locked) continue;
		const value = userForm[rule.key];
		rules[rule.key] = value === 'inherit' ? null : value === 'on';
	}

	saving.value = true;
	router.put(
		route('admin.access-rules.user'),
		{
			tenant_id: props.isMaster ? Number(tenantId.value) : undefined,
			user_id: Number(userId.value),
			rules,
		},
		{
			preserveScroll: true,
			onFinish: () => {
				saving.value = false;
			},
		}
	);
}
</script>
