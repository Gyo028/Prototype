<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A reference code with the project type, the year it was created and a number
 * that starts again at 0001 every year: "PRJ-S-26-0001", "PRJ-C-26-0001", ...,
 * "PRJ-S-27-0001". S is a standard event styling project, C a custom project.
 * Standard and custom records are numbered separately.
 *
 * The year is the year the record was created (Manila time), not the event
 * year, so the code never changes when dates move. The type and year come
 * before the number so codes sort by type, year, then number.
 *
 * The code is given right after the record is saved, so every way of creating
 * one (customer request, the Project Manager approving it, seeders) gets it.
 * The column is unique; if two records are created at the same moment and
 * take the same number, the second one simply takes the next.
 *
 * The model sets: const CODE_PREFIX = 'PRJ'; const CODE_COLUMN = 'project_code';
 * and implements codeType(), the request type ('standard' or 'custom') of the record.
 *
 * @mixin Model
 */
trait HasYearlyCode
{
    public const CODE_TIMEZONE = 'Asia/Manila';

    /** The letter of each request type in a code. */
    public const CODE_TYPE_LETTERS = ['standard' => 'S', 'custom' => 'C'];

    protected static function bootHasYearlyCode(): void
    {
        static::created(function (self $model): void {
            if (! $model->getAttribute(static::CODE_COLUMN)) {
                $model->assignYearlyCode();
            }
        });
    }

    /** The request type ('standard' or 'custom') the code is for. */
    abstract protected function codeType(): ?string;

    /** "S" for standard, "C" for custom. */
    public static function codeTypeLetter(?string $type): string
    {
        return self::CODE_TYPE_LETTERS[$type] ?? self::CODE_TYPE_LETTERS['standard'];
    }

    /** "PRJ-S-26-0001" for a prefix, a request type, a date and a number. */
    public static function formatYearlyCode(string $prefix, ?string $type, CarbonInterface $date, int $number): string
    {
        return sprintf(
            '%s-%s-%s-%04d',
            $prefix,
            self::codeTypeLetter($type),
            Carbon::parse($date)->timezone(self::CODE_TIMEZONE)->format('y'),
            $number,
        );
    }

    /** The date whose year goes in the code. */
    protected function yearlyCodeDate(): CarbonInterface
    {
        $created = $this->getAttribute($this->getCreatedAtColumn());

        return $created instanceof CarbonInterface ? $created : Carbon::now();
    }

    public function assignYearlyCode(): void
    {
        $column = static::CODE_COLUMN;
        $start = self::formatYearlyCode(static::CODE_PREFIX, $this->codeType(), $this->yearlyCodeDate(), 0);
        $yearPrefix = substr($start, 0, -4); // "PRJ-S-26-"

        for ($attempt = 1; ; $attempt++) {
            $last = static::query()->where($column, 'like', $yearPrefix.'%')->max($column);
            $code = $yearPrefix.sprintf('%04d', $last ? (int) substr((string) $last, strlen($yearPrefix)) + 1 : 1);

            try {
                // Its own savepoint, so a clash doesn't spoil an outer transaction.
                DB::transaction(fn () => static::query()->whereKey($this->getKey())->update([$column => $code]));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }

                continue;
            }

            $this->setAttribute($column, $code);
            $this->syncOriginalAttribute($column);

            return;
        }
    }
}
