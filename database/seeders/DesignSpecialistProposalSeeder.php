<?php

namespace Database\Seeders;

use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Project;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The design proposals of the Design Specialist demo projects (DesignSpecialistSampleSeeder,
 * same seeding run), one design state each; see that seeder for the list.
 *
 * Also gives every other assigned sample project a design deadline (two weeks after it was
 * assigned), so the Design Specialist's Deadline column isn't empty.
 *
 * Each project uploads its sample 2D design once; its versions point to that file (keeps the
 * seeding quick on the remote storage). Runs after DesignProposalSeeder.
 */
class DesignSpecialistProposalSeeder extends Seeder
{
    private const SAMPLES = __DIR__.'/samples/design-proposal';

    /** Reviewer remarks, in the order the many-versions sample uses them. */
    private const RETURNS = [
        ['pm', 'The stage backdrop is too wide for the hall; keep it within 8 m.'],
        ['owner', 'Use our own rattan lamps instead of the rented ones to bring the cost down.'],
        ['customer', 'Please make the color palette warmer: champagne and gold, less white.'],
        ['pm', 'The registration booth blocks the fire exit on the left; move it near the entrance.'],
        ['owner', 'Add our branding panel beside the stage, as in last year\'s set-up.'],
        ['customer', 'We now expect 420 guests. Please add two more table sets.'],
        ['pm', 'Price the LED wall per day (2 days), not per event.'],
        ['owner', 'Swap the fresh flowers for foam flowers; they last both days.'],
        ['customer', 'Can the lounge area be closer to the stage? The CEO will sit there.'],
        ['pm', 'Check the photobooth price; it is higher than the supplier list.'],
        ['customer', 'Please add a step-and-repeat wall at the entrance for photos.'],
    ];

    public function run(): void
    {
        $plans = DesignSpecialistSampleSeeder::$plans;

        DB::transaction(function () use ($plans) {
            if ($plans !== []) {
                $projects = Project::query()->with('serviceRequest')->whereIn('project_id', array_keys($plans))->get()->keyBy('project_id');

                foreach ($plans as $projectId => $state) {
                    if (($project = $projects->get($projectId)) && ! $project->designProposals()->exists()) {
                        $this->seed($project, $state);
                    }
                }
            }

            // Every other assigned sample: a deadline two weeks after it was assigned.
            Project::query()
                ->whereNotNull('design_specialist_id')
                ->whereNull('design_deadline')
                ->whereNotNull('design_assigned_at')
                ->get()
                ->each(fn (Project $p) => $p->update(['design_deadline' => $p->design_assigned_at->copy()->addDays(14)->toDateString()]));
        });
    }

    private function seed(Project $project, string $state): void
    {
        if ($state === 'to_design') {
            return; // nothing yet: the Design Specialist's turn
        }

        $assigned = Carbon::parse($project->design_assigned_at);
        $file = $this->sampleFile($project);

        switch ($state) {
            case 'draft':
                $this->version($project, 1, $file, null, [
                    'status' => DesignProposal::STATUS_DRAFT,
                    'designer_notes' => 'Kept the client\'s blue and silver colors; the LED wall price is still to be confirmed.',
                ], items: [
                    ['Stage backdrop with company logo', 1, 'set', 95000],
                    ['Registration booth', 2, 'set', 18000],
                    ['LED wall, 2 days', 1, 'lot', 0], // no price yet: "Needs a price"
                ]);

                return;

            case 'pm_review':
                $this->version($project, 1, $file, $assigned->copy()->addDays(5), [
                    'designer_notes' => 'Followed the site assessment: free-standing pieces only, nothing on the walls.',
                ]);

                return;

            case 'owner_review':
                $at = $assigned->copy()->addDays(6);
                $this->version($project, 1, $file, $at, [
                    'external_link' => 'https://drive.google.com/drive/folders/sample-3d-files',
                    'designer_notes' => '3D files are in the Drive folder (over 10 MB).',
                    'pm_review_decision' => DesignProposal::APPROVED,
                    'pm_remarks' => 'Prices checked against the supplier list.',
                    'pm_reviewed_at' => $at->copy()->addHours(20),
                ]);

                return;

            case 'revision_pm':
                $at = $assigned->copy()->addDays(4);
                $this->version($project, 1, $file, $at, [
                    'pm_review_decision' => DesignProposal::REVISION_REQUESTED,
                    'pm_remarks' => "1. The entrance arch is too tall for the 2.4 m door; lower it to 2.2 m.\n2. Add the 12 tables for 120 guests (10 per table).\n3. The backdrop color should be blush pink, as agreed at the consultation.",
                    'pm_reviewed_at' => $at->copy()->addDay(),
                ]);

                return;

            case 'revision_owner':
                $at = $assigned->copy()->addDays(3);
                $this->version($project, 1, $file, $at, [
                    'pm_review_decision' => DesignProposal::REVISION_REQUESTED,
                    'pm_remarks' => 'The stage must face the garden doors, as in the site assessment report.',
                    'pm_reviewed_at' => $at->copy()->addDay(),
                ]);
                $at = $assigned->copy()->addDays(7);
                $this->version($project, 2, $file, $at, [
                    'designer_notes' => 'Turned the stage to face the garden doors.',
                    'pm_review_decision' => DesignProposal::APPROVED,
                    'pm_reviewed_at' => $at->copy()->addHours(18),
                    'owner_review_decision' => DesignProposal::REVISION_REQUESTED,
                    'owner_remarks' => "Use our own synthetic rattan chairs and drum tables instead of renting.\nIt lowers the cost and shows our products.",
                    'owner_reviewed_at' => $at->copy()->addDays(2),
                ], items: [
                    ['Stage backdrop, garden-facing', 1, 'set', 140000],
                    ['Floral arrangements', 20, 'pc', 6500],
                    ['Rented chairs and tables', 20, 'set', 3500],
                    ['Warm string lights', 15, 'roll', 2500],
                ]);

                return;

            case 'many_versions':
                $total = count(self::RETURNS) + 1;
                for ($v = 1; $v <= $total; $v++) {
                    $at = $assigned->copy()->addDays($v * 3);
                    $previous = self::RETURNS[$v - 2][1] ?? null;
                    $base = [
                        'designer_notes' => $previous ? 'Changed per the remarks on version '.($v - 1).'.' : null,
                    ];

                    if ($v === $total) {
                        // The newest: approved by the PM and the Owner, waiting for the customer.
                        $this->version($project, $v, $file, $at, $base + [
                            'pm_review_decision' => DesignProposal::APPROVED,
                            'pm_reviewed_at' => $at->copy()->addHours(20),
                            'owner_review_decision' => DesignProposal::APPROVED,
                            'owner_reviewed_at' => $at->copy()->addDay(),
                        ], scale: 1 - $v * 0.01);

                        continue;
                    }

                    [$by, $remarks] = self::RETURNS[$v - 1];
                    $this->version($project, $v, $file, $at, $base + match ($by) {
                        'pm' => ['pm_review_decision' => DesignProposal::REVISION_REQUESTED, 'pm_remarks' => $remarks, 'pm_reviewed_at' => $at->copy()->addHours(20)],
                        'owner' => [
                            'pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => $at->copy()->addHours(20),
                            'owner_review_decision' => DesignProposal::REVISION_REQUESTED, 'owner_remarks' => $remarks, 'owner_reviewed_at' => $at->copy()->addDay(),
                        ],
                        default => [
                            'pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => $at->copy()->addHours(20),
                            'owner_review_decision' => DesignProposal::APPROVED, 'owner_reviewed_at' => $at->copy()->addDay(),
                            'customer_decision' => DesignProposal::REVISION_REQUESTED, 'customer_remarks' => $remarks, 'decision_date' => $at->copy()->addDays(2),
                        ],
                    }, scale: 1 - $v * 0.01);
                }

                return;
        }
    }

