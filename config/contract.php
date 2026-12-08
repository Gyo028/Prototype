<?php

/*
 * The project contract.
 *
 * Developers: edit the values here; edit the layout in
 * resources/views/pdf/contract.blade.php.
 *
 * A contract keeps the values it was issued with (they are saved with it), so
 * changes here apply to contracts issued after the change. While developing,
 * `php artisan contracts:regenerate` rebuilds the PDFs of contracts nobody has
 * signed yet.
 *
 * The clauses below are placeholders until the client gives the real terms.
 */

return [

    // The business, as it appears on the contract.
    'business' => [
        'name' => "GR3AT A's Event Styling Services",
        'address' => env('CONTRACT_BUSINESS_ADDRESS') ?: 'Business address to follow',
        'contact' => env('CONTRACT_BUSINESS_CONTACT') ?: 'Contact number and email to follow',
        // Who signs for the business (a test name until the client gives the real one).
        'representative' => env('CONTRACT_BUSINESS_REPRESENTATIVE') ?: 'Angela Santiago',
        'representative_title' => 'Owner',
    ],

    /*
     * The Owner's signature, added to the contract when the Project Manager
     * verifies it. This is a sample for testing: replace the file with the real
     * signature as SVG or JPG (both work without the PHP GD extension; a PNG
     * needs GD), or point this to another file.
     */
    'owner_signature' => env('CONTRACT_OWNER_SIGNATURE') ?: resource_path('signatures/owner-signature.svg'),

    // Logo at the top of the PDF. A JPG works without the PHP GD extension.
    'logo' => public_path('images/contract-logo.jpg'),

    /*
     * Final billing: one final bill for the approved quotation minus the
     * reservation fee, issued when the customer signs the contract. It is paid in full,
     * at the latest on the event day (the last day for multi-day projects). Work starts
     * once the contract is verified. Completion is tracked separately from the payment.
     */

    /*
     * Tests only: skip dompdf and save a tiny placeholder PDF instead (the
     * Blade template is still rendered, so template errors still fail). The
     * contract tests switch this off to check a real PDF is made.
     */
    'fake_pdf' => (bool) env('CONTRACT_FAKE_PDF', false),

    // A physically signed copy the customer uploads.
    'upload' => [
        'max_mb' => 10,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    /*
     * The clauses, in order: heading => text. Add, remove or reorder freely.
     * This placeholder can be used in the text:  :due_by  (the final bill's latest date)
     */
    'terms' => [
        'Scope of services' => 'The Service Provider will provide the event styling services and items listed in the approved quotation attached to this contract. Changes to the scope after signing are treated as additional charges and are billed separately.',
        'Payment' => 'The Client pays the final billing (the approved quotation less the reservation fee already paid) in full, in one payment, any time after this contract is signed and no later than :due_by. Work on the project starts once this contract is verified.',
        'Reservation fee' => 'The reservation fee secures the event date and is non-refundable.',
        // The amounts kept are placeholders until the client confirms them.
        'Cancellation' => 'If the Client cancels after signing, the Service Provider keeps, from the payments made and from the amounts still due: (a) before fabrication starts, 30% of the contract price; (b) once fabrication has started, the cost of the items already fabricated or purchased, and at least 50% of the contract price; (c) once fabrication is done, or within 14 days of the event, the full contract price. The reservation fee is not refunded in any case. Any amount above these is refunded to the Client.',
        'Venue access' => 'The Client makes sure the Service Provider can enter the venue for ingress and egress on the scheduled dates, including any permits the venue requires.',
        'Damages and loss' => 'Items provided by the Service Provider remain its property unless stated otherwise. The Client is responsible for damage to or loss of these items caused by the Client or the Client\'s guests.',
        'Force majeure' => 'Neither party is liable for delays caused by events beyond its control, such as natural disasters or government restrictions. The parties will agree in good faith on a new date or other arrangement.',
        'Rescheduling' => 'If the event cannot proceed on the agreed date due to causes beyond either party\'s control, such as natural disasters or government restrictions, the parties may agree on a later date, subject to the Service Provider\'s availability. This contract remains in effect for the new date; the change and its reason are recorded by the Service Provider, and the final billing is then due by the new event date.',
    ],

];
