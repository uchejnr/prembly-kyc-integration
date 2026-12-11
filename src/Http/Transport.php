<?php

declare(strict_types=1);

namespace PremblyKyc\Http;

use DateTimeImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use PremblyKyc\ClientOptions;
use PremblyKyc\Credentials;
use PremblyKyc\Input\RequestContext;
use PremblyKyc\Observer\RequestObserver;
use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\AttemptStart;
use PremblyKyc\Result\Operation;
use PremblyKyc\Result\ProviderStatus;

/**
 * The only code that talks to Prembly. Each attempt is announced to the
 * observer before it is sent and reported after, so every attempt (and its
 * billing) can be accounted for.
 *
 * Safety: redirects are never followed, so the key and identity data only
 * reach the configured host. Transport errors are dropped unread (their
 * messages can contain request details). Nothing is logged, and no response
 * body is kept beyond the parser that reads the fields it needs.
 *
 * Retries: only answers Prembly documents as not processed (see
 * ProviderStatus::isRetryable), up to `maxAttempts`, and only when the wait
 * fits `maxRetryWaitSeconds`. A timeout is never retried.
 *
 * @internal
 */
final readonly class Transport
{
    private const int DEFAULT_RETRY_WAIT_SECONDS = 1;

    public function __construct(
        private Credentials $credentials,
        private ClientOptions $options,
        private Factory $http,
        private RequestObserver $observer,
    ) {}

    /**
     * @template T
     *
     * @param  array<string, mixed>  $body
     * @param  callable(array<array-key, mixed>): (T|null)  $parse  reads a successful answer's `data`; null means unusable
     * @return array{ProviderStatus, non-empty-list<Attempt>, T|null}
     */
    public function call(Operation $operation, array $body, RequestContext $context, callable $parse): array
    {
        $metadata = $context->toMetadata($this->options->appTag);
        if ($metadata !== []) {
            $body['metadata'] = $metadata;
        }
        $attempts = [];
        $number = 1;
        while (true) {
            [$attempt, $payload, $wait] = $this->attempt($operation, $number, $body, $context, $parse);
            $attempts[] = $attempt;
            $delay = $wait ?? min(self::DEFAULT_RETRY_WAIT_SECONDS, $this->options->maxRetryWaitSeconds);
            if (! $attempt->status->isRetryable() || $number >= $this->options->maxAttempts || $delay > $this->options->maxRetryWaitSeconds) {
                return [$attempt->status, $attempts, $payload];
            }
            if ($delay > 0) {
                Sleep::for($delay)->seconds();
            }
            $number++;
        }
    }

    /**
     * @template T
     *
     * @param  array<string, mixed>  $body
     * @param  callable(array<array-key, mixed>): (T|null)  $parse
     * @return array{Attempt, T|null, int|null}
     */
    private function attempt(Operation $operation, int $number, array $body, RequestContext $context, callable $parse): array
    {
        $startedAt = new DateTimeImmutable;
        $this->observer->attemptStarting(new AttemptStart($operation, $number, $context->checkId, $startedAt));
        $clock = hrtime(true);

        $response = null;
        $status = null;
        try {
            $response = $this->send($operation, $body);
        } catch (ConnectionException $exception) {
            $status = self::neverSent($exception) ? ProviderStatus::Unreachable : ProviderStatus::Timeout;
        } catch (RequestException|TransferException) {
            // The transfer broke after the request left: it may have been processed.
            $status = ProviderStatus::Timeout;
        }

        $json = null;
        $payload = null;
        if ($response !== null) {
            $decoded = $response->json();
            $json = is_array($decoded) ? $decoded : null;
            $status = ResponseInterpreter::status($operation, $response->status(), $json);
            if ($status === ProviderStatus::Success) {
                $data = $json['data'] ?? null;
                $payload = is_array($data) ? $parse($data) : null;
                if ($payload === null) {
                    $status = ProviderStatus::Malformed;
                }
            }
        }
        $status ??= ProviderStatus::Timeout;

        $attempt = new Attempt(
            operation: $operation,
            number: $number,
            checkId: $context->checkId,
            status: $status,
            httpStatus: $response?->status(),
            responseCode: ResponseInterpreter::responseCode($json),
            billing: ResponseInterpreter::billing($json),
            providerReference: ResponseInterpreter::reference($json),
            startedAt: $startedAt,
            finishedAt: new DateTimeImmutable,
            durationMs: intdiv(hrtime(true) - $clock, 1_000_000),
        );
        $this->observer->attemptFinished($attempt);

        return [$attempt, $payload, $status === ProviderStatus::RateLimited ? ResponseInterpreter::waitSeconds($json) : null];
    }

    /** @param  array<string, mixed>  $body */
    private function send(Operation $operation, array $body): Response
    {
        return $this->http
            ->baseUrl($this->options->baseUrl)
            ->withHeaders($this->credentials->headers())
            ->acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->connectTimeout($this->options->connectTimeoutSeconds)
            ->timeout($this->options->timeoutSeconds)
            ->post($operation->path(), $body);
    }

    /**
     * Only a failure to establish the connection proves nothing was sent:
     * Guzzle 8 raises ConnectException (and its ConnectTimeoutException)
     * solely for DNS, refused-connection, TLS-handshake and connect-timeout
     * errors. Every other transport failure may have reached Prembly.
     */
    private static function neverSent(ConnectionException $exception): bool
    {
        return $exception->getPrevious() instanceof ConnectException;
    }
}
