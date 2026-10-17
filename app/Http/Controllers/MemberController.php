<?php

namespace App\Http\Controllers;

use App\Services\Members\GoogleIdTokenVerifier;
use App\Services\Members\MemberService;
use App\Services\Members\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberController extends Controller
{
    public function google(Request $request, GoogleIdTokenVerifier $verifier, MemberService $members): JsonResponse
    {
        $request->validate(
            [
                'credential' => ['required', 'string', 'max:4096'],
                'notice_accepted' => ['accepted'],
            ],
            ['notice_accepted.accepted' => 'Devam etmek için Aydınlatma Metni\'ni okuduğunu işaretlemelisin.'],
        );

        $visitor = MemberService::visitor($request);

        if (! $visitor) {
            return response()->json(['message' => 'Menüyü yenileyip tekrar dene.'], 409);
        }

        $google = $verifier->verify($request->input('credential'));

        if (! $google) {
            return response()->json(['message' => 'Google girişi doğrulanamadı.'], 422);
        }

        $member = $members->loginWithGoogle($google, $visitor);

        return response()->json([
            'member' => MemberService::publicPayload($member),
            'needs_nickname' => ! $member->hasNickname(),
        ]);
    }

    /** The member's own profile — never anyone else's. */
    public function profile(Request $request, ProfileService $profiles): JsonResponse
    {
        $member = MemberService::current($request);

        if (! $member) {
            return response()->json(['message' => 'Önce giriş yapmalısın.', 'requires_member' => true], 401);
        }

        return response()->json($profiles->for($member));
    }

    /** KVKK erasure: the member row goes; messages and votes stay, detached from them. */
    public function destroy(Request $request): JsonResponse
    {
        MemberService::current($request)?->delete();

        return response()->json(['member' => null]);
    }

    public function logout(Request $request, MemberService $members): JsonResponse
    {
        if ($visitor = MemberService::visitor($request)) {
            $members->logout($visitor);
        }

        return response()->json(['member' => null]);
    }
}
