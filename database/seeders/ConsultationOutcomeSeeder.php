<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Http\Controllers\ProjectManager\ProjectController;
use App\Models\AppointmentOutcome;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The outcome the Project Manager records after each held consultation
 * so the PM's Consultation step, the customer's project page and the
 * Design Specialist's Brief > Consultation show what was discussed.
 *
 * Every held consultation without an outcome gets one: a summary for its kind of event,
 * additional details, and the reason when the customer chose not to proceed. Saved in the
 * same notes format as the Project Manager's form (ProjectController::splitNotes).
 *
 * Runs after SiteAssessmentSeeder, which skips when any outcome already exists.
 */
class ConsultationOutcomeSeeder extends Seeder
{
    /** [summary, additional details] per kind of event. */
    private const NOTES = [
        'Wedding' => [
            'Couple wants a rustic garden look in sage green and cream, with warm lighting and lots of white flowers. Stage faces the guests\' tables; a floral entrance arch and a photo wall are a must.',
            'The bride\'s family will bring their own centerpieces for five tables. Keep the aisle clear for the bridal march.',
        ],
        'Birthday' => [
            'Celebrant wants a playful pastel theme with a balloon backdrop, a dessert table and a photobooth corner.',
            'Some guests are kids: no sharp or fragile decor near the tables.',
        ],
        'Debut' => [
            'Debutante wants an elegant blush pink and gold look: grand staircase entrance, 18 roses area and a dance floor in the middle.',
            'Lights should be dimmable for the cotillion. The family prefers fresh flowers for the stage.',
        ],
        'Corporate' => [
            'Client wants a clean, modern stage in the company colors with an LED wall, a registration area and a lounge for the executives.',
            'Logo files will come from the client\'s marketing team. Set-up must finish by 6 AM on the event day.',
        ],
        'custom' => [
            'Mall wants an eye-catching center display that matches the season, with a photo spot for shoppers and lighted signage.',
            'Mall rules: free-standing structures only, ingress after 10 PM, and all materials must be fire-retardant.',
        ],
    ];

    private const REASON = 'The customer found a venue package that already includes the styling.';

    public function run(): void
    {
        $managerUserId = User::query()->where('email', Role::ProjectManager->value.'@example.com')->value('id');
        if ($managerUserId === null) {
            return;
        }

        $held = ProjectSchedule::query()
            ->with('project.serviceRequest.eventType')
            ->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->whereDoesntHave('outcome')
            ->get();

        DB::transaction(function () use ($held, $managerUserId) {
            foreach ($held as $consultation) {
                $project = $consultation->project;
                $request = $project->serviceRequest;
                $kind = $request->isCustom() ? 'custom' : ($request->eventType?->event_type_name ?? 'Corporate');
                [$summary, $additional] = self::NOTES[$kind] ?? self::NOTES['Corporate'];

                $notes = $summary.ProjectController::NOTE_ADDITIONAL.$additional;
                if ($project->customer_proceed_decision === Project::DECISION_CANCELLED) {
                    $notes .= ProjectController::NOTE_REASON.self::REASON;
                }

                AppointmentOutcome::create([
                    'schedule_id' => $consultation->schedule_id,
                    'notes' => $notes,
                    'recorded_by' => $managerUserId,
                    'recorded_at' => $consultation->end_datetime->copy()->addHour(),
                ]);
            }
        });
    }
}
