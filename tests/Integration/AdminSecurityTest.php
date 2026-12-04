<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class AdminSecurityTest extends AdminWebTestCase
{
    public function testAdminAreaRequiresAuthentication(): void
    {
        $client = static::createClient();

        foreach (['/admin', '/admin/profile', '/admin/skills', '/admin/projects'] as $path) {
            $client->request('GET', $path);
            self::assertResponseRedirects('http://localhost/login', message: \sprintf('"%s" must redirect to the login page', $path));
        }
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $client = static::createClient();

        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => self::ADMIN_USERNAME,
            '_password' => 'definitely-wrong',
        ]);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('.alert-error');

        // Still locked out
        $client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLoginFailsWithWrongUsername(): void
    {
        $client = static::createClient();

        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => 'not-the-admin',
            '_password' => self::ADMIN_PASSWORD,
        ]);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('.alert-error');
    }

    public function testLoginIsThrottledAfterFiveFailedAttempts(): void
    {
        // Its own documentation-range IP keeps this test's attempts away from
        // the other tests (127.0.0.1); tests/bootstrap.php empties the limiter
        // pool, so earlier runs do not count either.
        $client = static::createClient([], ['REMOTE_ADDR' => '203.0.113.7']);

        $this->failLoginFiveTimes($client);

        // Sixth attempt: even the right password is refused.
        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => self::ADMIN_USERNAME,
            '_password' => self::ADMIN_PASSWORD,
        ]);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Too many failed login attempts');

        $client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testThrottleCountsPerVisitorBehindATrustedProxy(): void
    {
        // Production: every request reaches the app from the reverse proxy's
        // address on the Docker network, the visitor is in X-Forwarded-For.
        // Visitors use ordinary public addresses: private_ranges also trusts
        // the documentation ranges (203.0.113.x and friends).
        $proxy = '172.18.0.2';

        $attacker = static::createClient([], ['REMOTE_ADDR' => $proxy, 'HTTP_X_FORWARDED_FOR' => '93.184.216.10']);
        $this->failLoginFiveTimes($attacker);

        $attacker->request('GET', '/login');
        $attacker->submitForm('Sign in', [
            '_username' => self::ADMIN_USERNAME,
            '_password' => self::ADMIN_PASSWORD,
        ]);
        self::assertResponseRedirects('/login');
        $attacker->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Too many failed login attempts');

        // The admin comes through the same proxy from another address and is
        // not locked out by the attacker's attempts.
        self::ensureKernelShutdown();
        $admin = static::createClient([], ['REMOTE_ADDR' => $proxy, 'HTTP_X_FORWARDED_FOR' => '93.184.216.20']);
        $this->logIn($admin);
        self::assertSelectorTextContains('h1', 'Dashboard');
    }

    public function testForwardedForIsIgnoredFromAnUntrustedAddress(): void
    {
        // A visitor that reaches the app directly from a public address cannot
        // dodge the limit by sending a new X-Forwarded-For with every attempt.
        $client = static::createClient([], ['REMOTE_ADDR' => '93.184.216.99']);

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $client->request('GET', '/login');
            $client->submitForm('Sign in', [
                '_username' => self::ADMIN_USERNAME,
                '_password' => 'wrong-'.$attempt,
            ], 'POST', ['HTTP_X_FORWARDED_FOR' => '93.184.217.'.$attempt]);
            self::assertResponseRedirects('/login');
        }

        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => self::ADMIN_USERNAME,
            '_password' => self::ADMIN_PASSWORD,
        ], 'POST', ['HTTP_X_FORWARDED_FOR' => '93.184.217.200']);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Too many failed login attempts');
    }

    public function testLoginSucceedsWithEnvCredentials(): void
    {
        $client = static::createClient();

        $this->logIn($client);

        self::assertSelectorTextContains('h1', 'Dashboard');
        self::assertSelectorTextContains('.admin-intro', self::ADMIN_USERNAME);
    }

    public function testLogout(): void
    {
        $client = static::createClient();
        $this->logIn($client);

        $client->request('GET', '/logout');
        self::assertResponseRedirects();

        $client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/login');
    }

    private function failLoginFiveTimes(KernelBrowser $client): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $client->request('GET', '/login');
            $client->submitForm('Sign in', [
                '_username' => self::ADMIN_USERNAME,
                '_password' => 'wrong-'.$attempt,
            ]);
            self::assertResponseRedirects('/login');
        }
    }
}
