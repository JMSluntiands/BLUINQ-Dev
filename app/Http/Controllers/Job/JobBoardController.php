<?php

namespace App\Http\Controllers\Job;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDraftingRequestFormRequest;
use App\Http\Requests\StoreDraftingRequestRevisionRequest;
use App\Http\Requests\UpdateDraftingRequestAssignmentRequest;
use App\Http\Requests\UpdateDraftingRequestBoardFieldsRequest;
use App\Models\BuildingClass;
use App\Models\CrmCategory;
use App\Models\DraftingRequest;
use App\Models\DraftingRequestActivity;
use App\Models\DraftingRequestAssignment;
use App\Models\ExternalWallConstruction;
use App\Models\RoofType;
use App\Models\SdaType;
use App\Models\StoreyLevel;
use App\Models\User;
use App\Services\DraftingRequestBoardService;
use App\Services\DraftingRequestReviewService;
use App\Services\DraftingRequestSubmissionService;
use App\Support\AppClock;
use App\Support\ClientFormOptions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class JobBoardController extends Controller
{
    public function __construct(
        private DraftingRequestBoardService $board,
        private DraftingRequestReviewService $review,
        private DraftingRequestSubmissionService $submission,
    ) {}

    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('job.list', $request->query());
    }

    public function list(Request $request): Response
    {
        return $this->renderBoard($request, [
            'board' => 'apm',
        ]);
    }

    public function designList(Request $request): Response
    {
        return $this->renderBoard($request, [
            'pageTitle' => 'Design Project Management',
            'pageDescription' => 'All design jobs on the project board, grouped by status.',
            'searchRoute' => 'design.list',
            'statusGroupOptions' => DraftingRequest::designListStatusOptions(),
            'showAddFromMasterlist' => true,
            'showPendingRequests' => false,
            'forwardPermission' => 'design.list.view',
            'board' => 'design',
        ]);
    }

    /**
     * @param  array{
     *     pageTitle?: string,
     *     pageDescription?: string|null,
     *     searchRoute?: string,
     *     statusFilter?: list<string>|null,
     *     statusGroupOptions?: array<string, string>|null,
     *     showAddFromMasterlist?: bool,
     *     showPendingRequests?: bool,
     *     forwardPermission?: string,
     *     board?: string,
     *     groupByStatus?: bool,
     * }  $options
     */
    private function renderBoard(Request $request, array $options = []): Response
    {
        $this->submission->returnOrphanApmJobsToMasterlist($request->user());

        $filters = $this->board->resolveListFilters($request);
        $groupByStatus = $options['groupByStatus'] ?? true;
        $statusFilter = $options['statusFilter'] ?? null;
        $showAddFromMasterlist = $options['showAddFromMasterlist'] ?? true;
        $showPendingRequests = $options['showPendingRequests'] ?? true;
        $board = ($options['board'] ?? 'apm') === 'design' ? 'design' : 'apm';
        $statusGroupOptions = $this->formatStatusOptionList(
            $options['statusGroupOptions'] ?? DraftingRequest::jobListStatusOptions(),
        );

        $query = $this->board->baseQuery($request, $board);
        if (is_array($statusFilter) && $statusFilter !== []) {
            $query->whereIn('status', $statusFilter);
        }
        $this->board->applySearch($query, $filters['search']);
        $this->board->applyBoardSort($query, $filters['sort'], $filters['direction']);

        $user = $request->user();
        $canReviewPublicRequests = $showPendingRequests
            && ($user?->hasPermission('job.drafting-request.review') ?? false);
        $canForwardFromMasterlist = $showAddFromMasterlist
            && ($user?->canAddBoardItem() ?? false);
        $canAddRevision = $user?->hasPermission('job.drafting.revision.add') ?? false;
        $formatRow = function (DraftingRequest $row) use ($request, $canAddRevision) {
            $formatted = $this->board->formatBoardRow($row);
            $formatted['can_assign'] = $this->board->canAssignStaff($request, $row);
            $formatted['can_add_revision'] = $canAddRevision
                && $this->board->canAssignStaff($request, $row);

            return $formatted;
        };

        return Inertia::render('Job/Board', [
            'jobs' => (clone $query)
                ->paginate($filters['per_page'])
                ->through($formatRow)
                ->withQueryString(),
            'paginatedStatusGroups' => $groupByStatus
                ? $this->paginateStatusGroups(
                    $query,
                    $filters['per_page'],
                    $statusGroupOptions,
                    $formatRow,
                    $board,
                )
                : [],
            'filters' => $filters,
            'pageTitle' => $options['pageTitle'] ?? 'Archi Project Management',
            'pageDescription' => $options['pageDescription'] ?? null,
            'searchRoute' => $options['searchRoute'] ?? 'job.list',
            'board' => $board,
            'canViewAllRequests' => $user?->hasPermission('job.list.view') ?? false,
            'canReviewPublicRequests' => $canReviewPublicRequests,
            'canForwardFromMasterlist' => $canForwardFromMasterlist,
            'showAddFromMasterlist' => $showAddFromMasterlist,
            'showPendingRequests' => $showPendingRequests,
            'masterlistCandidates' => $canForwardFromMasterlist
                ? $this->masterlistCandidatesForBoard($request, $board)
                : [],
            'pendingRequests' => $canReviewPublicRequests
                ? $this->review->pendingQuery()
                    ->limit(50)
                    ->get()
                    ->map(fn (DraftingRequest $row) => $this->review->formatPendingRow($row))
                    ->values()
                    ->all()
                : [],
            'assignableUsers' => $this->board->assignableUsers(),
            'draftingSlotCount' => $this->board->draftingSlotCount(),
            'checkingSlotCount' => $this->board->checkingSlotCount(),
            'statusOptions' => $this->formatStatusOptionList(
                DraftingRequest::jobBoardStatusOptions(),
            ),
            'statusGroupOptions' => $statusGroupOptions,
            'categoryOptions' => CrmCategory::query()
                ->selectable()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (CrmCategory $row) => [
                    'id' => $row->id,
                    'code' => $row->code ?: $row->name,
                    'name' => $row->name,
                ])
                ->values()
                ->all(),
            'groupByStatus' => $groupByStatus,
            'jobListSections' => [],
        ]);
    }

    /**
     * @param  Builder<DraftingRequest>  $query
     * @param  array<int, array{value: string, label: string}>  $statusGroupOptions
     * @param  callable(DraftingRequest): array<string, mixed>  $formatRow
     * @return array<int, array{status: string, label: string, pagination: \Illuminate\Pagination\LengthAwarePaginator}>
     */
    private function paginateStatusGroups(
        Builder $query,
        int $perPage,
        array $statusGroupOptions,
        callable $formatRow,
        string $board = 'apm',
    ): array {
        return collect($statusGroupOptions)
            ->map(function (array $option) use ($query, $perPage, $formatRow, $board): array {
                $pageName = 'page_'.$option['value'];
                $groupQuery = (clone $query)->tap(
                    fn (Builder $groupQuery) => $this->applyStatusGroupFilter($groupQuery, $option['value']),
                );
                $showEveryRow = $board === 'apm'
                    && $option['value'] === DraftingRequest::STATUS_FOR_CHECKING;

                $pagination = $showEveryRow
                    ? $groupQuery->paginate(
                        max($perPage, (clone $groupQuery)->count(), 1),
                        ['*'],
                        $pageName,
                        1,
                    )
                    : $groupQuery->paginate($perPage, ['*'], $pageName);

                return [
                    'status' => $option['value'],
                    'label' => $option['label'],
                    'pagination' => $pagination
                        ->through($formatRow)
                        ->withQueryString(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Builder<DraftingRequest>  $query
     */
    private function applyStatusGroupFilter(Builder $query, string $status): void
    {
        if ($status === DraftingRequest::STATUS_FOR_CHECKING) {
            $query->forChecking();

            return;
        }

        $query->whereIn('status', $this->statusGroupMembers($status));
    }

    /**
     * @return list<string>
     */
    private function statusGroupMembers(string $status): array
    {
        return match ($status) {
            DraftingRequest::STATUS_NEW => [
                DraftingRequest::STATUS_NEW,
                DraftingRequest::STATUS_FOR_QUOTE,
                'for_quotes',
            ],
            DraftingRequest::STATUS_DRAFTING_WIP => [
                DraftingRequest::STATUS_ASSIGNED,
                DraftingRequest::STATUS_DESIGN_WIP,
                DraftingRequest::STATUS_DRAFTING_WIP,
                DraftingRequest::STATUS_WIP,
                DraftingRequest::STATUS_QUERY,
                DraftingRequest::STATUS_ON_HOLD,
            ],
            DraftingRequest::STATUS_FOR_CHECKING => [
                DraftingRequest::STATUS_FOR_CHECKING,
            ],
            DraftingRequest::STATUS_SUBMITTED => [
                DraftingRequest::STATUS_SUBMITTED,
                DraftingRequest::STATUS_QUOTE_SENT,
                'completed_projects',
            ],
            DraftingRequest::STATUS_FOR_INVOICE => [
                DraftingRequest::STATUS_FOR_INVOICE,
                DraftingRequest::STATUS_INVOICED,
                DraftingRequest::STATUS_PAID,
                'completed',
            ],
            DraftingRequest::STATUS_INVOICED => [
                DraftingRequest::STATUS_INVOICED,
            ],
            DraftingRequest::STATUS_PAID => [
                DraftingRequest::STATUS_PAID,
            ],
            DraftingRequest::STATUS_CANCELLED => [
                DraftingRequest::STATUS_CANCELLED,
                'cancelled_jobs',
            ],
            default => [$status],
        };
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private function formatStatusOptionList(array $options): array
    {
        return collect($options)
            ->reject(function (string $label, string $value) use ($options): bool {
                return in_array($value, ['design_wip', 'wip'], true)
                    && array_key_exists('drafting_wip', $options);
            })
            ->map(function (string $label, string $value): array {
                if (in_array($value, ['design_wip', 'drafting_wip', 'wip'], true)) {
                    $label = 'Work In Progress';
                }

                return [
                    'value' => $value,
                    'label' => $label,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Masterlist rows plus active board jobs eligible for Add item / next revision.
     *
     * @return list<array{
     *     id: int,
     *     value: string,
     *     label: string,
     *     lead_no: string,
     *     source: string,
     *     status: string,
     *     revisions: list<array{code: string}>,
     *     suggested_code: string
     * }>
     */
    private function masterlistCandidatesForBoard(Request $request, string $board = 'apm'): array
    {
        $user = $request->user();
        $byId = [];

        foreach ($this->formatAddCandidates(
            $this->masterlistCandidateQuery($user)->get(),
            'masterlist',
        ) as $row) {
            $byId[$row['id']] = $row;
        }

        foreach ($this->boardReopenCandidateQuery($user, $board)->get() as $row) {
            foreach ($this->formatAddCandidates(
                collect([$row]),
                $this->board->addItemSourceFor($row),
            ) as $formatted) {
                $byId[$formatted['id']] = $formatted;
            }
        }

        // Newest job numbers first so the latest drafts are at the top of Add item.
        return collect(array_values($byId))
            ->sort(function (array $left, array $right) {
                $byLead = strnatcasecmp(
                    (string) ($right['lead_no'] ?? ''),
                    (string) ($left['lead_no'] ?? ''),
                );
                if ($byLead !== 0) {
                    return $byLead;
                }

                return ((int) ($right['id'] ?? 0)) <=> ((int) ($left['id'] ?? 0));
            })
            ->values()
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DraftingRequest>  $rows
     * @return list<array{
     *     id: int,
     *     value: string,
     *     label: string,
     *     lead_no: string,
     *     source: string,
     *     status: string,
     *     revisions: list<array{code: string}>,
     *     suggested_code: string
     * }>
     */
    private function formatAddCandidates($rows, string $source): array
    {
        $statusLabels = DraftingRequest::statusLabels();

        return $rows
            ->map(function (DraftingRequest $row) use ($source, $statusLabels) {
                $row->loadMissing([
                    'revisions' => fn ($query) => $query
                        ->orderBy('id')
                        ->select('id', 'drafting_request_id', 'code'),
                ]);

                $leadNo = $row->jobNumber();
                $client = $row->company_name ?: ($row->your_name ?: '—');
                $job = $row->site_address ?: '—';
                $status = $row->status ?? DraftingRequest::STATUS_NEW;

                if ($source === 'apm' || $source === 'design') {
                    $statusLabel = $statusLabels[$status]
                        ?? ucfirst(str_replace('_', ' ', $status));
                    $boardLabel = $source === 'design' ? 'Design' : 'APM';
                    $actionLabel = in_array($status, DraftingRequest::addItemReopenStatuses(), true)
                        ? 'Reopen'
                        : 'Add revision';
                    $label = "[{$boardLabel} · {$actionLabel}] {$leadNo} — {$client} — {$job} · {$statusLabel}";
                } else {
                    $label = "[Masterlist] {$leadNo} — {$client} — {$job}";
                }

                $revisions = $row->revisions
                    ->sortBy('id')
                    ->map(fn ($revision) => [
                        'code' => trim((string) ($revision->code ?? '')),
                    ])
                    ->values()
                    ->all();

                $latestRevision = $row->latestRevisionCode();
                if ($latestRevision) {
                    $label .= " · last {$latestRevision}";
                }

                return [
                    'id' => $row->id,
                    'value' => (string) $row->id,
                    'lead_no' => $leadNo,
                    'label' => $label,
                    'source' => $source,
                    'status' => $status,
                    'revisions' => $revisions,
                    'suggested_code' => $row->suggestNextRevisionCode(),
                    'latest_revision' => $latestRevision,
                    'date_out' => $row->date_out?->toDateString(),
                    'max_building_area_sqm' => $row->max_building_area_sqm !== null
                        ? rtrim(rtrim((string) $row->max_building_area_sqm, '0'), '.')
                        : null,
                    'vo_hours' => $row->vo_hours !== null
                        ? rtrim(rtrim((string) $row->vo_hours, '0'), '.')
                        : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<DraftingRequest>
     */
    private function masterlistCandidateQuery(?User $user)
    {
        return DraftingRequest::query()
            ->masterlist()
            ->reviewAccepted()
            ->active()
            ->with($this->addCandidateRevisionRelations())
            ->orderByDesc('requested_at')
            ->orderByDesc('id');
    }

    /**
     * Active jobs already on APM or Design that may receive another revision via Add item.
     * Shown on both boards; destination board is chosen when the item is added.
     *
     * @return \Illuminate\Database\Eloquent\Builder<DraftingRequest>
     */
    private function boardReopenCandidateQuery(?User $user, string $board = 'apm')
    {
        $query = DraftingRequest::query()
            ->reviewAccepted()
            ->active()
            ->withoutAddItemActive()
            ->with($this->addCandidateRevisionRelations())
            ->orderByDesc('updated_at')
            ->orderByDesc('requested_at')
            ->orderByDesc('id');

        $this->board->applyEitherProjectBoardFilter($query);

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function addCandidateRevisionRelations(): array
    {
        return [
            'revisions' => fn ($query) => $query
                ->orderBy('id')
                ->select('id', 'drafting_request_id', 'code'),
        ];
    }

    public function addToBoard(Request $request, DraftingRequest $draftingRequest): RedirectResponse
    {
        $board = $this->requestedBoard($request);
        $this->assertCanAddToBoard($request, $board);

        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $this->assertAddableToBoard($draftingRequest);

        $result = $this->submission->addOrReopenOnBoard($draftingRequest, $user, $board);

        return $this->redirectAfterBoardAdd($draftingRequest, $result, $board);
    }

    /**
     * Accept slim revision fields from the modal and add the project to the board directly.
     */
    public function quickAddToBoard(
        Request $request,
        DraftingRequest $draftingRequest,
    ): RedirectResponse {
        $board = $this->requestedBoard($request);
        $this->assertCanAddToBoard($request, $board);

        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $this->assertAddableToBoard($draftingRequest);

        $request->merge([
            'date_out' => filled($request->input('date_out')) ? $request->input('date_out') : null,
            'max_building_area_sqm' => filled($request->input('max_building_area_sqm'))
                ? $request->input('max_building_area_sqm')
                : null,
            // Blank VO starts the new cycle at 0h. A typed value is kept.
            'vo_hours' => filled($request->input('vo_hours')) ? $request->input('vo_hours') : 0,
        ]);

        $categoryCodes = \App\Models\CrmCategory::query()
            ->selectable()
            ->orderBy('code')
            ->get(['code', 'name'])
            ->flatMap(fn ($row) => array_filter([$row->code, $row->name]))
            ->unique()
            ->values()
            ->all();

        $allowedStatuses = array_values(array_unique([
            ...array_keys(DraftingRequest::jobBoardStatusOptions()),
            ...DraftingRequest::statusValues(),
        ]));

        $validated = $request->validate([
            'code'     => ['required', 'string', 'max:64'],
            'link'     => ['nullable', 'string', 'max:2048'],
            'log_date' => ['required', 'date'],
            'category' => ['required', 'string', 'max:255', \Illuminate\Validation\Rule::in($categoryCodes)],
            'status'   => ['required', 'string', \Illuminate\Validation\Rule::in($allowedStatuses)],
            'date_out' => ['nullable', 'date'],
            'max_building_area_sqm' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'vo_hours' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
        ]);

        // Before creating a new revision / overwriting job Date Out & Area, keep those
        // values on the previous latest revision so Show → Revisions stays filled.
        $this->submission->snapshotClosingFieldsOntoPreviousRevision($draftingRequest);

        $areaSize = array_key_exists('max_building_area_sqm', $validated)
            && $validated['max_building_area_sqm'] !== null
            ? $this->formatRevisionAreaSize($validated['max_building_area_sqm'])
            : null;

        // Create the revision once from the modal — do not let reopen create a second row.
        $revision = $draftingRequest->revisions()->create([
            'user_id'  => $user->id,
            'code'     => $validated['code'],
            'link'     => filled($validated['link'] ?? null)
                ? \App\Support\PublicUrl::rewriteLocalhost($validated['link'])
                : null,
            'log_date' => $validated['log_date'],
            'category' => $validated['category'],
            'status'   => $validated['status'],
            'submitted_date' => filled($validated['date_out'] ?? null)
                ? Carbon::parse($validated['date_out'], AppClock::timezone())->toDateString()
                : null,
            'area_size' => $areaSize,
            'vo_hours' => $validated['vo_hours'] ?? 0,
        ]);

        // Board Date In / Date Out columns come from the job row, not the revision.
        $tz = AppClock::timezone();
        $existingRequestedAt = $draftingRequest->requested_at?->timezone($tz);
        $requestedAt = Carbon::parse($validated['log_date'], $tz)->setTime(
            $existingRequestedAt?->hour ?? 0,
            $existingRequestedAt?->minute ?? 0,
            $existingRequestedAt?->second ?? 0,
        );

        $dateOut = filled($validated['date_out'] ?? null)
            ? Carbon::parse($validated['date_out'], $tz)->toDateString()
            : null;

        $draftingRequest->forceFill([
            'status' => $validated['status'],
            'requested_at' => $requestedAt,
            'date_out' => $dateOut,
            'max_building_area_sqm' => $validated['max_building_area_sqm'] ?? null,
            'vo_hours' => $validated['vo_hours'] ?? 0,
        ])->save();

        $result = $this->submission->addOrReopenOnBoard(
            $draftingRequest->fresh(),
            $user,
            $board,
            $revision,
        );

        // Reopen saves vo_hours = 0 on its own model instance. Refresh first so
        // this write is not skipped when the in-memory value already matches.
        $voHours = $validated['vo_hours'] ?? 0;
        $draftingRequest->refresh();
        $draftingRequest->forceFill(['vo_hours' => $voHours])->save();
        $revision->refresh();
        $revision->forceFill(['vo_hours' => $voHours])->save();

        return $this->redirectAfterBoardAdd($draftingRequest, $result, $board);
    }

    /**
     * Review / edit a candidate before adding it to the APM board.
     */
    public function reviewBeforeAdd(Request $request, DraftingRequest $draftingRequest): Response
    {
        abort_unless(
            $request->user()?->hasPermission('job.list.view'),
            403,
        );

        $this->assertAddableToBoard($draftingRequest);

        $draftingRequest->loadMissing([
            'crmCategories:id,name,code',
            'sdaTypes:id,name,code',
            'serviceEngagings:id,name',
            'client',
        ]);

        return Inertia::render('Job/DraftingRequestForm', [
            'standalone' => false,
            'submitted' => false,
            'mode' => 'edit',
            'submitUrl' => route('job.board.add.confirm', $draftingRequest),
            'backUrl' => route('job.list'),
            'formTitle' => 'Review before adding to board',
            'submitLabel' => 'Save & add to board',
            'applicant' => $this->applicantFormData($draftingRequest),
            ...$this->formOptions($draftingRequest->client_id, $draftingRequest),
        ]);
    }

    /**
     * Persist edits, then forward / reopen on the board.
     */
    public function confirmAddToBoard(
        StoreDraftingRequestFormRequest $request,
        DraftingRequest $draftingRequest,
    ): RedirectResponse {
        $board = $this->requestedBoard($request);
        $this->assertCanAddToBoard($request, $board);

        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $this->assertAddableToBoard($draftingRequest);

        // Keep prior revision Date Out / Area Size before the form overwrites the job.
        $this->submission->snapshotClosingFieldsOntoPreviousRevision($draftingRequest);

        $this->submission->update($request, $draftingRequest, $user, allowApmStage: true);

        $result = $this->submission->addOrReopenOnBoard($draftingRequest->fresh(), $user, $board);

        return $this->redirectAfterBoardAdd($draftingRequest, $result, $board);
    }

    private function assertAddableToBoard(DraftingRequest $draftingRequest): void
    {
        if ($draftingRequest->isArchived()) {
            abort(404);
        }

        if ($draftingRequest->review_status !== DraftingRequest::REVIEW_ACCEPTED) {
            abort(404);
        }

        $stage = $draftingRequest->workflow_stage;

        if ($stage === DraftingRequest::STAGE_MASTERLIST) {
            return;
        }

        if ($draftingRequest->isOnProjectBoard()) {
            if ($draftingRequest->isAddItemActive()) {
                throw ValidationException::withMessages([
                    'drafting_request_id' => 'This job is still active on the board (New, WIP, Assigned, For Checking, Query or On Hold). Finish or submit it before adding another revision.',
                ]);
            }

            return;
        }

        abort(404);
    }

    private function requestedBoard(Request $request): string
    {
        $board = strtolower(trim((string) $request->input('board', '')));

        if ($board === 'design') {
            return 'design';
        }

        $referer = (string) $request->headers->get('referer', '');
        if ($referer !== '' && str_contains($referer, '/design/list')) {
            return 'design';
        }

        return 'apm';
    }

    private function assertCanAddToBoard(Request $request, string $board): void
    {
        $user = $request->user();
        $permission = $board === 'design' ? 'design.list.view' : 'job.list.view';

        abort_unless(
            $user !== null
                && $user->canAddBoardItem()
                && $user->hasPermission($permission),
            403,
        );
    }

    /**
     * @param  array{action: 'forwarded'|'reopened', revision_code: string|null}  $result
     */
    private function redirectAfterBoardAdd(
        DraftingRequest $draftingRequest,
        array $result,
        string $board,
    ): RedirectResponse {
        if ($board === 'design') {
            $redirect = redirect()
                ->route('design.list')
                ->with(
                    'status',
                    $result['action'] === 'reopened'
                        ? 'board-reopened'
                        : 'design-masterlist-forwarded',
                );

            if ($result['action'] === 'reopened' && $result['revision_code']) {
                $redirect->with('revision_code', $result['revision_code']);
            }

            return $redirect;
        }

        if ($result['action'] === 'reopened') {
            return redirect()
                ->route('job.list')
                ->with('status', 'board-reopened')
                ->with('revision_code', $result['revision_code']);
        }

        return redirect()
            ->route('job.list')
            ->with('status', 'masterlist-forwarded');
    }

    /**
     * @return array<string, mixed>
     */
    private function applicantFormData(DraftingRequest $draftingRequest): array
    {
        $tz = AppClock::timezone();
        $requestedAt = $draftingRequest->requested_at
            ? $draftingRequest->requested_at->timezone($tz)->seconds(0)->format('Y-m-d\TH:i')
            : now($tz)->seconds(0)->format('Y-m-d\TH:i');

        return [
            'id' => $draftingRequest->id,
            'lead_number' => $draftingRequest->lead_number ?: $draftingRequest->jobNumber(),
            'requested_at' => $requestedAt,
            'your_name' => $draftingRequest->your_name,
            'client_id' => $draftingRequest->client_id,
            'client_contact_id' => $draftingRequest->client_contact_id,
            'company_name' => $draftingRequest->company_name,
            'email' => $draftingRequest->email,
            'phone' => $draftingRequest->phone,
            'service_engaging_ids' => $draftingRequest->serviceEngagings()->pluck('service_engagings.id')->all(),
            'crm_category_id' => $draftingRequest->crm_category_id,
            'crm_category_ids' => $draftingRequest->crmCategories()->pluck('crm_categories.id')->all()
                ?: array_values(array_filter([(int) $draftingRequest->crm_category_id])),
            'site_address' => $draftingRequest->site_address,
            'council_shire' => $draftingRequest->council_shire,
            'site_owner_name' => $draftingRequest->site_owner_name,
            'max_building_area_sqm' => $draftingRequest->max_building_area_sqm,
            'storey_level_id' => $draftingRequest->storey_level_id,
            'building_class_id' => $draftingRequest->building_class_id,
            'zoning' => $draftingRequest->zoning,
            'sda_type_ids' => $draftingRequest->sdaTypes()->pluck('sda_types.id')->all(),
            'ndis_sda' => (bool) $draftingRequest->ndis_sda,
            'external_wall_construction_id' => $draftingRequest->external_wall_construction_id,
            'roof_type_id' => $draftingRequest->roof_type_id,
            'ceiling_heights' => $draftingRequest->ceiling_heights,
            'first_floor_slab' => $draftingRequest->first_floor_slab,
            'additional_inclusions' => $draftingRequest->additional_inclusions,
            'existing_documents' => $draftingRequest->files()
                ->orderBy('kind')
                ->orderBy('id')
                ->get(['id', 'kind', 'original_name', 'size'])
                ->map(fn (\App\Models\DraftingRequestFile $file) => [
                    'id' => $file->id,
                    'kind' => $file->kind,
                    'original_name' => $file->original_name,
                    'size_label' => $file->size >= 1048576
                        ? round($file->size / 1048576, 1).' MB'
                        : ($file->size >= 1024
                            ? round($file->size / 1024, 1).' KB'
                            : $file->size.' B'),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{
     *     clients: \Illuminate\Support\Collection,
     *     categories: \Illuminate\Support\Collection,
     *     sdaTypes: \Illuminate\Support\Collection,
     *     storeyLevels: \Illuminate\Support\Collection,
     *     buildingClasses: \Illuminate\Support\Collection,
     *     externalWallConstructions: \Illuminate\Support\Collection,
     *     roofTypes: \Illuminate\Support\Collection
     * }
     */
    private function formOptions(?int $includeClientId = null, ?DraftingRequest $current = null): array
    {
        $categoryIds = $current?->crmCategories()->pluck('crm_categories.id')->all() ?? [];
        if ($current?->crm_category_id) {
            $categoryIds[] = $current->crm_category_id;
        }

        return [
            'clients' => ClientFormOptions::forForms($includeClientId),
            'categories' => CrmCategory::query()
                ->selectable($categoryIds)
                ->orderBy('code')
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'sdaTypes' => SdaType::query()
                ->selectable($current?->sdaTypes()->pluck('sda_types.id'))
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'storeyLevels' => StoreyLevel::query()
                ->selectable($current?->storey_level_id)
                ->orderBy('code')
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'buildingClasses' => BuildingClass::activeForSelect($current?->building_class_id),
            'externalWallConstructions' => ExternalWallConstruction::query()
                ->selectable($current?->external_wall_construction_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'roofTypes' => RoofType::query()
                ->selectable($current?->roof_type_id)
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    public function statusChart(Request $request): Response
    {
        $jobStatusDate = $request->string('job_status_date')->toString();
        $jobStatusDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $jobStatusDate)
            ? $jobStatusDate
            : null;

        return Inertia::render('Job/StatusChart', [
            'jobStatusChart' => $this->board->jobStatusChartPayload($request, $jobStatusDate),
        ]);
    }

    public function ranking(Request $request): Response
    {
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();

        return Inertia::render('Job/Ranking', [
            'ranking' => $this->board->pointsRankingPayload(
                preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : null,
                preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : null,
            ),
        ]);
    }

    public function redirectFromLegacyList(Request $request): RedirectResponse
    {
        return redirect()->route('job.list', $request->query());
    }

    public function togglePriority(Request $request, DraftingRequest $draftingRequest): RedirectResponse
    {
        if (! $this->board->canAssignStaff($request, $draftingRequest)) {
            abort(403);
        }

        $draftingRequest->update([
            'is_priority' => ! $draftingRequest->is_priority,
        ]);

        return back();
    }

    public function updateAssignment(
        UpdateDraftingRequestAssignmentRequest $request,
        DraftingRequest $draftingRequest,
    ): RedirectResponse {
        if (! $this->board->canAssignStaff($request, $draftingRequest)) {
            abort(403);
        }

        if ($draftingRequest->isArchived()) {
            abort(404);
        }

        $validated = $request->validated();
        $role = $validated['role'];
        $slot = (int) $validated['slot'];

        if ($slot > $this->board->maxSlotForRole($role)) {
            abort(422);
        }

        $previousUserId = DraftingRequestAssignment::query()
            ->where('drafting_request_id', $draftingRequest->id)
            ->where('role', $role)
            ->where('slot', $slot)
            ->value('user_id');
        $previousUserId = $previousUserId !== null ? (int) $previousUserId : null;
        $nextUserId = $validated['user_id'] !== null ? (int) $validated['user_id'] : null;

        if ($validated['user_id'] === null) {
            DraftingRequestAssignment::query()
                ->where('drafting_request_id', $draftingRequest->id)
                ->where('role', $role)
                ->where('slot', $slot)
                ->delete();

            $this->board->syncAssignmentToRevision(
                $draftingRequest,
                $role,
                $slot,
                null,
                null,
            );
        } else {
            DraftingRequestAssignment::query()->updateOrCreate(
                [
                    'drafting_request_id' => $draftingRequest->id,
                    'role' => $role,
                    'slot' => $slot,
                ],
                [
                    'user_id' => $validated['user_id'],
                    'hours' => $validated['hours'] ?? null,
                ],
            );

            $this->board->syncAssignmentToRevision(
                $draftingRequest,
                $role,
                $slot,
                (int) $validated['user_id'],
                $validated['hours'] ?? null,
            );
        }

        if ($previousUserId !== $nextUserId) {
            $this->recordAssignmentChange(
                $draftingRequest,
                $request->user(),
                $role,
                $slot,
                $previousUserId,
                $nextUserId,
            );
        }

        return back();
    }

    private function recordAssignmentChange(
        DraftingRequest $draftingRequest,
        ?User $actor,
        string $role,
        int $slot,
        ?int $previousUserId,
        ?int $nextUserId,
    ): void {
        $roleLabel = $role === DraftingRequestAssignment::ROLE_CHECKING
            ? 'Checker'
            : 'Drafter';

        $userIds = array_values(array_filter([$previousUserId, $nextUserId]));
        $names = $userIds === []
            ? []
            : User::query()
                ->whereIn('id', $userIds)
                ->pluck('name', 'id')
                ->all();

        $fromName = $previousUserId !== null
            ? ($names[$previousUserId] ?? 'Unknown')
            : 'Unassigned';
        $toName = $nextUserId !== null
            ? ($names[$nextUserId] ?? 'Unknown')
            : 'Unassigned';

        $revisionCode = $draftingRequest->revisions()
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->value('code');

        $slotLabel = $slot > 0 ? ' slot '.($slot + 1) : '';
        $revisionLabel = $revisionCode ? " on revision {$revisionCode}" : '';

        DraftingRequestActivity::record(
            $draftingRequest,
            $actor,
            DraftingRequestActivity::ACTION_ASSIGNMENT_CHANGED,
            sprintf(
                '%s%s%s changed from %s to %s.',
                $roleLabel,
                $slotLabel,
                $revisionLabel,
                $fromName,
                $toName,
            ),
        );
    }

    public function updateBoardFields(
        UpdateDraftingRequestBoardFieldsRequest $request,
        DraftingRequest $draftingRequest,
    ): RedirectResponse {
        if (! $this->board->canAssignStaff($request, $draftingRequest)) {
            abort(403);
        }

        if ($draftingRequest->isArchived()) {
            abort(404);
        }

        $validated = $request->validated();

        if (array_key_exists('status', $validated)) {
            $previousStatus = $draftingRequest->status;
            $newStatus = $validated['status'];

            if ($previousStatus !== $newStatus) {
                $draftingRequest->update(['status' => $newStatus]);
                $this->board->syncBoardStatusToLatestRevision(
                    $draftingRequest,
                    $newStatus,
                );

                $options = DraftingRequest::statusOptions();
                $fromLabel = $options[$previousStatus]
                    ?? ($previousStatus ? ucfirst(str_replace('_', ' ', $previousStatus)) : 'New');
                $toLabel = $options[$newStatus] ?? ucfirst(str_replace('_', ' ', $newStatus));

                DraftingRequestActivity::record(
                    $draftingRequest,
                    $request->user(),
                    DraftingRequestActivity::ACTION_STATUS_CHANGED,
                    sprintf('Status changed from %s to %s.', $fromLabel, $toLabel),
                );
            }
        }

        if (array_key_exists('start_date', $validated)) {
            $draftingRequest->update([
                'start_date' => $validated['start_date'],
            ]);
        }

        if (array_key_exists('date_out', $validated)) {
            $tz = AppClock::timezone();
            $dateOut = filled($validated['date_out'])
                ? Carbon::parse($validated['date_out'], $tz)->toDateString()
                : null;
            $draftingRequest->update([
                'date_out' => $dateOut,
            ]);
            // Keep latest revision Date Out in sync with the board (Add item / cell edit).
            $latestRevision = $draftingRequest->revisions()->orderByDesc('id')->first();
            if ($latestRevision !== null) {
                $latestRevision->forceFill(['submitted_date' => $dateOut])->save();
            }
        }

        if (array_key_exists('eta', $validated)) {
            $draftingRequest->update([
                'eta' => $validated['eta'],
            ]);
        }

        if (array_key_exists('date_in', $validated)) {
            if ($validated['date_in'] === null) {
                $draftingRequest->update(['requested_at' => null]);
            } else {
                $tz = AppClock::timezone();
                $existing = $draftingRequest->requested_at?->timezone($tz);
                $next = Carbon::parse($validated['date_in'], $tz)->setTime(
                    $existing?->hour ?? 0,
                    $existing?->minute ?? 0,
                    $existing?->second ?? 0,
                );
                $draftingRequest->update(['requested_at' => $next]);
            }
        }

        if (array_key_exists('vo_hours', $validated)) {
            $draftingRequest->update([
                'vo_hours' => $validated['vo_hours'],
            ]);
            // Project info reads the latest revision. Keep that row with the board VO.
            $latestRevision = $draftingRequest->revisions()->orderByDesc('id')->first();
            if ($latestRevision !== null) {
                $latestRevision->forceFill([
                    'vo_hours' => $validated['vo_hours'],
                ])->save();
            }
        }

        if (array_key_exists('max_building_area_sqm', $validated)) {
            $draftingRequest->update([
                'max_building_area_sqm' => $validated['max_building_area_sqm'],
            ]);
            // Keep latest revision Area Size in sync with board Areas edits.
            $latestRevision = $draftingRequest->revisions()->orderByDesc('id')->first();
            if ($latestRevision !== null) {
                $latestRevision->forceFill([
                    'area_size' => $this->formatRevisionAreaSize($validated['max_building_area_sqm']),
                ])->save();
            }
        }

        return back();
    }

    private function formatRevisionAreaSize(mixed $sqm): ?string
    {
        if ($sqm === null || $sqm === '') {
            return null;
        }

        $formatted = number_format((float) $sqm, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }
}
