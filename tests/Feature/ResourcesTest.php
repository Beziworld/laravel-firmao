<?php

declare(strict_types=1);

use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Exceptions\ApiException;
use Beziworld\Firmao\Exceptions\PdfNotAvailable;
use Beziworld\Firmao\Facades\Firmao;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('creates a customer with dotted address keys and returns the new id', function (): void {
    Http::fake([API . 'customers' => Http::response(loadFixture('changelog-create-customer'), 201)]);

    $log = Firmao::customers()->create([
        'name' => 'KOMP-SERVICE Jan Kowalski',
        'label' => 'KOMP-SERVICE',
        'nipNumber' => '7291077843',
        'customerType' => 'PARTNER',
        'emails' => ['kompservice.firmao@mailinator.com'],
        'officeAddress' => ['street' => 'Stefana Batorego 3/4', 'postCode' => '05-800', 'city' => 'Pruszków', 'country' => 'Polska'],
        'customFields' => ['custom5' => 'VIP'],
    ]);

    expect($log->createdId('customer'))->toBe(50001);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST'
        && $request->url() === API . 'customers'
        && hasBasicAuth($request)
        && str_starts_with($request->header('Content-Type')[0] ?? '', 'application/json; charset=UTF-8')
        && sentJson($request)['officeAddress.city'] === 'Pruszków'
        && sentJson($request)['customFields.custom5'] === 'VIP'
        && sentJson($request)['emails'] === ['kompservice.firmao@mailinator.com']
        && ! array_key_exists('officeAddress', sentJson($request)));
});

it('finds customers by a formatted NIP', function (): void {
    Http::fake([API . 'customers*' => Http::response(['data' => [record('customers', 1)], 'totalSize' => 1])]);

    $customer = Firmao::customers()->findByNip('PL 729-107-78-43');

    expect($customer?->id)->toBe(51);
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'nipNumber(eq)=7291077843'));
});

it('loads contact persons of a customer', function (): void {
    Http::fake([API . 'contacts*' => Http::response(loadFixture('contacts'))]);

    $customer = Firmao::customers()->withContacts(Beziworld\Firmao\Data\Customer::fromArray(record('customers', 1)));

    expect($customer->contacts)->toHaveCount(1)
        ->and($customer->contacts[0]->position)->toBe('Sekretarka');
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'contacts?start=0&limit=500&customer(eq)=51'));
});

it('updates one field with PUT and marks records as deleted', function (): void {
    Http::fake([API . 'customers/50001' => Http::response(['changelog' => [['modification' => 'CHANGE', 'objectClass' => 'customer', 'objectId' => 50001, 'property' => 'name', 'oldValueDisplay' => 'q', 'newValueDisplay' => 'KOMP-SERVICE']]])]);

    $log = Firmao::customers()->update(50001, ['name' => 'KOMP-SERVICE']);
    Firmao::customers()->markDeleted(50001);

    expect($log->changesOf('name')[0]->newValue)->toBe('KOMP-SERVICE');
    Http::assertSent(fn(Request $request): bool => $request->method() === 'PUT' && sentJson($request) === ['name' => 'KOMP-SERVICE']);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'PUT' && sentJson($request) === ['deleted' => true]);
});

it('removes document lines with DELETE', function (): void {
    Http::fake([API . 'transactionentries/50081' => Http::response('', 200)]);

    expect(Firmao::transactionEntries()->destroy(50081)->isEmpty())->toBeTrue();
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && $request->url() === API . 'transactionentries/50081');
});

it('matches products by code, then by EAN', function (): void {
    Http::fake([
        API . 'products?start=0&limit=1&productCode*' => Http::response(['data' => [], 'totalSize' => 0]),
        API . 'products?start=0&limit=1&ean*' => Http::response(['data' => [record('products')], 'totalSize' => 1]),
    ]);

    expect(Firmao::products()->findBySku('5901234123457')?->id)->toBe(3001);
    Http::assertSentCount(2);
});

it('sets the stock and sale price of a product', function (): void {
    Http::fake([API . 'products/50001' => Http::response(loadFixture('changelog-stock'))]);

    $log = Firmao::products()->setStock(50001, 50);
    Firmao::products()->setSalePrice(50001, netPrice: '12.00', group: 'b');

    expect($log->changesOf('currentStoreState')[0]->raw['subLabel'])->toBe('Magazyn 1');
    Http::assertSent(fn(Request $request): bool => $request->body() === '{"currentStoreState":50.0}');
    Http::assertSent(fn(Request $request): bool => sentJson($request) === ['salePriceGroupB.netPrice' => 12.0]);
});

