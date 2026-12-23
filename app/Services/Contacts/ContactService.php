<?php

namespace App\Services\Contacts;

use App\Integrations\AssigneeName;
use App\Models\Contact;
use App\Models\ContactCategory;
use App\Models\ContactNote;
use App\Models\ContactReminder;
use App\Models\Tenant;
use App\Models\TenantTag;
use App\Models\TenantTagColor;
use App\Models\User;
use App\Services\Tasks\ContactAssignmentTaskService;
use App\Support\ApplicationCache;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ContactService
{
    /**
     * @return LengthAwarePaginator<int, Contact>
     */
    public function paginateForTenant(
        int $tenantId,
        array $filters,
        User $viewer,
        int $perPage = 20,
    ): LengthAwarePaginator {
        $query = $this->filteredQuery($tenantId, $filters, $viewer)
            ->with(['assignedUser:id,name,email', 'category:id,name']);

        $this->applySort($query, $filters);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @return Collection<int, Contact>
     */
    public function searchForTenant(Tenant $tenant, array $params, User $viewer): Collection
    {
        $limit = min(max((int) ($params['pageLimit'] ?? $params['limit'] ?? 20), 1), 100);

        $builder = $this->filteredQuery($tenant->id, $this->apiListingFilters($params), $viewer)
            ->with(['assignedUser:id,name,email', 'category:id,name']);

        $this->applySort($builder, $params);

        return $builder->limit($limit)->get();
    }

    /**
     * Filters shared by MyCrmSync contact list and search so the page and `meta.total` match.
     *
     * @param  array<string, mixed>  $params
     * @return array{search: string, assigned_to: int|null, assigned_to_name: string, tag: mixed}
     */
    public function apiListingFilters(array $params): array
    {
        return [
            'search' => trim((string) ($params['query'] ?? '')),
            'assigned_to' => $this->assigneeId($params),
            'assigned_to_name' => AssigneeName::from($params),
            'tag' => $params['tag'] ?? null,
        ];
    }

    /**
     * Best display-name matches for a free-text name. MyCrmSync contacts only.
     *
     * @return array{matches: list<array{contact: Contact, score: int}>, confident: bool}
     */
    public function matchByName(Tenant $tenant, string $query, User $viewer, int $limit = 5): array
    {
        $limit = min(max($limit, 1), 20);
        $normalized = ContactNameScorer::normalize($query);
        $recallTokens = ContactNameScorer::tokens($normalized);

        if ($recallTokens === []) {
            return ['matches' => [], 'confident' => false];
        }

        $nameSql = ContactNameScorer::NORMALIZED_NAME_SQL;
        $builder = Contact::query()
            ->forTenantId($tenant->id)
            ->visibleTo($viewer)
            ->with(['assignedUser:id,name,email'])
            ->where(function (Builder $matches) use ($recallTokens, $normalized, $nameSql) {
                foreach ($recallTokens as $token) {
                    $pattern = '%'.addcslashes($token, '\\%_').'%';
                    $matches->orWhereRaw($nameSql.' ILIKE ? ESCAPE ?', [$pattern, '\\']);
                }

                if (DB::getDriverName() === 'pgsql') {
                    $matches->orWhereRaw('word_similarity(?, '.$nameSql.') > 0.3', [$normalized]);
                }
            });

        if (DB::getDriverName() === 'pgsql') {
            $builder->orderByRaw('word_similarity(?, '.$nameSql.') DESC', [$normalized]);
        }

        $contacts = $builder
            ->orderBy('id')
            ->limit(300)
            ->get();

        $candidates = [];

        foreach ($contacts as $contact) {
            $candidates[] = [
                'id' => (string) $contact->id,
                'first_name' => (string) $contact->first_name,
                'last_name' => (string) $contact->last_name,
            ];
        }

        $ranked = (new ContactNameScorer)->rank($query, $candidates, $limit);
        $byId = $contacts->keyBy(fn (Contact $contact) => (string) $contact->id);
        $matches = [];

        foreach ($ranked['matches'] as $row) {
            $contact = $byId->get($row['id']);

            if ($contact === null) {
                continue;
            }

            $matches[] = [
                'contact' => $contact,
                'score' => $row['score'],
            ];
        }

        return [
            'matches' => $matches,
            'confident' => $ranked['confident'],
        ];
    }

    public function countForTenant(int $tenantId, array $filters, User $viewer): int
    {
        return $this->filteredQuery($tenantId, $filters, $viewer)->count();
    }

    public function findForTenant(int $tenantId, string $contactId): Contact
    {
        return Contact::query()
            ->forTenantId($tenantId)
            ->with(['assignedUser:id,name,email', 'category:id,name'])
            ->whereKey($contactId)
            ->firstOrFail();
    }

    public function findByPhone(int $tenantId, string $phone, ?string $excludeContactId = null): ?Contact
    {
        $phone = trim($phone);
        $digits = PhoneNormalizer::digits($phone);

        if ($digits === '') {
            return null;
        }

        $suffix = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        $candidates = Contact::query()
            ->forTenantId($tenantId)
            ->when($excludeContactId !== null && $excludeContactId !== '', function ($query) use ($excludeContactId) {
                $query->where('id', '!=', $excludeContactId);
            })
            ->where(function ($query) use ($suffix) {
                $query->where(function ($q) use ($suffix) {
                    $q->where('phone', '!=', '')
                        ->where('phone', 'ilike', '%'.$suffix.'%');
                })->orWhere(function ($q) use ($suffix) {
                    $q->where('phone_2', '!=', '')
                        ->where('phone_2', 'ilike', '%'.$suffix.'%');
                });
            })
            ->orderByDesc('updated_at')
            ->get();

        foreach ($candidates as $contact) {
            if (PhoneNormalizer::digitsMatch((string) $contact->phone, $phone)
                || PhoneNormalizer::digitsMatch((string) $contact->phone_2, $phone)) {
                return $contact;
            }
        }

        return null;
    }

    /**
     * Reject create/update when phone or phone_2 already belongs to another contact.
     */
    private function assertPhonesAreAvailable(
        int $tenantId,
        string $phone,
        string $phone2,
        ?string $excludeContactId = null,
        ?User $actor = null,
    ): void {
        $errors = [];

        $phoneMatch = $phone !== '' ? $this->findByPhone($tenantId, $phone, $excludeContactId) : null;

        if ($phoneMatch !== null) {
            $errors['phone'] = [$this->duplicatePhoneMessage($phoneMatch, $actor)];
        }

        $phone2Match = $phone2 !== '' ? $this->findByPhone($tenantId, $phone2, $excludeContactId) : null;

        if ($phone2Match !== null) {
            $message = $this->duplicatePhoneMessage($phone2Match, $actor);
            $errors['phone_2'] = [$message];
            $errors['phone2'] = [$message];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function duplicatePhoneMessage(Contact $existing, ?User $actor): string
    {
        $ownedByActor = $actor !== null && (int) $existing->assigned_to === (int) $actor->id;

        if ($existing->view_only && ! $ownedByActor) {
            return 'Contact already exists for another user.';
        }

        return 'Contact already exists.';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $tenantId, array $data, ?User $actor = null): Contact
    {
        $attributes = $this->normalizeContactAttributes($data);
        $attributes = array_merge($attributes, $this->categoryAttribute($tenantId, $data));
        $attributes['view_only'] = $this->optionalViewOnly($data) ?? false;
        $this->assertViewOnlyAssignee($tenantId, (bool) $attributes['view_only'], $attributes['assigned_to']);
        $this->assertPhonesAreAvailable(
            $tenantId,
            (string) $attributes['phone'],
            (string) $attributes['phone_2'],
            null,
            $actor,
        );
        $attributes['tenant_id'] = $tenantId;
        $attributes['created_by'] = $actor?->id;

        $contact = Contact::query()->create($attributes);
        $this->assignmentTasks()->sync($contact->fresh(['assignedUser:id,name']) ?? $contact, null, $actor);

        return $contact;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, skipped: int, errors: list<array{index: int, message: string}>}
     */
    public function importMany(int $tenantId, array $rows, ?User $actor = null): array
    {
        $created = 0;
        $skipped = 0;
        $errors = [];
        $usersByEmail = User::query()
            ->where('tenant_id', $tenantId)
            ->get(['id', 'name', 'email'])
            ->keyBy(fn (User $user) => mb_strtolower($user->email));

        foreach ($rows as $row) {
            $index = (int) ($row['index'] ?? -1);

            try {
                $assignee = null;
                $assignedEmail = mb_strtolower(trim((string) ($row['assigned_to_email'] ?? '')));

                if ($assignedEmail !== '') {
                    $assignee = $usersByEmail->get($assignedEmail);

                    if ($assignee === null) {
                        throw ValidationException::withMessages([
                            'assigned_to_email' => ["No user with email {$assignedEmail} belongs to this company."],
                        ]);
                    }

                    $row['assigned_to'] = $assignee->id;
                }

                $contact = $this->create($tenantId, $row, $actor);
                $note = trim((string) ($row['notes'] ?? ''));
                $noteAuthor = $assignee ?? $actor;

                if ($note !== '' && $noteAuthor !== null) {
                    $this->createNote($contact, $noteAuthor, $note);
                }

                $created++;
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = [
                    'index' => $index,
                    'message' => $e instanceof ValidationException
                        ? collect($e->errors())->flatten()->first() ?? 'Validation failed.'
                        : 'Could not import this contact.',
                ];
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Contact $contact, array $data, ?User $actor = null): Contact
    {
        $previousAssignedTo = $contact->assigned_to !== null ? (int) $contact->assigned_to : null;
        $attributes = $this->normalizeContactAttributes($data);
        if (! array_key_exists('assigned_to', $data) && ! array_key_exists('assignedTo', $data)) {
            $attributes['assigned_to'] = $previousAssignedTo;
        }
        $attributes = array_merge($attributes, $this->categoryAttribute((int) $contact->tenant_id, $data));
        $viewOnly = $this->optionalViewOnly($data);

        if ($viewOnly !== null) {
            $attributes['view_only'] = $viewOnly;
        }

        $this->assertViewOnlyAssignee(
            (int) $contact->tenant_id,
            $viewOnly ?? (bool) $contact->view_only,
            $attributes['assigned_to'],
        );
        $this->assertPhonesAreAvailable(
            (int) $contact->tenant_id,
            (string) $attributes['phone'],
            (string) $attributes['phone_2'],
            (string) $contact->id,
            $actor,
        );
        $contact->update($attributes);

        $fresh = $contact->fresh(['assignedUser:id,name,email', 'category:id,name']);
        $this->assignmentTasks()->sync($fresh ?? $contact, $previousAssignedTo, $actor);

        return $fresh ?? $contact;
    }

    public function delete(Contact $contact): void
    {
        ContactReminder::query()
            ->where('tenant_id', $contact->tenant_id)
            ->where('contact_id', (string) $contact->id)
            ->delete();

        $this->assignmentTasks()->deleteForContact($contact);

        $contact->delete();
    }

    /**
     * @param  list<string>  $tags
     */
    public function syncTags(Contact $contact, array $tags): Contact
    {
        $normalized = array_values(array_unique(array_filter(array_map(
            fn ($tag) => trim((string) $tag),
            $tags
        ))));

        $contact->update(['tags' => $normalized]);

        return $contact->fresh();
    }

    /**
     * @return Collection<int, ContactNote>
     */
    public function listNotes(Contact $contact): Collection
    {
        return $contact->notes()
            ->with('user:id,name,email')
            ->orderByDesc('created_at')
            ->get();
    }

    public function createNote(Contact $contact, User $user, string $body, string $title = ''): ContactNote
    {
        return ContactNote::query()->create([
            'tenant_id' => $contact->tenant_id,
            'contact_id' => $contact->id,
            'user_id' => $user->id,
            'body' => trim($body),
            'title' => trim($title),
        ])->load('user:id,name,email');
    }

    public function updateNote(ContactNote $note, string $body, string $title = ''): ContactNote
    {
        $note->update([
            'body' => trim($body),
            'title' => trim($title),
        ]);

        return $note->fresh(['user:id,name,email']);
    }

    public function deleteNote(ContactNote $note): void
    {
        ContactReminder::query()
            ->where('tenant_id', $note->tenant_id)
            ->where('contact_note_id', (string) $note->id)
            ->delete();

        $note->delete();
    }

    public function findNoteForContact(Contact $contact, string $noteId): ContactNote
    {
        return ContactNote::query()
            ->where('contact_id', $contact->id)
            ->where('tenant_id', $contact->tenant_id)
            ->whereKey($noteId)
            ->firstOrFail();
    }

    /**
     * @return list<array{id: string, name: string, color: string|null}>
     */
    public function listDistinctTags(int $tenantId): array
    {
        return ApplicationCache::rememberContactTags($tenantId, function () use ($tenantId): array {
            $tags = Contact::query()
                ->forTenantId($tenantId)
                ->whereNotNull('tags')
                ->pluck('tags');

            $unique = [];

            foreach ($tags as $row) {
                if (! is_array($row)) {
                    continue;
                }

                foreach ($row as $tag) {
                    $label = trim((string) $tag);

                    if ($label !== '') {
                        $unique[$label] = true;
                    }
                }
            }

            foreach (TenantTag::query()->where('tenant_id', $tenantId)->pluck('name') as $name) {
                $label = trim((string) $name);

                if ($label !== '') {
                    $unique[$label] = true;
                }
            }

            $colors = TenantTagColor::query()
                ->where('tenant_id', $tenantId)
                ->pluck('color', 'tag_key');

            $out = [];

            foreach (array_keys($unique) as $label) {
                $out[] = [
                    'id' => $label,
                    'name' => $label,
                    'color' => $colors[$label] ?? null,
                ];
            }

            usort($out, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

            return $out;
        });
    }

    public function assertMyCrmSyncTenant(Tenant $tenant): void
    {
        $slug = (string) data_get($tenant->integration, 'slug', '');

        if ($slug !== 'mycrmsync') {
            throw ValidationException::withMessages([
                'tenant' => ['Contact management is only available for SalesCaller tenants.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function assigneeId(array $params): ?int
    {
        $raw = $params['assigned_to'] ?? $params['assignedTo'] ?? null;

        if ($raw === null || $raw === '') {
            return null;
        }

        $id = (int) $raw;

        return $id > 0 ? $id : null;
    }

    /**
     * A single tag string still matches one label. An array matches any of those labels.
     *
     * @return list<string>
     */
    private function filterTagNames(mixed $tag): array
    {
        if (is_string($tag) || is_numeric($tag)) {
            $label = trim((string) $tag);

            return $label === '' ? [] : [$label];
        }

        if (! is_array($tag)) {
            return [];
        }

        $tags = [];

        foreach ($tag as $value) {
            if (! is_string($value) && ! is_numeric($value)) {
                continue;
            }

            $label = trim((string) $value);

            if ($label !== '') {
                $tags[$label] = $label;
            }
        }

        return array_values($tags);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(int $tenantId, array $filters = [], ?User $viewer = null): Builder
    {
        $query = Contact::query()->forTenantId($tenantId);

        if ($viewer !== null) {
            $query->visibleTo($viewer);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $like = '%'.$search.'%';
                $q->where('first_name', 'ilike', $like)
                    ->orWhere('last_name', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like)
                    ->orWhere('phone', 'ilike', $like)
                    ->orWhere('phone_2', 'ilike', $like)
                    ->orWhere('company_name', 'ilike', $like);
            });
        }

        $assignedTo = trim((string) ($filters['assigned_to'] ?? ''));
        if ($assignedTo === 'unassigned') {
            $query->whereNull('assigned_to');
        } elseif ($assignedTo !== '') {
            $query->where('assigned_to', (int) $assignedTo);
        }

        $assigneeName = trim((string) ($filters['assigned_to_name'] ?? ''));

        if ($assigneeName !== '') {
            $query->whereHas('assignedUser', function (Builder $assigned) use ($assigneeName): void {
                $assigned->whereRaw('lower(trim(name)) = lower(?)', [$assigneeName]);
            });
        }

        if (! empty($filters['category_id'])) {
            $query->where('contact_category_id', (int) $filters['category_id']);
        }

        $tags = $this->filterTagNames($filters['tag'] ?? null);

        if ($tags !== []) {
            $query->where(function (Builder $q) use ($tags): void {
                foreach ($tags as $tag) {
                    $q->orWhereJsonContains('tags', $tag);
                }
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function applySort(Builder $query, array $params): void
    {
        $sortBy = strtolower(trim((string) ($params['sort_by'] ?? $params['sortBy'] ?? 'date_added')));
        $sortBy = match ($sortBy) {
            'company_name', 'companyname' => 'company',
            'phone2' => 'phone_2',
            'assigned', 'assignedto' => 'assigned_to',
            'added', 'created_at' => 'date_added',
            default => $sortBy,
        };

        $allowed = ['name', 'category', 'company', 'email', 'phone', 'phone_2', 'city', 'assigned_to', 'tags', 'date_added', 'activity'];
        if (! in_array($sortBy, $allowed, true)) {
            $sortBy = 'date_added';
        }

        $sortDir = strtolower(trim((string) ($params['sort_dir'] ?? $params['sortDir'] ?? '')));
        if (! in_array($sortDir, ['asc', 'desc'], true)) {
            $sortDir = in_array($sortBy, ['date_added', 'activity'], true) ? 'desc' : 'asc';
        }

        $table = $query->getModel()->getTable();
        $dirSql = $sortDir === 'asc' ? 'asc' : 'desc';

        match ($sortBy) {
            'name' => $query
                ->orderByRaw(
                    "nullif(lower(trim(concat(coalesce({$table}.first_name, ''), ' ', coalesce({$table}.last_name, '')))), '') {$dirSql} nulls last"
                )
                ->orderBy("{$table}.id"),
            'category' => $query
                ->orderByRaw(
                    "(select lower(trim(contact_categories.name)) from contact_categories where contact_categories.id = {$table}.contact_category_id) {$dirSql} nulls last"
                )
                ->orderBy("{$table}.id"),
            'company' => $this->orderByNullableText($query, $table, 'company_name', $dirSql),
            'email' => $this->orderByNullableText($query, $table, 'email', $dirSql),
            'phone' => $this->orderByNullableText($query, $table, 'phone', $dirSql),
            'phone_2' => $this->orderByNullableText($query, $table, 'phone_2', $dirSql),
            'city' => $this->orderByNullableText($query, $table, 'city', $dirSql),
            'assigned_to' => $query
                ->orderByRaw(
                    "(select lower(trim(users.name)) from users where users.id = {$table}.assigned_to) {$dirSql} nulls last"
                )
                ->orderBy("{$table}.id"),
            'tags' => $query
                ->orderByRaw($this->tagsSortSql($table, $dirSql))
                ->orderBy("{$table}.id"),
            'activity' => $query
                ->orderByRaw(
                    '(select max(activity_at) from (
                        select cn.created_at as activity_at
                        from contact_notes cn
                        where cn.contact_id = '.$table.'.id
                        union all
                        select vn.created_at as activity_at
                        from voice_notes vn
                        where vn.contact_id = '.$table.'.id::text
                    ) activities) '.$dirSql.' nulls last'
                )
                ->orderByDesc("{$table}.created_at")
                ->orderBy("{$table}.id"),
            default => $query
                ->orderBy("{$table}.created_at", $sortDir)
                ->orderBy("{$table}.id"),
        };
    }

    private function orderByNullableText(Builder $query, string $table, string $column, string $dirSql): void
    {
        $query
            ->orderByRaw("lower(nullif(trim({$table}.{$column}), '')) {$dirSql} nulls last")
            ->orderBy("{$table}.id");
    }

    private function tagsSortSql(string $table, string $dirSql): string
    {
        if (DB::getDriverName() === 'pgsql') {
            return "(select lower(string_agg(tag_value, ', ' order by tag_value)) from jsonb_array_elements_text(case when jsonb_typeof(coalesce({$table}.tags::jsonb, '[]'::jsonb)) = 'array' then coalesce({$table}.tags::jsonb, '[]'::jsonb) else '[]'::jsonb end) as tag_value) {$dirSql} nulls last";
        }

        return "lower(coalesce({$table}.tags, '')) {$dirSql}";
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeContactAttributes(array $data): array
    {
        $tags = $data['tags'] ?? null;

        if (is_string($tags)) {
            $tags = array_values(array_filter(array_map('trim', explode(',', $tags))));
        }

        if (! is_array($tags)) {
            $tags = null;
        }

        return [
            'first_name' => trim((string) ($data['first_name'] ?? $data['firstName'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? $data['lastName'] ?? '')),
            'email' => trim((string) ($data['email'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'phone_2' => trim((string) ($data['phone_2'] ?? $data['phone2'] ?? '')),
            'company_name' => trim((string) ($data['company_name'] ?? $data['companyName'] ?? '')),
            'business_info' => trim((string) ($data['business_info'] ?? $data['businessInfo'] ?? '')),
            'source' => trim((string) ($data['source'] ?? '')),
            'type' => trim((string) ($data['type'] ?? '')),
            'assigned_to' => filled($data['assigned_to'] ?? $data['assignedTo'] ?? null)
                ? (int) ($data['assigned_to'] ?? $data['assignedTo'])
                : null,
            'city' => trim((string) ($data['city'] ?? '')),
            'state' => trim((string) ($data['state'] ?? '')),
            'postal_code' => trim((string) ($data['postal_code'] ?? $data['postalCode'] ?? $data['pincode'] ?? '')),
            'address' => trim((string) ($data['address'] ?? '')),
            'country' => trim((string) ($data['country'] ?? '')),
            'website' => trim((string) ($data['website'] ?? '')),
            'timezone' => trim((string) ($data['timezone'] ?? '')),
            'profile_photo' => trim((string) ($data['profile_photo'] ?? $data['profilePhoto'] ?? '')),
            'date_of_birth' => filled($data['date_of_birth'] ?? $data['dateOfBirth'] ?? null)
                ? ($data['date_of_birth'] ?? $data['dateOfBirth'])
                : null,
            'tags' => $tags,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int|null>
     */
    private function categoryAttribute(int $tenantId, array $data): array
    {
        if (! array_key_exists('contact_category_id', $data)
            && ! array_key_exists('category_id', $data)
            && ! array_key_exists('categoryId', $data)) {
            return [];
        }

        $raw = $data['contact_category_id'] ?? $data['category_id'] ?? $data['categoryId'] ?? null;

        if ($raw === null || $raw === '') {
            return ['contact_category_id' => null];
        }

        $id = (int) $raw;
        $exists = ContactCategory::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($id)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'contact_category_id' => ['Choose a category for this company.'],
            ]);
        }

        return ['contact_category_id' => $id];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function optionalViewOnly(array $data): ?bool
    {
        if (! array_key_exists('view_only', $data) && ! array_key_exists('viewOnly', $data)) {
            return null;
        }

        return filter_var($data['view_only'] ?? $data['viewOnly'], FILTER_VALIDATE_BOOLEAN);
    }

    private function assertViewOnlyAssignee(int $tenantId, bool $viewOnly, mixed $assignedTo): void
    {
        if (! $viewOnly) {
            return;
        }

        $assigneeId = (int) $assignedTo;

        if ($assigneeId <= 0) {
            throw ValidationException::withMessages([
                'view_only' => ['Assign this contact to a user before turning on View only by user.'],
            ]);
        }

        $belongsToTenant = User::query()
            ->whereKey($assigneeId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if (! $belongsToTenant) {
            throw ValidationException::withMessages([
                'assigned_to' => ['Assigned to must be a user in this company.'],
            ]);
        }
    }

    private function assignmentTasks(): ContactAssignmentTaskService
    {
        return app(ContactAssignmentTaskService::class);
    }
}
