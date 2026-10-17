<?php

namespace App\Services\Members;

use App\Models\Member;
use App\Models\ReservedNickname;
use App\Models\Store;
use Illuminate\Database\UniqueConstraintViolationException;

class NicknameService
{
    /** Tidy what the guest typed: trim, collapse whitespace, drop invisible characters. */
    public function clean(string $nickname): string
    {
        $nickname = preg_replace('/[\x{200B}\x{200C}\x{2060}\x{FEFF}\x{00AD}]/u', '', $nickname) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $nickname) ?? '');
    }

    /** Uniqueness key: Turkish-aware lower case, so "İSTANBUL", "istanbul" and "İstanbul" collide. */
    public function key(string $nickname): string
    {
        $nickname = strtr($this->clean($nickname), ['I' => 'ı', 'İ' => 'i']);

        return mb_strtolower($nickname, 'UTF-8');
    }

    /** Human-readable reason the nickname can't be used, or null when it is free for this member. */
    public function problem(string $nickname, ?Member $for = null): ?string
    {
        $nickname = $this->clean($nickname);
        $length = grapheme_strlen($nickname);

        if ($length === false || $length < config('nicknames.min') || $length > config('nicknames.max')) {
            return 'Rumuz '.config('nicknames.min').'-'.config('nicknames.max').' karakter olmalı.';
        }

        // Letters, digits, spaces, a little punctuation and emoji (with their joiners/modifiers).
        if (! preg_match('/^[\p{L}\p{M}\p{N} ._\'\-\p{Extended_Pictographic}\x{200D}\x{FE0F}\x{1F3FB}-\x{1F3FF}]+$/u', $nickname)) {
            return 'Rumuzda yalnızca harf, rakam, boşluk ve emoji kullanabilirsin.';
        }

        if (! preg_match('/\p{L}/u', $nickname)) {
            return 'Rumuzda en az bir harf olmalı.';
        }

        if ($this->isOffensive($nickname)) {
            return 'Bu rumuzu kullanamazsın.';
        }

        if ($this->looksOfficial($nickname)) {
            return 'Bu rumuz işletmeye ait gibi görünüyor, başka bir şey seç.';
        }

        $key = $this->key($nickname);

        $takenByOther = Member::where('nickname_key', $key)->when($for, fn ($q) => $q->whereKeyNot($for->id))->exists();
        $reserved = ReservedNickname::where('nickname_key', $key)
            ->where(fn ($q) => $q->whereNull('member_id')->when($for, fn ($q) => $q->orWhere('member_id', '!=', $for->id)))
            ->exists();

        return ($takenByOther || $reserved) ? 'Bu rumuz alınmış.' : null;
    }

    /** Why this member can't change their nickname right now, or null. */
    public function cooldownProblem(Member $member): ?string
    {
        $hours = (int) config('nicknames.change_cooldown_hours');

        if ($member->hasNickname() && $member->nickname_changed_at?->gt(now()->subHours($hours))) {
            return 'Rumuzunu günde bir kez değiştirebilirsin.';
        }

        return null;
    }

    /**
     * Save the nickname. $force (admin) skips the cooldown but never the rules.
     *
     * @throws NicknameException
     */
    public function assign(Member $member, string $nickname, bool $force = false): Member
    {
        $nickname = $this->clean($nickname);

        if ($problem = $this->problem($nickname, $member) ?? ($force ? null : $this->cooldownProblem($member))) {
            throw new NicknameException($problem);
        }

        $isChange = $member->hasNickname() && $this->key($member->nickname) !== $this->key($nickname);

        try {
            $member->update([
                'nickname' => $nickname,
                'nickname_key' => $this->key($nickname),
                // The first pick is free; only later changes start the cooldown.
                'nickname_changed_at' => $isChange ? now() : $member->nickname_changed_at,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new NicknameException('Bu rumuz az önce alındı.');
        }

        return $member;
    }

    /** A free "Adjective Noun" suggestion, with a number appended once the plain pairs run dry. */
    public function suggest(): string
    {
        $adjectives = config('nicknames.suggest_adjectives');
        $nouns = config('nicknames.suggest_nouns');

        for ($i = 0; $i < 30; $i++) {
            $candidate = $adjectives[array_rand($adjectives)].' '.$nouns[array_rand($nouns)];

            if ($i >= 10) {
                $candidate .= ' '.random_int(10, 99);
            }

            if (! $this->isTaken($candidate)) {
                return $candidate;
            }
        }

        return 'Misafir '.random_int(1000, 9999);
    }

    private function isTaken(string $nickname): bool
    {
        $key = $this->key($nickname);

        return Member::where('nickname_key', $key)->exists() || ReservedNickname::where('nickname_key', $key)->exists();
    }

    private function isOffensive(string $nickname): bool
    {
        $folded = $this->fold($nickname);
        $joined = str_replace(' ', '', $folded);

        foreach ((array) config('nicknames.banned_substrings') as $word) {
            if (str_contains($joined, $word)) {
                return true;
            }
        }

        $words = array_filter(explode(' ', $folded));

        return (bool) array_intersect($words, (array) config('nicknames.banned_words'));
    }

    private function looksOfficial(string $nickname): bool
    {
        $joined = str_replace(' ', '', $this->fold($nickname));

        foreach ((array) config('nicknames.reserved_substrings') as $word) {
            if (str_contains($joined, $word)) {
                return true;
            }
        }

        // A branch name on its own ("Görükle") reads as the venue; "Görükle Kedisi" doesn't.
        return Store::pluck('name')
            ->contains(fn ($name) => str_replace(' ', '', $this->fold($name)) === $joined);
    }

    /** "Ş1k Ör0spu!" → "sik orospu": ASCII letters and single spaces only, for word-list matching. */
    private function fold(string $text): string
    {
        $text = $this->key($text);
        $text = strtr($text, [
            'ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u',
            '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's',
        ]);
        $text = preg_replace('/[^a-z]+/', ' ', $text) ?? '';

        return trim($text);
    }
}
