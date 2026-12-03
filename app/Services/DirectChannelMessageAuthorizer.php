<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Response as ResponseFacade;

class DirectChannelMessageAuthorizer
{
    public function authorizeChannel(Company $company, Channel $channel, User $user): void
    {
        if (
            $channel->type !== 'direct'
            || (string) $channel->company_id !== (string) $company->getKey()
        ) {
            abort(404, 'The direct channel does not belong to this company.');
        }

        $companyUserIds = array_map('strval', $company->user_ids ?? []);
        $members = ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->whereNull('deleted_at')
            ->get(['joined_by'])
            ->pluck('joined_by')
            ->map(static fn($userId): string => (string) $userId)
            ->unique()
            ->values()
            ->all();

        if (
            count($members) !== 2
            || array_diff($members, $companyUserIds) !== []
        ) {
            abort(404, 'The direct channel is not valid for this company.');
        }

        $userId = (string) $user->getKey();

        if (!in_array($userId, $companyUserIds, true)) {
            abort(403, 'You are not a member of this company.');
        }

        if (!in_array($userId, $members, true)) {
            abort(403, 'You are not a member of this direct channel.');
        }
    }

    public function authorizeMessage(Channel $channel, Message $message): void
    {
        if ((string) $message->channel_id !== (string) $channel->getKey()) {
            abort(404, 'The message does not belong to this direct channel.');
        }
    }

    public function authorizeMessageOwner(User $user, Message $message): ?JsonResponse
    {
        if ((string) $message->user_id !== (string) $user->getKey()) {
            return ResponseFacade::error('You can only edit or delete your own messages.', 403);
        }

        return null;
    }
}
