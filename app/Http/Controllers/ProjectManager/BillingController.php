<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Project;
use App\Services\ProjectManagerBilling;
use App\Services\ReservationFees;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Project Manager > Billing & Payments, laid out like the customer's:
 *  - index    every project with bills, newest first, with what needs the Project Manager next
 *  - project  one project's totals and bills, and Additional charge
 *  - show     one bill: verify or reject a payment, record cash or cheque, resolve a dispute
 *
 * The actions themselves (PaymentController, AdditionalChargeController, DisputeController)
 * return to the page they were sent from.
 */
class BillingController extends Controller
{
    public function __construct(
        private readonly ProjectManagerBilling $billing,
        private readonly ReservationFees $fees,
    ) {}

    public function index(): Response
    {
        // Reservation fees past their due date cancel their project first, as on the customer's side.
        $this->fees->cancelOverdue();

        return Inertia::render('project-manager/billing-payments', ['projects' => $this->billing->rows()]);
    }

    public function project(Project $project): Response
    {
        $this->fees->cancelOverdue($project->serviceRequest->customer_id);

        return Inertia::render('project-manager/billing-project', ['project' => $this->billing->project($project)]);
    }

    public function show(Billing $billing): Response
    {
        $this->fees->cancelOverdue($billing->project->serviceRequest->customer_id);

        return Inertia::render('project-manager/billing-bill', $this->billing->bill($billing->refresh()));
    }
}
