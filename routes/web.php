<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\TechnicalAdmin\BackupController;
use App\Http\Controllers\TechnicalAdmin\UserAccountController;
use App\Http\Controllers\TechnicalAdmin\EmployeeController;
use App\Http\Controllers\TechnicalAdmin\FaqController;
use App\Http\Controllers\TechnicalAdmin\WebsiteContentController;
use App\Http\Controllers\TechnicalAdmin\WebsitePhotoSlotController;
use App\Http\Controllers\TechnicalAdmin\WorkPhotoController;
use App\Http\Controllers\TechnicalAdmin\ServiceController;
use App\Http\Controllers\TechnicalAdmin\ServicesAssetsController;
use App\Http\Controllers\TechnicalAdmin\DesignThemeController;
use App\Http\Controllers\TechnicalAdmin\LayoutAssetController;
use App\Http\Controllers\TechnicalAdmin\DashboardController;
use App\Http\Controllers\TechnicalAdmin\DemoModeController;
use App\Http\Controllers\Customer\ReviewController as CustomerReviewController;
use App\Http\Controllers\Customer\ServiceRequestController;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\Customer\BillingController as CustomerBillingController;
use App\Http\Controllers\Customer\ConsultationController;
use App\Http\Controllers\Customer\ContractController as CustomerContractController;
use App\Http\Controllers\Customer\DashboardController as CustomerDashboardController;
use App\Http\Controllers\Customer\DesignProposalController;
use App\Http\Controllers\Customer\OcularVisitController;
use App\Http\Controllers\Customer\PaymentController as CustomerPaymentController;
use App\Http\Controllers\Customer\ProfileController as CustomerProfileController;
use App\Http\Controllers\Customer\RequestController as CustomerRequestController;
use App\Http\Controllers\Customer\VenueController;
use App\Http\Controllers\DesignSpecialist;
use App\Http\Controllers\Bookkeeper\ExpenseController;
use App\Http\Controllers\Bookkeeper\ProjectController as BookkeeperProjectController;
use App\Http\Controllers\Bookkeeper\FinancialReportController;
use App\Http\Controllers\ProjectExpenseRecordController;
use App\Http\Controllers\ProjectManager\ServiceRequestController as PmServiceRequestController;
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Http\Controllers\ProjectManager\ProjectStatusController as PmProjectStatusController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\CalendarController as OwnerCalendarController;
use App\Http\Controllers\Owner\DashboardController as OwnerDashboardController;
use App\Http\Controllers\Owner\DesignProposalController as OwnerDesignProposalController;
use App\Http\Controllers\Owner\ProjectController as OwnerProjectController;
use App\Http\Controllers\ProjectManager\ConsultationController as PmConsultationController;
use App\Http\Controllers\ProjectManager\PaymentController as PmPaymentController;
use App\Http\Controllers\ProjectManager\SiteAssessmentController as PmSiteAssessmentController;
use App\Http\Controllers\ProjectManager\OcularVisitController as PmOcularVisitController;
use App\Http\Controllers\ProjectManager\SiteAccessDocumentController as PmSiteAccessDocumentController;
use App\Http\Controllers\ProjectManager\DesignAssignmentController as PmDesignAssignmentController;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
use App\Http\Controllers\ProjectManager\ContractController as PmContractController;
use App\Http\Controllers\ProjectManager\AdditionalChargeController as PmAdditionalChargeController;
use App\Http\Controllers\ProjectManager\DisputeController as PmDisputeController;
use App\Http\Controllers\ProjectManager\EventDateController as PmEventDateController;
use App\Http\Controllers\ProjectManager\ExecutionScheduleController as PmExecutionScheduleController;
use App\Http\Controllers\ProjectManager\CalendarController as PmCalendarController;
use App\Http\Controllers\ProjectManager\BillingController as PmBillingController;
use App\Http\Controllers\ProjectManager\DashboardController as PmDashboardController;
use App\Http\Controllers\ProjectManager\ReviewController as PmReviewController;
use App\Http\Controllers\ProjectManager\MeetingLinkController as PmMeetingLinkController;
use App\Http\Controllers\ProjectManager\WorkOrderController as PmWorkOrderController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\WorkOrderFilesController;
use App\Http\Controllers\StaffProfileController;





