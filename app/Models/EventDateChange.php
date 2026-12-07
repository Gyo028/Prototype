<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One move of a project's event to a later date, with the reason.
 *
 * @property int $change_id
 * @property int $project_id
 * @property \Carbon\CarbonInterface $old_start_date
 * @property \Carbon\CarbonInterface $old_end_date
 * @property \Carbon\CarbonInterface $new_start_date
 * @property \Carbon\CarbonInterface $new_end_date
 * @property string $reason
 * @property int|null $changed_by
 * @property \Carbon\CarbonInterface $changed_at
 */
class EventDateChange extends Model
{
    protected $primaryKey = 'change_id';

    public $timestamps = false;

    protected $fillable = ['project_id', 'old_start_date', 'old_end_date', 'new_start_date', 'new_end_date', 'reason', 'changed_by', 'changed_at'];

    protected function casts(): array
    {
        return [
            'old_start_date' => 'date:Y-m-d',
            'old_end_date' => 'date:Y-m-d',
            'new_start_date' => 'date:Y-m-d',
            'new_end_date' => 'date:Y-m-d',
            'changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** "Mar 27, 2027" or "Mar 27 – 29, 2027" style range. */
    public static function range(\Carbon\CarbonInterface $start, \Carbon\CarbonInterface $end): string
    {
        return $start->isSameDay($end) ? $start->format('M j, Y') : $start->format('M j').' – '.$end->format('M j, Y');
    }
}
