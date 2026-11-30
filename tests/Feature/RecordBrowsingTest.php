<?php

namespace Tests\Feature;

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RecordBrowsingTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        DB::table('roles')->insert(['id' => 1, 'name' => 'Administrator', 'code' => 'SUPER_ADMIN']);
        $this->actingAs(User::create([
            'name' => 'Ada Demo Administrator',
            'username' => 'demo-admin',
            'email' => 'admin@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => 1,
            'status' => 'active',
        ]));
        DB::table('departments')->insert(['id' => 1, 'name' => 'Infrastructure', 'code' => 'BIT-INF']);
        DB::table('units')->insert(['id' => 1, 'name' => 'Software', 'code' => 'BIT-INF-SWE', 'department_id' => 1]);
        DB::table('grade_levels')->insert(['id' => 1, 'name' => 'GL 08', 'level_number' => 8]);
        DB::table('designations')->insert([
            ['name' => 'Programme Analyst II', 'code' => 'PA2', 'cadre_name' => 'Programme Analyst Officer Cadre'],
            ['name' => 'Accountant II', 'code' => 'ACC2', 'cadre_name' => 'Accountant Officer Cadre'],
        ]);
        $designationIds = DB::table('designations')->whereIn('code', ['PA2', 'ACC2'])->pluck('id', 'code');
        DB::table('employment_statuses')->insert([
            ['id' => 1, 'name' => 'Active', 'code' => 'ACTIVE'],
            ['id' => 2, 'name' => 'Posted', 'code' => 'POSTED'],
        ]);
        $records = [];
        for ($number = 1; $number <= 120; $number++) {
            $records[] = [
                'staff_number' => sprintf('TEST/%03d', $number),
                'surname' => $number === 120 ? 'BeyondLimit' : 'Officer',
                'first_name' => 'Demo',
                'gender' => $number % 2 ? 'Male' : 'Female',
                'date_of_birth' => '1990-01-01',
                'official_email' => "staff{$number}@example.test",
                'department_id' => 1,
                'unit_id' => 1,
                'designation_id' => $number % 2 ? $designationIds['PA2'] : $designationIds['ACC2'],
                'grade_level_id' => 1,
                'employment_status_id' => $number <= 90 ? 1 : 2,
                'date_of_first_appointment' => '2015-01-01',
                'date_of_present_appointment' => '2022-01-01',
                'expected_retirement_date' => '2050-01-01',
            ];
        }
        DB::table('staff')->insert($records);
    }

    public function test_staff_form_saves_a_record_and_reports_duplicate_employee_numbers(): void
    {
        $payload = [
            'staff_number' => 'TEST/NEW',
            'ogun_employee_number' => 'OG/NEW/001',
            'title' => 'Ms.',
            'surname' => 'NewOfficer',
            'first_name' => 'Demo',
            'middle_name' => '',
            'gender' => 'Female',
            'date_of_birth' => '1994-06-15',
            'official_email' => 'new-officer@example.test',
            'department_id' => 1,
            'unit_id' => 1,
            'designation_id' => DB::table('designations')->where('code', 'PA2')->value('id'),
            'grade_level_id' => 1,
            'step' => 1,
            'employment_status_id' => 1,
            'current_station' => 'BIT Headquarters',
            'date_of_first_appointment' => '2018-09-01',
            'date_of_confirmation' => '',
            'date_of_present_appointment' => '2024-01-15',
        ];
        $this->postJson('/api/v1/staff', $payload)->assertCreated()->assertJsonPath('success', true);
        $this->assertDatabaseHas('staff', ['staff_number' => 'TEST/NEW', 'expected_retirement_date' => '2053-09-01']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'STAFF_CREATED', 'username' => 'demo-admin']);
        $payload['staff_number'] = 'TEST/ANOTHER';
        $payload['official_email'] = 'another-officer@example.test';
        $this->postJson('/api/v1/staff', $payload)->assertUnprocessable()->assertJsonValidationErrors('ogun_employee_number');
        $payload['ogun_employee_number'] = '';
        $payload['current_station'] = '';
        $payload['title'] = '';
        $this->postJson('/api/v1/staff', $payload)->assertCreated();
        $this->assertDatabaseHas('staff', [
            'staff_number' => 'TEST/ANOTHER',
            'current_station' => 'BIT Headquarters, Abeokuta',
            'title' => 'Mr.',
        ]);
    }

    public function test_staff_pagination_reaches_records_beyond_the_old_limit(): void
    {
        $first = $this->getJson('/api/v1/staff?per_page=25')->assertOk()->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.total', 120)->assertJsonPath('meta.last_page', 5);
        $last = $this->getJson('/api/v1/staff?per_page=25&page=5')->assertOk()->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.current_page', 5);
        $this->assertEmpty(array_intersect(array_column($first->json('data'), 'id'), array_column($last->json('data'), 'id')));
        $this->getJson('/api/v1/staff?search=BeyondLimit&search_field=name')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.staff_number', 'TEST/120');
    }

    public function test_staff_filters_are_applied_before_pagination(): void
    {
        $this->getJson('/api/v1/staff?quick_filter=PROGRAM_ANALYST&per_page=10')->assertOk()
            ->assertJsonPath('meta.total', 60)->assertJsonCount(10, 'data');
        $this->getJson('/api/v1/staff?quick_filter=ACCOUNTANT&status=POSTED')->assertOk()
            ->assertJsonPath('meta.total', 15);
        $this->getJson('/api/v1/staff?search=beyondlimit%20demo&search_field=name')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/staff?search=BeyondLimit&search_field=ogun_no')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/staff/nominal-roll?search=beyondlimit')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.staff_number', 'TEST/120');
        $this->getJson('/api/v1/staff?per_page=999')->assertOk()->assertJsonCount(100, 'data');
    }

    public function test_staff_record_status_and_sorting_apply_before_pagination(): void
    {
        DB::table('staff')->where('staff_number', 'TEST/001')->update(['is_active' => false]);
        DB::table('staff')->where('staff_number', 'TEST/003')->update(['is_active' => false, 'expected_retirement_date' => '2000-01-01']);

        $this->getJson('/api/v1/staff?record_status=&sort_by=&sort_direction=asc')->assertOk()->assertJsonPath('meta.total', 120);
        $this->getJson('/api/v1/staff?quick_filter=PROGRAM_ANALYST&record_status=suspended')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.staff_number', 'TEST/001');
        $this->getJson('/api/v1/staff?quick_filter=PROGRAM_ANALYST&record_status=retired')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.staff_number', 'TEST/003');
        $this->getJson('/api/v1/staff?quick_filter=PROGRAM_ANALYST&record_status=active')->assertOk()
            ->assertJsonPath('meta.total', 58);
        $this->getJson('/api/v1/staff?sort_by=staff_number&sort_direction=desc&per_page=10')->assertOk()
            ->assertJsonPath('data.0.staff_number', 'TEST/120');
        $this->getJson('/api/v1/staff?sort_by=staff_number&sort_direction=asc&per_page=10&page=12')->assertOk()
            ->assertJsonPath('data.9.staff_number', 'TEST/120');
        $this->getJson('/api/v1/staff?sort_by=designation&sort_direction=asc')->assertOk()
            ->assertJsonPath('data.0.staff_number', 'TEST/002');
        $this->getJson('/api/v1/staff?sort_by=cadre&sort_direction=asc')->assertOk()
            ->assertJsonPath('data.0.staff_number', 'TEST/002');
        $this->getJson('/api/v1/staff?sort_by=grade')->assertOk();
        $this->getJson('/api/v1/staff?sort_by=record_status&sort_direction=desc')->assertOk()
            ->assertJsonPath('data.0.staff_number', 'TEST/001');
        $this->getJson('/api/v1/staff?sort_by=invalid')->assertUnprocessable()->assertJsonValidationErrors('sort_by');
    }

    public function test_audit_logs_include_and_search_the_actor_name(): void
    {
        AuditLogService::log('STAFF_CREATED', 'STAFF_MANAGEMENT');
        $this->getJson('/api/v1/admin/audit-logs?search=ada')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.username', 'demo-admin')
            ->assertJsonPath('data.0.user.name', 'Ada Demo Administrator');
        $this->getJson('/api/v1/admin/audit-logs?search=Unmatched')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_audit_and_user_sorting_applies_before_pagination(): void
    {
        AuditLogService::log('Z_ACTION', 'STAFF_MANAGEMENT');
        AuditLogService::log('A_ACTION', 'STAFF_MANAGEMENT');
        $this->getJson('/api/v1/admin/audit-logs?sort_by=action&sort_direction=asc&per_page=10')->assertOk()
            ->assertJsonPath('data.0.action', 'A_ACTION');
        $this->getJson('/api/v1/admin/audit-logs?sort_by=action&sort_direction=desc&per_page=10')->assertOk()
            ->assertJsonPath('data.0.action', 'Z_ACTION');
        $this->getJson('/api/v1/admin/audit-logs?sort_direction=invalid')->assertUnprocessable();

        DB::table('roles')->insert(['id' => 2, 'name' => 'Viewer', 'code' => 'VIEWER']);
        User::create(['name' => 'Zed User', 'username' => 'zed', 'email' => 'zed@example.test',
            'password' => bcrypt('test-password'), 'role_id' => 2, 'status' => 'active']);
        $this->getJson('/api/v1/admin/users?sort_by=name&sort_direction=desc&per_page=1')->assertOk()
            ->assertJsonPath('data.data.0.username', 'zed');
        $this->getJson('/api/v1/admin/users?sort_by=name&sort_direction=desc&per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.data.0.username', 'demo-admin');
        $this->getJson('/api/v1/admin/users?sort_by=role&sort_direction=desc&per_page=1')->assertOk()
            ->assertJsonPath('data.data.0.username', 'zed');
        $this->getJson('/api/v1/admin/users?sort_by=invalid')->assertUnprocessable();
    }

    public function test_staff_updates_audit_actual_changed_fields(): void
    {
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        app(\App\Services\StaffService::class)->updateStaff($staff, ['gender' => 'Female']);

        $audit = AuditLog::where('action', 'STAFF_UPDATED')->latest('id')->firstOrFail();
        $this->assertSame(['gender' => 'Male'], $audit->previous_values);
        $this->assertSame(['gender' => 'Female'], $audit->new_values);
    }

    public function test_passport_photo_requires_an_image_and_updates_the_staff_profile(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        $this->postJson('/api/v1/staff/' . $staff->id . '/documents', [
            'title' => 'Passport',
            'document_type' => 'PASSPORT_PHOTO',
            'file' => \Illuminate\Http\UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $response = $this->postJson('/api/v1/staff/' . $staff->id . '/documents', [
            'title' => 'Passport',
            'document_type' => 'PASSPORT_PHOTO',
            'file' => \Illuminate\Http\UploadedFile::fake()->image('passport.jpg'),
        ])->assertCreated();
        $this->assertSame($response->json('data.file_path'), $staff->fresh()->photo_path);
        $this->deleteJson('/api/v1/staff/' . $staff->id . '/documents/' . $response->json('data.id'))->assertOk();
        $this->assertNull($staff->fresh()->photo_path);
    }

    public function test_user_search_status_filters_and_pagination(): void
    {
        DB::table('roles')->insert(['id' => 2, 'name' => 'Viewer', 'code' => 'VIEWER']);
        User::create([
            'name' => 'Suspended Operator',
            'username' => 'operator',
            'email' => 'operator@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => 2,
            'status' => 'suspended',
        ]);
        $this->getJson('/api/v1/admin/users?status=suspended&search=suspended&per_page=10')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.username', 'operator');
        $this->getJson('/api/v1/admin/users?per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.current_page', 2)->assertJsonCount(1, 'data.data');
    }

    public function test_superadmin_can_update_other_accounts_and_revoke_their_tokens(): void
    {
        DB::table('roles')->insert(['id' => 2, 'name' => 'Viewer', 'code' => 'VIEWER']);
        $user = User::create([
            'name' => 'Operator',
            'username' => 'operator',
            'email' => 'operator@example.test',
            'password' => bcrypt('old-password'),
            'role_id' => 2,
            'status' => 'active',
        ]);
        $user->createToken('test');
        $this->patchJson('/api/v1/admin/users/' . $user->id, ['status' => 'suspended', 'password' => 'new-password'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-password', $user->fresh()->password));
        $this->assertTrue($user->fresh()->is_first_login);
        $this->assertSame(0, $user->tokens()->count());
        $audit = AuditLog::where('action', 'USER_UPDATED')->firstOrFail();
        $this->assertArrayNotHasKey('password', $audit->new_values);
        $this->assertTrue($audit->new_values['password_reset']);
        $this->patchJson('/api/v1/admin/users/1', ['status' => 'inactive'])->assertForbidden();
    }

    public function test_non_superadmin_cannot_manage_user_accounts(): void
    {
        DB::table('roles')->insert(['id' => 2, 'name' => 'Viewer', 'code' => 'VIEWER']);
        $viewer = User::create([
            'name' => 'Viewer',
            'username' => 'viewer',
            'email' => 'viewer@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => 2,
            'status' => 'active',
        ]);
        $this->actingAs($viewer)->patchJson('/api/v1/admin/users/' . $viewer->id, ['status' => 'inactive'])->assertForbidden();
        $this->assertSame('active', $viewer->fresh()->status);
    }

    public function test_staff_timeline_records_promotions_leave_and_disciplinary_access(): void
    {
        DB::table('grade_levels')->insert(['id' => 2, 'name' => 'GL 09', 'level_number' => 9]);
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        $this->postJson('/api/v1/staff/' . $staff->id . '/events', [
            'type' => 'PROMOTION',
            'title' => 'Promotion to GL 09',
            'occurred_on' => '2025-01-01',
            'from_grade_level_id' => 1,
            'to_grade_level_id' => 2,
        ])->assertCreated();
        $this->assertSame(2, $staff->fresh()->grade_level_id);
        $leave = $this->postJson('/api/v1/staff/' . $staff->id . '/events', [
            'type' => 'LEAVE',
            'title' => 'Annual leave',
            'leave_type' => 'Annual Leave',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-14',
        ])->assertCreated();
        $this->assertSame(14, $leave->json('data.leave_days'));
        $this->patchJson('/api/v1/staff-events/' . $leave->json('data.id'), ['resumed_on' => '2026-06-15'])->assertOk();
        $training = $this->postJson('/api/v1/staff/' . $staff->id . '/events', [
            'type' => 'TRAINING',
            'title' => 'Professional development',
            'training_type' => 'Workshop',
            'start_date' => '2024-03-10',
            'end_date' => '2024-03-12',
        ])->assertCreated();
        $this->assertSame('2024-03-10', $training->json('data.occurred_on'));

        DB::table('roles')->insert(['id' => 2, 'name' => 'Viewer', 'code' => 'VIEWER']);
        $viewer = User::create([
            'name' => 'Viewer',
            'username' => 'viewer',
            'email' => 'viewer@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => 2,
            'status' => 'active',
        ]);
        $this->actingAs($viewer)->getJson('/api/v1/staff-events?type=DISCIPLINARY')->assertForbidden();
        $this->actingAs(User::where('username', 'demo-admin')->first())->postJson('/api/v1/staff/' . $staff->id . '/events', [
            'type' => 'DISCIPLINARY',
            'title' => 'Written warning',
            'occurred_on' => '2026-01-01',
            'disciplinary_action' => 'Formal letter of advice / Written warning',
            'reason' => 'Test reason',
            'action_taken' => 'Written warning issued',
            'current_state' => 'Active',
        ])->assertCreated();
    }

    public function test_all_supplied_disciplinary_actions_are_supported(): void
    {
        $actions = [
            'Dismissal',
            'Removal on grounds of inefficiency',
            'Discharge on grounds of general unsuitability for further employment',
            'Reduction in rank',
            'Reduction in salary',
            'Withholding of increment',
            'Withholding of salary',
            'Surcharge',
            'Reprimand',
            'Interdiction',
            'Suspension',
            'Deferment of increment',
            'Formal letter of advice / Written warning',
            'Fine',
            'Termination of appointment',
            'Retirement in public interest',
        ];
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        foreach ($actions as $index => $action) {
            $this->postJson('/api/v1/staff/' . $staff->id . '/events', [
                'type' => 'DISCIPLINARY',
                'title' => $action,
                'occurred_on' => \Illuminate\Support\Carbon::parse('2026-01-01')->addDays($index)->toDateString(),
                'disciplinary_action' => $action,
                'reason' => 'Recorded reason',
                'action_taken' => 'Recorded outcome',
                'current_state' => 'Active',
            ])->assertCreated();
        }
        $this->assertSame(count($actions), \App\Models\StaffEvent::where('type', 'DISCIPLINARY')->count());
    }

    public function test_confidential_folder_requires_admin_role_and_password(): void
    {
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        $this->postJson('/api/v1/staff/' . $staff->id . '/confidential', ['password' => 'wrong-password'])->assertUnprocessable();
        $this->postJson('/api/v1/staff/' . $staff->id . '/confidential', ['password' => 'test-password'])->assertOk()
            ->assertJsonPath('data.ratings', []);
        DB::table('roles')->insert(['id' => 2, 'name' => 'Viewer', 'code' => 'VIEWER']);
        $viewer = User::create([
            'name' => 'Viewer',
            'username' => 'viewer',
            'email' => 'viewer@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => 2,
            'status' => 'active',
        ]);
        $this->actingAs($viewer)->postJson('/api/v1/staff/' . $staff->id . '/confidential', ['password' => 'test-password'])->assertForbidden();
    }

    public function test_annual_performance_rating_is_upserted_per_year(): void
    {
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        $first = $this->postJson('/api/v1/staff/' . $staff->id . '/confidential/ratings', [
            'password' => 'test-password',
            'rating_year' => now()->year,
            'rating' => 3.5,
            'comments' => 'Initial assessment',
        ])->assertCreated();
        $second = $this->postJson('/api/v1/staff/' . $staff->id . '/confidential/ratings', [
            'password' => 'test-password',
            'rating_year' => now()->year,
            'rating' => 4.5,
            'comments' => 'Revised assessment',
        ])->assertCreated();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, \App\Models\StaffPerformanceRating::where('staff_id', $staff->id)->count());
        $this->assertEquals(4.5, $second->json('data.rating'));
        $audit = AuditLog::where('action', 'PERFORMANCE_RATING_UPDATED')->firstOrFail();
        $this->assertEquals(3.5, $audit->previous_values['rating']);
        $this->assertEquals(4.5, $audit->new_values['rating']);
    }

    public function test_comprehensive_profile_report_requires_admin_password_for_confidential_data(): void
    {
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        $this->postJson('/api/v1/staff/' . $staff->id . '/profile/print', ['password' => 'wrong-password'])->assertUnprocessable();
        $this->postJson('/api/v1/staff/' . $staff->id . '/profile/print', ['password' => 'test-password'])->assertOk()
            ->assertJsonPath('data.confidential_included', true)
            ->assertJsonPath('data.staff.staff_number', 'TEST/001');
        $export = $this->postJson('/api/v1/staff/' . $staff->id . '/profile/export', ['password' => 'test-password']);
        $this->assertSame(200, $export->getStatusCode(), $export->getContent());
        $export->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_confidential_documents_are_password_gated_and_stored_outside_public_disk(): void
    {
        $staff = \App\Models\Staff::where('staff_number', 'TEST/001')->firstOrFail();
        $upload = $this->postJson('/api/v1/staff/' . $staff->id . '/confidential/documents', [
            'password' => 'test-password',
            'title' => 'Medical report',
            'category' => 'MEDICAL',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('medical.pdf', 'confidential content'),
        ])->assertCreated();
        $document = \App\Models\StaffConfidentialDocument::findOrFail($upload->json('data.id'));
        $this->assertStringStartsWith('confidential/staff/', $document->storage_path);
        $this->assertFileExists(storage_path('app/private/' . $document->storage_path));
        $this->assertFileDoesNotExist(storage_path('app/public/' . $document->storage_path));
        $this->postJson('/api/v1/staff/' . $staff->id . '/confidential/documents/' . $document->id . '/download', ['password' => 'wrong-password'])->assertUnprocessable();
        $this->postJson('/api/v1/staff/' . $staff->id . '/confidential/documents/' . $document->id . '/download', ['password' => 'test-password'])
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=medical.pdf');
        $this->deleteJson('/api/v1/staff/' . $staff->id . '/confidential/documents/' . $document->id, ['password' => 'test-password'])->assertOk();
        $this->assertFileDoesNotExist(storage_path('app/private/' . $document->storage_path));
    }

    public function test_auditing_uses_trusted_proxy_ip_and_ignores_untrusted_forwarded_headers(): void
    {
        foreach (
            [
                ['127.0.0.1', '192.168.1.44', '192.168.1.44'],
                ['::1', '2001:db8::123', '2001:db8::123'],
                ['203.0.113.25', '198.51.100.99', '203.0.113.25'],
                ['127.0.0.1', '198.51.100.99, 192.168.1.44', '192.168.1.44'],
            ] as [$remote, $forwarded, $expected]
        ) {
            $request = Request::create('/api/v1/staff', 'POST', [], [], [], [
                'REMOTE_ADDR' => $remote,
                'HTTP_X_FORWARDED_FOR' => $forwarded,
            ]);
            $this->app->instance('request', $request);
            \Illuminate\Support\Facades\Request::clearResolvedInstance('request');
            (new TrustProxies)->handle($request, function () use ($expected) {
                AuditLogService::log('IP_CHECK', 'TEST');
                $this->assertSame($expected, AuditLog::latest('id')->first()->ip_address);
                return new Response;
            });
        }
    }
}
