<?php

declare(strict_types=1);

namespace SoloInvoice;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Issues fiscalized invoices for card payments through the Solo.hr API.
 *
 * The seller is a flat-rate trade outside the VAT system, so the VAT rate is 0
 * and the exemption note is always sent (Solo does not add it by itself).
 */
final readonly class SoloInvoiceClient
{
    public const VAT_EXEMPTION_NOTE = 'Obveznik nije u sustavu PDV-a, PDV nije obračunat temeljem čl. 90. st. 1. i 2. Zakona o PDV-u.';

    private const API_URL = 'https://api.solo.com.hr/racun';

    private const INVOICE_TYPE_R = '1';
    private const STATUS_PAID = '5';

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private string $apiToken,
        private string $serviceTypeId,
        private string $customerType,
        private string $paymentMethod,
    ) {
    }

    /**
     * @throws FiscalizationException when the invoice is not confirmed as issued
     */
    public function issue(Sale $sale): FiscalInvoice
    {
        if ($this->apiToken === '' || $this->serviceTypeId === '') {
            throw new FiscalizationException('Solo is not configured (missing token or service type).');
        }

        try {
            $response = $this->httpClient->request('POST', self::API_URL, [
                'body' => $this->buildBody($sale),
            ]);
            $httpStatus = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (TransportExceptionInterface|DecodingExceptionInterface $e) {
            throw new FiscalizationException('Solo API gave no usable response: '.$e->getMessage(), 0, $e);
        }

        return $this->parseInvoice($sale, $httpStatus, $data);
    }

    /**
     * @return array<string, string>
     */
    private function buildBody(Sale $sale): array
    {
        return [
            'token' => $this->apiToken,
            'tip_usluge' => $this->serviceTypeId,
            'tip_racuna' => self::INVOICE_TYPE_R,
            'tip_kupca' => $this->customerType,
            'usluga' => '1',
            'opis_usluge_1' => $sale->description,
            // Solo expects a decimal comma: 1900 cents => "19,00"
            'cijena_1' => number_format($sale->amountCents / 100, 2, ',', ''),
            'kolicina_1' => '1',
            // Required even when there is no discount, otherwise error 112
            'popust_1' => '0',
            'porez_stopa_1' => '0',
            'nacin_placanja' => $this->paymentMethod,
            'napomene' => self::VAT_EXEMPTION_NOTE,
            'status' => self::STATUS_PAID,
        ];
    }

    /**
     * Solo can report an error with HTTP 200, so the HTTP status alone proves
     * nothing. Success needs status 0 in the body and a JIR.
     *
     * @param array<mixed> $data
     */
    private function parseInvoice(Sale $sale, int $httpStatus, array $data): FiscalInvoice
    {
        $invoice = is_array($data['racun'] ?? null) ? $data['racun'] : [];
        $jir = $invoice['jir'] ?? null;
        $soloStatus = $data['status'] ?? null;
        $succeeded = $httpStatus < 400 && ($soloStatus === 0 || $soloStatus === '0');

        if (!$succeeded || !is_string($jir) || trim($jir) === '') {
            $message = is_string($data['message'] ?? null) ? $data['message'] : 'unknown error';

            $this->logger->error('Solo did not issue the invoice', [
                'reference' => $sale->reference,
                'http_status' => $httpStatus,
                'solo_status' => $soloStatus,
                'message' => $message,
            ]);

            throw new FiscalizationException(sprintf(
                'Solo did not issue the invoice (HTTP %d, status %s): %s',
                $httpStatus,
                var_export($soloStatus, true),
                $message,
            ));
        }

        return new FiscalInvoice(
            $jir,
            is_string($invoice['zki'] ?? null) ? $invoice['zki'] : '',
            is_string($invoice['pdf'] ?? null) ? $invoice['pdf'] : null,
        );
    }
}