Route::get('/', [PublicSiteController::class, 'landing'])->name('home');

// Address suggestions on the register page (Google Places, VenuePlaces):
// open to visitors, a few searches a minute each, since they share the daily quota.
Route::middleware(['guest', 'throttle:15,1'])->group(function () {
    Route::get('/places', [VenueController::class, 'suggest'])->name('places.suggest');
    Route::get('/places/{placeId}', [VenueController::class, 'show'])->name('places.show');
});

// "Continue with Google" (GoogleController): to Google and back, in a small window when the browser allows it.
Route::middleware('guest')->prefix('auth/google')->name('google.')->group(function () {
    Route::get('redirect', [GoogleController::class, 'redirect'])->name('redirect');
    Route::get('callback', [GoogleController::class, 'callback'])->name('callback');
});

// Email verification without logging in (the login page's "Verify your email" modal).
Route::post('/email/verification/resend', [EmailVerificationController::class, 'resend'])
    ->middleware(['guest', 'throttle:6,1'])->name('verification.resend');
// The link in the verification email: signed, expires after 60 minutes. The controller
// checks the signature itself, so an expired link lands on the login page, not a 403.
Route::get('/email/verify-link/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['throttle:6,1'])->whereNumber('id')->name('verification.verify.guest');
Route::get('/faq', [PublicSiteController::class, 'faq'])->name('faq');
Route::get('/our-works', [PublicSiteController::class, 'ourWorks'])->name('our-works');
Route::get('/services/corporate-events', [PublicSiteController::class, 'corporateEvents'])->name('services.corporate-events');
Route::get('/services/special-occasions', [PublicSiteController::class, 'specialOccasions'])->name('services.special-occasions');
Route::get('/services/custom-fabrication', [PublicSiteController::class, 'customProjects'])->name('services.custom-fabrication');

// The project files linked from a work order email: signed links for the Heads, who have no accounts.
Route::middleware(['signed', 'throttle:60,1'])->group(function () {
    Route::get('work-orders/{schedule}', [WorkOrderFilesController::class, 'show'])->name('work-orders.files');
    Route::get('work-orders/{schedule}/files/{kind}/{id?}', [WorkOrderFilesController::class, 'file'])
        ->whereIn('kind', ['order', 'instructions', 'design', 'site'])
        ->whereNumber('id')
        ->name('work-orders.file');
});
Route::get('/terms', [PublicSiteController::class, 'terms'])->name('terms');
Route::get('/privacy', [PublicSiteController::class, 'privacy'])->name('privacy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $home = $request->user()->role->homeRoute();

        return $home === 'dashboard'
            ? Inertia::render('dashboard')
            : redirect()->route($home);
    })->name('dashboard');
});

