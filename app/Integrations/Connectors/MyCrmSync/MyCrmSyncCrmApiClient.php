<?php

namespace App\Integrations\Connectors\MyCrmSync;

use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contacts\ContactCategoryService;
use App\Services\Contacts\ContactService;
use App\Services\Tasks\ContactAssignmentTaskService;
use Illuminate\Support\Collection;

final class MyCrmSyncCrmApiClient
{
    public function __construct(
        private ContactService $contacts = new ContactService,
        private MyCrmSyncContactMapper $mapper = new MyCrmSyncContactMapper,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function listContacts(Tenant $tenant, array $query, User $viewer): array
    {
        $limit = min(max((int) ($query['limit'] ?? 20), 1), 100);
        $params = array_merge($query, ['limit' => $limit]);
        $collection = $this->contacts->searchForTenant($tenant, $params, $viewer);
        $total = $this->contacts->countForTenant($tenant->id, $this->contacts->apiListingFilters($params), $viewer);

        return [$this->mapper->contactsEnvelope($collection, $total, $limit), 200];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function searchContacts(Tenant $tenant, array $body, User $viewer): array
    {
        $collection = $this->contacts->searchForTenant($tenant, $body, $viewer);
        $total = $this->contacts->countForTenant($tenant->id, $this->contacts->apiListingFilters($body), $viewer);
        $limit = min(max((int) ($body['pageLimit'] ?? $body['limit'] ?? 20), 1), 100);

        return [$this->mapper->contactsEnvelope($collection, $total, $limit), 200];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function matchContacts(Tenant $tenant, array $body, User $viewer): array
    {
        $query = trim((string) ($body['query'] ?? ''));
        $limit = min(max((int) ($body['limit'] ?? 5), 1), 20);
        $ranked = $this->contacts->matchByName($tenant, $query, $viewer, $limit);
        $rows = [];

        foreach ($ranked['matches'] as $match) {
            $rows[] = [
                'contact' => $this->mapper->mapContact($match['contact'])->toArray(),
                'score' => $match['score'],
            ];
        }

        $best = $rows[0] ?? null;

        return [[
            'success' => true,
            'contact' => $best['contact'] ?? null,
            'score' => $best['score'] ?? 0,
            'confident' => $ranked['confident'] && $best !== null,
            'alternatives' => array_slice($rows, 1),
        ], 200];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array{success: bool, status: bool, contact: array<string, mixed>}, 1: int}
     */
    public function createContact(Tenant $tenant, array $body, ?User $actor = null): array
    {
        $contact = $this->contacts->create($tenant->id, $body, $actor);

        return [[
            'success' => true,
            'status' => true,
            'contact' => $this->mapper->mapContact($contact)->toArray(),
        ], 201];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array{success: bool, status: bool, contact: array<string, mixed>}, 1: int}
     */
    public function updateContact(Tenant $tenant, string $contactId, array $body, ?User $actor = null): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $this->assertCanMutate($actor, $contact, 'update');
        $updated = $this->contacts->update($contact, $body, $actor);

        return [[
            'success' => true,
            'status' => true,
            'contact' => $this->mapper->mapContact($updated)->toArray(),
        ], 200];
    }

    /**
     * @return array{0: array{success: bool, status: bool, message: string, contactId: string}, 1: int}
     */
    public function deleteContact(Tenant $tenant, string $contactId, ?User $actor = null): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $this->assertCanMutate($actor, $contact, 'delete');
        $this->contacts->delete($contact);

        return [[
            'success' => true,
            'status' => true,
            'message' => 'Contact deleted.',
            'contactId' => $contactId,
        ], 200];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array{tags: list<string>, message: string, status: bool}, 1: int}
     */
    public function addContactTags(Tenant $tenant, string $contactId, array $body, ?User $actor = null): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $this->assertCanMutate($actor, $contact, 'update');
        $tags = is_array($body['tags'] ?? null) ? $body['tags'] : [];
        $updated = $this->contacts->syncTags($contact, $tags);

        return [[
            'tags' => is_array($updated->tags) ? $updated->tags : [],
            'message' => 'tags updated',
            'status' => true,
        ], 200];
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function listContactNotes(Tenant $tenant, string $contactId, array $defaults = []): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $notes = $this->contacts->listNotes($contact);
        $payload = $this->notesEnvelope($notes, $defaults);
        $payload['tasks'] = app(ContactAssignmentTaskService::class)
            ->payloadsForContact($contact);

        return [$payload, 200];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $defaults
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function createContactNote(Tenant $tenant, string $contactId, array $body, User $user, array $defaults = []): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $noteBody = trim((string) ($body['body'] ?? ''));

        foreach (($body['urls'] ?? []) as $url) {
            $url = trim((string) $url);

            if ($url !== '') {
                $noteBody = trim($noteBody."\n\n".$url);
            }
        }

        $this->contacts->createNote($contact, $user, $noteBody);
        $notes = $this->contacts->listNotes($contact);

        return [$this->notesEnvelope($notes, $defaults), 200];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function updateContactNote(Tenant $tenant, string $contactId, string $noteId, array $body, array $defaults = []): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $note = $this->contacts->findNoteForContact($contact, $noteId);
        $noteBody = trim((string) ($body['body'] ?? ''));

        foreach (($body['urls'] ?? []) as $url) {
            $url = trim((string) $url);

            if ($url !== '') {
                $noteBody = trim($noteBody."\n\n".$url);
            }
        }

        $this->contacts->updateNote($note, $noteBody);
        $notes = $this->contacts->listNotes($contact);

        return [$this->notesEnvelope($notes, $defaults), 200];
    }

