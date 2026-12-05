<?php

namespace App\Contracts;

interface AiResponderInterface
{
    public function generateResponse(string $subject, string $description, ?string $instruction = null): string;
}
