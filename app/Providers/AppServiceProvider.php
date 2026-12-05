<?php

namespace App\Providers;

use App\Contracts\AiResponderInterface;
use App\Contracts\TicketRepositoryInterface;
use App\Contracts\TicketWebhookDispatcherInterface;
use App\Repositories\EloquentTicketRepository;
use App\Services\HttpWebhookDispatcherService;
use App\Services\OpenAiResponderService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TicketRepositoryInterface::class, EloquentTicketRepository::class);
        $this->app->bind(AiResponderInterface::class, OpenAiResponderService::class);
        $this->app->bind(TicketWebhookDispatcherInterface::class, HttpWebhookDispatcherService::class);
    }

    public function boot(): void
    {
        //
    }
}
