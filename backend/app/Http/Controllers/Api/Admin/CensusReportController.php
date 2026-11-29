<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CensusCampaign;
use App\Models\Household;
use App\Models\HouseholdSurvey as S;
use App\Models\HouseholdSurveyMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Census reports. Demographics and housing figures use APPROVED surveys only;
 * the pipeline and progress sections show every stage of the campaign.
 */
class CensusReportController extends Controller
{
    private const AGE_GROUPS = [
        '0–4' => [0, 4],
        '5–14' => [5, 14],
        '15–24' => [15, 24],
        '25–44' => [25, 44],
        '45–59' => [45, 59],
        '60 and above' => [60, 200],
    ];

    /* ---------- helpers ---------- */

    private function campaigns()
    {
        return CensusCampaign::whereIn('status', ['active', 'paused', 'completed'])
            ->orderByDesc('id')->get(['id', 'name', 'status', 'start_date', 'end_date']);
    }

    private function resolveCampaign(Request $request, $campaigns): ?CensusCampaign
    {
        return $campaigns->firstWhere('id', $request->integer('campaign_id')) ?? $campaigns->first();
    }

    /** Count values into [{key,label,count,pct}] following the option order; unknowns go in "Not stated". */
    private function dist($values, array $labels): array
    {
        $values = collect($values)->map(fn($v) => $v instanceof \BackedEnum ? $v->value : $v);
        $total = max($values->count(), 1);
        $counts = $values->countBy(fn($v) => $v === null || $v === '' ? '__none' : (string) $v);

        $rows = [];
        foreach ($labels as $key => $label) {
            if ($c = $counts->get((string) $key)) {
                $rows[] = ['key' => (string) $key, 'label' => $label, 'count' => $c, 'pct' => round($c * 100 / $total, 1)];
            }
        }
        if ($c = $counts->get('__none')) {
            $rows[] = ['key' => 'none', 'label' => 'Not stated', 'count' => $c, 'pct' => round($c * 100 / $total, 1)];
        }
        return $rows;
    }

    private function opt(string $key, $value): string
    {
        $value = $value instanceof \BackedEnum ? $value->value : $value;
        return S::OPTIONS[$key][$value] ?? (string) $value;
    }

    /* ---------- report ---------- */

