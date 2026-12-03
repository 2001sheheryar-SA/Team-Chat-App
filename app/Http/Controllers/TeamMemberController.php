<?php

namespace App\Http\Controllers;

use App\Http\Requests\TeamMemberStoreRequest;
use App\Http\Resources\TeamMemberResource;
use App\Http\Resources\TeamUsersResource;
use App\Models\Company;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Response;

class TeamMemberController extends Controller
{

    public function __construct(
        private  TeamService $teamService,
       
    ) {
    }
    public function index(Company $company,Team $team): JsonResponse
    {
        $user = request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }


        if ((string) $team->company_id !== (string) $company->getKey()) {
            return Response::error('The team does not belong to this company.', 404);
        }

        $teammember = $this->teamService->isTeamMember($team,$user->id);

        if (! $teammember) {
            return Response::error('The authenticated user does not member of above company team .', 403);
        }

       
       
         $creator = Company::where('creator_id', $user->id)
                           ->where('_id', $company->id)
                           ->first();

        if (!$creator) {
           return  Response::error('Only admins can see team members.', 403);
        }

        $team->setRelation('users', User::whereIn('_id', $team->user_ids ?? [])->get());
        
        return Response::success('Team members retrieved successfully.', [
            'teamusers' => new TeamUsersResource($team),
        ]);
    }

    public function store(TeamMemberStoreRequest $request,Company $company, Team $team): JsonResponse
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
            Response::error('Only company admins manage team members.', 403);
        }

        if ((string) $team->company_id !== (string) $company->getKey()) {
            return Response::error('The team does not belong to this company.', 404);
        }




        $targetUserId= (string) $request->validated('user_ids');
        $targetUser =  $this->teamService->isCompanyMember($company,$targetUserId);

    
        if (! $targetUser) {
            return Response::error('The target user is not a member of the parent company.', 409);
        }

    

        $existingMembership = $this->teamService->isTeamMember($team,$targetUserId);
        if ($existingMembership) {
            return Response::error('This target user is already a member of the team.', 409);
        }

       $teamMember= $this->teamService->addmember($team->id,$user->id,$targetUserId);

       
        $team->push('user_ids', $targetUserId, true);
      

        return Response::success('Team member added successfully.', [
            'member' => new TeamMemberResource($teamMember),
        ], 201);
    }

    public function destroy(Company $company,Team $team, User $targetuser): JsonResponse
    {
        $user = request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }

        $creator = Company::where('creator_id', $user->id)
                           ->where('_id', $company->id)
                           ->first();

        if (!$creator) {
            Response::error('Only company admins manage team members.', 403);
        }

        if ((string) $team->company_id !== (string) $company->getKey()) {
            return Response::error('The team does not belong to this company.', 404);
        }

        
      
        $membership = TeamMember::where('team_id', $team->id)
            ->where('joined_by', $targetuser->id)
            ->first();

        if (! $membership) {
            return Response::error('The target user is not a member of the team.', 404);
        }
       
        $membership->delete();

        $team->pull('user_ids', $targetuser->id);

        return Response::success('Team member removed successfully.', null, 200);
    }





    public function notmembers(Company $company,Team $team): JsonResponse
    {
        $user = request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }


        if ((string) $team->company_id !== (string) $company->getKey()) {
            return Response::error('The team does not belong to this company.', 404);
        }

       $creator = Company::where('creator_id', $user->id)
                           ->where('_id', $company->id)
                           ->first();

        if (!$creator) {
           return  Response::error('Only admins can see company members.', 403);
        }

          $companyUserIds = $company->user_ids ?? [];
          $teamUserIds = $team->user_ids ?? [];



        $team->setRelation('users', User::whereIn('_id', array_diff($companyUserIds, $teamUserIds) ?? [])->get());

        return Response::success('Members retrieved which are not part of above team successfully.', [
            'notteamusers' =>new TeamUsersResource($team),
        ]);
    }




    public function multiplemembers(TeamMemberStoreRequest $request,Company $company, Team $team): JsonResponse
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
            Response::error('Only company admins manage team members.', 403);
        }

        if ((string) $team->company_id !== (string) $company->getKey()) {
            return Response::error('The team does not belong to this company.', 404);
        }
    

            $targetUserIds = $request->validated('user_ids'); // Expected to be an array of user IDs

            $invalidUsers = [];
            $alreadyMembers = [];
            $validUserIdsToAdd = [];

            foreach ($targetUserIds as $targetUserId) {
                $targetUserId = (string) $targetUserId;

                // 1. Check if the user is a member of the parent company
                if (! $this->teamService->isCompanyMember($company, $targetUserId)) {
                    $invalidUsers[] = $targetUserId;
                    continue;
                }

                // 2. Check if the user is already a member of the team
                if ($this->teamService->isTeamMember($team, $targetUserId)) {
                    $alreadyMembers[] = $targetUserId;
                    continue;
                }

                $validUserIdsToAdd[] = $targetUserId;
            }

            // Optional: Return errors if any user fails the checks
            if (! empty($invalidUsers)) {
                return Response::error('One or more target users are not members of the parent company.', 409);
            }

            if (! empty($alreadyMembers)) {
                return Response::error('One or more target users are already members of the team.', 409);
            }

            // 3. Add each valid user to the team
            foreach ($validUserIdsToAdd as $targetUserId) {
                // Call your service method for tracking/logging the addition
                $this->teamService->addmember($team->id, $user->id, $targetUserId);
                
                // Push into the MongoDB user_ids array uniquely
                $team->push('user_ids', $targetUserId, true);
            }
                

        return Response::success('Team member added successfully.', [
            'member' => new TeamMemberResource($validUserIdsToAdd),
        ], 201);
    }


   
  


}
