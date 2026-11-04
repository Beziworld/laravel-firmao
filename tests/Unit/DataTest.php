<?php

declare(strict_types=1);

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\Contact;
use Beziworld\Firmao\Data\Customer;
use Beziworld\Firmao\Data\NumberingSeries;
use Beziworld\Firmao\Data\Offer;
use Beziworld\Firmao\Data\Page;
use Beziworld\Firmao\Data\Product;
use Beziworld\Firmao\Data\SalesOpportunity;
use Beziworld\Firmao\Data\StorageDoc;
use Beziworld\Firmao\Data\Task;
use Beziworld\Firmao\Data\TimeEntry;
use Beziworld\Firmao\Data\Transaction;
use Beziworld\Firmao\Data\TransactionEntry;

it('maps a customer with dictionary objects, groups and custom fields', function (): void {
    $customer = Customer::fromArray(record('customers'));

    expect($customer->id)->toBe(7001)
        ->and($customer->nip)->toBe('1060000062')
        ->and($customer->customerType?->key)->toBe('CUSTOMER')
        ->and($customer->customerType?->label('en'))->toBe('Client')
        ->and($customer->status?->label)->toBe('Potencjalny')
        ->and($customer->officeAddress?->city)->toBe('Przykładowo')
        ->and($customer->customerGroups[0]->label)->toBe('Stali klienci')
        ->and($customer->customFields)->toBe(['custom2' => 'VIP'])
        ->and($customer->phones)->toBe(['221234567'])
        ->and($customer->createdAt?->format('Y-m-d H:i'))->toBe('2026-01-16 10:45');
});

it('maps a customer in the documented shape with plain dictionary keys', function (): void {
    $customer = Customer::fromArray(record('customers', 1));

    expect($customer->customerType?->key)->toBe('PARTNER')
        ->and($customer->normalizedNip())->toBe('7291077843')
        ->and($customer->vatUe)->toBe('PL 7291077843')
        ->and($customer->primaryEmail())->toBe('kompservice.firmao@mailinator.com')
        ->and((string) $customer->officeAddress)->toBe('Stefana Batorego 3/4, 05-800 Pruszków, Polska')
        ->and($customer->displayName())->toBe('KOMP-SERVICE');
});

it('maps product prices, price groups and stock per warehouse', function (): void {
    $product = Product::fromArray(record('products'));

    expect($product->code)->toBe('PRD-001')
        ->and($product->ean)->toBe('5901234123457')
        ->and($product->purchasePrice?->netPrice)->toBe('21.12')
        ->and($product->salePrice()?->grossPrice)->toBe('61.50')
        ->and($product->salePrice('b')?->netPrice)->toBe('45.00')
        ->and(array_keys($product->salePrices))->toBe(['A', 'B'])
        ->and($product->vatRate)->toBe('23.00')
        ->and($product->unit)->toBe('szt.')
        ->and($product->stock)->toBe('32.000')
        ->and($product->availableStock())->toBe('30.000')
        ->and($product->stockIn(5))->toBe('2.000')
        ->and($product->stockIn(99))->toBeNull()
        ->and($product->warehouseStates[0]->warehouse?->label)->toBe('Magazyn główny')
        ->and($product->overrun)->toBeFalse();
});

it('maps the flat product shape of the documentation', function (): void {
    $product = Product::fromArray(record('products', 1));

    expect($product->purchasePrice?->netPrice)->toBe('10.00')
        ->and($product->salePrice()?->grossPrice)->toBe('14.76')
        ->and($product->stock)->toBe('50.000')
        ->and($product->overrun)->toBeTrue();
});

it('maps an invoice with totals, dates and the print template', function (): void {
    $invoice = Transaction::fromArray(record('transactions'));

    expect($invoice->number)->toBe('2017/9/21/21')
        ->and($invoice->type)->toBe('INVOICE')
        ->and($invoice->isSale())->toBeTrue()
        ->and($invoice->netTotal)->toBe('1000.00')
        ->and($invoice->vatTotal)->toBe('230.00')
        ->and($invoice->grossTotal)->toBe('1230.00')
        ->and($invoice->remainingValue)->toBe('1230.00')
        ->and($invoice->paymentDate?->toDateString())->toBe('2017-10-05')
        ->and($invoice->customer?->label)->toBe('DELL')
        ->and($invoice->template)->toBe('Faktura')
        ->and($invoice->entries)->toBe([]);
});

