<?php

namespace Tests\Feature\Servers;

use App\Livewire\Servers\Edit;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    public function test_edit_normalizes_and_saves_expected_stopped_services(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->assertSet('expected_stopped_services', '')
            ->set('expected_stopped_services', ' Mailman, php-fpm, mailman ')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('expected_stopped_services', 'mailman, php-fpm');

        $this->assertSame(
            ['mailman', 'php-fpm'],
            $server->fresh()->expected_stopped_services,
        );
    }

    public function test_edit_rejects_an_invalid_service_name(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->set('expected_stopped_services', 'mailman, bad service')
            ->call('save')
            ->assertHasErrors('expected_stopped_services')
            ->assertSee('Use only letters, numbers, hyphens, and underscores in service names.');

        $this->assertNull($server->fresh()->expected_stopped_services);
    }

    public function test_edit_can_clear_expected_stopped_services(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
            'expected_stopped_services' => ['mailman'],
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->set('expected_stopped_services', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('expected_stopped_services', '');

        $this->assertSame([], $server->fresh()->expected_stopped_services);
    }

    public function test_edit_reports_every_invalid_service_name(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->set('expected_stopped_services', 'bad service, '.str_repeat('a', 65))
            ->call('save')
            ->assertHasErrors('expected_stopped_services')
            ->assertSee('Use only letters, numbers, hyphens, and underscores in service names.')
            ->assertSee('Each service name must be 64 characters or fewer.');

        $this->assertNull($server->fresh()->expected_stopped_services);
    }

    public function test_edit_shows_the_stored_list(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
            'expected_stopped_services' => ['exim', 'mailman'],
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->assertSee('Expected stopped services')
            ->assertSet('expected_stopped_services', 'exim, mailman')
            ->set('name', 'mail-02')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['exim', 'mailman'], $server->fresh()->expected_stopped_services);
    }

    public function test_edit_rejects_more_than_fifty_expected_stopped_services(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
        ]);

        $services = implode(', ', array_map(
            static fn (int $index): string => 'service-'.$index,
            range(1, 51),
        ));

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->set('expected_stopped_services', $services)
            ->call('save')
            ->assertHasErrors('expected_stopped_services')
            ->assertSee('List at most 50 expected stopped services.');

        $this->assertNull($server->fresh()->expected_stopped_services);
    }
}
