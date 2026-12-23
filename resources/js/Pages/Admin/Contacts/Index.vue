<template>
	<div>
		<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
			<h1 class="text-xl font-semibold">Contacts</h1>
			<div v-if="canCreate || canImport" class="flex flex-wrap items-center gap-2">
				<a
					v-if="canImport"
					:href="route('admin.contacts.import.sample')"
					download="contacts-import-sample.csv"
					class="text-sm text-primary-700 underline decoration-primary-300 underline-offset-2 hover:text-primary-900 hover:decoration-primary-600"
				>
					Download sample file
				</a>
				<button
					v-if="canImport"
					type="button"
					class="inline-flex items-center gap-2 rounded-lg border border-primary-600 px-4 py-2 text-sm text-primary-700 hover:bg-primary-50 disabled:opacity-60"
					:disabled="importPreviewLoading"
					@click="triggerImportFilePicker"
				>
					<svg
						v-if="importPreviewLoading"
						class="h-4 w-4 animate-spin"
						fill="none"
						viewBox="0 0 24 24"
						aria-hidden="true"
					>
						<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
						<path
							class="opacity-75"
							fill="currentColor"
							d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
						/>
					</svg>
					{{ importPreviewLoading ? 'Reading file…' : 'Import CSV / Excel' }}
				</button>
				<button
					v-if="canCreate"
					type="button"
					class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white hover:bg-primary-700"
					@click="openCreateModal"
				>
					Add Contact
				</button>
				<input
					v-if="canImport"
					ref="importFileInput"
					type="file"
					accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
					class="hidden"
					@change="onImportFileSelected"
				/>
			</div>
		</div>

		<div class="mb-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
				<div v-if="isMaster && tenants?.length">
					<label class="mb-1 block text-sm font-medium text-gray-700">Company</label>
					<AutoComplete
						v-model="tenantSelection"
						:suggestions="filteredTenants"
						option-label="company_name"
						placeholder="Select company..."
						class="w-full"
						dropdown
						force-selection
						@complete="searchTenants"
						@item-select="onTenantSelected"
					/>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Search</label>
					<PInputText v-model="filters.search" type="text" placeholder="Name, email, phone..." class="w-full" />
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Assigned user</label>
					<select
						v-model="filters.assigned_to"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					>
						<option value="">All users</option>
						<option value="unassigned">Unassigned</option>
						<option v-for="user in users" :key="user.id" :value="String(user.id)">
							{{ user.name }}
						</option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Category</label>
					<select
						v-model="filters.category_id"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					>
						<option value="">All categories</option>
						<option v-for="category in categories" :key="category.id" :value="String(category.id)">
							{{ category.name }}
						</option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Tags</label>
					<PMultiSelect
						v-model="filters.tag"
						:options="tags"
						option-label="name"
						option-value="name"
						placeholder="All tags"
						filter
						filter-placeholder="Search tags"
						display="chip"
						:max-selected-labels="3"
						append-to="body"
						class="w-full"
					/>
				</div>

				<div class="flex items-end gap-2">
					<button
						type="button"
						class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white hover:bg-primary-700"
						@click="applyFilters"
					>
						Apply filters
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

		<div class="mb-3 flex flex-wrap items-center justify-end gap-3">
			<PMultiSelect
				v-model="visibleColumnKeys"
				:options="toggleableColumns"
				option-label="header"
				option-value="key"
				placeholder="Columns"
				selected-items-label="{0} columns"
				:max-selected-labels="0"
				filter
				filter-placeholder="Search columns"
				append-to="body"
				class="w-56"
				@update:model-value="persistVisibleColumns"
			/>
			<Pagination :links="contacts.links" />
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<PDataTable
				:value="contacts.data"
				data-key="id"
				striped-rows
				lazy
				:sort-field="filters.sort_by"
				:sort-order="tableSortOrder"
				table-style="min-width: 60rem"
				@sort="onSort"
				@row-click="onRowClick"
				row-hover
				class="cursor-pointer"
			>
				<PColumn header="Name" field="name" sortable style="width: 180px">
					<template #body="{ data }">
						<button
							type="button"
							class="text-left text-sm font-medium text-primary-600 hover:text-primary-800 hover:underline"
							@click.stop="openNotesDrawer(data)"
						>
							{{ data.name || 'Unnamed contact' }}
						</button>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('category')" header="Category" field="category" sortable style="width: 160px">
					<template #body="{ data }">
						<span class="text-sm">{{ data.categoryName || '—' }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('company')" header="Company" field="company" sortable style="width: 200px">
					<template #body="{ data }">
						<span class="text-sm">{{ data.companyName || '—' }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('email')" header="Email" field="email" sortable style="width: 200px">
					<template #body="{ data }">
						<span class="text-sm">{{ data.email || '—' }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('phone')" header="Phone" field="phone" sortable style="width: 140px">
					<template #body="{ data }">
						<span class="text-sm">{{ data.phone || '—' }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('phone2')" header="Phone 2" field="phone_2" sortable style="width: 140px">
					<template #body="{ data }">
						<span class="text-sm">{{ data.phone2 || '—' }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('city')" header="City" field="city" sortable style="width: 140px">
					<template #body="{ data }">
						<span class="text-sm">{{ data.city || '—' }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('assigned')" header="Assigned to" field="assigned_to" sortable style="width: 140px">
					<template #body="{ data }">
						<span class="text-sm">{{ assignedUserName(data.assignedTo) }}</span>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('tags')" header="Tags" field="tags" sortable style="width: 180px">
					<template #body="{ data }">
						<div class="flex flex-wrap gap-1">
							<TagChip
								v-for="tag in data.tags || []"
								:key="tag"
								:label="tag"
								:color="tagColorByName[tag]"
							/>
							<span v-if="!(data.tags || []).length" class="text-sm text-gray-400">—</span>
						</div>
					</template>
				</PColumn>

				<PColumn v-if="isColumnVisible('added')" header="Added" field="date_added" sortable style="width: 210px">
					<template #body="{ data }">
						<span class="text-sm whitespace-nowrap">{{ formatAddedDate(data.dateAdded) }}</span>
					</template>
				</PColumn>

				<PColumn header="Actions" style="width: 120px">
					<template #body="{ data }">
						<div class="flex items-center gap-2" @click.stop>
							<button
								v-if="data.canUpdate"
								type="button"
								class="rounded p-1 text-gray-500 hover:bg-gray-100 hover:text-primary-600"
								title="Edit contact"
								@click="openEditModal(data)"
							>
								<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
									<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
								</svg>
							</button>
							<button
								type="button"
								class="rounded p-1 text-gray-500 hover:bg-gray-100 hover:text-amber-600"
								title="View notes"
								@click="openNotesDrawer(data)"
							>
								<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
									<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" />
								</svg>
							</button>
							<button
								v-if="data.canDelete"
								type="button"
								class="rounded p-1 text-gray-500 hover:bg-gray-100 hover:text-red-600"
								title="Delete contact"
								@click="confirmDelete(data)"
							>
								<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
									<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
								</svg>
							</button>
						</div>
					</template>
				</PColumn>
			</PDataTable>
		</div>

		<div class="mt-3 flex justify-end">
			<Pagination :links="contacts.links" />
		</div>

		<PDialog
			v-model:visible="contactModalVisible"
			:header="contactModalMode === 'create' ? 'Add Contact' : 'Edit Contact'"
			modal
			:style="{ width: '36rem' }"
		>
			<form class="space-y-4" @submit.prevent="submitContactForm">
				<div class="grid grid-cols-2 gap-3">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">First name</label>
						<PInputText v-model="contactForm.first_name" class="w-full" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">Last name</label>
						<PInputText v-model="contactForm.last_name" class="w-full" />
					</div>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Email</label>
					<PInputText v-model="contactForm.email" type="email" class="w-full" />
				</div>
				<div class="grid grid-cols-2 gap-3">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">Phone</label>
						<PInputText v-model="contactForm.phone" class="w-full" />
						<p v-if="formError('phone')" class="mt-1 text-sm text-red-600">{{ formError('phone') }}</p>
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">Phone 2</label>
						<PInputText v-model="contactForm.phone_2" class="w-full" />
						<p v-if="formError('phone_2')" class="mt-1 text-sm text-red-600">{{ formError('phone_2') }}</p>
					</div>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Company</label>
					<PInputText v-model="contactForm.company_name" class="w-full" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Address</label>
					<PInputText v-model="contactForm.address" class="w-full" />
				</div>
				<div class="grid grid-cols-2 gap-3">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">City</label>
						<PInputText v-model="contactForm.city" class="w-full" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">Pincode</label>
						<PInputText v-model="contactForm.postal_code" class="w-full" />
					</div>
				</div>
				<div class="grid grid-cols-2 gap-3">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">State</label>
						<PInputText v-model="contactForm.state" class="w-full" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700">Country</label>
						<PInputText v-model="contactForm.country" class="w-full" />
					</div>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Assigned to</label>
					<select
						v-model="contactForm.assigned_to"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					>
						<option value="">Unassigned</option>
						<option v-for="user in users" :key="user.id" :value="String(user.id)">
							{{ user.name }}
						</option>
					</select>
					<label class="mt-3 flex items-center gap-2 text-sm text-gray-700">
						<input
							v-model="contactForm.view_only"
							type="checkbox"
							class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
							:disabled="!contactForm.assigned_to"
						/>
						View only by user
					</label>
					<p v-if="formError('view_only') || formError('assigned_to')" class="mt-1 text-sm text-red-600">
						{{ formError('view_only') || formError('assigned_to') }}
					</p>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Category</label>
					<select
						v-model="contactForm.contact_category_id"
						class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500"
					>
						<option value="">No category</option>
						<option v-for="category in categories" :key="category.id" :value="String(category.id)">
							{{ category.name }}
						</option>
					</select>
					<p v-if="formError('contact_category_id')" class="mt-1 text-sm text-red-600">
						{{ formError('contact_category_id') }}
					</p>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Tags</label>
					<PMultiSelect
						v-model="contactForm.tags"
						:options="contactTagOptions"
						option-label="name"
						option-value="name"
						placeholder="Select tags"
						filter
						filter-placeholder="Search tags"
						display="chip"
						:show-toggle-all="false"
						append-to="body"
						class="w-full"
						@filter="onContactTagFilter"
						@hide="tagFilterQuery = ''"
					>
						<template #chip="{ value, removeCallback }">
							<span class="inline-flex max-w-full items-center gap-1">
								<TagChip :label="value" :color="tagColorByName[value]" />
								<button
									type="button"
									class="rounded p-0.5 text-gray-500 hover:bg-gray-100 hover:text-gray-800"
									:aria-label="`Remove ${value}`"
									@click.stop="removeCallback($event)"
								>
									<svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
										<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
									</svg>
								</button>
							</span>
						</template>
						<template #option="{ option }">
							<TagChip :label="option.name" :color="option.color" />
						</template>
						<template #emptyfilter>
							<span class="text-sm text-gray-500">No matching tags</span>
						</template>
						<template #footer>
							<div v-if="canAddTypedTag" class="border-t border-gray-200 p-2">
								<button
									type="button"
									class="w-full rounded-lg px-3 py-2 text-left text-sm text-primary-700 hover:bg-primary-50"
									@click="addTypedContactTag"
								>
									Add “{{ tagFilterQuery }}”
								</button>
							</div>
						</template>
					</PMultiSelect>
					<p v-if="formError('tags')" class="mt-1 text-sm text-red-600">
						{{ formError('tags') }}
					</p>
				</div>
				<div class="flex justify-end gap-2 pt-2">
					<button type="button" class="rounded-lg bg-gray-200 px-4 py-2 text-sm" @click="contactModalVisible = false">
						Cancel
					</button>
					<button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white" :disabled="contactForm.processing">
						Save
					</button>
				</div>
			</form>
		</PDialog>

		<PDialog
			v-model:visible="importModalVisible"
			header="Import contacts"
			modal
			:style="{ width: '56rem' }"
			:closable="!importProcessing"
			:close-on-escape="!importProcessing"
			:dismissable-mask="!importProcessing"
			@hide="resetImportModal"
		>
			<div class="relative space-y-4" :class="importProcessing ? 'min-h-[16rem]' : ''">
				<div
					v-if="importProcessing"
					class="absolute inset-0 z-10 flex flex-col items-center justify-center rounded-lg bg-white/90"
				>
					<svg class="h-10 w-10 animate-spin text-primary-600" fill="none" viewBox="0 0 24 24" aria-hidden="true">
						<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
						<path
							class="opacity-75"
							fill="currentColor"
							d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
						/>
					</svg>
					<p class="mt-3 text-sm font-medium text-gray-800">
						{{ importPreviewLoading ? 'Reading file and preparing preview…' : 'Importing contacts…' }}
					</p>
					<p class="mt-1 text-xs text-gray-500">Please wait, this may take a moment.</p>
				</div>

				<div v-if="importFileName" class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
					<span class="font-medium">File:</span> {{ importFileName }}
					<span class="ml-3 text-gray-500">{{ importRows.length }} row(s) found</span>
				</div>

				<div v-if="importPreviewError" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
					{{ importPreviewError }}
				</div>

				<div v-if="importRows.length" class="overflow-hidden rounded-lg border border-gray-200">
					<div class="max-h-[28rem] overflow-auto">
						<table class="min-w-full divide-y divide-gray-200 text-sm">
							<thead class="sticky top-0 bg-gray-50">
								<tr>
									<th class="w-10 px-3 py-2 text-left">
										<input
											type="checkbox"
											class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
											:checked="allImportRowsSelected"
											:indeterminate.prop="someImportRowsSelected && !allImportRowsSelected"
											@change="toggleSelectAllImportRows"
										/>
									</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Name</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Email</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Phone</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Phone 2</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Company</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Tags</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Assigned to</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Notes</th>
									<th class="px-3 py-2 text-left font-medium text-gray-700">Status</th>
								</tr>
							</thead>
							<tbody class="divide-y divide-gray-100 bg-white">
								<tr
									v-for="row in importRows"
									:key="row.index"
									:class="row.importable ? '' : 'bg-red-50/60'"
								>
									<td class="px-3 py-2 align-top">
										<input
											type="checkbox"
											class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
											:checked="selectedImportIndexes.has(row.index)"
											:disabled="!row.importable"
											@change="toggleImportRow(row.index)"
										/>
									</td>
									<td class="px-3 py-2 align-top">{{ row.name || '—' }}</td>
									<td class="px-3 py-2 align-top">{{ row.email || '—' }}</td>
									<td class="px-3 py-2 align-top">{{ row.phone || '—' }}</td>
									<td class="px-3 py-2 align-top">{{ row.phone_2 || '—' }}</td>
									<td class="px-3 py-2 align-top">{{ row.company_name || '—' }}</td>
									<td class="px-3 py-2 align-top">
										<div class="flex flex-wrap gap-1">
											<TagChip
												v-for="tag in row.tags || []"
												:key="tag"
												:label="tag"
												:color="tagColorByName[tag]"
											/>
											<span v-if="!(row.tags || []).length" class="text-gray-400">—</span>
										</div>
									</td>
									<td class="px-3 py-2 align-top">{{ row.assigned_to_email || '—' }}</td>
									<td class="max-w-xs px-3 py-2 align-top">
										<span class="line-clamp-2">{{ row.notes || '—' }}</span>
									</td>
									<td class="px-3 py-2 align-top">
										<span v-if="row.importable" class="text-green-700">Ready</span>
										<span v-else class="text-red-600">{{ (row.warnings || []).join(' ') }}</span>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>

				<div v-else-if="!importPreviewLoading && !importPreviewError" class="text-sm text-gray-500">
					Choose a CSV or Excel file to preview contacts before importing.
				</div>

				<div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-4">
					<div class="text-sm text-gray-600">
						<span v-if="selectedImportCount">{{ selectedImportCount }} selected</span>
						<span v-else>Select contacts to import</span>
					</div>
					<div class="flex gap-2">
						<button
							type="button"
							class="rounded-lg bg-gray-200 px-4 py-2 text-sm disabled:opacity-50"
							:disabled="importProcessing"
							@click="importModalVisible = false"
						>
							Cancel
						</button>
						<button
							type="button"
							class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm text-white disabled:opacity-50"
							:disabled="!selectedImportCount || importProcessing"
							@click="submitImport"
						>
							<svg
								v-if="importSubmitting"
								class="h-4 w-4 animate-spin"
								fill="none"
								viewBox="0 0 24 24"
								aria-hidden="true"
							>
								<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
								<path
									class="opacity-75"
									fill="currentColor"
									d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
								/>
							</svg>
							{{ importSubmitting ? 'Importing…' : `Import selected (${selectedImportCount})` }}
						</button>
					</div>
				</div>
			</div>
		</PDialog>

		<PDrawer v-model:visible="notesDrawerVisible" position="right" :style="{ width: '32rem' }" header="Contact Notes">
			<div v-if="activeContact" class="space-y-4">
				<div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
					<div class="flex items-start justify-between gap-3">
						<div class="min-w-0">
							<div class="text-base font-semibold text-gray-900">{{ activeContact.name || 'Contact' }}</div>
							<div v-if="activeContact.companyName" class="mt-0.5 truncate text-sm text-gray-600">
								{{ activeContact.companyName }}
							</div>
						</div>
						<span
							v-if="activeContact.viewOnly"
							class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
						>
							View only
						</span>
					</div>

					<dl class="mt-3 grid grid-cols-[6.25rem_minmax(0,1fr)] gap-x-3 gap-y-2 text-sm">
						<dt class="text-gray-500">Category</dt>
						<dd class="text-gray-800">{{ activeContact.categoryName || '—' }}</dd>

						<dt class="pt-0.5 text-gray-500">Tags</dt>
						<dd>
							<div class="flex flex-wrap gap-1">
								<TagChip
									v-for="tag in activeContact.tags || []"
									:key="tag"
									:label="tag"
									:color="tagColorByName[tag]"
								/>
								<span v-if="!(activeContact.tags || []).length" class="text-gray-400">—</span>
							</div>
						</dd>

						<template v-for="row in activeContactDetailRows" :key="row.label">
							<dt class="text-gray-500">{{ row.label }}</dt>
							<dd class="break-words text-gray-800">
								<a
									v-if="row.href"
									:href="row.href"
									class="text-primary-600 hover:underline"
									:target="row.external ? '_blank' : undefined"
									:rel="row.external ? 'noopener noreferrer' : undefined"
								>
									{{ row.value }}
								</a>
								<span v-else>{{ row.value }}</span>
							</dd>
						</template>
					</dl>
				</div>

				<div v-if="notesLoading" class="text-sm text-gray-500">Loading notes...</div>
				<div v-else-if="notesError" class="text-sm text-red-600">{{ notesError }}</div>
				<div v-else class="space-y-3">
					<div v-if="notes.length === 0 && contactMedia.length === 0 && contactTasks.length === 0" class="text-sm text-gray-500">No notes yet.</div>

					<div
						v-for="task in contactTasks"
						:key="task.id"
						class="rounded-lg border border-slate-200 bg-slate-50 p-3"
					>
						<div class="mb-1 flex items-start justify-between gap-2">
							<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">Task</span>
							<span class="text-xs text-gray-500">{{ taskStatusLabel(task.status) }}</span>
						</div>
						<div class="text-sm font-medium text-gray-900">{{ task.title }}</div>
						<p class="mt-2 text-xs text-gray-500">
							Assigned to {{ (task.assignee_names || []).join(', ') || task.user_name || '—' }}
						</p>
					</div>

					<div
						v-if="contactMedia.length"
						class="rounded-lg border border-blue-100 bg-blue-50/60 p-3 space-y-3"
					>
						<div class="text-xs font-semibold uppercase tracking-wide text-blue-900">Voice notes & media</div>
						<div
							v-for="att in contactMedia"
							:key="att.id"
							class="rounded-md border border-blue-100 bg-white p-3 space-y-2"
						>
							<div class="flex items-center justify-between gap-2 text-xs text-gray-500">
								<span class="truncate font-medium text-gray-700">{{ att.file_name || att.filetype || 'Attachment' }}</span>
								<span v-if="att.duration_sec != null">{{ formatDurationSec(att.duration_sec) }}</span>
							</div>
							<audio
								v-if="att.is_audio && attachmentUrl(att)"
								controls
								class="w-full"
								:src="attachmentUrl(att)"
								preload="metadata"
							/>
							<a
								v-else-if="attachmentUrl(att)"
								:href="attachmentUrl(att)"
								target="_blank"
								rel="noopener noreferrer"
								class="text-sm font-medium text-primary-600 hover:text-primary-800"
							>
								Open {{ att.filetype || 'file' }}
							</a>
							<p v-if="att.summary" class="whitespace-pre-wrap text-sm text-gray-700">{{ att.summary }}</p>
						</div>
					</div>

					<div
						v-for="note in notes"
						:key="note.id"
						class="rounded-lg border border-gray-200 p-3"
					>
						<div class="mb-1 flex items-start justify-between gap-2">
							<div class="text-xs text-gray-500">
								{{ note.user_name }} · {{ formatDate(note.dateAdded) }}
							</div>
							<div v-if="canManageNote(note)" class="flex gap-1">
								<button type="button" class="text-xs text-primary-600 hover:underline" @click="startEditNote(note)">
									Edit
								</button>
								<button type="button" class="text-xs text-red-600 hover:underline" @click="deleteNote(note)">
									Delete
								</button>
							</div>
						</div>
						<div v-if="editingNoteId === note.id" class="space-y-2">
							<textarea v-model="noteEditBody" rows="4" class="w-full rounded-lg border-gray-300 text-sm" />
							<label class="flex items-center gap-2 text-sm text-gray-700">
								<input v-model="noteEditReminderEnabled" type="checkbox" class="rounded border-gray-300 text-primary-600" />
								Set a reminder
							</label>
							<input
								v-if="noteEditReminderEnabled"
								v-model="noteEditReminderAt"
								type="datetime-local"
								class="w-full rounded-lg border-gray-300 text-sm"
							/>
							<div class="flex gap-2">
								<button type="button" class="rounded bg-primary-600 px-2 py-1 text-xs text-white" @click="saveNoteEdit(note)">
									Save
								</button>
								<button type="button" class="rounded bg-gray-200 px-2 py-1 text-xs" @click="cancelNoteEdit">
									Cancel
								</button>
							</div>
						</div>
						<template v-else>
							<div class="whitespace-pre-wrap text-sm text-gray-800">{{ note.body }}</div>
							<div v-if="note.reminder?.remind_at" class="mt-2 text-xs" :class="isReminderOverdue(note.reminder) ? 'text-red-600' : 'text-amber-700'">
								Reminder · {{ formatDate(note.reminder.remind_at) }}
							</div>
							<div v-if="note.attachments?.length" class="mt-3 space-y-2 border-t border-gray-100 pt-3">
								<div
									v-for="att in note.attachments"
									:key="att.id || attachmentUrl(att)"
									class="space-y-1"
								>
									<div class="text-xs text-gray-500">{{ att.file_name || att.filetype || 'Attachment' }}</div>
									<audio
										v-if="att.is_audio && attachmentUrl(att)"
										controls
										class="w-full"
										:src="attachmentUrl(att)"
										preload="metadata"
									/>
									<a
										v-else-if="attachmentUrl(att)"
										:href="attachmentUrl(att)"
										target="_blank"
										rel="noopener noreferrer"
										class="text-sm font-medium text-primary-600 hover:text-primary-800"
									>
										Open {{ att.filetype || 'file' }}
									</a>
								</div>
							</div>
						</template>
					</div>
				</div>

				<div v-if="canAddNotes" class="border-t border-gray-200 pt-4">
					<label class="mb-1 block text-sm font-medium text-gray-700">Add note</label>
					<textarea v-model="newNoteBody" rows="4" class="mb-2 w-full rounded-lg border-gray-300 text-sm" placeholder="Write a note..." />
					<label class="mb-2 flex items-center gap-2 text-sm text-gray-700">
						<input v-model="newNoteReminderEnabled" type="checkbox" class="rounded border-gray-300 text-primary-600" />
						Set a reminder
					</label>
					<input
						v-if="newNoteReminderEnabled"
						v-model="newNoteReminderAt"
						type="datetime-local"
						class="mb-2 w-full rounded-lg border-gray-300 text-sm"
					/>
					<button
						type="button"
						class="rounded-lg bg-primary-600 px-4 py-2 text-sm text-white disabled:opacity-50"
						:disabled="!newNoteBody.trim() || noteSaving"
						@click="addNote"
					>
						Save note
					</button>
				</div>
			</div>
		</PDrawer>
	</div>
</template>

<script setup>
import Pagination from '@/Components/Pagination.vue';
import TagChip from '@/Components/TagChip.vue';
import { axios } from '@/bootstrap';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AutoComplete from 'primevue/autocomplete';
import { computed, onMounted, reactive, ref, watch } from 'vue';

const page = usePage();
const isMaster = computed(() => page.props.auth?.user?.is_master || false);

const props = defineProps({
	contacts: Object,
	filters: Object,
	tenants: Array,
	users: Array,
	tags: Array,
	categories: { type: Array, default: () => [] },
	canCreate: Boolean,
	canImport: Boolean,
	canAddNotes: Boolean,
});

const currentUserId = computed(() => Number(page.props.auth?.user?.id || 0));
const canManageAllNotes = computed(() => page.props.auth?.access_rules?.['notes.manage_all'] === true);

function canManageNote(note) {
	if (canManageAllNotes.value) {
		return true;
	}

	return Number(note?.user_id || 0) === currentUserId.value && currentUserId.value > 0;
}

function selectedTagFilter(value) {
	if (Array.isArray(value)) {
		return value.map((tag) => String(tag).trim()).filter(Boolean);
	}

	if (typeof value === 'string' && value.trim() !== '') {
		return [value.trim()];
	}

	return [];
}

const tagColorByName = computed(() => {
	const map = Object.create(null);
	for (const tag of props.tags || []) {
		if (tag?.name) {
			map[tag.name] = tag.color || '';
		}
	}
	return map;
});

const CONTACTS_COLUMNS_STORAGE_KEY = 'admin.contacts.visibleColumns';

const toggleableColumns = [
	{ key: 'category', header: 'Category' },
	{ key: 'company', header: 'Company' },
	{ key: 'email', header: 'Email' },
	{ key: 'phone', header: 'Phone' },
	{ key: 'phone2', header: 'Phone 2' },
	{ key: 'city', header: 'City' },
	{ key: 'assigned', header: 'Assigned to' },
	{ key: 'tags', header: 'Tags' },
	{ key: 'added', header: 'Added' },
];

const defaultVisibleColumnKeys = toggleableColumns.map((column) => column.key);

function loadVisibleColumnKeys() {
	try {
		const raw = localStorage.getItem(CONTACTS_COLUMNS_STORAGE_KEY);
		if (!raw) return [...defaultVisibleColumnKeys];

		const parsed = JSON.parse(raw);
		if (!Array.isArray(parsed)) return [...defaultVisibleColumnKeys];

		const allowed = new Set(defaultVisibleColumnKeys);
		const selected = parsed.map(String).filter((key) => allowed.has(key));
		return selected.length ? selected : [...defaultVisibleColumnKeys];
	} catch {
		return [...defaultVisibleColumnKeys];
	}
}

const visibleColumnKeys = ref(loadVisibleColumnKeys());

function isColumnVisible(key) {
	return visibleColumnKeys.value.includes(key);
}

function persistVisibleColumns(keys) {
	try {
		localStorage.setItem(CONTACTS_COLUMNS_STORAGE_KEY, JSON.stringify(Array.isArray(keys) ? keys : []));
	} catch {
		// Ignore storage failures (private mode / quota).
	}
}

const SORTABLE_FIELDS = ['name', 'category', 'company', 'email', 'phone', 'phone_2', 'city', 'assigned_to', 'tags', 'date_added'];

function normalizeSortBy(value) {
	const field = String(value || '').trim();
	return SORTABLE_FIELDS.includes(field) ? field : 'date_added';
}

function defaultSortDir(sortBy) {
	return sortBy === 'date_added' ? 'desc' : 'asc';
}

function normalizeSortDir(value, sortBy) {
	const dir = String(value || '').trim().toLowerCase();
	return dir === 'asc' || dir === 'desc' ? dir : defaultSortDir(sortBy);
}

const initialSortBy = normalizeSortBy(props.filters?.sort_by);

const filters = reactive({
	tenant_id: props.filters?.tenant_id || '',
	search: props.filters?.search || '',
	assigned_to: props.filters?.assigned_to != null && props.filters?.assigned_to !== '' ? String(props.filters.assigned_to) : '',
	tag: selectedTagFilter(props.filters?.tag),
	category_id: props.filters?.category_id ? String(props.filters.category_id) : '',
	sort_by: initialSortBy,
	sort_dir: normalizeSortDir(props.filters?.sort_dir, initialSortBy),
});

const tableSortOrder = computed(() => (filters.sort_dir === 'asc' ? 1 : -1));

const filteredTenants = ref([]);
const tenantSelection = ref(null);

function syncTenantSelectionFromFilters() {
	if (!props.tenants?.length || !filters.tenant_id) {
		tenantSelection.value = props.tenants?.length === 1 ? props.tenants[0] : null;
		if (tenantSelection.value && !filters.tenant_id) {
			filters.tenant_id = String(tenantSelection.value.id);
		}
		return;
	}

	tenantSelection.value = props.tenants.find((tenant) => String(tenant.id) === String(filters.tenant_id)) || null;
}

syncTenantSelectionFromFilters();

onMounted(() => {
	filteredTenants.value = props.tenants || [];
});

watch(
	() => props.filters?.tenant_id,
	() => syncTenantSelectionFromFilters()
);

watch(
	() => [props.filters?.sort_by, props.filters?.sort_dir],
	() => {
		const sortBy = normalizeSortBy(props.filters?.sort_by);
		filters.sort_by = sortBy;
		filters.sort_dir = normalizeSortDir(props.filters?.sort_dir, sortBy);
	}
);

function searchTenants(event) {
	const query = (event.query || '').trim().toLowerCase();
	const source = props.tenants || [];

	if (!query) {
		filteredTenants.value = source;
		return;
	}

	filteredTenants.value = source.filter((tenant) => tenant.company_name.toLowerCase().includes(query));
}

function onTenantSelected(event) {
	filters.tenant_id = event.value?.id ? String(event.value.id) : '';
}

function applyFilters() {
	router.get('/admin/contacts', filters, { preserveState: true, preserveScroll: true });
}

function resetFilters() {
	filters.search = '';
	filters.assigned_to = '';
	filters.tag = [];
	filters.category_id = '';
	applyFilters();
}

function onSort(event) {
	const sortBy = normalizeSortBy(event.sortField);
	filters.sort_by = event.sortField ? sortBy : 'date_added';
	filters.sort_dir = event.sortOrder === 1 ? 'asc' : event.sortOrder === -1 ? 'desc' : defaultSortDir(filters.sort_by);
	applyFilters();
}

function assignedUserName(userId) {
	if (!userId) return '—';
	const match = props.users?.find((user) => String(user.id) === String(userId));
	return match?.name || userId;
}

function formatDate(value) {
	if (!value) return '—';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return value;
	return date.toLocaleString();
}

function formatAddedDate(value) {
	if (!value) return '—';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return value;

	const day = date.getDate();
	const suffix = day % 100 >= 11 && day % 100 <= 13
		? 'th'
		: { 1: 'st', 2: 'nd', 3: 'rd' }[day % 10] || 'th';
	const month = date.toLocaleString('en-GB', { month: 'long' });
	const hours = String(date.getHours()).padStart(2, '0');
	const minutes = String(date.getMinutes()).padStart(2, '0');

	return `${day}${suffix} ${month} ${date.getFullYear()} ${hours}:${minutes}`;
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

function isReminderOverdue(reminder) {
	if (!reminder?.remind_at) return false;
	const date = new Date(reminder.remind_at);
	return !Number.isNaN(date.getTime()) && date.getTime() < Date.now();
}

const contactModalVisible = ref(false);
const contactModalMode = ref('create');
const editingContactId = ref(null);

const contactForm = useForm({
	first_name: '',
	last_name: '',
	email: '',
	phone: '',
	phone_2: '',
	company_name: '',
	address: '',
	city: '',
	state: '',
	postal_code: '',
	country: '',
	assigned_to: '',
	view_only: false,
	contact_category_id: '',
	tags: [],
});

const extraTagNames = ref([]);
const tagFilterQuery = ref('');

const contactTagOptions = computed(() => {
	const options = new Map();

	for (const tag of props.tags || []) {
		const name = String(tag?.name || '').trim();
		if (name) {
			options.set(name, { name, color: tag.color || '' });
		}
	}

	for (const name of extraTagNames.value) {
		const label = String(name || '').trim();
		if (label && !options.has(label)) {
			options.set(label, { name: label, color: '' });
		}
	}

	for (const name of contactForm.tags || []) {
		const label = String(name || '').trim();
		if (label && !options.has(label)) {
			options.set(label, { name: label, color: tagColorByName.value[label] || '' });
		}
	}

	return [...options.values()].sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
});

const canAddTypedTag = computed(() => {
	const name = tagFilterQuery.value.trim();
	if (!name) {
		return false;
	}

	return !contactTagOptions.value.some((tag) => tag.name.toLowerCase() === name.toLowerCase());
});

function onContactTagFilter(event) {
	tagFilterQuery.value = String(event?.value || '').trim();
}

function addTypedContactTag() {
	const name = tagFilterQuery.value.trim();
	if (!name || !canAddTypedTag.value) {
		return;
	}

	extraTagNames.value = [...extraTagNames.value, name];
	contactForm.tags = [...(contactForm.tags || []), name];
	tagFilterQuery.value = '';
}

watch(
	() => contactForm.assigned_to,
	(assignedTo) => {
		if (!assignedTo) {
			contactForm.view_only = false;
		}
	},
);

function formError(field) {
	const value = contactForm.errors[field];
	if (Array.isArray(value)) {
		return value[0] || '';
	}
	return value || '';
}

function emptyContactForm() {
	contactForm.first_name = '';
	contactForm.last_name = '';
	contactForm.email = '';
	contactForm.phone = '';
	contactForm.phone_2 = '';
	contactForm.company_name = '';
	contactForm.address = '';
	contactForm.city = '';
	contactForm.state = '';
	contactForm.postal_code = '';
	contactForm.country = '';
	contactForm.assigned_to = '';
	contactForm.view_only = false;
	contactForm.contact_category_id = '';
	contactForm.tags = [];
	extraTagNames.value = [];
	tagFilterQuery.value = '';
}

function openCreateModal() {
	contactModalMode.value = 'create';
	editingContactId.value = null;
	emptyContactForm();
	contactModalVisible.value = true;
}

function openEditModal(contact) {
	if (!contact?.canUpdate) {
		return;
	}

	contactModalMode.value = 'edit';
	editingContactId.value = contact.id;
	contactForm.first_name = contact.firstName || '';
	contactForm.last_name = contact.lastName || '';
	contactForm.email = contact.email || '';
	contactForm.phone = contact.phone || '';
	contactForm.phone_2 = contact.phone2 || contact.phone_2 || '';
	contactForm.company_name = contact.companyName || '';
	contactForm.address = contact.address || '';
	contactForm.city = contact.city || '';
	contactForm.state = contact.state || '';
	contactForm.postal_code = contact.postalCode || '';
	contactForm.country = contact.country || '';
	contactForm.assigned_to = contact.assignedTo ? String(contact.assignedTo) : '';
	contactForm.view_only = Boolean(contact.viewOnly);
	contactForm.contact_category_id = contact.categoryId ? String(contact.categoryId) : '';
	contactForm.tags = [...(contact.tags || [])].map((tag) => String(tag).trim()).filter(Boolean);
	extraTagNames.value = [];
	tagFilterQuery.value = '';
	contactModalVisible.value = true;
}

function contactPayloadFromForm() {
	const tags = (contactForm.tags || []).map((tag) => String(tag).trim()).filter(Boolean);

	return {
		first_name: contactForm.first_name,
		last_name: contactForm.last_name,
		email: contactForm.email,
		phone: contactForm.phone,
		phone_2: contactForm.phone_2,
		company_name: contactForm.company_name,
		address: contactForm.address,
		city: contactForm.city,
		state: contactForm.state,
		postal_code: contactForm.postal_code,
		country: contactForm.country,
		assigned_to: contactForm.assigned_to || null,
		view_only: Boolean(contactForm.view_only && contactForm.assigned_to),
		contact_category_id: contactForm.contact_category_id || null,
		tags,
		tenant_id: filters.tenant_id || undefined,
	};
}

function submitContactForm() {
	const payload = contactPayloadFromForm();

	if (contactModalMode.value === 'create') {
		contactForm.transform(() => payload).post(route('admin.contacts.store'), {
			preserveScroll: true,
			onSuccess: () => {
				contactModalVisible.value = false;
			},
		});
		return;
	}

	contactForm.transform(() => payload).put(route('admin.contacts.update', editingContactId.value), {
		preserveScroll: true,
		onSuccess: () => {
			contactModalVisible.value = false;
		},
	});
}

function confirmDelete(contact) {
	if (!contact?.canDelete) {
		return;
	}

	if (!window.confirm(`Delete contact "${contact.name || contact.email || contact.id}"?`)) {
		return;
	}

	router.delete(route('admin.contacts.destroy', contact.id), {
		data: { tenant_id: filters.tenant_id || undefined },
		preserveScroll: true,
	});
}

const notesDrawerVisible = ref(false);
const activeContact = ref(null);
const notes = ref([]);
const contactTasks = ref([]);
const contactMedia = ref([]);
const notesLoading = ref(false);
const notesError = ref('');
const newNoteBody = ref('');
const noteSaving = ref(false);
const editingNoteId = ref(null);
const noteEditBody = ref('');
const newNoteReminderEnabled = ref(false);
const newNoteReminderAt = ref('');
const noteEditReminderEnabled = ref(false);
const noteEditReminderAt = ref('');

const activeContactDetailRows = computed(() => {
	const contact = activeContact.value;
	if (!contact) {
		return [];
	}

	const location = [contact.address, contact.city, contact.state, contact.postalCode, contact.country]
		.map((part) => String(part || '').trim())
		.filter(Boolean)
		.join(', ');

	const assigneeName = String(contact.assignedToName || '').trim();
	const assignee = assigneeName || assignedUserName(contact.assignedTo);
	const website = String(contact.website || '').trim();
	const websiteHref = website
		? (/^https?:\/\//i.test(website) ? website : `https://${website}`)
		: '';

	const rows = [
		{ label: 'Email', value: String(contact.email || '').trim(), href: contact.email ? `mailto:${contact.email}` : '' },
		{ label: 'Phone', value: String(contact.phone || '').trim(), href: contact.phone ? `tel:${contact.phone}` : '' },
		{ label: 'Phone 2', value: String(contact.phone2 || '').trim(), href: contact.phone2 ? `tel:${contact.phone2}` : '' },
		{ label: 'Address', value: location },
		{ label: 'Assigned to', value: assignee === '—' ? '' : assignee },
		{ label: 'Source', value: String(contact.source || '').trim() },
		{ label: 'Type', value: String(contact.type || '').trim() },
		{ label: 'Website', value: website, href: websiteHref, external: Boolean(websiteHref) },
		{ label: 'Business', value: String(contact.businessInfo || '').trim() },
		{ label: 'Birthday', value: String(contact.dateOfBirth || '').trim() },
		{ label: 'Timezone', value: String(contact.timezone || '').trim() },
		{ label: 'Added', value: contact.dateAdded ? formatAddedDate(contact.dateAdded) : '' },
	];

	return rows.filter((row) => row.value && row.value !== '—');
});

async function openNotesDrawer(contact) {
	activeContact.value = contact;
	notesDrawerVisible.value = true;
	notes.value = [];
	contactTasks.value = [];
	contactMedia.value = [];
	notesError.value = '';
	newNoteBody.value = '';
	newNoteReminderEnabled.value = false;
	newNoteReminderAt.value = '';
	editingNoteId.value = null;
	await loadNotes();
}

function onRowClick(event) {
	openNotesDrawer(event.data);
}

async function loadNotes() {
	if (!activeContact.value?.id) return;

	notesLoading.value = true;
	notesError.value = '';

	try {
		const { data } = await axios.get(route('admin.contacts.notes.index', activeContact.value.id));
		notes.value = Array.isArray(data.notes) ? data.notes : [];
		contactTasks.value = Array.isArray(data.tasks) ? data.tasks : [];
		contactMedia.value = Array.isArray(data.media) ? data.media : [];
		if (data.contact) {
			activeContact.value = data.contact;
		}
	} catch (err) {
		notesError.value = err?.response?.data?.message || err.message || 'Could not load notes.';
	} finally {
		notesLoading.value = false;
	}
}

function taskStatusLabel(status) {
	if (status === 'in_progress') return 'In progress';
	if (status === 'completed') return 'Completed';
	if (status === 'cancelled') return 'Cancelled';
	return 'Open';
}

function attachmentUrl(att) {
	return att?.fileslongurl || att?.fileshorturl || '';
}

function formatDurationSec(seconds) {
	const total = Number(seconds) || 0;
	const m = Math.floor(total / 60);
	const s = total % 60;
	return m > 0 ? `${m}m ${s}s` : `${s}s`;
}

async function addNote() {
	if (!activeContact.value?.id || !newNoteBody.value.trim()) return;

	let reminderAt = null;
	if (newNoteReminderEnabled.value) {
		reminderAt = fromDatetimeLocal(newNoteReminderAt.value);
		if (!reminderAt) {
			notesError.value = 'Pick a date and time for the reminder.';
			return;
		}
	}

	noteSaving.value = true;
	notesError.value = '';

	try {
		const payload = { body: newNoteBody.value.trim() };
		if (reminderAt) {
			payload.reminder_at = reminderAt;
		}
		const { data } = await axios.post(route('admin.contacts.notes.store', activeContact.value.id), payload);
		if (data.note) {
			notes.value = [data.note, ...notes.value];
		} else {
			await loadNotes();
		}
		newNoteBody.value = '';
		newNoteReminderEnabled.value = false;
		newNoteReminderAt.value = '';
	} catch (err) {
		notesError.value = err?.response?.data?.message || err.message || 'Could not save note.';
	} finally {
		noteSaving.value = false;
	}
}

function startEditNote(note) {
	editingNoteId.value = note.id;
	noteEditBody.value = note.body;
	noteEditReminderEnabled.value = Boolean(note.reminder?.remind_at);
	noteEditReminderAt.value = toDatetimeLocal(note.reminder?.remind_at);
}

function cancelNoteEdit() {
	editingNoteId.value = null;
	noteEditBody.value = '';
	noteEditReminderEnabled.value = false;
	noteEditReminderAt.value = '';
}

async function saveNoteEdit(note) {
	if (!activeContact.value?.id) return;

	let reminderAt = null;
	if (noteEditReminderEnabled.value) {
		reminderAt = fromDatetimeLocal(noteEditReminderAt.value);
		if (!reminderAt) {
			notesError.value = 'Pick a date and time for the reminder.';
			return;
		}
	}

	try {
		const { data } = await axios.put(route('admin.contacts.notes.update', [activeContact.value.id, note.id]), {
			body: noteEditBody.value.trim(),
			reminder_at: reminderAt,
		});
		const updated = data.note;
		notes.value = notes.value.map((row) => (row.id === note.id ? updated : row));
		cancelNoteEdit();
	} catch (err) {
		notesError.value = err?.response?.data?.message || err.message || 'Could not update note.';
	}
}

async function deleteNote(note) {
	if (!activeContact.value?.id) return;
	if (!window.confirm('Delete this note?')) return;

	try {
		await axios.delete(route('admin.contacts.notes.destroy', [activeContact.value.id, note.id]));
		notes.value = notes.value.filter((row) => row.id !== note.id);
	} catch (err) {
		notesError.value = err?.response?.data?.message || err.message || 'Could not delete note.';
	}
}

const importFileInput = ref(null);
const importModalVisible = ref(false);
const importPreviewLoading = ref(false);
const importSubmitting = ref(false);
const importPreviewError = ref('');
const importFileName = ref('');
const importRows = ref([]);
const selectedImportIndexes = ref(new Set());

const importableRows = computed(() => importRows.value.filter((row) => row.importable));
const selectedImportCount = computed(() => selectedImportIndexes.value.size);
const allImportRowsSelected = computed(
	() =>
		importableRows.value.length > 0 &&
		importableRows.value.every((row) => selectedImportIndexes.value.has(row.index)),
);
const someImportRowsSelected = computed(() =>
	importableRows.value.some((row) => selectedImportIndexes.value.has(row.index)),
);
const importProcessing = computed(() => importPreviewLoading.value || importSubmitting.value);

function triggerImportFilePicker() {
	importPreviewError.value = '';
	importFileInput.value?.click();
}

function resetImportModal() {
	if (importProcessing.value) {
		return;
	}

	importPreviewError.value = '';
	importFileName.value = '';
	importRows.value = [];
	selectedImportIndexes.value = new Set();
	if (importFileInput.value) {
		importFileInput.value.value = '';
	}
}

function selectAllImportableRows() {
	selectedImportIndexes.value = new Set(importableRows.value.map((row) => row.index));
}

function toggleSelectAllImportRows(event) {
	if (event.target.checked) {
		selectAllImportableRows();
		return;
	}

	selectedImportIndexes.value = new Set();
}

function toggleImportRow(index) {
	const next = new Set(selectedImportIndexes.value);

	if (next.has(index)) {
		next.delete(index);
	} else {
		next.add(index);
	}

	selectedImportIndexes.value = next;
}

async function onImportFileSelected(event) {
	const file = event.target.files?.[0];

	if (!file) {
		return;
	}

	importModalVisible.value = true;
	importPreviewLoading.value = true;
	importPreviewError.value = '';
	importFileName.value = file.name;
	importRows.value = [];
	selectedImportIndexes.value = new Set();

	const formData = new FormData();
	formData.append('file', file);

	if (filters.tenant_id) {
		formData.append('tenant_id', filters.tenant_id);
	}

	try {
		const { data } = await axios.post(route('admin.contacts.import.preview'), formData, {
			headers: { 'Content-Type': 'multipart/form-data' },
		});

		importRows.value = Array.isArray(data.rows) ? data.rows : [];
		selectAllImportableRows();

		if (importRows.value.length === 0) {
			importPreviewError.value = 'No contact rows were found in this file.';
		}
	} catch (err) {
		const validationMessage = err?.response?.data?.errors?.file?.[0];
		importPreviewError.value =
			validationMessage || err?.response?.data?.message || err.message || 'Could not read the file.';
	} finally {
		importPreviewLoading.value = false;
	}
}

async function submitImport() {
	if (!selectedImportCount.value) {
		return;
	}

	const contacts = importRows.value
		.filter((row) => selectedImportIndexes.value.has(row.index))
		.map((row) => ({
			index: row.index,
			first_name: row.first_name || '',
			last_name: row.last_name || '',
			email: row.email || '',
			phone: row.phone || '',
			phone_2: row.phone_2 || '',
			company_name: row.company_name || '',
			source: row.source || '',
			city: row.city || '',
			state: row.state || '',
			country: row.country || '',
			address: row.address || '',
			postal_code: row.postal_code || '',
			website: row.website || '',
			tags: row.tags || [],
			notes: row.notes || '',
			assigned_to_email: row.assigned_to_email || '',
		}));

	importSubmitting.value = true;
	importPreviewError.value = '';

	try {
		const { data } = await axios.post(route('admin.contacts.import.store'), {
			contacts,
			tenant_id: filters.tenant_id || undefined,
		});

		importModalVisible.value = false;
		resetImportModal();
		router.reload({ preserveScroll: true });

		if (data.message) {
			window.alert(data.message);
		}
	} catch (err) {
		const validationMessage = Object.values(err?.response?.data?.errors || {})
			.flat()
			.find(Boolean);
		importPreviewError.value =
			validationMessage || err?.response?.data?.message || err.message || 'Import failed.';
	} finally {
		importSubmitting.value = false;
	}
}
</script>
