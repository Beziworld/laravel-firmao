<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Console;

use Beziworld\Firmao\Exceptions\ApiException;
use Beziworld\Firmao\Exceptions\FirmaoException;
use Beziworld\Firmao\FirmaoManager;
use Illuminate\Console\Command;

/**
 * Verifies the organization identifier and the API credentials of one or every connection.
 */
final class CheckCommand extends Command
{
    /** @var string */
    protected $signature = 'firmao:check
        {connection? : Connection name; the default connection when omitted}
        {--all : Check every configured connection}';

    /**
     * "firmao:ping" is the name shared with the other beziworld API clients.
     *
     * @var array<string>
     */
    protected $aliases = ['firmao:ping'];

    /** @var string */
    protected $description = 'Check the Firmao API connection and credentials';

    public function handle(FirmaoManager $firmao): int
    {
        $argument = $this->argument('connection');
        $names = $this->option('all') === true
            ? $firmao->connectionNames()
            : [is_string($argument) && $argument !== '' ? $argument : $firmao->getDefaultConnection()];
        $failed = false;

        foreach ($names as $name) {
            try {
                $client = $firmao->connection($name);
                $page = $client->ping();
                $total = $page->total();

                $this->info(sprintf(
                    '%s: OK (%s, organization "%s", %s customers).',
                    $name,
                    $client->config()->apiUrl(),
                    $client->config()->organization,
                    $total !== null ? (string) $total : 'unknown number of',
                ));
            } catch (ApiException $exception) {
                $failed = true;
                $hint = match (true) {
                    $exception->isAuthenticationError() => ' Check FIRMAO_LOGIN and FIRMAO_PASSWORD and that the API is enabled in Firma > Ustawienia > API.',
                    $exception->httpStatus() === 404 => ' Check FIRMAO_ORGANIZATION (the identifier after https://system.firmao.pl/).',
                    default => '',
                };
                $this->error(sprintf('%s: %s%s', $name, $exception->getMessage(), $hint));
            } catch (FirmaoException $exception) {
                $failed = true;
                $this->error(sprintf('%s: %s', $name, $exception->getMessage()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
