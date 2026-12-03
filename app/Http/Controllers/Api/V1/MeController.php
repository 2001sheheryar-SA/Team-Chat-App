<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\MeResource;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class MeController extends Controller
{
    private function resolveTargetUser(Request $request, ?User $user): User
    {
        $target = $user ?? $request->user();
        Gate::authorize('update', $target);

        return $target;
    }

    public function show(Request $request, ?User $user = null): JsonResponse
    {
        $target = $user ?? $request->user();
        Gate::authorize('update', $target);

        return Response::success('Profile retrieved successfully.', new MeResource($target));
    }

    public function update(UpdateProfileRequest $request, ProfileService $profiles, ?User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        $updated = $profiles->update($target, $request->validated());

        return Response::success('Profile updated successfully.', new MeResource($updated));
    }
}

