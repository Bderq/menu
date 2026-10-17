<?php

namespace Tests\Feature\Members;

use App\Models\Member;
use App\Models\ReservedNickname;
use App\Services\Members\NicknameException;
use App\Services\Members\NicknameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class NicknameTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    private NicknameService $nicknames;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeGoogle();
        $this->nicknames = app(NicknameService::class);
    }

    private function member(string $sub = '1', ?string $nickname = null): Member
    {
        return Member::create([
            'google_sub' => $sub,
            'nickname' => $nickname,
            'nickname_key' => $nickname ? $this->nicknames->key($nickname) : null,
        ]);
    }

    public function test_key_is_turkish_case_insensitive(): void
    {
        $this->assertSame($this->nicknames->key('İSTANBUL'), $this->nicknames->key('istanbul'));
        $this->assertSame($this->nicknames->key('IŞIK'), $this->nicknames->key('ışık'));
        $this->assertNotSame($this->nicknames->key('ışık'), $this->nicknames->key('isik'));
        $this->assertSame($this->nicknames->key("  Plak \t Avcısı "), $this->nicknames->key('plak avcısı'));
    }

    public function test_accepts_free_form_nicknames(): void
    {
        foreach (['Kaptan', 'Plak Avcısı 42', 'Gece Kuşu 🦉', 'Şükrü\'nün Kedisi', 'Ak Kartal', 'dj_ozi', 'Görükle Kedisi'] as $ok) {
            $this->assertNull($this->nicknames->problem($ok), $ok);
        }
    }

    public function test_rejects_bad_shapes(): void
    {
        $this->assertNotNull($this->nicknames->problem('ab'));
        $this->assertNotNull($this->nicknames->problem(str_repeat('a', 21)));
        $this->assertNotNull($this->nicknames->problem('🦉🦉🦉'));
        $this->assertNotNull($this->nicknames->problem('<script>'));
        $this->assertNotNull($this->nicknames->problem('a​b')); // zero-width space → "ab", too short
    }

    public function test_rejects_profanity_even_disguised(): void
    {
        foreach (['Orospu Çocuğu', 'yarrak', 'Or0spu', 'AMK', 'sik kafa', 'S1ktir Git'] as $bad) {
            $this->assertSame('Bu rumuzu kullanamazsın.', $this->nicknames->problem($bad), $bad);
        }

        // Innocent words that merely contain a short banned word.
        foreach (['Sikke Koleksiyoncusu', 'Gotik Ruh', 'Amatör'] as $ok) {
            $this->assertNull($this->nicknames->problem($ok), $ok);
        }
    }

    public function test_rejects_staff_and_venue_lookalikes(): void
    {
        $this->device('gorukle');

        foreach (['Personel Ali', 'Admin', 'Crash Ali', 'Floydcu', 'Görükle', 'GARSON'] as $bad) {
            $this->assertNotNull($this->nicknames->problem($bad), $bad);
        }
    }

    public function test_taken_and_reserved_nicknames_are_refused(): void
    {
        $this->member('1', 'Kaptan');
        ReservedNickname::create(['nickname' => 'Hoca', 'nickname_key' => 'hoca']);

        $me = $this->member('2');

        $this->assertSame('Bu rumuz alınmış.', $this->nicknames->problem('KAPTAN', $me));
        $this->assertSame('Bu rumuz alınmış.', $this->nicknames->problem('hoca', $me));
        $this->assertNull($this->nicknames->problem('Kaptan Hoca', $me));
    }

    public function test_reserved_nickname_is_usable_by_the_member_it_was_assigned_to(): void
    {
        $regular = $this->member('1', 'Hoca');
        ReservedNickname::create(['nickname' => 'Hoca', 'nickname_key' => 'hoca', 'member_id' => $regular->id]);

        $this->assertNull($this->nicknames->problem('Hoca', $regular));
        $this->assertNotNull($this->nicknames->problem('Hoca', $this->member('2')));
    }

    public function test_first_pick_is_free_then_one_change_per_day(): void
    {
        $member = $this->member();

        $this->nicknames->assign($member, 'Gece Kuşu');
        $this->assertNull($member->nickname_changed_at);

        $this->nicknames->assign($member, 'Sabah Kuşu'); // first change: allowed
        $this->assertNotNull($member->nickname_changed_at);

        try {
            $this->nicknames->assign($member, 'Öğlen Kuşu');
            $this->fail('Second change within a day should be refused.');
        } catch (NicknameException $e) {
            $this->assertSame('Rumuzunu günde bir kez değiştirebilirsin.', $e->getMessage());
        }

        $this->travel(25)->hours();
        $this->nicknames->assign($member, 'Öğlen Kuşu');
        $this->assertSame('Öğlen Kuşu', $member->fresh()->nickname);
    }

    public function test_admin_force_skips_cooldown_but_not_rules(): void
    {
        $member = $this->member();
        $this->nicknames->assign($member, 'Bir');
        $this->nicknames->assign($member, 'İki Kere');

        $this->nicknames->assign($member, 'Üç Kere', force: true);
        $this->assertSame('Üç Kere', $member->fresh()->nickname);

        $this->expectException(NicknameException::class);
        $this->nicknames->assign($member, 'Personel', force: true);
    }

    public function test_suggestion_is_free_and_valid(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->assertNull($this->nicknames->problem($this->nicknames->suggest()));
        }
    }

    public function test_nickname_endpoint_flow(): void
    {
        $visitor = $this->device();

        $this->asDevice($visitor)->postJson('/api/member/nickname', ['nickname' => 'Kaptan'])
            ->assertStatus(401)->assertJson(['requires_member' => true]);

        $this->login($visitor)->assertJson(['needs_nickname' => true]);

        $this->asDevice($visitor)->getJson('/api/member/nickname/suggest')->assertOk()->assertJsonStructure(['nickname']);
        $this->asDevice($visitor)->getJson('/api/member/nickname/check?n=Personel')
            ->assertOk()->assertJson(['available' => false]);

        $this->asDevice($visitor)->postJson('/api/member/nickname', ['nickname' => '  Kaptan  '])
            ->assertOk()->assertExactJson(['member' => ['nickname' => 'Kaptan']]);

        $this->asDevice($visitor)->getJson('/api/member/nickname/check?n=kaptan')
            ->assertJson(['available' => true]); // it's mine

        $this->login($visitor)->assertJson(['needs_nickname' => false, 'member' => ['nickname' => 'Kaptan']]);

        $other = $this->device();
        $this->login($other, ['sub' => '999']);
        $this->asDevice($other)->postJson('/api/member/nickname', ['nickname' => 'KAPTAN'])
            ->assertStatus(422)->assertJson(['message' => 'Bu rumuz alınmış.']);
    }
}