Route::middleware(['auth', 'verified', 'role:technical_admin'])
    ->prefix('technical-admin')
    ->name('technical-admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        // Database backups: the list, backing up now, and downloading one
        Route::get('backups', [BackupController::class, 'index'])->name('backups');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('backups/download', [BackupController::class, 'download'])->name('backups.download');
        Route::get('users', [UserAccountController::class, 'index'])->name('users');
        Route::post('users', [UserAccountController::class, 'store'])->name('users.store');
        Route::patch('users/{user}', [UserAccountController::class, 'update'])->name('users.update');
        Route::patch('users/{user}/archive', [UserAccountController::class, 'archive'])->name('users.archive');
        Route::patch('users/{user}/restore', [UserAccountController::class, 'restore'])->name('users.restore');
        Route::get('website-content', [WebsiteContentController::class, 'index'])->name('website-content');
        Route::put('website-content/about', [WebsiteContentController::class, 'updateAbout'])->name('website-content.about');
        Route::put('website-content/services', [WebsiteContentController::class, 'updateServices'])->name('website-content.services');
        Route::put('website-content/contact', [WebsiteContentController::class, 'updateContact'])->name('website-content.contact');
        // Photos are sent with POST (multipart); PUT/PATCH cannot carry files.
        Route::post('website-content/photos/{block}/{slot}', [WebsitePhotoSlotController::class, 'update'])->name('website-content.photos.update');
        Route::post('website-content/works', [WorkPhotoController::class, 'store'])->name('website-content.works.store');
        Route::put('website-content/works/carousel', [WorkPhotoController::class, 'carousel'])->name('website-content.works.carousel');
        Route::post('website-content/works/{photo}', [WorkPhotoController::class, 'update'])->name('website-content.works.update');
        Route::patch('website-content/works/{photo}/status', [WorkPhotoController::class, 'status'])->name('website-content.works.status');
        Route::delete('website-content/works/{photo}', [WorkPhotoController::class, 'destroy'])->name('website-content.works.destroy');
        Route::put('website-content/showcases/{page}', [WorkPhotoController::class, 'showcase'])->name('website-content.showcases.update');
        Route::post('website-content/faqs', [FaqController::class, 'store'])->name('website-content.faqs.store');
        Route::patch('website-content/faqs/{faq}', [FaqController::class, 'update'])->name('website-content.faqs.update');
        Route::delete('website-content/faqs/{faq}', [FaqController::class, 'destroy'])->name('website-content.faqs.destroy');
        Route::patch('website-content/faqs/{faq}/move', [FaqController::class, 'move'])->name('website-content.faqs.move');
        Route::get('services-assets', [ServicesAssetsController::class, 'index'])->name('services-assets');
        Route::post('services-assets/services', [ServiceController::class, 'store'])->name('services-assets.services.store');
        Route::patch('services-assets/services/{service}', [ServiceController::class, 'update'])->name('services-assets.services.update');
        Route::patch('services-assets/services/{service}/status', [ServiceController::class, 'status'])->name('services-assets.services.status');
        Route::post('services-assets/themes', [DesignThemeController::class, 'store'])->name('services-assets.themes.store');
        Route::patch('services-assets/themes/{theme}', [DesignThemeController::class, 'update'])->name('services-assets.themes.update');
        Route::patch('services-assets/themes/{theme}/status', [DesignThemeController::class, 'status'])->name('services-assets.themes.status');
        Route::post('services-assets/assets', [LayoutAssetController::class, 'store'])->name('services-assets.assets.store');
        Route::patch('services-assets/assets/{asset}', [LayoutAssetController::class, 'update'])->name('services-assets.assets.update');
        Route::patch('services-assets/assets/{asset}/status', [LayoutAssetController::class, 'status'])->name('services-assets.assets.status');
        Route::get('employees', [EmployeeController::class, 'index'])->name('employees');
        Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::patch('employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::patch('employees/{employee}/archive', [EmployeeController::class, 'archive'])->name('employees.archive');
        Route::patch('employees/{employee}/restore', [EmployeeController::class, 'restore'])->name('employees.restore');
        Route::get('demo-mode', [DemoModeController::class, 'index'])->name('demo-mode');
        Route::patch('demo-mode', [DemoModeController::class, 'update'])->name('demo-mode.update');
    });