    /**
     * @return array{0: array{success: bool, status: bool}, 1: int}
     */
    public function deleteContactNote(Tenant $tenant, string $contactId, string $noteId): array
    {
        $contact = $this->contacts->findForTenant($tenant->id, $contactId);
        $note = $this->contacts->findNoteForContact($contact, $noteId);
        $this->contacts->deleteNote($note);

        return [['success' => true, 'status' => true], 200];
    }

    /**
     * @return array{0: array{tags: list<array{id: string, name: string}>, meta: array<string, mixed>}, 1: int}
     */
    public function listLocationTags(Tenant $tenant): array
    {
        $tags = array_map(fn (array $tag): array => [
            'id' => $tag['id'],
            'name' => $tag['name'],
        ], $this->contacts->listDistinctTags($tenant->id));

        return [[
            'tags' => $tags,
            'meta' => ['total' => count($tags)],
        ], 200];
    }

    /**
     * @return array{0: array{categories: list<array{id: int, name: string}>, meta: array{total: int}}, 1: int}
     */
    public function listContactCategories(Tenant $tenant): array
    {
        $categories = (new ContactCategoryService)->optionsForTenant((int) $tenant->id);

        return [[
            'categories' => $categories,
            'meta' => ['total' => count($categories)],
        ], 200];
    }

    /**
     * @param  Collection<int, ContactNote>  $notes
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function notesEnvelope(Collection $notes, array $defaults = []): array
    {
        $mapped = [];

        foreach ($notes as $note) {
            $mapped[] = $this->mapNote($note, $defaults);
        }

        return [
            'success' => true,
            'status' => true,
            'notes' => $mapped,
            'meta' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function mapNote(ContactNote $note, array $defaults = []): array
    {
        $note->loadMissing('user');

        $userId = (string) ($defaults['userId'] ?? $note->user_id);
        $userName = trim((string) ($defaults['user_name'] ?? $note->user?->name ?? ''));

        if ($userName === '' && isset($defaults['userNamesById']) && is_array($defaults['userNamesById'])) {
            $userName = trim((string) ($defaults['userNamesById'][$userId] ?? ''));
        }

        return [
            'id' => (string) $note->id,
            'body' => (string) $note->body,
            'attachments' => [],
            'title' => (string) ($note->title ?? ''),
            'user_name' => $userName !== '' ? $userName : '(unknown)',
            'userId' => $userId,
            'contactId' => (string) ($defaults['contactId'] ?? $note->contact_id),
            'dateAdded' => $note->created_at?->toIso8601String() ?? '',
            'dateUpdated' => $note->updated_at?->toIso8601String() ?? '',
        ];
    }

    private function assertCanMutate(?User $actor, Contact $contact, string $ability): void
    {
        abort_unless($actor instanceof User && $actor->can($ability, $contact), 403);
    }
}
