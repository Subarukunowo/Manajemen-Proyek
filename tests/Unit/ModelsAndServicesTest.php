<?php

namespace Tests\Unit;

use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Requests\Change\StoreChangeRequest;
use App\Http\Requests\KurvaS\StoreKurvaSRequest;
use App\Http\Requests\Phase\StorePhaseRequest;
use App\Http\Requests\Risk\StoreRiskRequest;
use App\Http\Requests\Task\StoreTaskRequest;
use App\Http\Requests\Task\UpdateTaskProgressRequest;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectChange;
use App\Models\ProjectKurvaS;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\ProjectOutsourcing;
use App\Models\ProjectPhase;
use App\Models\ProjectResource;
use App\Models\ProjectRisk;
use App\Models\ProjectRole;
use App\Models\ProjectTask;
use App\Models\User;
use App\Repositories\ProjectMemberRepository;
use App\Repositories\ProjectRepository;
use App\Repositories\ProjectTaskRepository;
use App\Services\ProjectBudgetService;
use App\Services\ProjectResourceService;
use App\Services\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ModelsAndServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_relations_accessors_and_hooks(): void
    {
        $user = User::create([
            'name' => 'Unit User',
            'email' => 'unit@example.com',
            'password' => Hash::make('pass'),
            'role' => 'user',
        ]);

        $this->assertFalse($user->isAdmin());
        $this->assertTrue($user->isUser());

        $project = Project::create([
            'kode' => 'PRJ-2026-001',
            'nama' => 'Unit Project',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000000,
            'created_by' => $user->id,
        ]);

        $phase = ProjectPhase::create([
            'project_id' => $project->id,
            'nama' => 'Phase U',
            'urutan' => 1,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-03-01',
            'status' => 'Pending',
        ]);

        $parentTask = ProjectTask::create([
            'project_id' => $project->id,
            'phase_id' => $phase->id,
            'nama' => 'Parent Task',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-01-11',
            'persen_selesai' => 150, // clamped to 100
            'status' => 'Done',
            'prioritas' => 'High',
            'assigned_to' => $user->id,
        ]);

        $this->assertEquals(100, $parentTask->persen_selesai);
        $this->assertEquals(10, $parentTask->durasi_hari);

        $subTask = ProjectTask::create([
            'project_id' => $project->id,
            'phase_id' => $phase->id,
            'parent_task_id' => $parentTask->id,
            'nama' => 'Sub Task',
            'tanggal_mulai' => '2026-01-02',
            'tanggal_selesai' => '2026-01-05',
            'persen_selesai' => -10, // clamped to 0
            'status' => 'Todo',
            'prioritas' => 'Low',
        ]);
        $this->assertEquals(0, $subTask->persen_selesai);

        $budget = ProjectBudget::create([
            'project_id' => $project->id,
            'kategori' => 'Ops',
            'anggaran' => 500000,
            'realisasi' => 200000,
        ]);
        $this->assertEquals(300000.0, $budget->variansi);
        $this->assertEquals(500000.0, $project->anggaran_budget);
        $this->assertEquals(200000.0, $project->realisasi_budget);

        $risk = ProjectRisk::create([
            'project_id' => $project->id,
            'deskripsi_risiko' => 'Risk',
            'probabilitas' => 'Medium',
            'dampak' => 'High',
            'status' => 'Identified',
            'assigned_to' => $user->id,
        ]);
        $this->assertEquals(6, $risk->skor_risiko);

        $change = ProjectChange::create([
            'project_id' => $project->id,
            'nomor_cr' => 'CR-1-001',
            'judul' => 'CR',
            'deskripsi' => 'CR deskripsi',
            'status' => 'Pending',
            'dampak' => 'Low',
            'requested_by' => $user->id,
            'approved_by' => $user->id,
            'tanggal_request' => '2026-01-01',
        ]);

        $kurva = ProjectKurvaS::create([
            'project_id' => $project->id,
            'periode' => '2026-01-15',
            'rencana_kumulatif' => 30,
            'realisasi_kumulatif' => 35,
            'rencana_periode' => 30,
            'realisasi_periode' => 35,
        ]);
        $this->assertEquals(5.0, $kurva->deviasi);

        $member = ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'peran' => 'Owner',
            'tanggal_bergabung' => '2026-01-01',
        ]);

        $msAchievedLate = ProjectMilestone::create([
            'project_id' => $project->id,
            'nama' => 'M1',
            'tanggal_target' => '2026-01-10',
            'tanggal_aktual' => '2026-01-15',
            'status' => 'Achieved',
        ]);
        $this->assertTrue($msAchievedLate->is_delayed);

        $msDelayed = ProjectMilestone::create([
            'project_id' => $project->id,
            'nama' => 'M2',
            'tanggal_target' => '2026-01-10',
            'status' => 'Delayed',
        ]);
        $this->assertTrue($msDelayed->is_delayed);

        $outsourcing = ProjectOutsourcing::create([
            'project_id' => $project->id,
            'nama_vendor' => 'Vendor',
            'lingkup_kerja' => 'Work',
            'nilai_kontrak' => 100000,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-02-01',
            'status' => 'Active',
            'persen_selesai' => 10,
        ]);

        $resource = ProjectResource::create([
            'project_id' => $project->id,
            'task_id' => $parentTask->id,
            'nama_resource' => 'Dev',
            'tipe' => 'Human',
            'jumlah' => 4,
            'satuan' => 'Hours',
            'biaya_satuan' => 50000,
        ]);
        $this->assertEquals(200000.0, (float) $resource->total_biaya);

        $lightRole = ProjectRole::create([
            'project_id' => $project->id,
            'nama' => 'LightRole',
            'warna' => '#ffffff',
            'is_default' => false,
        ]);
        $darkRole = ProjectRole::create([
            'project_id' => $project->id,
            'nama' => 'DarkRole',
            'warna' => '#000000',
            'is_default' => false,
        ]);
        $this->assertEquals('#000000', $lightRole->text_color);
        $this->assertEquals('#ffffff', $darkRole->text_color);

        $audit = AuditLog::create([
            'user_id' => $user->id,
            'action' => 'test',
        ]);

        // Assert relationships
        $this->assertCount(1, $user->projects);
        $this->assertCount(1, $user->projectMembers);
        $this->assertCount(1, $user->assignedTasks);
        $this->assertCount(1, $user->assignedRisks);
        $this->assertCount(1, $user->requestedChanges);

        $this->assertEquals($user->id, $project->creator->id);
        $this->assertCount(1, $project->outsourcings);
        $this->assertCount(1, $project->resources);

        $this->assertEquals($project->id, $phase->project->id);
        $this->assertCount(2, $phase->tasks);

        $this->assertEquals($project->id, $parentTask->project->id);
        $this->assertEquals($phase->id, $parentTask->phase->id);
        $this->assertEquals($parentTask->id, $subTask->parentTask->id);
        $this->assertCount(1, $parentTask->subTasks);
        $this->assertEquals($user->id, $parentTask->assignee->id);
        $this->assertCount(1, $parentTask->resources);

        $this->assertEquals($project->id, $budget->project->id);
        $this->assertEquals($project->id, $risk->project->id);
        $this->assertEquals($user->id, $risk->assignee->id);
        $this->assertEquals($project->id, $change->project->id);
        $this->assertEquals($user->id, $change->requester->id);
        $this->assertEquals($user->id, $change->approver->id);
        $this->assertEquals($project->id, $kurva->project->id);
        $this->assertEquals($project->id, $member->project->id);
        $this->assertEquals($user->id, $member->user->id);
        $this->assertEquals($project->id, $msDelayed->project->id);
        $this->assertEquals($project->id, $outsourcing->project->id);
        $this->assertEquals($project->id, $resource->project->id);
        $this->assertEquals($parentTask->id, $resource->task->id);
        $this->assertEquals($project->id, $lightRole->project->id);
        $this->assertEquals($user->id, $audit->user->id);

        // AuditLog::record exception branch (null action violates NOT NULL)
        AuditLog::record('ok_action', 'normal');
        $this->assertTrue(AuditLog::where('action', 'ok_action')->exists());
        AuditLog::record('ignored', null, ['action' => null]);
    }

    public function test_remaining_repository_service_and_request_methods(): void
    {
        $user = User::create([
            'name' => 'Repo User',
            'email' => 'repo@example.com',
            'password' => Hash::make('pass'),
            'role' => 'admin',
        ]);

        // ProjectService::create collision protection (existing PRJ-YEAR-001 when count=0+1)
        $year = now()->year;
        $p1 = Project::create([
            'kode' => "PRJ-{$year}-002",
            'nama' => 'Collision Test',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000,
            'created_by' => $user->id,
        ]);
        Project::create([
            'kode' => "PRJ-{$year}-001",
            'nama' => 'Existing 001',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000,
            'created_by' => $user->id,
        ]);
        $p3 = app(ProjectService::class)->create([
            'nama' => 'Generated 003',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000,
        ], $user->id);
        $this->assertEquals("PRJ-{$year}-003", $p3->kode);

        $projectRepo = app(ProjectRepository::class);
        $this->assertCount(3, $projectRepo->all());
        $this->assertNotNull($projectRepo->findByKode($p1->kode));
        $this->assertCount(1, $projectRepo->filterByStatus('Active'));

        $phase = ProjectPhase::create([
            'project_id' => $p1->id,
            'nama' => 'P',
            'urutan' => 1,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-03-01',
            'status' => 'Pending',
        ]);
        $parent = ProjectTask::create([
            'project_id' => $p1->id,
            'phase_id' => $phase->id,
            'nama' => 'Parent',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-01-05',
            'status' => 'Todo',
            'prioritas' => 'Low',
        ]);
        ProjectTask::create([
            'project_id' => $p1->id,
            'phase_id' => $phase->id,
            'parent_task_id' => $parent->id,
            'nama' => 'Child',
            'tanggal_mulai' => '2026-01-02',
            'tanggal_selesai' => '2026-01-04',
            'status' => 'Todo',
            'prioritas' => 'Low',
        ]);
        $taskRepo = app(ProjectTaskRepository::class);
        $this->assertCount(1, $taskRepo->getSubTasks($parent->id));

        ProjectMember::create([
            'project_id' => $p1->id,
            'user_id' => $user->id,
            'peran' => 'Owner',
            'tanggal_bergabung' => '2026-01-01',
        ]);
        $memberRepo = app(ProjectMemberRepository::class);
        $this->assertNotNull($memberRepo->findByUserAndProject($user->id, $p1->id));

        $budget = ProjectBudget::create([
            'project_id' => $p1->id,
            'kategori' => 'Test',
            'anggaran' => 500,
            'realisasi' => 100,
        ]);
        $updatedBudget = app(ProjectBudgetService::class)->updateRealisasi($budget->id, 250);
        $this->assertEquals(250.0, (float) $updatedBudget->realisasi);

        ProjectResource::create([
            'project_id' => $p1->id,
            'task_id' => $parent->id,
            'nama_resource' => 'R1',
            'tipe' => 'Material',
            'jumlah' => 2,
            'satuan' => 'Pcs',
            'biaya_satuan' => 100,
        ]);
        $this->assertCount(1, app(ProjectResourceService::class)->getByTask($parent->id));

        // FormRequest custom messages coverage
        $this->assertNotEmpty((new StoreBudgetRequest)->messages());
        $this->assertNotEmpty((new StoreChangeRequest)->messages());
        $this->assertNotEmpty((new StoreKurvaSRequest)->messages());
        $this->assertNotEmpty((new StorePhaseRequest)->messages());
        $this->assertNotEmpty((new StoreRiskRequest)->messages());
        $this->assertNotEmpty((new StoreTaskRequest)->messages());
        $this->assertNotEmpty((new UpdateTaskProgressRequest)->messages());
    }
}
