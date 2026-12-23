<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\SubscribeInput;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class SubscriptionController
{
    #[Route('/health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }

    #[Route('/subscriptions', methods: ['POST'])]
    public function subscribe(#[MapRequestPayload] SubscribeInput $input): JsonResponse
    {
        return new JsonResponse(['email' => $input->email, 'name' => $input->name]);
    }
}
