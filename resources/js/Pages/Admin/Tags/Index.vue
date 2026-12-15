<template>
	<div>
		<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
			<div>
				<h1 class="text-xl font-semibold">Tag Management</h1>
				<p v-if="tenant" class="mt-1 text-sm text-gray-500">
					{{ tenant.company_name }} · {{ tenant.integration_label }}
				</p>
			</div>
		</div>

		<div
			v-if="page.props.flash?.success"
			class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
		>
			{{ page.props.flash.success }}
		</div>
		<div
			v-if="page.props.flash?.error || loadError"
			class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
		>
			{{ page.props.flash?.error || loadError }}
		</div>

		<div v-if="!tenant" class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-600 shadow-sm">
			No SalesCaller, Zoho, or GoHighLevel tenant is configured.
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
								{{ company.company_name }} ({{ company.integration_label }})
							</option>
						</select>
					</div>
					<div v-if="canCreate">
						<label class="mb-1 block text-sm font-medium text-gray-700">New tag</label>
						<form class="flex gap-2" @submit.prevent="createTag">
							<input
								v-model="newName"
								type="text"
								maxlength="100"
								placeholder="Tag name"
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
				<p class="mt-4 text-sm text-gray-500">{{ scopeNote }}</p>
			</div>

			<div class="mb-3">
				<input
					v-model="search"
					type="text"
					placeholder="Search tags..."
					class="w-full max-w-sm rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
				/>
			</div>

			<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50">
						<tr>
							<th class="px-4 py-3 text-left font-medium text-gray-700">Tag</th>
							<th v-if="showsContactCount" class="px-4 py-3 text-left font-medium text-gray-700">Contacts</th>
							<th class="px-4 py-3 text-right font-medium text-gray-700">Actions</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<tr v-if="!filteredTags.length">
							<td class="px-4 py-6 text-gray-500" :colspan="showsContactCount ? 3 : 2">No tags yet.</td>
						</tr>
						<tr v-for="tag in filteredTags" :key="tag.id">
							<td class="px-4 py-3">
								<TagChip :label="tag.name" :color="tag.color" />
							</td>
							<td v-if="showsContactCount" class="px-4 py-3 text-gray-600">{{ tag.contacts }}</td>
							<td class="px-4 py-3 text-right">
								<div class="flex justify-end gap-2">
									<button
										v-if="canUpdate"
										type="button"
										class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50"
										@click="startEdit(tag)"
									>
										Edit
									</button>
									<button
										v-if="canDelete"
										type="button"
										class="rounded-lg border border-red-200 px-3 py-1.5 text-red-700 hover:bg-red-50"
										:disabled="deleteForm.processing"
										@click="removeTag(tag)"
									>
										Remove
									</button>
								</div>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<PDialog v-model:visible="editOpen" modal header="Edit tag" :style="{ width: '28rem' }">
				<form class="space-y-4" @submit.prevent="saveEdit">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700" for="tag-name">Name</label>
						<input
							id="tag-name"
							v-model="editingName"
							type="text"
							maxlength="100"
							class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
						/>
						<p v-if="updateForm.errors.name" class="mt-1 text-sm text-red-600">{{ updateForm.errors.name }}</p>
					</div>
					<div>
						<div class="mb-2 flex items-center justify-between gap-3">
							<label class="text-sm font-medium text-gray-700">Color</label>
							<TagChip :label="editingName.trim() || 'Tag'" :color="editingColor" />
						</div>
						<div class="flex flex-wrap gap-2">
							<button
								type="button"
								class="rounded-full border px-3 py-1 text-xs font-medium"
								:class="editingColor ? '' : 'ring-2 ring-gray-900 ring-offset-2'"
								:style="tagChipStyle('')"
								@click="editingColor = ''"
							>
								Default
							</button>
							<button
								v-for="swatch in TAG_COLOR_PRESETS"
								:key="swatch"
								type="button"
								class="h-7 w-7 rounded-full border"
								:class="editingColor === swatch ? 'ring-2 ring-gray-900 ring-offset-2' : ''"
								:style="{ backgroundColor: swatch, borderColor: 'rgba(15, 23, 42, 0.15)' }"
								:aria-label="swatch"
								@click="editingColor = swatch"
							/>
						</div>
						<label class="mt-3 flex items-center gap-2 text-sm text-gray-600">
							<input
								type="color"
								class="h-9 w-12 cursor-pointer rounded border border-gray-300 bg-white p-1"
								:value="editingColor || '#64748b'"
								@input="editingColor = normalizeHex($event.target.value)"
							/>
							Custom color
						</label>
						<p class="mt-2 text-xs text-gray-500">
							The label color follows the background so the tag stays easy to read.
						</p>
						<p v-if="updateForm.errors.color" class="mt-1 text-sm text-red-600">{{ updateForm.errors.color }}</p>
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
import TagChip from '@/Components/TagChip.vue';
import { TAG_COLOR_PRESETS, normalizeHex, tagChipStyle } from '@/utils/tagColor';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();
const isMaster = computed(() => page.props.auth?.user?.is_master || false);

