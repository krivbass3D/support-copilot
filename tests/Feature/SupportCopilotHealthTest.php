<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupportCopilotHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/support-copilot/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_pgvector_extension_is_enabled(): void
    {
        $this->assertTrue(
            DB::table('pg_extension')->where('extname', 'vector')->exists()
        );
    }
}
