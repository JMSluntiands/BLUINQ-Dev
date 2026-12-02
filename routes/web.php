<?php

use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\PublicHolidayController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AnnouncementImageController;
use App\Http\Controllers\AnnouncementInlineImageController;
use App\Http\Controllers\AttendanceHistoryController;
use App\Http\Controllers\BrandLogoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveCreditsController;
use App\Http\Controllers\Job\DraftingMemoController;
use App\Http\Controllers\Job\DraftingController;
use App\Http\Controllers\Job\DraftingCommentInlineImageController;
use App\Http\Controllers\Job\DraftingRequestFormController;
use App\Http\Controllers\Job\MasterlistController;
use App\Http\Controllers\Job\JobBoardController;
use App\Http\Controllers\Job\PendingDraftingRequestController;
use App\Http\Controllers\Design\DesignCatalogueController;
use App\Http\Controllers\Design\DesignMemoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileImageController;
use App\Http\Controllers\WeeklyTimesheetController;
use App\Http\Controllers\Public\PublicDraftingRequestFormController;
use App\Http\Controllers\Settings\ActivityLogController;
use App\Http\Controllers\Settings\MemosDataController;
use App\Http\Controllers\Settings\ScoringRuleController;
use App\Http\Controllers\Settings\UserManualController;
use App\Http\Controllers\Settings\BuildingClassController;
use App\Http\Controllers\Settings\BuildingTypeController;
use App\Http\Controllers\Settings\ClientController;
use App\Http\Controllers\Settings\SdaTypeController;
use App\Http\Controllers\Settings\StoreyLevelController;
use App\Http\Controllers\Crm\CrmQuoteController;
use App\Http\Controllers\Crm\CrmQuoteFormController;
use App\Http\Controllers\Settings\Crm\ArrivalInputFileController;
use App\Http\Controllers\Settings\Crm\CrmCategoryController;
use App\Http\Controllers\Settings\DeliverableController;
use App\Http\Controllers\Settings\ExternalWallConstructionController;
use App\Http\Controllers\Settings\LevelOfDifficultyController;
use App\Http\Controllers\Settings\PasswordChangeRequestController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\RolePermissionController;
use App\Http\Controllers\Settings\RoofTypeController;
use App\Http\Controllers\Settings\ScopeOfWorkController;
use App\Http\Controllers\Settings\ServiceEngagingController;
use App\Http\Controllers\Settings\UserAccountController;
use App\Http\Controllers\UserMilestoneController;
use App\Http\Controllers\Settings\WorkflowSettingsController;
use App\Http\Controllers\Settings\WorkflowStatusController;
use App\Http\Controllers\TimesheetController;
use App\Support\PublicDraftingFormUrl;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/brand-logo', [BrandLogoController::class, 'show'])
    ->name('app.brand-logo');

$publicFormPath = PublicDraftingFormUrl::pathSegment();
$publicFormDomain = PublicDraftingFormUrl::configuredDomain();

if ($publicFormDomain === '') {
    Route::get('/'.$publicFormPath, [PublicDraftingRequestFormController::class, 'create'])
        ->name('public.drafting-request-form');
    Route::post('/'.$publicFormPath, [PublicDraftingRequestFormController::class, 'store'])
        ->name('public.drafting-request-form.store');
} else {
    Route::get('/'.$publicFormPath, [PublicDraftingRequestFormController::class, 'create'])
        ->name('public.drafting-request-form.path');
    Route::post('/'.$publicFormPath, [PublicDraftingRequestFormController::class, 'store'])
        ->name('public.drafting-request-form.store.path');

    Route::domain($publicFormDomain)->group(function () {
        Route::get('/', [PublicDraftingRequestFormController::class, 'create'])
            ->name('public.drafting-request-form');
        Route::post('/', [PublicDraftingRequestFormController::class, 'store'])
            ->name('public.drafting-request-form.store');
        Route::get('/ping', fn () => response('ok', 200));
    });

    Route::domain('www.'.$publicFormDomain)->group(function () {
        Route::get('/', [PublicDraftingRequestFormController::class, 'create']);
        Route::post('/', [PublicDraftingRequestFormController::class, 'store']);
        Route::get('/ping', fn () => response('ok', 200));
    });
}

Route::get('/public/drafting-request', function () {
    return redirect()->away(PublicDraftingFormUrl::base(request()), 301);
});

Route::post('/public/drafting-request', [PublicDraftingRequestFormController::class, 'store']);

