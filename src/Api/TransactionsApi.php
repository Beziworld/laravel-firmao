<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Data\Pdf;
use Beziworld\Firmao\Data\Transaction;
use Beziworld\Firmao\Data\TransactionEntry;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\DocumentTotals;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Sales and purchase documents (transakcje, /transactions): invoices, receipts, pro formas, corrections, bills.
 *
 * A sale document with an existing number is rejected with HTTP 400
 * transactionNumberAlreadyExists; ApiException::suggestedNumber() holds
 * the next free number. Pass "autoNumber" => true to let Firmao number
 * the document.
 *
 * @extends ResourceApi<Transaction>
 */
final class TransactionsApi extends ResourceApi
{
    public const string INVOICE = 'INVOICE';

    public const string RECEIPT = 'RECEIPT';

    public const string PROFORMA = 'PROFORMA';

    public const string CORRECTION = 'CORRECTION';

    public const string BILL = 'BILL';

    public const string ADVANCE_INVOICE = 'ADVANCE_INVOICE';

    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'transactions', static fn(array $data): Transaction => Transaction::fromArray($data, $client->config()->timezone));
    }

    /**
     * Documents of a customer, newest first.
     *
     * @return LazyCollection<int, Transaction>
     */
    public function forCustomer(int $customerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('customer', 'eq', $customerId)->orderByDesc('transactionDate'));
    }

    /**
     * Sale invoices issued in the given period (invoiceDate, inclusive).
     *
     * @return LazyCollection<int, Transaction>
     */
    public function salesInvoices(\DateTimeInterface|string $from, \DateTimeInterface|string $to): LazyCollection
    {
        $format = static fn(\DateTimeInterface|string $date): string => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;

        return $this->lazy(Query::make()
            ->where('type', 'eq', self::INVOICE)
            ->where('mode', 'eq', 'SALE')
            ->whereBetween('invoiceDate', $format($from), $format($to))
            ->orderBy('invoiceDate'));
    }

    /**
     * Lines of a document (GET transactionentries?transaction(eq)={id}).
     *
     * @return list<TransactionEntry>
     */
    public function entries(int $transactionId): array
    {
        return array_values($this->client->transactionEntries()->forTransaction($transactionId)->all());
    }

    /**
     * Copy of the document with its lines loaded.
     */
    public function withEntries(Transaction $transaction): Transaction
    {
        return $transaction->withEntries($this->entries($transaction->id));
    }

    /**
     * Document by id with its lines.
     */
    public function findWithEntries(int $id): ?Transaction
    {
        $transaction = $this->find($id);

        return $transaction !== null ? $this->withEntries($transaction) : null;
    }

    /**
     * Creates a sale invoice from lines, calculating the net, VAT and gross totals.
     *
     * Attributes override the defaults (type INVOICE, mode SALE, currency
     * PLN, automatic numbering when no transactionNumber is given, unpaid).
     * Typical attributes: customer (id), invoiceDate, transactionDate,
     * paymentDate, paymentType (CASH, TRANSFER, ...).
     *
     * @param array<string, mixed> $attributes
     * @param list<DocumentLine> $lines
     */
    public function createInvoice(array $attributes, array $lines): ChangeLog
    {
        return $this->createDocument(self::INVOICE, $attributes, $lines);
    }

    /**
     * Creates a document of any type (INVOICE, RECEIPT, PROFORMA, BILL, ...) from lines.
     *
     * @param array<string, mixed> $attributes
     * @param list<DocumentLine> $lines
     */
    public function createDocument(string $type, array $attributes, array $lines): ChangeLog
    {
        $totals = DocumentTotals::of($lines);

        $payload = [
            'type' => $type,
            'mode' => 'SALE',
            'currency' => 'PLN',
            'paid' => false,
            'transactionNettoPrice' => $totals->net,
            'transactionVatPrice' => $totals->vat,
            'transactionBruttoPrice' => $totals->gross,
            'paidValue' => 0,
            'restOfPaidValue' => (float) $totals->gross,
        ];

        if (! array_key_exists('transactionNumber', $attributes)) {
            $payload['autoNumber'] = true;
        }

        $payload = [...$payload, ...$attributes];
        $payload['transactionEntries'] = array_map(static fn(DocumentLine $line): array => $line->toArray(), $lines);

        return $this->create($payload);
    }

    /**
     * Downloads the PDF of a document rendered with a print template
     * (GET reports/invoices/transaction/{template}/{fileName}.pdf?original=true&id={id}).
     *
     * @param string $template Template name, for example "Faktura"; Transaction::$template holds the last one used.
     * @param bool $original Whether to print the "original" copy.
     */
    public function pdf(int $transactionId, string $template = 'Faktura', ?string $fileName = null, bool $original = true): Pdf
    {
        $fileName = self::fileName($fileName ?? 'faktura-' . $transactionId);

        return $this->client->pdf(
            'reports/invoices/transaction/' . rawurlencode($template) . '/' . rawurlencode($fileName),
            ['original' => $original ? 'true' : 'false', 'id' => $transactionId],
            $fileName,
        );
    }

    /**
     * Downloads the PDF of a document with its last used template and its number as the file name.
     */
    public function pdfFor(Transaction $transaction, bool $original = true): Pdf
    {
        $name = $transaction->number !== null ? 'faktura-' . $transaction->number : null;

        return $this->pdf($transaction->id, $transaction->template ?? 'Faktura', $name, $original);
    }

    /**
     * Safe PDF file name with the .pdf extension.
     */
    public static function fileName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? 'document';
        $name = trim($name, '_') !== '' ? trim($name, '_') : 'document';

        return str_ends_with(strtolower($name), '.pdf') ? $name : $name . '.pdf';
    }
}
