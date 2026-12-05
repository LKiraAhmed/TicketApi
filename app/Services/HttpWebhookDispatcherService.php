<?php

namespace App\Services;

use App\Contracts\TicketWebhookDispatcherInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class HttpWebhookDispatcherService implements TicketWebhookDispatcherInterface
{
    public function dispatchResponse(int $ticketId, string $response): bool
    {
        $baseUrl = rtrim((string) config('services.ticket_webhook.url', ''), '/');

        if ($baseUrl === '') {
            return false;
        }

        $payload = [
            'ticket_id' => $ticketId,
            'response' => $response,
            'sent_at' => now()->toIso8601String(),
        ];

        $headers = ['Accept' => 'application/json'];
        $secret = (string) config('services.ticket_webhook.secret', '');

        if ($secret !== '') {
            $headers['X-Webhook-Signature'] = hash_hmac('sha256', (string) json_encode($payload), $secret);
        }

        try {
            $httpResponse = Http::withHeaders($headers)
                ->timeout((int) config('services.ticket_webhook.timeout', 5))
                ->retry(2, 200)
                ->post("{$baseUrl}/api/tickets/respond", $payload);

            return $httpResponse->successful();
        } catch (Throwable $e) {
            Log::warning('Failed to dispatch ticket webhook.', [
                'ticket_id' => $ticketId,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
