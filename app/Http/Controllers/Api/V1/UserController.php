<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class UserController extends Controller
{
    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return Response::success('User retrieved successfully.', new UserResource($user));
    }
}

