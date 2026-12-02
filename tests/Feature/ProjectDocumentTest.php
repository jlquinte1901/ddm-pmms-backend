<?php

use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function projectDocumentPdf(string $name = 'support.pdf', ?string $content = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        $content ?? "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
    );
}

test('the owning project engineer can upload, list, version, and download project documents', function () {
    seedAccessControl();
    Storage::fake('local');

    $engineer = User::factory()->projectEngineer()->create();
    $project = Project::factory()->ownedBy($engineer)->create();
    $category = DocumentCategory::factory()->restricted()->create();

    Sanctum::actingAs($engineer);

    $created = $this->post(
        "/api/v1/pmms/projects/{$project->id}/documents",
        [
            'category_id' => $category->id,
            'title' => 'Project plan',
            'file' => projectDocumentPdf(),
        ],
        ['Accept' => 'application/json'],
    );

    $created->assertCreated()
        ->assertJsonPath('data.title', 'Project plan')
        ->assertJsonPath('data.project.id', $project->id)
        ->assertJsonPath('data.can_download', true);

    $documentId = $created->json('data.id');

    $this->assertDatabaseHas('documents', [
        'id' => $documentId,
        'project_id' => $project->id,
    ]);

    $this->getJson("/api/v1/pmms/projects/{$project->id}/documents")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.can_download', true);

    $this->post(
        "/api/v1/pmms/projects/{$project->id}/documents/{$documentId}/versions",
        [
            'file' => projectDocumentPdf(
                'support-v2.pdf',
                "%PDF-1.4\n% revised plan\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
            ),
            'change_note' => 'Revised plan.',
        ],
        ['Accept' => 'application/json'],
    )->assertCreated()
        ->assertJsonPath('data.version_number', 2);

    $this->get("/api/v1/pmms/projects/{$project->id}/documents/{$documentId}/download")
        ->assertOk()
        ->assertHeader('x-content-type-options', 'nosniff');
});

test('project documents are hidden from other engineers and upload is owner-only', function () {
    seedAccessControl();
    Storage::fake('local');

    $owner = User::factory()->projectEngineer()->create();
    $other = User::factory()->projectEngineer()->create();
    $project = Project::factory()->ownedBy($owner)->create();
    $category = DocumentCategory::factory()->restricted()->create();

    Document::factory()->forProject($project)->create([
        'category_id' => $category->id,
        'created_by' => $owner->id,
    ]);

    Sanctum::actingAs($other);

    $this->getJson("/api/v1/pmms/projects/{$project->id}/documents")
        ->assertNotFound();

    $this->post(
        "/api/v1/pmms/projects/{$project->id}/documents",
        [
            'category_id' => $category->id,
            'title' => 'Not allowed',
            'file' => projectDocumentPdf(),
        ],
        ['Accept' => 'application/json'],
    )->assertNotFound();
});

test('an admin can view all project documents but cannot upload them', function () {
    seedAccessControl();
    Storage::fake('local');

    $owner = User::factory()->projectEngineer()->create();
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->ownedBy($owner)->create();
    $category = DocumentCategory::factory()->restricted()->create();

    Document::factory()->forProject($project)->create([
        'category_id' => $category->id,
        'created_by' => $owner->id,
    ]);

    Sanctum::actingAs($admin);

    $this->getJson("/api/v1/pmms/projects/{$project->id}/documents")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->post(
        "/api/v1/pmms/projects/{$project->id}/documents",
        [
            'category_id' => $category->id,
            'title' => 'Admin upload',
            'file' => projectDocumentPdf(),
        ],
        ['Accept' => 'application/json'],
    )->assertForbidden();
});
