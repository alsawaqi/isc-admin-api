<?php

namespace App\Http\Controllers;

use App\Services\CatalogEntryCreator;
use Illuminate\Http\Request;
use App\Models\ProductBrands;
use App\Helpers\CodeGenerator;
use Illuminate\Support\Facades\Storage;

class ProductBrandsController extends Controller
{
    public function index(Request $request)
    {

        $search   = $request->query('search');
        $sortBy   = $request->query('sortBy', 'id');      // default
        $sortDir  = $request->query('sortDir', 'desc');   // default
        $perPage  = (int) $request->query('per_page', 10);


        $query = ProductBrands::query();
        if ($search) {
            $query->where('Products_Brands_Name', 'like', "%{$search}%");
        }

        // whitelist sortable columns
        if (! in_array($sortBy, ['id', 'Products_Brands_Name', 'created_at'])) {
            $sortBy = 'id';
        }

        $query->orderBy($sortBy, $sortDir);

        return response()->json(
            $query->paginate($perPage)
        );
    }

    public function index_all()
    {
        return response()->json(
            ProductBrands::orderBy('id', 'DESC')->get()
        );
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'file' => 'nullable|file',
        ]);

        $file = $request->file('file');
        CatalogEntryCreator::create(
            ProductBrands::query()->where('Products_Brands_Name', $request->name),
            'name',
            'This brand already exists. Use the existing brand or enter a different name.',
            $file,
            'brands',
            fn ($path) => ProductBrands::create([
                'Product_Brand_Code' => CodeGenerator::createCode('BRND', 'Products_Brands_Master_T', 'Product_Brand_Code'),
                'Products_Brands_Name' => $request->name,
                'Products_Brands_Name_Ar' => $request->name_ar,
                'Products_Brands_Description' => $request->name,
                'Created_By' => $request->user()->id,
                'Created_Date' => now(),
                'Brands_Image_Path' => $path,
                'Brands_Size' => $file?->getSize(),
                'Brands_Extension' => $file?->getClientOriginalExtension(),
                'Brands_Type' => $file?->getMimeType(),
            ]),
        );

        return response()->json(['message' => 'Product brand created successfully'], 201);
    }

    public function update(Request $request, ProductBrands $productbrand)
    {
        $productbrand->Products_Brands_Name = $request->name;
        $productbrand->Products_Brands_Name_Ar = $request->name_ar;

        if ($request->hasFile('image')) {
            // delete old file if exists...
            $file = $request->file('image');
            $path = Storage::disk('uploads')->put('brands', $file, 'public');
            $productbrand->Brands_Image_Path = $path;
            // etc metadata...
        } elseif ($request->input('remove_image') === '1') {
            // delete + null fields
            $productbrand->Brands_Image_Path = null;
        }

        $productbrand->save();

        return response()->json(['success' => true, 'data' => $productbrand]);
    }

    public function destroy(ProductBrands $productbrand)
    {
        // Optionally delete associated image file
        if ($productbrand->Brands_Image_Path) {
            Storage::disk('uploads')->delete($productbrand->Brands_Image_Path);
        }

        $productbrand->delete();

        return response()->json(['message' => 'Product brand deleted successfully'], 200);
    }
}
