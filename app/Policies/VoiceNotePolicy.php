<?php

namespace App\Policies;

use App\Models\VoiceNote;
use App\Services\ChannelAccess;
use Illuminate\Contracts\Auth\Authenticatable;

class VoiceNotePolicy
{
    public function __construct(private readonly ChannelAccess $access)
    {
    }

    /**
     * Anyone who is a member of the channel the voice note was recorded in.
     */
    public function view(Authenticatable $user, VoiceNote $note): bool
    {
        return $this->access->channelFor(
            (string) $user->getAuthIdentifier(),
            (string) $note->channel_id
        ) !== null;
    }

    /**
     * Only the recorder, and only before it is sent with a message.
     * A sent voice note goes away with its message.
     */
    public function delete(Authenticatable $user, VoiceNote $note): bool
    {
        return (string) $note->uploader_id === (string) $user->getAuthIdentifier()
            && $note->isPending();
    }
}