Route::middleware(['auth', 'verified', 'role:customer'])
    ->prefix('customer')
    ->name('customer.')
    ->group(function () {
        Route::get('/', [CustomerDashboardController::class, 'index'])->name('dashboard');
        Route::get('new-request', [ServiceRequestController::class, 'create'])->name('new-request');
        Route::post('new-request', [ServiceRequestController::class, 'store'])->name('new-request.store');
        // Venue suggestions (Google Places), limited per customer so the daily quota lasts.
        Route::middleware('throttle:40,1')->group(function () {
            Route::get('venues', [VenueController::class, 'suggest'])->name('venues.suggest');
            Route::get('venues/{placeId}', [VenueController::class, 'show'])->name('venues.show');
        });
        Route::get('projects', [CustomerProjectController::class, 'index'])->name('projects');
        // The layout canvas on its own, full screen, in a new tab (filled from the page that opened it).
        Route::inertia('layout-view', 'customer/layout-view')->name('layout-view');
        Route::get('requests/{serviceRequest}', [CustomerRequestController::class, 'show'])->name('requests.show');
        Route::get('requests/{serviceRequest}/summary', [CustomerRequestController::class, 'summary'])->name('requests.summary');
        Route::get('requests/{serviceRequest}/files/{file}', [CustomerRequestController::class, 'file'])->name('requests.files.show');
        Route::get('projects/{project}', [CustomerProjectController::class, 'show'])->name('projects.show');
        // Ratings & Reviews, and rating a completed project
        Route::get('reviews', [CustomerReviewController::class, 'index'])->name('reviews');
        Route::post('projects/{project}/review', [CustomerReviewController::class, 'store'])->name('projects.review.store');
        Route::post('projects/{project}/consultation', [ConsultationController::class, 'store'])->name('projects.consultation.store');
        Route::patch('projects/{project}/consultation/reschedule', [ConsultationController::class, 'reschedule'])->name('projects.consultation.reschedule');
        Route::patch('projects/{project}/consultation/cancel', [ConsultationController::class, 'cancel'])->name('projects.consultation.cancel');
        Route::post('projects/{project}/ocular-visit', [OcularVisitController::class, 'store'])->name('projects.ocular-visit.store');
        Route::patch('projects/{project}/ocular-visit/reschedule', [OcularVisitController::class, 'reschedule'])->name('projects.ocular-visit.reschedule');
        Route::post('projects/{project}/site-access-documents', [OcularVisitController::class, 'uploadDocument'])->name('projects.site-access-documents.store');
        Route::get('projects/{project}/site-access-documents/{document}', [OcularVisitController::class, 'document'])->name('projects.site-access-documents.show');
        Route::get('projects/{project}/site-assessment/files/{file}', [OcularVisitController::class, 'file'])->name('projects.site-assessment.files.show');
        // Photos of the finished fabrication / installation (same storage as the site assessment).
        Route::get('projects/{project}/work-photos/{file}', [OcularVisitController::class, 'file'])->name('projects.work-photos');
        Route::post('projects/{project}/design-proposals/{proposal}/approve', [DesignProposalController::class, 'approve'])->name('projects.design.approve');
        Route::post('projects/{project}/design-proposals/{proposal}/revision', [DesignProposalController::class, 'requestRevision'])->name('projects.design.revision');
        Route::get('projects/{project}/design-files/{file}', [DesignProposalController::class, 'file'])->name('projects.design.files.show');
        Route::post('projects/{project}/contract/sign', [CustomerContractController::class, 'sign'])->name('projects.contract.sign');
        Route::post('projects/{project}/contract/upload', [CustomerContractController::class, 'upload'])->name('projects.contract.upload');
        Route::post('projects/{project}/contract/report', [CustomerContractController::class, 'report'])->name('projects.contract.report');
        Route::get('projects/{project}/contracts/{contract}/file', [CustomerContractController::class, 'file'])->name('projects.contract.file');
        Route::get('billing', [CustomerBillingController::class, 'index'])->name('billing');
        Route::get('billing/projects/{project}', [CustomerBillingController::class, 'project'])->name('billing.project');
        Route::get('billing/{billing}', [CustomerBillingController::class, 'show'])->name('billing.show');
        Route::post('billing/{billing}/payments', [CustomerBillingController::class, 'pay'])->name('billing.pay');
        Route::post('billing/{billing}/dispute', [CustomerBillingController::class, 'dispute'])->name('billing.dispute');
        Route::get('billing/{billing}/dispute-proof', [CustomerBillingController::class, 'disputeProof'])->name('billing.dispute-proof');
        Route::get('payments/{payment}/receipt', [CustomerPaymentController::class, 'receipt'])->name('payments.receipt');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::get('profile', [CustomerProfileController::class, 'edit'])->name('profile');
        Route::patch('profile', [CustomerProfileController::class, 'update'])->name('profile.update');
    });

