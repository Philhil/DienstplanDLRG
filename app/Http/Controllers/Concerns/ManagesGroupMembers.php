<?php

namespace App\Http\Controllers\Concerns;

use App\ActivityLog;
use App\Client_user;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Personen einer Gruppe zuordnen. Die Gruppe braucht client_id und eine Relation members() auf Client_user.
 */
trait ManagesGroupMembers
{
    /**
     * Mitglieder der Gruppe und weitere Personen, die hinzugefügt werden können.
     */
    private function memberViewData(Request $request, $group)
    {
        $filter = $request->validate([
            'search' => ['nullable', 'string', 'max:191'],
            'qualification_id' => ['nullable', 'integer'],
        ]);
        $filter += ['search' => null, 'qualification_id' => null];

        $members = $this->sortByName($group->members()->with('user.qualifications')->get());
        $candidates = $this->sortByName($this->candidateQuery($group, $filter)->with('user.qualifications')->get());

        return compact('members', 'candidates', 'filter');
    }

    /**
     * Fügt Personen hinzu und protokolliert neue Zuordnungen. Bestehende Mitglieder bleiben unverändert.
     *
     * @return int Anzahl der neuen Mitglieder
     */
    private function attachMembers(Request $request, $group, $action, $field, $label)
    {
        $member_ids = $this->validatedMemberIds($request);

        return DB::transaction(function () use ($group, $member_ids, $action, $field, $label) {
            //Alle Personen müssen in der Gliederung der Gruppe freigegeben und dürfen nicht "nicht aktiv" sein
            $allowed = $this->assignableQuery($group)->whereIn('id', $member_ids)->count();
            if ($allowed !== count($member_ids)) {
                abort(402, "Nope.");
            }

            $attached = $group->members()->syncWithoutDetaching($member_ids)['attached'];
            $this->logMembers($group, $attached, $action, $field, $label, true);

            return count($attached);
        });
    }

    /**
     * @return int Anzahl der entfernten Mitglieder
     */
    private function detachMembers(Request $request, $group, $action, $field, $label)
    {
        $member_ids = $this->validatedMemberIds($request);

        return DB::transaction(function () use ($group, $member_ids, $action, $field, $label) {
            $existing = $group->members()->whereIn('client_user.id', $member_ids)->pluck('client_user.id')->all();
            $group->members()->detach($existing);
            $this->logMembers($group, $existing, $action, $field, $label, false);

            return count($existing);
        });
    }

    private function logMembers($group, array $member_ids, $action, $field, $label, $added)
    {
        foreach (Client_user::whereIn('id', $member_ids)->with('user')->get() as $member) {
            ActivityLog::record($action, $group->client_id, $member->user, [$field => [
                'old' => $added ? null : $label,
                'new' => $added ? $label : null,
            ]]);
        }
    }

    private function assignableQuery($group)
    {
        return Client_user::where(['client_id' => $group->client_id, 'approved' => true])
            ->whereIn('activityStatus', Client_user::AVAILABLE_STATUSES);
    }

    private function candidateQuery($group, $filter)
    {
        return $this->assignableQuery($group)
            ->whereNotIn('id', $group->members()->pluck('client_user.id'))
            ->whereHas('user', function ($query) use ($filter) {
                if (!empty($filter['search'])) {
                    $search = '%' . addcslashes($filter['search'], '%_\\') . '%';
                    $query->where(function ($query) use ($search) {
                        $query->whereRaw("CONCAT(users.first_name, ' ', users.name) LIKE ?", [$search])
                            ->orWhereRaw("CONCAT(users.name, ' ', users.first_name) LIKE ?", [$search]);
                    });
                }
                if (!empty($filter['qualification_id'])) {
                    $query->whereHas('qualifications', function ($query) use ($filter) {
                        $query->where('qualifications.id', '=', $filter['qualification_id']);
                    });
                }
            });
    }

    private function sortByName($members)
    {
        return $members->sortBy(function ($member) {
            return Str::lower(Str::ascii($member->user->name . ' ' . $member->user->first_name));
        })->values();
    }

    private function validatedMemberIds(Request $request)
    {
        $data = $request->validate([
            'member_ids' => ['required', 'array'],
            'member_ids.*' => ['integer', 'distinct'],
        ], ['member_ids.required' => 'Es wurde keine Person ausgewählt.']);

        return $data['member_ids'];
    }
}
