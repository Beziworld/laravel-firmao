# Laravel Firmao

[![tests](https://github.com/beziworld/laravel-firmao/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-firmao/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-firmao.svg)](https://packagist.org/packages/beziworld/laravel-firmao)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-firmao.svg)](LICENSE.md)

Klient REST API systemu CRM/ERP [Firmao](https://firmao.pl) dla Laravela (`https://system.firmao.pl/{organizacja}/svc/v1`):

- wszystkie zasoby z oficjalnej dokumentacji API: kontrahenci, osoby kontaktowe, grupy kontrahentów, produkty i usługi,
  dokumenty sprzedaży i zakupu (faktury, paragony, pro formy, korekty), pozycje dokumentów, oferty, zamówienia, umowy,
  dokumenty magazynowe (PZ, WZ, PW, RW, MM), zadania, projekty, notatki handlowe, szanse sprzedaży, czasy pracy, pliki,
  maile i serie numeracyjne
- typowane, niemutowalne obiekty danych: kontrahent z NIP-em, REGON-em, adresami i osobami kontaktowymi, produkt z ceną
  zakupu, grupami cen sprzedaży i stanem per magazyn, faktura i oferta z pozycjami i zestawieniem VAT; kwoty jako
  stringi dziesiętne, daty w strefie `Europe/Warsaw`
- leniwe przechodzenie po wszystkich stronach (`start` i `limit`, również przy `totalSize: -1`), budowniczy filtrów
  w udokumentowanej składni `pole(operator)=wartość` i płynne zapytania
- tworzenie dokumentów z pozycji z dokładnym wyliczeniem netto, VAT i brutto, automatyczna numeracja i kolejny wolny numer
- PDF-y faktur, ofert, zamówień i umów z szablonów wydruku
- załączniki, oznaczanie jako usunięte (`deleted: true`) i trwałe usuwanie tam, gdzie wymaga tego API
- wiele organizacji Firmao (nazwane połączenia i dane dostępowe per tenant w czasie działania)
- błędy Firmao jako typowane wyjątki (duplikaty z id istniejącego rekordu, sugerowany numer dokumentu, odrzucone dane
  logowania, nieznana organizacja); odczyty ponawiane przy 5xx, błędach połączenia i HTTP 429, zapisy nigdy
- ograniczanie tempa po stronie klienta do udokumentowanych 60 żądań na minutę, wspólne przez cache
- śledzenie zmian po dacie modyfikacji ze zdarzeniami Laravela, `firmao:sync` dla harmonogramu i `firmao:check`
- ogólne `request()` i `resourceOf()` do wszystkiego innego

Wszystkie żądania idą przez klienta HTTP Laravela, więc wszystko działa z `Http::fake()`.

[English documentation](README.md)

## Dlaczego ten pakiet

W chwili pisania Packagist zawiera jeden pakiet dla Firmao, `b44x/firmao-php`, którego repozytorium ma tylko README
i `composer.json` (bez kodu, wydań i pobrań). Firmao publikuje API jako PDF i [README na GitHubie](https://github.com/FirmaoCRM/API)
z przykładami cURL. Ten pakiet to kompletna, przetestowana integracja dla Laravela oparta na tej dokumentacji
i na doświadczeniach z produkcyjnej integracji z Firmao.

## Instalacja

```bash
composer require beziworld/laravel-firmao
php artisan vendor:publish --tag=firmao-config   # opcjonalnie
```

Włącz API w Firmao w **Firma > Ustawienia > API**, skopiuj login API i wygeneruj hasło:

```dotenv
FIRMAO_ORGANIZATION=acme          # https://system.firmao.pl/acme/... (pełny adres też zadziała)
FIRMAO_LOGIN=login-api@acme.pl
FIRMAO_PASSWORD=wygenerowane-haslo
```

Żądania używają uwierzytelniania HTTP Basic. Pozostałe ustawienia: `FIRMAO_TIMEOUT` (30 s), `FIRMAO_CONNECT_TIMEOUT`
(10 s), `FIRMAO_RETRIES` (2, tylko odczyty), `FIRMAO_RETRY_DELAY` (1000 ms, podwajane przy każdej próbie),
`FIRMAO_MAX_RETRY_WAIT` (60 s), `FIRMAO_THROTTLE` (60 żądań na minutę; 0 wyłącza), `FIRMAO_PAGE_SIZE` (500),
`FIRMAO_DATA_FORMAT` (`MEDIUM`) i `FIRMAO_TIMEZONE` (`Europe/Warsaw`).

Sprawdzenie konfiguracji:

```bash
php artisan firmao:check          # lub --all dla wszystkich połączeń
```

## Odczyt danych

```php
use Beziworld\Firmao\Facades\Firmao;

$customer = Firmao::customers()->find(51);                 // Customer|null
$customer = Firmao::customers()->findByNip('729-107-78-43');
$customer->nip;                                            // "7291077843"
$customer->officeAddress?->city;                           // "Pruszków"
$customer->customerType?->key;                             // "PARTNER"
$customer->customFields;                                   // ['custom5' => 'VIP']

// Jedna strona
$page = Firmao::products()->page(['start' => 0, 'limit' => 100, 'sort' => 'name', 'dir' => 'ASC']);
$page->items; $page->total(); $page->hasMore();

// Wszystkie rekordy, strona po stronie w trakcie iteracji (LazyCollection)
foreach (Firmao::products()->lazy() as $product) {
    $product->code;                         // productCode
    $product->salePrice('A')?->grossPrice;  // "61.50"
    $product->purchasePrice?->netPrice;     // "21.12"
    $product->stock;                        // "32.000" (wszystkie magazyny)
    $product->availableStock();             // stan minus rezerwacje
    $product->stockIn(2);                   // jeden magazyn
}

// Filtry: pole(operator)=wartość
$tasks = Firmao::tasks()
    ->where('name', 'contains', 'wdrożenie')
    ->where('priority', '>=', 200)
    ->whereIn('id', [15, 16, 17])
    ->orderByDesc('lastUpdateDate')
    ->get();

Firmao::customers()->query()->whereCustomField(5, 'eq', 'VIP')->lazy();
Firmao::transactions()->query()->modifiedSince(now()->subDay())->lazy();
```

Operatory: `contains`, `notContains`, `eq`, `ne`, `in`, `notin`, `gt`, `ngt`, `ge`, `nge`, `lt`, `nlt`, `le`, `nle`
(także `=`, `!=`, `>`, `>=`, `<`, `<=`). Listy są łączone średnikami. Firmao zaznacza, że nie każde pole obsługuje
każdy operator. Daty są wysyłane jako data i czas UTC w ISO 8601 (`2026-03-05T10:10:16Z`), w formacie, w jakim Firmao
je zwraca. `Beziworld\Firmao\Support\Query` buduje te same parametry poza zasobem.

Produkty można dopasować do katalogu sklepu przez `findByCode()`, `findByEan()` lub `findBySku()` (najpierw kod, potem
EAN). Ujemny stan Firmao zgłasza jako przekroczenie (`$product->overrun`).

## Kontrahenci i osoby kontaktowe

```php
$log = Firmao::customers()->create([
    'name' => 'KOMP-SERVICE Jan Kowalski',
    'label' => 'KOMP-SERVICE',
    'nipNumber' => '7291077843',
    'customerType' => 'PARTNER',
    'emails' => ['biuro@example.com'],
    'phones' => ['223457426'],
    'officeAddress' => ['street' => 'Stefana Batorego 3/4', 'postCode' => '05-800', 'city' => 'Pruszków', 'country' => 'Polska'],
    'customFields' => ['custom5' => 'VIP'],
]);

$id = $log->createdId();     // Firmao odpowiada dziennikiem zmian, a nie obiektem
$customer = Firmao::customers()->withContacts(Firmao::customers()->findOrFail($id));

Firmao::contacts()->create(['firstName' => 'Marzena', 'lastName' => 'Wojciechowska', 'customer' => $id]);
Firmao::customers()->update($id, ['name' => 'KOMP-SERVICE Sp. z o.o.']);
Firmao::customers()->markDeleted($id);   // "deleted": true, przywrócenie przez restore()
```

Zagnieżdżone tablice są wysyłane jako klucze z kropką, których oczekuje Firmao (`officeAddress.city`,
`customFields.custom5`); daty są formatowane automatycznie (pola dat kalendarzowych, np. `invoiceDate`, jako `Y-m-d`,
pozostałe daty z czasem z przesunięciem warszawskim). Firmao zaleca zmianę jednego pola na jedno żądanie aktualizacji.

Drugi kontrahent z tym samym NIP-em jest odrzucany z HTTP 409; `ApiException::duplicateIds()` zwraca id istniejącego.
Do walidacji NIP-u przed wysłaniem możesz użyć [beziworld/laravel-polish-validation](https://github.com/beziworld/laravel-polish-validation)
(opcjonalnie, pakiet go nie wymaga).

## Faktury i inne dokumenty

```php
use Beziworld\Firmao\Data\DocumentLine;

$log = Firmao::invoices()->createInvoice([
    'customer' => 50,
    'invoiceDate' => '2026-11-04',
    'transactionDate' => '2026-11-04',
    'paymentDate' => '2026-11-18',
    'paymentType' => 'TRANSFER',
], [
    DocumentLine::product(52, 2, '1000.00', 23, 'szt.', 'ST0003'),
    DocumentLine::text('Transport', 1, '50.00', 8),   // pozycja tekstowa, bez powiązania z produktem
]);
// sumy: netto 2050.00, VAT 464.00, brutto 2514.00; numeracja po stronie Firmao, chyba że podasz transactionNumber

$invoice = Firmao::invoices()->findWithEntries($log->createdId('transaction'));
$invoice->grossTotal;      // "2514.00"
$invoice->vatSummary();    // lista VatRateTotal (stawka, netto, VAT, brutto)

$pdf = Firmao::invoices()->pdfFor($invoice);          // ostatnio użyty szablon, oryginał
$pdf->store(Storage::disk('local'), 'faktury');
Firmao::invoices()->pdf($invoice->id, 'Faktura', 'FV-1-2026');

Firmao::invoiceNumbers()->next('transaction', 'proforma', 'SALE', seriesId: 2);
Firmao::invoices()->forCustomer(50);                   // LazyCollection, od najnowszych
```

`createDocument()` tworzy paragony, pro formy i inne typy; korekty zgodnie z udokumentowanym kształtem (dwie pozycje
na każdą korygowaną) przez `create()`. Istniejący numer jest odrzucany; `ApiException::suggestedNumber()` zawiera
kolejny wolny.

Pozycje do istniejącego dokumentu dodaje `Firmao::transactionEntries()->addTo('transaction', $id, $line, ['entryDate' => '2026-11-04'])`,
a usuwa `destroy($entryId)`.

## Oferty, zamówienia i umowy

```php
Firmao::offers()->createOffer(['number' => 'OF/1/2026', 'customer' => 50, 'offerDate' => '2026-11-04'], $lines);
Firmao::offers()->createOrder(['number' => 'ZAM/1/2026', 'customer' => 50], $lines);
Firmao::agreements()->createAgreement(['number' => 'U/1/2026', 'customer' => 50], $lines);

Firmao::offers()->setStatus($id, 'ACCEPTED');   // NEW, SENT, DURING_NEGOTIATIONS, ACCEPTED, REJECTED, EXECUTED
Firmao::offers()->pdf($id, 'Oferta');
Firmao::offers()->orders()->each(fn ($order) => ...);
```

## Dokumenty magazynowe

```php
use Beziworld\Firmao\Api\StorageDocsApi;

Firmao::storageDocs()->createDocument(StorageDocsApi::OUTSIDE_RELEASE, [
    'storageDocNumber' => 'WZ/2026/001',
    'storagedocDate' => '2026-11-04',
    'warehouse' => 1,
    'customer' => 50,
], [DocumentLine::product(52, 10, '100.00', 23)]);

Firmao::storageDocs()->transfer(fromWarehouse: 1, toWarehouse: 2, attributes: ['storageDocNumber' => 'MM/2026/001'], lines: $lines);
Firmao::products()->setStock(50001, 50);   // wymaga ustawienia "Bezpośrednia modyfikacja stanów magazynowych"
```

## Zadania, projekty, CRM i czas pracy

```php
Firmao::tasks()->create(['name' => 'Wdrożenie', 'taskType' => 'PROJECT', 'priority' => 300, 'responsibleUsers' => [['id' => 2]], 'status' => 'WAITING']);
Firmao::tasks()->forProject(15);
Firmao::projects()->create(['name' => 'Projekt', 'managers' => [['id' => 10]], 'startDate' => now()]);
Firmao::salesNotes()->create(['description' => 'Spotkanie', 'type' => 'MEETING', 'customer' => 51, 'date' => now()]);
Firmao::salesOpportunities()->create(['label' => 'Nowy klient', 'currency' => 'PLN', 'customer' => 1, 'salesOpportunityValue' => 11111]);
Firmao::salesOpportunities()->moveToStage($id, '3');

$timer = Firmao::timeEntries()->start(userId: 1, from: now());
Firmao::timeEntries()->stop($timer->createdId(), now());

Firmao::mails()->query()->where('box', 'eq', 'INBOX')->orderByDesc('sentDate')->get();
Firmao::documents()->forObject('customer', 51);
Firmao::customers()->uploadAttachment(51, $contents, 'umowa.pdf', 'Podpisana umowa');
```

## Wiele organizacji

```php
// config/firmao.php
'connections' => [
    'default' => ['organization' => env('FIRMAO_ORGANIZATION'), 'login' => env('FIRMAO_LOGIN'), 'password' => env('FIRMAO_PASSWORD')],
    'second'  => ['organization' => 'beta', 'login' => '...', 'password' => '...'],
],

Firmao::connection('second')->customers()->lazy();

// Dane dostępowe zapisane per tenant
Firmao::using(['organization' => $tenant->firmao_org, 'login' => $tenant->firmao_login, 'password' => $tenant->firmao_password])
    ->invoices()->find(123);
```

## Wszystko inne

```php
Firmao::request('GET', 'customers', ['limit' => 1]);       // zdekodowany JSON
Firmao::request('DELETE', 'transactionentries/50081');
Firmao::resourceOf('jakiszasob')->lazy();                  // wiersze jako tablice
```

## Synchronizacja zmian

Firmao nie ma webhooków. `ChangeSynchronizer` odpytuje każdy zasób o rekordy, których `lastUpdateDate` nie jest starsza
niż zapisany kursor (minus 5 minut zakładki), i dla każdego wysyła zdarzenie `RecordChanged` (typowany obiekt
w `$event->record`, surowy wiersz w `$event->raw`), a na końcu `SyncCompleted`; błąd wysyła `SyncFailed` i zostawia
kursor bez zmian. Dostarczenie jest „co najmniej raz”, więc zapisuj przez upsert po id.

```php
// routes/console.php
Schedule::command('firmao:sync')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('firmao:sync products --connection=second')->hourly();

// listener
Event::listen(function (\Beziworld\Firmao\Events\RecordChanged $event) {
    if ($event->resource === 'products') {
        Product::updateOrCreate(['firmao_id' => $event->id], ['stock' => $event->record->stock]);
    }
});
```

Zasoby, zakładkę, początkowe okno i magazyn cache ustawisz w `firmao.sync`; własna implementacja
`Beziworld\Firmao\Sync\SyncStateStore` pozwala trzymać kursory w bazie. `php artisan firmao:sync customers --reset --since=2026-01-01`
odtwarza zmiany.

## Limity

Firmao przyjmuje 60 żądań na minutę i 5 równoczesnych żądań na organizację; powyżej odpowiada HTTP 429. Maksymalny
`limit` strony zależy od planu (SIMPLE 1 000, STANDARD 2 000, ENTERPRISE 10 000, SUPREME 20 000, PROFESSIONAL 50 000
w godzinach 7:00 do 17:00, w nocy czterokrotnie więcej). Ustaw `FIRMAO_PAGE_SIZE` w granicach swojego planu.

## Błędy

| Wyjątek | Kiedy |
| --- | --- |
| `Exceptions\ApiException` | Odpowiedź z błędem: `httpStatus()`, `errorCode()`, `field()`, `rejectedValue()`, `additionalInfo()`, `body()`; pomocnicze `isAuthenticationError()` (401, `userNotFound`), `isNotFound()` (404, `entityNotFoundForId`), `isDuplicate()` (`duplicateValueFoundException`, `transactionNumberAlreadyExists`), `isConflict()` (409), `isRetryable()`, `duplicateIds()`, `suggestedNumber()`. Także błędy połączenia (`isTransportError()`) i nieczytelne odpowiedzi |
| `Exceptions\RateLimitExceeded` | HTTP 429 po ponowieniach odczytu albo przy pierwszym zapisie; `retryAfter()` |
| `Exceptions\RecordNotFound` | `findOrFail()` niczego nie znalazło |
| `Exceptions\PdfNotAvailable` | Żądanie raportu nie zwróciło PDF-a (błędne id lub nazwa szablonu) |
| `Exceptions\InvalidConfiguration` | Brak organizacji, loginu lub hasła, nieznane połączenie |

Wszystkie dziedziczą po `Exceptions\FirmaoException`. Przy nieznanym identyfikatorze organizacji Firmao zwraca stronę
HTML 404; komunikat wyjątku to wyjaśnia.

## Testy w aplikacji

`Firmao::fake()` podmienia odpowiedzi Firmao na przygotowane, więc w testach działa prawdziwy klient, przygotowanie
danych i obiekty danych, bez połączenia z siecią. Odpowiedź dostaje każda organizacja na każdym skonfigurowanym hoście
Firmao: `customers` zwraca jednego kontrahenta, inne listy pustą stronę, tworzenie dziennik zmian z wpisem `CREATE`
(id `1001`), aktualizacja wpis `CHANGE`, a raporty mały plik PDF. Asercje widzą tylko zapytania wysłane do API Firmao.

```php
use Beziworld\Firmao\Facades\Firmao;

Firmao::fake();
Firmao::fake(['products*' => ['data' => [['id' => 5, 'name' => 'Kabel']], 'totalSize' => 1]]);  // nadpisanie dowolnej ścieżki pod /svc/v1/

Firmao::assertInvoiceCreated(fn (array $body) => $body['customer'] === 7001);
Firmao::assertCreated('customers', fn (array $body) => $body['nipNumber'] === '1060000062');
Firmao::assertSentCount(2);
Firmao::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** odczyty (GET) są ponawiane po błędach połączenia, HTTP 429 i 5xx z rosnącym opóźnieniem albo zgodnie
  z nagłówkiem `Retry-After`, najwyżej `FIRMAO_MAX_RETRY_WAIT` sekund (`FIRMAO_RETRY_ATTEMPTS=3` prób łącznie,
  `FIRMAO_RETRY_SLEEP=1000` ms, `1` wyłącza). Zapisy (POST, PUT, DELETE, wysyłka plików) tworzą lub zmieniają rekordy
  bez klucza idempotencji, więc nigdy nie są ponawiane. Dotychczasowe zmienne `FIRMAO_RETRIES` i `FIRMAO_RETRY_DELAY`
  oraz klucze `retries` / `retry_delay` nadal działają.
- **Limit zapytań:** `FIRMAO_THROTTLE` (60 zapytań na minutę) utrzymuje wszystkie procesy w limicie Firmao.
- **Logi:** `FIRMAO_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego zapytania.
  Treść, nagłówki, dane dostępowe oraz filtry po e-mailu, telefonie, NIP-ie lub PESEL-u nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan firmao:ping` (alias `firmao:check`, `--all` dla wszystkich połączeń)
  weryfikuje organizację i dane dostępowe odczytem jednego kontrahenta.
- **About:** `php artisan about` pokazuje domyślne połączenie, liczbę połączeń, obecność danych dostępowych domyślnego
  połączenia, limit zapytań i kanał logów.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Zgłoszenia: [GitHub issues](https://github.com/beziworld/laravel-firmao/issues)

Potrzebujesz integracji? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Zobacz [LICENSE.md](LICENSE.md). Pakiet nie jest powiązany z Firmao.
