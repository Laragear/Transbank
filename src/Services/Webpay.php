<?php

namespace Laragear\Transbank\Services;

use Illuminate\Contracts\Events\Dispatcher;
use Laragear\Transbank\ApiRequest;
use Laragear\Transbank\Events\Refunded;
use Laragear\Transbank\Events\Refunding;
use Laragear\Transbank\Http\Client;
use Laragear\Transbank\Services\Transactions\Transaction;
use Psr\Log\LoggerInterface;

class Webpay
{
    use Concerns\FiresEvents;
    use Concerns\DebugsTransactions;
    use Concerns\SendsRequests;

    /**
     * Integrations Keys for this service.
     */
    public const int INTEGRATION_KEY = 597055555532;

    // Service names.
    public const string SERVICE_NAME = 'webpay';

    // Action names
    public const string ACTION_CREATE = 'create';
    public const string ACTION_COMMIT = 'commit';
    public const string ACTION_STATUS = 'status';
    public const string ACTION_REFUND = 'refund';
    public const string ACTION_CAPTURE = 'capture';

    // The API base URI.
    public const string ENDPOINT_BASE = 'rswebpaytransaction/api/webpay/{api_version}/';

    // Endpoints for the transactions.
    public const array ENDPOINTS = [
        self::ACTION_CREATE =>  ['post', self::ENDPOINT_BASE . 'transactions'],
        self::ACTION_COMMIT =>  ['put', self::ENDPOINT_BASE . 'transactions/{token}'],
        self::ACTION_STATUS =>  ['get', self::ENDPOINT_BASE . 'transactions/{token}'],
        self::ACTION_REFUND =>  ['post', self::ENDPOINT_BASE . 'transactions/{token}/refunds'],
        self::ACTION_CAPTURE => ['put', self::ENDPOINT_BASE . 'transactions/{token}/capture'],
    ];

    /**
     * Create a new Webpay instance.
     */
    public function __construct(public Dispatcher $event, public LoggerInterface $logger, public Client $client)
    {
        //
    }

    /**
     * Creates a ApiRequest on Transbank, returns a response from it.
     */
    public function create(string $buyOrder, int|float $amount, string $returnUrl): Transactions\Response
    {
        $apiRequest = $this->request(static::ACTION_CREATE, [
            'buy_order' => $buyOrder,
            'amount' => $amount,
            'session_id' => 'no-session-id',
            'return_url' => $returnUrl,
        ]);

        $this->logCreating($apiRequest);
        $this->fireCreating($apiRequest);

        $response = $this->send($apiRequest);

        $transbankResponse = new Transactions\Response($response->json('token'), $response->json('url'));

        $this->fireCreated($apiRequest, $transbankResponse);
        $this->logResponse($apiRequest, $response);

        return $transbankResponse;
    }

    /**
     * Commits a transaction immediately
     */
    public function commit(string $token): Transactions\Transaction
    {
        $apiRequest = $this->request(static::ACTION_COMMIT);

        $this->log('Committing transaction', ['token' => $token, 'api_request' => $apiRequest]);

        $response = $this->send($apiRequest, ['{token}' => $token]);

        $transaction = $this->transaction(static::ACTION_COMMIT, $response);

        $this->logResponse($apiRequest, $response, $token);
        $this->fireCompleted($apiRequest, $transaction);

        return $transaction;
    }

    /**
     * Returns the status of a non-expired transaction by its token.
     */
    public function status(string $token): Transactions\Transaction
    {
        $apiRequest = $this->request(self::ACTION_STATUS);

        $this->log('Retrieving transaction status', ['token' => $token, 'api_request' => $apiRequest]);

        $response = $this->send($apiRequest, ['{token}' => $token]);

        $this->logResponse($apiRequest, $response, $token);

        return $this->transaction(static::ACTION_STATUS, $response);
    }

    /**
     * Refunds partially or totally a given credit-card charge amount.
     *
     * A full refund made on the same day as the payment answers with `{"type": "REVERSED"}`
     * (no `response_code`). A refund on the next day or later answers with a full body that
     * includes `{"type": "NULLIFIED", "response_code": 0, ...}`. Both responses are treated
     * as successful by `Transaction::isSuccessful()`.
     *
     * If the refund fails (e.g., the amount exceeds the authorized balance or the transaction
     * was already refunded), Transbank returns `{"error_message": "..."}` and
     * `isSuccessful()` will return `false`.
     *
     * If this call throws a `Laragear\Transbank\Exceptions\NetworkException` (e.g., due to a
     * read timeout), the outcome is unknown: the refund may have been applied on Transbank's
     * side. Check the transaction status or balance before retrying the refund.
     *
     * @throws \Laragear\Transbank\Exceptions\NetworkException
     * @throws \Laragear\Transbank\Exceptions\ClientException
     * @throws \Laragear\Transbank\Exceptions\ServerException
     */
    public function refund(string $token, int|float $amount): Transactions\Transaction
    {
        $apiRequest = $this->request(static::ACTION_REFUND, ['amount' => $amount]);

        $this->log('Refunding transaction', ['token' => $token, 'api_request' => $apiRequest]);
        $this->fireRefunding($token, $amount);

        $response = $this->send($apiRequest, ['{token}' => $token]);

        $transaction = $this->transaction(static::ACTION_REFUND, $response);

        $this->logResponse($apiRequest, $response, $token);
        $this->fireCompleted($apiRequest, $transaction);
        $this->fireRefunded($token, $amount, $apiRequest, $transaction);

        return $transaction;
    }

    /**
     * Creates a Capture ApiRequest on Transbank servers, returns a response.
     *
     * This transaction type only works for credit cards, and "holds" the amount up to 7 days.
     */
    public function capture(string $token, string $buyOrder, int $code, int|float $amount): Transactions\Transaction
    {
        $apiRequest = $this->request(static::ACTION_CAPTURE, [
            'buy_order' => $buyOrder,
            'authorization_code' => $code,
            'capture_amount' => $amount,
        ]);

        $this->log('Capturing transaction', ['token' => $token, 'api_request' => $apiRequest]);

        $response = $this->send($apiRequest, ['{token}' => $token]);

        $transaction = $this->transaction(static::ACTION_CAPTURE, $response);

        $this->logResponse($apiRequest, $response, $token);
        $this->fireCompleted($apiRequest, $transaction);

        return $transaction;
    }

    /**
     * Fires a Refunding event.
     */
    protected function fireRefunding(string $token, int $amount): void
    {
        $this->event->dispatch(new Refunding($token, $amount));
    }

    /**
     * Fires a Refunded event.
     */
    protected function fireRefunded(string $token, int $amount, ApiRequest $apiRequest, Transaction $transaction): void
    {
        $this->event->dispatch(new Refunded($token, $amount, $apiRequest, $transaction));
    }
}
