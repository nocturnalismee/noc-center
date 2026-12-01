<?php

namespace Tests\Feature\Servers;

use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpectedStoppedServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_expected_stopped_services_are_stored_as_an_array(): void
    {
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
            'expected_stopped_services' => ['mailman', 'exim'],
        ]);

        $this->assertSame(['mailman', 'exim'], $server->fresh()->expected_stopped_services);
    }

    public function test_expected_stopped_services_default_to_null(): void
    {
        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
        ]);

        $this->assertNull($server->fresh()->expected_stopped_services);
    }
}
