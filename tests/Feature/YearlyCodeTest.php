<?php

use App\Models\Contract;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ServiceRequest;
use App\Services\WorkOrders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;

/*
 * Reference codes: the type (S standard, C custom), the year created and a number
 * that starts again every year, counted separately per type.
 * Requests "REQ-S-26-0001", projects "PRJ-C-26-0001", payments "PAY-S-26-0001",
 * contracts "CON-S-26-0001" and work orders "WO-S-26-0001-F" (their project's number).
 */

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** A copy of a saved request of the given type, created "now". */
function ycNewRequest(string $type = ServiceRequest::TYPE_STANDARD): ServiceRequest
{
    $copy = ServiceRequest::query()->firstOrFail()->replicate(['request_code']);
    $copy->request_type = $type;
    $copy->save();

    return $copy;
}

test('every request, project and payment gets a unique code with its type and year', function () {
    $requests = ServiceRequest::query()->pluck('request_code');
    $projects = Project::query()->pluck('project_code');
    $payments = Payment::query()->pluck('payment_code');

    expect($requests->every(fn ($c) => preg_match('/^REQ-[SC]-\d{2}-\d{4}$/', (string) $c) === 1))->toBeTrue()
        ->and($requests->unique())->toHaveCount($requests->count())
        ->and($projects->every(fn ($c) => preg_match('/^PRJ-[SC]-\d{2}-\d{4}$/', (string) $c) === 1))->toBeTrue()
        ->and($projects->unique())->toHaveCount($projects->count())
        ->and($payments->every(fn ($c) => preg_match('/^PAY-[SC]-\d{2}-\d{4}$/', (string) $c) === 1))->toBeTrue()
        ->and($payments->unique())->toHaveCount($payments->count());
});

test('the letter follows the request type', function () {
    ServiceRequest::query()->with('project')->get()->each(function (ServiceRequest $r) {
        $letter = $r->request_type === ServiceRequest::TYPE_CUSTOM ? 'C' : 'S';

        expect($r->request_code)->toStartWith("REQ-{$letter}-");

        if ($r->project) {
            expect($r->project->project_code)->toStartWith("PRJ-{$letter}-");
        }
    });
});

test('the number counts up within a year and starts again at 0001 the next year', function () {
    Carbon::setTestNow(Carbon::parse('2030-03-01 10:00', 'Asia/Manila'));
    $first = ycNewRequest();
    $second = ycNewRequest();

    Carbon::setTestNow(Carbon::parse('2031-01-05 10:00', 'Asia/Manila'));
    $nextYear = ycNewRequest();

    expect($first->request_code)->toBe('REQ-S-30-0001')
        ->and($second->request_code)->toBe('REQ-S-30-0002')
        ->and($nextYear->request_code)->toBe('REQ-S-31-0001')
        ->and($first->fresh()->request_code)->toBe('REQ-S-30-0001'); // saved, not only on the object
});

test('standard and custom are numbered separately', function () {
    Carbon::setTestNow(Carbon::parse('2033-02-01 10:00', 'Asia/Manila'));

    $standard = ycNewRequest(ServiceRequest::TYPE_STANDARD);
    $custom = ycNewRequest(ServiceRequest::TYPE_CUSTOM);
    $nextCustom = ycNewRequest(ServiceRequest::TYPE_CUSTOM);

    expect($standard->request_code)->toBe('REQ-S-33-0001')
        ->and($custom->request_code)->toBe('REQ-C-33-0001')
        ->and($nextCustom->request_code)->toBe('REQ-C-33-0002');
});

test('the year is Manila time: just after midnight on January 1 is already the new year', function () {
    Carbon::setTestNow(Carbon::parse('2032-01-01 00:30', 'Asia/Manila')); // still Dec 31 in UTC

    expect(ycNewRequest()->request_code)->toBe('REQ-S-32-0001');
});

test('contracts and work orders use their project\'s number', function () {
    $project = Project::query()->firstOrFail();
    $number = substr($project->project_code, 4); // "S-26-0001"

    expect(Contract::codeFor($project))->toBe('CON-'.$number)
        ->and(Contract::codeFor($project))->toMatch('/^CON-[SC]-\d{2}-\d{4}$/')
        ->and(WorkOrders::code($project, ProjectSchedule::TYPE_FABRICATION))->toBe('WO-'.$number.'-F');
});