it('maps document lines including free-text lines and builds the VAT summary', function (): void {
    $entries = TransactionEntry::listFrom(loadFixture('transactionentries')['data']);
    $invoice = Transaction::fromArray(record('transactions'))->withEntries($entries);

    expect($entries[0]->product?->label)->toBe('De PC Pentium 2,74 2GB')
        ->and($entries[0]->quantity)->toBe('1.000')
        ->and($entries[0]->unitNetPrice)->toBe('818.85')
        ->and($entries[1]->product)->toBeNull()
        ->and($entries[1]->name)->toBe('Usługa montażu')
        ->and(array_map(static fn($rate): array => [$rate->rate, $rate->net, $rate->vat, $rate->gross], $invoice->vatSummary()))->toBe([
            ['23.00', '100.00', '23.00', '123.00'],
            ['22.00', '818.85', '180.15', '999.00'],
        ]);
});

it('maps offers and orders with plain and dictionary statuses', function (): void {
    $agreement = Offer::fromArray(record('offers'));
    $order = Offer::fromArray(record('offers', 1));

    expect($agreement->isAgreement())->toBeTrue()
        ->and($agreement->status?->key)->toBe('NEW')
        ->and($agreement->grossTotal)->toBe('999.00')
        ->and($order->isOrder())->toBeTrue()
        ->and($order->status?->label('en'))->toBe('Draft')
        ->and($order->salesOpportunity?->id)->toBe(7003);
});

it('maps tasks, opportunities, stock documents, contacts and time entries', function (): void {
    $task = Task::fromArray(record('tasks'));
    $deal = SalesOpportunity::fromArray(record('salesopportunities'));
    $doc = StorageDoc::fromArray(record('storagedocs'));
    $contact = Contact::fromArray(record('contacts'));
    $entry = TimeEntry::fromArray(record('timeentries'));

    expect($task->status?->key)->toBe('WAITING')
        ->and($task->isClosed())->toBeFalse()
        ->and($task->plannedStart?->format('Y-m-d H:i'))->toBe('2012-07-17 00:00')
        ->and($task->responsibleUsers[0]->label)->toBe('Ethan Lam')
        ->and($deal->isOpen())->toBeTrue()
        ->and($deal->stage?->label('en'))->toBe('Lead acquired')
        ->and($deal->value)->toBe('11111.00')
        ->and($doc->type)->toBe('OUTSIDE_INCOME')
        ->and($doc->grossTotal)->toBe('29.00')
        ->and($doc->warehouse?->label)->toBe('Magazyn 1')
        ->and($contact->fullName())->toBe('Anna Wojewódzka')
        ->and($contact->department)->toBe('Sekretariat')
        ->and($entry->durationSeconds)->toBe(28800)
        ->and($entry->isRunning())->toBeFalse()
        ->and($entry->from?->format('H:i'))->toBe('08:00');
});

it('reads created ids from change logs', function (): void {
    expect(ChangeLog::fromArray(loadFixture('changelog-create-transaction'))->createdId())->toBe(50035)
        ->and(ChangeLog::fromArray(loadFixture('changelog-create-transaction'))->createdId('commisionuser'))->toBe(35)
        ->and(ChangeLog::fromArray(loadFixture('changelog-timeentry'))->createdId())->toBe(50007)
        ->and(ChangeLog::fromArray(loadFixture('changelog-stock'))->changesOf('currentStoreState')[0]->newValue)->toBe('50')
        ->and(ChangeLog::fromArray(['changelog' => []])->isEmpty())->toBeTrue();
});

it('detects further pages including the totalSize -1 case', function (): void {
    $map = static fn(array $row): array => $row;
    $full = Page::fromResponse(['data' => [['id' => 1], ['id' => 2]], 'totalSize' => -1], 0, 2, $map);
    $last = Page::fromResponse(['data' => [['id' => 3]], 'totalSize' => -1], 2, 2, $map);
    $known = Page::fromResponse(['data' => [['id' => 1]], 'totalSize' => 5], 0, 1, $map);

    expect($full->total())->toBeNull()
        ->and($full->hasMore())->toBeTrue()
        ->and($last->hasMore())->toBeFalse()
        ->and($known->hasMore())->toBeTrue()
        ->and($known->nextStart())->toBe(1);
});

it('splits numbering series into patterns and last numbers', function (): void {
    $series = NumberingSeries::fromArray(record('invoicenumbers'));

    expect($series->name)->toBe('Domyślny')
        ->and($series->patterns['invoice'])->toBe('$y/$M/$n(3)')
        ->and($series->lastNumbers['proforma'])->toBe('2026/05/002/PRO')
        ->and($series->lastNumbers)->not->toHaveKey('order');
});
