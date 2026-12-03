<?php

namespace Tests\Unit;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Team;
use InvalidArgumentException;
use Tests\TestCase;

class ChannelModelTest extends TestCase
{
    public function test_channel_model_uses_expected_collection_and_fields(): void
    {
        $channel = new Channel;

        $this->assertSame('channels', $channel->getTable());
        $this->assertSame(
            [
                'company_id',
                'team_id',
                'creator_id',
                'name',
                'type',
                'description',
                'direct_key',
                'message_permission',
                'allowed_sender_ids',
                'deleted_at',
            ],
            $channel->getFillable()
        );
    }

    public function test_channel_accepts_only_public_or_private_type(): void
    {
        $this->assertTrue(Channel::isValidType('public'));
        $this->assertTrue(Channel::isValidType('private'));
        $this->assertTrue(Channel::isValidType('direct'));
        $this->assertFalse(Channel::isValidType('unknown'));
    }

    public function test_channel_rejects_invalid_type_assignment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $channel = new Channel;
        $channel->type = 'unknown';
    }

    public function test_channel_accepts_only_valid_message_permissions(): void
    {
        $this->assertTrue(Channel::isValidMessagePermission('everyone'));
        $this->assertTrue(Channel::isValidMessagePermission('creator_only'));
        $this->assertTrue(Channel::isValidMessagePermission('selected_members'));
        $this->assertFalse(Channel::isValidMessagePermission('admins'));
    }

    public function test_channel_rejects_invalid_message_permission_assignment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $channel = new Channel;
        $channel->message_permission = 'admins';
    }

    public function test_channel_has_team_and_member_relationships(): void
    {
        $channel = new Channel;

        $this->assertSame(Team::class, $channel->team()->getRelated()::class);
        $this->assertSame(ChannelMember::class, $channel->members()->getRelated()::class);
    }
}
