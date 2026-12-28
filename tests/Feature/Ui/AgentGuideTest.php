<?php

namespace Tests\Feature\Ui;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_command_block_has_a_unique_id_and_copy_control(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get('/agent/guide')
            ->assertOk()
            ->getContent();

        preg_match_all('/<pre\b[^>]*\bid="([^"]+)"[^>]*>/', $html, $matches);
        $ids = $matches[1] ?? [];

        $this->assertCount(3, $ids);
        $this->assertSame($ids, array_values(array_unique($ids)));

        foreach ($ids as $id) {
            $this->assertSame(
                1,
                preg_match_all('/<button\b[^>]*data-copy-target="'.preg_quote($id, '/').'"[^>]*>/', $html),
                'Missing copy control for command block '.$id,
            );
        }
    }

    public function test_guests_are_redirected_and_authenticated_users_can_read_the_agent_guide(): void
    {
        $this->get('/agent/guide')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->get('/agent/guide')
            ->assertOk()
            ->assertSee('Agent guide')
            ->assertSee('Bash 4 or newer')
            ->assertSee('/agent/download')
            ->assertSee('--token-file /root/noc-token');
    }
}
