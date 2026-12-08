<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Every connection is one Firmao organization. "organization" is the
    | identifier visible in the browser address after logging in
    | (https://system.firmao.pl/{organization}/...); a full URL is accepted
    | too. The API login and password are generated in Firmao under
    | Firma > Ustawienia > API and are sent with HTTP Basic authentication.
    |
    | Use Firmao::connection('name') for another organization and
    | Firmao::using([...]) for credentials stored at runtime, for example per
    | tenant. Options outside "connections" are shared by every connection
    | and can be overridden in a connection.
    |
    */

    'default' => env('FIRMAO_CONNECTION', 'default'),

    'connections' => [

        'default' => [
            'organization' => env('FIRMAO_ORGANIZATION'),
            'login' => env('FIRMAO_LOGIN'),
            'password' => env('FIRMAO_PASSWORD'),
        ],

        // 'second-company' => [
        //     'organization' => env('FIRMAO_SECOND_ORGANIZATION'),
        //     'login' => env('FIRMAO_SECOND_LOGIN'),
        //     'password' => env('FIRMAO_SECOND_PASSWORD'),
        // ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Transport
    |--------------------------------------------------------------------------
    |
    | Read requests (GET) are tried up to "retry.attempts" times in total on
    | connection errors, HTTP 5xx and HTTP 429, waiting "retry.sleep"
    | milliseconds (doubled on every attempt) or the Retry-After header,
    | capped at "max_retry_wait" seconds; 1 disables retrying. Write requests
    | create or change records without an idempotency key and are never
    | retried. The former "retries" (retries after the first attempt) and
    | "retry_delay" keys and their FIRMAO_RETRIES and FIRMAO_RETRY_DELAY
    | variables are still honoured.
    |
    | Set "log.channel" to record the method, URL, status and duration of
    | every request. Bodies, headers, credentials and personal filters
    | (e-mail, phone, NIP, PESEL) are never logged.
    |
    | Firmao accepts at most 60 requests per minute and 5 concurrent
    | requests per organization. "throttle" keeps a sliding window of the
    | given number of requests per minute in the cache, shared by every
    | process using the same cache store; null or 0 disables it.
    |
    | "page_size" is the "limit" used by lazy iteration. The maximum value
    | depends on the Firmao plan (SIMPLE 1 000, STANDARD 2 000, ENTERPRISE
    | 10 000, SUPREME 20 000, PROFESSIONAL 50 000 during the day; four times
    | more between 17:00 and 6:00). "data_format" is sent as the dataFormat
    | query parameter of every read (MEDIUM in the documentation).
    | "timezone" is used for the dates returned by the package.
    |
    */

    'base_url' => env('FIRMAO_BASE_URL', 'https://system.firmao.pl'),

    'timeout' => (int) env('FIRMAO_TIMEOUT', 30),

    'connect_timeout' => (int) env('FIRMAO_CONNECT_TIMEOUT', 10),

    'retry' => [
        'attempts' => (int) env('FIRMAO_RETRY_ATTEMPTS', (int) env('FIRMAO_RETRIES', 2) + 1),
        'sleep' => (int) env('FIRMAO_RETRY_SLEEP', env('FIRMAO_RETRY_DELAY', 1000)),
    ],

    'log' => [
        'channel' => env('FIRMAO_LOG_CHANNEL'),
    ],

    'max_retry_wait' => (int) env('FIRMAO_MAX_RETRY_WAIT', 60),

    'throttle' => env('FIRMAO_THROTTLE', 60),

    'throttle_cache_store' => env('FIRMAO_THROTTLE_CACHE_STORE'),

    'page_size' => (int) env('FIRMAO_PAGE_SIZE', 500),

    'data_format' => env('FIRMAO_DATA_FORMAT', 'MEDIUM'),

    'timezone' => env('FIRMAO_TIMEZONE', 'Europe/Warsaw'),

    /*
    |--------------------------------------------------------------------------
    | Change synchronisation
    |--------------------------------------------------------------------------
    |
    | Used by ChangeSynchronizer and "php artisan firmao:sync". Each run reads
    | the records whose lastUpdateDate is not older than the stored cursor
    | minus "overlap_minutes" and dispatches a RecordChanged event for each
    | of them. The first run looks back "initial_days" days. Cursors and run
    | locks live in "cache_store" (null: the default cache store); bind your
    | own Beziworld\Firmao\Sync\SyncStateStore to keep cursors elsewhere.
    |
    */

    'sync' => [
        'resources' => ['customers', 'contacts', 'products', 'transactions', 'offers', 'tasks', 'salesopportunities'],
        'overlap_minutes' => (int) env('FIRMAO_SYNC_OVERLAP_MINUTES', 5),
        'initial_days' => (int) env('FIRMAO_SYNC_INITIAL_DAYS', 1),
        'cache_store' => env('FIRMAO_SYNC_CACHE_STORE'),
        'lock_seconds' => (int) env('FIRMAO_SYNC_LOCK_SECONDS', 3600),
    ],

];
