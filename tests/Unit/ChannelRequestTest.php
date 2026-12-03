<?php

namespace Tests\Unit;

use App\Http\Requests\ChannelMemberStoreRequest;
use App\Http\Requests\ChannelStoreRequest;
use App\Http\Requests\ChannelUpdateRequest;
use Tests\TestCase;

class ChannelRequestTest extends TestCase
{
    public function test_channel_store_request_accepts_public_channel_fields(): void
    {
        $rules = (new ChannelStoreRequest)->rules();

        $this->assertSame(['required', 'string', 'min:2', 'max:255'], $rules['name']);
        $this->assertStringContainsString('public', $rules['type'][2]);
        $this->assertStringContainsString('private', $rules['type'][2]);
        $this->assertStringNotContainsString('direct', $rules['type'][2]);
        $this->assertContains('nullable', $rules['description']);
        $this->assertStringContainsString('selected_members', $rules['message_permission'][2]);
        $this->assertContains('array', $rules['allowed_sender_ids']);
        $this->assertContains('distinct', $rules['allowed_sender_ids.*']);
    }

    public function test_channel_update_request_allows_clearing_description(): void
    {
        $rules = (new ChannelUpdateRequest)->rules();

        $this->assertContains('sometimes', $rules['description']);
        $this->assertContains('nullable', $rules['description']);
        $this->assertContains('sometimes', $rules['message_permission']);
        $this->assertContains('array', $rules['allowed_sender_ids']);
    }

    public function test_channel_member_request_accepts_one_or_multiple_target_user_ids(): void
    {
        $rules = (new ChannelMemberStoreRequest)->rules();

        $this->assertContains('required_without:user_ids', $rules['user_id']);
        $this->assertContains('required_without:user_id', $rules['user_ids']);
        $this->assertContains('distinct', $rules['user_ids.*']);
    }
}
