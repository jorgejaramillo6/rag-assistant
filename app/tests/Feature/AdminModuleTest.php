<?php

use App\Enums\Menu;
use App\Enums\ResourceAccess;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Módulo de administración: el acceso a cada pantalla depende de los menús
 * del perfil (middleware "menu:"), y los mantenedores protegen las reglas
 * que dejarían la plataforma en mal estado.
 */

beforeEach(function () {
    // Nombre fijo: la lista de usuarios se ordena por nombre
    $this->admin = User::factory()->admin()->create(['name' => 'Aaron Admin']);
});

// ─── Middleware de menús ────────────────────────────────────────────────

it('bloquea las pantallas cuyo menú no tiene el perfil', function () {
    $user = User::factory()->withProfile(menus: [Menu::Chat])->create();

    $this->actingAs($user)->get('/documents')->assertForbidden();
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
    $this->actingAs($user)->post('/admin/resources', ['name' => 'X'])->assertForbidden();
    $this->actingAs($user)->get('/chat')->assertOk();
});

it('un usuario sin perfil solo ve el inicio', function () {
    $user = User::factory()->create(); // profile_id null

    $this->actingAs($user)->get('/dashboard')->assertOk();
    $this->actingAs($user)->get('/chat')->assertForbidden();
    $this->actingAs($user)->get('/documents')->assertForbidden();
});

it('comparte con el frontend solo los menús del perfil', function () {
    $user = User::factory()->withProfile(menus: [Menu::Chat, Menu::AdminUsers])->create();

    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.menus.0.key', 'chat')
        ->where('auth.menus.1.key', 'admin.users')
        ->count('auth.menus', 2)
    );
});

it('un perfil no admin con el menú de usuarios puede entrar a ese mantenedor', function () {
    $auditor = User::factory()->withProfile(menus: [Menu::AdminUsers])->create();

    $this->actingAs($auditor)->get('/admin/users')->assertOk();
    $this->actingAs($auditor)->get('/admin/profiles')->assertForbidden();
});

// ─── Usuarios ───────────────────────────────────────────────────────────

it('el mantenedor de usuarios muestra perfil, menús y recursos de cada usuario', function () {
    $rrhh = DocumentCollection::factory()->create(['name' => 'Recursos Humanos']);
    User::factory()->withProfile([$rrhh->id => ResourceAccess::Manage], [Menu::Documents])->create(['name' => 'Zoe Analista']);

    $this->actingAs($this->admin)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->component('admin/users/index')
        ->where('users.1.name', 'Zoe Analista')
        ->where('users.1.menus', ['Documentos'])
        ->where('users.1.resources.0', ['name' => 'Recursos Humanos', 'access' => 'manage'])
    );
});

it('el admin crea un usuario con perfil', function () {
    $profile = Profile::factory()->create();

    $this->actingAs($this->admin)->post('/admin/users', [
        'name' => 'Nuevo Usuario',
        'email' => 'nuevo@portal.test',
        'password' => 'clave-de-prueba-123',
        'profile_id' => $profile->id,
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'nuevo@portal.test')->first();
    expect($user->profile_id)->toBe($profile->id)
        ->and($user->email_verified_at)->not->toBeNull();
});

it('el admin no puede quitarse su propio perfil de administrador', function () {
    $other = Profile::factory()->create();

    $this->actingAs($this->admin)->put("/admin/users/{$this->admin->id}", [
        'name' => $this->admin->name,
        'email' => $this->admin->email,
        'profile_id' => $other->id,
    ])->assertSessionHasErrors('profile_id');

    expect($this->admin->fresh()->isAdmin())->toBeTrue();
});

it('el admin no puede eliminarse a sí mismo', function () {
    $this->actingAs($this->admin)->delete("/admin/users/{$this->admin->id}")->assertSessionHasErrors('general');

    expect(User::find($this->admin->id))->not->toBeNull();
});

// ─── Perfiles ───────────────────────────────────────────────────────────

it('el admin crea un perfil con menús y recursos', function () {
    $ops = DocumentCollection::factory()->create();

    $this->actingAs($this->admin)->post('/admin/profiles', [
        'name' => 'Supervisor',
        'menus' => ['documents', 'chat'],
        'resources' => [['id' => $ops->id, 'access' => 'manage']],
    ])->assertSessionHasNoErrors();

    $profile = Profile::where('name', 'Supervisor')->first();
    expect($profile->menus())->toBe([Menu::Documents, Menu::Chat])
        ->and($profile->resources->first()->pivot->access)->toBe('manage');
});

it('rechaza menús que no existen', function () {
    $this->actingAs($this->admin)->post('/admin/profiles', [
        'name' => 'Raro',
        'menus' => ['root'],
    ])->assertSessionHasErrors('menus.0');
});

it('no se puede eliminar el perfil Administrador ni uno con usuarios', function () {
    $withUsers = User::factory()->withProfile()->create()->profile;

    $this->actingAs($this->admin)->delete("/admin/profiles/{$this->admin->profile_id}")->assertSessionHasErrors('general');
    $this->actingAs($this->admin)->delete("/admin/profiles/{$withUsers->id}")->assertSessionHasErrors('general');

    expect(Profile::find($this->admin->profile_id))->not->toBeNull()
        ->and(Profile::find($withUsers->id))->not->toBeNull();
});

// ─── Recursos ───────────────────────────────────────────────────────────

it('el admin crea un recurso y no puede borrar uno con documentos', function () {
    $this->actingAs($this->admin)->post('/admin/resources', ['name' => 'Finanzas'])->assertSessionHasNoErrors();
    expect(DocumentCollection::where('name', 'Finanzas')->exists())->toBeTrue();

    $doc = Document::factory()->create();
    $this->actingAs($this->admin)->delete("/admin/resources/{$doc->collection_id}")->assertSessionHasErrors('general');
    expect(DocumentCollection::find($doc->collection_id))->not->toBeNull();
});

it('el seeder demo es idempotente', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Profile::where('name', 'Administrador')->count())->toBe(1)
        ->and(User::where('email', 'like', '%@portal.test')->count())->toBe(5)
        ->and(DocumentCollection::where('name', 'Recursos Humanos')->count())->toBe(1);
});
