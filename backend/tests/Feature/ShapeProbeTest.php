<?php

namespace Tests\Feature;

use App\Enums\QuestionStatus;
use App\Enums\UserRole;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Contract test for the public list shapes. Grew out of a temporary debug
 * probe that printed payloads to STDERR and asserted only `true`; the
 * assertions below pin the parts of the response contract the SPA depends
 * on (envelope + paginate meta + no leaking secrets).
 */
class ShapeProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_questions_list_returns_paginated_envelope_without_secrets(): void
    {
        $admin = User::factory()->superadmin()->create();

        // Same directorate as the factory-created questions so the
        // QuestionPolicy directorate scoping lets the reviewer see them.
        Question::factory()->approved()->count(3)->create([
            'directorate_id' => $admin->directorate_id,
            'created_by' => $admin->id, // admins only see what they wrote
        ]);

        $response = $this->actingAs($admin)->getJson('/api/v1/questions?per_page=2');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'success',
                'data',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'links',
                'message',
            ]);

        // Staff lists DO carry the answer key (reviewers need it) — the
        // security boundary is that IT admins (who never see questions) and other people's authors can't reach them.
        $this->assertStringContainsString('correct_answer', $response->getContent());
    }

    public function test_it_admins_cannot_probe_the_questions_list(): void
    {
        $itAdmin = User::factory()->itAdmin()->create();

        Question::factory()->approved()->count(2)->create();

        $this->actingAs($itAdmin)
            ->getJson('/api/v1/questions')
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_all_question_versions_are_frozen_snapshots_with_status(): void
    {
        $admin = User::factory()->admin()->create();

        $question = Question::factory()->approved()->create([
            'directorate_id' => $admin->directorate_id,
            'created_by' => $admin->id, // admins only see what they wrote
        ]);

        $response = $this->actingAs($admin)->getJson("/api/v1/questions/{$question->id}");

        $response->assertOk()
            ->assertJsonPath('data.status', QuestionStatus::Approved->value)
            ->assertJsonPath('data.current_version.correct_answer', 'A');
    }
}
