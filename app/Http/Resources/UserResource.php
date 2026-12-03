<?php

namespace App\Http\Resources;

use App\Models\Company;
use App\Services\AvatarService;
use App\Services\StatusService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $viewer = $request->user();
        $statuses = app(StatusService::class);

        $isOwner = $viewer !== null && (string) $viewer->getKey() === (string) $user->getKey();

        return [
            'id' => (string) $user->getKey(),
            'name' => $user->name,
            // 'display_name' => $user->display_name,
            'alias' => $user->alias ?? $user->display_name,
            'designation' => $user->title,
            'job_responsibilities' => $user->job_responsibilities ?? [],
            // 'job_description' => $user->job_responsibilities ?? [],
            // 'two_fa' => $user->two_fa ?? 0,
            'avatar_url' => app(AvatarService::class)->url($user->avatar_path),
            // 'presence' => $statuses->presence($user, $viewer),
            'custom_status' => $statuses->visibleCustomStatus($user),
            'status_mode' => $user->status_mode,
            // 'email' => $this->when($isOwner || (bool) $user->show_email, fn () => $user->email),
            // 'email' => $user->email,
            'email' => ($isOwner || (int) $user->show_email === 1)
            ? $user->email
            : null,
            // 'email_visibility' => (bool) $user->show_email,
            'created_at' => $user->created_at?->format('Y-m-d H:i:s'),
            'companies' => $this->whenLoaded('companies', function () use ($user) {
                $roles = $user->relationLoaded('roles')
                    ? $user->roles->keyBy(fn ($r) => (string) $r->company_id)
                    : collect();

                return $user->companies
                    ->map(fn ($company) => (new CompanyResource($company))
                        ->withRole($roles->get((string) $company->id)))
                    ->all();
            }),
        ];
    }
}
