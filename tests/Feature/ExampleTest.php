<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_root_url_redirects_to_the_storefront(): void
    {
        // The test client sends "Accept-Language: en-us" by default.
        $response = $this->get('/', ['Accept-Language' => 'de-DE']);

        $response->assertRedirect('/de');
    }
}
