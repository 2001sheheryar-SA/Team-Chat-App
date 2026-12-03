<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Message;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\Response ;


class MessagePolicy
{
    public function view(User $user, Message $message, Channel $channel): Response
    {
        if( $this->canAccess($user, $channel)
            && (string) $message->channel_id === (string) $channel->getKey())
        {
           return Response::allow();
        }else{
            return Response::deny('This Message does not belongs to above channel.',403);
        }
    }

    public function create(User $user, Channel $channel): Response
    {
        return $this->canAccess($user, $channel);
    }

    public function update(User $user, Message $message, Channel $channel): Response
    {
        if (
        $this->canAccess($user, $channel) &&
        (string) $message->channel_id === (string) $channel->getKey() &&
        (string) $message->user_id === (string) $user->getKey()
    ) {
        return Response::allow();
    }

    return Response::deny('You do not have permission to update/delete this message.',403);
    }

    public function delete(User $user, Message $message, Channel $channel): Response
    {
        return $this->update($user, $message, $channel);
    }

    public function canAccess(User $user, Channel $channel): Response
    {
        
      if($channel->type === 'direct'){
        return $this->isCompanyMember($channel->company, $user->id) ? Response::allow() : Response::deny('You are not member of his company.');
    //    return $this->isChannelMember($user, $channel) ?  Response::allow():  Response::deny('You are not member of this channel.');
      }
      else{
        if (! $this->isTeamMember($user, $channel->team)) {
       
        return Response::deny('You are not member of his team.');
        }
      }

        // if ($channel->type === 'public') {
        //     return Response::allow();
        // }

        $channelmember= ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->where('joined_by', (string) $user->getKey())
            ->whereNull('deleted_at')
            ->exists();

        if (!$channelmember) {
            
        return Response::deny('You are not member of his channel.');
        }

        return Response::allow();

    }
    private function isChannelMember(User $user, Channel $channel): bool
    {
        return ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->where('joined_by', (string) $user->getKey())
            ->whereNull('deleted_at')
            ->exists();
    }

    private function isTeamMember(User $user, ?Team $team): bool
    {
        return $team && in_array((string) $user->getKey(), array_map('strval', $team->user_ids ?? []), true);
    }

    public  function isCompanyMember(Company $company, string $userId): bool
    {
        return in_array($userId, array_map('strval', $company->user_ids ?? []), true);
    
    }
}
