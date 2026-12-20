<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The page is a single page app built into public/index.html. These tests cover
 * the handover between Laravel and React, and that the API keeps answering JSON.
 */
class PageTest extends TestCase
{
    private const SHELL = '<!doctype html><html><head><title>Invoice Extractor</title></head><body><div id="root"></div></body></html>';

    private ?string $originalIndex = null;

    private bool $hadIndex = false;

    protected function setUp(): void
    {
        parent::setUp();

        $path = public_path('index.html');
        $this->hadIndex = is_file($path);
        $this->originalIndex = $this->hadIndex ? (string) file_get_contents($path) : null;
    }

    protected function tearDown(): void
    {
        $path = public_path('index.html');

        if ($this->hadIndex && $this->originalIndex !== null) {
            file_put_contents($path, $this->originalIndex);
        } elseif (! $this->hadIndex && is_file($path)) {
            unlink($path);
        }

        parent::tearDown();
    }

    public function test_it_serves_the_page_shell(): void
    {
        file_put_contents(public_path('index.html'), self::SHELL);

        $this->get('/')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_it_explains_how_to_build_the_page_when_the_build_is_missing(): void
    {
        $path = public_path('index.html');

        if (is_file($path)) {
            unlink($path);
        }

        $this->get('/')
            ->assertStatus(503)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'npm --prefix frontend run build'));
    }

    public function test_the_api_is_not_swallowed_by_the_page(): void
    {
        file_put_contents(public_path('index.html'), self::SHELL);

        $this->getJson('/api/does-not-exist')->assertNotFound();
        $this->get('/up')->assertOk();
    }
}
