<?php

namespace App\Contracts;

interface TicketWebhookDispatcherInterface
{
    public function dispatchResponse(int $ticketId, string $response): bool;
}
