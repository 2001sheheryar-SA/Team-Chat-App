<?php

namespace Tests\Unit;

use App\Models\Channel;
use App\Models\Team;
use App\Models\User;
use App\Policies\ChannelPolicy;
use Illuminate\Auth\Access\Response;
use Tests\TestCase;

class ChannelPolicyTest extends TestCase
{
    public function test_team_member_can_view_public_channel(): void
    {
        $user = $this->user('user-1');
        $team = $this->teamWithMembers(['user-1']);
        $channel = $this->channel($team, 'public');

        $this->assertTrue((new ChannelPolicy)->view($user, $channel)->allowed());
    }

    public function test_non_team_member_cannot_view_public_channel(): void
    {
        $user = $this->user('user-2');
        $team = $this->teamWithMembers(['user-1']);
        $channel = $this->channel($team, 'public');

        $response = (new ChannelPolicy)->view($user, $channel);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertTrue($response->denied());
        $this->assertSame('You are not a member of this team.', $response->message());
    }

    public function test_direct_channel_members_cannot_change_membership(): void
    {
        $creator = $this->user('user-1');
        $otherUser = $this->user('user-2');
        $channel = new Channel;
        $channel->setAttribute('type', 'direct');
        $channel->setAttribute('creator_id', 'user-1');

        $policy = new ChannelPolicy;

        $this->assertSame(
            'Direct channels do not support team membership operations.',
            $policy->join($creator, $channel)->message()
        );
        $this->assertSame(
            'Direct channels do not support team membership operations.',
            $policy->addMember($creator, $channel, $otherUser)->message()
        );
        $this->assertSame(
            'Direct channels do not support team membership operations.',
            $policy->removeMember($creator, $channel, $otherUser)->message()
        );
        $this->assertSame(
            'Direct channels do not support team membership operations.',
            $policy->leave($otherUser, $channel)->message()
        );
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->setAttribute('id', $id);

        return $user;
    }

    private function teamWithMembers(array $memberIds): Team
    {
        $team = new Team;
        $team->setAttribute('id', 'team-1');
        $team->setAttribute('user_ids', $memberIds);

        return $team;
    }

    private function channel(Team $team, string $type): Channel
    {
        $channel = new Channel;
        $channel->setAttribute('id', 'channel-1');
        $channel->setAttribute('team_id', $team->getKey());
        $channel->setAttribute('type', $type);
        $channel->setRelation('team', $team);

        return $channel;
    }
}
