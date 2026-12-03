<?php

namespace App\Http\Controllers;


use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyUsersResource;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Response;

class CompanyController extends Controller
{
    use Notifiable;

    public function __construct(
    
        private  TeamService $teamService,
    ) {
    }

   

    //  * * GET /company

     public function dashboard(Request $request): JsonResponse
    {
       $user = $request->user();

        $limit = $request->integer('limit', 5);

        $paginatedCompanies = $user->companies()->paginate($limit);
        
        // Replace the loaded relation with the paginator instance
        $user->setRelation('companies', $paginatedCompanies);
        
        // Load roles if needed
        $user->load('roles');

    

         return Response::success(
           'User Dashboard.',[
           'user' => new UserResource($user)],
            200,
            [
                'current_page' => $paginatedCompanies->currentPage(),
                'last_page' => $paginatedCompanies->lastPage(),
                'per_page' => $paginatedCompanies->perPage(),
                'total' => $paginatedCompanies->total(),
            ]
        );
    }



    //  * * GET /company/{company}/members


    public function showmembers(Company $company,Request $request): JsonResponse
    {
     

       $user = request()->user();

        $member = $this->teamService->isCompanyMember($company,$user->id);

        if (! $member) {
            return Response::error('You are not member of this company.', 403);
        }


        //  $creator = Company::where('creator_id', $user->id)
        //                    ->where('_id', $company->id)
        //                    ->first();

        // if (!$creator) {
        //    return  Response::error('Only admins can see company members.', 403);
        // }


        $company->setRelation('users', User::whereIn('_id', $company->user_ids ?? [])->get());
        
        return Response::success('Company members retrieved successfully.', [
            'companyusers' => new CompanyUsersResource($company),
        ]);
    }




   

}
