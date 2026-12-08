<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reference codes carry the project type: S for standard event styling, C for
     * custom projects, with standard and custom numbered separately each year:
     * service requests "REQ-S-26-0001", projects "PRJ-C-26-0001", payments
     * "PAY-S-26-0001". Contracts and work orders take their project's number, so
     * they follow ("CON-S-26-0001", "WO-S-26-0001-F").
     *
     * Payments get a code column of their own (they were numbered by their id).
     * Saved records are renumbered here in the order they were created; the year
     * is the year created (submitted, for payments), Manila time.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_code', 16)->nullable()->unique()->after('payment_id');
        });

        $this->renumber(
            'service_requests',
            'service_request_id',
            'request_code',
            'REQ',
            DB::table('service_requests')->select(['service_request_id as id', 'created_at as dated_at', 'request_type as type'])
                ->orderBy('created_at')->orderBy('service_request_id'),
        );

        $this->renumber(
            'projects',
            'project_id',
            'project_code',
            'PRJ',
            DB::table('projects')
                ->join('service_requests', 'service_requests.service_request_id', '=', 'projects.service_request_id')
                ->select(['projects.project_id as id', 'projects.created_at as dated_at', 'service_requests.request_type as type'])
                ->orderBy('projects.created_at')->orderBy('projects.project_id'),
        );

        $this->renumber(
            'payments',
            'payment_id',
            'payment_code',
            'PAY',
            DB::table('payments')
                ->join('billings', 'billings.billing_id', '=', 'payments.billing_id')
                ->join('projects', 'projects.project_id', '=', 'billings.project_id')
                ->join('service_requests', 'service_requests.service_request_id', '=', 'projects.service_request_id')
                ->select(['payments.payment_id as id', 'payments.submitted_at as dated_at', 'service_requests.request_type as type'])
                ->orderBy('payments.submitted_at')->orderBy('payments.payment_id'),
        );
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['payment_code']);
            $table->dropColumn('payment_code');
        });

        // Back to one count per year without the type: "REQ-26-0001", "PRJ-26-0001".
        foreach ([['service_requests', 'service_request_id', 'request_code', 'REQ'], ['projects', 'project_id', 'project_code', 'PRJ']] as [$table, $key, $column, $prefix]) {
            $counts = [];

            DB::table($table)->orderBy('created_at')->orderBy($key)->select([$key, 'created_at'])->get()
                ->each(function (\stdClass $row) use ($table, $key, $column, $prefix, &$counts) {
                    $year = $this->year($row->created_at);
                    $counts[$year] = ($counts[$year] ?? 0) + 1;

                    DB::table($table)->where($key, $row->{$key})->update([$column => sprintf('%s-%s-%04d', $prefix, $year, $counts[$year])]);
                });
        }
    }

    /** Gives every row of the query (id, dated_at, type) its code, counting per type and year. */
    private function renumber(string $table, string $key, string $column, string $prefix, Builder $rows): void
    {
        $counts = [];

        $rows->get()->each(function (\stdClass $row) use ($table, $key, $column, $prefix, &$counts) {
            $letter = $row->type === 'custom' ? 'C' : 'S';
            $group = $letter.'-'.$this->year($row->dated_at);
            $counts[$group] = ($counts[$group] ?? 0) + 1;

            DB::table($table)->where($key, $row->id)->update([$column => sprintf('%s-%s-%04d', $prefix, $group, $counts[$group])]);
        });
    }

    private function year(?string $date): string
    {
        return Carbon::parse($date ?? 'now')->timezone('Asia/Manila')->format('y');
    }
};
