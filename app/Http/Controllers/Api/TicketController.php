<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\RespondTicketRequest;
use App\Http\Requests\Ticket\StoreTicketRequest;
use App\Http\Requests\Ticket\UpdateTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $tickets = $this->ticketService->listForUser(
            user: $request->user(),
            filters: $request->only(['status', 'priority', 'customer_id', 'search']),
            perPage: (int) $request->integer('per_page', 15),
        );

        return TicketResource::collection($tickets);
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = $this->ticketService->createTicket(
            user: $request->user(),
            data: $request->validated(),
        );

        return (new TicketResource($ticket))
            ->additional(['message' => 'Ticket created and AI response generated.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Ticket $ticket): TicketResource
    {
        $this->authorize('view', $ticket);

        return new TicketResource($ticket);
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket): TicketResource
    {
        $this->authorize('update', $ticket);

        $updated = $this->ticketService->updateTicket($ticket, $request->validated());

        return (new TicketResource($updated))
            ->additional(['message' => 'Ticket updated successfully.']);
    }

    public function respond(RespondTicketRequest $request, Ticket $ticket): TicketResource
    {
        $this->authorize('respond', $ticket);

        $validated = $request->validated();
        $updated = $this->ticketService->respondToTicket(
            ticket: $ticket,
            response: $validated['response'],
            markResolved: (bool) ($validated['mark_resolved'] ?? false),
        );

        return (new TicketResource($updated))
            ->additional(['message' => 'Response dispatched successfully.']);
    }

    public function destroy(Ticket $ticket): JsonResponse
    {
        $this->authorize('delete', $ticket);

        $this->ticketService->deleteTicket($ticket);

        return response()->json([
            'message' => 'Ticket deleted successfully.',
        ]);
    }
}
