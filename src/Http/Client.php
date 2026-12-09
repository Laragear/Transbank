<?php

namespace Laragear\Transbank\Http;

use Illuminate\Contracts\Config\Repository as ConfigContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Laragear\Transbank\ApiRequest;
use Laragear\Transbank\Exceptions\ClientException;
use Laragear\Transbank\Exceptions\NetworkException;
use Laragear\Transbank\Exceptions\ServerException;
use Laragear\Transbank\Exceptions\UnknownException;
use Laragear\Transbank\Transbank;
use Throwable;
use function explode;
use function str_contains;
use function str_replace;
use function strtolower;
use function strtoupper;
use function trim;

class Client
{
    /**
     * Current API Version to use on Transbank Servers.
     */
    public const string API_VERSION = 'v1.3';

    /**
     * Transbank API Key header name.
     */
    public const string HEADER_KEY = 'Tbk-Api-Key-Id';

    /**
     * Transbank API Shared Secret header name.
     */
    public const string HEADER_SECRET = 'Tbk-Api-Key-Secret';

    /**
     * Production endpoint server.
     */
    public const string PRODUCTION_ENDPOINT = 'https://webpay3g.transbank.cl/';

    /**
     * Integration endpoint server.
     */
    public const string INTEGRATION_ENDPOINT = 'https://webpay3gint.transbank.cl/';

    /**
     * Create a new HTTP Client instance.
     */
    public function __construct(protected ConfigContract $config, protected HttpFactory $http)
    {
        //
    }

    /**
     * Sends a transaction to Transbank servers.
     *
     * An empty body is accepted when `$allowEmptyBody` is true, like on registration deletions.
     */
    public function send(string $method, string $endpoint, ApiRequest $request, bool $allowEmptyBody = false): Response
    {
        /** @var \Illuminate\Http\Client\PendingRequest $pendingRequest */
        $pendingRequest = $this->http
            ->withoutRedirecting()
            ->timeout($this->config->get('transbank.http.timeout'))
            ->withHeaders($this->getHeadersKeysForService($request->service))
            ->baseUrl($this->getTransbankBaseEndpoint())
            ->withUserAgent('php:laragear/transbank/'.Transbank::VERSION)
            ->withOptions($this->config->get('transbank.http.options'));

        // Refunds and captures are not idempotent, so they are never retried; everything else
        // retries only on connection failures or server (5xx) errors — never on 4xx responses.
        if (! str_contains($endpoint, '/refunds') && ! str_contains($endpoint, '/capture')) {
            $pendingRequest->retry(
                $this->config->get('transbank.http.retries'),
                0,
                static function (Throwable $failure): bool {
                    return $failure instanceof ConnectionException
                        || ($failure instanceof RequestException
                            && $failure->response->serverError());
                }
            );
        }

        $response = $this->toTransbank($pendingRequest, $request, strtoupper($method), $endpoint);

        $this->throwExceptionOnResponseError($request, $response, $allowEmptyBody);

        return $response;
    }

    /**
     * Returns the headers for the service with its key and secret.
     */
    protected function getHeadersKeysForService(string $service): array
    {
        return [
            static::HEADER_KEY => $this->config->get("transbank.credentials.$service.key"),
            static::HEADER_SECRET => $this->config->get("transbank.credentials.$service.secret"),
        ];
    }

    /**
     * Sends the request to Transbank servers.
     */
    protected function toTransbank(PendingRequest $request, ApiRequest $api, string $method, string $endpoint): Response
    {
        // If the request is reading, we won't send any data, or the request may stall.
        $data = $method === 'GET' ? [] : ['json' => $api->attributes];

        try {
            return $request->send($method, $this->setApiVersion($endpoint), $data);
        } catch (RequestException $exception) {
            // Retried requests throw on any 4xx or 5xx status. Return the response as-is and let
            // the response check map it, like a 422 (aborted transaction) or the non-retried calls.
            return $exception->response;
        } catch (ConnectionException $exception) {
            throw new NetworkException('Could not establish connection with Transbank.', $api, null, $exception);
        } catch (Throwable $exception) {
            throw new UnknownException('An error occurred when communicating with Transbank.', $api, null, $exception);
        }
    }

    /**
     * Replace the API Version from the endpoint.
     */
    protected function setApiVersion(string $endpoint): string
    {
        return str_replace('{api_version}', static::API_VERSION, $endpoint);
    }

    /**
     * Checks if the Response is an error or not.
     */
    protected function throwExceptionOnResponseError(ApiRequest $apiRequest, Response $response, bool $allowEmptyBody = false): void
    {
        // A successful empty body, like a 204, has nothing to check as JSON.
        $isEmpty = ! $response->toPsrResponse()->getBody()->getSize();

        if ($allowEmptyBody && $isEmpty && $response->successful()) {
            return;
        }

        // Bail out if the response is present but is not JSON.
        if (strtolower(trim(explode(';', $response->header('Content-Type'))[0])) !== 'application/json' ||
            !$response->toPsrResponse()->getBody()->getSize()) {
            throw new ServerException('Non-JSON response received.', $apiRequest, $response);
        }
        if ($response->redirect()) {
            throw new ServerException('A redirection was returned.', $apiRequest, $response);
        }

        // Only return an error if the response is not 422 (aborted).
        if ($response->clientError() && $response->status() !== 422) {
            throw new ClientException($this->getErrorMessage($response), $apiRequest, $response);
        }

        if ($response->serverError()) {
            throw new ServerException($this->getErrorMessage($response), $apiRequest, $response);
        }
    }

    /**
     * Returns the error message from the Transbank response.
     */
    protected function getErrorMessage(Response $response): string
    {
        return $response->json('error_message') ?? $response->body();
    }

    /**
     * Return the string used to reach Transbank servers.
     */
    protected function getTransbankBaseEndpoint(): string
    {
        return $this->config->get('transbank.environment') === Transbank::PRODUCTION_ENV
            ? static::PRODUCTION_ENDPOINT
            : static::INTEGRATION_ENDPOINT;
    }
}
