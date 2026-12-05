<?php

namespace Tests\Feature;

use App\Contracts\AiResponderInterface;
use App\Contracts\TicketWebhookDispatcherInterface;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(AiResponderInterface::class, fn () => new class implements AiResponderInterface
        {
            public function generateResponse(string $subject, string $description, ?string $instruction = null): string
            {
                return "AI guidance for {$subject}: restart the service and verify logs.";
            }
        });

        $this->app->bind(TicketWebhookDispatcherInterface::class, fn () => new class implements TicketWebhookDispatcherInterface
        {
            public function dispatchResponse(int $ticketId, string $response): bool
            {
                return true;
            }
        });
    }

    public function test_authenticated_user_can_create_list_update_respond_and_delete_ticket(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $create = $this->postJson('/api/v1/tickets', [
            'customer_id' => 42,
            'subject' => 'Checkout timeout on Stripe webhook',
            'description' => 'Orders stay pending after Stripe payment confirmation.',
            'instruction' => 'Keep steps concise',
            'priority' => Ticket::PRIORITY_HIGH,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.customer_id', 42)
            ->assertJsonPath('data.priority', Ticket::PRIORITY_HIGH)
            ->assertJsonPath('data.status', Ticket::STATUS_OPEN)
            ->assertJsonPath('data.ai_response', 'AI guidance for Checkout timeout on Stripe webhook: restart the service and verify logs.');

        $ticketId = $create->json('data.id');

        $this->getJson('/api/v1/tickets?priority=high')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->patchJson("/api/v1/tickets/{$ticketId}", [
            'status' => Ticket::STATUS_RESOLVED,
            'rating' => 5,
        ])->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_RESOLVED)
            ->assertJsonPath('data.rating', 5);

        $this->postJson("/api/v1/tickets/{$ticketId}/respond", [
            'response' => 'Verified webhook signing secret and replayed event.',
            'mark_resolved' => true,
        ])->assertOk()
            ->assertJsonPath('data.ai_response', 'Verified webhook signing secret and replayed event.');

        $this->deleteJson("/api/v1/tickets/{$ticketId}")
            ->assertOk();

        $this->assertDatabaseMissing('tickets', ['id' => $ticketId]);
    }

    public function test_user_cannot_view_update_or_delete_another_users_ticket_idor_protection(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();

        $ticket = Ticket::query()->create([
            'user_id' => $owner->id,
            'customer_id' => 100,
            'subject' => 'Private billing issue',
            'description' => 'Invoice mismatch for enterprise account.',
            'ai_response' => 'Initial automated response.',
            'status' => Ticket::STATUS_OPEN,
            'priority' => Ticket::PRIORITY_MEDIUM,
            'time' => now(),
        ]);

        Sanctum::actingAs($attacker);

        $this->getJson("/api/v1/tickets/{$ticket->id}")->assertForbidden();
        $this->patchJson("/api/v1/tickets/{$ticket->id}", ['status' => Ticket::STATUS_CLOSED])->assertForbidden();
        $this->postJson("/api/v1/tickets/{$ticket->id}/respond", ['response' => 'Unauthorized'])->assertForbidden();
        $this->deleteJson("/api/v1/tickets/{$ticket->id}")->assertForbidden();
    }

    public function test_ticket_creation_validates_payload(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/tickets', [
            'customer_id' => 'invalid',
            'subject' => 'ab',
            'description' => '123',
            'priority' => 'invalid-priority',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'subject', 'description', 'priority']);
    }
}