const props = defineProps({
	tags: { type: Array, default: () => [] },
	tenant: { type: Object, default: null },
	tenants: { type: Array, default: null },
	loadError: { type: String, default: null },
	canCreate: Boolean,
	canUpdate: Boolean,
	canDelete: Boolean,
});

const search = ref('');
const newName = ref('');
const editOpen = ref(false);
const editingTag = ref(null);
const editingName = ref('');
const editingColor = ref('');

const createForm = useForm({ name: '', tenant_id: '' });
const updateForm = useForm({ id: '', name: '', color: '', tenant_id: '' });
const deleteForm = useForm({ id: '', tenant_id: '' });

const showsContactCount = computed(() => props.tenant?.integration_slug === 'mycrmsync');

const scopeNote = computed(() => {
	if (props.tenant?.integration_slug === 'mycrmsync') {
		return 'Editing or removing a tag updates every contact on this company that uses it.';
	}
	if (props.tenant?.integration_slug === 'zoho') {
		return 'Tags are saved in Zoho. Editing a name or removing a tag updates it across Zoho contacts. Colors are saved here.';
	}
	return 'Tags are saved in GoHighLevel. Editing a name or removing a tag updates it across that location. Colors are saved here.';
});

const filteredTags = computed(() => {
	const query = search.value.trim().toLowerCase();
	if (!query) return props.tags;
	return props.tags.filter((tag) => String(tag.name).toLowerCase().includes(query));
});

function changeTenant(event) {
	router.get('/admin/tags', { tenant_id: event.target.value }, { preserveState: false });
}

function createTag() {
	createForm.name = newName.value;
	createForm.tenant_id = props.tenant?.id || '';
	createForm.post('/admin/tags', {
		preserveScroll: true,
		onSuccess: () => {
			newName.value = '';
			createForm.reset('name');
		},
	});
}

function startEdit(tag) {
	editingTag.value = tag;
	editingName.value = tag.name;
	editingColor.value = normalizeHex(tag.color);
	updateForm.clearErrors();
	editOpen.value = true;
}

function saveEdit() {
	if (!editingTag.value) return;
	updateForm.id = editingTag.value.id;
	updateForm.name = editingName.value;
	updateForm.color = normalizeHex(editingColor.value);
	updateForm.tenant_id = props.tenant?.id || '';
	updateForm.put('/admin/tags', {
		preserveScroll: true,
		onSuccess: () => {
			editOpen.value = false;
		},
	});
}

function removeTag(tag) {
	const detail = showsContactCount.value
		? `Remove "${tag.name}" from this company and from ${tag.contacts} contact(s)?`
		: `Remove "${tag.name}" from ${props.tenant.integration_label}?`;
	if (!window.confirm(detail)) return;
	deleteForm.id = tag.id;
	deleteForm.tenant_id = props.tenant?.id || '';
	deleteForm.delete('/admin/tags', { preserveScroll: true });
}
</script>
