<?php

namespace Laragear\Transbank\Services\Concerns;

use Illuminate\Http\Client\Response;
use Laragear\Transbank\ApiRequest;
use Laragear\Transbank\Services\Transactions\Transaction;
use Laragear\Transbank\Services\Transactions\TransactionDetailed;
use function array_keys;
use function array_map;
use function str_replace;

trait SendsRequests
{
    /**
     * Creates a new API Request.
     */
    protected function request(string $action, array $attributes = []): ApiRequest
    {
        return new ApiRequest(static::SERVICE_NAME, $action, $attributes);
    }

    /**
     * Sends an ApiRequest to Transbank, returns a response array.
     */
    protected function send(ApiRequest $apiRequest, array $replace = [], bool $allowEmptyBody = false): Response
    {
        [$method, $endpoint] = static::ENDPOINTS[$apiRequest->action];

        return $this->client->send(
            $method, str_replace(array_keys($replace), array_map('rawurlencode', $replace), $endpoint), $apiRequest, $allowEmptyBody
        );
    }

    /**
     * Returns the Transaction object from Transbank response.
     */
    protected function transaction(string $action, Response $response): Transaction
    {
        return new Transaction(static::SERVICE_NAME, $action, $response->json());
    }

    /**
     * Returns the Transaction Detailed object from Transbank response.
     */
    protected function transactionDetailed(string $action, Response $response): TransactionDetailed
    {
        return new TransactionDetailed(static::SERVICE_NAME, $action, $response->json());
    }
}
