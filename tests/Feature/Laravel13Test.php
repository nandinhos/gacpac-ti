<?php

namespace Tests\Feature;

use DOMDocument;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Runner\Version;
use Tests\TestCase;

class Laravel13Test extends TestCase
{
    public function test_application_runs_on_laravel_13(): void
    {
        $this->assertStringStartsWith('13.', $this->app->version());
    }

    public function test_sanctum_uses_the_new_request_forgery_middleware(): void
    {
        $this->assertSame(PreventRequestForgery::class, config('sanctum.middleware.validate_csrf_token'));
    }

    public function test_session_cache_and_cookie_names_are_the_same_as_before(): void
    {
        $slug = Str::slug((string) env('APP_NAME', 'laravel'));

        $this->assertSame(env('SESSION_COOKIE', "{$slug}-session"), config('session.cookie'));
        $this->assertSame(env('CACHE_PREFIX', "{$slug}-cache-"), config('cache.prefix'));
        $this->assertSame(env('REDIS_PREFIX', "{$slug}-database-"), config('database.redis.options.prefix'));
        $this->assertSame('php', config('session.serialization'));
    }

    public function test_phpunit_xml_follows_the_phpunit_12_schema(): void
    {
        $this->assertStringStartsWith('12.', Version::id());

        $xml = new DOMDocument;
        $xml->load(base_path('phpunit.xml'));

        $this->assertTrue($xml->schemaValidate(base_path('vendor/phpunit/phpunit/phpunit.xsd')));
        $this->assertSame('pgsql', DB::connection()->getDriverName());
    }

    public function test_project_documents_do_not_name_an_older_laravel(): void
    {
        foreach (['README.md', 'CLAUDE.md'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/Laravel (?!13\b)\d+/', file_get_contents(base_path($file)), $file);
        }
    }
}