it('creates an invoice with lines, calculated totals and automatic numbering', function (): void {
    Http::fake([API . 'transactions' => Http::response(loadFixture('changelog-create-transaction'), 201)]);

    $log = Firmao::transactions()->createInvoice([
        'customer' => 50,
        'invoiceDate' => CarbonImmutable::parse('2026-11-04', 'Europe/Warsaw'),
        'transactionDate' => '2026-11-04',
        'paymentDate' => '2026-11-18',
        'paymentType' => 'TRANSFER',
    ], [
        DocumentLine::product(52, 2, '1000.00', 23, 'szt.', 'ST0003'),
        DocumentLine::text('Transport', 1, '50', 8),
    ]);

    expect($log->createdId('transaction'))->toBe(50035);

    Http::assertSent(function (Request $request): bool {
        $body = sentJson($request);

        return $body['type'] === 'INVOICE'
            && $body['mode'] === 'SALE'
            && $body['autoNumber'] === true
            && $body['transactionNettoPrice'] === '2050.00'
            && $body['transactionVatPrice'] === '464.00'
            && $body['transactionBruttoPrice'] === '2514.00'
            && $body['invoiceDate'] === '2026-11-04'
            && $body['transactionEntries'][0] === ['product' => 52, 'productCode' => 'ST0003', 'quantity' => '2.000', 'unit' => 'szt.', 'unitNettoPrice' => '1000.00', 'vatPercent' => '23']
            && $body['transactionEntries'][1]['product'] === 'Transport';
    });
});

it('surfaces the suggested number when a document number already exists', function (): void {
    Http::fake([API . 'transactions' => Http::response(['errorCode' => 'transactionNumberAlreadyExists', 'additionalInfo' => ['suggestedNumber' => '2/8/2012']], 400)]);

    try {
        Firmao::transactions()->createInvoice(['transactionNumber' => '1/8/2012', 'customer' => 50], [DocumentLine::product(52, 1, '1000.00', 0)]);
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->suggestedNumber())->toBe('2/8/2012')
            ->and($exception->isDuplicate())->toBeTrue();
    }

    Http::assertSent(fn(Request $request): bool => ! array_key_exists('autoNumber', sentJson($request)));
});

it('loads the lines of an invoice', function (): void {
    Http::fake([
        API . 'transactions*' => Http::response(loadFixture('transactions')),
        API . 'transactionentries*' => Http::response(loadFixture('transactionentries')),
    ]);

    $invoice = Firmao::invoices()->findWithEntries(50034);

    expect($invoice?->entries)->toHaveCount(2)
        ->and($invoice?->vatSummary())->toHaveCount(2);
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'transactionentries?start=0&limit=500&transaction(eq)=50034'));
});

it('downloads an invoice PDF with the documented report path', function (): void {
    Storage::fake('local');
    Http::fake([API . 'reports/*' => Http::response('%PDF-1.4 test', 200, ['Content-Type' => 'application/pdf'])]);

    $pdf = Firmao::transactions()->pdfFor(Beziworld\Firmao\Data\Transaction::fromArray(record('transactions')));
    $path = $pdf->store(Storage::disk('local'), 'invoices');

    expect($pdf->fileName)->toBe('faktura-2017_9_21_21.pdf')
        ->and($pdf->size())->toBe(13)
        ->and($path)->toBe('invoices/faktura-2017_9_21_21.pdf');
    Storage::disk('local')->assertExists('invoices/faktura-2017_9_21_21.pdf');
    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'reports/invoices/transaction/Faktura/faktura-2017_9_21_21.pdf?original=true&id=50034'
        && hasBasicAuth($request));
});

it('rejects report responses that are not PDF documents', function (): void {
    Http::fake([API . 'reports/*' => Http::response('<html>login</html>', 200, ['Content-Type' => 'text/html'])]);

    Firmao::offers()->pdf(1);
})->throws(PdfNotAvailable::class, 'text/html');

it('downloads offer PDFs from the offer report path', function (): void {
    Http::fake([API . 'reports/*' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf'])]);

    Firmao::offers()->pdf(1, 'Oferta', '1/11/2012/U');

    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'reports/invoices/offer/Oferta/1_11_2012_U.pdf?id=1');
});

it('creates orders and agreements with entries and totals', function (): void {
    Http::fake([API . '*' => Http::response(['changelog' => [['modification' => 'CREATE', 'objectClass' => 'offer', 'objectId' => 2]]], 201)]);

    Firmao::offers()->createOrder(['number' => '1/11/2012/U', 'customer' => 50], [DocumentLine::product(51, 1, '818.85', 22, 'szt.', 'ST0002')]);
    Firmao::agreements()->createAgreement(['number' => 'U/1/2026', 'customerName' => 'Klient detaliczny']);

    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'offers'
        && sentJson($request)['type'] === 'ORDER'
        && sentJson($request)['nettoPrice'] === '818.85'
        && sentJson($request)['vatPrice'] === '180.15'
        && sentJson($request)['bruttoPrice'] === '999.00'
        && count(sentJson($request)['entries']) === 1);
    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'agreements'
        && sentJson($request)['type'] === 'AGREEMENT'
        && ! array_key_exists('entries', sentJson($request)));
});