    /**
     * One version with its 2D file and quotation lines.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: int, 2: string, 3: float|int}>|null  $items  item, quantity, unit, unit price
     */
    private function version(Project $project, int $version, string $file, ?Carbon $submittedAt, array $attributes, ?array $items = null, float $scale = 1.0): void
    {
        $lines = collect($items ?? $this->defaultItems($project))->map(fn ($l) => [
            'item_name' => $l[0],
            'description' => null,
            'quantity' => $l[1],
            'unit' => $l[2],
            'unit_price' => round($l[3] * $scale, -2),
            'subtotal' => round($l[3] * $scale, -2) * $l[1],
        ]);

        // $attributes first: they win over the defaults (e.g. a draft's status).
        $proposal = DesignProposal::create($attributes + [
            'project_id' => $project->project_id,
            'design_specialist_id' => $project->design_specialist_id,
            'version_number' => $version,
            'quotation_amount' => $lines->sum('subtotal'),
            'status' => DesignProposal::STATUS_SUBMITTED,
            'submitted_at' => $submittedAt,
        ]);

        foreach ($lines->values() as $i => $line) {
            $proposal->items()->create($line + ['sort_order' => $i + 1]);
        }

        $proposal->files()->create([
            'file_category' => DesignProposalFile::CATEGORY_2D,
            'file_name' => "design-proposal-v{$version}.pdf",
            'file_path' => $file,
            'is_current' => true,
        ]);

        // Keep "Saved at …" and the history dates in step with the sample dates.
        $proposal->forceFill(['created_at' => $submittedAt ?? now(), 'updated_at' => $submittedAt ?? now()])->saveQuietly();
    }

    /** The sample 2D design, uploaded once per project. */
    private function sampleFile(Project $project): string
    {
        $path = sprintf('customers/%d/projects/%d/design-proposal/sample-2d-design.pdf', $project->serviceRequest->customer_id, $project->project_id);
        Storage::put($path, file_get_contents(self::SAMPLES.'/design-proposal-v1.pdf'));

        return $path;
    }

    /** @return list<array{0: string, 1: int, 2: string, 3: int}> */
    private function defaultItems(Project $project): array
    {
        if ($project->serviceRequest->isCustom()) {
            return [
                ['Center display structure', 1, 'set', 180000],
                ['Lighted signage', 2, 'pc', 35000],
                ['Foam flower installation', 1, 'lot', 60000],
                ['Sticker decals and tarpaulin prints', 1, 'lot', 25000],
            ];
        }

        return [
            ['Stage backdrop', 1, 'set', 120000],
            ['Entrance arch', 1, 'set', 45000],
            ['Floral arrangements', 15, 'pc', 6500],
            ['Round table set, 10 seats', 12, 'set', 2000],
            ['Warm string lights', 10, 'roll', 2500],
        ];
    }
}
