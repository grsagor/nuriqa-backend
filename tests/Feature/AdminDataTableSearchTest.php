<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDataTableSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
    }

    /**
     * Column flags mirror the admin views: "-s" is not searchable, "-o" is not orderable.
     */
    private const TABLES = [
        'admin.users.list' => 'image-s-o name email phone role created_at action-s-o',
        'admin.contacts.list' => 'name email phone subject is_read-s created_at action-s-o',
        'admin.join-us-applications.list' => 'type full_name email phone status created_at action-s-o',
        'admin.newsletter-subscribers.list' => 'email locale created_at action-s-o',
        'admin.roles.list' => 'name action-s-o',
        'admin.languages.list' => 'name code is_active-s created_at action-s-o',
        'admin.conditions.list' => 'name action-s-o',
        'admin.sizes.list' => 'name type action-s-o',
        'admin.brands.list' => 'name action-s-o',
        'admin.categories.list' => 'image-s-o name action-s-o',
        'admin.products.list' => 'thumbnail-s-o title type-o owner price approval_status-o location upload_date action-s-o',
        'admin.transactions.list' => 'invoice_no user total items_count-s-o payment_method status created_at action-s-o',
        'admin.hajra-transactions.list' => 'invoice_no user total items_count-s-o payment_method status created_at action-s-o',
        'admin.merchandise-transactions.list' => 'invoice_no user total items_count-s-o payment_method status created_at action-s-o',
        'admin.wallets.list' => 'user email available_balance pending_balance total_balance status-s-o created-s action-s-o',
        'admin.withdrawals.list' => 'id user amount status payment_method requested-s processed-s processed_by-s-o action-s-o',
        'admin.sponsor-requests.list' => 'user product name email phone status created_at action-s-o',
        'admin.seller-reports.list' => 'reporter_name-s-o reported_name-s-o reason status-s created_at action-s-o',
        'admin.support-cases.list' => 'case_number type subject customer-s-o owner_name-s-o status-s created_at action-s-o',
        'admin.trader-verifications.list' => 'trader-o business-o status-s submitted_at-s action-s-o',
    ];

    private function fetch(string $route, string $search = '', ?string $orderBy = null, string $dir = 'asc'): array
    {
        $columns = [];
        $order = [];
        foreach (explode(' ', self::TABLES[$route]) as $i => $spec) {
            $parts = explode('-', $spec);
            $flags = array_slice($parts, 1);
            $columns[] = [
                'data' => $parts[0],
                'name' => $parts[0],
                'searchable' => in_array('s', $flags) ? 'false' : 'true',
                'orderable' => in_array('o', $flags) ? 'false' : 'true',
                'search' => ['value' => '', 'regex' => 'false'],
            ];
            if ($parts[0] === $orderBy) {
                $order[] = ['column' => $i, 'dir' => $dir];
            }
        }

        $query = ['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $columns, 'search' => ['value' => $search, 'regex' => 'false']];
        if ($order) {
            $query['order'] = $order;
        }

        $response = $this->get(route($route).'?'.http_build_query($query), ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk();
        $this->assertNull($response->json('error'), "{$route} search '{$search}' order {$orderBy}: ".$response->json('error'));

        return $response->json();
    }

    public function test_every_table_can_search_and_sort_each_column_without_errors(): void
    {
        foreach (self::TABLES as $route => $spec) {
            $this->fetch($route, 'zz top');
            foreach (explode(' ', $spec) as $column) {
                if (! str_contains($column, '-o')) {
                    $this->fetch($route, '', explode('-', $column)[0]);
                }
            }
        }
    }

    private function user(string $name, string $email, ?int $roleId = null): User
    {
        return User::factory()->create(['name' => $name, 'email' => $email, 'role_id' => $roleId]);
    }

    public function test_users_table_searches_by_name_email_and_role_and_sorts(): void
    {
        $role = Role::create(['name' => 'Wholesaler']);
        $this->user('Zed Person', 'zed@example.com', $role->id);
        $this->travel(1)->minutes();
        $this->user('Amy Other', 'amy@sample.org');

        foreach (['Zed', 'zed@example', 'Wholesal'] as $term) {
            $json = $this->fetch('admin.users.list', $term);
            $this->assertSame(1, $json['recordsFiltered'], $term);
            $this->assertSame('zed@example.com', $json['data'][0]['email'], $term);
        }

        // Newest first until a header is clicked, then the clicked column wins.
        $this->assertSame('amy@sample.org', $this->fetch('admin.users.list')['data'][0]['email']);
        $this->assertSame('zed@example.com', $this->fetch('admin.users.list', '', 'name', 'desc')['data'][0]['email']);
    }

    public function test_related_and_combined_columns_are_searchable(): void
    {
        $zed = $this->user('Zed Person', 'zed@example.com');
        $amy = $this->user('Amy Other', 'amy@sample.org');

        foreach ([$zed, $amy] as $u) {
            DB::table('wallets')->insert(['user_id' => $u->id, 'available_balance' => 1, 'pending_balance' => 0, 'total_earnings' => 1, 'created_at' => now()]);
        }
        foreach (['Zed Person', 'zed@example'] as $term) {
            $this->assertSame(1, $this->fetch('admin.wallets.list', $term)['recordsFiltered'], $term);
        }

        foreach ([['John', 'Smith'], ['Jane', 'Doe']] as [$first, $last]) {
            DB::table('contacts')->insert(['first_name' => $first, 'last_name' => $last, 'email' => strtolower($first).'@x.test', 'phone' => '1', 'subject' => 'Hi', 'message' => 'm', 'is_read' => false, 'created_at' => now()]);
        }
        $this->assertSame(1, $this->fetch('admin.contacts.list', 'John Smith')['recordsFiltered']);
    }
}
