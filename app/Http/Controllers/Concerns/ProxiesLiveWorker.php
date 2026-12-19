<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;

trait ProxiesLiveWorker
{
    protected function tokenRejectedMessage(string $tokenEnv): string
    {
        return "Worker từ chối token (kiểm tra {$tokenEnv}).";
    }

    protected function liveStartFailure(Response $response, string $tokenEnv): JsonResponse
    {
        $message = $response->status() === 401
            ? $this->tokenRejectedMessage($tokenEnv)
            : 'Worker không nhận lệnh (HTTP '.$response->status().').';

        return response()->json(['message' => $message], 502);
    }

    /**
     * Forward a stop request to an AI worker and only confirm stop when the worker confirms it.
     *
     * @param  callable(Response): bool  $confirmed
     * @param  array<string, mixed>  $okData
     */
    protected function forwardWorkerStop(
        PendingRequest $client,
        string $path,
        string $tokenEnv,
        string $unreachableMessage,
        callable $confirmed,
        array $okData = ['stopped' => true],
    ): JsonResponse {
        try {
            $response = $client->post($path);
        } catch (ConnectionException) {
            return response()->json(['message' => $unreachableMessage], 503);
        }

        if ($response->status() === 401) {
            return response()->json(['message' => $this->tokenRejectedMessage($tokenEnv)], 502);
        }

        if (! $response->successful()) {
            return response()->json(['message' => 'Worker không nhận lệnh dừng (HTTP '.$response->status().').'], 502);
        }

        if (! $confirmed($response)) {
            return response()->json(['message' => 'Worker chưa xác nhận lệnh dừng.'], 502);
        }

        return response()->json(['data' => $okData]);
    }
}
