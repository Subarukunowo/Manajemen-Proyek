<?php

namespace Tests\Feature;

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
use App\Services\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class WebProjectWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        $this->user = User::create([
            'name' => 'Regular User',
            'email' => 'user@test.com',
            'password' => Hash::make('password'),
            'role' => 'user',
        ]);
    }

    public function test_admin_and_user_project_crud_and_dashboard(): void
    {
        // Empty dashboard
        $this->actingAs($this->user)->get('/')->assertOk();

        // Non-admin forbidden on create/store/edit/update/destroy
        $this->actingAs($this->user)->get('/projects/create')->assertStatus(403);
        $this->actingAs($this->user)->post('/projects', [
            'nama' => 'Forbidden',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-02-01',
            'anggaran' => 1000,
        ])->assertStatus(403);

        // Admin create & store
        $this->actingAs($this->admin)->get('/projects/create')->assertOk();
        $res = $this->actingAs($this->admin)->post('/projects', [
            'nama' => 'Proyek Utama',
            'deskripsi' => 'Deskripsi proyek',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 10000000,
        ]);
        $project = Project::where('nama', 'Proyek Utama')->firstOrFail();
        $res->assertRedirect("/projects/{$project->id}");

        // Index with & without status filter
        $this->actingAs($this->user)->get('/projects')->assertOk();
        $this->actingAs($this->user)->get('/projects?status=Active')->assertOk();

        // Show
        $this->actingAs($this->user)->get("/projects/{$project->id}")->assertOk();

        // Non-admin edit/update/destroy forbidden
        $this->actingAs($this->user)->get("/projects/{$project->id}/edit")->assertStatus(403);
        $this->actingAs($this->user)->put("/projects/{$project->id}", [
            'nama' => 'Hack',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000,
        ])->assertStatus(403);
        $this->actingAs($this->user)->delete("/projects/{$project->id}")->assertStatus(403);

        // Admin edit & update
        $this->actingAs($this->admin)->get("/projects/{$project->id}/edit")->assertOk();
        $this->actingAs($this->admin)->put("/projects/{$project->id}", [
            'nama' => 'Proyek Utama Revisi',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 12000000,
        ])->assertRedirect("/projects/{$project->id}");

        // Populated dashboard
        $this->actingAs($this->admin)->get('/')->assertOk();

        // Admin destroy
        $this->actingAs($this->admin)->delete("/projects/{$project->id}")
            ->assertRedirect('/projects');
        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    public function test_web_project_store_exception_branch(): void
    {
        $mock = Mockery::mock(ProjectService::class);
        $mock->shouldReceive('create')->once()->andThrow(new \RuntimeException('DB error'));
        $this->app->instance(ProjectService::class, $mock);

        $this->actingAs($this->admin)->post('/projects', [
            'nama' => 'Gagal',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-02-01',
            'anggaran' => 1000,
        ])->assertSessionHasErrors('general');
    }

    public function test_web_phases_tasks_and_gantt_workflow(): void
    {
        $project = Project::create([
            'kode' => 'PRJ-2026-101',
            'nama' => 'Proyek Modul A',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 5000000,
            'created_by' => $this->admin->id,
        ]);

        // Phases
        $this->actingAs($this->admin)->get("/projects/{$project->id}/phases")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/phases", [
            'nama' => 'Inisiasi',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-02-01',
        ])->assertRedirect("/projects/{$project->id}/phases");

        $phase = ProjectPhase::where('project_id', $project->id)->firstOrFail();

        $this->actingAs($this->admin)->put("/projects/{$project->id}/phases/{$phase->id}", [
            'nama' => 'Inisiasi Revisi',
            'urutan' => 1,
            'status' => 'Pending',
        ])->assertRedirect("/projects/{$project->id}/phases");

        // Tasks
        $this->actingAs($this->admin)->get("/projects/{$project->id}/tasks")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/tasks", [
            'nama' => 'Setup Server',
            'phase_id' => $phase->id,
            'tanggal_mulai' => '2026-01-02',
            'tanggal_selesai' => '2026-01-10',
            'prioritas' => 'High',
            'assigned_to' => $this->admin->id,
        ])->assertRedirect("/projects/{$project->id}/tasks");

        $task = ProjectTask::where('project_id', $project->id)->firstOrFail();

        // Update task -> On_Progress -> Completed -> Pending rollup branches
        $this->actingAs($this->admin)->put("/projects/{$project->id}/tasks/{$task->id}", [
            'nama' => 'Setup Server 50%',
            'phase_id' => $phase->id,
            'prioritas' => 'High',
            'status' => 'In_Progress',
            'persen_selesai' => 50,
        ])->assertRedirect("/projects/{$project->id}/tasks");
        $this->assertEquals('On_Progress', $phase->fresh()->status);

        $this->actingAs($this->admin)->put("/projects/{$project->id}/tasks/{$task->id}", [
            'nama' => 'Setup Server 100%',
            'phase_id' => $phase->id,
            'prioritas' => 'High',
            'status' => 'Done',
            'persen_selesai' => 100,
        ])->assertRedirect("/projects/{$project->id}/tasks");
        $this->assertEquals('Completed', $phase->fresh()->status);

        $this->actingAs($this->admin)->put("/projects/{$project->id}/tasks/{$task->id}", [
            'nama' => 'Setup Server 0%',
            'phase_id' => $phase->id,
            'prioritas' => 'Low',
            'status' => 'Todo',
            'persen_selesai' => 0,
        ])->assertRedirect("/projects/{$project->id}/tasks");
        $this->assertEquals('Pending', $phase->fresh()->status);

        // Gantt
        $this->actingAs($this->admin)->get("/projects/{$project->id}/gantt")->assertOk();
        $this->actingAs($this->admin)->get("/projects/{$project->id}/gantt?phase={$phase->id}")->assertOk();

        // Delete task and phase
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/tasks/{$task->id}")
            ->assertRedirect("/projects/{$project->id}/tasks");
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/phases/{$phase->id}")
            ->assertRedirect("/projects/{$project->id}/phases");
    }

    public function test_web_budget_risk_change_kurvas_milestone_resource_outsourcing_workflow(): void
    {
        $project = Project::create([
            'kode' => 'PRJ-2026-102',
            'nama' => 'Proyek Modul B',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 20000000,
            'created_by' => $this->admin->id,
        ]);

        $phase = ProjectPhase::create([
            'project_id' => $project->id,
            'nama' => 'Eksekusi',
            'urutan' => 1,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-03-01',
            'status' => 'On_Progress',
        ]);

        $task = ProjectTask::create([
            'project_id' => $project->id,
            'phase_id' => $phase->id,
            'nama' => 'Task Resource',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-01-15',
            'persen_selesai' => 40,
            'status' => 'In_Progress',
            'prioritas' => 'Medium',
        ]);

        // Budget
        $this->actingAs($this->admin)->get("/projects/{$project->id}/budget")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/budget", [
            'kategori' => 'Infrastruktur',
            'anggaran' => 5000000,
            'realisasi' => 2000000,
            'keterangan' => 'Server',
        ])->assertRedirect("/projects/{$project->id}/budget");
        $budget = ProjectBudget::where('project_id', $project->id)->firstOrFail();

        $this->actingAs($this->admin)->put("/projects/{$project->id}/budget/{$budget->id}", [
            'kategori' => 'Infrastruktur Cloud',
            'anggaran' => 99999999, // harus diabaikan controller
            'realisasi' => 3000000,
        ])->assertRedirect("/projects/{$project->id}/budget");
        $this->assertEquals(5000000.0, (float) $budget->fresh()->anggaran);
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/budget/{$budget->id}")
            ->assertRedirect("/projects/{$project->id}/budget");

        // Risks
        $this->actingAs($this->admin)->get("/projects/{$project->id}/risks")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/risks", [
            'deskripsi_risiko' => 'Keterlambatan vendor',
            'probabilitas' => 'High',
            'dampak' => 'High',
            'mitigasi' => 'Backup vendor',
            'status' => 'Identified',
            'assigned_to' => $this->admin->id,
        ])->assertRedirect("/projects/{$project->id}/risks");
        $risk = ProjectRisk::where('project_id', $project->id)->firstOrFail();
        $this->assertEquals(9, $risk->skor_risiko);

        $this->actingAs($this->admin)->put("/projects/{$project->id}/risks/{$risk->id}", [
            'deskripsi_risiko' => 'Keterlambatan vendor revisi',
            'probabilitas' => 'Low',
            'dampak' => 'Medium',
            'status' => 'Mitigated',
        ])->assertRedirect("/projects/{$project->id}/risks");
        $this->assertEquals(2, $risk->fresh()->skor_risiko);
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/risks/{$risk->id}")
            ->assertRedirect("/projects/{$project->id}/risks");

        // Changes
        $this->actingAs($this->admin)->get("/projects/{$project->id}/changes")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/changes", [
            'judul' => 'Tambah Modul Laporan',
            'deskripsi' => 'Export PDF',
            'dampak' => 'Medium',
            'biaya_perubahan' => 1500000,
        ])->assertRedirect("/projects/{$project->id}/changes");
        $change = ProjectChange::where('project_id', $project->id)->firstOrFail();

        $this->actingAs($this->admin)->put("/projects/{$project->id}/changes/{$change->id}", [
            'judul' => 'Tambah Modul Laporan v2',
            'dampak' => 'High',
            'status' => 'Pending',
            'biaya_perubahan' => 2000000,
        ])->assertRedirect("/projects/{$project->id}/changes");
        $this->actingAs($this->admin)->patch("/projects/{$project->id}/changes/{$change->id}/approve")
            ->assertRedirect("/projects/{$project->id}/changes");
        $this->assertEquals('Approved', $change->fresh()->status);
        $this->actingAs($this->admin)->patch("/projects/{$project->id}/changes/{$change->id}/reject")
            ->assertRedirect("/projects/{$project->id}/changes");
        $this->assertEquals('Rejected', $change->fresh()->status);
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/changes/{$change->id}")
            ->assertRedirect("/projects/{$project->id}/changes");

        // Kurva-S
        $this->actingAs($this->admin)->get("/projects/{$project->id}/kurvas")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/kurvas", [
            'periode' => '2026-02-01',
            'rencana_kumulatif' => 25,
            'realisasi_kumulatif' => 20,
        ])->assertRedirect("/projects/{$project->id}/kurvas");

        // Duplicate periode rejected
        $this->actingAs($this->admin)->post("/projects/{$project->id}/kurvas", [
            'periode' => '2026-02-01',
            'rencana_kumulatif' => 30,
            'realisasi_kumulatif' => 25,
        ])->assertSessionHasErrors('periode');

        $kurva = ProjectKurvaS::where('project_id', $project->id)->firstOrFail();
        $this->actingAs($this->admin)->put("/projects/{$project->id}/kurvas/{$kurva->id}", [
            'periode' => '2026-02-01',
            'rencana_kumulatif' => 35,
            'realisasi_kumulatif' => 30,
        ])->assertRedirect("/projects/{$project->id}/kurvas");

        $this->actingAs($this->admin)->post("/projects/{$project->id}/kurvas/snapshot", [
            'periode' => '2026-03-01',
            'rencana_kumulatif' => 50,
        ])->assertRedirect("/projects/{$project->id}/kurvas");
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/kurvas/{$kurva->id}")
            ->assertRedirect("/projects/{$project->id}/kurvas");

        // Milestones
        $this->actingAs($this->admin)->get("/projects/{$project->id}/milestones")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/milestones", [
            'nama' => 'Go Live',
            'tanggal_target' => '2026-06-01',
            'status' => 'Pending',
        ])->assertRedirect("/projects/{$project->id}/milestones");
        $milestone = ProjectMilestone::where('project_id', $project->id)->firstOrFail();
        $this->actingAs($this->admin)->put("/projects/{$project->id}/milestones/{$milestone->id}", [
            'nama' => 'Go Live Final',
            'tanggal_target' => '2026-06-01',
            'tanggal_aktual' => '2026-06-01',
            'status' => 'Achieved',
        ])->assertRedirect("/projects/{$project->id}/milestones");
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertRedirect("/projects/{$project->id}/milestones");

        // Resources
        $this->actingAs($this->admin)->get("/projects/{$project->id}/resources")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/resources", [
            'nama_resource' => 'Cloud Server',
            'tipe' => 'Equipment',
            'task_id' => $task->id,
            'jumlah' => 2,
            'satuan' => 'Unit',
            'biaya_satuan' => 1500000,
        ])->assertRedirect("/projects/{$project->id}/resources");
        $resource = ProjectResource::where('project_id', $project->id)->firstOrFail();
        $this->assertEquals(3000000.0, (float) $resource->total_biaya);
        $this->actingAs($this->admin)->put("/projects/{$project->id}/resources/{$resource->id}", [
            'nama_resource' => 'Cloud Server Pro',
            'tipe' => 'Equipment',
            'task_id' => $task->id,
            'jumlah' => 3,
            'satuan' => 'Unit',
            'biaya_satuan' => 1500000,
        ])->assertRedirect("/projects/{$project->id}/resources");
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/resources/{$resource->id}")
            ->assertRedirect("/projects/{$project->id}/resources");

        // Outsourcing
        $this->actingAs($this->admin)->get("/projects/{$project->id}/outsourcing")->assertOk();
        $this->actingAs($this->admin)->post("/projects/{$project->id}/outsourcing", [
            'nama_vendor' => 'PT Mitra Jaya',
            'lingkup_kerja' => 'Penetration Testing',
            'nilai_kontrak' => 25000000,
            'tanggal_mulai' => '2026-02-01',
            'tanggal_selesai' => '2026-03-01',
            'status' => 'Active',
            'persen_selesai' => 20,
        ])->assertRedirect("/projects/{$project->id}/outsourcing");
        $vendor = ProjectOutsourcing::where('project_id', $project->id)->firstOrFail();
        $this->actingAs($this->admin)->put("/projects/{$project->id}/outsourcing/{$vendor->id}", [
            'nama_vendor' => 'PT Mitra Jaya Abadi',
            'lingkup_kerja' => 'Full Security Audit',
            'nilai_kontrak' => 30000000,
            'tanggal_mulai' => '2026-02-01',
            'tanggal_selesai' => '2026-04-01',
            'status' => 'Completed',
            'persen_selesai' => 100,
        ])->assertRedirect("/projects/{$project->id}/outsourcing");
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/outsourcing/{$vendor->id}")
            ->assertRedirect("/projects/{$project->id}/outsourcing");
    }

    public function test_web_roles_and_members_workflow(): void
    {
        $project = Project::create([
            'kode' => 'PRJ-2026-103',
            'nama' => 'Proyek Tim & Peran',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 5000000,
            'created_by' => $this->admin->id,
        ]);

        // Index roles seeds 5 default roles
        $this->actingAs($this->admin)->get("/projects/{$project->id}/roles")->assertOk();
        $this->assertEquals(5, $project->roles()->count());

        // Non-admin cannot store/update/destroy roles or members
        $this->actingAs($this->user)->post("/projects/{$project->id}/roles", [
            'nama' => 'QA',
            'warna' => '#ff0000',
        ])->assertStatus(403);

        // Admin adds custom role
        $this->actingAs($this->admin)->post("/projects/{$project->id}/roles", [
            'nama' => 'QA_Engineer',
            'warna' => '#10b981',
            'deskripsi' => 'Quality Assurance',
        ])->assertRedirect("/projects/{$project->id}/roles");
        $customRole = ProjectRole::where('project_id', $project->id)->where('nama', 'QA_Engineer')->firstOrFail();

        // Update default role (name ignored) and custom role
        $defaultRole = ProjectRole::where('project_id', $project->id)->where('is_default', true)->firstOrFail();
        $this->actingAs($this->user)->put("/projects/{$project->id}/roles/{$defaultRole->id}", [
            'nama' => 'Hacked',
            'warna' => '#000000',
        ])->assertStatus(403);
        $this->actingAs($this->admin)->put("/projects/{$project->id}/roles/{$defaultRole->id}", [
            'nama' => 'AttemptRename',
            'warna' => '#111111',
            'deskripsi' => 'Updated desc',
        ])->assertRedirect("/projects/{$project->id}/roles");
        $this->assertNotEquals('AttemptRename', $defaultRole->fresh()->nama);

        // Cannot delete default role
        $this->actingAs($this->user)->delete("/projects/{$project->id}/roles/{$defaultRole->id}")->assertStatus(403);
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/roles/{$defaultRole->id}")
            ->assertSessionHasErrors('general');

        // Members index (also covers empty-roles seed check on fresh project)
        $this->actingAs($this->admin)->get("/projects/{$project->id}/members")->assertOk();
        $this->actingAs($this->user)->post("/projects/{$project->id}/members", [
            'user_id' => $this->user->id,
            'peran' => 'Developer',
        ])->assertStatus(403);

        // Invalid role rejected
        $this->actingAs($this->admin)->post("/projects/{$project->id}/members", [
            'user_id' => $this->user->id,
            'peran' => 'NonExistentRole',
        ])->assertSessionHasErrors('peran');

        // Assign custom role QA_Engineer
        $this->actingAs($this->admin)->post("/projects/{$project->id}/members", [
            'user_id' => $this->user->id,
            'peran' => 'QA_Engineer',
            'tanggal_bergabung' => '2026-01-05',
        ])->assertRedirect("/projects/{$project->id}/members");

        // Duplicate member rejected
        $this->actingAs($this->admin)->post("/projects/{$project->id}/members", [
            'user_id' => $this->user->id,
            'peran' => 'Developer',
        ])->assertSessionHasErrors('user_id');

        // Cannot delete role while in use by member
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/roles/{$customRole->id}")
            ->assertSessionHasErrors('general');

        $memberRecord = ProjectMember::where('project_id', $project->id)->where('user_id', $this->user->id)->firstOrFail();

        // Update member role
        $this->actingAs($this->user)->put("/projects/{$project->id}/members/{$memberRecord->id}", [
            'peran' => 'Developer',
        ])->assertStatus(403);
        $this->actingAs($this->admin)->put("/projects/{$project->id}/members/{$memberRecord->id}", [
            'peran' => 'InvalidRole',
        ])->assertSessionHasErrors('peran');
        $this->actingAs($this->admin)->put("/projects/{$project->id}/members/{$memberRecord->id}", [
            'peran' => 'Developer',
        ])->assertRedirect("/projects/{$project->id}/members");

        // Now custom role can be deleted
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/roles/{$customRole->id}")
            ->assertRedirect("/projects/{$project->id}/roles");

        // Delete member
        $this->actingAs($this->user)->delete("/projects/{$project->id}/members/{$memberRecord->id}")->assertStatus(403);
        $this->actingAs($this->admin)->delete("/projects/{$project->id}/members/{$memberRecord->id}")
            ->assertRedirect("/projects/{$project->id}/members");

        // Role limit 15 check
        for ($i = 1; $i <= 10; $i++) {
            ProjectRole::create([
                'project_id' => $project->id,
                'nama' => "ExtraRole_{$i}",
                'warna' => '#334155',
                'is_default' => false,
            ]);
        }
        $this->actingAs($this->admin)->post("/projects/{$project->id}/roles", [
            'nama' => 'Role16',
            'warna' => '#000000',
        ])->assertSessionHasErrors('nama');

        // Fresh project triggers WebMemberController@index default roles seeding
        $freshProject = Project::create([
            'kode' => 'PRJ-2026-104',
            'nama' => 'Proyek Fresh',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000000,
            'created_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)->get("/projects/{$freshProject->id}/members")->assertOk();
        $this->assertEquals(5, $freshProject->roles()->count());
    }
}
