<?php

namespace Tests\Unit;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\User;
use Tests\TestCase;

class ChannelMemberModelTest extends TestCase
{
    public function test_channel_member_model_uses_joined_by_as_member_identity(): void
    {
        $member = new ChannelMember;

        $this->assertSame('channel_members', $member->getTable());
        $this->assertSame(
            ['channel_id', 'added_by', 'joined_by', 'joined_date', 'is_recent', 'deleted_at'],
            $member->getFillable()
        );
        $this->assertContains('joined_by', $member->getFillable());
        $this->assertNotContains('user_id', $member->getFillable());
    }

    public function test_channel_member_relations_use_the_schema_fields(): void
    {
        $member = new ChannelMember;

        $this->assertSame(Channel::class, $member->channel()->getRelated()::class);
        $this->assertSame(User::class, $member->joinedBy()->getRelated()::class);
        $this->assertSame('joined_by', $member->joinedBy()->getForeignKeyName());
        $this->assertSame(User::class, $member->addedBy()->getRelated()::class);
        $this->assertSame('added_by', $member->addedBy()->getForeignKeyName());
    }
}
