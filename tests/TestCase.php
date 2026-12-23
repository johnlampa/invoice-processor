<?php

namespace Tests;

use App\Models\Lead;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'leads.intake_token' => 'test-token',
            'leads.ai.enabled' => false,
            'leads.crm.driver' => 'sandbox',
            'leads.replies.driver' => 'mail',
        ]);
    }

    /** @param array<string, mixed> $overrides */
    protected function submitLead(array $overrides = [], string $key = 'key-1'): TestResponse
    {
        return $this->withToken('test-token')->postJson('/api/leads', [
            'source' => 'website',
            'name' => 'Sam Carter',
            'email' => 'sam@example.com',
            'phone' => '(512) 555-0142',
            'message' => 'Looking for a 2 bedroom apartment in Austin next month, budget $1,800.',
            ...$overrides,
        ], ['Idempotency-Key' => $key]);
    }

    protected function onlyLead(): Lead
    {
        return Lead::sole();
    }
}
