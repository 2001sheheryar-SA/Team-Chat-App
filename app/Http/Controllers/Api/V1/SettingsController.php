<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateEmailVisibilityRequest;
use App\Http\Requests\UpdatePreferencesRequest;
use App\Http\Requests\UpdateSettingsRequest;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class SettingsController extends Controller
{
    private function resolveTargetUser(Request $request, ?\App\Models\User $user): \App\Models\User
    {
        $target = $user ?? $request->user();
        Gate::authorize('update', $target);

        return $target;
    }

    public function show(Request $request, ProfileService $profiles, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        return Response::success('Settings retrieved successfully.', $profiles->settings($target));
    }

    public function update(UpdateSettingsRequest $request, ProfileService $profiles, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        return Response::success('Settings updated successfully.', $profiles->updateSettings($target, $request->validated()));
    }

    /**
     * Dedicated User Preferences update endpoint.
     */
    public function updatePreferences(UpdatePreferencesRequest $request, ProfileService $profiles, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);

        $preferences = $profiles->updatePreferences($target, $request->validated());

        return Response::success('User preferences updated successfully.', $preferences);
    }

    /**
     * Dedicated Email Visibility toggle endpoint.
     */
    public function updateEmailVisibility(UpdateEmailVisibilityRequest $request, ProfileService $profiles, ?\App\Models\User $user = null): JsonResponse
    {
        $target = $this->resolveTargetUser($request, $user);
           if ($request->has('email_visibility')) {

            $showEmail = $request->boolean('email_visibility');

        } elseif ($request->has('email')) {

            $showEmail = $request->boolean('email');

        } elseif ($request->has('show_email')) {

            $showEmail = $request->boolean('show_email');

        } else {

            $showEmail = true;

        }



        $result = $profiles->updateEmailVisibility($target, $showEmail);

        return Response::success(
            $showEmail ? 'Email is now visible to other users.' : 'Email is now hidden from other users.',
            $result
        );
    }
}

