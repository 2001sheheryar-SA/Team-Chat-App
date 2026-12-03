<?php
 
declare(strict_types=1);
 
namespace App\Policies;

use App\Models\Company;
use App\Models\PollModels\Poll;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;
 
/**
 * Access rules driven by the poll's settings.
 *
 *  results_visibility : owner_only | after_close | real_time   -> viewResults
 *  audience_responses : public | anonymous                     -> NOT access control.
 *      It only decides whether voter names are stored/shown (handled in
 *      PollAnswerService), so no policy ability exists for it.
 *
 * @property string $company_id on the authenticated user
 */
class PollPolicy
{
    /** GET /polls/{id}: any member of the poll's company. */
    public function view(User $user, Poll $poll): bool
    {
        return $this->sameCompany($user, $poll);
    }
 
    /** POST answers: same company and the poll must be running. */
    public function respond(User $user, Poll $poll): Response
    {
        $company=Company::find($poll->company_id);

        if (! $this->isCompanyMember($company, $user->id)) {
            return Response::deny('You are not member of his company.');
        }
 
        return $poll->status === Poll::STATUS_ACTIVE
            ? Response::allow()
            : Response::deny('This poll is not accepting responses.');
    }
 
    /** GET results: creator always, everyone else per results_visibility. */
    public function viewResults(User $user, Poll $poll): Response
    {
        $company=Company::find($poll->company_id);

        if (! $this->isCompanyMember($company, $user->id)) {
            return Response::deny('You are not member of his company.');
        }
 
        if ($this->isOwner($user, $poll)) {
            return Response::allow();
        }
 
        $allowed = match ($poll->results_visibility) {
            Poll::VISIBILITY_REALTIME    => in_array($poll->status, [Poll::STATUS_ACTIVE, Poll::STATUS_CLOSED], true),
            Poll::VISIBILITY_AFTER_CLOSE => $poll->status === Poll::STATUS_CLOSED,
            default                      => false, // owner_only or not configured
        };
 
        return $allowed
            ? Response::allow()
            : Response::deny('Results are not available for this poll.');
    }
 
    /** PUT update / configure / schedule, POST cancel: creator only. */
    public function manage(User $user, Poll $poll): bool
    {
        return $this->sameCompany($user, $poll) && $this->isOwner($user, $poll);
    }
 
    private function sameCompany(User $user, Poll $poll): bool
    {
        return (string) $user->company_id === (string) $poll->company_id;
    }
 
    private function isOwner(User $user, Poll $poll): bool
    {
        return (string) $user->id === (string) $poll->creator_id;
    }

     public function isCompanyMember(Company $company, string $userId): bool
    {
        return in_array($userId, array_map('strval', $company->user_ids ?? []), true);

    }
}