    public function index(Request $request)
    {
        $campaigns = $this->campaigns();
        $puroks = Household::whereNotNull('purok')->distinct()->orderBy('purok')->pluck('purok');
        $campaign = $this->resolveCampaign($request, $campaigns);

        if (!$campaign) {
            return response()->json(['data' => ['campaigns' => [], 'campaign' => null, 'puroks' => $puroks]]);
        }

        $purok = $request->query('purok') ?: null;
        $hh = (new Household)->getTable();

        /* targets (households the campaign set out to survey) */
        $targets = DB::table('census_campaign_households as t')
            ->join("{$hh} as h", 'h.id', '=', 't.household_id')
            ->where('t.census_campaign_id', $campaign->id)
            ->when($purok, fn($q) => $q->where('h.purok', $purok));

        $totalTargets = (clone $targets)->count();

        $byPurokTargets = (clone $targets)
            ->selectRaw("h.purok, count(*) as targets")
            ->groupBy('h.purok')->orderBy('h.purok')->pluck('targets', 'purok');

        /* surveys */
        $surveys = S::query()
            ->where('household_surveys.census_campaign_id', $campaign->id)
            ->when($purok, fn($q) => $q->where('household_surveys.purok', $purok));

        $statusCounts = (clone $surveys)->selectRaw('household_surveys.status, count(*) as c')
            ->groupBy('household_surveys.status')->pluck('c', 'status');

        $approvedCount = (int) ($statusCounts['approved'] ?? 0);
        $started = (int) $statusCounts->sum();

        $pipeline = [
            'approved' => $approvedCount,
            'for_verification' => (int) ($statusCounts['for_verification'] ?? 0),
            'needs_revision' => (int) ($statusCounts['needs_revision'] ?? 0),
            'draft' => (int) ($statusCounts['draft'] ?? 0),
            'not_started' => max(0, $totalTargets - $started),
        ];

        /* approved data: households + members */
        $approved = (clone $surveys)->where('household_surveys.status', 'approved');
        $approvedSurveys = (clone $approved)->get([
            'id',
            'purok',
            'housing_type',
            'ownership_status',
            'housing_condition',
            'water_source',
            'sanitation',
            'has_electricity',
            'extra_answers',
        ]);
        $members = HouseholdSurveyMember::whereIn('household_survey_id', $approvedSurveys->pluck('id'))
            ->get(['household_survey_id', 'birthdate', 'sex', 'civil_status', 'education', 'employment_status', 'is_pwd', 'is_registered_voter']);

        $population = $members->count();
        $ages = $members->map(fn($m) => $m->birthdate?->age);

        $ageGroups = [];
        foreach (self::AGE_GROUPS as $label => [$min, $max]) {
            $c = $ages->filter(fn($a) => $a !== null && $a >= $min && $a <= $max)->count();
            $ageGroups[] = ['key' => $label, 'label' => $label, 'count' => $c, 'pct' => $population ? round($c * 100 / $population, 1) : 0];
        }

        /* progress by purok */
        $purokSurveyIds = $approvedSurveys->groupBy('purok');
        $byPurok = $byPurokTargets->map(function ($t, $name) use ($purokSurveyIds, $members) {
            $ids = $purokSurveyIds->get($name, collect())->pluck('id');
            $surveyed = $ids->count();
            return [
                'purok' => $name,
                'targets' => (int) $t,
                'surveyed' => $surveyed,
                'completion' => $t ? round($surveyed * 100 / $t, 1) : 0,
                'population' => $members->whereIn('household_survey_id', $ids)->count(),
            ];
        })->values();

        /* progress by enumerator */
        $byEnumerator = (clone $surveys)
            ->join('users as u', 'u.id', '=', 'household_surveys.enumerator_id')
            ->selectRaw('u.id as uid, u.name, household_surveys.status as st, count(*) as c')
            ->groupBy('u.id', 'u.name', 'household_surveys.status')->get()
            ->groupBy('uid')->map(fn($rows) => [
                'name' => $rows->first()->name,
                'draft' => (int) $rows->firstWhere('st', 'draft')?->c,
                'for_verification' => (int) $rows->firstWhere('st', 'for_verification')?->c,
                'needs_revision' => (int) $rows->firstWhere('st', 'needs_revision')?->c,
                'approved' => (int) $rows->firstWhere('st', 'approved')?->c,
            ])->sortByDesc('approved')->values();

        /* submissions over the last 30 days */
        $perDay = (clone $surveys)->whereNotNull('household_surveys.submitted_at')
            ->where('household_surveys.submitted_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('DATE(household_surveys.submitted_at) as d, count(*) as c')
            ->groupBy('d')->pluck('c', 'd');
        $timeline = collect(range(29, 0))->map(function ($ago) use ($perDay) {
            $d = now()->subDays($ago)->toDateString();
            return ['date' => $d, 'count' => (int) ($perDay[$d] ?? 0)];
        })->values();

        $yes = fn($key) => $approvedSurveys->filter(fn($s) => ($s->extra_answers[$key] ?? false) === true)->count();
        $pctOf = fn($c) => $approvedCount ? round($c * 100 / $approvedCount, 1) : 0;

        return response()->json([
            'data' => [
                'campaigns' => $campaigns,
                'campaign' => $campaign,
                'puroks' => $puroks,
                'purok' => $purok,

                'summary' => [
                    'targets' => $totalTargets,
                    'surveyed' => $approvedCount,
                    'completion' => $totalTargets ? round($approvedCount * 100 / $totalTargets, 1) : 0,
                    'population' => $population,
                    'avg_household_size' => $approvedCount ? round($population / $approvedCount, 1) : 0,
                    'awaiting_verification' => $pipeline['for_verification'],
                    'returned' => $pipeline['needs_revision'],
                    'seniors' => $ages->filter(fn($a) => $a !== null && $a >= 60)->count(),
                    'minors' => $ages->filter(fn($a) => $a !== null && $a < 18)->count(),
                    'pwd' => $members->where('is_pwd', true)->count(),
                    'voters' => $members->where('is_registered_voter', true)->count(),
                ],
                'pipeline' => $pipeline,
                'by_purok' => $byPurok,
                'by_enumerator' => $byEnumerator,
                'timeline' => $timeline,

                'demographics' => [
                    'sex' => $this->dist($members->pluck('sex'), S::OPTIONS['sex']),
                    'age_groups' => $ageGroups,
                    'civil_status' => $this->dist($members->pluck('civil_status'), S::OPTIONS['civil_status']),
                    'education' => $this->dist($members->pluck('education'), S::OPTIONS['education']),
                    'employment' => $this->dist($members->pluck('employment_status'), S::OPTIONS['employment_status']),
                ],
                'housing' => [
                    'housing_type' => $this->dist($approvedSurveys->pluck('housing_type'), S::OPTIONS['housing_type']),
                    'ownership_status' => $this->dist($approvedSurveys->pluck('ownership_status'), S::OPTIONS['ownership_status']),
                    'housing_condition' => $this->dist($approvedSurveys->pluck('housing_condition'), S::OPTIONS['housing_condition']),
                    'water_source' => $this->dist($approvedSurveys->pluck('water_source'), S::OPTIONS['water_source']),
                    'sanitation' => $this->dist($approvedSurveys->pluck('sanitation'), S::OPTIONS['sanitation']),
                    'electricity' => $this->dist(
                        $approvedSurveys->pluck('has_electricity')->map(fn($v) => $v === null ? null : (int) $v),
                        [1 => 'With electricity', 0 => 'Without electricity'],
                    ),
                ],
                'programs' => collect([
                    ['label' => '4Ps beneficiary households', 'count' => $yes('is_4ps')],
                    ['label' => 'Households with a senior citizen', 'count' => $yes('has_senior')],
                    ['label' => 'Households with a person with disability', 'count' => $yes('has_pwd')],
                ])->map(fn($r) => $r + ['pct' => $pctOf($r['count'])])->all(),
            ]
        ]);
    }

    /* ---------- CSV export (approved surveys, one row per member) ---------- */

    public function export(Request $request): StreamedResponse
    {
        $campaign = $this->resolveCampaign($request, $this->campaigns());
        abort_unless($campaign, 404, 'No census campaign found.');
        $purok = $request->query('purok') ?: null;

        $rows = HouseholdSurveyMember::query()
            ->join('household_surveys as s', 's.id', '=', 'household_survey_members.household_survey_id')
            ->where('s.status', 'approved')
            ->where('s.census_campaign_id', $campaign->id)
            ->when($purok, fn($q) => $q->where('s.purok', $purok))
            ->orderBy('s.household_number')->orderBy('household_survey_members.id')
            ->select('s.household_number as hh_number', 's.purok as hh_purok', 's.address as hh_address', 'household_survey_members.*');

        // Stop spreadsheet apps from running cell content that starts with = + - @
        $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Filipino characters correctly
            fputcsv($out, [
                'Household No.',
                'Purok',
                'Address',
                'Last name',
                'First name',
                'Middle name',
                'Suffix',
                'Relationship',
                'Sex',
                'Birthdate',
                'Age',
                'Civil status',
                'Education',
                'Employment',
                'Occupation',
                'PWD',
                'Registered voter'
            ]);

            foreach ($rows->cursor() as $m) {
                fputcsv($out, array_map($safe, [
                    $m->hh_number,
                    $m->hh_purok,
                    $m->hh_address,
                    $m->last_name,
                    $m->first_name,
                    $m->middle_name,
                    $m->suffix,
                    $this->opt('relationship', $m->relationship),
                    $this->opt('sex', $m->sex),
                    $m->birthdate?->format('Y-m-d'),
                    $m->birthdate?->age,
                    $this->opt('civil_status', $m->civil_status),
                    $this->opt('education', $m->education),
                    $this->opt('employment_status', $m->employment_status),
                    $m->occupation,
                    $m->is_pwd ? 'Yes' : 'No',
                    $m->is_registered_voter ? 'Yes' : 'No',
                ]));
            }
            fclose($out);
        }, 'census-report-' . Str::slug($campaign->name) . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}