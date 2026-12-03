<?php

declare(strict_types=1);

namespace App\Tests\Integration;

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
        // A random documentation-range IP per run keeps this test's attempts
        // away from the other tests (127.0.0.1) and from earlier runs, since
        // the limiter state lives in the filesystem cache for 15 minutes.
        $client = static::createClient([], ['REMOTE_ADDR' => \sprintf('203.0.113.%d', random_int(1, 254))]);

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $client->request('GET', '/login');
            $client->submitForm('Sign in', [
                '_username' => self::ADMIN_USERNAME,
                '_password' => 'wrong-'.$attempt,
            ]);
            self::assertResponseRedirects('/login');
        }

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
}
