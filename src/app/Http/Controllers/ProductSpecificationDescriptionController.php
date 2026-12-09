<?php

namespace App\Http\Controllers;

use App\Exceptions\SpecificationValueInUse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use App\Models\ProductSpecificationValue;
use App\Models\ProductSpecificationDescription;


class ProductSpecificationDescriptionController extends Controller
{
    //
    public function index(Request $request)
    {
        $request->validate([
            'product_sub_sub_department_id' => ['required', 'integer', 'exists:Products_Sub_Sub_Department_T,id'],
        ]);

        $rows = ProductSpecificationDescription::with(['values' => function ($q) {
            $q->orderBy('value');
        }])
            ->where('product_sub_sub_department_id', $request->product_sub_sub_department_id)
            ->orderBy('sort_order')
            ->get();

        // Return the exact shape the front-end expects
        return $rows->map(fn($d) => [
            'id' => $d->id,
            'Product_Specification_Description_Name' => $d->Product_Specification_Description_Name,
            'show_in_filters' => (bool) $d->is_active,
            'show_in_table' => (bool) $d->show_in_table,
            'values' => $d->values->map(fn($v) => ['id' => $v->id, 'value' => $v->value])->values(),
        ]);
    }



    public function store(Request $request)
    {
        $validated = $request->validate([
            'sub_sub_category_id'   => ['required', 'integer', 'exists:Products_Sub_Sub_Department_T,id'],
            'specs'                 => ['required', 'array', 'min:1'],
            'specs.*.name'          => ['required', 'string', 'max:255'],
            'specs.*.input_type'    => ['required', 'in:text,number,select,multiselect,boolean'],
            'specs.*.is_required'   => ['boolean'],
            'specs.*.is_active'     => ['boolean'],
            'specs.*.show_in_filters' => ['boolean'],
            'specs.*.show_in_table' => ['boolean'],
            'specs.*.sort_order'    => ['integer'],

            // allow string arrays, and require when select/multiselect
            'specs.*.values'        => ['nullable', 'array'],
            'specs.*.values.*'      => ['nullable', 'string', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($validated) {
                foreach ($validated['specs'] as $i => $spec) {

                    // Normalize values: handle both ["Red","Blue"] and [{"value":"Red"}, {"value":"Blue"}]
                    $values = collect($spec['values'] ?? [])
                        ->map(function ($v) {
                            if (is_array($v)) {
                                return trim((string)($v['value'] ?? ''));
                            }
                            return trim((string)$v);
                        })
                        ->filter() // remove empties
                        ->unique(fn($v) => mb_strtolower($v)) // case-insensitive unique
                        ->values();

                    $desc = ProductSpecificationDescription::create([
                        'product_sub_sub_department_id'          => $validated['sub_sub_category_id'],
                        'Product_Specification_Description_Name' => $spec['name'],
                        'input_type'   => $spec['input_type'],
                        // keep options_json for UI filters if you want
                        'options_json' => $values->isNotEmpty() ? $values->all() : null,
                        'is_required'  => $spec['is_required'] ?? false,
                        'sort_order'   => $spec['sort_order'] ?? ($i + 1),
                        ...ProductSpecificationDescription::visibilityAttributes($spec),
                        'Created_By'   => Auth::id(),
                    ]);

                    // Seed Product_Specification_Value_T
                    foreach ($values as $val) {
                        ProductSpecificationValue::firstOrCreate(
                            [
                                'product_specification_description_id' => $desc->id,
                                'value' => $val,
                            ],
                            [
                                'normalized_value' => mb_strtolower($val),
                                'slug' => Str::slug($val),
                            ]
                        );
                    }
                }
            });

            return response()->json(['message' => 'Specifications saved'], 201);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Failed to save specifications: ' . $e->getMessage()], 500);
        }
    }

    public function getfilter(Request $request)
    {
        $request->validate([
            'sub_sub_category_id' => ['required', 'integer', 'exists:Products_Sub_Sub_Department_T,id'],
        ]);

        try {
            $descs = ProductSpecificationDescription::with(['values' => function ($q) {
                $q->withCount(['productSpecs', 'temporaryProductSpecs'])->orderBy('value');
            }])
                ->where('product_sub_sub_department_id', $request->sub_sub_category_id)
                ->get();




            return $descs->map(fn($d) => [
                'id'         => $d->id,
                'name'       => $d->Product_Specification_Description_Name,
                'input_type' => $d->input_type,
                'is_required' => (bool) $d->is_required,
                'is_active'  => (bool) $d->is_active,
                'show_in_filters' => (bool) $d->is_active,
                'show_in_table' => (bool) $d->show_in_table,
                'sort_order' => (int) ($d->sort_order ?? 0),
                'values'     => $d->values->map(fn($v) => [
                    'id' => $v->id, 'value' => $v->value,
                    'in_use' => $v->product_specs_count > 0 || $v->temporary_product_specs_count > 0,
                ])->values(),
            ]);
        } catch (\Throwable $e) {
            Log::error('tree error', ['msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            // DEV ONLY: show exact error so you can see it in Network tab
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }



    public function bulkUpsert(Request $request)
    {
        $validated = $request->validate([
            'sub_sub_category_id'       => ['required', 'integer', 'exists:Products_Sub_Sub_Department_T,id'],
            'specs'                     => ['required', 'array'],
            'specs.*.id'                => ['nullable', 'integer'],
            'specs.*.name'              => ['required', 'string', 'max:255'],
            'specs.*.input_type'        => ['required', 'in:text,number,select,multiselect,boolean'],
            'specs.*.is_required'       => ['boolean'],
            'specs.*.is_active'         => ['boolean'],
            'specs.*.show_in_filters' => ['boolean'],
            'specs.*.show_in_table' => ['boolean'],
            'specs.*.sort_order'        => ['integer'],
            'specs.*.values'            => ['array'],
            'specs.*.values.*.id'       => ['nullable', 'integer'],
            'specs.*.values.*.value'    => ['required', 'string', 'max:255'],
            'remove_description_ids'    => ['array'],
            'remove_description_ids.*'  => ['integer'],
            'remove_value_ids'          => ['array'],
            'remove_value_ids.*'        => ['integer'],
        ]);

        DB::transaction(function () use ($validated) {
            // 1) Deletes first (values, then descriptions)
            if (!empty($validated['remove_value_ids'])) {
                $values = ProductSpecificationValue::whereKey($validated['remove_value_ids'])
                    ->whereHas('description', fn ($q) => $q->where('product_sub_sub_department_id', $validated['sub_sub_category_id']));
                $this->deleteValues($values);
            }
            if (!empty($validated['remove_description_ids'])) {
                $this->deleteDescriptions(ProductSpecificationDescription::whereKey($validated['remove_description_ids'])
                    ->where('product_sub_sub_department_id', $validated['sub_sub_category_id']));
            }

            // 2) Upsert descriptions + values
            foreach ($validated['specs'] as $i => $spec) {
                // upsert description
                if (!empty($spec['id'])) {
                    $desc = ProductSpecificationDescription::where('id', $spec['id'])
                        ->where('product_sub_sub_department_id', $validated['sub_sub_category_id'])
                        ->firstOrFail();

                    $desc->update([
                        'Product_Specification_Description_Name' => $spec['name'],
                        'input_type'   => $spec['input_type'],
                        'options_json' => collect($spec['values'] ?? [])->pluck('value')->values(), // keep for UI
                        'is_required'  => $spec['is_required'] ?? false,
                        ...ProductSpecificationDescription::visibilityAttributes($spec, $desc),
                        'sort_order'   => $spec['sort_order'] ?? ($i + 1),
                    ]);
                } else {
                    $desc = ProductSpecificationDescription::create([
                        'product_sub_sub_department_id'          => $validated['sub_sub_category_id'],
                        'Product_Specification_Description_Name' => $spec['name'],
                        'input_type'   => $spec['input_type'],
                        'options_json' => collect($spec['values'] ?? [])->pluck('value')->values(),
                        'is_required'  => $spec['is_required'] ?? false,
                        ...ProductSpecificationDescription::visibilityAttributes($spec),
                        'sort_order'   => $spec['sort_order'] ?? ($i + 1),
                    ]);
                }

                // upsert values for this description
                $incoming = collect($spec['values'] ?? [])
                    ->map(fn($v) => ['id' => $v['id'] ?? null, 'value' => trim($v['value'])])
                    ->filter(fn($v) => $v['value'] !== '')
                    ->unique(fn($v) => mb_strtolower($v['value'])) // case-insensitive unique
                    ->values();

                // Update/create each incoming
                foreach ($incoming as $val) {
                    if ($val['id']) {
                        ProductSpecificationValue::where('id', $val['id'])
                            ->where('product_specification_description_id', $desc->id)
                            ->update([
                                'value'            => $val['value'],
                                'normalized_value' => mb_strtolower($val['value']),
                                'slug'             => Str::slug($val['value']),
                            ]);
                    } else {
                        ProductSpecificationValue::firstOrCreate(
                            [
                                'product_specification_description_id' => $desc->id,
                                'value' => $val['value'],
                            ],
                            [
                                'normalized_value' => mb_strtolower($val['value']),
                                'slug' => Str::slug($val['value']),
                            ]
                        );
                    }
                }
            }
        });

        return response()->json(['message' => 'Saved'], 200);
    }


    public function destroy($id)
    {
        $description = ProductSpecificationDescription::findOrFail($id);
        DB::transaction(fn () => $this->deleteDescriptions(ProductSpecificationDescription::whereKey($description->id)));
        return response()->json(['message' => 'Deleted']);
    }

    public function destroyValue($id)
    {
        $value = ProductSpecificationValue::findOrFail($id);
        $this->deleteValues(ProductSpecificationValue::whereKey($value->id));
        return response()->json(['message' => 'Deleted']);
    }

    public function valueUsage(Request $request, ProductSpecificationValue $value)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $products = DB::table('Products_Master_T')
            ->whereIn('id', $value->productSpecs()->select('Product_Id'))
            ->select(['id', 'Product_Name as name', 'Product_Code as code', 'Product_Sku as sku', 'deleted_at'])
            ->selectRaw("'catalogue' as kind");

        $canReview = $request->user()->can('vendor requests');
        if ($canReview) {
            $products->unionAll(DB::table('Products_Temporary_T')
                ->whereIn('id', $value->temporaryProductSpecs()->select('Product_Temporary_Id'))
                ->select(['id', 'Product_Name as name', 'Temp_Product_Code as code'])
                ->selectRaw("CAST(NULL AS NVARCHAR(255)) as sku, deleted_at, 'submission' as kind"));
        }
        $page = DB::query()->fromSub($products, 'used_products')
            ->orderBy('name')->orderBy('kind')->orderBy('id')->paginate(20);

        return response()->json([
            'value' => $value->value,
            'products' => $page->items(), 'page' => $page->currentPage(),
            'last_page' => $page->lastPage(), 'total' => $page->total(),
            'restricted_submissions' => !$canReview && $value->temporaryProductSpecs()->exists(),
            'can_edit_catalogue' => $request->user()->can('product activation'),
        ]);
    }

    private function deleteDescriptions(Builder $descriptions): void
    {
        // Delete values first so a cascading header delete cannot remove their product assignments.
        $values = ProductSpecificationValue::whereIn('product_specification_description_id', (clone $descriptions)->select('id'));
        $this->deleteValues($values);
        $this->deleteOrConflict($descriptions, 'this specification');
    }

    private function deleteValues(Builder $values): void
    {
        $used = (clone $values)->where(fn ($q) => $q->has('productSpecs')->orHas('temporaryProductSpecs'))
            ->orderBy('id');
        $usedValue = $used->first(['id', 'value']);
        if ($usedValue !== null) {
            throw new SpecificationValueInUse($usedValue);
        }

        // A product can acquire the value between the lookup and the delete.
        try {
            $this->deleteOrConflict($values, 'a specification value you tried to delete');
        } catch (HttpExceptionInterface $e) {
            $usedValue = $used->first(['id', 'value']);
            if ($usedValue !== null) {
                throw new SpecificationValueInUse($usedValue);
            }
            throw $e;
        }
    }

    private function deleteOrConflict(Builder $rows, string $subject): void
    {
        try {
            $rows->delete();
        } catch (QueryException $e) {
            // SQL Server reports FK conflicts as 547. SQLite uses 19 for several constraints.
            $code = (int) ($e->errorInfo[1] ?? 0);
            if ($code === 547 || ($code === 19 && str_contains($e->getMessage(), 'FOREIGN KEY constraint failed'))) {
                abort(409, "A product uses {$subject}. Remove or replace it on the product first, then try again.");
            }
            throw $e;
        }
    }
}
