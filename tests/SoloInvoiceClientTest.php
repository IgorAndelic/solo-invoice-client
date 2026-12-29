<?php

declare(strict_types=1);

namespace SoloInvoice\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SoloInvoice\FiscalizationException;
use SoloInvoice\Sale;
use SoloInvoice\SoloInvoiceClient;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SoloInvoiceClientTest extends TestCase
{
    #[Test]
    public function returnsInvoiceIdentifiers(): void
    {
        $http = new MockHttpClient(self::issued([
            'jir' => 'jir-abc',
            'zki' => 'zki-def',
            'pdf' => 'https://example.com/invoice.pdf',
        ]));

        $invoice = $this->client($http)->issue($this->sale());

        self::assertSame('jir-abc', $invoice->jir);
        self::assertSame('zki-def', $invoice->zki);
        self::assertSame('https://example.com/invoice.pdf', $invoice->pdfUrl);
    }

    #[Test]
    public function sendsWhatSoloRequires(): void
    {
        $sent = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            parse_str($options['body'], $sent);

            return self::issued(['jir' => 'jir-1', 'zki' => 'zki-1']);
        });

        $this->client($http)->issue($this->sale(amountCents: 123456));

        self::assertSame('1234,56', $sent['cijena_1'], 'Decimal comma, no thousands separator.');
        self::assertSame('0', $sent['popust_1'], 'Discount is a required field.');
        self::assertSame('0', $sent['porez_stopa_1']);
        self::assertSame(SoloInvoiceClient::VAT_EXEMPTION_NOTE, $sent['napomene']);
        self::assertSame('5', $sent['status'], 'Card payments are already collected.');
    }

    #[Test]
    #[DataProvider('unusableResponses')]
    public function rejectsAnythingWithoutConfirmedInvoice(MockResponse $response): void
    {
        $this->expectException(FiscalizationException::class);

        $this->client(new MockHttpClient($response))->issue($this->sale());
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function unusableResponses(): iterable
    {
        yield 'http 401' => [new MockResponse('{"message":"Invalid token"}', ['http_code' => 401])];
        yield 'http 503' => [new MockResponse('{}', ['http_code' => 503])];
        yield 'html error page' => [new MockResponse('<html>Bad gateway</html>', ['http_code' => 502])];
        yield 'error status on http 200' => [new MockResponse('{"status":102,"message":"Monthly limit"}')];
        yield 'missing status' => [new MockResponse('{"racun":{"jir":"jir-1"}}')];
        yield 'missing jir' => [self::issued(['zki' => 'zki-1'])];
        yield 'blank jir' => [self::issued(['jir' => ' ', 'zki' => 'zki-1'])];
        yield 'jir outside invoice object' => [new MockResponse('{"status":0,"jir":"jir-1"}')];
    }

    #[Test]
    public function wrapsNetworkFailure(): void
    {
        $http = new MockHttpClient(static fn () => throw new TransportException('Connection refused'));

        $this->expectException(FiscalizationException::class);
        $this->expectExceptionMessage('Connection refused');

        $this->client($http)->issue($this->sale());
    }

    #[Test]
    public function doesNotCallApiWithoutCredentials(): void
    {
        $http = new MockHttpClient(self::issued(['jir' => 'jir-1']));

        try {
            $this->client($http, token: '')->issue($this->sale());
            self::fail('Expected FiscalizationException.');
        } catch (FiscalizationException) {
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    /** @param array<string, string> $invoice */
    private static function issued(array $invoice): MockResponse
    {
        return new MockResponse(json_encode(['status' => 0, 'racun' => $invoice], \JSON_THROW_ON_ERROR));
    }

    private function client(MockHttpClient $http, string $token = 'test-token'): SoloInvoiceClient
    {
        return new SoloInvoiceClient($http, new NullLogger(), $token, '42', '1', '3');
    }

    private function sale(int $amountCents = 1900): Sale
    {
        return new Sale('payment-1', 'Sponsored listing', $amountCents);
    }
}
