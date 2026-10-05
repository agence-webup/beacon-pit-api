<?php

namespace Tests\Feature;

use App\Exceptions\LastAdminException;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Display;
use App\Models\User;
use Filament\Auth\Pages\EditProfile;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const StrongPassword = 'correct-horse-42';

    // --- Access ---

    #[Test]
    public function a_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/admin/users')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/admin/profile')->assertRedirect(route('filament.admin.auth.login'));
    }

    #[Test]
    public function there_is_no_public_registration(): void
    {
        $this->get('/admin/register')->assertNotFound();
        $this->assertFalse(Filament::getPanel('admin')->hasRegistration());
    }

    #[Test]
    public function an_active_user_signs_in_and_a_deactivated_one_is_refused(): void
    {
        $active = User::factory()->create(['password' => Hash::make(self::StrongPassword)]);
        $inactive = User::factory()->inactive()->create(['password' => Hash::make(self::StrongPassword)]);

        Livewire::test(Login::class)->fillForm(['email' => $active->email, 'password' => self::StrongPassword])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($active);
        auth()->logout();

        Livewire::test(Login::class)->fillForm(['email' => $inactive->email, 'password' => self::StrongPassword])->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest();
    }

    #[Test]
    public function a_wrong_password_is_refused(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::StrongPassword)]);

        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'not-the-password'])->call('authenticate')->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    #[Test]
    public function an_account_deactivated_while_signed_in_loses_access_at_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user->fresh())->get('/admin')->assertForbidden();
    }

    // --- Who can manage users ---

    #[Test]
    public function a_regular_user_cannot_see_or_reach_user_management_or_senders(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertOk()->assertDontSee('Utilisateurs')->assertDontSee('Émetteurs');
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->get('/admin/authorized-senders')->assertForbidden();
    }

    #[Test]
    public function a_regular_user_cannot_create_an_account_even_by_calling_the_form_directly(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateUser::class)->assertForbidden();
        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function a_regular_user_cannot_promote_themselves(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])->assertForbidden();
        $this->assertFalse($user->fresh()->is_admin);
    }

    #[Test]
    public function an_administrator_sees_the_user_pages_and_the_menu_entries(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertOk()->assertSee('Utilisateurs')->assertSee('Émetteurs');
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/users/create')->assertOk();
        $this->get('/admin/authorized-senders')->assertOk();
    }

    // --- Creating accounts ---

    #[Test]
    public function an_administrator_creates_a_regular_account_with_a_hashed_password(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Camille',
                'email' => 'camille@example.com',
                'password' => self::StrongPassword,
                'password_confirmation' => self::StrongPassword,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'camille@example.com')->sole();
        $this->assertFalse($created->is_admin);
        $this->assertTrue($created->is_active);
        $this->assertNotSame(self::StrongPassword, $created->password);
        $this->assertTrue(Hash::check(self::StrongPassword, $created->password));
    }

    #[Test]
    public function an_administrator_can_create_another_administrator(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Sam', 'email' => 'sam@example.com', 'is_admin' => true,
                'password' => self::StrongPassword, 'password_confirmation' => self::StrongPassword,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(User::query()->where('email', 'sam@example.com')->sole()->is_admin);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidAccounts(): array
    {
        $ok = ['name' => 'Camille', 'email' => 'camille@example.com', 'password' => self::StrongPassword, 'password_confirmation' => self::StrongPassword];

        return [
            'no name' => [[...$ok, 'name' => ''], 'name'],
            'bad email' => [[...$ok, 'email' => 'not-an-email'], 'email'],
            'no password' => [[...$ok, 'password' => '', 'password_confirmation' => ''], 'password'],
            'short password' => [[...$ok, 'password' => 'abc123', 'password_confirmation' => 'abc123'], 'password'],
            'password without digits' => [[...$ok, 'password' => 'only-letters-here', 'password_confirmation' => 'only-letters-here'], 'password'],
            'password without letters' => [[...$ok, 'password' => '123456789012', 'password_confirmation' => '123456789012'], 'password'],
            'password mismatch' => [[...$ok, 'password_confirmation' => 'something-else-42'], 'password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[Test]
    #[DataProvider('invalidAccounts')]
    public function an_invalid_account_is_refused(array $data, string $field): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)->fillForm($data)->call('create')->assertHasFormErrors([$field]);

        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function an_email_already_used_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->create(['email' => 'taken@example.com']);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X', 'email' => 'taken@example.com', 'password' => self::StrongPassword, 'password_confirmation' => self::StrongPassword])
            ->call('create')
            ->assertHasFormErrors(['email']);
    }

    // --- Editing accounts ---

    #[Test]
    public function an_administrator_promotes_and_deactivates_another_account(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $other->getRouteKey()])
            ->fillForm(['is_admin' => true, 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $other->refresh();
        $this->assertTrue($other->is_admin);
        $this->assertFalse($other->is_active);
    }

    #[Test]
    public function leaving_the_password_empty_keeps_the_current_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = User::factory()->create(['password' => Hash::make(self::StrongPassword)]);
        $hash = $other->password;

        Livewire::test(EditUser::class, ['record' => $other->getRouteKey()])
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', $other->fresh()->name);
        $this->assertSame($hash, $other->fresh()->password);
    }

    #[Test]
    public function an_administrator_can_reset_the_password_of_another_account(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $other->getRouteKey()])
            ->fillForm(['password' => 'brand-new-secret-77', 'password_confirmation' => 'brand-new-secret-77'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('brand-new-secret-77', $other->fresh()->password));
    }

    #[Test]
    public function an_administrator_cannot_change_their_own_rights_from_the_form(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->assertFormFieldDisabled('is_admin')
            ->assertFormFieldDisabled('is_active')
            ->fillForm(['name' => 'Me', 'is_admin' => false, 'is_active' => false])
            ->call('save');

        $admin->refresh();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue($admin->is_active);
        $this->assertSame('Me', $admin->name);
    }

    // --- The last administrator ---

    #[Test]
    public function the_last_active_administrator_cannot_be_demoted_deactivated_or_deleted(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([['is_admin' => false], ['is_active' => false]] as $change) {
            try {
                $admin->forceFill($change)->save();
                $this->fail('The last administrator was changed.');
            } catch (LastAdminException) {
                $admin->refresh();
            }
        }

        $this->expectException(LastAdminException::class);
        $admin->delete();
    }

    #[Test]
    public function an_administrator_can_leave_once_another_active_one_exists(): void
    {
        $first = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $first->forceFill(['is_admin' => false])->save();

        $this->assertFalse($first->fresh()->is_admin);
    }

    #[Test]
    public function an_inactive_administrator_does_not_count_as_the_remaining_one(): void
    {
        $active = User::factory()->admin()->create();
        User::factory()->admin()->inactive()->create();

        $this->expectException(LastAdminException::class);
        $active->forceFill(['is_admin' => false])->save();
    }

    // --- Deleting accounts ---

    #[Test]
    public function an_administrator_deletes_an_account_without_displays(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = User::factory()->create();

        Livewire::test(ListUsers::class)->callTableAction('delete', $other);

        $this->assertModelMissing($other);
    }

    #[Test]
    public function deleting_an_account_keeps_the_displays_it_created(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $creator = User::factory()->create();
        $display = Display::factory()->for($creator)->create();

        Livewire::test(ListUsers::class)->callTableAction('delete', $creator);

        $this->assertModelMissing($creator);
        $this->assertModelExists($display);
        $this->assertNull($display->fresh()->user_id);
    }

    #[Test]
    public function nobody_can_delete_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)->assertTableActionHidden('delete', $admin);
        $this->assertFalse($admin->can('delete', $admin));
    }

    // --- Profile ---

    #[Test]
    public function any_user_can_open_their_profile_and_change_their_own_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::StrongPassword)]);
        $this->actingAs($user);

        $this->get('/admin/profile')->assertOk();
        $this->assertFalse($user->fresh()->is_admin);
    }

    // --- Commands ---

    #[Test]
    public function the_command_creates_the_first_administrator(): void
    {
        $this->artisan('user:create', ['name' => 'Boss', 'email' => 'boss@example.com', '--admin' => true, '--password' => self::StrongPassword])->assertSuccessful();

        $boss = User::query()->where('email', 'boss@example.com')->sole();
        $this->assertTrue($boss->is_admin);
        $this->assertTrue(Hash::check(self::StrongPassword, $boss->password));
    }

    #[Test]
    public function the_command_refuses_a_weak_password_and_a_known_address(): void
    {
        $this->artisan('user:create', ['name' => 'Boss', 'email' => 'boss@example.com', '--password' => 'short'])->assertFailed();
        User::factory()->create(['email' => 'boss@example.com']);
        $this->artisan('user:create', ['name' => 'Boss', 'email' => 'boss@example.com', '--password' => self::StrongPassword])->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function the_admin_command_grants_and_revokes_but_protects_the_last_administrator(): void
    {
        $user = User::factory()->create(['email' => 'u@example.com']);
        $boss = User::factory()->admin()->create(['email' => 'boss@example.com']);

        $this->artisan('user:admin', ['email' => 'u@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);

        $this->artisan('user:admin', ['email' => 'u@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);

        $this->artisan('user:admin', ['email' => 'boss@example.com', '--revoke' => true])->assertFailed();
        $this->assertTrue($boss->fresh()->is_admin);
        $this->artisan('user:admin', ['email' => 'nobody@example.com'])->assertFailed();
    }

    // --- First sign-in: the account created by an administrator, then a password of one's own ---

    #[Test]
    public function a_new_user_signs_in_with_the_temporary_password_then_chooses_their_own(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Camille', 'email' => 'camille@example.com', 'password' => 'temporary-pass-42', 'password_confirmation' => 'temporary-pass-42'])
            ->call('create')
            ->assertHasNoFormErrors();
        auth()->logout();

        Livewire::test(Login::class)->fillForm(['email' => 'camille@example.com', 'password' => 'temporary-pass-42'])->call('authenticate')->assertHasNoFormErrors();
        $this->assertSame('camille@example.com', auth()->user()->email);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => 'Camille',
                'email' => 'camille@example.com',
                'password' => 'my-own-secret-777',
                'passwordConfirmation' => 'my-own-secret-777',
                'currentPassword' => 'temporary-pass-42',
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        auth()->logout();

        Livewire::test(Login::class)->fillForm(['email' => 'camille@example.com', 'password' => 'temporary-pass-42'])->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest();
        Livewire::test(Login::class)->fillForm(['email' => 'camille@example.com', 'password' => 'my-own-secret-777'])->call('authenticate')->assertHasNoFormErrors();
        $this->assertSame('camille@example.com', auth()->user()->email);
    }

    #[Test]
    public function the_profile_asks_for_the_current_password_and_a_strong_new_one(): void
    {
        $user = User::factory()->create(['password' => Hash::make('temporary-pass-42')]);
        $this->actingAs($user);
        $hash = $user->password;
        $valid = ['name' => $user->name, 'email' => $user->email, 'password' => 'my-own-secret-777', 'passwordConfirmation' => 'my-own-secret-777', 'currentPassword' => 'temporary-pass-42'];

        Livewire::test(EditProfile::class)->fillForm([...$valid, 'currentPassword' => 'wrong-current-1'])->call('save')->assertHasFormErrors(['currentPassword']);
        Livewire::test(EditProfile::class)->fillForm([...$valid, 'password' => 'short1', 'passwordConfirmation' => 'short1'])->call('save')->assertHasFormErrors(['password']);
        Livewire::test(EditProfile::class)->fillForm([...$valid, 'passwordConfirmation' => 'different-secret-9'])->call('save')->assertHasFormErrors(['password']);

        $this->assertSame($hash, $user->fresh()->password);
    }

    #[Test]
    public function the_name_can_be_changed_freely_but_a_new_address_needs_the_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('temporary-pass-42')]);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)->fillForm(['name' => 'New Name', 'email' => $user->email])->call('save')->assertHasNoFormErrors();
        $this->assertSame('New Name', $user->fresh()->name);

        Livewire::test(EditProfile::class)->fillForm(['name' => 'New Name', 'email' => 'new@example.com'])->call('save')->assertHasFormErrors(['currentPassword']);
        $this->assertNotSame('new@example.com', $user->fresh()->email);

        Livewire::test(EditProfile::class)->fillForm(['name' => 'New Name', 'email' => 'new@example.com', 'currentPassword' => 'temporary-pass-42'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('new@example.com', $user->fresh()->email);
    }
}
