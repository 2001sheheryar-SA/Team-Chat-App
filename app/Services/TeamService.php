<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TeamService
{
    public function __construct(
        private ChannelService $channelService,
    ) {}

    public  function create(Company $company, User $user,array $data): Team
    {
        $team = Team::create([
            'company_id' => (string) $company->id,
            'creator_id' => (string) $company->creator_id,
            'name' => trim((string)  $data['name']),
            'description' =>  empty($data['description']) ? null:$data['description'],
            'user_ids' => [ $user->id],
            'deleted_at' => null,
        ]);

        $this->addmember($team->id,$company->creator_id,$user->id);


        return $team;

    }

    public  function update(Team $team,array $data): Team
    {
        $team->update([
        
            'name' => trim((string)  $data['name']),
            'description' =>  empty($data['description']) ? null:$data['description'],  
        ]);

         $team->refresh();

        return $team;
    
    }


    public  function addmember(string $teamid,string $userid,string $targetUserId): TeamMember
    {
       $teamMember = TeamMember::create([
            'team_id' => $teamid,
            'role' => 'member',
            'added_by' =>$userid,
            'joined_by' =>  $targetUserId,
            'joined_date' => now(),
            'deleted_at' => null,
        ]);

        return $teamMember;
    }

    public  function removemember(Team $team,array $data): void
    {

    }



    public static function isTeamMember(Team $team, string $userId): bool
    {
        return in_array($userId, array_map('strval', $team->user_ids ?? []), true);
    
    }


    public static function isCompanyMember(Company $company, string $userId): bool
    {
        return in_array($userId, array_map('strval', $company->user_ids ?? []), true);
    
    }

}
