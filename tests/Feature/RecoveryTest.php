<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'chiave-di-recupero-lunga-1234';

    public function test_page_does_not_exist_without_a_key_in_env(): void
    {
        config(['effepi.recovery_key' => null]);
        $this->get('/recupero-accesso')->assertNotFound();

        config(['effepi.recovery_key' => 'corta']);
        $this->get('/recupero-accesso')->assertNotFound();
    }

    public function test_wrong_key_shows_no_accounts(): void
    {
        config(['effepi.recovery_key' => self::KEY]);
        User::factory()->create(['role' => 'admin', 'username' => 'roberto']);

        $this->post('/recupero-accesso', ['key' => 'sbagliata'])->assertSessionHasErrors('key');
        $this->get('/recupero-accesso')->assertDontSee('roberto');
    }

    public function test_right_key_lets_you_reset_a_back_office_password(): void
    {
        config(['effepi.recovery_key' => self::KEY]);
        $admin = User::factory()->create(['role' => 'admin', 'username' => 'roberto', 'active' => false, 'password' => 'VecchiaPassword1']);

        $this->post('/recupero-accesso', ['key' => self::KEY])->assertRedirect('/recupero-accesso');
        $this->get('/recupero-accesso')->assertSee('roberto');
        $response = $this->post("/recupero-accesso/utenti/{$admin->id}")->assertRedirect('/recupero-accesso');

        $new = session('recovered')['password'];
        $admin->refresh();
        $this->assertTrue(Hash::check($new, $admin->password));
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue($admin->active);
    }

    public function test_reset_requires_the_unlocked_session_and_only_back_office_accounts(): void
    {
        config(['effepi.recovery_key' => self::KEY]);
        $admin = User::factory()->create(['role' => 'admin']);
        $dealer = User::factory()->create(['role' => 'dealer']);

        $this->post("/recupero-accesso/utenti/{$admin->id}")->assertForbidden();

        $this->post('/recupero-accesso', ['key' => self::KEY]);
        $this->post("/recupero-accesso/utenti/{$dealer->id}")->assertNotFound();
    }

    public function test_superadmin_can_be_created_only_when_none_is_active(): void
    {
        config(['effepi.recovery_key' => self::KEY]);
        $this->post('/recupero-accesso', ['key' => self::KEY]);

        $this->post('/recupero-accesso/superadmin', ['name' => 'Laura', 'username' => 'laura', 'email' => 'laura@example.com'])->assertRedirect();
        $this->assertSame('superadmin', User::query()->where('username', 'laura')->value('role'));

        $this->post('/recupero-accesso/superadmin', ['name' => 'Altro', 'username' => 'altro', 'email' => 'a@example.com'])->assertForbidden();
    }
}
