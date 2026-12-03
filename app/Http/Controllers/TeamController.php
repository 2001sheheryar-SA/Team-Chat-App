<?php

namespace App\Http\Controllers;

use App\Http\Requests\TeamStoreRequest;
use App\Http\Requests\TeamUpdateRequest;
use App\Http\Resources\TeamResource;
use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Response;

class TeamController extends Controller
{

    public function __construct(
        private  TeamService $teamService,
       
    ) {
    }

    public function index(Company $company): JsonResponse
    {
        $user =  request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }


        $page = max(1, (int) request('page', 1));
        $perPage = max(1, min(100, (int) request('per_page', 15)));

        $teams = Team::query()
            ->where('company_id', (string) $company->getKey())
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success('Teams retrieved successfully.', [
            'teams' => TeamResource::collection($teams->items()),
            'pagination' => [
                'current_page' => $teams->currentPage(),
                'per_page' => $teams->perPage(),
                'total' => $teams->total(),
                'last_page' => $teams->lastPage(),
                'has_more_pages' => $teams->hasMorePages(),
            ],
        ]);
    }

    public function store(Company $company,TeamStoreRequest $request): JsonResponse
    {
        $user = $request->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }

        $creator = Company::where('creator_id', $user->id)
                           ->where('_id', $company->id)
                           ->first();

        if (!$creator) {
           return  Response::error('Only company admins can create teams.', 403);
        }

        $team = $this->teamService->create($company,$user,$request->validated());

        return Response::success('Team created successfully.', [
            'team' => new TeamResource($team),
        ], 201);
    }

    public function show(Company $company,Team $team): JsonResponse
    {
    
        $user =  request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }


        $teammember = $this->teamService->isTeamMember($team,$user->id);

        if (! $teammember) {
            return Response::error('The authenticated user does not member of above company team .', 403);
        }

        return Response::success('Team retrieved successfully.', [
            'team' => new TeamResource($team),
        ]);
    }

    public function update(Company $company,Team $team,TeamStoreRequest $request): JsonResponse
    {
        $user =  request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);
       
        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }

         $creator = Company::where('creator_id', $user->id)
                    ->where('_id',$company->id)
                    ->first();

        if (! $creator) {
            return Response::error('Only company admins can update teams.', 403);
        }

        $team = $this->teamService->update($team,$request->validated());

        return Response::success('Team updated successfully.', [
            'team' => new TeamResource($team),
        ]);
    }

    public function destroy(Company $company,Team $team): JsonResponse
    {
        $user =  request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }

        $creator = Company::where('creator_id', $user->id)
                           ->where('_id', $company->id)
                           ->first();

        if (!$creator) {
            return Response::error('Only company admins can delete teams.', 403);
        }

        $team->delete();

        return Response::success('Team deleted successfully.', null, 200);
    }





    


}
