<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadAvatarRequest;
use App\Http\Resources\MeResource;
use App\Services\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;


class AvatarController extends Controller
{
    private function resolveTargetUser(Request $request, ?\App\Models\User $user): \App\Models\User
    {
        $target = $user ?? $request->user();
        Gate::authorize('update', $target);

        return $target;
    }

    public function store(UploadAvatarRequest $request, AvatarService $avatars, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        $file = $request->file('avatar');

        $updated = $avatars->store($target, $file);

        return Response::success('Avatar uploaded successfully.', new MeResource($updated));
    }

    public function destroy(Request $request, AvatarService $avatars, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        $avatars->delete($target);

        return Response::success('Avatar deleted successfully.', null, 200);
    }

    public function show(string $path)
    {
        $directory = trim(config('profile.avatar.directory'), '/') . '/';

        // Only files inside the avatars folder, no path tricks.
        abort_if(str_contains($path, '..') || ! str_starts_with($path, $directory), 404);

        $disk = Storage::disk(config('profile.avatar.disk'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

