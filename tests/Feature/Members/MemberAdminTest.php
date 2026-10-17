<?php

namespace Tests\Feature\Members;

use App\Filament\Resources\GuestMessageResource\Pages\ListGuestMessages;
use App\Filament\Resources\MemberResource\Pages\ListMembers;
use App\Filament\Resources\ReservedNicknameResource\Pages\ManageReservedNicknames;
use App\Models\GuestMessage;
use App\Models\Member;
use App\Models\ReservedNickname;
use App\Models\Store;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MemberAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function member(string $nickname = 'Kaptan', string $sub = '1'): Member
    {
        return Member::create([
            'google_sub' => $sub, 'name' => 'Ali Veli', 'email' => "ali{$sub}@example.com",
            'nickname' => $nickname, 'nickname_key' => mb_strtolower($nickname),
        ]);
    }

    public function test_admin_sees_name_and_email_next_to_nickname(): void
    {
        $member = $this->member();

        Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords([$member])
            ->assertSee('Kaptan')
            ->assertSee('Ali Veli')
            ->assertSee('ali1@example.com');
    }

    public function test_ban_and_unban(): void
    {
        $member = $this->member();

        Livewire::test(ListMembers::class)->callAction(TestAction::make('ban')->table($member));
        $this->assertTrue($member->fresh()->isBanned());

        Livewire::test(ListMembers::class)->callAction(TestAction::make('unban')->table($member));
        $this->assertFalse($member->fresh()->isBanned());
    }

    public function test_admin_rename_skips_cooldown_but_not_rules(): void
    {
        $member = $this->member();
        $member->update(['nickname_changed_at' => now()]);

        Livewire::test(ListMembers::class)
            ->callAction(TestAction::make('rename')->table($member), ['nickname' => 'Reis']);
        $this->assertSame('Reis', $member->fresh()->nickname);

        Livewire::test(ListMembers::class)
            ->callAction(TestAction::make('rename')->table($member), ['nickname' => 'Personel']);
        $this->assertSame('Reis', $member->fresh()->nickname);
    }

    public function test_reserved_nickname_is_created_and_handed_to_a_regular(): void
    {
        Livewire::test(ManageReservedNicknames::class)
            ->callAction('create', ['nickname' => '  Hoca ', 'note' => 'Cuma akşamları'])
            ->assertHasNoActionErrors();

        $reserved = ReservedNickname::sole();
        $this->assertSame('Hoca', $reserved->nickname);
        $this->assertSame('hoca', $reserved->nickname_key);

        $regular = $this->member('Gezgin Kurt');

        Livewire::test(ListMembers::class)
            ->callAction(TestAction::make('assignReserved')->table($regular), ['reserved_id' => $reserved->id]);

        $this->assertSame('Hoca', $regular->fresh()->nickname);
        $this->assertSame($regular->id, $reserved->fresh()->member_id);
    }

    public function test_cannot_reserve_a_taken_or_offensive_nickname(): void
    {
        $this->member('Kaptan');

        Livewire::test(ManageReservedNicknames::class)
            ->callAction('create', ['nickname' => 'kaptan'])
            ->assertHasActionErrors(['nickname']);

        Livewire::test(ManageReservedNicknames::class)
            ->callAction('create', ['nickname' => 'Admin Bey'])
            ->assertHasActionErrors(['nickname']);

        $this->assertSame(0, ReservedNickname::count());
    }

    public function test_guest_messages_show_nickname_and_filter_by_member(): void
    {
        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $member = $this->member();
        $mine = GuestMessage::create(['store_id' => $store->id, 'ip_address' => '1.1.1.1', 'content' => 'Kaptanın mesajı burada', 'member_id' => $member->id]);
        $other = GuestMessage::create(['store_id' => $store->id, 'ip_address' => '1.1.1.1', 'content' => 'Başkasının mesajı burada']);

        Livewire::test(ListGuestMessages::class)
            ->assertSee('Kaptan')
            ->filterTable('member_id', $member->id)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }
}
