<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\CensusInsightService;
use App\Services\CensusStatsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CensusInsightController extends Controller
{
    public function show(Request $request, CensusStatsService $stats)
    {
        $scope = $this->scope($request);

        return response()->json([
            'data' => [
                'stats' => $stats->build($scope),
                'report' => $this->latest($scope),
            ]
        ]);
    }

    public function generate(Request $request, CensusStatsService $statsService, CensusInsightService $ai)
    {
        $scope = $this->scope($request);
        $stats = $statsService->build($scope);

        if ($stats['totals']['population'] === 0) {
            return response()->json(['message' => 'No household members found for this selection.'], 422);
        }

        try {
            $insights = $ai->generate($stats, $this->latest($scope)['stats'] ?? null);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'The AI service is unavailable. Try again in a moment.'], 502);
        }

        DB::table('census_insight_reports')->insert([
            'generated_by' => $request->user()->id,
            'scope' => $scope,
            'stats' => json_encode($stats),
            'insights' => json_encode($insights),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['data' => $this->latest($scope)]);
    }

    private function scope(Request $request): string
    {
        return $request->input('scope') === 'all' ? 'all' : 'verified';
    }

    private function latest(string $scope): ?array
    {
        $row = DB::table('census_insight_reports')->where('scope', $scope)->latest('id')->first();

        return $row ? [
            'stats' => json_decode($row->stats, true),
            'insights' => json_decode($row->insights, true),
            'generated_at' => Carbon::parse($row->created_at)->toIso8601String(),
        ] : null;
    }
}
