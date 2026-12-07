<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\WorkloadActivity;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DepartmentAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_database_seeder_sets_up_two_roles_and_the_four_confirmed_departments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame([
            'Emergency Department',
            'General Medical Ward',
            'Intensive Care Unit (ICU)',
            'Surgical Ward',
        ], Department::query()->orderBy('name')->pluck('name')->all());

        $superAdmin = User::query()->where('email', 'superadmin@wisn.org')->firstOrFail();
        $admin = User::query()->where('email', 'admin@wisn.org')->firstOrFail();

        $this->assertTrue($superAdmin->isSuperAdmin());
        $this->assertTrue($superAdmin->is_admin);
        $this->assertFalse($admin->isSuperAdmin());
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('password', $superAdmin->password));
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertDatabaseCount('users', 2);
        $this->assertSame(1, User::query()->where('is_super_admin', true)->count());
    }

    public function test_regular_admin_can_manage_activities_but_cannot_mutate_departments(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'is_super_admin' => false])->save();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Add Department')
            ->assertDontSee('Add First Department');
        $this->actingAs($admin)
            ->get(route('operations.index'))
            ->assertOk()
            ->assertDontSee('Add a nursing unit');

        $department = $this->createDepartment();
        $activity = $department->activities()->create([
            'activity_name' => 'Nursing assessment',
            'activity_type' => 'health_service',
            'time_standard_hours' => 0.5,
            'annual_volume' => 200,
        ]);

        $this->actingAs($admin)
            ->get(route('departments.index'))
            ->assertOk()
            ->assertSee($department->name)
            ->assertDontSee('Add Department')
            ->assertDontSee('Edit')
            ->assertDontSee('Delete');

        $departmentPayload = $this->departmentPayload();
        $this->actingAs($admin)->get(route('departments.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('departments.store'), $departmentPayload)->assertForbidden();
        $this->actingAs($admin)->get(route('departments.edit', $department))->assertForbidden();
        $this->actingAs($admin)->put(route('departments.update', $department), $departmentPayload)->assertForbidden();
        $this->actingAs($admin)->delete(route('departments.destroy', $department))->assertForbidden();

        $this->assertCanManageActivities($admin, $department, $activity);
        $this->assertDatabaseCount('departments', 1);
        $this->assertDatabaseCount('workload_activities', 1);
        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'General Medical Ward']);
    }

    public function test_regular_user_can_manage_activities_but_cannot_manage_departments(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->isSuperAdmin());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Add Department')
            ->assertDontSee('Add First Department');
        $this->actingAs($user)
            ->get(route('operations.index'))
            ->assertOk()
            ->assertDontSee('Add a nursing unit');

        $department = $this->createDepartment();
        $activity = $department->activities()->create([
            'activity_name' => 'Nursing assessment',
            'activity_type' => 'health_service',
            'time_standard_hours' => 0.5,
            'annual_volume' => 200,
        ]);

        $this->actingAs($user)
            ->get(route('departments.index'))
            ->assertOk()
            ->assertSee($department->name)
            ->assertDontSee('Add Department')
            ->assertDontSee('Edit')
            ->assertDontSee('Delete');

        $departmentPayload = $this->departmentPayload();
        $this->actingAs($user)->get(route('departments.create'))->assertForbidden();
        $this->actingAs($user)->post(route('departments.store'), $departmentPayload)->assertForbidden();
        $this->actingAs($user)->get(route('departments.edit', $department))->assertForbidden();
        $this->actingAs($user)->put(route('departments.update', $department), $departmentPayload)->assertForbidden();
        $this->actingAs($user)->delete(route('departments.destroy', $department))->assertForbidden();

        $this->assertCanManageActivities($user, $department, $activity);
        $this->assertDatabaseCount('departments', 1);
        $this->assertDatabaseCount('workload_activities', 1);
        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'General Medical Ward']);
    }

    public function test_super_admin_can_manage_departments_and_their_workload_activities(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->forceFill(['is_admin' => true, 'is_super_admin' => true])->save();

        $this->actingAs($superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Add First Department');
        $this->actingAs($superAdmin)
            ->get(route('operations.index'))
            ->assertOk()
            ->assertSee('Add a nursing unit');

        $this->actingAs($superAdmin)
            ->get(route('departments.create'))
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get(route('departments.index'))
            ->assertOk()
            ->assertSee('Add First Department');

        $this->actingAs($superAdmin)
            ->post(route('departments.store'), $this->departmentPayload())
            ->assertRedirect(route('departments.index'));

        $department = Department::query()->where('name', 'Temporary Ward')->firstOrFail();
        $this->actingAs($superAdmin)
            ->get(route('departments.index'))
            ->assertOk()
            ->assertSee('Add Department')
            ->assertSee('Edit')
            ->assertSee('Delete');

        $updatedDepartment = array_merge($this->departmentPayload(), ['name' => 'Updated Temporary Ward']);

        $this->actingAs($superAdmin)
            ->get(route('departments.edit', $department))
            ->assertOk();
        $this->actingAs($superAdmin)
            ->put(route('departments.update', $department), $updatedDepartment)
            ->assertRedirect(route('departments.index'));

        $department->refresh();
        $this->assertSame('Updated Temporary Ward', $department->name);

        $this->actingAs($superAdmin)
            ->get(route('activities.index', $department))
            ->assertOk()
            ->assertSee('Add New Activity');

        $activityPayload = [
            'activity_name' => 'Nursing assessment',
            'activity_type' => 'health_service',
            'time_standard_hours' => 0.5,
            'annual_volume' => 200,
        ];
        $this->actingAs($superAdmin)
            ->post(route('activities.store', $department), $activityPayload)
            ->assertRedirect(route('activities.index', $department->id));

        $activity = $department->activities()->firstOrFail();
        $this->actingAs($superAdmin)->get(route('activities.edit', [$department, $activity]))->assertOk();
        $this->actingAs($superAdmin)
            ->put(route('activities.update', [$department, $activity]), [
                'activity_name' => 'Updated nursing assessment',
                'activity_type' => 'health_service',
                'time_standard_hours' => 0.75,
                'annual_volume' => 250,
            ])
            ->assertRedirect(route('activities.index', $department->id));

        $this->assertDatabaseHas('workload_activities', [
            'id' => $activity->id,
            'activity_name' => 'Updated nursing assessment',
        ]);
        $this->actingAs($superAdmin)
            ->get(route('activities.index', $department))
            ->assertOk()
            ->assertSee('Add New Activity')
            ->assertSee('Edit')
            ->assertSee('Delete');

        $this->actingAs($superAdmin)
            ->delete(route('activities.destroy', [$department, $activity]))
            ->assertRedirect(route('activities.index', $department->id));
        $this->actingAs($superAdmin)
            ->delete(route('departments.destroy', $department))
            ->assertRedirect(route('departments.index'));

        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
    }

    public function test_admin_user_seeder_is_repeatable_and_assigns_the_expected_access_flags(): void
    {
        app(AdminUserSeeder::class)->run();
        app(AdminUserSeeder::class)->run();

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('users', [
            'email' => 'superadmin@wisn.org',
            'is_admin' => true,
            'is_super_admin' => true,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'admin@wisn.org',
            'is_admin' => true,
            'is_super_admin' => false,
        ]);
    }

    private function assertCanManageActivities(User $user, Department $department, WorkloadActivity $existingActivity): void
    {
        $this->actingAs($user)
            ->get(route('activities.index', $department))
            ->assertOk()
            ->assertSee($existingActivity->activity_name)
            ->assertSee('Add New Activity')
            ->assertSee('Save Activity')
            ->assertSee('Edit')
            ->assertSee('Delete')
            ->assertDontSee('read-only');

        $this->actingAs($user)
            ->post(route('activities.store', $department), [
                'activity_name' => 'Medication round',
                'activity_type' => 'health_service',
                'time_standard_hours' => 0.25,
                'annual_volume' => 100,
            ])
            ->assertRedirect(route('activities.index', $department->id));

        $newActivity = $department->activities()
            ->where('activity_name', 'Medication round')
            ->firstOrFail();
        $this->actingAs($user)
            ->get(route('activities.edit', [$department, $newActivity]))
            ->assertOk();

        $this->actingAs($user)
            ->put(route('activities.update', [$department, $newActivity]), [
                'activity_name' => 'Updated medication round',
                'activity_type' => 'health_service',
                'time_standard_hours' => 0.5,
                'annual_volume' => 150,
            ])
            ->assertRedirect(route('activities.index', $department->id));

        $this->assertDatabaseHas('workload_activities', [
            'id' => $newActivity->id,
            'activity_name' => 'Updated medication round',
        ]);

        $this->actingAs($user)
            ->delete(route('activities.destroy', [$department, $newActivity]))
            ->assertRedirect(route('activities.index', $department->id));

        $this->assertDatabaseMissing('workload_activities', ['id' => $newActivity->id]);
        $this->assertDatabaseHas('workload_activities', [
            'id' => $existingActivity->id,
            'activity_name' => $existingActivity->activity_name,
        ]);
    }

    private function createDepartment(): Department
    {
        return Department::create($this->departmentPayload([
            'name' => 'General Medical Ward',
            'type' => 'Inpatient - Standard',
            'operational_unit_type' => 'general_ward',
        ]));
    }

    private function departmentPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Temporary Ward',
            'type' => 'Inpatient - Standard',
            'operational_unit_type' => 'general_ward',
            'current_staff' => 2,
            'working_days_per_year' => 260,
            'public_holidays' => 13,
            'annual_leave_days' => 18,
            'sick_leave_days' => 12,
            'training_days' => 5,
            'working_hours_per_day' => 8,
        ], $overrides);
    }
}
