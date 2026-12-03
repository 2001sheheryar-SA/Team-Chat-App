<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChannelStoreRequest;
use App\Http\Requests\ChannelUpdateRequest;
use App\Http\Requests\DirectChannelStoreRequest;
use App\Http\Resources\ChannelResource;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use App\Services\ChannelService;
use App\Services\DirectChannelMessageAuthorizer;
use App\Services\TeamService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;

class ChannelController extends Controller
{
    public function __construct(
        private ChannelService $channelService,
        private DirectChannelMessageAuthorizer $directChannelMessageAuthorizer,
    ) {}

    public function index(Company $company, Team $team): JsonResponse
    {
        $this->authorizeTeamAccess($company, $team);
        Gate::authorize('viewAny', [Channel::class, $team]);

        $userId = (string) request()->user()->getKey();
        [$page, $perPage] = $this->paginationParameters();
        $channels = Channel::query()
            ->where('team_id', (string) $team->getKey())
            ->where(function ($query) use ($userId): void {
                $query->where('type', 'public')
                    ->orWhereHas('members', function ($memberQuery) use ($userId): void {
                        $memberQuery
                            ->where('joined_by', $userId)
                            ->whereNull('deleted_at');
                    });
            })
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success(
            'Channels retrieved successfully.',
            ['channels' => ChannelResource::collection($channels->items())],
            200,
            $this->paginationMeta($channels)
        );
    }

    public function store(ChannelStoreRequest $request, Company $company, Team $team): JsonResponse
    {
        $this->authorizeTeamAccess($company, $team);

        $channel = $this->channelService->create(
            $request->user(),
            $team,
            $request->validated()
        );

        return Response::success('Channel created successfully.', [
            'channel' => new ChannelResource($channel),
        ], 201);
    }

    public function show(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannelAccess($company, $team, $channel);

        return Response::success('Channel retrieved successfully.', [
            'channel' => new ChannelResource($channel),
        ]);
    }

    public function update(
        ChannelUpdateRequest $request,
        Company $company,
        Team $team,
        Channel $channel
    ): JsonResponse {
        $this->authorizeChannelParent($company, $team, $channel);

        $channel = $this->channelService->update(
            $request->user(),
            $channel,
            $request->validated()
        );

        return Response::success('Channel updated successfully.', [
            'channel' => new ChannelResource($channel),
        ]);
    }

    public function destroy(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannelParent($company, $team, $channel);
        $this->channelService->delete(request()->user(), $channel);

        return Response::success('Channel deleted successfully.');
    }

    public function direct(
        DirectChannelStoreRequest $request,
        Company $company
    ): JsonResponse {
        $otherUser = User::find($request->validated('user_id'));

        if (! $otherUser) {
            return Response::error('The target user does not exist.', 404);
        }

        $result = $this->channelService->createOrFindDirect(
            $request->user(),
            $otherUser,
            $company
        );

        return Response::success(
            $result['created'] ? 'Direct channel created successfully.' : 'Direct channel retrieved successfully.',
            ['channel' => new ChannelResource($result['channel'])],
            $result['created'] ? 201 : 200
        );
    }

    public function directIndex(Company $company): JsonResponse
    {
        $userId = (string) request()->user()->getKey();

        if (! TeamService::isCompanyMember($company, $userId)) {
            return Response::error('You are not a member of this company.', 403);
        }

        [$page, $perPage] = $this->paginationParameters();
        $channels = Channel::query()
            ->where('company_id', (string) $company->getKey())
            ->where('type', 'direct')
            ->whereHas('members', function ($query) use ($userId): void {
                $query->where('joined_by', $userId)
                    ->whereNull('deleted_at')
                    ->where(function ($visibilityQuery): void {
                        $visibilityQuery->where('is_recent', true)
                            ->orWhereNull('is_recent');
                    });
            })
            ->orderBy('last_message_at', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success(
            'Direct channels retrieved successfully.',
            ['channels' => ChannelResource::collection($channels->items())],
            200,
            $this->paginationMeta($channels)
        );
    }

    public function updateDirectRecent(Request $request, Company $company, Channel $channel): JsonResponse
    {
        $validated = $request->validate([
            'is_recent' => ['required', 'boolean'],
        ]);
        $this->directChannelMessageAuthorizer->authorizeChannel($company, $channel, $request->user());

        $membership = ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->where('joined_by', (string) $request->user()->getKey())
            ->whereNull('deleted_at')
            ->firstOrFail();
        $membership->update(['is_recent' => $validated['is_recent']]);

        return Response::success('Direct channel visibility updated successfully.', [
            'channel_id' => (string) $channel->getKey(),
            'is_recent' => (bool) $membership->is_recent,
        ]);
    }

    public function showDirect(Company $company, Channel $channel): JsonResponse
    {
        if (
            $channel->type !== 'direct'
            || (string) $channel->company_id !== (string) $company->getKey()
        ) {
            abort(Response::error('The direct channel does not belong to this company.', 404));
        }

        Gate::authorize('view', $channel);

        return Response::success('Direct channel retrieved successfully.', [
            'channel' => new ChannelResource($channel),
        ]);
    }

    private function authorizeTeamAccess(Company $company, Team $team): void
    {
        $userId = (string) request()->user()->getKey();

        if (! TeamService::isCompanyMember($company, $userId)) {
            abort(Response::error('You are not a member of this company.', 403));
        }

        if ((string) $team->company_id !== (string) $company->getKey()) {
            abort(Response::error('The team does not belong to this company.', 404));
        }
    }

    private function authorizeChannelParent(Company $company, Team $team, Channel $channel): void
    {
        $this->authorizeTeamAccess($company, $team);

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
     * @param  LengthAwarePaginator  $paginator
     * @return array<string, int|bool>
     */
    private function paginationMeta($paginator): array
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
