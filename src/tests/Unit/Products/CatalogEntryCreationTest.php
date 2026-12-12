<?php

namespace Tests\Unit\Products;

use App\Models\ProductBrands;
use App\Models\User;
use App\Services\CatalogEntryCreator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CatalogEntryCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.debug' => false]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        Storage::fake('uploads');
        Gate::define('product category', fn () => true);
        $user = Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => 7]);
        $user->shouldReceive('checkPermissionTo')->andReturn(true);
        $this->actingAs($user, 'sanctum');

        Schema::create('Products_Brands_Master_T', function (Blueprint $t) {
            $t->id();
            $t->string('Products_Brands_Name')->collation('NOCASE')->unique();
            foreach (['Product_Brand_Code', 'Products_Brands_Name_Ar', 'Products_Brands_Description', 'Created_By', 'Created_Date', 'Brands_Image_Path', 'Brands_Size', 'Brands_Extension', 'Brands_Type'] as $column) {
                $t->string($column)->nullable();
            }
            $t->timestamps();
        });
    }

    private function createHierarchy(): void
    {
        DB::statement('CREATE TABLE Product_Hierarchy_Display_Order_State_T (id INTEGER PRIMARY KEY, Revision INTEGER)');
        DB::statement('INSERT INTO Product_Hierarchy_Display_Order_State_T VALUES (1, 1)');
        DB::statement('CREATE TABLE Products_Departments_T (id INTEGER PRIMARY KEY, Source_Main_Id TEXT, Source_Main_Sequence INTEGER, Hierarchy_Code_Period TEXT)');
        foreach ([1, 2] as $id) {
            DB::table('Products_Departments_T')->insert(['id' => $id, 'Source_Main_Id' => 'MAIN-000'.$id, 'Source_Main_Sequence' => $id, 'Hierarchy_Code_Period' => '2026-12']);
        }
        foreach ([false, true] as $leaf) {
            $table = $leaf ? 'Products_Sub_Sub_Department_T' : 'Products_Sub_Department_T';
            Schema::create($table, function (Blueprint $t) use ($leaf) {
                $t->id();
                $parent = $leaf ? 'Product_Sub_Department_Id' : 'Products_Departments_Id';
                $t->integer($parent);
                $t->string('Name_Fingerprint');
                $t->unique([$parent, 'Name_Fingerprint']);
                $t->integer('Display_Order');
                $t->integer($leaf ? 'Source_Sub_Sub_Sequence' : 'Source_Sub_Sequence');
                $columns = $leaf
                    ? ['Product_Sub_Sub_Department_Code', 'Product_Sub_Sub_Department_Name', 'Product_Sub_Sub_Department_Name_Ar', 'Product_Sub_Sub_Department_Description', 'View_Options', 'Slug', 'Created_Date']
                    : ['Products_Sub_Department_Code', 'Sub_Department_Name', 'Sub_Department_Name_Ar'];
                foreach ([...$columns, 'Image_Path', 'Image_Size', 'Image_Extension', 'Image_Type', 'Created_By'] as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
    }

    public function test_brand_retries_return_a_field_error_before_saving_an_image(): void
    {
        $this->postJson('/api/productbrands', ['name' => 'Acme'])->assertCreated();
        $this->postJson('/api/productbrands', ['name' => ' ACME ', 'file' => UploadedFile::fake()->create('logo.png')])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', 'This brand already exists. Use the existing brand or enter a different name.');
        $this->assertDatabaseCount('Products_Brands_Master_T', 1);
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        $this->postJson('/api/productbrands', ['name' => ' '])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_both_levels_normalize_names_only_under_the_same_parent(): void
    {
        $this->createHierarchy();
        foreach ([1, 2] as $id) {
            $this->postJson('/api/productsubdepartment', ['product_department_id' => $id, 'name' => 'AC Motors'])->assertCreated();
            $this->postJson('/api/productsubdepartment', ['product_department_id' => $id, 'name' => "ac\u{00a0}  MOTORS"])
                ->assertUnprocessable()->assertJsonPath('errors.name.0', 'This subcategory already exists under the selected category.');
            $leaf = ['Product_Sub_Department_Id' => $id, 'Product_Sub_Sub_Department_Name' => 'Gate Motors', 'View_Options' => 'false'];
            $this->postJson('/api/sub-sub-departments', $leaf)->assertOk();
            $leaf['Product_Sub_Sub_Department_Name'] = 'Gate  motors';
            $this->postJson('/api/sub-sub-departments', $leaf)->assertUnprocessable()
                ->assertJsonPath('errors.Product_Sub_Sub_Department_Name.0', 'This sub-subcategory already exists under the selected subcategory.');
        }
        $this->assertDatabaseCount('Products_Sub_Department_T', 2);
        $this->assertDatabaseCount('Products_Sub_Sub_Department_T', 2);
        $this->assertSame(5, DB::table('Product_Hierarchy_Display_Order_State_T')->value('Revision'));
        $this->postJson('/api/productsubdepartment', ['product_department_id' => 99, 'name' => 'Invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('product_department_id');
    }

    public function test_concurrent_duplicate_is_rechecked_and_its_image_removed(): void
    {
        try {
            CatalogEntryCreator::create(ProductBrands::where('Products_Brands_Name', 'Acme'), 'name', 'Duplicate brand.', UploadedFile::fake()->create('logo.png'), 'brands', function ($path) {
                Storage::disk('uploads')->assertExists($path);
                ProductBrands::create(['Products_Brands_Name' => 'Acme']);
                ProductBrands::create(['Products_Brands_Name' => 'Acme']);
            });
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertSame(['name' => ['Duplicate brand.']], $e->errors());
        }
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        $this->assertDatabaseCount('Products_Brands_Master_T', 1);
    }

    public function test_unexpected_errors_are_reportable_without_raw_data_and_uploads_are_cleaned_up(): void
    {
        try {
            CatalogEntryCreator::create(ProductBrands::query(), 'name', 'Duplicate.', UploadedFile::fake()->create('logo.png'), 'brands', function () {
                throw new RuntimeException('Sensitive input');
            });
            $this->fail('Expected an exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Could not create brands', $e->getMessage());
            $this->assertStringNotContainsString('Sensitive input', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
        $this->assertSame([], Storage::disk('uploads')->allFiles());

        $this->createHierarchy();
        DB::table('Products_Sub_Department_T')->insert(['id' => 1, 'Products_Departments_Id' => 1, 'Name_Fingerprint' => 'x', 'Display_Order' => 1, 'Source_Sub_Sequence' => 1]);
        Schema::drop('Product_Hierarchy_Display_Order_State_T');
        $this->postJson('/api/sub-sub-departments', ['Product_Sub_Department_Id' => 1, 'Product_Sub_Sub_Department_Name' => 'Sensitive input'])
            ->assertStatus(500)->assertJsonPath('message', 'Server Error')->assertDontSee('SQLSTATE')->assertDontSee('Sensitive input');
    }
}
