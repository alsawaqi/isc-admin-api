<?php

namespace Tests\Unit\Products;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductEditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('Products_Master_T', function (Blueprint $table) {
            $table->id();
            $table->string('Product_Name');
            $table->string('Product_Name_Ar');
            $table->text('Product_Description');
            $table->decimal('Weight_Kg', 10, 3)->nullable();
            $table->string('Slug');
            $table->softDeletes();
            $table->timestamps();
        });
        DB::table('Products_Master_T')->insert([
            'id' => 1, 'Product_Name' => 'Motor', 'Product_Name_Ar' => '',
            'Product_Description' => 'AC motor', 'Slug' => 'motor',
        ]);
        $this->actingAs((new User)->forceFill(['id' => 1]), 'sanctum');
    }

    public function test_editing_an_imported_product_with_a_blank_arabic_name(): void
    {
        $url = '/api/productmaster/1';
        $product = $this->getJson($url)->assertOk()->json();
        $this->putJson($url, array_merge($product, [
            'Product_Name' => 'Small motor', 'Product_Description' => 'Single phase', 'Weight_Kg' => 0.125,
        ]))->assertOk();
        $this->getJson($url)->assertOk()
            ->assertJsonPath('Product_Name', 'Small motor')
            ->assertJsonPath('Product_Description', 'Single phase')
            ->assertJsonPath('Product_Name_Ar', '')
            ->assertJsonPath('Weight_Kg', 0.125);
    }

    public function test_translation_is_preserved_on_partial_updates_and_can_be_set_or_cleared(): void
    {
        $url = '/api/productmaster/1';
        $this->putJson($url, ['Product_Name_Ar' => 'محرك'])->assertOk();
        $this->putJson($url, ['Weight_Kg' => 0])->assertOk()->assertJsonPath('Product_Name_Ar', 'محرك');
        $this->putJson($url, ['Product_Name_Ar' => 'محرك', 'Product_Name_ar' => 'محرك صغير'])
            ->assertOk()->assertJsonPath('Product_Name_Ar', 'محرك صغير');
        $this->putJson($url, ['Product_Name_Ar' => '', 'Product_Description' => '', 'Weight_Kg' => ''])
            ->assertOk()->assertJsonPath('Product_Name_Ar', '')->assertJsonPath('Product_Description', '')
            ->assertJsonPath('Weight_Kg', null);
    }

    public function test_invalid_name_and_weight_return_field_errors_without_saving_other_edits(): void
    {
        $this->putJson('/api/productmaster/1', [
            'Product_Name' => ' ', 'Product_Description' => 'Edited', 'Weight_Kg' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['Product_Name', 'Weight_Kg']);
        $this->getJson('/api/productmaster/1')->assertOk()->assertJsonPath('Product_Description', 'AC motor');
    }
}