Route::middleware(['auth', 'verified', 'role:project_manager'])
    ->prefix('project-manager')
    ->name('project-manager.')
    ->group(function () {
        // Dashboard
        Route::get('/', [PmDashboardController::class, 'index'])->name('dashboard');
        // Service Requests
        Route::get('service-requests', [PmServiceRequestController::class, 'index'])->name('service-requests');
        Route::get('service-requests/{serviceRequest}', [PmServiceRequestController::class, 'show'])->name('service-requests.show');
        Route::patch('service-requests/{serviceRequest}/approve', [PmServiceRequestController::class, 'approve'])->name('service-requests.approve');
        Route::patch('service-requests/{serviceRequest}/reject', [PmServiceRequestController::class, 'reject'])->name('service-requests.reject');
        Route::get('service-requests/{serviceRequest}/files/{file}', [PmServiceRequestController::class, 'file'])->name('service-requests.file');
        // Projects and the consultation
        Route::get('projects', [PmProjectController::class, 'index'])->name('projects');
        Route::get('projects/{project}', [PmProjectController::class, 'show'])->name('projects.show');
        Route::patch('projects/{project}/consultation', [PmConsultationController::class, 'update'])->name('projects.consultation');
        Route::patch('projects/{project}/consultation/decision', [PmConsultationController::class, 'decide'])->name('projects.consultation.decision');
        // Verify online payments
        Route::patch('projects/{project}/payments/{payment}/verify', [PmPaymentController::class, 'verify'])->name('projects.payments.verify');
        Route::patch('projects/{project}/payments/{payment}/reject', [PmPaymentController::class, 'reject'])->name('projects.payments.reject');
        Route::get('payments/{payment}/receipt', [PmPaymentController::class, 'receipt'])->name('payments.receipt');
        // Record cash / cheque payments
        Route::post('projects/{project}/payments', [PmPaymentController::class, 'record'])->name('projects.payments.record');
        // Add additional charges
        Route::post('projects/{project}/additional-charges', [PmAdditionalChargeController::class, 'store'])->name('projects.additional-charges');
        // Review and resolve billing disputes
        Route::patch('projects/{project}/disputes/{billing}/review', [PmDisputeController::class, 'review'])->name('projects.disputes.review');
        Route::patch('projects/{project}/disputes/{billing}/resolve', [PmDisputeController::class, 'resolve'])->name('projects.disputes.resolve');
        Route::get('projects/{project}/disputes/{billing}/proof', [PmDisputeController::class, 'proof'])->name('projects.disputes.proof');
        // Fabrication and installation: schedule or reschedule a stage (each sends the work order), resend, files
        Route::put('projects/{project}/execution-schedule/{phase}', [PmExecutionScheduleController::class, 'store'])->whereIn('phase', ['fabrication', 'installation'])->name('projects.execution-schedule');
        Route::put('projects/{project}/execution-schedule/{phase}/reschedule', [PmExecutionScheduleController::class, 'reschedule'])->whereIn('phase', ['fabrication', 'installation'])->name('projects.execution-schedule.reschedule');
        Route::post('projects/{project}/work-orders/{phase}', [PmWorkOrderController::class, 'send'])->whereIn('phase', ['fabrication', 'installation'])->name('projects.work-orders.send');
        Route::get('projects/{project}/work-orders/{schedule}/{file}', [PmWorkOrderController::class, 'file'])->whereIn('file', ['pdf', 'instructions'])->name('projects.work-orders.file');
        // Update the project's status
        Route::post('projects/{project}/assignments/{phase}/complete', [PmProjectStatusController::class, 'complete'])->whereIn('phase', ['fabrication', 'installation'])->name('projects.assignments.complete');
        Route::patch('projects/{project}/status', [PmProjectStatusController::class, 'update'])->name('projects.status');
        // Move the event to a later date (agreed with the customer), with the reason
        Route::patch('projects/{project}/event-date', [PmEventDateController::class, 'update'])->name('projects.event-date');
        // The online consultation's meeting link, emailed to the customer
        Route::patch('projects/{project}/consultation/meeting-link', [PmMeetingLinkController::class, 'send'])->name('projects.consultation.meeting-link');
        // Site assessment (and the site access documents)
        Route::post('projects/{project}/site-assessment', [PmSiteAssessmentController::class, 'store'])->name('projects.site-assessment');
        Route::get('projects/{project}/site-assessment/files/{file}', [PmSiteAssessmentController::class, 'file'])->name('projects.site-assessment.file');
        Route::patch('projects/{project}/ocular-visit/confirm', [PmOcularVisitController::class, 'confirm'])->name('projects.ocular-visit.confirm');
        Route::patch('projects/{project}/site-access-documents/request', [PmOcularVisitController::class, 'requestDocuments'])->name('projects.site-access-documents.request');
        Route::patch('projects/{project}/ocular-visit/reschedule', [PmOcularVisitController::class, 'reschedule'])->name('projects.ocular-visit.reschedule');
        Route::get('projects/{project}/site-access-documents/{document}', [PmSiteAccessDocumentController::class, 'show'])->name('projects.site-access-documents.show');
        // Assign a Design Specialist
        Route::patch('projects/{project}/design-assignment', [PmDesignAssignmentController::class, 'update'])->name('projects.design-assignment');
        Route::patch('projects/{project}/design-assignment/deadline', [PmDesignAssignmentController::class, 'deadline'])->name('projects.design-assignment.deadline');
        // Review the design proposal
        Route::patch('projects/{project}/design-proposal/approve', [PmDesignProposalController::class, 'approve'])->name('projects.design-proposal.approve');
        Route::patch('projects/{project}/design-proposal/return', [PmDesignProposalController::class, 'returnForRevision'])->name('projects.design-proposal.return');
        Route::get('projects/{project}/design-proposal/files/{file}', [PmDesignProposalController::class, 'file'])->name('projects.design-proposal.file');
        // Capstone Scope #14: the finalized quotation as a PDF
        Route::get('projects/{project}/design-proposal/quotation', [PmDesignProposalController::class, 'quotation'])->name('projects.design-proposal.quotation');
        // The project contract: correct the event details before signing, then verify or reject it
        Route::patch('projects/{project}/contract/details', [PmContractController::class, 'details'])->name('projects.contract.details');
        Route::patch('projects/{project}/contract/approve', [PmContractController::class, 'approve'])->name('projects.contract.approve');
        Route::patch('projects/{project}/contract/reject', [PmContractController::class, 'reject'])->name('projects.contract.reject');
        Route::get('projects/{project}/contracts/{contract}/file', [PmContractController::class, 'file'])->name('projects.contract.file');
        // Billing & Payments: the list, one project's bills, one bill
        Route::get('billing-payments', [PmBillingController::class, 'index'])->name('billing-payments');
        Route::get('billing-payments/projects/{project}', [PmBillingController::class, 'project'])->name('billing-payments.project');
        Route::get('billing-payments/bills/{billing}', [PmBillingController::class, 'show'])->name('billing-payments.bill');
        // The calendar of every project's milestones
        Route::get('calendar', [PmCalendarController::class, 'index'])->name('calendar');
        // Customer reviews, and featuring them on the website
        Route::get('reviews', [PmReviewController::class, 'index'])->name('reviews');
        Route::patch('reviews/{project}/feature', [PmReviewController::class, 'feature'])->name('reviews.feature');
    });

