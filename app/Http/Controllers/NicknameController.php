<?php

namespace App\Http\Controllers;

use App\Services\Members\MemberService;
use App\Services\Members\NicknameException;
use App\Services\Members\NicknameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NicknameController extends Controller
{
    public function suggest(NicknameService $nicknames): JsonResponse
    {
        return response()->json(['nickname' => $nicknames->suggest()]);
    }

    public function check(Request $request, NicknameService $nicknames): JsonResponse
    {
        $request->validate(['n' => ['required', 'string', 'max:100']]);

        $problem = $nicknames->problem($request->query('n'), MemberService::current($request));

        return response()->json(['available' => $problem === null, 'reason' => $problem]);
    }

    public function store(Request $request, NicknameService $nicknames): JsonResponse
    {
        $request->validate(['nickname' => ['required', 'string', 'max:100']]);

        $member = MemberService::current($request);

        if (! $member) {
            return response()->json(['message' => 'Önce giriş yapmalısın.', 'requires_member' => true], 401);
        }

        try {
            $nicknames->assign($member, $request->input('nickname'));
        } catch (NicknameException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['member' => MemberService::publicPayload($member)]);
    }
}
