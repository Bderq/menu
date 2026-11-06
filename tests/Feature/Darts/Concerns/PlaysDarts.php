<?php

namespace Tests\Feature\Darts\Concerns;

use App\Models\Store;
use App\Models\Visitor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Members\Concerns\FakesGoogle;

/** Phones, members and a few shorthand calls for the dart API tests. */
trait PlaysDarts
{
    use FakesGoogle;

    protected function bootDarts(bool $flag = true): Store
    {
        Cache::flush();
        // .env on the live box turns membership on; tests must not depend on that.
        config(['members.enforce' => true]);
        $this->fakeGoogle();

        $store = Store::firstOrCreate(['slug' => 'floyd'], ['name' => 'Floyd', 'theme_color' => '#ffb000']);
        $store->update(['show_darts' => $flag]);

        return $store;
    }

    protected function guest(): Visitor
    {
        return $this->device('floyd');
    }

    protected function member(string $sub, string $nickname): Visitor
    {
        $visitor = $this->device('floyd');
        $this->login($visitor, ['sub' => $sub, 'email' => "{$sub}@example.com", 'name' => "Gerçek Ad {$sub}"]);
        $visitor->refresh()->member->update(['nickname' => $nickname, 'nickname_key' => mb_strtolower($nickname)]);

        return $visitor;
    }

    protected function url(string $path = ''): string
    {
        return '/api/floyd/dart/matches'.$path;
    }

    protected function createRoom(Visitor $v, array $body = []): TestResponse
    {
        return $this->asDevice($v)->postJson($this->url(), $body);
    }

    protected function joinRoom(Visitor $v, string $code, array $body = []): TestResponse
    {
        return $this->asDevice($v)->postJson($this->url('/join'), ['code' => $code] + $body);
    }

    protected function act(Visitor $v, string $code, string $action, array $body = []): TestResponse
    {
        return $this->asDevice($v)->postJson($this->url("/{$code}/{$action}"), $body);
    }

    protected function show(Visitor $v, string $code, ?int $since = null): TestResponse
    {
        return $this->asDevice($v)->getJson($this->url("/{$code}").($since !== null ? "?since={$since}" : ''));
    }

    /** Throw as $v, sending the throw count that phone currently knows about. */
    protected function toss(Visitor $v, string $code, int $segment, int $multiplier = 1): TestResponse
    {
        $count = $this->show($v, $code)->json('throw_count');

        return $this->act($v, $code, 'throw', ['segment' => $segment, 'multiplier' => $multiplier, 'throw_count' => $count]);
    }

    /** A started two-player 301 room: [host visitor, joiner visitor, code]. */
    protected function startedRoom(?Visitor $host = null, ?Visitor $other = null, array $settings = ['mode' => 301]): array
    {
        $host ??= $this->member('host', 'Kaan37');
        $other ??= $this->member('other', 'Deniz');
        $code = $this->createRoom($host)->assertOk()->json('match.code');
        $this->joinRoom($other, $code)->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), $settings)->assertOk();
        $this->act($host, $code, 'start')->assertOk();

        return [$host, $other, $code];
    }
}
