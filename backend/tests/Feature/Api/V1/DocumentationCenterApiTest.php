<?php

namespace Tests\Feature\Api\V1;

use App\Models\ErpDocumentation;
use App\Models\ErpDocumentationFeedback;
use App\Models\ErpDocumentationVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentationCenterApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_readers_do_not_receive_internal_feedback_or_version_history(): void
    {
        $staff = User::factory()->create(['role' => 'STAFF']);
        $owner = User::factory()->create(['role' => 'OWNER']);

        $article = ErpDocumentation::create([
            'slug' => 'staff-guide',
            'title' => 'Staff Guide',
            'summary' => 'Published guide',
            'body_markdown' => '# Current guide',
            'minimum_role' => 'STAFF',
            'publication_status' => 'published',
            'current_version' => 2,
            'published_at' => now(),
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        ErpDocumentationVersion::create([
            'documentation_id' => $article->id,
            'version' => 1,
            'title' => 'Previous draft',
            'summary' => 'Internal revision',
            'body_markdown' => 'Internal historical content',
            'change_summary' => ['reason' => 'Internal revision'],
            'created_by' => $owner->id,
        ]);

        ErpDocumentationFeedback::create([
            'documentation_id' => $article->id,
            'user_id' => $owner->id,
            'was_helpful' => false,
            'comment' => 'Internal feedback comment',
        ]);

        $response = $this->actingAs($staff)
            ->getJson('/api/v1/documentation/' . $article->slug)
            ->assertOk()
            ->assertJsonPath('data.article.slug', 'staff-guide')
            ->assertJsonPath('data.article.body_markdown', '# Current guide')
            ->assertJsonMissingPath('data.article.versions')
            ->assertJsonMissingPath('data.article.feedback');

        $this->assertStringNotContainsString('Internal feedback comment', $response->getContent());
        $this->assertStringNotContainsString('Internal historical content', $response->getContent());
    }

    public function test_feedback_is_rejected_for_articles_without_a_publication_timestamp(): void
    {
        $staff = User::factory()->create(['role' => 'STAFF']);
        $owner = User::factory()->create(['role' => 'OWNER']);

        $article = ErpDocumentation::create([
            'slug' => 'not-released-guide',
            'title' => 'Not Released Guide',
            'summary' => 'Should remain hidden',
            'body_markdown' => '# Hidden',
            'minimum_role' => 'STAFF',
            'publication_status' => 'published',
            'published_at' => null,
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $this->actingAs($staff)
            ->postJson('/api/v1/documentation/' . $article->id . '/feedback', [
                'was_helpful' => true,
                'comment' => 'Attempt to submit feedback on a hidden article',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('erp_documentation_feedback', [
            'documentation_id' => $article->id,
            'user_id' => $staff->id,
        ]);
    }

}