it('creates warehouse transfers with the source warehouse', function (): void {
    Http::fake([API . 'storagedocs' => Http::response(['changelog' => [['modification' => 'CREATE', 'objectClass' => 'storagedoc', 'objectId' => 1001]]], 201)]);

    $log = Firmao::storageDocs()->transfer(1, 2, ['storageDocNumber' => 'MM/2024/001', 'storagedocDate' => '2024-01-22'], [DocumentLine::product(52, 5, '100.00', 0)]);

    expect($log->createdId())->toBe(1001);
    Http::assertSent(fn(Request $request): bool => sentJson($request)['type'] === 'WAREHOUSE_TRANSFER'
        && sentJson($request)['sourceWarehouse'] === 1
        && sentJson($request)['warehouse'] === 2
        && sentJson($request)['storageDocNettoPrice'] === '500.00');
});

it('starts and stops working time entries with Warsaw offsets', function (): void {
    Http::fake([API . 'timeentries*' => Http::response(loadFixture('changelog-timeentry'), 201)]);

    $log = Firmao::timeEntries()->start(1, CarbonImmutable::parse('2017-09-15 07:30', 'UTC'));
    Firmao::timeEntries()->stop(50007, CarbonImmutable::parse('2017-09-15 09:30', 'UTC'));

    expect($log->createdId())->toBe(50007);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST'
        && sentJson($request) === ['type' => 'TASK', 'user' => 1, 'dateTimeFrom' => '2017-09-15T09:30:00+02:00']);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'PUT'
        && $request->url() === API . 'timeentries/50007'
        && sentJson($request) === ['dateTimeTo' => '2017-09-15T11:30:00+02:00']);
});

it('reads the next number of a numbering series', function (): void {
    Http::fake([API . 'invoicenumbers/next*' => Http::response('"2026/11/001/PRO"', 200)]);

    expect(Firmao::invoiceNumbers()->next('transaction', 'proforma', 'sale', 2))->toBe('2026/11/001/PRO');
    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'invoicenumbers/next?objectClass=transaction&type=proforma&mode=SALE&id=2');
});

it('uploads attachments as multipart form data', function (): void {
    Http::fake([API . 'customers/51/documentsUpload' => Http::response(['changelog' => [['modification' => 'CHANGE', 'objectClass' => 'customer', 'objectId' => 51, 'property' => 'attachmentsCount', 'newValueDisplay' => '1']]], 201)]);

    $log = Firmao::customers()->uploadAttachment(51, 'file contents', 'umowa.pdf', 'Signed agreement');

    expect($log->changesOf('attachmentsCount'))->toHaveCount(1);
    Http::assertSent(fn(Request $request): bool => $request->isMultipart()
        && collect($request->data())->contains(fn(array $part): bool => $part['name'] === 'file' && $part['filename'] === 'umowa.pdf')
        && collect($request->data())->contains(fn(array $part): bool => $part['name'] === 'description' && $part['contents'] === 'Signed agreement'));
});

it('registers attachments and returns the pre-signed upload form', function (): void {
    Http::fake([API . 'products/7/documents/*' => Http::response([
        'changelog' => [],
        'formAttributes' => ['enctype' => 'multipart/form-data', 'method' => 'POST', 'action' => 'https://upload.example.test/'],
        'formFields' => ['acl' => 'private', 'key' => 'files/abc', 'policy' => 'p', 'signature' => 's'],
        'maxFileSize' => 1000,
    ], 201)]);

    $form = Firmao::products()->registerAttachment(7, 'karta katalogowa.pdf', 96450);

    expect($form->action)->toBe('https://upload.example.test/')
        ->and($form->fields['key'])->toBe('files/abc')
        ->and($form->maxFileSize)->toBe(1000);
    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'products/7/documents/karta%20katalogowa.pdf'
        && sentJson($request)['size'] === 96450
        && sentJson($request)['origin'] === 'FILE');
});

it('reaches undocumented resources through the generic accessor', function (): void {
    Http::fake([API . 'users*' => Http::response(['data' => [['id' => 1, 'label' => 'Jacob Smith']], 'totalSize' => 1])]);

    expect(Firmao::resourceOf('users')->first())->toBe(['id' => 1, 'label' => 'Jacob Smith'])
        ->and(Firmao::api('customers'))->toBeInstanceOf(Beziworld\Firmao\Api\CustomersApi::class);
});