Route::middleware(['auth', 'permission.route'])->group(function () {
    // Refreshes the session and XSRF-TOKEN cookie before an action on a long-open page.
    Route::get('/session/ping', fn () => response()->noContent())
        ->name('session.ping');

    Route::get('/search', GlobalSearchController::class)
        ->name('search');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');
    Route::post('/dashboard/clock-in', [DashboardController::class, 'clockIn'])
        ->name('dashboard.clock-in');
    Route::post('/dashboard/clock-out', [DashboardController::class, 'clockOut'])
        ->name('dashboard.clock-out');
    Route::post('/dashboard/activities', [DashboardController::class, 'storeActivity'])
        ->name('dashboard.activities.store');
    Route::post('/calendar-events', [CalendarEventController::class, 'store'])
        ->name('calendar-events.store');
    Route::delete('/calendar-events/{calendarEvent}', [CalendarEventController::class, 'destroy'])
        ->name('calendar-events.destroy');
    Route::get('/leave/holidays', [PublicHolidayController::class, 'index'])
        ->name('public-holidays.index');
    Route::post('/public-holidays', [PublicHolidayController::class, 'store'])
        ->name('public-holidays.store');
    Route::delete('/public-holidays/{publicHoliday}', [PublicHolidayController::class, 'destroy'])
        ->name('public-holidays.destroy');

    Route::get('/announcements', [AnnouncementController::class, 'index'])
        ->name('announcements.index');
    Route::get('/announcements/create', [AnnouncementController::class, 'create'])
        ->name('announcements.create');
    Route::post('/announcements/inline-images', [AnnouncementInlineImageController::class, 'store'])
        ->name('announcements.inline-image.store');
    Route::get('/announcements/inline-images/{filename}', [AnnouncementInlineImageController::class, 'show'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->name('announcements.inline-image.show');
    Route::post('/announcements', [AnnouncementController::class, 'store'])
        ->name('announcements.store');
    Route::get('/announcements/archive', [AnnouncementController::class, 'archive'])
        ->name('announcements.archive');
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])
        ->name('announcements.show');
    Route::post('/announcements/{announcement}/like', [AnnouncementController::class, 'toggleLike'])
        ->name('announcements.like');
    Route::get('/announcements/{announcement}/image', [AnnouncementImageController::class, 'show'])
        ->name('announcements.image');
    Route::get('/announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])
        ->name('announcements.edit');
    Route::match(['patch', 'post'], '/announcements/{announcement}', [AnnouncementController::class, 'update'])
        ->name('announcements.update');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])
        ->name('announcements.destroy');
    Route::post('/announcements/{announcement}/restore', [AnnouncementController::class, 'restore'])
        ->name('announcements.restore');
    Route::get('/timesheet', [TimesheetController::class, 'index'])
        ->name('timesheet.index');

    Route::post('/leave', [LeaveRequestController::class, 'store'])
        ->name('leave.store');
    Route::get('/leave/{leaveRequest}/certificate', [LeaveRequestController::class, 'downloadCertificate'])
        ->name('leave.certificate');
    Route::get('/leave/approvals', [LeaveRequestController::class, 'approvals'])
        ->name('leave.approvals');
    Route::post('/leave/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])
        ->name('leave.approve');
    Route::post('/leave/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])
        ->name('leave.reject');
    Route::patch('/leave/{leaveRequest}', [LeaveRequestController::class, 'update'])
        ->name('leave.update');
    Route::delete('/leave/{leaveRequest}', [LeaveRequestController::class, 'destroy'])
        ->name('leave.destroy');
    Route::get('/leave/credits', [LeaveCreditsController::class, 'index'])
        ->name('leave.credits.index');
    Route::post('/leave/credits', [LeaveCreditsController::class, 'store'])
        ->name('leave.credits.store');
    Route::patch('/leave/credits/{user}', [LeaveCreditsController::class, 'update'])
        ->name('leave.credits.update');
    Route::get('/attendance/history', [AttendanceHistoryController::class, 'index'])
        ->name('attendance.history');

    Route::get('/settings/user-milestones', [UserMilestoneController::class, 'index'])
        ->name('settings.user-milestones.index');
    Route::get('/settings/user-milestones/{user}', [UserMilestoneController::class, 'show'])
        ->name('settings.user-milestones.show');
    Route::post('/settings/user-milestones/{user}', [UserMilestoneController::class, 'store'])
        ->name('settings.user-milestones.store');
    Route::patch('/settings/user-milestones/{user}/milestones/{milestone}', [UserMilestoneController::class, 'update'])
        ->name('settings.user-milestones.update');
    Route::delete('/settings/user-milestones/{user}/milestones/{milestone}', [UserMilestoneController::class, 'destroy'])
        ->name('settings.user-milestones.destroy');

    Route::get('/job/list', [JobBoardController::class, 'list'])
        ->name('job.list');
    Route::get('/job/status-chart', [JobBoardController::class, 'statusChart'])
        ->name('job.status-chart');
    Route::get('/job/ranking', [JobBoardController::class, 'ranking'])
        ->name('job.ranking');
    Route::get('/job/board', [JobBoardController::class, 'index'])
        ->name('job.board');
    Route::post('/job/board/add/{draftingRequest}', [JobBoardController::class, 'addToBoard'])
        ->name('job.board.add');
    Route::post('/job/board/add/{draftingRequest}/quick', [JobBoardController::class, 'quickAddToBoard'])
        ->name('job.board.add.quick');
    Route::get('/job/board/add/{draftingRequest}/review', [JobBoardController::class, 'reviewBeforeAdd'])
        ->name('job.board.add.review');
    Route::post('/job/board/add/{draftingRequest}/confirm', [JobBoardController::class, 'confirmAddToBoard'])
        ->name('job.board.add.confirm');
    Route::get('/job/drafting', [JobBoardController::class, 'redirectFromLegacyList'])
        ->name('job.drafting');
    Route::get('/job/drafting/archive', [DraftingController::class, 'archive'])
        ->name('job.drafting.archive');
    Route::delete('/job/drafting/{draftingRequest}', [DraftingController::class, 'destroy'])
        ->name('job.drafting.destroy');
    Route::post('/job/drafting/{draftingRequest}/restore', [DraftingController::class, 'restore'])
        ->name('job.drafting.restore');
    Route::get('/job/drafting/{draftingRequest}/board-comments', [DraftingController::class, 'boardComments'])
        ->name('job.drafting.board-comments');
    Route::get('/job/drafting/{draftingRequest}', [DraftingController::class, 'show'])
        ->name('job.drafting.show');
    Route::get('/job/drafting/{draftingRequest}/files/{file}/view', [DraftingController::class, 'viewFile'])
        ->name('job.drafting.files.view');
    Route::get('/job/drafting/{draftingRequest}/files/{file}', [DraftingController::class, 'downloadFile'])
        ->name('job.drafting.files.download');
    Route::post('/job/drafting/{draftingRequest}/files', [DraftingController::class, 'storeFiles'])
        ->name('job.drafting.files.store');
    Route::delete('/job/drafting/{draftingRequest}/files/{file}', [DraftingController::class, 'destroyFile'])
        ->name('job.drafting.files.destroy');
    Route::post('/job/drafting/{draftingRequest}/comments', [DraftingController::class, 'storeComment'])
        ->name('job.drafting.comments.store');
    Route::patch('/job/drafting/{draftingRequest}/comments/{comment}', [DraftingController::class, 'updateComment'])
        ->whereNumber('comment')
        ->name('job.drafting.comments.update');
    Route::delete('/job/drafting/{draftingRequest}/comments/{comment}', [DraftingController::class, 'destroyComment'])
        ->whereNumber('comment')
        ->name('job.drafting.comments.destroy');
    Route::post('/job/drafting/comments/inline-images', [DraftingCommentInlineImageController::class, 'store'])
        ->name('job.drafting.comments.inline-image.store');
    Route::get('/job/drafting/comments/inline-images/{filename}', [DraftingCommentInlineImageController::class, 'show'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->name('job.drafting.comments.inline-image.show');
    Route::patch('/job/drafting/{draftingRequest}/status', [DraftingController::class, 'updateStatus'])
        ->name('job.drafting.status.update');
    Route::patch('/job/drafting/{draftingRequest}/priority', [JobBoardController::class, 'togglePriority'])
        ->name('job.drafting.priority.update');
    Route::patch('/job/drafting/{draftingRequest}/assignments', [JobBoardController::class, 'updateAssignment'])
        ->name('job.drafting.assignments.update');
    Route::patch('/job/drafting/{draftingRequest}/board', [JobBoardController::class, 'updateBoardFields'])
        ->name('job.drafting.board.update');

    Route::get('/drafting-memos', [DraftingMemoController::class, 'index'])
        ->name('drafting-memos.index');
    Route::post('/drafting-memos', [DraftingMemoController::class, 'store'])
        ->name('drafting-memos.store');
    Route::patch('/drafting-memos/{draftingMemo}', [DraftingMemoController::class, 'update'])
        ->name('drafting-memos.update');
    Route::delete('/drafting-memos/{draftingMemo}', [DraftingMemoController::class, 'destroy'])
        ->name('drafting-memos.destroy');
    Route::get('/drafting-memos/{draftingMemo}/attachment', [DraftingMemoController::class, 'downloadAttachment'])
        ->name('drafting-memos.attachment');
    Route::post('/drafting-memos/tags', [DraftingMemoController::class, 'storeTag'])
        ->name('drafting-memos.tags.store');

    Route::get('/design/list', [JobBoardController::class, 'designList'])
        ->name('design.list');
    Route::get('/design-memos', [DesignMemoController::class, 'index'])
        ->name('design-memos.index');
    Route::post('/design-memos', [DesignMemoController::class, 'store'])
        ->name('design-memos.store');
    Route::patch('/design-memos/{designMemo}', [DesignMemoController::class, 'update'])
        ->name('design-memos.update');
    Route::delete('/design-memos/{designMemo}', [DesignMemoController::class, 'destroy'])
        ->name('design-memos.destroy');
    Route::get('/design-memos/{designMemo}/attachment', [DesignMemoController::class, 'downloadAttachment'])
        ->name('design-memos.attachment');
    Route::post('/design-memos/tags', [DesignMemoController::class, 'storeTag'])
        ->name('design-memos.tags.store');
    Route::get('/design/catalogue', [DesignCatalogueController::class, 'index'])
        ->name('design.catalogue');
    Route::post('/design/catalogue', [DesignCatalogueController::class, 'store'])
        ->name('design.catalogue.store');
    Route::patch('/design/catalogue/{designCatalogueItem}', [DesignCatalogueController::class, 'update'])
        ->name('design.catalogue.update');
    Route::delete('/design/catalogue/{designCatalogueItem}', [DesignCatalogueController::class, 'destroy'])
        ->name('design.catalogue.destroy');
    Route::get('/design/catalogue/{designCatalogueItem}/pdf', [DesignCatalogueController::class, 'previewPdf'])
        ->name('design.catalogue.pdf');
    Route::post('/design/catalogue/tags', [DesignCatalogueController::class, 'storeTag'])
        ->name('design.catalogue.tags.store');

    Route::patch('/job/drafting/{draftingRequest}', [DraftingController::class, 'update'])
        ->name('job.drafting.update');
        Route::post('/job/drafting/{draftingRequest}/revisions', [DraftingController::class, 'storeRevision'])
            ->name('job.drafting.revisions.store');
        Route::patch('/job/drafting/{draftingRequest}/revisions/{revision}', [DraftingController::class, 'updateRevision'])
            ->name('job.drafting.revisions.update');
        Route::delete('/job/drafting/{draftingRequest}/revisions/{revision}', [DraftingController::class, 'destroyRevision'])
            ->name('job.drafting.revisions.destroy');
    Route::post('/job/drafting/{draftingRequest}/accounts', [DraftingController::class, 'storeAccountEntry'])
        ->name('job.drafting.accounts.store');
    Route::patch('/job/drafting/{draftingRequest}/accounts/{accountEntry}', [DraftingController::class, 'updateAccountEntry'])
        ->name('job.drafting.accounts.update');
    Route::delete('/job/drafting/{draftingRequest}/accounts/{accountEntry}', [DraftingController::class, 'destroyAccountEntry'])
        ->name('job.drafting.accounts.destroy');

    Route::get('/job/masterlist', [MasterlistController::class, 'index'])
        ->name('job.masterlist');
    Route::get('/job/masterlist/create', [MasterlistController::class, 'create'])
        ->name('job.masterlist.create');
    Route::post('/job/masterlist', [MasterlistController::class, 'store'])
        ->name('job.masterlist.store');
    Route::get('/job/masterlist/{draftingRequest}', [MasterlistController::class, 'show'])
        ->name('job.masterlist.show');
    Route::get('/job/masterlist/{draftingRequest}/edit', [MasterlistController::class, 'edit'])
        ->name('job.masterlist.edit');
    Route::get('/job/masterlist/{draftingRequest}/duplicate', [MasterlistController::class, 'duplicate'])
        ->name('job.masterlist.duplicate');
    Route::post('/job/masterlist/{draftingRequest}', [MasterlistController::class, 'update'])
        ->name('job.masterlist.update');
    Route::post('/job/masterlist/{draftingRequest}/forward', [MasterlistController::class, 'forward'])
        ->name('job.masterlist.forward');

    Route::get('/job/drafting-request-form', [DraftingRequestFormController::class, 'create'])
        ->name('job.drafting-request-form');
    Route::post('/job/drafting-request-form', [DraftingRequestFormController::class, 'store'])
        ->name('job.drafting-request-form.store');

    Route::get('/job/drafting-requests/pending', [PendingDraftingRequestController::class, 'index'])
        ->name('job.drafting-requests.pending');
    Route::post('/job/drafting-requests/{draftingRequest}/accept', [PendingDraftingRequestController::class, 'accept'])
        ->name('job.drafting-requests.accept');

    Route::get('/crm/quote-details-form', [CrmQuoteFormController::class, 'create'])
        ->name('crm.quote-form');
    Route::post('/crm/quote-details-form', [CrmQuoteFormController::class, 'store'])
        ->name('crm.quote-form.store');
    Route::get('/crm/quotes', [CrmQuoteController::class, 'index'])
        ->name('crm.quotes');
    Route::get('/crm/quotes/archive', [CrmQuoteController::class, 'archive'])
        ->name('crm.quotes.archive');
    Route::get('/crm/quotes/{crmQuote}', [CrmQuoteController::class, 'show'])
        ->name('crm.quotes.show');
    Route::post('/crm/quotes/{crmQuote}/comments', [CrmQuoteController::class, 'storeComment'])
        ->name('crm.quotes.comments.store');
    Route::patch('/crm/quotes/{crmQuote}/comments/{comment}', [CrmQuoteController::class, 'updateComment'])
        ->whereNumber('comment')
        ->name('crm.quotes.comments.update');
    Route::delete('/crm/quotes/{crmQuote}/comments/{comment}', [CrmQuoteController::class, 'destroyComment'])
        ->whereNumber('comment')
        ->name('crm.quotes.comments.destroy');
    Route::delete('/crm/quotes/{crmQuote}', [CrmQuoteController::class, 'destroy'])
        ->name('crm.quotes.destroy');
    Route::post('/crm/quotes/{crmQuote}/restore', [CrmQuoteController::class, 'restore'])
        ->name('crm.quotes.restore');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profile/password-request', [PasswordChangeRequestController::class, 'store'])
        ->name('profile.password-request.store');
    Route::post('/profile/weekly-timesheet/entries', [WeeklyTimesheetController::class, 'storeEntry'])
        ->name('profile.weekly-timesheet.entries.store');
    Route::patch('/profile/weekly-timesheet/entries/{timesheetEntry}/hours', [WeeklyTimesheetController::class, 'updateHour'])
        ->name('profile.weekly-timesheet.hours.update');
    Route::patch('/profile/weekly-timesheet/entries/{timesheetEntry}/approval', [WeeklyTimesheetController::class, 'updateApproval'])
        ->name('profile.weekly-timesheet.approval.update');
    Route::delete('/profile/weekly-timesheet/entries/{timesheetEntry}', [WeeklyTimesheetController::class, 'destroyEntry'])
        ->name('profile.weekly-timesheet.entries.destroy');
    Route::get('/profile-images/{user}', [ProfileImageController::class, 'show'])
        ->name('profile.image');

    Route::get('/settings/workflow', [WorkflowSettingsController::class, 'index'])
        ->name('settings.workflow');

    Route::prefix('settings/client')->name('settings.client.')->group(function () {
        Route::get('/', [ClientController::class, 'index'])->name('index');
        Route::post('/', [ClientController::class, 'store'])->name('store');
        Route::get('/archive', [ClientController::class, 'archive'])->name('archive');
        Route::patch('/{client}', [ClientController::class, 'update'])
            ->name('update');
        Route::delete('/{client}', [ClientController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{client}/restore', [ClientController::class, 'restore'])
            ->name('restore');
        Route::post('/{client}/contacts', [ClientController::class, 'storeContact'])
            ->name('contacts.store');
        Route::patch('/{client}/contacts/{contact}', [ClientController::class, 'updateContact'])
            ->name('contacts.update');
        Route::delete('/{client}/contacts/{contact}', [ClientController::class, 'destroyContact'])
            ->name('contacts.destroy');
    });

    Route::prefix('settings/building-type')->name('settings.building-type.')->group(function () {
        Route::get('/', [BuildingTypeController::class, 'index'])->name('index');
        Route::get('/create', [BuildingTypeController::class, 'create'])->name('create');
        Route::post('/', [BuildingTypeController::class, 'store'])->name('store');
        Route::get('/archive', [BuildingTypeController::class, 'archive'])->name('archive');
        Route::get('/{buildingType}/edit', [BuildingTypeController::class, 'edit'])
            ->name('edit');
        Route::patch('/{buildingType}', [BuildingTypeController::class, 'update'])
            ->name('update');
        Route::delete('/{buildingType}', [BuildingTypeController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{buildingType}/restore', [BuildingTypeController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/storey-level')->name('settings.storey-level.')->group(function () {
        Route::get('/', [StoreyLevelController::class, 'index'])->name('index');
        Route::get('/create', [StoreyLevelController::class, 'create'])->name('create');
        Route::post('/', [StoreyLevelController::class, 'store'])->name('store');
        Route::get('/archive', [StoreyLevelController::class, 'archive'])->name('archive');
        Route::get('/{storeyLevel}/edit', [StoreyLevelController::class, 'edit'])
            ->name('edit');
        Route::patch('/{storeyLevel}', [StoreyLevelController::class, 'update'])
            ->name('update');
        Route::delete('/{storeyLevel}', [StoreyLevelController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{storeyLevel}/restore', [StoreyLevelController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/sda-type')->name('settings.sda-type.')->group(function () {
        Route::get('/', [SdaTypeController::class, 'index'])->name('index');
        Route::get('/create', [SdaTypeController::class, 'create'])->name('create');
        Route::post('/', [SdaTypeController::class, 'store'])->name('store');
        Route::get('/archive', [SdaTypeController::class, 'archive'])->name('archive');
        Route::get('/{sdaType}/edit', [SdaTypeController::class, 'edit'])
            ->name('edit');
        Route::patch('/{sdaType}', [SdaTypeController::class, 'update'])
            ->name('update');
        Route::delete('/{sdaType}', [SdaTypeController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{sdaType}/restore', [SdaTypeController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/building-class')->name('settings.building-class.')->group(function () {
        Route::get('/', [BuildingClassController::class, 'index'])->name('index');
        Route::get('/create', [BuildingClassController::class, 'create'])->name('create');
        Route::post('/', [BuildingClassController::class, 'store'])->name('store');
        Route::get('/archive', [BuildingClassController::class, 'archive'])->name('archive');
        Route::get('/{buildingClass}/edit', [BuildingClassController::class, 'edit'])
            ->name('edit');
        Route::patch('/{buildingClass}', [BuildingClassController::class, 'update'])
            ->name('update');
        Route::delete('/{buildingClass}', [BuildingClassController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{buildingClass}/restore', [BuildingClassController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/workflow-status')->name('settings.workflow-status.')->group(function () {
        Route::get('/', [WorkflowStatusController::class, 'index'])->name('index');
        Route::get('/create', [WorkflowStatusController::class, 'create'])->name('create');
        Route::post('/', [WorkflowStatusController::class, 'store'])->name('store');
        Route::get('/archive', [WorkflowStatusController::class, 'archive'])->name('archive');
        Route::get('/{workflowStatus}/edit', [WorkflowStatusController::class, 'edit'])
            ->name('edit');
        Route::patch('/{workflowStatus}', [WorkflowStatusController::class, 'update'])
            ->name('update');
        Route::delete('/{workflowStatus}', [WorkflowStatusController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{workflowStatus}/restore', [WorkflowStatusController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/service-engaging')->name('settings.service-engaging.')->group(function () {
        Route::get('/', [ServiceEngagingController::class, 'index'])->name('index');
        Route::get('/create', [ServiceEngagingController::class, 'create'])->name('create');
        Route::post('/', [ServiceEngagingController::class, 'store'])->name('store');
        Route::get('/archive', [ServiceEngagingController::class, 'archive'])->name('archive');
        Route::get('/{serviceEngaging}/edit', [ServiceEngagingController::class, 'edit'])
            ->name('edit');
        Route::patch('/{serviceEngaging}', [ServiceEngagingController::class, 'update'])
            ->name('update');
        Route::delete('/{serviceEngaging}', [ServiceEngagingController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{serviceEngaging}/restore', [ServiceEngagingController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/external-wall-construction')->name('settings.external-wall-construction.')->group(function () {
        Route::get('/', [ExternalWallConstructionController::class, 'index'])->name('index');
        Route::get('/create', [ExternalWallConstructionController::class, 'create'])->name('create');
        Route::post('/', [ExternalWallConstructionController::class, 'store'])->name('store');
        Route::get('/archive', [ExternalWallConstructionController::class, 'archive'])->name('archive');
        Route::get('/{externalWallConstruction}/edit', [ExternalWallConstructionController::class, 'edit'])
            ->name('edit');
        Route::patch('/{externalWallConstruction}', [ExternalWallConstructionController::class, 'update'])
            ->name('update');
        Route::delete('/{externalWallConstruction}', [ExternalWallConstructionController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{externalWallConstruction}/restore', [ExternalWallConstructionController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/roof-type')->name('settings.roof-type.')->group(function () {
        Route::get('/', [RoofTypeController::class, 'index'])->name('index');
        Route::get('/create', [RoofTypeController::class, 'create'])->name('create');
        Route::post('/', [RoofTypeController::class, 'store'])->name('store');
        Route::get('/archive', [RoofTypeController::class, 'archive'])->name('archive');
        Route::get('/{roofType}/edit', [RoofTypeController::class, 'edit'])
            ->name('edit');
        Route::patch('/{roofType}', [RoofTypeController::class, 'update'])
            ->name('update');
        Route::delete('/{roofType}', [RoofTypeController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{roofType}/restore', [RoofTypeController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/scope-of-work')->name('settings.scope-of-work.')->group(function () {
        Route::get('/', [ScopeOfWorkController::class, 'index'])->name('index');
        Route::get('/create', [ScopeOfWorkController::class, 'create'])->name('create');
        Route::post('/', [ScopeOfWorkController::class, 'store'])->name('store');
        Route::get('/archive', [ScopeOfWorkController::class, 'archive'])->name('archive');
        Route::get('/{scopeOfWork}/edit', [ScopeOfWorkController::class, 'edit'])
            ->name('edit');
        Route::patch('/{scopeOfWork}', [ScopeOfWorkController::class, 'update'])
            ->name('update');
        Route::delete('/{scopeOfWork}', [ScopeOfWorkController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{scopeOfWork}/restore', [ScopeOfWorkController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/deliverables')->name('settings.deliverables.')->group(function () {
        Route::get('/', [DeliverableController::class, 'index'])->name('index');
        Route::get('/create', [DeliverableController::class, 'create'])->name('create');
        Route::post('/', [DeliverableController::class, 'store'])->name('store');
        Route::get('/archive', [DeliverableController::class, 'archive'])->name('archive');
        Route::get('/{deliverable}/edit', [DeliverableController::class, 'edit'])
            ->name('edit');
        Route::patch('/{deliverable}', [DeliverableController::class, 'update'])
            ->name('update');
        Route::delete('/{deliverable}', [DeliverableController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{deliverable}/restore', [DeliverableController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/level-of-difficulty')->name('settings.level-of-difficulty.')->group(function () {
        Route::get('/', [LevelOfDifficultyController::class, 'index'])->name('index');
        Route::get('/create', [LevelOfDifficultyController::class, 'create'])->name('create');
        Route::post('/', [LevelOfDifficultyController::class, 'store'])->name('store');
        Route::get('/archive', [LevelOfDifficultyController::class, 'archive'])->name('archive');
        Route::get('/{levelOfDifficulty}/edit', [LevelOfDifficultyController::class, 'edit'])
            ->name('edit');
        Route::patch('/{levelOfDifficulty}', [LevelOfDifficultyController::class, 'update'])
            ->name('update');
        Route::delete('/{levelOfDifficulty}', [LevelOfDifficultyController::class, 'destroy'])
            ->name('destroy');
        Route::post('/{levelOfDifficulty}/restore', [LevelOfDifficultyController::class, 'restore'])
            ->name('restore');
    });

    Route::prefix('settings/crm/arrival-input-files')
        ->name('settings.crm.arrival-input-files.')
        ->group(function () {
            Route::get('/', [ArrivalInputFileController::class, 'index'])->name('index');
            Route::get('/create', [ArrivalInputFileController::class, 'create'])->name('create');
            Route::post('/', [ArrivalInputFileController::class, 'store'])->name('store');
            Route::get('/archive', [ArrivalInputFileController::class, 'archive'])->name('archive');
            Route::get('/{arrivalInputFile}/edit', [ArrivalInputFileController::class, 'edit'])
                ->name('edit');
            Route::patch('/{arrivalInputFile}', [ArrivalInputFileController::class, 'update'])
                ->name('update');
            Route::delete('/{arrivalInputFile}', [ArrivalInputFileController::class, 'destroy'])
                ->name('destroy');
            Route::post('/{arrivalInputFile}/restore', [ArrivalInputFileController::class, 'restore'])
                ->name('restore');
        });

    Route::prefix('settings/crm/categories')
        ->name('settings.crm.categories.')
        ->group(function () {
            Route::get('/', [CrmCategoryController::class, 'index'])->name('index');
            Route::get('/create', [CrmCategoryController::class, 'create'])->name('create');
            Route::post('/', [CrmCategoryController::class, 'store'])->name('store');
            Route::get('/archive', [CrmCategoryController::class, 'archive'])->name('archive');
            Route::get('/{crmCategory}/edit', [CrmCategoryController::class, 'edit'])
                ->name('edit');
            Route::patch('/{crmCategory}', [CrmCategoryController::class, 'update'])
                ->name('update');
            Route::delete('/{crmCategory}', [CrmCategoryController::class, 'destroy'])
                ->name('destroy');
            Route::post('/{crmCategory}/restore', [CrmCategoryController::class, 'restore'])
                ->name('restore');
        });

    Route::get('/settings/scoring-rules', [ScoringRuleController::class, 'index'])
        ->name('settings.scoring-rules.index');
    Route::put('/settings/scoring-rules', [ScoringRuleController::class, 'update'])
        ->name('settings.scoring-rules.update');
});

Route::middleware(['auth', 'super-admin'])->group(function () {
    Route::get('/settings/memosdata', [MemosDataController::class, 'index'])
        ->name('settings.memosdata.index');
    Route::post('/settings/memosdata', [MemosDataController::class, 'update'])
        ->name('settings.memosdata.update');
    Route::post('/settings/memosdata/enable', [MemosDataController::class, 'enable'])
        ->name('settings.memosdata.enable');
    Route::post('/settings/memosdata/disable', [MemosDataController::class, 'disable'])
        ->name('settings.memosdata.disable');
    Route::post('/settings/memosdata/sites/{host}', [MemosDataController::class, 'updateSite'])
        ->where('host', '[A-Za-z0-9.\-]+')
        ->name('settings.memosdata.sites.update');
    Route::get('/settings/memosdata/download-db', [MemosDataController::class, 'downloadDatabase'])
        ->name('settings.memosdata.download-db');
    Route::get('/settings/memosdata/sites/{host}/download-db', [MemosDataController::class, 'downloadRemoteDatabase'])
        ->where('host', '[A-Za-z0-9.\-]+')
        ->name('settings.memosdata.sites.download-db');
});

Route::middleware(['auth', 'permission.route'])->group(function () {
    Route::get('/settings/user-manual', [UserManualController::class, 'index'])
        ->name('settings.user-manual');

    Route::get('/settings/activity-logs', [ActivityLogController::class, 'index'])
        ->name('settings.activity-logs.index');

    Route::prefix('settings/users')->name('settings.users.')->group(function () {
        Route::get('/', [UserAccountController::class, 'index'])->name('index');
        Route::get('/create', [UserAccountController::class, 'create'])->name('create');
        Route::post('/', [UserAccountController::class, 'store'])->name('store');
        Route::get('/archive', [UserAccountController::class, 'archive'])->name('archive');
        Route::get('/{user}', [UserAccountController::class, 'show'])->name('show');
        Route::get('/{user}/edit', [UserAccountController::class, 'edit'])->name('edit');
        Route::match(['patch', 'post'], '/{user}', [UserAccountController::class, 'update'])->name('update');
        Route::delete('/{user}', [UserAccountController::class, 'destroy'])->name('destroy');
        Route::post('/{user}/restore', [UserAccountController::class, 'restore'])->name('restore');
        Route::post('/{user}/password', [UserAccountController::class, 'updatePassword'])->name('password.update');
    });

    Route::get('/settings/password-requests', [PasswordChangeRequestController::class, 'index'])
        ->name('settings.password-requests.index');
    Route::post('/settings/password-requests/{passwordChangeRequest}/approve', [PasswordChangeRequestController::class, 'approve'])
        ->name('settings.password-requests.approve');
    Route::post('/settings/password-requests/{passwordChangeRequest}/decline', [PasswordChangeRequestController::class, 'decline'])
        ->name('settings.password-requests.decline');

    Route::prefix('settings/roles')->name('settings.roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('/create', [RoleController::class, 'create'])->name('create');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
        Route::patch('/{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
    });

    Route::get('/settings/permissions', [RolePermissionController::class, 'edit'])
        ->name('settings.permissions.edit');
    Route::patch('/settings/permissions', [RolePermissionController::class, 'update'])
        ->name('settings.permissions.update');
});

require __DIR__.'/auth.php';