Route::middleware(['auth', 'verified', 'role:design_specialist'])
    ->prefix('design-specialist')
    ->name('design-specialist.')
    ->group(function () {
        Route::get('/', fn () => to_route('design-specialist.projects'))->name('dashboard');
        Route::get('projects', [DesignSpecialist\ProjectController::class, 'index'])->name('projects');
        Route::get('projects/{project}', [DesignSpecialist\ProjectController::class, 'show'])->name('projects.show');
        Route::get('projects/{project}/request-files/{file}', [DesignSpecialist\ProjectController::class, 'requestFile'])->name('projects.request-files.show');
        Route::get('projects/{project}/site-assessment/files/{file}', [DesignSpecialist\ProjectController::class, 'siteAssessmentFile'])->name('projects.site-assessment.files.show');
        Route::post('projects/{project}/proposal', [DesignSpecialist\DesignProposalController::class, 'save'])->name('projects.proposal.save');
        Route::get('projects/{project}/proposal-files/{file}', [DesignSpecialist\DesignProposalController::class, 'file'])->name('projects.proposal-files.show');
    });

Route::middleware(['auth', 'verified', 'role:owner'])
    ->prefix('owner')
    ->name('owner.')
    ->group(function () {
        Route::get('/', [OwnerDashboardController::class, 'index'])->name('dashboard');
        Route::get('projects', [OwnerProjectController::class, 'index'])->name('projects');
        Route::get('projects/{project}', [OwnerProjectController::class, 'show'])->name('projects.show');
        // "View project details": the original request, read-only, and its files
        Route::get('projects/{project}/request', [OwnerProjectController::class, 'request'])->name('projects.request');
        Route::get('requests/{serviceRequest}/files/{file}', [PmServiceRequestController::class, 'file'])->name('requests.file');
        // Final records shown on the project page: assessment and consultation files, the verified contract
        Route::get('projects/{project}/files/{file}', [PmSiteAssessmentController::class, 'file'])->name('projects.file');
        Route::get('projects/{project}/contracts/{contract}/file', [PmContractController::class, 'file'])->name('projects.contract.file');
        Route::get('calendar', [OwnerCalendarController::class, 'index'])->name('calendar');
        // The Owner's review of a design proposal, done on the project page (Project Manager → Owner → customer)
        Route::patch('design-proposals/{project}/approve', [OwnerDesignProposalController::class, 'approve'])->name('design-proposals.approve');
        Route::patch('design-proposals/{project}/return', [OwnerDesignProposalController::class, 'returnForRevision'])->name('design-proposals.return');
        Route::get('design-proposals/{project}/files/{file}', [OwnerDesignProposalController::class, 'file'])->name('design-proposals.file');
    });

