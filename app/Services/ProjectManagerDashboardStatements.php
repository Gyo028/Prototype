<?php

namespace App\Services;

/**
 * The short statements on the Project Manager dashboard: the request pipeline and the
 * ongoing projects. Written from the same figures their panels show, with a fixed wording
 * for each case; they report and never predict. No database access here.
 */
class ProjectManagerDashboardStatements
{
    /**
     * @param  array{received: int, pending: int, approved: int, rejected: int, booked: int, contracted: int}  $p
     */
    public function pipeline(array $p, string $label): string
    {
        if ($p['received'] === 0) {
            return "No service requests came in during {$label}.";
        }

        $sentences = [$this->count($p['received'], 'request').' came in during '.$label.'.'];

        if ($p['approved'] === 0) {
            $sentences[] = $p['pending'] > 0
                ? 'None has been approved yet.'
                : 'None was approved.';
        } else {
            $rate = (int) floor($p['booked'] / $p['approved'] * 100);
            $sentences[] = $p['approved'].' '.$this->be($p['approved'], 'past').' approved, '
                .$p['booked'].' '.$this->be($p['booked']).' booked and '
                .$p['contracted'].' '.($p['contracted'] === 1 ? 'has' : 'have').' a verified contract, so '
                .$rate.'% of approved requests have become booked projects so far.';
        }

        if ($p['pending'] > 0) {
            $sentences[] = $p['pending'].' '.$this->be($p['pending']).' still waiting for review.';
        }

        return implode(' ', $sentences);
    }

    /**
     * @param  list<array{label: string, count: int, phase: string}>  $stages  ongoing stages only
     */
    public function ongoing(array $stages): string
    {
        $planning = array_sum(array_column(array_filter($stages, fn ($s) => $s['phase'] === 'planning'), 'count'));
        $execution = array_sum(array_column(array_filter($stages, fn ($s) => $s['phase'] === 'execution'), 'count'));
        $ongoing = $planning + $execution;

        if ($ongoing === 0) {
            return 'No projects are ongoing right now.';
        }

        $sentences = [$this->count($ongoing, 'project').' '.$this->be($ongoing).' ongoing: '
            .$planning.' in planning and '.$execution.' in fabrication or installation.'];

        if ($ongoing > 1) {
            $most = max(array_column($stages, 'count'));
            $busiest = array_values(array_column(array_filter($stages, fn ($s) => $s['count'] === $most), 'label'));
            $sentences[] = count($busiest) === 1
                ? "{$busiest[0]} has the most projects, at {$most}."
                : $this->joinNames($busiest).' have the most projects, at '.$most.' each.';
        }

        return implode(' ', $sentences);
    }

    private function count(int $n, string $noun): string
    {
        return $n.' '.$noun.($n === 1 ? '' : 's');
    }

    private function be(int $n, string $tense = 'present'): string
    {
        return $tense === 'past' ? ($n === 1 ? 'was' : 'were') : ($n === 1 ? 'is' : 'are');
    }

    /** @param  list<string>  $names */
    private function joinNames(array $names): string
    {
        $last = array_pop($names);

        return implode(', ', $names).' and '.$last;
    }
}
