<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\PasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class PasswordController extends Controller
{
    public function update(UpdatePasswordRequest $request, PasswordService $passwords, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $user ?? $request->user();
        Gate::authorize('update', $target);

        $passwords->change($target, $request->validated('new_password'));

        return Response::success('Password updated successfully.');
    }
}

