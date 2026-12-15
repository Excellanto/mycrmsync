<template>
	<div>
		<div class="mb-4">
			<h1 class="text-xl font-semibold">Contact Category</h1>
			<p v-if="tenant" class="mt-1 text-sm text-gray-500">{{ tenant.company_name }}</p>
		</div>

		<div
			v-if="page.props.flash?.success"
			class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
		>
			{{ page.props.flash.success }}
		</div>
		<div
			v-if="page.props.flash?.error"
			class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
		>
			{{ page.props.flash.error }}
		</div>

		<div v-if="!tenant" class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-600 shadow-sm">
			No SalesCaller company is configured.
		</div>

		<template v-else>
			<div class="mb-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
				<div class="grid grid-cols-1 gap-4 md:grid-cols-2">
					<div v-if="isMaster && tenants?.length">
						<label class="mb-1 block text-sm font-medium text-gray-700">Company</label>
						<select
							class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
							:value="String(tenant.id)"
							@change="changeTenant"
						>
							<option v-for="company in tenants" :key="company.id" :value="String(company.id)">
								{{ company.company_name }}
							</option>
						</select>
					</div>
					<div v-if="canCreate">
						<label class="mb-1 block text-sm font-medium text-gray-700">New category</label>
						<form class="flex gap-2" @submit.prevent="createCategory">
							<input
								v-model="newName"
								type="text"
								maxlength="100"
								placeholder="Category name"
								class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
							/>
							<button
								type="submit"
								class="shrink-0 rounded-lg bg-primary-600 px-4 py-2 text-sm text-white hover:bg-primary-700 disabled:opacity-60"
								:disabled="createForm.processing"
							>
								Add
							</button>
						</form>
						<p v-if="createForm.errors.name" class="mt-1 text-sm text-red-600">{{ createForm.errors.name }}</p>
					</div>
				</div>
				<p class="mt-4 text-sm text-gray-500">
					Categories are saved for this company and can be assigned on each contact. Renaming a category updates every contact that uses it.
				</p>
			</div>

			<div class="mb-3">
				<input
					v-model="search"
					type="text"
					placeholder="Search categories..."
					class="w-full max-w-sm rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
				/>
			</div>

			<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50">
						<tr>
							<th class="px-4 py-3 text-left font-medium text-gray-700">Category</th>
							<th class="px-4 py-3 text-left font-medium text-gray-700">Contacts</th>
							<th class="px-4 py-3 text-right font-medium text-gray-700">Actions</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<tr v-if="!filteredCategories.length">
							<td class="px-4 py-6 text-gray-500" colspan="3">No categories yet.</td>
						</tr>
						<tr v-for="category in filteredCategories" :key="category.id">
							<td class="px-4 py-3 font-medium text-gray-800">{{ category.name }}</td>
							<td class="px-4 py-3 text-gray-600">{{ category.contacts }}</td>
							<td class="px-4 py-3 text-right">
								<div class="flex justify-end gap-2">
									<button
										v-if="canUpdate"
										type="button"
										class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50"
										@click="startEdit(category)"
									>
										Edit
									</button>
									<button
										v-if="canDelete"
										type="button"
										class="rounded-lg border border-red-200 px-3 py-1.5 text-red-700 hover:bg-red-50"
										:disabled="deleteForm.processing"
										@click="removeCategory(category)"
									>
										Remove
									</button>
								</div>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<PDialog v-model:visible="editOpen" modal header="Edit category" :style="{ width: '28rem' }">
				<form class="space-y-4" @submit.prevent="saveEdit">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700" for="category-name">Name</label>
						<input
							id="category-name"
							v-model="editingName"
							type="text"
							maxlength="100"
							class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
						/>
						<p v-if="updateForm.errors.name" class="mt-1 text-sm text-red-600">{{ updateForm.errors.name }}</p>
					</div>
					<div class="flex justify-end gap-2 pt-1">
						<button type="button" class="rounded-lg bg-gray-200 px-4 py-2 text-sm" @click="editOpen = false">
							Cancel
						</button>
						<button
							type="submit"
							class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white disabled:opacity-60"
							:disabled="updateForm.processing"
						>
							Save
						</button>
					</div>
				</form>
			</PDialog>
		</template>
	</div>
</template>

<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();
const isMaster = computed(() => page.props.auth?.user?.is_master || false);

const props = defineProps({
	categories: { type: Array, default: () => [] },
	tenant: { type: Object, default: null },
	tenants: { type: Array, default: null },
	canCreate: Boolean,
	canUpdate: Boolean,
	canDelete: Boolean,
});

const search = ref('');
const newName = ref('');
const editOpen = ref(false);
const editingCategory = ref(null);
const editingName = ref('');

const createForm = useForm({ name: '', tenant_id: '' });
const updateForm = useForm({ id: '', name: '', tenant_id: '' });
const deleteForm = useForm({ id: '', tenant_id: '' });

const filteredCategories = computed(() => {
	const query = search.value.trim().toLowerCase();
	if (!query) return props.categories;
	return props.categories.filter((category) => String(category.name).toLowerCase().includes(query));
});

function changeTenant(event) {
	router.get('/admin/contact-categories', { tenant_id: event.target.value }, { preserveState: false });
}

function createCategory() {
	createForm.name = newName.value;
	createForm.tenant_id = props.tenant?.id || '';
	createForm.post('/admin/contact-categories', {
		preserveScroll: true,
		onSuccess: () => {
			newName.value = '';
			createForm.reset('name');
		},
	});
}

function startEdit(category) {
	editingCategory.value = category;
	editingName.value = category.name;
	updateForm.clearErrors();
	editOpen.value = true;
}

function saveEdit() {
	if (!editingCategory.value) return;
	updateForm.id = editingCategory.value.id;
	updateForm.name = editingName.value;
	updateForm.tenant_id = props.tenant?.id || '';
	updateForm.put('/admin/contact-categories', {
		preserveScroll: true,
		onSuccess: () => {
			editOpen.value = false;
		},
	});
}

function removeCategory(category) {
	const detail = category.contacts
		? `Remove "${category.name}"? It will be cleared from ${category.contacts} contact(s).`
		: `Remove "${category.name}"?`;
	if (!window.confirm(detail)) return;
	deleteForm.id = category.id;
	deleteForm.tenant_id = props.tenant?.id || '';
	deleteForm.delete('/admin/contact-categories', { preserveScroll: true });
}
</script>
