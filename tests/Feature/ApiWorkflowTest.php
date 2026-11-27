<?php

namespace Tests\Feature;

use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectResourceController;
use App\Http\Requests\Member\StoreMemberRequest;
use App\Http\Requests\Member\UpdateMemberRequest;
use App\Http\Requests\Resource\StoreResourceRequest;
use App\Http\Requests\Resource\UpdateResourceRequest;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProjectTask;
use App\Models\User;
use App\Services\ProjectMemberService;
use App\Services\ProjectResourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'API Admin',
            'email' => 'api@test.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
        ]);
    }

    public function test_api_token_issue_and_revoke(): void
    {
        // Unauthenticated fails
        $this->getJson('/api/projects')->assertStatus(401);

        // Wrong credentials
        $this->postJson('/api/auth/token', [
            'email' => 'api@test.com',
            'password' => 'wrong',
        ])->assertStatus(401);

        // Issue token
        $res = $this->postJson('/api/auth/token', [
            'email' => 'api@test.com',
            'password' => 'secret123',
            'device_name' => 'phpunit',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);

        $token = $res->json('token');

        // Use token
        $this->withToken($token)->getJson('/api/projects')->assertOk();

        // Revoke token
        $this->withToken($token)->deleteJson('/api/auth/token')
            ->assertOk()
            ->assertJson(['message' => 'Token berhasil di-revoke.']);
    }

    public function test_api_all_project_and_nested_module_endpoints(): void
    {
        $token = $this->admin->createToken('test')->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}"];

        // Projects CRUD
        $projectRes = $this->withHeaders($headers)->postJson('/api/projects', [
            'nama' => 'API Project',
            'deskripsi' => 'Via API',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 50000000,
        ])->assertStatus(201);
        $projectId = $projectRes->json('data.id');

        $this->withHeaders($headers)->getJson('/api/projects')->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}", ['nama' => 'API Project v2'])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/status", ['status' => 'Active'])->assertOk();

        // Phases
        $phase1 = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/phases", [
            'nama' => 'Phase 1',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-03-01',
        ])->assertStatus(201)->json('data.id');

        $phase2 = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/phases", [
            'nama' => 'Phase 2',
            'tanggal_mulai' => '2026-03-02',
            'tanggal_selesai' => '2026-06-01',
        ])->assertStatus(201)->json('data.id');

        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/phases")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/phases/{$phase1}", ['nama' => 'Phase 1 Updated'])->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/phases/reorder?ordered_ids[]={$phase2}&ordered_ids[]={$phase1}")->assertOk();

        // Tasks
        $taskId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/tasks", [
            'phase_id' => $phase1,
            'nama' => 'API Task',
            'tanggal_mulai' => '2026-01-02',
            'tanggal_selesai' => '2026-01-12',
            'prioritas' => 'High',
            'assigned_to' => $this->admin->id,
        ])->assertStatus(201)->json('data.id');

        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/tasks?status=Todo&prioritas=High&assigned_to={$this->admin->id}")->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/tasks/tree")->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/tasks/{$phase1}/by-phase")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/tasks/{$taskId}", ['nama' => 'API Task v2'])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/tasks/{$taskId}/progress", ['persen_selesai' => 75])->assertOk();

        // Budget
        $budgetId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/budget", [
            'kategori' => 'Hardware',
            'anggaran' => 10000000,
            'realisasi' => 4000000,
        ])->assertStatus(201)->json('data.id');
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/budget")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/budget/{$budgetId}", ['realisasi' => 5000000])->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/budget/{$budgetId}")->assertOk();

        // Risks
        $riskId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/risks", [
            'deskripsi_risiko' => 'Downtime',
            'probabilitas' => 'High',
            'dampak' => 'High',
        ])->assertStatus(201)->json('data.id');
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/risks?status=Identified")->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/risks/critical")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/risks/{$riskId}", ['mitigasi' => 'Failover'])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/risks/{$riskId}/status", ['status' => 'Mitigated'])->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/risks/{$riskId}")->assertOk();

        // Changes
        $changeId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/changes", [
            'judul' => 'Scope Add',
            'deskripsi' => 'Add API logs',
            'dampak' => 'Low',
            'biaya_perubahan' => 1000000,
        ])->assertStatus(201)->json('data.id');
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/changes")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/changes/{$changeId}", ['judul' => 'Scope Add v2'])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/changes/{$changeId}/approve")->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/changes/{$changeId}/reject")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/changes/{$changeId}")->assertOk();

        // Kurva-S
        $kurvaId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/kurva-s", [
            'periode' => '2026-01-31',
            'rencana_kumulatif' => 20,
            'realisasi_kumulatif' => 15,
        ])->assertStatus(201)->json('data.id');
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/kurva-s")->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/kurva-s/chart")->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/kurva-s/latest")->assertOk();
        $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/kurva-s/snapshot", [
            'periode' => '2026-02-28',
            'rencana_kumulatif' => 45,
        ])->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/kurva-s/{$kurvaId}")->assertOk();

        // Milestones
        $msId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/milestones", [
            'nama' => 'Kickoff',
            'tanggal_target' => '2026-01-05',
            'status' => 'Pending',
        ])->assertStatus(201)->json('data.id');
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/milestones?status=Pending")->assertOk();
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/milestones/delayed")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/milestones/{$msId}", ['nama' => 'Kickoff Final'])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/milestones/{$msId}/achieve")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/milestones/{$msId}")->assertOk();

        // Outsourcing
        $outId = $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/outsourcing", [
            'nama_vendor' => 'Vendor X',
            'lingkup_kerja' => 'Cabling',
            'nilai_kontrak' => 15000000,
            'tanggal_mulai' => '2026-01-10',
            'tanggal_selesai' => '2026-02-10',
        ])->assertStatus(201)->json('data.id');
        $this->withHeaders($headers)->getJson("/api/projects/{$projectId}/outsourcing?status=Active")->assertOk();
        $this->withHeaders($headers)->putJson("/api/projects/{$projectId}/outsourcing/{$outId}", ['nama_vendor' => 'Vendor X2'])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/outsourcing/{$outId}/progress", ['persen_selesai' => 60])->assertOk();
        $this->withHeaders($headers)->patchJson("/api/projects/{$projectId}/outsourcing/{$outId}/terminate")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/outsourcing/{$outId}")->assertOk();

        // Cleanup tasks, phases, project
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/tasks/{$taskId}")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/phases/{$phase2}")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/phases/{$phase1}")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}")->assertOk();
    }

    public function test_unrouted_api_member_and_resource_controllers_and_requests(): void
    {
        $project = Project::create([
            'kode' => 'PRJ-2026-888',
            'nama' => 'Direct Controller Test',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000000,
            'created_by' => $this->admin->id,
        ]);

        $phase = ProjectPhase::create([
            'project_id' => $project->id,
            'nama' => 'P1',
            'urutan' => 1,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-03-01',
            'status' => 'Pending',
        ]);

        $task = ProjectTask::create([
            'project_id' => $project->id,
            'phase_id' => $phase->id,
            'nama' => 'T1',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-01-10',
            'status' => 'Todo',
            'prioritas' => 'Low',
        ]);

        // ProjectMemberController
        $memberCtrl = new ProjectMemberController(app(ProjectMemberService::class));

        $storeMemberReq = StoreMemberRequest::create('/members', 'POST', [
            'user_id' => $this->admin->id,
            'peran' => 'Owner',
        ]);
        $storeMemberReq->setContainer(app())->setRedirector(app('redirect'));
        $storeMemberReq->validateResolved();
        $storeMemRes = $memberCtrl->store($storeMemberReq, $project->id);
        $this->assertEquals(201, $storeMemRes->getStatusCode());
        $memberId = $storeMemRes->getData(true)['data']['id'];

        $this->assertEquals(200, $memberCtrl->index($project->id)->getStatusCode());

        $updateMemberReq = UpdateMemberRequest::create('/members', 'PUT', ['peran' => 'Project_Manager']);
        $updateMemberReq->setContainer(app())->setRedirector(app('redirect'));
        $updateMemberReq->validateResolved();
        $this->assertEquals(200, $memberCtrl->update($updateMemberReq, $project->id, $memberId)->getStatusCode());
        $this->assertEquals(200, $memberCtrl->destroy($project->id, $memberId)->getStatusCode());

        // ProjectResourceController
        $resCtrl = new ProjectResourceController(app(ProjectResourceService::class));

        $storeResReq = StoreResourceRequest::create('/resources', 'POST', [
            'task_id' => $task->id,
            'nama_resource' => 'Router',
            'tipe' => 'Equipment',
            'jumlah' => 2,
            'satuan' => 'Unit',
            'biaya_satuan' => 500000,
        ]);
        $storeResReq->setContainer(app())->setRedirector(app('redirect'));
        $storeResReq->validateResolved();
        $storeResRes = $resCtrl->store($storeResReq, $project->id);
        $this->assertEquals(201, $storeResRes->getStatusCode());
        $resId = $storeResRes->getData(true)['data']['id'];

        $this->assertEquals(200, $resCtrl->index($project->id)->getStatusCode());

        $updateResReq = UpdateResourceRequest::create('/resources', 'PUT', ['jumlah' => 3]);
        $updateResReq->setContainer(app())->setRedirector(app('redirect'));
        $updateResReq->validateResolved();
        $this->assertEquals(200, $resCtrl->update($updateResReq, $project->id, $resId)->getStatusCode());
        $this->assertEquals(200, $resCtrl->destroy($project->id, $resId)->getStatusCode());
    }
}
