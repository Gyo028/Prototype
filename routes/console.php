<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reservation fees not paid by their due date: mark the bill overdue and cancel the project.
Artisan::command('billings:cancel-overdue', function (App\Services\ReservationFees $fees) {
    $this->info($fees->cancelOverdue().' project(s) cancelled for an unpaid reservation fee.');
})->purpose('Cancel projects whose reservation fee was not paid by the due date');

Illuminate\Support\Facades\Schedule::command('billings:cancel-overdue')->dailyAt('00:10')->timezone('Asia/Manila');

// Developers: rebuild the PDFs of contracts nobody has signed yet, after editing
// resources/views/pdf/contract.blade.php or config/contract.php.
Artisan::command('contracts:regenerate', function (App\Services\Contracts $contracts) {
    $this->info($contracts->regenerateUnsigned().' unsigned contract(s) regenerated.');
})->purpose('Rebuild unsigned contract PDFs from the current template');

// Capstone Scope #11 (leader, Nov 30): email each Fabrication / Installation Head 2 days before the target date.
Artisan::command('schedules:remind-deadlines', function (App\Services\DeadlineReminders $reminders) {
    $this->info($reminders->send().' deadline reminder(s) sent.');
})->purpose('Email the Heads whose fabrication / installation is due in 2 days');

Illuminate\Support\Facades\Schedule::command('schedules:remind-deadlines')->dailyAt('08:00')->timezone('Asia/Manila');
// The consultation booking week (ConsultationDeadlines): a reminder 2 days before it ends,
// and projects with nothing booked by then are cancelled.
Artisan::command('consultations:remind', function (App\Services\ConsultationDeadlines $deadlines) {
    $this->info($deadlines->remind().' consultation reminder(s) sent.');
})->purpose('Remind customers to book their consultation 2 days before their booking week ends');

Artisan::command('consultations:cancel-unbooked', function (App\Services\ConsultationDeadlines $deadlines) {
    $this->info($deadlines->cancelUnbooked().' project(s) cancelled with no consultation booked.');
})->purpose('Cancel projects with no consultation booked within a week of approval');

Illuminate\Support\Facades\Schedule::command('consultations:cancel-unbooked')->dailyAt('00:15')->timezone('Asia/Manila');
Illuminate\Support\Facades\Schedule::command('consultations:remind')->dailyAt('08:05')->timezone('Asia/Manila');

// The evening before each consultation, the customer and the Project Manager are reminded (ConsultationReminders).
Artisan::command('consultations:remind-tomorrow', function (App\Services\ConsultationReminders $reminders) {
    $this->info($reminders->sendForTomorrow().' consultation(s) tomorrow: reminders sent.');
})->purpose("Remind the customer and the Project Manager of tomorrow's consultations");

Illuminate\Support\Facades\Schedule::command('consultations:remind-tomorrow')->dailyAt('18:00')->timezone('Asia/Manila');

// The ocular visit booking window (OcularVisitDeadlines) and the evening-before reminders (OcularVisitReminders).
Artisan::command('ocular-visits:remind', function (App\Services\OcularVisitDeadlines $deadlines) {
    $this->info($deadlines->remind().' ocular visit booking reminder(s) sent.');
})->purpose('Remind customers to book their ocular visit 2 days before their booking window ends');

Artisan::command('ocular-visits:cancel-unbooked', function (App\Services\OcularVisitDeadlines $deadlines) {
    $this->info($deadlines->cancelUnbooked().' project(s) cancelled with no ocular visit booked.');
})->purpose('Cancel projects with no ocular visit booked within 2 weeks of the reservation fee');

Artisan::command('ocular-visits:remind-tomorrow', function (App\Services\OcularVisitReminders $reminders) {
    $this->info($reminders->sendForTomorrow().' ocular visit(s) tomorrow: reminders sent.');
})->purpose("Remind the customer and the Project Manager of tomorrow's ocular visits");

Illuminate\Support\Facades\Schedule::command('ocular-visits:cancel-unbooked')->dailyAt('00:20')->timezone('Asia/Manila');
Illuminate\Support\Facades\Schedule::command('ocular-visits:remind')->dailyAt('08:10')->timezone('Asia/Manila');
Illuminate\Support\Facades\Schedule::command('ocular-visits:remind-tomorrow')->dailyAt('18:05')->timezone('Asia/Manila');

// Database backups (config/backup.php): clean up old backups, then back up the database,
// every night. Technical Admin > Backups shows the results.
Illuminate\Support\Facades\Schedule::command('backup:clean')->dailyAt('01:45')->timezone('Asia/Manila');
Illuminate\Support\Facades\Schedule::command('backup:run --only-db')->dailyAt('02:00')->timezone('Asia/Manila');
