<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CensusStatsService
{
    private const AGE_GROUPS = ['0-5' => 5, '6-12' => 12, '13-17' => 17, '18-30' => 30, '31-45' => 45, '46-59' => 59, '60+' => 200];

    // Add your housing/utility column names from `households`. Missing columns are skipped.
    private const CONDITION_COLUMNS = ['housing_type', 'water_source', 'toilet_facility', 'electricity_source'];

    public function build(string $scope = 'verified'): array
    {
        $households = DB::table('households')
            ->whereNull('deleted_at')
            ->when($scope === 'verified', fn($q) => $q->where('status', 'verified'))
            ->get();

        $members = DB::table('household_members')
            ->whereIn('household_id', $households->pluck('id'))
            ->when(Schema::hasColumn('household_members', 'deleted_at'), fn($q) => $q->whereNull('deleted_at'))
            ->get(['household_id', 'birthdate', 'sex', 'is_solo_parent', 'is_registered_voter']);

        $purokOf = $households->pluck('purok', 'id');
        $emptyAges = array_fill_keys(array_keys(self::AGE_GROUPS), 0) + ['unknown' => 0];
        $ages = $emptyAges;
        $puroks = [];
        $sex = [];

        foreach ($households->groupBy(fn($h) => $h->purok ?: 'Unassigned') as $purok => $rows) {
            $puroks[$purok] = [
                'households' => $rows->count(),
                'population' => 0,
                'ages' => $emptyAges,
                'four_ps' => $rows->where('is_4ps', 1)->count(),
            ];
        }

        foreach ($members as $m) {
            $group = $this->ageGroup($m->birthdate);
            $purok = $purokOf[$m->household_id] ?: 'Unassigned';
            $ages[$group]++;
            $puroks[$purok]['ages'][$group]++;
            $puroks[$purok]['population']++;
            $key = strtolower($m->sex ?: 'unknown');
            $sex[$key] = ($sex[$key] ?? 0) + 1;
        }

        ksort($puroks, SORT_NATURAL);

        $working = $ages['18-30'] + $ages['31-45'] + $ages['46-59'];
        $dependents = $ages['0-5'] + $ages['6-12'] + $ages['13-17'] + $ages['60+'];

        $conditions = [
            'income_bracket' => $this->tally($households, 'income_bracket'),
            'four_ps_households' => $households->where('is_4ps', 1)->count(),
        ];
        foreach (self::CONDITION_COLUMNS as $column) {
            if (Schema::hasColumn('households', $column)) {
                $conditions[$column] = $this->tally($households, $column);
            }
        }

        return [
            'totals' => [
                'households' => $households->count(),
                'population' => $members->count(),
                'average_household_size' => $households->count() ? round($members->count() / $households->count(), 2) : 0,
                'seniors' => $ages['60+'],
                'solo_parents' => $members->where('is_solo_parent', 1)->count(),
                'registered_voters' => $members->where('is_registered_voter', 1)->count(),
                // Ages under 18 and 60+ per 100 aged 18-59 (not the official 15-64 measure).
                'dependency_ratio' => $working ? round($dependents / $working * 100, 1) : null,
            ],
            'age_groups' => $ages,
            'sex' => $sex,
            'puroks' => $puroks,
            'conditions' => $conditions,
        ];
    }

    private function ageGroup(?string $birthdate): string
    {
        if (!$birthdate) {
            return 'unknown';
        }
        $age = (int) Carbon::parse($birthdate)->diffInYears(now());
        foreach (self::AGE_GROUPS as $label => $max) {
            if ($age <= $max) {
                return $label;
            }
        }
        return 'unknown';
    }

    private function tally($rows, string $column): array
    {
        return $rows->countBy(fn($r) => $r->{$column} ?: 'Not stated')->all();
    }
}
