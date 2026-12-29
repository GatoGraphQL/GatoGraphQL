<?php

declare(strict_types=1);

namespace PoP\GuzzleHTTP\Unit\Services;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use PoP\GuzzleHTTP\ObjectModels\RequestInput;
use PoP\GuzzleHTTP\Services\GuzzleService;
use PoP\GuzzleHTTP\UpstreamWrappers\Http\Message\ResponseInterface;
use Psr\Http\Message\RequestInterface;

use function array_map;
use function max;
use function range;

class GuzzleServiceTest extends TestCase
{
    private int $requestsInFlight = 0;
    private int $mostRequestsInFlight = 0;

    /**
     * A service whose requests stay in flight until they are waited on,
     * answering the request to `/fail` with a connection error, and every
     * other one with its own path as the body.
     */
    private function createGuzzleService(): GuzzleService
    {
        $handler = function (RequestInterface $request): PromiseInterface {
            $this->requestsInFlight++;
            $this->mostRequestsInFlight = max($this->mostRequestsInFlight, $this->requestsInFlight);
            $promise = new Promise(function () use (&$promise, $request): void {
                $this->requestsInFlight--;
                /** @var Promise $promise */
                if ($request->getUri()->getPath() === '/fail') {
                    $promise->reject(new ConnectException('Could not connect', $request));
                    return;
                }
                $promise->resolve(new Response(200, [], $request->getUri()->getPath()));
            });
            return $promise;
        };
        $guzzleService = new GuzzleService();
        $guzzleService->setClient(new Client(['handler' => HandlerStack::create($handler)]));
        return $guzzleService;
    }

    /**
     * @param string[] $paths
     * @return RequestInput[]
     */
    private function createRequestInputs(array $paths): array
    {
        return array_map(
            fn (string $path) => new RequestInput('GET', 'https://example.com' . $path, []),
            $paths
        );
    }

    public function testNoMoreRequestsThanTheConcurrencyAreInFlightAtOnce(): void
    {
        $paths = array_map(fn (int $number) => '/' . $number, range(1, 10));

        $responses = $this->createGuzzleService()->sendAsyncHTTPRequestSettled($this->createRequestInputs($paths), 3);

        $this->assertSame(3, $this->mostRequestsInFlight);
        $this->assertSame(
            $paths,
            array_map(fn (ResponseInterface|Exception $response) => $response instanceof ResponseInterface ? (string) $response->getBody() : '', $responses)
        );
    }

    public function testWithNoConcurrencyAllRequestsAreInFlightAtOnce(): void
    {
        $paths = array_map(fn (int $number) => '/' . $number, range(1, 10));

        $this->createGuzzleService()->sendAsyncHTTPRequestSettled($this->createRequestInputs($paths));

        $this->assertSame(10, $this->mostRequestsInFlight);
    }

    /**
     * @dataProvider concurrencyProvider
     */
    public function testAFailedRequestKeepsItsPlaceAndLeavesTheOthersTheirResponses(?int $concurrency): void
    {
        $responses = $this->createGuzzleService()->sendAsyncHTTPRequestSettled(
            $this->createRequestInputs(['/1', '/fail', '/3']),
            $concurrency
        );

        $this->assertCount(3, $responses);
        $this->assertInstanceOf(ResponseInterface::class, $responses[0]);
        $this->assertSame('/1', (string) $responses[0]->getBody());
        $this->assertInstanceOf(Exception::class, $responses[1]);
        $this->assertInstanceOf(ResponseInterface::class, $responses[2]);
        $this->assertSame('/3', (string) $responses[2]->getBody());
    }

    /**
     * @return array<string,array{0:int|null}>
     */
    public static function concurrencyProvider(): array
    {
        return [
            'All at once' => [null],
            'One at a time' => [1],
            'Two at a time' => [2],
        ];
    }
}
