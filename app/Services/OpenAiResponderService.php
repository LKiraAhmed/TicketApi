<?php

namespace App\Services;

use App\Contracts\AiResponderInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenAiResponderService implements AiResponderInterface
{
    public function generateResponse(string $subject, string $description, ?string $instruction = null): string
    {
        $cacheKey = $this->buildCacheKey($subject, $description, $instruction);
        $ttl = (int) config('services.openai.cache_ttl', 3600);

        return Cache::remember($cacheKey, $ttl, function () use ($subject, $description, $instruction): string {
            $apiKey = (string) config('services.openai.api_key', '');

            if ($apiKey === '') {
                return $this->fallbackResponse($subject, $description, $instruction);
            }

            try {
                $baseUrl = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
                $model = (string) config('services.openai.model', 'gpt-4o-mini');
                $timeout = (int) config('services.openai.timeout', 15);

                $systemPrompt = 'You are a senior technical support engineer. Provide a concise, actionable, and polite resolution.';
                if ($instruction) {
                    $systemPrompt .= ' Follow this guidance: '.trim($instruction);
                }

                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->timeout($timeout)
                    ->retry(2, 250)
                    ->post("{$baseUrl}/chat/completions", [
                        'model' => $model,
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => "Subject: {$subject}\n\nDescription:\n{$description}"],
                        ],
                        'max_tokens' => 300,
                        'temperature' => 0.3,
                    ]);

                if ($response->successful()) {
                    $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
                    if ($content !== '') {
                        return $content;
                    }
                }

                Log::warning('OpenAI API returned non-successful response.', [
                    'status' => $response->status(),
                ]);
            } catch (Throwable $e) {
                Log::error('OpenAI response generation failed.', [
                    'message' => $e->getMessage(),
                ]);
            }

            return $this->fallbackResponse($subject, $description, $instruction);
        });
    }

    private function buildCacheKey(string $subject, string $description, ?string $instruction): string
    {
        $normalized = mb_strtolower(trim($subject).'|'.trim($description).'|'.trim((string) $instruction));

        return 'ticket_ai_response:'.hash('sha256', $normalized);
    }

    private function fallbackResponse(string $subject, string $description, ?string $instruction): string
    {
        $note = $instruction ? " Guidance noted: {$instruction}." : '';

        return "Thank you for contacting support regarding \"{$subject}\". "
            ."We have logged your issue and our engineering team is reviewing the details.{$note} "
            .'A specialist will follow up with next steps shortly.';
    }
}
