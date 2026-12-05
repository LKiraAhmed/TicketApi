<?php

namespace Tests\Unit;

use App\Contracts\AiResponderInterface;
use App\Contracts\TicketRepositoryInterface;
use App\Contracts\TicketWebhookDispatcherInterface;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketService;
use Mockery;
use Tests\TestCase;

class TicketServiceTest extends TestCase
{
    public function test_reuses_highly_rated_similar_resolved_ticket_without_calling_ai(): void
    {
        $existing = new Ticket([
            'customer_id' => 10,
            'subject' => 'Redis connection refused',
            'description' => 'Redis connection refused on port 6379',
            'ai_response' => 'Check redis-server status and verify REDIS_HOST.',
            'status' => Ticket::STATUS_RESOLVED,
            'rating' => 5,
        ]);
        $existing->id = 77;

        $created = new Ticket([
            'user_id' => 1,
            'customer_id' => 12,
            'subject' => 'Redis error',
            'description' => 'Redis connection refused on port 6379',
            'ai_response' => "Verified resolution from similar ticket #77:\nCheck redis-server status and verify REDIS_HOST.",
        ]);
        $created->id = 78;

        $repo = Mockery::mock(TicketRepositoryInterface::class);
        $repo->shouldReceive('findBestSimilarResolved')
            ->once()
            ->with('Redis connection refused on port 6379')
            ->andReturn($existing);
        $repo->shouldReceive('create')->once()->andReturn($created);

        $ai = Mockery::mock(AiResponderInterface::class);
        $ai->shouldNotReceive('generateResponse');

        $webhook = Mockery::mock(TicketWebhookDispatcherInterface::class);
        $webhook->shouldReceive('dispatchResponse')->once()->with(78, $created->ai_response)->andReturn(true);

        $user = new User(['name' => 'Agent']);
        $user->id = 1;

        $service = new TicketService($repo, $ai, $webhook);
        $result = $service->createTicket($user, [
            'customer_id' => 12,
            'subject' => 'Redis error',
            'description' => 'Redis connection refused on port 6379',
        ]);

        $this->assertSame(78, $result->id);
        $this->assertStringContainsString('Verified resolution from similar ticket #77', $result->ai_response);
    }
}
