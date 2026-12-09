<?php

namespace App\Services;

use App\Models\DesignProposal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * Capstone Scope #14: a downloadable PDF of the project quotation.
 * Decided with the user (Nov 30): the finalized quotation from #24 (after the Project Manager
 * approves it); business name, project number, customer, event type, event date, venue,
 * the lines (quantity, unit price, subtotal), the total, the date and the version.
 * No reservation fee line. The business details and logo come from config/contract.php.
 *
 * Kept in one service so the Owner / customer pages can reuse it later.
 */
class QuotationPdf
{
    /** Builds the PDF and returns its bytes. */
    public function render(DesignProposal $proposal): string
    {
        $proposal->loadMissing(['items', 'project.serviceRequest.customer', 'project.serviceRequest.eventType']);
        $project = $proposal->project;
        $request = $project->serviceRequest;

        $view = [
            'business' => config('contract.business'),
            'logo' => $this->imageDataUri(config('contract.logo')),
            'code' => (string) $project->project_code,
            'version' => $proposal->version_number,
            'date' => Carbon::parse($proposal->pm_reviewed_at ?? now(), ConsultationScheduler::TIMEZONE)->format('F j, Y'),
            'customer' => $request?->customer?->full_name ?? '—',
            'eventType' => $request?->eventType?->event_type_name ?? '—',
            'eventDate' => $request?->start_date?->format('F j, Y') ?? '—',
            'venue' => $request?->venue ?? '—',
            'items' => $proposal->items->sortBy('sort_order')->values()->map(fn ($i) => [
                'section' => $i->section ?: 'decor',
                'name' => $i->item_name,
                'description' => $i->description,
                'quantity' => (int) $i->quantity,
                'unit' => $i->unit,
                'unitPrice' => (float) $i->unit_price,
                'subtotal' => (float) $i->subtotal,
            ])->all(),
            'total' => (float) $proposal->quotation_amount,
        ];

        if (config('contract.fake_pdf')) {
            // Tests: render the template (so its errors still show) but skip dompdf, which is slow.
            $html = view('pdf.quotation', $view)->render();

            return "%PDF-1.4\n% test placeholder\n".'% '.md5($html)."\n%%EOF\n";
        }

        return Pdf::loadView('pdf.quotation', $view)->setPaper('a4')->output();
    }

    /** e.g. "PRJ-S-26-0007-Quotation-v2.pdf" */
    public function filename(DesignProposal $proposal): string
    {
        return $proposal->project->project_code.'-Quotation-v'.$proposal->version_number.'.pdf';
    }

    /** An SVG, JPG or PNG file as a data URI for the PDF, or null if it is missing. */
    private function imageDataUri(?string $file): ?string
    {
        if (! $file || ! is_file($file)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return "data:{$mime};base64,".base64_encode((string) file_get_contents($file));
    }
}