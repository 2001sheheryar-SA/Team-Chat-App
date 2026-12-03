<?php

namespace Tests\Unit;

use App\Models\Team;
use InvalidArgumentException;
use Tests\TestCase;

class TeamModelTest extends TestCase
{
    public function test_team_model_uses_expected_collection_and_fields(): void
    {
        $team = new Team();

        $this->assertSame('teams', $team->getTable());
        $this->assertSame(['company_id', 'creator_id', 'name', 'description', 'user_ids', 'deleted_at'], $team->getFillable());
    }

    public function test_team_accepts_company_and_name_values_without_mutating_mass_assignment(): void
    {
        $team = new Team();
        $team->fill([
            'company_id' => 'cmp_123',
            'creator_id' => 'user_999',
            'name' => 'Product',
            'description' => 'Core product team',
            'user_ids' => ['user_999'],
            'deleted_at' => null,
            'owner_id' => 'user_888',
        ]);

        $this->assertSame('cmp_123', $team->company_id);
        $this->assertSame('user_999', $team->creator_id);
        $this->assertSame('Product', $team->name);
        $this->assertSame('Core product team', $team->description);
        $this->assertSame(['user_999'], $team->user_ids);
        $this->assertNull($team->owner_id ?? null);
    }
}
