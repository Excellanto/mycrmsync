<?php

namespace App\Http\Controllers\Api\Integrations\GoHighLevel;

use App\Http\Controllers\Controller;
use App\Integrations\Connectors\GoHighLevel\GoHighLevelApiClient;
use App\Integrations\Connectors\MyCrmSync\MyCrmSyncCrmApiClient;
use App\Integrations\Connectors\Zoho\ZohoCrmApiClient;
use App\Integrations\CrmApiClientResolver;
use App\Integrations\FetchTenantIntegrationCrmUsers;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contacts\ContactCallStatsService;
use App\Services\Contacts\ContactReminderService;
use App\Services\VoiceNote\ContactNoteListEnricher;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @group CRM
 *
 * Internal routes mirroring Lead Connector (GoHighLevel) API paths and payloads under `/api/crm`.
 * External reference: https://services.leadconnectorhq.com/
 *
 * Requires `Authorization: Bearer <token>` from email OTP verify. `user_id` must match the authenticated user.
 *
 * @authenticated
 */
final class GhlCompatController extends Controller
{
    public function __construct(
        private GoHighLevelApiClient $ghl,
        private ZohoCrmApiClient $zoho,
        private MyCrmSyncCrmApiClient $myCrmSync,
        private FetchTenantIntegrationCrmUsers $fetchTenantIntegrationCrmUsers,
        private ContactNoteListEnricher $contactNoteListEnricher,
        private ContactCallStatsService $contactCallStats,
        private ContactReminderService $reminders,
    ) {}

