<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Support\Facades\Http;
use PremblyKyc\ClientOptions;
use PremblyKyc\Credentials;
use PremblyKyc\Input\RequestContext;
use PremblyKyc\Observer\RequestObserver;
use PremblyKyc\PremblyClient;
use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\AttemptStart;
use PremblyKyc\Result\Operation;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;
use RuntimeException;

/** Every HTTP attempt is announced before it is sent and reported after. */
final class ObserverTest extends FeatureTestCase
{
    public function test_each_attempt_is_announced_then_reported_in_order(): void
    {
        Http::fake(['*' => Http::sequence()->push(PremblyResponses::code('02', false))->push(PremblyResponses::bvnBasic())]);

        $result = $this->client()->verifyBvn($this->bvn(), new RequestContext('01JCHECK'));

        $this->assertSame(['start#1', 'finish#1:source_unavailable', 'start#2', 'finish#2:success'], $this->observer->events);
        $this->assertSame($result->attempts, $this->observer->finished, 'The result lists exactly the reported attempts.');
        foreach ($this->observer->starts as $start) {
            $this->assertSame(Operation::BvnBasic, $start->operation);
            $this->assertSame('01JCHECK', $start->checkId);
        }
        $this->assertLessThanOrEqual($result->attempts[0]->finishedAt, $this->observer->starts[0]->startedAt);
        $this->assertGreaterThanOrEqual(0, $result->attempts[0]->durationMs);
    }

    public function test_attempts_that_get_no_answer_are_reported_too(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->client()->verifyBvn($this->bvn());

        $this->assertSame(['start#1', 'finish#1:unreachable', 'start#2', 'finish#2:unreachable'], $this->observer->events);
    }

    public function test_nothing_is_sent_when_the_announcement_fails(): void
    {
        Http::fake();
        $observer = new class implements RequestObserver
        {
            public function attemptStarting(AttemptStart $start): void
            {
                throw new RuntimeException('Could not record the attempt.');
            }

            public function attemptFinished(Attempt $attempt): void {}
        };
        $client = new PremblyClient(Credentials::fromSecretKey(self::KEY), new ClientOptions, $this->http(), $observer);

        try {
            $client->verifyBvn($this->bvn());
            $this->fail('The observer exception was swallowed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Could not record the attempt.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_the_attempts_of_several_results_can_be_gathered(): void
    {
        Http::fake(['*' => Http::sequence()->push(PremblyResponses::liveness())->push(PremblyResponses::bvnWithFace())]);
        $client = $this->client();
        $image = $client->faceImage(self::JPEG);

        $attempts = PremblyClient::attemptsOf($client->checkLiveness($image), $client->matchFaceToBvn($image, $this->bvn()));

        $this->assertSame([Operation::Liveness, Operation::BvnWithFace], array_map(static fn (Attempt $a): Operation => $a->operation, $attempts));
        $this->assertSame([ProviderStatus::Success, ProviderStatus::Success], array_map(static fn (Attempt $a): ProviderStatus => $a->status, $attempts));
    }
}
