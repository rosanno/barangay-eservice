<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CensusInsightService
{
    public function generate(array $stats, ?array $previous): array
    {
        $payload = json_encode([
            'current' => $this->suppress($stats),
            'previous' => $previous ? $this->suppress($previous) : null,
        ]);

        $prompt = <<<TXT
You are helping barangay officials in the Philippines plan from aggregated census data.
Rules:
- Use only the numbers in the data. Never invent figures or causes.
- A value of "<5" is a suppressed small count. Do not guess it.
- If "previous" is null, describe current patterns and do not claim change over time.
  Otherwise note that changes may reflect survey coverage, not real population change.
- Mention data quality problems (unknown or "Not stated" values).
- Recommendations must be practical at barangay level and cite the figure behind them.
- Write in clear, simple English.

DATA:
{$payload}
TXT;

        $text = ['type' => 'STRING'];
        $list = ['type' => 'ARRAY', 'items' => $text];
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'summary' => $text,
                'trends' => $list,
                'household_conditions' => $list,
                'recommendations' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'title' => $text,
                            'action' => $text,
                            'evidence' => $text,
                            'priority' => ['type' => 'STRING', 'enum' => ['high', 'medium', 'low']],
                        ],
                        'required' => ['title', 'action', 'evidence', 'priority'],
                    ]
                ],
                'data_gaps' => $list,
            ],
            'required' => ['summary', 'trends', 'household_conditions', 'recommendations', 'data_gaps'],
        ];

        $response = $this->askGemini($prompt, $schema);

        $result = json_decode($response->json('candidates.0.content.parts.0.text', ''), true);

        if (!is_array($result) || !isset($result['summary'])) {
            throw new RuntimeException('Gemini returned an unreadable response.');
        }

        return $result;
    }

    /** Try the main model, then the fallback, retrying each when Gemini returns 503. */
    private function askGemini(string $prompt, array $schema)
    {
        $models = array_filter([
            config('services.gemini.model'),
            config('services.gemini.fallback_model'),
        ]);
        $lastError = null;

        foreach ($models as $model) {
            try {
                return Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                    ->timeout(30)
                    // up to 3 tries, waiting 2s then 5s
                    ->retry([2000, 5000], when: fn($e) => $e instanceof RequestException && $e->response->status() === 503)
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema],
                    ])
                    ->throw();
            } catch (RequestException $e) {
                if ($e->response->status() !== 503) {
                    throw $e;
                }
                $lastError = $e;
            }
        }

        throw $lastError ?? new RuntimeException('No Gemini model is configured.');
    }

    /** Mask counts of 1-4 so individuals are harder to single out. */
    private function suppress(array $data): array
    {
        array_walk_recursive($data, function (&$v) {
            if (is_int($v) && $v > 0 && $v < 5) {
                $v = '<5';
            }
        });

        return $data;
    }
}