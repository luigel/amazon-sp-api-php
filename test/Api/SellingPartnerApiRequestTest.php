<?php

namespace Luigel\AmazonSellingPartnerAPI\Api;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Luigel\AmazonSellingPartnerAPI\ApiException;
use Luigel\AmazonSellingPartnerAPI\Configuration;
use PHPUnit\Framework\TestCase;

class SellingPartnerApiRequestTest extends TestCase
{
    const NETWORK_ERROR = 'cURL error 56: Recv failure: Connection reset by peer';
    const ERROR_BODY = '{"errors":[{"code":"InvalidInput","message":"Invalid document id"}]}';

    public function testRequestFailureWithoutResponseKeepsTheNetworkError()
    {
        $exception = $this->catchApiException(function () {
            $this->apiFailingWith(new RequestException(self::NETWORK_ERROR, $this->request()))
                ->getReportDocument('document-id');
        });

        $this->assertNetworkError($exception);
    }

    public function testRequestFailureWithResponseKeepsTheResponseDetails()
    {
        $exception = $this->catchApiException(function () {
            $this->apiFailingWith(new Response(400, ['X-Test' => 'yes'], self::ERROR_BODY))
                ->getReportDocument('document-id');
        });

        $this->assertSame('[400] '.self::ERROR_BODY, $exception->getMessage());
        $this->assertSame(400, $exception->getCode());
        $this->assertSame(['X-Test' => ['yes']], $exception->getResponseHeaders());
        $this->assertSame(self::ERROR_BODY, $exception->getResponseBody());
    }

    public function testAsyncRequestFailureWithoutResponseKeepsTheNetworkError()
    {
        $exception = $this->catchApiException(function () {
            $this->apiFailingWith(new RequestException(self::NETWORK_ERROR, $this->request()))
                ->getReportDocumentAsync('document-id')
                ->wait();
        });

        $this->assertNetworkError($exception);
    }

    public function testAsyncConnectionFailureKeepsTheNetworkError()
    {
        $exception = $this->catchApiException(function () {
            $this->apiFailingWith(new ConnectException(self::NETWORK_ERROR, $this->request()))
                ->getReportDocumentAsync('document-id')
                ->wait();
        });

        $this->assertNetworkError($exception);
    }

    public function testAsyncRequestFailureWithResponseKeepsTheResponseDetails()
    {
        $exception = $this->catchApiException(function () {
            $this->apiFailingWith(new Response(400, ['X-Test' => 'yes'], self::ERROR_BODY))
                ->getReportDocumentAsync('document-id')
                ->wait();
        });

        $this->assertSame(
            '[400] Error connecting to the API (https://example.com/reports/2021-06-30/documents/document-id)',
            $exception->getMessage()
        );
        $this->assertSame(400, $exception->getCode());
        $this->assertSame(['X-Test' => ['yes']], $exception->getResponseHeaders());
        $this->assertSame(self::ERROR_BODY, (string) $exception->getResponseBody());
    }

    private function assertNetworkError(ApiException $exception)
    {
        $this->assertSame('[0] '.self::NETWORK_ERROR, $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getResponseHeaders());
        $this->assertNull($exception->getResponseBody());
    }

    private function catchApiException(callable $callback)
    {
        try {
            $callback();
        } catch (ApiException $exception) {
            return $exception;
        }

        $this->fail('Expected an ApiException.');
    }

    private function apiFailingWith($failure)
    {
        $config = new Configuration();
        $config->setHost('https://example.com');
        $config->setAccessKey('key');
        $config->setSecretKey('secret');
        $config->setRegion('us-east-1');
        $config->setAccessToken('token');

        $api = new ReportsApi($config);
        $client = new \ReflectionProperty($api, 'client');
        if (PHP_VERSION_ID < 80100) {
            $client->setAccessible(true);
        }
        $client->setValue($api, new Client(['handler' => HandlerStack::create(new MockHandler([$failure]))]));

        return $api;
    }

    private function request()
    {
        return new Request('GET', 'https://example.com');
    }
}
