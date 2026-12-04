<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Sentry\Options;
use Sentry\State\HubInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Error reporting (GlitchTip via the Sentry SDK) is switched by SENTRY_DSN alone.
 */
final class ErrorReportingTest extends KernelTestCase
{
    private const string DSN = 'https://publickey@errors.example.com/7';

    protected function tearDown(): void
    {
        unset($_SERVER['SENTRY_DSN'], $_ENV['SENTRY_DSN']);
        parent::tearDown();
    }

    public function testStaysInertWithoutDsn(): void
    {
        unset($_SERVER['SENTRY_DSN'], $_ENV['SENTRY_DSN']);

        self::assertNull($this->bootedClientDsn(), 'no SENTRY_DSN: nothing may be sent');
    }

    public function testStaysInertWithEmptyDsn(): void
    {
        $_SERVER['SENTRY_DSN'] = $_ENV['SENTRY_DSN'] = '';

        self::assertNull($this->bootedClientDsn(), 'empty SENTRY_DSN (the committed default): nothing may be sent');
    }

    public function testReportsToTheConfiguredDsn(): void
    {
        $_SERVER['SENTRY_DSN'] = $_ENV['SENTRY_DSN'] = self::DSN;

        // Read the client options only: building the client with a DSN would
        // register Sentry's global error handlers for the rest of the test run.
        self::bootKernel();
        $options = static::getContainer()->get('sentry.client.options');

        self::assertInstanceOf(Options::class, $options);
        self::assertSame(self::DSN, (string) $options->getDsn());
    }

    public function testEventsCarryTheKernelEnvironment(): void
    {
        self::bootKernel();
        $client = static::getContainer()->get(HubInterface::class)->getClient();

        self::assertNotNull($client);
        self::assertSame('test', $client->getOptions()->getEnvironment());
    }

    private function bootedClientDsn(): ?string
    {
        self::bootKernel();
        $client = static::getContainer()->get(HubInterface::class)->getClient();
        self::assertNotNull($client);

        $dsn = $client->getOptions()->getDsn();

        return null === $dsn ? null : (string) $dsn;
    }
}
