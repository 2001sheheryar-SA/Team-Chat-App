<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStatusRequest;
use App\Http\Resources\MeResource;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class StatusController extends Controller
{
    private function resolveTargetUser(Request $request, ?\App\Models\User $user): \App\Models\User
    {
        $target = $user ?? $request->user();
        Gate::authorize('update', $target);

        return $target;
    }

    public function update(UpdateStatusRequest $request, StatusService $statuses, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        $statuses->update(
            $target,
            $request->validated('mode'),
            $request->has('custom_status'),
            $request->input('custom_status'),
        );

        return Response::success('Status updated successfully.', new MeResource($target));
    }

    public function destroyCustom(Request $request, StatusService $statuses, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        $updated = $statuses->clearCustom($target);

        return Response::success('Custom status cleared successfully.', new MeResource($updated));
    }
}

