<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CensusCampaign;
use App\Models\Household;
use App\Models\HouseholdSurvey;
use App\Models\Resident; // ASSUMPTION: your existing residents model
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Household statistics from the household registry (not the census surveys).
 * Household size figures need residents linked through residents.household_id;
 * if that column doesn't exist, those sections are simply left out.
 */
class HouseholdStatisticsController extends Controller
{
    /* ---------- helpers ---------- */

    private function households(?string $purok): Collection
    {
        return Household::query()
            ->when($purok, fn($q) => $q->where('purok', $purok))
            ->get(['id', 'household_number', 'purok', 'status', 'created_at']);
    }

    /** household_id => number of residents, or null when residents aren't linked to households. */
    private function memberCounts(): ?Collection
    {
        try {
            if (!Schema::hasColumn((new Resident)->getTable(), 'household_id'))
                return null;

            return Resident::query()->whereNotNull('household_id')
                ->selectRaw('household_id, count(*) as c')->groupBy('household_id')->pluck('c', 'household_id');
        } catch (\Throwable) {
            return null;
        }
    }

    private function statusOf($h): string
    {
        $s = $h->status;
        return (string) ($s instanceof \BackedEnum ? $s->value : $s);
    }

    private function statusLabel(string $s): string
    {
        return $s === '' ? 'Not set' : (string) Str::of($s)->replace('_', ' ')->title();
    }

    /** Count into [{key,label,count,pct}] following $labels order. */
    private function dist(Collection $values, array $labels): array
    {
        $total = max($values->count(), 1);
        $counts = $values->countBy(fn($v) => (string) $v);

        return collect($labels)->map(fn($label, $key) => [
            'key' => (string) $key,
            'label' => $label,
            'count' => $c = (int) $counts->get((string) $key, 0),
            'pct' => round($c * 100 / $total, 1),
        ])->filter(fn($r) => $r['count'] > 0)->values()->all();
    }

    /* ---------- report ---------- */

    public function index(Request $request)
    {
        $purok = $request->query('purok') ?: null;
        $households = $this->households($purok);
        $total = $households->count();
        $counts = $this->memberCounts();
        $sizeOf = fn($h) => $counts ? (int) ($counts[$h->id] ?? 0) : null;

        /* by status */
        $statusCounts = $households->map(fn($h) => $this->statusOf($h))->countBy();
        $byStatus = $statusCounts->map(fn($c, $s) => [
            'key' => $s,
            'label' => $this->statusLabel($s),
            'count' => $c,
            'pct' => $total ? round($c * 100 / $total, 1) : 0,
        ])->sortByDesc('count')->values();

        /* by purok */
        $byPurok = $households->groupBy(fn($h) => $h->purok ?: 'Unassigned')
            ->map(function ($group, $name) use ($total, $counts, $sizeOf) {
                $members = $counts ? $group->sum($sizeOf) : null;
                return [
                    'purok' => $name,
                    'households' => $group->count(),
                    'share' => $total ? round($group->count() * 100 / $total, 1) : 0,
                    'members' => $members,
                    'avg_size' => $members !== null && $group->count() ? round($members / $group->count(), 1) : null,
                ];
            })->sortKeys(SORT_NATURAL)->values();

        /* registrations: last 12 months */
        $byMonth = $households->groupBy(fn($h) => $h->created_at?->format('Y-m'));
        $registrations = collect(range(11, 0))->map(function ($ago) use ($byMonth) {
            $m = now()->subMonthsNoOverflow($ago);
            return ['month' => $m->format('Y-m'), 'label' => $m->format('M Y'), 'count' => $byMonth->get($m->format('Y-m'), collect())->count()];
        })->values();

        $thisMonth = $households->filter(fn($h) => $h->created_at?->isSameMonth(now()))->count();
        $lastMonth = $households->filter(fn($h) => $h->created_at?->isSameMonth(now()->subMonthNoOverflow()))->count();

        /* household size (only when residents are linked) */
        $sizes = null;
        $largest = null;
        $summarySize = [];
        if ($counts) {
            $perHousehold = $households->map($sizeOf);
            $withMembers = $perHousehold->filter(fn($n) => $n > 0);
            $labels = [
                '0' => 'No members',
                '1' => '1 member',
                '2' => '2 members',
                '3' => '3 members',
                '4' => '4 members',
                '5' => '5 members',
                '6' => '6 members',
                '7' => '7 or more'
            ];
            $sizes = $this->dist($perHousehold->map(fn($n) => min($n, 7)), $labels);
            $largest = $households->map(fn($h) => [
                'household_number' => $h->household_number,
                'purok' => $h->purok,
                'members' => $sizeOf($h),
            ])->sortByDesc('members')->take(5)->values();
            $summarySize = [
                'members' => $perHousehold->sum(),
                'avg_size' => $withMembers->count() ? round($withMembers->sum() / $withMembers->count(), 1) : 0,
                'without_members' => $perHousehold->filter(fn($n) => $n === 0)->count(),
            ];
        }

        /* census coverage (latest campaign) */
        $coverage = null;
        $campaign = CensusCampaign::whereIn('status', ['active', 'paused', 'completed'])->orderByDesc('id')->first();
        if ($campaign && $total) {
            $surveyed = HouseholdSurvey::where('census_campaign_id', $campaign->id)->where('status', 'approved')
                ->whereIn('household_id', $households->pluck('id'))->distinct()->count('household_id');
            $coverage = ['campaign' => $campaign->name, 'surveyed' => $surveyed, 'pct' => round($surveyed * 100 / $total, 1)];
        }

        return response()->json([
            'data' => [
                'puroks' => Household::whereNotNull('purok')->distinct()->orderBy('purok')->pluck('purok'),
                'purok' => $purok,
                'has_sizes' => $counts !== null,
                'summary' => [
                    'total' => $total,
                    'new_this_month' => $thisMonth,
                    'new_last_month' => $lastMonth,
                    'growth_pct' => $lastMonth ? round(($thisMonth - $lastMonth) * 100 / $lastMonth, 1) : null,
                    'puroks' => $byPurok->where('purok', '!=', 'Unassigned')->count(),
                ] + $summarySize,
                'by_status' => $byStatus,
                'by_purok' => $byPurok,
                'registrations' => $registrations,
                'size_distribution' => $sizes,
                'largest' => $largest,
                'census_coverage' => $coverage,
            ]
        ]);
    }

    /* ---------- CSV export ---------- */

    public function export(Request $request): StreamedResponse
    {
        $households = $this->households($request->query('purok') ?: null)->sortBy('household_number');
        $counts = $this->memberCounts();
        // Stop spreadsheet apps from running cell content that starts with = + - @
        $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;

        return response()->streamDownload(function () use ($households, $counts, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Household No.', 'Purok', 'Status', 'Members', 'Registered']);
            foreach ($households as $h) {
                fputcsv($out, array_map($safe, [
                    $h->household_number,
                    $h->purok,
                    $this->statusLabel($this->statusOf($h)),
                    $counts ? (int) ($counts[$h->id] ?? 0) : '',
                    $h->created_at?->format('Y-m-d'),
                ]));
            }
            fclose($out);
        }, 'household-statistics.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}