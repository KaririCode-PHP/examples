<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SubscriptionController
{
    public function health(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }

    public function subscribe(Request $request): JsonResponse
    {
        /** @var array{email: string, name: string} $input TrimStrings already ran */
        $input = $request->validate(['email' => ['required', 'string', 'email'], 'name' => ['required', 'string', 'max:255']]);

        return new JsonResponse(['email' => mb_strtolower($input['email']), 'name' => mb_convert_case($input['name'], MB_CASE_TITLE)]);
    }
}
