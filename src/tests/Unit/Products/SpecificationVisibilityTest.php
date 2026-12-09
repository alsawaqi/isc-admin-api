<?php

namespace Tests\Unit\Products;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SpecificationVisibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        Schema::create('Products_Sub_Sub_Department_T', fn (Blueprint $t) => $t->id());
        DB::table('Products_Sub_Sub_Department_T')->insert(['id' => 1]);
        Schema::create('Product_Specification_Description_T', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_sub_sub_department_id');
            $t->string('Product_Specification_Description_Name');
            $t->string('input_type')->default('text');
            $t->text('options_json')->nullable();
            $t->boolean('is_active')->default(false);
            $t->boolean('is_required')->default(false);
            $t->integer('sort_order')->nullable();
            $t->integer('Created_By')->nullable();
            $t->timestamps();
        });
        Schema::create('Product_Specification_Value_T', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_specification_description_id');
            $t->string('value');
            $t->string('normalized_value')->nullable();
            $t->string('slug')->nullable();
            $t->timestamps();
            $t->foreign('product_specification_description_id')->references('id')->on('Product_Specification_Description_T')->cascadeOnDelete();
        });
        foreach (['Product_Specification_Product_T' => 'Product_Id', 'Product_Specification_Product_Temp_T' => 'Product_Temporary_Id'] as $table => $productKey) {
            Schema::create($table, function (Blueprint $t) use ($productKey) {
                $t->id();
                $t->unsignedBigInteger($productKey)->nullable();
                $t->foreignId('product_specification_value_id')->nullable()->constrained('Product_Specification_Value_T');
            });
        }
        foreach ([true, false] as $active) {
            DB::table('Product_Specification_Description_T')->insert(['product_sub_sub_department_id' => 1, 'Product_Specification_Description_Name' => $active ? 'Legacy active' : 'Legacy inactive', 'is_active' => $active]);
        }
        (require database_path('migrations/2026_11_17_120000_separate_specification_table_visibility.php'))->up();
        $user = \Mockery::mock(\App\Models\User::class)->makePartial();
        $user->forceFill(['id' => 7]);
        $user->shouldReceive('checkPermissionTo')->andReturn(false);
        $this->actingAs($user, 'sanctum');
    }

    public function test_migration_preserves_existing_visibility_in_both_places(): void
    {
        $this->getJson('/api/product-specification?sub_sub_category_id=1')->assertOk()
            ->assertJsonPath('0.show_in_filters', true)->assertJsonPath('0.show_in_table', true)
            ->assertJsonPath('1.show_in_filters', false)->assertJsonPath('1.show_in_table', false);
    }

    public function test_create_and_read_support_all_four_visibility_combinations(): void
    {
        $specs = [];
        foreach ([[true, false], [false, true], [true, true], [false, false]] as $i => [$filters,$table]) {
            $specs[] = ['name' => 'Test '.$i, 'input_type' => 'select', 'show_in_filters' => $filters, 'show_in_table' => $table, 'values' => ['A', 'B']];
        }
        $this->postJson('/api/product-specifications/bulk', ['sub_sub_category_id' => 1, 'specs' => $specs])->assertCreated();
        $rows = $this->getJson('/api/product-specification?sub_sub_category_id=1')->assertOk()->json();
        foreach ($specs as $i => $expected) {
            $this->assertSame($expected['show_in_filters'], $rows[$i + 2]['show_in_filters']);
            $this->assertSame($expected['show_in_table'], $rows[$i + 2]['show_in_table']);
            $this->assertCount(2, $rows[$i + 2]['values']);
        }
    }

    public function test_update_keeps_flags_independent_and_preserves_omitted_fields(): void
    {
        $base = ['id' => 1, 'name' => 'Legacy active', 'input_type' => 'text', 'values' => []];
        foreach ([[true, false], [false, true], [false, false], [true, true]] as [$filters,$table]) {
            $this->putJson('/api/product-specifications/bulk', ['sub_sub_category_id' => 1, 'specs' => [[...$base, 'show_in_filters' => $filters, 'show_in_table' => $table]]])->assertOk();
            $this->getJson('/api/product-specification?sub_sub_category_id=1')->assertJsonPath('0.show_in_filters', $filters)->assertJsonPath('0.show_in_table', $table);
        }
        $this->putJson('/api/product-specifications/bulk', ['sub_sub_category_id' => 1, 'specs' => [[...$base, 'show_in_table' => false]]])->assertOk();
        $this->putJson('/api/product-specifications/bulk', ['sub_sub_category_id' => 1, 'specs' => [$base]])->assertOk();
        $this->getJson('/api/product-specification?sub_sub_category_id=1')->assertJsonPath('0.show_in_filters', true)->assertJsonPath('0.show_in_table', false);
    }

    public function test_legacy_create_and_boolean_validation_remain_supported(): void
    {
        $spec = ['name' => 'Legacy API', 'input_type' => 'text', 'is_active' => true, 'values' => []];
        $this->postJson('/api/product-specifications/bulk', ['sub_sub_category_id' => 1, 'specs' => [$spec]])->assertCreated();
        $this->getJson('/api/product-specification?sub_sub_category_id=1')->assertJsonPath('2.show_in_filters', true)->assertJsonPath('2.show_in_table', true);
        $this->postJson('/api/product-specifications/bulk', ['sub_sub_category_id' => 1, 'specs' => [[...$spec, 'show_in_table' => 'invalid']]])->assertUnprocessable();
    }

    public function test_editor_shows_usage_and_prevents_deleting_catalogue_and_draft_values(): void
    {
        $values = DB::table('Product_Specification_Value_T');
        foreach (['220V', '24V', '48V'] as $value) {
            $values->insert(['product_specification_description_id' => 1, 'value' => $value]);
        }
        DB::table('Product_Specification_Product_T')->insert(['product_specification_value_id' => 1]);
        DB::table('Product_Specification_Product_Temp_T')->insert(['product_specification_value_id' => 2]);

        $this->getJson('/api/product-specification?sub_sub_category_id=1')->assertOk()
            ->assertJsonPath('0.values.0.in_use', true)->assertJsonPath('0.values.1.in_use', true)
            ->assertJsonPath('0.values.2.in_use', false);
        foreach ([1 => '220V', 2 => '24V'] as $id => $value) {
            $this->deleteJson("/api/product-specification-values/{$id}")->assertConflict()
                ->assertJsonPath('message', "A product uses “{$value}”. Remove or replace it on the product first, then try again.");
        }
        $this->deleteJson('/api/product-specification-values/3')->assertOk();
        $this->assertDatabaseCount('Product_Specification_Value_T', 2);
    }

    public function test_conflict_rolls_back_bulk_edits_and_preserves_product_assignments(): void
    {
        $values = DB::table('Product_Specification_Value_T');
        $used = $values->insertGetId(['product_specification_description_id' => 1, 'value' => '220V']);
        $free = $values->insertGetId(['product_specification_description_id' => 2, 'value' => '48V']);
        DB::table('Product_Specification_Product_T')->insert(['product_specification_value_id' => $used]);
        $body = ['sub_sub_category_id' => 1, 'specs' => [['id' => 2, 'name' => 'Changed', 'input_type' => 'select']]];

        $this->putJson('/api/product-specifications/bulk', $body + ['remove_value_ids' => [$free, $used]])
            ->assertConflict()->assertJsonPath('message', 'A product uses “220V”. Remove or replace it on the product first, then try again.')
            ->assertJsonPath('specification_value.id', $used)->assertJsonPath('specification_value.value', '220V');
        $this->putJson('/api/product-specifications/bulk', $body + ['remove_value_ids' => [$free], 'remove_description_ids' => [1]])
            ->assertConflict();
        $this->deleteJson('/api/product-specifications/1')->assertConflict();
        $this->assertDatabaseCount('Product_Specification_Value_T', 2);
        $this->assertDatabaseHas('Product_Specification_Product_T', ['product_specification_value_id' => $used]);
        $this->assertDatabaseMissing('Product_Specification_Description_T', ['Product_Specification_Description_Name' => 'Changed']);
        DB::table('Product_Specification_Product_T')->where('product_specification_value_id', $used)->delete();
        $this->putJson('/api/product-specifications/bulk', $body + ['remove_value_ids' => [$used]])->assertOk();
        $this->assertDatabaseMissing('Product_Specification_Value_T', ['id' => $used]);
    }

    public function test_a_reference_added_during_delete_returns_a_conflict(): void
    {
        DB::table('Product_Specification_Value_T')->insert(['product_specification_description_id' => 1, 'value' => '220V']);
        DB::unprepared('CREATE TRIGGER link_before_delete BEFORE DELETE ON Product_Specification_Value_T
            BEGIN INSERT INTO Product_Specification_Product_T (product_specification_value_id) VALUES (OLD.id); END');
        $this->deleteJson('/api/product-specification-values/1')->assertConflict();
        $this->assertDatabaseHas('Product_Specification_Value_T', ['value' => '220V']);
    }

    public function test_usage_identifies_every_assigned_product_and_respects_submission_permissions(): void
    {
        foreach (['Products_Master_T' => 'Product_Code', 'Products_Temporary_T' => 'Temp_Product_Code'] as $table => $code) {
            Schema::create($table, function (Blueprint $t) use ($code) {
                $t->id();
                $t->string('Product_Name');
                $t->string($code);
                $t->string('Product_Sku')->nullable();
                $t->softDeletes();
            });
        }
        DB::table('Product_Specification_Value_T')->insert(['product_specification_description_id' => 1, 'value' => '220V']);
        for ($id = 1; $id <= 23; $id++) {
            DB::table('Products_Master_T')->insert(['id' => $id, 'Product_Name' => 'Motor', 'Product_Code' => "P{$id}", 'Product_Sku' => "SKU{$id}", 'deleted_at' => $id === 1 ? now() : null]);
            if ($id <= 21) {
                DB::table('Product_Specification_Product_T')->insert(['product_specification_value_id' => 1, 'Product_Id' => $id]);
            }
        }
        DB::table('Products_Temporary_T')->insert(['id' => 1, 'Product_Name' => 'Vendor motor', 'Temp_Product_Code' => 'TEMP1']);
        DB::table('Product_Specification_Product_Temp_T')->insert(['product_specification_value_id' => 1, 'Product_Temporary_Id' => 1]);

        $url = '/api/product-specification-values/1/products';
        $this->getJson($url)->assertForbidden();
        Gate::define('view products description', fn () => true);
        $first = $this->getJson($url)->assertOk()->assertJsonPath('total', 21)->assertJsonCount(20, 'products')
            ->assertJsonPath('products.0.sku', 'SKU1')->assertJsonPath('restricted_submissions', true)
            ->assertJsonPath('can_edit_catalogue', false)->json();
        $this->assertNotNull($first['products'][0]['deleted_at']);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.code', 'P21');

        Gate::define('vendor requests', fn () => true);
        Gate::define('product activation', fn () => true);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonPath('total', 22)->assertJsonCount(2, 'products')
            ->assertJsonPath('products.1.kind', 'submission')->assertJsonPath('products.1.code', 'TEMP1')
            ->assertJsonPath('restricted_submissions', false)->assertJsonPath('can_edit_catalogue', true);
        $this->getJson($url.'?page=0')->assertUnprocessable();
        $this->getJson('/api/product-specification-values/999/products')->assertNotFound();
    }
}