    /**
     * List contacts
     *
     * SalesCaller contacts with view only turned on are listed only for the user they are assigned to. `meta.total` excludes the rest.
     *
     * @queryParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     * @queryParam limit int Optional. Page size 1–100.
     * @queryParam assigned_to int Optional. **SalesCaller:** local user id. Returns only contacts assigned to that user. `assignedTo` is accepted as an alias. Example: 42
     * @queryParam assigned_to_name string Optional. Full assignee name, letter case ignored. SalesCaller matches a local user. Zoho matches the CRM owner. GoHighLevel matches a location user. `assignedToName` is an alias. Example: Jane Doe
     * @queryParam sort_by string Optional. **SalesCaller:** `name`, `date_added` (default), or `activity` (latest contact note). Example: activity
     * @queryParam sort_dir string Optional. **SalesCaller:** `asc` or `desc` (defaults: `asc` for name, `desc` otherwise). Example: desc
     * @queryParam fields string Optional. **Zoho only:** comma-separated Zoho Contacts API field names (max 50). Defaults to fields required for MysimConnect’s normalized contact shape. Example: First_Name,Last_Name,Email
     *
     * @response 200 {"contacts":[{"id":"550e8400-e29b-41d4-a716-446655440000","name":"Jane Doe","phone":"+919910023290","calls":{"total_dialed":4,"total_talk_time":620,"total_received":3,"total_notes":2,"last_call_made":"21st Dec 26 10:15 AM"}}],"meta":{"total":1}}
     */
    public function listContacts(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sort_by' => ['nullable', 'string', 'in:name,date_added,activity'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc'],
            'sortBy' => ['nullable', 'string', 'in:name,date_added,activity'],
            'sortDir' => ['nullable', 'string', 'in:asc,desc'],
        ]);
        $this->assertAssigneeName($request);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $this->assertMyCrmSyncAssignee($request, $tenant);

            return $this->proxyContacts(fn () => $this->myCrmSync->listContacts(
                $tenant,
                $this->queryWithoutLocalContext($request, $tenant),
                $user,
            ), $tenant, $user);
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyContacts(fn () => $this->zoho->listContacts(
                $tenant,
                $this->queryWithoutLocalContext($request, $tenant, except: ['sort_by', 'sort_dir', 'sortBy', 'sortDir'])
            ), $tenant, $user);
        }

        return $this->proxyContacts(fn () => $this->ghl->listContacts(
            $tenant,
            $this->queryWithoutLocalContext($request, $tenant, defaultLocationId: true, except: ['sort_by', 'sort_dir', 'sortBy', 'sortDir'])
        ), $tenant, $user);
    }

    /**
     * Search contacts
     *
     * SalesCaller contacts with view only turned on are returned only for the user they are assigned to. `meta.total` excludes the rest.
     *
     * @bodyParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     * @bodyParam query string Optional. Example: jane@example.com
     * @bodyParam pageLimit int Optional. Example: 20
     * @bodyParam assigned_to int Optional. **SalesCaller:** local user id. Returns only contacts assigned to that user. `assignedTo` is accepted as an alias. Example: 42
     * @bodyParam assigned_to_name string Optional. Full assignee name, letter case ignored. SalesCaller matches a local user. Zoho matches the CRM owner. GoHighLevel matches a location user. `assignedToName` is an alias. Example: Jane Doe
     * @bodyParam sort_by string Optional. **SalesCaller:** `name`, `date_added` (default), or `activity` (latest contact note). Example: name
     * @bodyParam sort_dir string Optional. **SalesCaller:** `asc` or `desc`. Example: asc
     * @bodyParam fields string Optional. **Zoho only:** comma-separated Contacts field API names forwarded to `/Contacts/search`. Example: First_Name,Last_Name,Email
     *
     * @response 200 {"contacts":[{"id":"550e8400-e29b-41d4-a716-446655440000","name":"Jane Doe","phone":"+919910023290","calls":{"total_dialed":4,"total_talk_time":620,"total_received":3,"total_notes":2,"last_call_made":"21st Dec 26 10:15 AM"}}],"total":1}
     */
    public function searchContacts(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $request->validate([
            'query' => ['nullable', 'string'],
            'pageLimit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sort_by' => ['nullable', 'string', 'in:name,date_added,activity'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc'],
            'sortBy' => ['nullable', 'string', 'in:name,date_added,activity'],
            'sortDir' => ['nullable', 'string', 'in:asc,desc'],
        ]);
        $this->assertAssigneeName($request);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $this->assertMyCrmSyncAssignee($request, $tenant);

            return $this->proxyContacts(fn () => $this->myCrmSync->searchContacts(
                $tenant,
                $this->bodyWithoutLocalContext($request, $tenant),
                $user,
            ), $tenant, $user);
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyContacts(fn () => $this->zoho->searchContacts(
                $tenant,
                $this->bodyWithoutLocalContext($request, $tenant, except: ['sort_by', 'sort_dir', 'sortBy', 'sortDir'])
            ), $tenant, $user);
        }

        return $this->proxyContacts(fn () => $this->ghl->searchContacts(
            $tenant,
            $this->bodyWithoutLocalContext($request, $tenant, defaultLocationId: true, except: ['sort_by', 'sort_dir', 'sortBy', 'sortDir'])
        ), $tenant, $user);
    }

    /**
     * Best-match contact by name
     *
     * Ranks SalesCaller contacts by how closely the display name matches a two- or three-word query.
     * Word order does not matter. Contacts with view only turned on are ranked only for the user they are assigned to.
     * Zoho and GoHighLevel return 422 because their contacts are not stored in full here.
     *
     * @bodyParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     * @bodyParam query string required Name text, one to three words. Example: Jane Marie Doe
     * @bodyParam limit int Optional. How many ranked contacts to return, 1–20. The first is `contact`; the rest are `alternatives`. Example: 5
     *
     * `score` is a match percentage from 0 to 100. 100 means the name matches the query exactly.
     *
     * @response 200 {"success":true,"contact":{"id":"550e8400-e29b-41d4-a716-446655440000","name":"Jane Marie Doe"},"score":100,"confident":true,"alternatives":[]}
     * @response 422 {"success":false,"message":"Best-match contact search is available for SalesCaller only. Zoho keeps contacts in Zoho CRM, so this app cannot rank the full contact list."}
     */
    public function matchContacts(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $request->validate([
            'query' => ['required', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        if (! CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $message = match (true) {
                $this->isZohoTenant($tenant) => 'Best-match contact search is available for SalesCaller only. Zoho keeps contacts in Zoho CRM, so this app cannot rank the full contact list.',
                CrmApiClientResolver::isGoHighLevelTenant($tenant) => 'Best-match contact search is available for SalesCaller only. GoHighLevel keeps contacts in GoHighLevel, so this app cannot rank the full contact list.',
                default => 'Best-match contact search is available for SalesCaller only.',
            };

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        return $this->proxyArray(function () use ($request, $tenant, $user) {
            [$json, $status] = $this->myCrmSync->matchContacts(
                $tenant,
                $this->bodyWithoutLocalContext($request, $tenant),
                $user,
            );

            return [$this->enrichNameMatch($tenant, $user, $json), $status];
        });
    }

    /**
     * List users
     *
     * @queryParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     */
    public function listUsers(Request $request): JsonResponse
    {
        ['tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $users = $this->fetchTenantIntegrationCrmUsers->mappedUsersOrEmpty($tenant);

            return response()->json([
                'users' => $users,
                'meta' => ['total' => count($users)],
            ]);
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->zoho->listUsers(
                $tenant,
                $this->queryWithoutLocalContext($request, $tenant)
            ));
        }

        return $this->proxy(fn () => $this->ghl->request(
            $tenant,
            'GET',
            '/users/',
            $this->queryWithoutLocalContext($request, $tenant, defaultLocationId: true)
        ));
    }

    /**
     * List Tags
     *
     * @queryParam user_id int required Local MysimConnect user id returned by OTP verification. Example: 1
     */
    public function listLocationTags(Request $request): JsonResponse
    {
        ['tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return $this->proxyArray(fn () => $this->myCrmSync->listLocationTags($tenant));
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->zoho->listLocationTags($tenant));
        }

        return $this->proxyArray(fn () => $this->ghl->listLocationTags($tenant));
    }

    /**
     * Contact categories for the authenticated company.
     *
     * SalesCaller returns the company's categories. Other CRMs return an empty list.
     *
     * @queryParam user_id int required Must match the authenticated user. Example: 1
     *
     * @response 200 {"categories":[{"id":1,"name":"Customer"}],"meta":{"total":1}}
     */
    public function listContactCategories(Request $request): JsonResponse
    {
        ['tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        if (! CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return response()->json([
                'categories' => [],
                'meta' => ['total' => 0],
            ]);
        }

        return $this->proxyArray(fn () => $this->myCrmSync->listContactCategories($tenant));
    }

    /**
     * Add, update, or remove contact tags
     *
     * @bodyParam user_id int required Local MysimConnect user id returned by OTP verification. Example: 1
     * @bodyParam contactid string required CRM contact id from list/search (GoHighLevel or Zoho). Example: 550e8400-e29b-41d4-a716-446655440000
     * @bodyParam tags string[] required Tag ids for the contact tag update. Example: ["tag_id_1","tag_id_2"]
     *
     * @response 200 {"tags":["sent whatsapp","friendly","hni"],"message":"tags updated","status":true}
     */
    public function addContactTags(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate([
            'contactid' => ['required', 'string'],
            'tags' => ['required', 'array', 'min:1'],
            'tags.*' => ['string'],
        ]);
        $contactId = trim($data['contactid']);

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactid' => ['The contactid field is required.'],
            ]);
        }

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return $this->proxyArray(fn () => $this->myCrmSync->addContactTags(
                $tenant,
                $contactId,
                $this->bodyWithoutLocalContext($request, $tenant, except: ['contactid']),
                $user,
            ));
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->zoho->addContactTags(
                $tenant,
                $contactId,
                $this->bodyWithoutLocalContext($request, $tenant, except: ['contactid'])
            ));
        }

        return $this->proxyArray(fn () => $this->ghl->addContactTags(
            $tenant,
            $contactId,
            $this->bodyWithoutLocalContext($request, $tenant, except: ['contactid'])
        ));
    }

    /**
     * Create contact
     *
     * @bodyParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     * @bodyParam firstName string optional Contact first name. Also accepts `first_name`. Example: Jane
     * @bodyParam lastName string optional Contact last name. Also accepts `last_name`. Example: Doe
     * @bodyParam email string optional Contact email. At least one of email or phone is required. Example: jane@example.com
     * @bodyParam phone string optional Contact phone. At least one of email or phone is required. Example: +919910023290
     * @bodyParam phone2 string optional Secondary contact phone. Example: +919910023291
     * @bodyParam companyName string optional Company name. Also accepts `company_name`. Example: Acme Corp
     * @bodyParam address string optional Street address. Example: 123 Main St
     * @bodyParam city string optional City. Example: Mumbai
     * @bodyParam state string optional State or province. Example: MH
     * @bodyParam postalCode string optional Postal or ZIP code. Also accepts `postal_code` or `pincode`. Example: 400001
     * @bodyParam country string optional Country. Example: IN
     * @bodyParam tags string[] optional Tag labels. Example: ["lead","vip"]
     * @bodyParam source string optional Lead source. Example: mobile app
     * @bodyParam assignedTo string optional Assigned user id in the integrated CRM. Also accepts `assigned_to`. Example: 5
     * @bodyParam viewOnly boolean optional **SalesCaller.** When true, the contact is listed only for the assigned user. Requires `assignedTo`. Also accepts `view_only`. Example: true
     *
     * @response 201 {"success":true,"status":true,"contact":{"id":"550e8400-e29b-41d4-a716-446655440000","name":"Jane Doe","phone":"+919910023290","email":"jane@example.com","city":"Mumbai","postalCode":"400001","viewOnly":false}}
     */
    public function createContact(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate($this->contactFieldInputRules());

        $email = trim((string) ($data['email'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));

        if ($email === '' && $phone === '') {
            throw ValidationException::withMessages([
                'email' => ['Either email or phone is required.'],
            ]);
        }

        $payload = $this->bodyWithoutLocalContext($request, $tenant);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return $this->proxyArray(fn () => $this->myCrmSync->createContact($tenant, $payload, $user));
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->zoho->createContact($tenant, $payload));
        }

        return $this->proxyArray(fn () => $this->ghl->createContact(
            $tenant,
            $this->bodyWithoutLocalContext($request, $tenant, defaultLocationId: true)
        ));
    }

    /**
     * Update contact
     *
     * @bodyParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     * @bodyParam contactId string required CRM contact id from list/search. Also accepts `contact`, `contact_id`, or `contactid`. Example: 550e8400-e29b-41d4-a716-446655440000
     * @bodyParam firstName string optional Contact first name. Also accepts `first_name`. Example: Jane
     * @bodyParam lastName string optional Contact last name. Also accepts `last_name`. Example: Doe
     * @bodyParam email string optional Contact email. Example: jane@example.com
     * @bodyParam phone string optional Contact phone. Example: +919910023290
     * @bodyParam phone2 string optional Secondary contact phone. Example: +919910023291
     * @bodyParam companyName string optional Company name. Also accepts `company_name`. Example: Acme Corp
     * @bodyParam address string optional Street address. Example: 123 Main St
     * @bodyParam city string optional City. Example: Mumbai
     * @bodyParam state string optional State or province. Example: MH
     * @bodyParam postalCode string optional Postal or ZIP code. Also accepts `postal_code` or `pincode`. Example: 400001
     * @bodyParam country string optional Country. Example: IN
     * @bodyParam tags string[] optional Tag labels. Example: ["lead","vip"]
     * @bodyParam source string optional Lead source. Example: mobile app
     * @bodyParam assignedTo string optional Assigned user id in the integrated CRM. Also accepts `assigned_to`. Example: 5
     * @bodyParam viewOnly boolean optional **SalesCaller.** When true, the contact is listed only for the assigned user. Requires `assignedTo`. Also accepts `view_only`. Omitted values are left unchanged. Example: true
     *
     * @response 200 {"success":true,"status":true,"contact":{"id":"550e8400-e29b-41d4-a716-446655440000","name":"Jane Doe","phone":"+919910023290","email":"jane@example.com","city":"Mumbai","postalCode":"400001","viewOnly":true}}
     */
    public function updateContact(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate(array_merge(
            $this->contactIdInputRules(),
            $this->contactFieldInputRules(),
        ));
        $contactId = $this->resolvedContactIdFromData($data);

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactId' => ['The contactId field is required.'],
            ]);
        }

        $payload = $this->bodyWithoutLocalContext($request, $tenant, except: [
            'contactId',
            'contact',
            'contact_id',
            'contactid',
        ]);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return $this->proxyArray(fn () => $this->myCrmSync->updateContact($tenant, $contactId, $payload, $user));
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->zoho->updateContact($tenant, $contactId, $payload));
        }

        return $this->proxyArray(fn () => $this->ghl->updateContact($tenant, $contactId, $payload));
    }

    /**
     * Delete contact
     *
     * @bodyParam user_id int required Must match the authenticated user (same as OTP verify response). Example: 1
     * @bodyParam contactId string required CRM contact id from list/search. Also accepts `contact`, `contact_id`, or `contactid`. Example: 550e8400-e29b-41d4-a716-446655440000
     *
     * @response 200 {"success":true,"status":true,"message":"Contact deleted.","contactId":"550e8400-e29b-41d4-a716-446655440000"}
     */
    public function deleteContact(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        abort_unless($user->canDeleteContacts(), 403, 'Contact deletion is not allowed.');

        $data = $request->validate($this->contactIdInputRules());
        $contactId = $this->resolvedContactIdFromData($data);

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactId' => ['The contactId field is required.'],
            ]);
        }

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return $this->proxyArray(fn () => $this->myCrmSync->deleteContact($tenant, $contactId, $user));
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->zoho->deleteContact($tenant, $contactId));
        }

        return $this->proxyArray(fn () => $this->ghl->deleteContact($tenant, $contactId));
    }

    /**
     * List contact notes
     *
     * @queryParam user_id int required Local MysimConnect user id returned by OTP verification. Example: 1
     * @queryParam contactId string required CRM contact id from list/search (GoHighLevel or Zoho). Example: 550e8400-e29b-41d4-a716-446655440000
     *
     * @response 200 {"success":true,"status":true,"notes":[{"id":"ZuYmxcy8lNxQyFEJWurd","body":"Call: INCOMING\nNumber: +919910023290\nContact: Ankur Wadhawan\nDuration: 18s\nAt: 2026-05-06 02:46:31","attachments":[],"title":"","user_name":"Excellanto Developers","userId":"TlWn93srwc6WyxUYy98a","contactId":"8YoUU2pqEmnI8AoTSLhR","dateAdded":"2026-05-05T21:16:56.211Z","dateUpdated":""}],"meta":{}}
     */
    public function listContactNotes(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate([
            'contactId' => ['nullable', 'string'],
            'contact' => ['nullable', 'string'],
            'contact_id' => ['nullable', 'string'],
            'contactid' => ['nullable', 'string'],
        ]);
        $contactId = trim((string) (
            $data['contactId']
                ?? $data['contact']
                ?? $data['contact_id']
                ?? $data['contactid']
                ?? ''
        ));

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactId' => ['The contactId field is required.'],
            ]);
        }

        $noteDefaults = [
            'contactId' => $contactId,
            'userNamesById' => $this->integratedUserNamesById($tenant),
        ];

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return $this->proxyArray(fn () => $this->enrichedContactNotes(
                $tenant,
                $user,
                $this->myCrmSync->listContactNotes($tenant, $contactId, $noteDefaults)
            ));
        }

        if ($this->isZohoTenant($tenant)) {
            return $this->proxyArray(fn () => $this->enrichedContactNotes(
                $tenant,
                $user,
                $this->zoho->listContactNotes(
                    $tenant,
                    $contactId,
                    $this->queryWithoutLocalContext($request, $tenant, except: ['contactId', 'contact', 'contact_id', 'contactid']),
                    $noteDefaults
                )
            ));
        }

        return $this->proxyArray(fn () => $this->enrichedContactNotes(
            $tenant,
            $user,
            $this->ghl->listContactNotes($tenant, $contactId, $noteDefaults)
        ));
    }

    /**
     * Create contact note
     *
     * @bodyParam user_id int required Local MysimConnect user id returned by OTP verification. Must be mapped to an integrated CRM user (`intsysuser`); that id is sent to GoHighLevel (`userId`) or Zoho (`Owner.id`). Example: 1
     * @bodyParam contactId string required CRM contact id from list/search (GoHighLevel or Zoho). Example: 550e8400-e29b-41d4-a716-446655440000
     * @bodyParam body string required Note text. Example: Prospect wanted to schedule call on Friday at 11:30 AM
     * @bodyParam urls string[] optional Attachment URLs. Example: ["https://your-s3-bucket.com/uploads/audio_brief.mp3"]
     * @bodyParam reminder_at string optional ISO 8601 time. When set, saves a MysimConnect reminder on the new note for the authenticated user. Send null or omit to skip. Example: 2026-10-03T10:00:00+05:30
     * @bodyParam contact_name string optional Contact display name stored on the reminder when the CRM contact is not local. Example: Jane Doe
     *
     * @response 200 {"success":true,"status":true,"notes":[{"id":"ZuYmxcy8lNxQyFEJWurd","body":"Prospect wanted to schedule call on Friday at 11:30 AM","attachments":["https://your-s3-bucket.com/uploads/audio_brief.mp3"],"title":"","user_name":"Excellanto Developers","userId":"1303041000000453001","contactId":"1303041000000523005","dateAdded":"2026-05-05T21:16:56.211Z","dateUpdated":""}]}
     */
    public function createContactNote(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate([
            'contactId' => ['required', 'string'],
            'body' => ['required', 'string'],
            'urls' => ['sometimes', 'nullable', 'array'],
            'urls.*' => ['string', 'url'],
            'reminder_at' => ['sometimes', 'nullable', 'date'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $contactId = trim($data['contactId']);

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactId' => ['The contactId field is required.'],
            ]);
        }

        $integratedUserId = $this->requireIntegratedUserId($user, $tenant);
        $payload = $this->contactNoteCreatePayload($data, $integratedUserId);

        $noteActorDefaults = $this->contactNoteResponseDefaults($user, $tenant, $contactId, overrideOwner: true);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $response = $this->proxyArray(fn () => $this->myCrmSync->createContactNote(
                $tenant,
                $contactId,
                $payload,
                $user,
                $noteActorDefaults
            ), withoutMeta: true, latestNoteOnly: true);
        } elseif ($this->isZohoTenant($tenant)) {
            $response = $this->proxyArray(fn () => $this->zoho->createContactNote(
                $tenant,
                $contactId,
                $payload,
                $noteActorDefaults
            ), withoutMeta: true, latestNoteOnly: true);
        } else {
            $response = $this->proxyArray(fn () => $this->ghl->createContactNote(
                $tenant,
                $contactId,
                $payload,
                $noteActorDefaults
            ), withoutMeta: true, latestNoteOnly: true);
        }

        return $this->respondWithNoteReminder($response, $user, $contactId, $request);
    }

    /**
     * Update contact note
     *
     * @bodyParam noteid string required CRM note id. Example: f47ac10b-58cc-4372-a567-0e02b2c3d479
     * @bodyParam contactId string required CRM contact id from list/search (GoHighLevel or Zoho). Example: 550e8400-e29b-41d4-a716-446655440000
     * @bodyParam user_id int required Local MysimConnect user id returned by OTP verification. Example: 1
     * @bodyParam body string required Note text. Example: Updated text.
     * @bodyParam urls string[] required Attachment URLs. Example: ["https://your-s3-bucket.com/uploads/audio_brief.mp3"]
     * @bodyParam reminder_at string optional ISO 8601 time for the authenticated user's reminder on this note. Send null or an empty string to clear it. Omit to leave an existing reminder unchanged. Example: 2026-10-03T10:00:00+05:30
     * @bodyParam contact_name string optional Contact display name stored on the reminder. Example: Jane Doe
     */
    public function updateContactNote(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate(array_merge(
            $this->noteIdInputRules(),
            $this->contactIdInputRules(),
            [
                'body' => ['required', 'string'],
                'urls' => ['required', 'array'],
                'urls.*' => ['string', 'url'],
                'reminder_at' => ['sometimes', 'nullable', 'date'],
                'contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            ]
        ));
        $contactId = $this->resolvedContactIdFromData($data);
        $noteId = $this->resolvedNoteIdFromData($data);

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactId' => ['The contactId field is required.'],
            ]);
        }

        if ($noteId === '') {
            throw ValidationException::withMessages([
                'noteid' => ['The noteid field is required.'],
            ]);
        }

        $payload = $this->contactNoteCreatePayload($data);

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $response = $this->proxyArray(fn () => $this->myCrmSync->updateContactNote(
                $tenant,
                $contactId,
                $noteId,
                $payload,
                $this->contactNoteResponseDefaults($user, $tenant, $contactId, now()->toISOString())
            ), withoutMeta: true, noteId: $noteId);
        } elseif ($this->isZohoTenant($tenant)) {
            $response = $this->proxyArray(fn () => $this->zoho->updateContactNote(
                $tenant,
                $contactId,
                $noteId,
                $payload
            ), withoutMeta: true, noteId: $noteId);
        } else {
            $response = $this->proxyArray(fn () => $this->ghl->updateContactNote(
                $tenant,
                $contactId,
                $noteId,
                $payload,
                $this->contactNoteResponseDefaults($user, $tenant, $contactId, now()->toISOString())
            ), withoutMeta: true, noteId: $noteId);
        }

        return $this->respondWithNoteReminder($response, $user, $contactId, $request);
    }

    /**
     * Delete contact note
     *
     * @bodyParam noteid string required CRM note id. Also accepts `noteId`, `note_id`, or `id`. Example: f47ac10b-58cc-4372-a567-0e02b2c3d479
     * @bodyParam user_id int required Local MysimConnect user id returned by OTP verification. Example: 1
     * @bodyParam contactId string required CRM contact id from list/search (GoHighLevel or Zoho). Also accepts `contact`, `contact_id`, or `contactid`. Example: 550e8400-e29b-41d4-a716-446655440000
     */
    public function deleteContactNote(Request $request): JsonResponse
    {
        ['tenant' => $tenant] = $this->resolveAuthenticatedContext($request);

        $data = $request->validate(array_merge(
            $this->noteIdInputRules(),
            $this->contactIdInputRules(),
        ));
        $contactId = $this->resolvedContactIdFromData($data);
        $noteId = $this->resolvedNoteIdFromData($data);

        if ($contactId === '') {
            throw ValidationException::withMessages([
                'contactId' => ['The contactId field is required.'],
            ]);
        }

        if ($noteId === '') {
            throw ValidationException::withMessages([
                'noteid' => ['The noteid field is required.'],
            ]);
        }

        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            $response = $this->proxyArray(fn () => $this->myCrmSync->deleteContactNote($tenant, $contactId, $noteId));
        } elseif ($this->isZohoTenant($tenant)) {
            $response = $this->proxyArray(fn () => $this->zoho->deleteContactNote($tenant, $noteId));
        } else {
            $response = $this->proxy(fn () => $this->ghl->request(
                $tenant,
                'DELETE',
                "/contacts/{$contactId}/notes/{$noteId}"
            ));
        }

        if ($response->getStatusCode() < 400) {
            $this->reminders->deleteForNote((int) $tenant->id, $noteId);
        }

        return $response;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function noteIdInputRules(): array
    {
        return [
            'noteid' => ['nullable', 'string'],
            'noteId' => ['nullable', 'string'],
            'note_id' => ['nullable', 'string'],
            'id' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function contactFieldInputRules(): array
    {
        return [
            'firstName' => ['nullable', 'string', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'lastName' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'phone2' => ['nullable', 'string', 'max:64'],
            'phone_2' => ['nullable', 'string', 'max:64'],
            'companyName' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'postalCode' => ['nullable', 'string', 'max:50'],
            'postal_code' => ['nullable', 'string', 'max:50'],
            'pincode' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:255'],
            'assignedTo' => ['nullable', 'string', 'max:255'],
            'assigned_to' => ['nullable', 'string', 'max:255'],
            'viewOnly' => ['nullable', 'boolean'],
            'view_only' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:255'],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function contactIdInputRules(): array
    {
        return [
            'contactId' => ['nullable', 'string'],
            'contact' => ['nullable', 'string'],
            'contact_id' => ['nullable', 'string'],
            'contactid' => ['nullable', 'string'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvedNoteIdFromData(array $data): string
    {
        return trim((string) (
            $data['noteid']
                ?? $data['noteId']
                ?? $data['note_id']
                ?? $data['id']
                ?? ''
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvedContactIdFromData(array $data): string
    {
        return trim((string) (
            $data['contactId']
                ?? $data['contact']
                ?? $data['contact_id']
                ?? $data['contactid']
                ?? ''
        ));
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function contextRules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array{user: User, tenant: Tenant}
     */
    private function resolveAuthenticatedContext(Request $request): array
    {
        $data = $request->validate($this->contextRules());

        $authenticated = $request->user();
        if (! $authenticated instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        if ((int) $data['user_id'] !== $authenticated->id) {
            throw ValidationException::withMessages([
                'user_id' => ['The user_id does not match the authenticated user.'],
            ]);
        }

        $user = User::query()
            ->with('tenant')
            ->whereKey($authenticated->id)
            ->firstOrFail();

        $tenant = $user->tenant;

        if ($tenant === null) {
            throw ValidationException::withMessages([
                'user_id' => ['The selected user is not linked to a tenant.'],
            ]);
        }

        $tenantIntegration = is_array($tenant->integration) ? $tenant->integration : [];

        if (! CrmApiClientResolver::isSupportedTenant($tenant)) {
            throw ValidationException::withMessages([
                'user_id' => ['The selected user tenant is not configured for a supported CRM API integration.'],
            ]);
        }

        return ['user' => $user, 'tenant' => $tenant];
    }

    private function isZohoTenant(Tenant $tenant): bool
    {
        return CrmApiClientResolver::isZohoTenant($tenant);
    }

    private function requireIntegratedUserId(User $user, Tenant $tenant): string
    {
        if (CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            return (string) $user->id;
        }

        $integratedUserId = trim((string) ($user->intsysuser ?? ''));

        if ($integratedUserId === '') {
            throw ValidationException::withMessages([
                'user_id' => ['This user is not linked to an integrated system user. Map intsysuser before creating notes.'],
            ]);
        }

        return $integratedUserId;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{body: string, userId?: string}
     */
    private function contactNoteCreatePayload(array $data, ?string $integratedUserId = null): array
    {
        $body = trim((string) $data['body']);
        $urls = [];

        foreach (($data['urls'] ?? []) as $url) {
            $url = trim((string) $url);

            if ($url !== '') {
                $urls[] = $url;
            }
        }

        if ($urls !== []) {
            $body = trim($body."\n\n".implode("\n", $urls));
        }

        $payload = ['body' => $body];

        if ($integratedUserId !== null && $integratedUserId !== '') {
            $payload['userId'] = $integratedUserId;
        }

        return $payload;
    }

    /**
     * @return array{user_name: string, userId: string, contactId: string, overrideOwner?: bool, dateUpdated?: string}
     */
    private function contactNoteResponseDefaults(
        User $user,
        Tenant $tenant,
        string $contactId,
        ?string $dateUpdated = null,
        bool $overrideOwner = false,
    ): array {
        $integratedUserId = CrmApiClientResolver::isMyCrmSyncTenant($tenant)
            ? (string) $user->id
            : trim((string) ($user->intsysuser ?? ''));
        $profile = $this->resolvedIntegratedUserProfile($user, $tenant);

        $defaults = [
            'user_name' => trim((string) ($profile['name'] ?? '')) !== ''
                ? (string) $profile['name']
                : (string) $user->name,
            'userId' => $integratedUserId,
            'contactId' => $contactId,
        ];

        if ($overrideOwner) {
            $defaults['overrideOwner'] = true;
        }

        if ($dateUpdated !== null) {
            $defaults['dateUpdated'] = $dateUpdated;
        }

        return $defaults;
    }

    /**
     * @return array<string, string>
     */
    private function integratedUserNamesById(Tenant $tenant): array
    {
        $map = [];

        foreach ($this->fetchTenantIntegrationCrmUsers->mappedUsersOrEmpty($tenant) as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($id !== '' && $name !== '') {
                $map[$id] = $name;
            }
        }

        return $map;
    }

    /**
     * @return array{name: string, email: string, id: string}|null
     */
    private function resolvedIntegratedUserProfile(User $user, Tenant $tenant): ?array
    {
        $externalId = CrmApiClientResolver::isMyCrmSyncTenant($tenant)
            ? (string) $user->id
            : trim((string) ($user->intsysuser ?? ''));

        if ($externalId === '') {
            return null;
        }

        foreach ($this->fetchTenantIntegrationCrmUsers->mappedUsersOrEmpty($tenant) as $row) {
            if ((string) ($row['id'] ?? '') !== $externalId) {
                continue;
            }

            return [
                'id' => $externalId,
                'name' => (string) ($row['name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
            ];
        }

        return null;
    }

    /**
     * List and search accept the assignee's full name for every integration.
     */
    private function assertAssigneeName(Request $request): void
    {
        $data = $request->validate([
            'assigned_to_name' => ['nullable', 'string', 'max:255'],
            'assignedToName' => ['nullable', 'string', 'max:255'],
        ]);

        $primary = trim((string) ($data['assigned_to_name'] ?? ''));
        $alias = trim((string) ($data['assignedToName'] ?? ''));

        if ($primary !== '' && $alias !== '' && mb_strtolower($primary, 'UTF-8') !== mb_strtolower($alias, 'UTF-8')) {
            throw ValidationException::withMessages([
                'assigned_to_name' => ['assigned_to_name and assignedToName must be the same name.'],
            ]);
        }
    }

    /**
     * SalesCaller list and search accept a local user id and return only that user's contacts.
     */
    private function assertMyCrmSyncAssignee(Request $request, Tenant $tenant): void
    {
        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'assignedTo' => ['nullable', 'integer', 'min:1'],
        ]);

        $assignedTo = $data['assigned_to'] ?? null;
        $assignedToAlias = $data['assignedTo'] ?? null;

        if ($assignedTo !== null && $assignedToAlias !== null && (int) $assignedTo !== (int) $assignedToAlias) {
            throw ValidationException::withMessages([
                'assigned_to' => ['assigned_to and assignedTo must be the same user.'],
            ]);
        }

        $assigneeId = (int) ($assignedTo ?? $assignedToAlias ?? 0);

        if ($assigneeId <= 0) {
            return;
        }

        $belongsToTenant = User::query()
            ->whereKey($assigneeId)
            ->where('tenant_id', $tenant->id)
            ->exists();

        if (! $belongsToTenant) {
            throw ValidationException::withMessages([
                'assigned_to' => ['The selected user does not belong to this company.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function queryWithoutLocalContext(Request $request, Tenant $tenant, bool $defaultLocationId = false, array $except = []): array
    {
        $query = $request->except([
            'user_id',
            'integrated_system',
            'Integrated_system',
            'locationId',
            ...$except,
        ]);

        if ($defaultLocationId) {
            $query['locationId'] = $this->ghl->defaultLocationId($tenant);
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyWithoutLocalContext(Request $request, Tenant $tenant, bool $defaultLocationId = false, array $except = []): array
    {
        $body = $request->except([
            'user_id',
            'integrated_system',
            'Integrated_system',
            'locationId',
            ...$except,
        ]);

        if ($defaultLocationId) {
            $body['locationId'] = $this->ghl->defaultLocationId($tenant);
        }

        return $body;
    }

    /**
     * @param  callable(): Response  $request
     */
    private function proxy(callable $request): JsonResponse
    {
        try {
            $response = $request();
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $status = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 502;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'GoHighLevel request failed.',
            ], $status);
        }

        $json = $response->json();

        return response()->json(
            is_array($json) ? $json : ['raw' => $response->body()],
            $response->status()
        );
    }

    /**
     * @param  array{0: array<string, mixed>, 1: int}  $result
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function enrichedContactNotes(Tenant $tenant, User $user, array $result): array
    {
        [$json, $status] = $result;
        $json = $this->contactNoteListEnricher->enrich($tenant, $json);
        $json = $this->reminders->decorateNotesPayload($user, $json);

        return [$json, $status];
    }

    private function respondWithNoteReminder(
        JsonResponse $response,
        User $user,
        string $contactId,
        Request $request,
    ): JsonResponse {
        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $json = $response->getData(true);
        if (! is_array($json)) {
            return $response;
        }

        if ($request->exists('reminder_at')) {
            $note = $json['notes'][0] ?? null;
            $noteId = is_array($note) ? trim((string) ($note['id'] ?? '')) : '';
            if ($noteId !== '' && $user->tenant_id !== null) {
                $this->reminders->syncPendingForNote(
                    (int) $user->tenant_id,
                    $user,
                    $contactId,
                    $noteId,
                    $request->input('reminder_at'),
                    (string) $request->input('body', ''),
                    $request->input('contact_name'),
                );
            }
        }

        $json = $this->reminders->decorateNotesPayload($user, $json);

        return response()->json($json, $response->getStatusCode());
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enrichNameMatch(Tenant $tenant, User $user, array $payload): array
    {
        if (is_array($payload['contact'] ?? null)) {
            $payload['contact']['calls'] = $this->contactCallStats->statsForContact($tenant, $user, $payload['contact']);
        }

        $alternatives = $payload['alternatives'] ?? [];

        if (! is_array($alternatives)) {
            return $payload;
        }

        foreach ($alternatives as $index => $alternative) {
            if (! is_array($alternative) || ! is_array($alternative['contact'] ?? null)) {
                continue;
            }

            $alternatives[$index]['contact']['calls'] = $this->contactCallStats->statsForContact(
                $tenant,
                $user,
                $alternative['contact']
            );
        }

        $payload['alternatives'] = $alternatives;

        return $payload;
    }

    /**
     * @param  callable(): array{0: array<string, mixed>, 1: int}  $request
     */
    private function proxyContacts(callable $request, Tenant $tenant, User $user): JsonResponse
    {
        return $this->proxyArray(function () use ($request, $tenant, $user) {
            [$json, $status] = $request();

            return [$this->contactCallStats->enrichContactsEnvelope($tenant, $user, $json), $status];
        });
    }

    /**
     * @param  callable(): array{0: array<string, mixed>, 1: int}  $request
     */
    private function proxyArray(
        callable $request,
        bool $withoutMeta = false,
        bool $latestNoteOnly = false,
        ?string $noteId = null
    ): JsonResponse {
        try {
            [$json, $status] = $request();
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $status = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 502;

            return response()->json([
                'success' => false,
                'status' => false,
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'CRM request failed.',
            ], $status);
        }

        if ($withoutMeta) {
            unset($json['meta']);
        }

        if ($noteId !== null) {
            $json = $this->withOnlyNoteId($json, $noteId);
        } elseif ($latestNoteOnly) {
            $json = $this->withLatestNoteOnly($json);
        }

        return response()->json($json, $status);
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function withOnlyNoteId(array $json, string $noteId): array
    {
        $notes = $json['notes'] ?? [];

        if (! is_array($notes) || $notes === []) {
            $json['notes'] = [];

            return $json;
        }

        $json['notes'] = array_values(array_filter($notes, function (mixed $note) use ($noteId): bool {
            return is_array($note) && (string) ($note['id'] ?? '') === $noteId;
        }));

        return $json;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function withLatestNoteOnly(array $json): array
    {
        $notes = $json['notes'] ?? [];

        if (! is_array($notes) || $notes === []) {
            $json['notes'] = [];

            return $json;
        }

        $ranked = [];
        foreach (array_values($notes) as $index => $note) {
            if (! is_array($note)) {
                continue;
            }

            $timestamp = strtotime((string) ($note['dateAdded'] ?? $note['dateUpdated'] ?? ''));

            $ranked[] = [
                'note' => $note,
                'timestamp' => $timestamp === false ? 0 : $timestamp,
                'index' => $index,
            ];
        }

        usort($ranked, function (array $left, array $right): int {
            $byDate = $right['timestamp'] <=> $left['timestamp'];

            return $byDate !== 0 ? $byDate : $left['index'] <=> $right['index'];
        });

        $json['notes'] = isset($ranked[0]) ? [$ranked[0]['note']] : [];

        return $json;
    }
}
