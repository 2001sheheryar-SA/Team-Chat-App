<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ChannelMember;

/**
 * The ONLY place in the voice module that knows how channel membership is stored.
 * If your Channel / ChannelMember models or field names change, change this file only.
 *
 * Schema used (from the team's models):
 *   channels         : _id, company_id, type (public|private|direct), deleted_at (soft delete)
 *   channel_members  : channel_id, joined_by (the member's user id), added_by, deleted_at (soft delete)
 * Ids are compared as strings. A soft-deleted channel or membership (the user left or was
 * removed) is not found, so access is refused.
 */
class ChannelAccess
{
    /**
     * The channel_members field that holds the member's user id.
     * In this project that is "joined_by" (the user who joined). "added_by" is the person
     * who added them, and must not be used here.
     */
    private const MEMBER_USER_FIELD = 'joined_by';

    /**
     * Returns the channel when the user is a member of it, otherwise null.
     * Direct messages are channels of type "direct" with their two members, so they are covered too.
     */
    public function channelFor(string $userId, string $channelId): ?Channel
    {
        // Ids from the URL or form are untrusted: only a real 24-character id can match.
        if (preg_match('/^[a-f0-9]{24}$/i', $channelId) !== 1) {
            return null;
        }

        $channel = Channel::find($channelId);

        if ($channel === null) {
            return null;
        }

        $isMember = ChannelMember::where('channel_id', (string) $channel->getKey())
            ->where(self::MEMBER_USER_FIELD, $userId)
            ->exists();

        return $isMember ? $channel : null;
    }
}
