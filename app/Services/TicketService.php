<?php

namespace App\Services;

use App\Contracts\AiResponderInterface;
use App\Contracts\TicketRepositoryInterface;
use App\Contracts\TicketWebhookDispatcherInterface;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class TicketService
{
    public function __construct(
        private readonly TicketRepositoryInterface $tickets,
        private readonly AiResponderInterface $aiResponder,
        private readonly TicketWebhookDispatcherInterface $webhookDispatcher,
    ) {}

    public function listForUser(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->tickets->paginateForUser($user, $filters, $perPage);
    }

    public function createTicket(User $user, array $data): Ticket
    {
        $similarTicket = $this->tickets->findBestSimilarResolved($data['description']);

        if ($similarTicket !== null) {
            $aiResponse = "Verified resolution from similar ticket #{$similarTicket->id}:\n{$similarTicket->ai_response}";
        } else {
            $aiResponse = $this->aiResponder->generateResponse(
                subject: $data['subject'],
                description: $data['description'],
                instruction: $data['instruction'] ?? null,
            );
        }

        $ticketTime = ! empty($data['time'])
            ? Carbon::parse($data['time'])
            : now();

        $ticket = $this->tickets->create([
            'user_id' => $user->id,
            'customer_id' => (int) $data['customer_id'],
            'subject' => $data['subject'],
            'description' => $data['description'],
            'instruction' => $data['instruction'] ?? null,
            'ai_response' => $aiResponse,
            'status' => $data['status'] ?? Ticket::STATUS_OPEN,
            'priority' => $data['priority'] ?? Ticket::PRIORITY_MEDIUM,
            'time' => $ticketTime,
        ]);

        $this->webhookDispatcher->dispatchResponse($ticket->id, $aiResponse);

        return $ticket;
    }

    public function updateTicket(Ticket $ticket, array $data): Ticket
    {
        if (isset($data['status']) && $data['status'] === Ticket::STATUS_RESOLVED && $ticket->resolved_at === null) {
            $data['resolved_at'] = now();
        }

        return $this->tickets->update($ticket, $data);
    }

    public function respondToTicket(Ticket $ticket, string $response, bool $markResolved = false): Ticket
    {
        $updateData = [
            'ai_response' => $response,
        ];

        if ($markResolved) {
            $updateData['status'] = Ticket::STATUS_RESOLVED;
            $updateData['resolved_at'] = now();
        }

        $updated = $this->tickets->update($ticket, $updateData);
        $this->webhookDispatcher->dispatchResponse($updated->id, $response);

        return $updated;
    }

    public function deleteTicket(Ticket $ticket): bool
    {
        return $this->tickets->delete($ticket);
    }
}
