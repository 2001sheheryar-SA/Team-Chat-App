<?php

namespace Tests\Unit;

use App\Models\TeamMember;
use InvalidArgumentException;
use Tests\TestCase;

class TeamMemberModelTest extends TestCase
{
    public function test_team_member_model_uses_expected_collection_and_fields(): void
    {
        $member = new TeamMember();

        $this->assertSame('team_members', $member->getTable());
        $this->assertSame(['team_id', 'user_id', 'role', 'added_by', 'joined_by', 'joined_date', 'left_at'], $member->getFillable());
    }

    public function test_team_member_accepts_only_agreed_roles(): void
    {
        $this->assertTrue(TeamMember::isValidRole('admin'));
        $this->assertTrue(TeamMember::isValidRole('member'));
        $this->assertFalse(TeamMember::isValidRole('owner'));
        $this->assertFalse(TeamMember::isValidRole('guest'));
    }

    public function test_team_member_rejects_invalid_role_assignment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $member = new TeamMember();
        $member->fill([
            'team_id' => 'team_123',
            'user_id' => 'user_456',
            'role' => 'owner',
            'added_by' => 'user_789',
            'joined_by' => 'user_789',
            'joined_date' => now(),
            'left_at' => null,
        ]);
    }
}
