<?php

namespace Tests\Feature;

use App\Models\Propietario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('propietario', 'web');
    }

    public function test_deleting_user_detaches_propietario_profile_and_preserves_it(): void
    {
        $propietario = Propietario::factory()->create();
        $user = $propietario->user;

        $this->assertTrue($user->delete());

        $this->assertDatabaseHas('propietarios', ['id' => $propietario->id, 'user_id' => null]);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_deleting_user_clears_authored_references(): void
    {
        $user = User::factory()->create();

        $communicationId = DB::table('communications')->insertGetId([
            'kind' => 'anuncio',
            'subject' => 'Prueba',
            'body' => 'Cuerpo de prueba',
            'created_by' => $user->id,
            'published_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $importId = DB::table('community_setting_revisions')->insertGetId([
            'created_by' => $user->id,
            'before' => json_encode([]),
            'after' => json_encode([]),
            'reason' => 'Prueba',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue($user->delete());

        $this->assertDatabaseHas('communications', ['id' => $communicationId, 'created_by' => null, 'published_by' => null]);
        $this->assertDatabaseHas('community_setting_revisions', ['id' => $importId, 'created_by' => null]);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_deleting_user_without_references_deletes_normally(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->delete());
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
