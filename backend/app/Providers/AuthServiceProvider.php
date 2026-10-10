<?php

namespace App\Providers;

use App\Models\Cohort;
use App\Models\Directorate;
use App\Models\Exam;
use App\Models\ExamBlueprint;
use App\Models\GeneratedSet;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Policies\CohortPolicy;
use App\Policies\DirectoratePolicy;
use App\Policies\ExamBlueprintPolicy;
use App\Policies\ExamPolicy;
use App\Policies\GeneratedSetPolicy;
use App\Policies\QuestionPolicy;
use App\Policies\TaxonomyPolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Question::class => QuestionPolicy::class,
        Exam::class => ExamPolicy::class,
        ExamBlueprint::class => ExamBlueprintPolicy::class,
        GeneratedSet::class => GeneratedSetPolicy::class,
        // Taxonomy CRUD previously had no authorization whatsoever.
        TrainingProgram::class => TaxonomyPolicy::class,
        Subject::class => TaxonomyPolicy::class,
        Topic::class => TaxonomyPolicy::class,
        JobRole::class => TaxonomyPolicy::class,
        User::class => UserPolicy::class,
        Directorate::class => DirectoratePolicy::class,
        Cohort::class => CohortPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();

        // Deliberately no Gate::before() superuser bypass: every role,
        // including it-admin, is subject to the individual policy checks
        // above (e.g. directorate scoping on QuestionPolicy::approve()).
        // it-admin's elevated capability (user management, etc.) is
        // expressed explicitly within each policy instead.
    }
}
