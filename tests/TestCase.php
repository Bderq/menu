<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * Guard against any test accidentally calling a real external API
     * (Telegram, Gemini, Spotify — all via the Http facade). A test that
     * really needs one must Http::fake() it explicitly. Found the hard way:
     * without this, a test dispatching ProcessGuestMessage with
     * QUEUE_CONNECTION=sync (phpunit.xml doesn't override the real
     * TELEGRAM_BOT_TOKEN/GEMINI_API_KEY, only DB/queue) sent real messages
     * to the live Telegram group across several test runs this session.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * Guard against running the suite (and RefreshDatabase's migrate:fresh) on a real database.
     * A cached config (bootstrap/cache/config.php) overrides phpunit.xml's test database settings.
     */
    protected function setUpTraits(): array
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($database !== ':memory:' && ! str_ends_with($database, '_test')) {
            throw new \RuntimeException(sprintf(
                'Refusing to run tests against database "%s" (APP_ENV=%s): only ":memory:" or a "*_test" database is allowed. Cached config? Run with APP_CONFIG_CACHE pointed at a non-existent file.',
                $database,
                config('app.env'),
            ));
        }

        return parent::setUpTraits();
    }
}
