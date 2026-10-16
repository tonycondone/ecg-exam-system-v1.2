<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use Illuminate\Support\Facades\Cache;

/**
 * The organisation tree (directorates -> job roles -> subjects, with people
 * and question counts) is read constantly - the IT admin's Directorates and
 * Job roles pages and their forms - but changes rarely, so it is cached
 * (Redis in production, a file locally).
 *
 * It is never left stale: OrganisationCacheObserver calls refresh() after
 * every committed change to anything the tree shows, which clears the entry
 * and immediately rebuilds it with the new data. The TTL is only a safety
 * net for changes made outside the models (e.g. raw SQL or a restore).
 */
class OrganisationCache
{
    public const KEY = 'organisation.tree';

    private const TTL_SECONDS = 3600;

    /**
     * The tree, from the cache when it's there, built and stored when it isn't.
     */
    public function get(): array
    {
        return Cache::remember(self::KEY, self::TTL_SECONDS, fn () => $this->build());
    }

    /**
     * Clear the cached tree and store a freshly built one in its place.
     */
    public function refresh(): void
    {
        Cache::forget(self::KEY);
        Cache::put(self::KEY, $this->build(), self::TTL_SECONDS);
    }

    private function build(): array
    {
        return Directorate::query()
            ->with([
                'jobRoles' => fn ($q) => $q->orderBy('name')
                    ->withCount('questions')
                    ->with(['subjects' => fn ($s) => $s->orderBy('name')->withCount('questions')]),
                // Names only (never question content): who reviews this directorate's questions.
                'users' => fn ($q) => $q->where('role', UserRole::Superadmin)->where('status', 'active')->orderBy('name'),
            ])
            ->withCount([
                'users',
                'users as superadmins_count' => fn ($q) => $q->where('role', UserRole::Superadmin),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Directorate $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'code' => $d->code,
                'description' => $d->description,
                'users_count' => $d->users_count,
                'superadmins_count' => $d->superadmins_count,
                'superadmins' => $d->users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values()->all(),
                'job_roles' => $d->jobRoles->map(fn (JobRole $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'description' => $r->description,
                    'questions_count' => $r->questions_count,
                    'subjects' => $r->subjects
                        ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'questions_count' => $s->questions_count])
                        ->values()
                        ->all(),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