Route::middleware(['auth', 'verified', 'role:bookkeeper'])
    ->prefix('bookkeeper')
    ->name('bookkeeper.')
    ->group(function () {
        // No dashboard for this role: it opens on the Projects table.
        Route::get('/', fn () => to_route('bookkeeper.projects'))->name('dashboard');

        Route::get('/projects', [BookkeeperProjectController::class, 'index'])->name('projects');
        Route::get('/projects/{project}', [BookkeeperProjectController::class, 'show'])->name('projects.show');
        Route::post('/projects/{project}/expenses', [ExpenseController::class, 'store'])->name('projects.expenses.store');
        Route::scopeBindings()->group(function () {
            Route::post('/projects/{project}/expenses/{expense}', [ExpenseController::class, 'update'])->name('projects.expenses.update');
            Route::patch('/projects/{project}/expenses/{expense}/archive', [ExpenseController::class, 'archive'])->name('projects.expenses.archive');
            Route::patch('/projects/{project}/expenses/{expense}/restore', [ExpenseController::class, 'restore'])->name('projects.expenses.restore');
        });
        Route::get('/payments/{payment}/receipt', [PmPaymentController::class, 'receipt'])->name('payments.receipt');

        Route::get('/financial-reports', [FinancialReportController::class, 'index'])->name('financial-reports');
        Route::get('/financial-reports/export/{format}', [FinancialReportController::class, 'export'])
            ->whereIn('format', ['pdf', 'xlsx'])
            ->name('financial-reports.export');
    });

// An expense's receipt and change trail, viewable by the Bookkeeper, Owner and Project Manager.
// Every staff role: My Profile (from the user in the top bar) and Notifications,
// under the role's own section, e.g. /project-manager/profile.
foreach (['technical_admin', 'project_manager', 'design_specialist', 'owner', 'bookkeeper'] as $staffRole) {
    $section = str_replace('_', '-', $staffRole);
    Route::middleware(['auth', 'verified', "role:{$staffRole}"])
        ->prefix($section)
        ->name("{$section}.")
        ->group(function () {
            Route::get('profile', [StaffProfileController::class, 'edit'])->name('profile');
            Route::patch('profile', [StaffProfileController::class, 'update'])->name('profile.update');
            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
        });
}

// Notification actions, for every signed-in role: each works only on the person's own notifications.
Route::middleware(['auth', 'verified'])
    ->prefix('notifications')
    ->name('notifications.')
    ->group(function () {
        Route::get('{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('open');
        Route::patch('{notification}/archive', [NotificationController::class, 'archive'])->whereUuid('notification')->name('archive');
        Route::post('read-all', [NotificationController::class, 'readAll'])->name('read-all');
        Route::post('archive-read', [NotificationController::class, 'archiveRead'])->name('archive-read');
    });

Route::middleware(['auth', 'verified', 'role:bookkeeper,owner,project_manager'])
    ->prefix('project-expenses')
    ->name('project-expenses.')
    ->group(function () {
        Route::get('/{expense}/history', [ProjectExpenseRecordController::class, 'history'])->name('history');
        Route::get('/{expense}/receipt', [ProjectExpenseRecordController::class, 'receipt'])->name('receipt');
    });

require __DIR__.'/settings.php';