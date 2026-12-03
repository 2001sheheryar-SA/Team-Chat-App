<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChannelMemberStoreRequest;
use App\Http\Resources\ChannelMemberResource;
use App\Http\Resources\UserResource;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use App\Services\ChannelService;
use App\Services\TeamService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class ChannelMemberController extends Controller
{
    public function __construct(
        private ChannelService $channelService,
    ) {}

    public function index(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannelAccess($company, $team, $channel);

        [$page, $perPage] = $this->paginationParameters();
        $members = ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->whereNull('deleted_at')
            ->with('joinedBy')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success(
            'Channel members retrieved successfully.',
            ['members' => ChannelMemberResource::collection($members->items())],
            200,
            $this->paginationMeta($members)
        );
    }

    public function availableMembers(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannelAccess($company, $team, $channel);

        $activeMemberIds = ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->whereNull('deleted_at')
            ->pluck('joined_by')
            ->map(static fn ($userId): string => (string) $userId)
            ->all();

        $teamMemberIds = array_values(array_unique(array_map(
            'strval',
            is_array($team->user_ids ?? null) ? $team->user_ids : []
        )));

        $availableMemberIds = array_values(array_diff($teamMemberIds, $activeMemberIds));
        [$page, $perPage] = $this->paginationParameters();
        $members = User::query()
            ->whereIn('_id', $availableMemberIds)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success(
            'Team members not in the channel retrieved successfully.',
            ['members' => UserResource::collection($members->items())],
            200,
            $this->paginationMeta($members)
        );
    }

    public function store(
        ChannelMemberStoreRequest $request,
        Company $company,
        Team $team,
        Channel $channel
    ): JsonResponse {
        $this->authorizeChannelParent($company, $team, $channel);

        if ($request->filled('user_ids')) {
            $memberIds = array_map('strval', $request->validated('user_ids'));
            $members = User::query()->whereIn('_id', $memberIds)->get();

            if ($members->count() !== count(array_unique($memberIds))) {
                return Response::error('One or more target users do not exist.', 404);
            }

            $memberships = $this->channelService->addMembers(
                $request->user(),
                $channel,
                $members->all()
            );

            return Response::success('Channel members added successfully.', [
                'members' => ChannelMemberResource::collection($memberships),
            ], 201);
        }

        $member = User::find((string) $request->validated('user_id'));

        if (! $member) {
            return Response::error('The target user does not exist.', 404);
        }

        $membership = $this->channelService->addMember(
            $request->user(),
            $channel,
            $member
        );

        return Response::success('Channel member added successfully.', [
            'member' => new ChannelMemberResource($membership),
        ], 201);
    }

    public function join(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannelParent($company, $team, $channel);

        $membership = $this->channelService->join(request()->user(), $channel);

        return Response::success('Joined channel successfully.', [
            'member' => new ChannelMemberResource($membership),
        ], 201);
    }

    public function destroy(
        Company $company,
        Team $team,
        Channel $channel,
        User $targetUser
    ): JsonResponse {
        $this->authorizeChannelParent($company, $team, $channel);
        $this->channelService->removeMember(request()->user(), $channel, $targetUser);

        return Response::success('Channel member removed successfully.');
    }

    public function leave(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannelParent($company, $team, $channel);
        $this->channelService->leave(request()->user(), $channel);

        return Response::success('Left channel successfully.');
    }

    private function authorizeChannelParent(Company $company, Team $team, Channel $channel): void
    {
        $userId = (string) request()->user()->getKey();

        if (! TeamService::isCompanyMember($company, $userId)) {
            abort(Response::error('You are not a member of this company.', 403));
        }

        if ((string) $team->company_id !== (string) $company->getKey()) {
            abort(Response::error('The team does not belong to this company.', 404));
        }

        if ((string) $channel->team_id !== (string) $team->getKey()) {
            abort(Response::error('The channel does not belong to this team.', 404));
        }
    }

    private function authorizeChannelAccess(Company $company, Team $team, Channel $channel): void
    {
        $this->authorizeChannelParent($company, $team, $channel);
        Gate::authorize('view', $channel);
    }

    /**
     * @return array{int, int}
     */
    private function paginationParameters(): array
    {
        return [
            max(1, (int) request('page', 1)),
            max(1, min(100, (int) request('per_page', 15))),
        ];
    }

    /**
     * @return array<string, int|bool>
     */
    private function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'has_more_pages' => $paginator->hasMorePages(),
        ];
    }
}
