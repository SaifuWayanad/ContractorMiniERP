<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MasterCodeGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_masters_get_sequential_codes_when_none_is_given(): void
    {
        $this->postJson('/api/v1/categories', ['name' => 'Scaffolding'])->assertCreated()->assertJsonPath('code', 'CAT-001');
        $this->postJson('/api/v1/categories', ['name' => 'Props', 'code' => ''])->assertCreated()->assertJsonPath('code', 'CAT-002');

        $categoryId = Category::where('code', 'CAT-001')->value('id');
        $this->postJson('/api/v1/products', [
            'category_id' => $categoryId, 'name' => 'Prop', 'unit_of_measure' => 'Nos',
            'minimum_rental_days' => 1, 'minimum_rental_amount' => 0, 'addon_amount_per_day' => 0,
        ])->assertCreated()->assertJsonPath('code', 'PRD-001');

        $customer = $this->postJson('/api/v1/customers', ['name' => 'Acme'])->assertCreated()->assertJsonPath('code', 'CUST-001');
        $this->postJson('/api/v1/locations', ['name' => 'Main yard', 'location_type' => 'WAREHOUSE'])->assertCreated()->assertJsonPath('code', 'LOC-001');
        $this->postJson('/api/v1/projects', ['customer_id' => $customer->json('id'), 'name' => 'Tower', 'start_date' => '2026-11-30'])
            ->assertCreated()->assertJsonPath('code', 'PRJ-001');
    }

    public function test_generated_code_skips_codes_already_entered_by_hand(): void
    {
        Customer::create(['code' => 'CUST-001', 'name' => 'Old customer']);

        $this->postJson('/api/v1/customers', ['name' => 'New customer'])->assertCreated()->assertJsonPath('code', 'CUST-002');
    }
}
