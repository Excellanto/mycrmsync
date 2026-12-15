<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\Connectors\MyCrmSync\MyCrmSyncCrmUsersConnector;
use App\Integrations\CrmApiClientResolver;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\TalkTimeReportService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(
        private TalkTimeReportService $talkTime,
    ) {}

    public function index(): \Illuminate\Http\RedirectResponse
    {
        $this->authorizeReports();

        return redirect()->route('admin.reports.talk-time');
    }

    public function talkTime(Request $request): Response
    {
        $this->authorizeReports();

        /** @var User $viewer */
        $viewer = Auth::user();
        $tenantId = $this->resolveTenantId($request, $viewer);

        $usersQuery = User::query()
            ->select('id', 'name', 'email', 'tenant_id')
            ->where('tenant_id', $tenantId)
            ->orderBy('name');

        $filters = [
            'tenant_id' => $viewer->isMaster() ? (string) $tenantId : '',
            'user_id' => $request->filled('user_id') ? (string) $request->integer('user_id') : '',
            'start_date' => $request->string('start_date')->toString() ?: '',
            'end_date' => $request->string('end_date')->toString() ?: '',
        ];

        $report = null;
        $subject = null;

        if ($filters['user_id'] !== '' && $filters['start_date'] !== '' && $filters['end_date'] !== '') {
            $subject = $this->resolveSubjectUser((int) $filters['user_id'], $tenantId);
            [$start, $end] = $this->periodBounds($filters['start_date'], $filters['end_date']);
            $report = $this->talkTime->build($subject, $start, $end);
        }

        $tenant = Tenant::query()->find($tenantId);

        return Inertia::render('Admin/Reports/TalkTime', [
            'filters' => $filters,
            'tenants' => $viewer->isMaster() ? $this->myCrmSyncTenants() : null,
            'users' => $usersQuery->get(),
            'report' => $report,
            'subject' => $subject ? [
                'id' => $subject->id,
                'name' => $subject->name,
                'email' => $subject->email,
            ] : null,
            'company_name' => $tenant?->company_name,
            'locked_reports' => $this->lockedReports(),
        ]);
    }

    public function talkTimePdf(Request $request): HttpResponse
    {
        $this->authorizeReports();

        /** @var User $viewer */
        $viewer = Auth::user();
        $tenantId = $this->resolveTenantId($request, $viewer);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $subject = $this->resolveSubjectUser((int) $validated['user_id'], $tenantId);
        [$start, $end] = $this->periodBounds($validated['start_date'], $validated['end_date']);
        $report = $this->talkTime->build($subject, $start, $end);
        $tenant = Tenant::query()->find($tenantId);

        $html = view('reports.talk-time-pdf', [
            'companyName' => $tenant?->company_name ?? 'Company',
            'subject' => $subject,
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
            'report' => $report,
        ])->render();

        $options = new Options;
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $subject->name) ?: 'user');
        $filename = sprintf(
            'talk-time-%s-%s-to-%s.pdf',
            trim($slug, '-'),
            $start->toDateString(),
            $end->toDateString(),
        );

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function authorizeReports(): void
    {
        /** @var User $user */
        $user = Auth::user();

        if (! $user->can('reports.view') && ! $user->isMaster()) {
            abort(403);
        }
    }

    private function resolveTenantId(Request $request, User $user): int
    {
        if ($user->isMaster()) {
            $tenantId = $request->integer('tenant_id');

            if ($tenantId <= 0) {
                $first = $this->myCrmSyncTenants()->first();

                if ($first === null) {
                    throw ValidationException::withMessages([
                        'tenant_id' => ['No SalesCaller tenants are configured.'],
                    ]);
                }

                return (int) $first->id;
            }

            $this->assertMyCrmSyncTenantId($tenantId);

            return $tenantId;
        }

        if ($user->tenant_id === null) {
            abort(403, 'Your account is not linked to a tenant.');
        }

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        if (! CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            abort(403, 'Reports are available for SalesCaller companies only.');
        }

        return (int) $user->tenant_id;
    }

    private function resolveSubjectUser(int $userId, int $tenantId): User
    {
        $subject = User::query()
            ->whereKey($userId)
            ->where('tenant_id', $tenantId)
            ->first();

        if ($subject === null) {
            throw ValidationException::withMessages([
                'user_id' => ['Selected user was not found for this company.'],
            ]);
        }

        return $subject;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodBounds(string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end_date' => ['End date must be on or after the start date.'],
            ]);
        }

        if ($start->diffInDays($end) > 366) {
            throw ValidationException::withMessages([
                'end_date' => ['Date range cannot exceed 366 days.'],
            ]);
        }

        return [$start, $end];
    }

    private function assertMyCrmSyncTenantId(int $tenantId): void
    {
        $tenant = Tenant::query()->findOrFail($tenantId);
        if (! CrmApiClientResolver::isMyCrmSyncTenant($tenant)) {
            abort(403, 'Reports are available for SalesCaller companies only.');
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Tenant>
     */
    private function myCrmSyncTenants()
    {
        return Tenant::query()
            ->where('integration->slug', MyCrmSyncCrmUsersConnector::integrationSlug())
            ->select('id', 'company_name')
            ->orderBy('company_name')
            ->get();
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function lockedReports(): array
    {
        return [
            ['key' => 'call-activity', 'label' => 'Call activity'],
            ['key' => 'missed-follow-up', 'label' => 'Missed follow-up'],
            ['key' => 'contact-interaction', 'label' => 'Contact interaction'],
            ['key' => 'recordings', 'label' => 'Recordings'],
            ['key' => 'tasks-reminders', 'label' => 'Tasks & reminders'],
            ['key' => 'system-activity', 'label' => 'System activity'],
        ];
    }
}
