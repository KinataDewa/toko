<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicStorageTest extends TestCase
{
    public function test_public_storage_file_is_served(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('produk/test.txt', 'hello-image');

        $response = $this->get('/storage/produk/test.txt');

        $response->assertOk();
        $this->assertSame('hello-image', $response->streamedContent());
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    public function test_missing_public_storage_file_returns_not_found(): void
    {
        Storage::fake('public');

        $this->get('/storage/produk/does-not-exist.webp')->assertNotFound();
    }

    public function test_hidden_files_and_path_traversal_are_blocked(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('.secret', 'nope');

        $this->get('/storage/.secret')->assertNotFound();
        $this->get('/storage/..%2F.env')->assertNotFound();
    }
}
