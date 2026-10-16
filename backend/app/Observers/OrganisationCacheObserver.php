<?php

namespace App\Observers;

use App\Models\Question;
use App\Models\User;
use App\Services\OrganisationCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the cached organisation tree in step with the database: whenever a
 * directorate, job role or subject changes - or a question or person changes
 * in a way the tree shows (its counts, superadmins) - the cache is cleared
 * and rebuilt with the new data.
 *
 * Runs after the transaction commits, so a rolled-back change never reaches
 * the cache and the rebuild always sees the committed rows.
 */
class OrganisationCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private OrganisationCache $cache) {}

    public function created(Model $model): void
    {
        $this->cache->refresh();
    }

    public function updated(Model $model): void
    {
        if ($this->updateAffectsTree($model)) {
            $this->cache->refresh();
        }
    }

    public function deleted(Model $model): void
    {
        $this->cache->refresh();
    }

    public function restored(Model $model): void
    {
        $this->cache->refresh();
    }

    /**
     * Any edit to a directorate, job role or subject matters. A question edit
     * only when it moves the question (the tree counts questions per job role
     * and subject, whatever their status or wording); a person's edit only
     * when it changes who is counted in a directorate or listed as its
     * superadmin - not sign-in counters, passwords or 2FA.
     */
    private function updateAffectsTree(Model $model): bool
    {
        if ($model instanceof Question) {
            return $model->wasChanged(['directorate_id', 'job_role_id', 'subject_id']);
        }

        if ($model instanceof User) {
            return $model->wasChanged(['directorate_id', 'role', 'status', 'name']);
        }

        return true;
    }
}
